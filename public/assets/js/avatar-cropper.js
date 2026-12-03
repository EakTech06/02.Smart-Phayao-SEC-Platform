/**
 * ครอปรูปโปรไฟล์ก่อนบันทึก (หน้าโปรไฟล์ของฉัน)
 * เลือกไฟล์ → เปิด modal ให้ลาก/ซูม (เมาส์ นิ้ว แป้นพิมพ์) ในกรอบสี่เหลี่ยมจัตุรัส
 * → ยืนยันแล้วแทนไฟล์ใน input ด้วย JPEG 512×512 ที่ครอปแล้ว
 * ถ้าเบราว์เซอร์แทนไฟล์ไม่ได้ ระบบฝั่งเซิร์ฟเวอร์จะครอปกึ่งกลางให้อัตโนมัติ
 */
(() => {
  const input = document.getElementById('avatarInput');
  const modalEl = document.getElementById('avatarCropModal');
  if (!input || !modalEl || !window.bootstrap) {
    return;
  }

  const OUTPUT = 512;
  const MAX_SOURCE = 15 * 1024 * 1024;
  const MAX_ZOOM = 4;

  const preview = document.getElementById('avatarPreview');
  const fallback = document.getElementById('avatarFallback');
  const removeBox = document.getElementById('removeAvatar');
  const stage = modalEl.querySelector('[data-crop-stage]');
  const img = modalEl.querySelector('[data-crop-image]');
  const zoom = modalEl.querySelector('[data-crop-zoom]');
  const resetBtn = modalEl.querySelector('[data-crop-reset]');
  const applyBtn = modalEl.querySelector('[data-crop-apply]');
  const zoomBtns = modalEl.querySelectorAll('[data-crop-zoom-step]');
  const modal = bootstrap.Modal.getOrCreateInstance(modalEl);

  const originalPreview = preview ? preview.getAttribute('src') : '';
  const originalHidden = preview ? preview.classList.contains('d-none') : true;

  let objectUrl = null;
  let applied = false;
  // สถานะ: v = ขนาดกรอบ (px), base = สเกลต่ำสุดที่ภาพเต็มกรอบ, z = ตัวคูณซูม, x/y = มุมซ้ายบนของภาพในกรอบ
  const s = { w: 0, h: 0, v: 0, base: 1, z: 1, x: 0, y: 0 };
  const pointers = new Map();
  let pinch = null;

  const notify = (msg) => {
    if (window.Swal) {
      Swal.fire({ icon: 'warning', text: msg, confirmButtonText: 'ตกลง' });
    } else {
      alert(msg);
    }
  };

  const scale = () => s.base * s.z;

  const clamp = () => {
    const dw = s.w * scale();
    const dh = s.h * scale();
    s.x = Math.min(0, Math.max(s.v - dw, s.x));
    s.y = Math.min(0, Math.max(s.v - dh, s.y));
  };

  const render = () => {
    clamp();
    img.style.width = `${s.w * scale()}px`;
    img.style.height = `${s.h * scale()}px`;
    img.style.transform = `translate(${s.x}px, ${s.y}px)`;
    zoom.value = String(s.z);
    zoom.setAttribute('aria-valuetext', `${Math.round(s.z * 100)}%`);
  };

  /** ซูมโดยคงจุด (cx, cy) ในกรอบไว้ที่เดิม */
  const zoomTo = (z, cx = s.v / 2, cy = s.v / 2) => {
    const nz = Math.min(MAX_ZOOM, Math.max(1, z));
    const before = scale();
    const ix = (cx - s.x) / before;
    const iy = (cy - s.y) / before;
    s.z = nz;
    s.x = cx - ix * scale();
    s.y = cy - iy * scale();
    render();
  };

  const reset = () => {
    s.z = 1;
    s.x = (s.v - s.w * s.base) / 2;
    s.y = (s.v - s.h * s.base) / 2;
    render();
  };

  const measure = () => {
    const v = stage.clientWidth;
    if (!v || !s.w) {
      return;
    }
    // คงตำแหน่งสัมพัทธ์เมื่อขนาดกรอบเปลี่ยน (หมุนจอ/ย่อหน้าต่าง)
    const ratio = s.v ? v / s.v : 1;
    s.x *= ratio;
    s.y *= ratio;
    s.v = v;
    s.base = v / Math.min(s.w, s.h);
    render();
  };

  const restorePreview = () => {
    if (!preview) {
      return;
    }
    preview.setAttribute('src', originalPreview || '');
    preview.classList.toggle('d-none', originalHidden);
    fallback?.classList.toggle('d-none', !originalHidden);
  };

  const showPreview = (src) => {
    if (!preview) {
      return;
    }
    preview.src = src;
    preview.classList.remove('d-none');
    fallback?.classList.add('d-none');
  };

  input.addEventListener('change', () => {
    const file = input.files && input.files[0];
    if (!file || applied) {
      applied = false;
      return;
    }
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
      notify('รองรับเฉพาะไฟล์ภาพ JPG, PNG หรือ WebP เท่านั้น');
      input.value = '';
      restorePreview();
      return;
    }
    if (file.size > MAX_SOURCE) {
      notify('ไฟล์ภาพต้นฉบับต้องไม่เกิน 15MB');
      input.value = '';
      restorePreview();
      return;
    }
    if (objectUrl) {
      URL.revokeObjectURL(objectUrl);
    }
    objectUrl = URL.createObjectURL(file);
    img.onload = () => {
      s.w = img.naturalWidth;
      s.h = img.naturalHeight;
      s.v = 0;
      modal.show();
    };
    img.onerror = () => {
      notify('ไม่สามารถเปิดไฟล์ภาพนี้ได้');
      input.value = '';
    };
    img.src = objectUrl;
  });

  modalEl.addEventListener('shown.bs.modal', () => {
    s.v = 0;
    measure();
    reset();
    stage.focus();
  });

  modalEl.addEventListener('hidden.bs.modal', () => {
    if (!applied) {
      // ยกเลิก = ไม่เปลี่ยนรูป
      input.value = '';
      restorePreview();
    }
    applied = false;
    pointers.clear();
    pinch = null;
  });

  window.addEventListener('resize', () => {
    if (modalEl.classList.contains('show')) {
      measure();
    }
  });

  // ---- ลากด้วยเมาส์/นิ้ว, บีบนิ้วเพื่อซูม ----
  const local = (e) => {
    const r = stage.getBoundingClientRect();
    return { x: e.clientX - r.left, y: e.clientY - r.top };
  };

  stage.addEventListener('pointerdown', (e) => {
    stage.setPointerCapture(e.pointerId);
    pointers.set(e.pointerId, local(e));
    if (pointers.size === 2) {
      const [a, b] = [...pointers.values()];
      pinch = { dist: Math.hypot(a.x - b.x, a.y - b.y), z: s.z };
    }
  });

  stage.addEventListener('pointermove', (e) => {
    if (!pointers.has(e.pointerId)) {
      return;
    }
    const prev = pointers.get(e.pointerId);
    const cur = local(e);
    pointers.set(e.pointerId, cur);
    if (pointers.size === 1) {
      s.x += cur.x - prev.x;
      s.y += cur.y - prev.y;
      render();
    } else if (pointers.size === 2 && pinch) {
      const [a, b] = [...pointers.values()];
      const dist = Math.hypot(a.x - b.x, a.y - b.y);
      if (pinch.dist > 0) {
        zoomTo(pinch.z * (dist / pinch.dist), (a.x + b.x) / 2, (a.y + b.y) / 2);
      }
    }
  });

  const endPointer = (e) => {
    pointers.delete(e.pointerId);
    if (pointers.size < 2) {
      pinch = null;
    }
  };
  stage.addEventListener('pointerup', endPointer);
  stage.addEventListener('pointercancel', endPointer);

  stage.addEventListener('wheel', (e) => {
    e.preventDefault();
    const p = local(e);
    zoomTo(s.z * (e.deltaY < 0 ? 1.1 : 1 / 1.1), p.x, p.y);
  }, { passive: false });

  // ---- แป้นพิมพ์: ลูกศรเลื่อน, + / - ซูม, 0 คืนค่าเริ่มต้น, Enter ยืนยัน ----
  stage.addEventListener('keydown', (e) => {
    const step = e.shiftKey ? 40 : 10;
    const moves = { ArrowLeft: [step, 0], ArrowRight: [-step, 0], ArrowUp: [0, step], ArrowDown: [0, -step] };
    if (moves[e.key]) {
      s.x += moves[e.key][0];
      s.y += moves[e.key][1];
      render();
    } else if (e.key === '+' || e.key === '=') {
      zoomTo(s.z + 0.1);
    } else if (e.key === '-' || e.key === '_') {
      zoomTo(s.z - 0.1);
    } else if (e.key === '0') {
      reset();
    } else if (e.key === 'Enter') {
      applyBtn.click();
    } else {
      return;
    }
    e.preventDefault();
  });

  zoom.addEventListener('input', () => zoomTo(parseFloat(zoom.value)));
  zoomBtns.forEach((btn) => btn.addEventListener('click', () => zoomTo(s.z + parseFloat(btn.dataset.cropZoomStep))));
  resetBtn.addEventListener('click', reset);

  // ---- ยืนยัน: วาดส่วนที่เลือกลง canvas 512×512 แล้วแทนไฟล์ใน input ----
  applyBtn.addEventListener('click', () => {
    const k = scale();
    const sx = -s.x / k;
    const sy = -s.y / k;
    const side = s.v / k;
    const canvas = document.createElement('canvas');
    canvas.width = OUTPUT;
    canvas.height = OUTPUT;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, OUTPUT, OUTPUT);
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(img, sx, sy, side, side, 0, 0, OUTPUT, OUTPUT);

    canvas.toBlob((blob) => {
      if (!blob) {
        notify('ครอปรูปไม่สำเร็จ ระบบจะใช้รูปเดิมและตัดกึ่งกลางให้อัตโนมัติ');
        applied = true;
        modal.hide();
        return;
      }
      let replaced = false;
      try {
        const dt = new DataTransfer();
        dt.items.add(new File([blob], 'avatar.jpg', { type: 'image/jpeg' }));
        applied = true; // กัน change event จากการแทนไฟล์
        input.files = dt.files;
        replaced = input.files.length === 1 && input.files[0].name === 'avatar.jpg';
      } catch (err) {
        replaced = false;
      }
      applied = true;
      if (removeBox) {
        removeBox.checked = false;
      }
      if (replaced) {
        showPreview(canvas.toDataURL('image/jpeg', 0.9));
      } else {
        // เบราว์เซอร์เก่า: ส่งไฟล์ต้นฉบับ เซิร์ฟเวอร์จะตัดกึ่งกลางเป็นสี่เหลี่ยมจัตุรัสให้
        showPreview(objectUrl);
      }
      modal.hide();
    }, 'image/jpeg', 0.9);
  });
})();
