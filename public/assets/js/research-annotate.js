/**
 * ผู้ตรวจเขียนข้อเสนอแนะบน PDF: ปากกา ไฮไลต์ ข้อความ ลบ (pdf.js แสดงหน้า + canvas สำหรับเขียน)
 * ข้อมูลเก็บเป็นพิกัดสัดส่วนของหน้า (0-1 จากมุมซ้ายบน) ความหนา/ขนาดตัวอักษรเป็นสัดส่วนของความกว้างหน้า
 * เมื่อบันทึก: วาดภาพโปร่งใสเฉพาะส่วนที่เขียนของแต่ละหน้า ส่งให้ระบบประทับลงไฟล์ PDF ต้นฉบับ
 */
(() => {
  'use strict';

  const dataEl = document.getElementById('annot-data');
  if (!dataEl || !window.pdfjsLib) {
    return;
  }
  const cfg = JSON.parse(dataEl.textContent);
  const $ = (sel) => document.querySelector(sel);
  const wrap = $('[data-annot-wrap]');
  const stage = $('[data-annot-stage]');
  const pdfCanvas = $('[data-annot-pdf]');
  const ink = $('[data-annot-ink]');
  const statusEl = $('[data-annot-status]');
  const pageInput = $('[data-annot-page]');
  const countEl = $('[data-annot-count]');
  const saveBtn = $('[data-annot-save]');
  const form = $('[data-annot-form]');

  pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.worker.min.js';

  const FONT = 'Sarabun, "Noto Sans Thai", Tahoma, sans-serif';
  const SIZES = { pen: [0.0018, 0.003, 0.005], hl: [0.012, 0.02, 0.03], text: [0.016, 0.022, 0.03] };
  const HL_ALPHA = 0.35;
  const HL_COLORS = { '#dc3545': '#ff6b81', '#0d6efd': '#6ea8fe', '#198754': '#75d99a', '#212529': '#ffd43b' };

  /** @type {Record<string, Array<object>>} */
  const pages = {};
  if (cfg.existing && cfg.existing.pages) {
    Object.entries(cfg.existing.pages).forEach(([p, items]) => { pages[String(p)] = Array.isArray(items) ? items : []; });
  }
  const history = []; // [{page, item}] สำหรับย้อนกลับ
  let tool = 'pen';
  let color = '#dc3545';
  let size = 1;
  let doc = null;
  let page = 1;
  let renderTask = null;
  let dirty = false;
  let saving = false;
  const clamp = (v, min, max) => Math.min(Math.max(v, min), max);
  const round = (v) => Math.round(v * 100000) / 100000;

  const setStatus = (text) => { statusEl.textContent = text; };
  const items = () => (pages[String(page)] ||= []);
  const total = () => Object.values(pages).reduce((n, list) => n + list.length, 0);
  const markDirty = () => {
    dirty = true;
    saveBtn.disabled = false;
    updateStatus();
  };
  const updateStatus = () => {
    const here = items().length;
    setStatus(`หน้า ${page}: ${here} รายการ · ทั้งเอกสาร ${total()} รายการ` + (dirty ? ' · ยังไม่ได้บันทึก' : ''));
  };

  // ------------------------------------------------------------ วาด

  const textLines = (text) => String(text).split(/\r?\n/);

  /** วาดรายการลงบน ctx ขนาด W×H และคืนกรอบ (พิกัดสัดส่วน) */
  const drawItem = (ctx, item, W, H) => {
    if (item.t === 'text') {
      const fs = item.s * W;
      ctx.font = `${fs}px ${FONT}`;
      const lines = textLines(item.text);
      const lh = fs * 1.35;
      const pad = fs * 0.3;
      const tw = Math.max(...lines.map((l) => ctx.measureText(l).width), fs);
      const x = item.x * W;
      const y = item.y * H;
      const bw = tw + pad * 2;
      const bh = lh * lines.length + pad * 2;
      ctx.save();
      ctx.globalAlpha = 0.92;
      ctx.fillStyle = '#fffbe6';
      ctx.fillRect(x, y, bw, bh);
      ctx.globalAlpha = 1;
      ctx.strokeStyle = item.c;
      ctx.lineWidth = Math.max(1, fs * 0.06);
      ctx.strokeRect(x, y, bw, bh);
      ctx.fillStyle = item.c;
      ctx.textBaseline = 'top';
      lines.forEach((l, i) => ctx.fillText(l, x + pad, y + pad + i * lh + (lh - fs) / 2));
      ctx.restore();

      return { x: item.x, y: item.y, w: bw / W, h: bh / H };
    }
    const pts = item.pts || [];
    if (pts.length === 0) {
      return null;
    }
    const lw = item.w * W;
    ctx.save();
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.lineWidth = lw;
    ctx.globalAlpha = item.t === 'hl' ? HL_ALPHA : 1;
    ctx.strokeStyle = item.t === 'hl' ? (HL_COLORS[item.c] || item.c) : item.c;
    ctx.beginPath();
    ctx.moveTo(pts[0][0] * W, pts[0][1] * H);
    if (pts.length === 1) {
      ctx.lineTo(pts[0][0] * W + 0.01, pts[0][1] * H);
    }
    for (let i = 1; i < pts.length; i++) {
      ctx.lineTo(pts[i][0] * W, pts[i][1] * H);
    }
    ctx.stroke();
    ctx.restore();
    let minX = 1; let minY = 1; let maxX = 0; let maxY = 0;
    pts.forEach(([px, py]) => {
      minX = Math.min(minX, px); minY = Math.min(minY, py); maxX = Math.max(maxX, px); maxY = Math.max(maxY, py);
    });
    const hx = lw / 2 / W + 0.002;
    const hy = lw / 2 / H + 0.002;

    return { x: minX - hx, y: minY - hy, w: maxX - minX + hx * 2, h: maxY - minY + hy * 2 };
  };

  const redraw = () => {
    const ctx = ink.getContext('2d');
    ctx.clearRect(0, 0, ink.width, ink.height);
    items().forEach((item) => drawItem(ctx, item, ink.width, ink.height));
  };

  // ------------------------------------------------------------ หน้า PDF

  const renderPage = async () => {
    if (!doc) {
      return;
    }
    if (renderTask) {
      renderTask.cancel();
    }
    const p = await doc.getPage(page);
    const base = p.getViewport({ scale: 1 });
    const cssWidth = Math.min(wrap.clientWidth, 1100);
    const dpr = Math.min(window.devicePixelRatio || 1, 2.5);
    const vp = p.getViewport({ scale: (cssWidth / base.width) * dpr });
    [pdfCanvas, ink].forEach((c) => {
      c.width = Math.floor(vp.width);
      c.height = Math.floor(vp.height);
      c.style.width = cssWidth + 'px';
      c.style.height = Math.floor(vp.height / dpr) + 'px';
    });
    stage.style.width = cssWidth + 'px';
    renderTask = p.render({ canvasContext: pdfCanvas.getContext('2d'), viewport: vp });
    try {
      await renderTask.promise;
    } catch (e) {
      if (e && e.name === 'RenderingCancelledException') {
        return;
      }
      throw e;
    }
    redraw();
    pageInput.value = String(page);
    updateStatus();
  };

  const goTo = (n) => {
    if (!doc) {
      return;
    }
    page = clamp(Number(n) || 1, 1, doc.numPages);
    renderPage();
  };

  // ------------------------------------------------------------ เขียน

  const pointAt = (event) => {
    const rect = ink.getBoundingClientRect();
    return [round(clamp((event.clientX - rect.left) / rect.width, 0, 1)), round(clamp((event.clientY - rect.top) / rect.height, 0, 1))];
  };

  /** รายการบนสุดที่อยู่ใต้จุด (สำหรับลบ/แก้ข้อความ) */
  const hitTest = (pt, onlyText = false) => {
    const list = items();
    const ctx = ink.getContext('2d');
    const W = ink.width;
    const H = ink.height;
    for (let i = list.length - 1; i >= 0; i--) {
      const item = list[i];
      if (item.t === 'text') {
        ctx.save();
        const box = drawItemBox(ctx, item, W, H);
        ctx.restore();
        if (pt[0] >= box.x && pt[0] <= box.x + box.w && pt[1] >= box.y && pt[1] <= box.y + box.h) {
          return i;
        }
      } else if (!onlyText) {
        const tol = Math.max(item.w / 2, 0.008);
        const pts = item.pts;
        for (let k = 0; k < pts.length; k++) {
          const a = pts[k];
          const b = pts[k + 1] || a;
          if (distToSegment(pt, a, b, W / H) <= tol) {
            return i;
          }
        }
      }
    }
    return -1;
  };

  const drawItemBox = (ctx, item, W, H) => {
    const fs = item.s * W;
    ctx.font = `${fs}px ${FONT}`;
    const lines = textLines(item.text);
    const tw = Math.max(...lines.map((l) => ctx.measureText(l).width), fs);
    return { x: item.x, y: item.y, w: (tw + fs * 0.6) / W, h: (fs * 1.35 * lines.length + fs * 0.6) / H };
  };

  /** ระยะจากจุดถึงเส้น (หน่วยสัดส่วนความกว้าง; ratio = W/H ปรับแกน y ให้สเกลเท่ากัน) */
  const distToSegment = (p, a, b, ratio) => {
    const sx = (v) => v;
    const sy = (v) => v / ratio;
    const px = sx(p[0]); const py = sy(p[1]);
    const ax = sx(a[0]); const ay = sy(a[1]);
    const bx = sx(b[0]); const by = sy(b[1]);
    const dx = bx - ax; const dy = by - ay;
    const len = dx * dx + dy * dy;
    const t = len === 0 ? 0 : clamp(((px - ax) * dx + (py - ay) * dy) / len, 0, 1);
    return Math.hypot(px - (ax + t * dx), py - (ay + t * dy));
  };

  const askText = async (initial = '') => {
    if (window.Swal) {
      const r = await Swal.fire({
        title: initial ? 'แก้ไขข้อความ' : 'เพิ่มข้อความข้อเสนอแนะ',
        input: 'textarea',
        inputValue: initial,
        inputAttributes: { maxlength: '1000', 'aria-label': 'ข้อความ' },
        showCancelButton: true,
        showDenyButton: Boolean(initial),
        denyButtonText: 'ลบข้อความนี้',
        confirmButtonText: 'ตกลง',
        cancelButtonText: 'ยกเลิก',
      });
      if (r.isDenied) {
        return '';
      }
      return r.isConfirmed ? String(r.value || '').trim() : null;
    }
    const v = window.prompt('ข้อความข้อเสนอแนะ', initial);
    return v === null ? null : v.trim();
  };

  let drawing = null;
  ink.addEventListener('pointerdown', async (event) => {
    if (!doc || tool === 'hand' || (event.pointerType === 'mouse' && event.button !== 0)) {
      return;
    }
    event.preventDefault();
    const pt = pointAt(event);
    if (tool === 'eraser') {
      const i = hitTest(pt);
      if (i >= 0) {
        items().splice(i, 1);
        redraw();
        markDirty();
      }
      return;
    }
    if (tool === 'text') {
      const i = hitTest(pt, true);
      if (i >= 0) {
        const item = items()[i];
        const text = await askText(item.text);
        if (text === null) {
          return;
        }
        if (text === '') {
          items().splice(i, 1);
        } else {
          item.text = text.slice(0, 1000);
        }
      } else {
        const text = await askText();
        if (!text) {
          return;
        }
        const item = { t: 'text', x: pt[0], y: pt[1], s: SIZES.text[size], c: color, text: text.slice(0, 1000) };
        items().push(item);
        history.push({ page: String(page), item });
      }
      redraw();
      markDirty();
      return;
    }
    drawing = { t: tool, c: color, w: SIZES[tool][size], pts: [pt] };
    items().push(drawing);
    ink.setPointerCapture(event.pointerId);
    redraw();
  });
  ink.addEventListener('pointermove', (event) => {
    if (!drawing) {
      return;
    }
    event.preventDefault();
    const pt = pointAt(event);
    const last = drawing.pts[drawing.pts.length - 1];
    if (Math.abs(pt[0] - last[0]) + Math.abs(pt[1] - last[1]) < 0.0015) {
      return;
    }
    // ไฮไลต์: เส้นตรงแนวนอนตามการลาก (อ่านง่ายกว่าเส้นมือ) ปากกา: ตามมือ
    if (drawing.t === 'hl' && drawing.pts.length >= 1) {
      drawing.pts = [drawing.pts[0], [pt[0], drawing.pts[0][1] + (pt[1] - drawing.pts[0][1]) * (event.shiftKey ? 0 : 1)]];
    } else if (drawing.pts.length < 5000) {
      drawing.pts.push(pt);
    }
    redraw();
  });
  const endDraw = () => {
    if (!drawing) {
      return;
    }
    history.push({ page: String(page), item: drawing });
    drawing = null;
    markDirty();
  };
  ink.addEventListener('pointerup', endDraw);
  ink.addEventListener('pointercancel', endDraw);

  // ------------------------------------------------------------ เครื่องมือ

  const setTool = (name) => {
    tool = name;
    document.querySelectorAll('[data-annot-tool]').forEach((b) => {
      const on = b.dataset.annotTool === name;
      b.classList.toggle('active', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    stage.dataset.tool = name;
  };
  document.querySelectorAll('[data-annot-tool]').forEach((b) => b.addEventListener('click', () => setTool(b.dataset.annotTool)));
  document.querySelectorAll('[data-annot-color]').forEach((b) => b.addEventListener('click', () => {
    color = b.dataset.annotColor;
    document.querySelectorAll('[data-annot-color]').forEach((s) => {
      s.classList.toggle('active', s === b);
      s.setAttribute('aria-pressed', s === b ? 'true' : 'false');
    });
  }));
  $('[data-annot-size]').addEventListener('change', (e) => { size = clamp(Number(e.target.value) - 1, 0, 2); });
  $('[data-annot-undo]').addEventListener('click', () => {
    while (history.length) {
      const last = history.pop();
      const list = pages[last.page] || [];
      const i = list.indexOf(last.item);
      if (i >= 0) {
        list.splice(i, 1);
        if (last.page !== String(page)) {
          goTo(Number(last.page));
        } else {
          redraw();
        }
        markDirty();
        return;
      }
    }
  });
  $('[data-annot-clear]').addEventListener('click', async () => {
    if (items().length === 0) {
      return;
    }
    const ok = window.Swal
      ? (await Swal.fire({ icon: 'warning', title: `ล้างข้อเสนอแนะทั้งหมดในหน้า ${page}?`, showCancelButton: true, confirmButtonText: 'ล้างหน้านี้', cancelButtonText: 'ยกเลิก' })).isConfirmed
      : window.confirm(`ล้างข้อเสนอแนะทั้งหมดในหน้า ${page}?`);
    if (ok) {
      pages[String(page)] = [];
      redraw();
      markDirty();
    }
  });
  $('[data-annot-prev]').addEventListener('click', () => goTo(page - 1));
  $('[data-annot-next]').addEventListener('click', () => goTo(page + 1));
  pageInput.addEventListener('change', () => goTo(pageInput.value));
  let resizeTimer = null;
  window.addEventListener('resize', () => {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(renderPage, 200);
  });
  window.addEventListener('beforeunload', (event) => {
    if (dirty && !saving) {
      event.preventDefault();
      event.returnValue = '';
    }
  });

  // ------------------------------------------------------------ บันทึก

  /** ภาพโปร่งใสเฉพาะส่วนที่เขียนของหน้า (ความละเอียด ~2 เท่าของขนาดจริง) */
  const exportPage = async (pageNo, list) => {
    const p = await doc.getPage(pageNo);
    const base = p.getViewport({ scale: 1 });
    const W = Math.min(2400, Math.round(base.width * 2));
    const H = Math.round(W * base.height / base.width);
    const full = document.createElement('canvas');
    full.width = W;
    full.height = H;
    const ctx = full.getContext('2d');
    let box = null;
    list.forEach((item) => {
      const b = drawItem(ctx, item, W, H);
      if (b) {
        box = box ? {
          x: Math.min(box.x, b.x), y: Math.min(box.y, b.y),
          r: Math.max(box.r, b.x + b.w), b: Math.max(box.b, b.y + b.h),
        } : { x: b.x, y: b.y, r: b.x + b.w, b: b.y + b.h };
      }
    });
    if (!box) {
      return null;
    }
    const x = clamp(box.x, 0, 1);
    const y = clamp(box.y, 0, 1);
    const w = clamp(box.r, 0, 1) - x;
    const h = clamp(box.b, 0, 1) - y;
    if (w <= 0 || h <= 0) {
      return null;
    }
    const px = Math.floor(x * W);
    const py = Math.floor(y * H);
    const pw = Math.max(1, Math.min(W - px, Math.ceil(w * W) + 1));
    const ph = Math.max(1, Math.min(H - py, Math.ceil(h * H) + 1));
    const crop = document.createElement('canvas');
    crop.width = pw;
    crop.height = ph;
    crop.getContext('2d').drawImage(full, px, py, pw, ph, 0, 0, pw, ph);

    return { page: pageNo, x: round(px / W), y: round(py / H), w: round(pw / W), h: round(ph / H), png: crop.toDataURL('image/png') };
  };

  form.addEventListener('submit', async (event) => {
    if (saving) {
      return;
    }
    event.preventDefault();
    if (!doc) {
      return;
    }
    saving = true;
    saveBtn.disabled = true;
    const label = saveBtn.innerHTML;
    saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>กำลังบันทึก…';
    try {
      if (document.fonts && document.fonts.load) {
        await document.fonts.load(`20px Sarabun`);
      }
      const images = [];
      const clean = {};
      for (const [p, list] of Object.entries(pages)) {
        const n = Number(p);
        if (list.length === 0 || n < 1 || n > doc.numPages) {
          continue;
        }
        clean[p] = list;
        const img = await exportPage(n, list);
        if (img) {
          images.push(img);
        }
      }
      form.querySelector('input[name="data"]').value = JSON.stringify({ pages: clean });
      form.querySelector('input[name="images"]').value = JSON.stringify(images);
      form.submit();
    } catch (e) {
      saving = false;
      saveBtn.disabled = false;
      saveBtn.innerHTML = label;
      if (window.Swal) {
        Swal.fire({ icon: 'error', title: 'บันทึกไม่สำเร็จ', text: String(e && e.message ? e.message : e) });
      } else {
        window.alert('บันทึกไม่สำเร็จ');
      }
    }
  });

  // ------------------------------------------------------------ เริ่มต้น

  setTool('pen');
  pdfjsLib.getDocument({ url: cfg.pdf, withCredentials: true }).promise.then((d) => {
    doc = d;
    countEl.textContent = String(d.numPages);
    pageInput.max = String(d.numPages);
    saveBtn.disabled = !dirty && total() === 0;
    // มีข้อเสนอแนะเดิม: บันทึกซ้ำได้ (เช่น หลังลบบางรายการ)
    if (total() > 0) {
      saveBtn.disabled = false;
    }
    return renderPage();
  }).catch((e) => {
    setStatus('เปิดไฟล์ PDF ไม่ได้: ' + (e && e.message ? e.message : e));
  });
})();
