/*
 * บริการกลาง: สร้าง QR Code — ตัวอย่างแบบ Real-time, อัปโหลดโลโก้, ดาวน์โหลด PNG/SVG/PDF
 * QR ทุกภาพสร้างที่เซิร์ฟเวอร์ (QrCodeService) หน้านี้ส่งฟอร์มไปขอตัวอย่าง/ไฟล์ผ่าน fetch
 */
(() => {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('qr-form');
    if (!form) return;

    const $ = (id) => document.getElementById(id);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const typeInput = $('q-qr_type');
    const preview = $('qr-preview');
    const meta = $('qr-meta');
    const warningsBox = $('qr-warnings');
    const formError = $('qr-form-error');
    const loading = $('qr-loading');
    const downloadBtn = $('qr-download');
    const logoToken = $('q-logo_token');
    const Notify = window.NotificationService;

    let timer = null;
    let controller = null;
    let seq = 0;
    let ready = false; // ตัวอย่างล่าสุดสร้างสำเร็จ (ดาวน์โหลดได้)
    const touched = new Set();

    const headers = () => ({ 'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' });

    // ---------------------------------------------------------------- ประเภท
    const panels = form.querySelectorAll('[data-type-panel]');
    const typeButtons = form.querySelectorAll('[data-qr-type]');
    const setType = (type) => {
      typeInput.value = type;
      typeButtons.forEach((b) => {
        const on = b.dataset.qrType === type;
        b.classList.toggle('active', on);
        b.setAttribute('aria-checked', on ? 'true' : 'false');
      });
      panels.forEach((p) => { p.hidden = p.dataset.typePanel !== type; });
      const label = form.querySelector(`[data-qr-type="${type}"] .small`);
      $('qr-type-label').textContent = label ? label.textContent : '';
      touched.clear();
      clearErrors();
      schedule(0);
    };
    typeButtons.forEach((b) => b.addEventListener('click', () => setType(b.dataset.qrType)));

    // ---------------------------------------------------------------- Static / Dynamic
    const dynamicTypes = (form.dataset.dynamicTypes || '').split(' ').filter(Boolean);
    const hasRecord = form.dataset.hasRecord === '1';
    const hiddenMode = form.querySelector('input[type="hidden"][name="mode"]'); // หน้าแก้ไข: โหมดล็อกไว้
    const dynamicNote = $('qr-dynamic-note');
    const currentMode = () => (hiddenMode ? hiddenMode.value : (form.querySelector('input[name="mode"]:checked')?.value || 'static'));
    const isDynamic = () => currentMode() === 'dynamic';

    function updateDynamicNote(scanUrl) {
      if (!dynamicNote) return;
      dynamicNote.classList.toggle('d-none', !isDynamic());
      if (!isDynamic()) return;
      const url = scanUrl || dynamicNote.dataset.savedUrl;
      dynamicNote.textContent = url
        ? `URL ในภาพ QR: ${url} → ระบบนับการสแกนแล้วพาไปยังปลายทางที่กรอก`
        : 'ภาพตัวอย่างใช้รหัสจำลอง รหัส URL กลางจริงสร้างเมื่อกดบันทึก · บันทึกแล้วจึงดาวน์โหลดได้';
    }

    function syncMode() {
      const dyn = isDynamic();
      typeButtons.forEach((b) => {
        const ok = !dyn || b.dataset.dynamicOk === '1';
        b.disabled = !ok;
      });
      $('qr-dynamic-types-hint')?.classList.toggle('d-none', !dyn);
      $('qr-base-local')?.classList.toggle('d-none', !dyn);
      updateDynamicNote(null);
      setReady(ready);
      if (dyn && !dynamicTypes.includes(typeInput.value)) setType('url');
    }
    form.querySelectorAll('input[name="mode"][type="radio"]').forEach((r) => r.addEventListener('change', syncMode));

    // ---------------------------------------------------------------- ข้อผิดพลาด
    function clearErrors() {
      form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
      form.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });
      formError.classList.add('d-none');
      formError.textContent = '';
    }

    /** แสดงข้อผิดพลาดเฉพาะช่องที่ผู้ใช้แตะแล้ว (force = แสดงทุกช่อง เช่น ตอนกดปุ่ม) */
    function showErrors(errors, force) {
      clearErrors();
      const general = [];
      Object.entries(errors || {}).forEach(([name, messages]) => {
        const msg = Array.isArray(messages) ? messages[0] : String(messages);
        const input = form.querySelector(`[name="${CSS.escape(name)}"]`) || (name === 'logo' ? $('q-logo') : null);
        const feedback = form.querySelector(`[data-error-for="${CSS.escape(name)}"]`);
        if (input && feedback && input.type !== 'hidden') {
          if (force || touched.has(name) || name === 'logo') {
            input.classList.add('is-invalid');
            feedback.textContent = msg;
          }
        } else {
          general.push(msg);
        }
      });
      if (general.length) {
        formError.textContent = general.join(' ');
        formError.classList.remove('d-none');
      }
    }

    // ---------------------------------------------------------------- ตัวอย่าง
    function placeholder(text) {
      preview.classList.remove('is-stale');
      preview.replaceChildren();
      const div = document.createElement('div');
      div.className = 'qr-placeholder text-center text-body-secondary p-4';
      const icon = document.createElement('i');
      icon.className = 'bi bi-qr-code fs-1 d-block mb-2';
      div.append(icon, document.createTextNode(text));
      preview.append(div);
    }

    function renderWarnings(list) {
      warningsBox.replaceChildren();
      (list || []).forEach((text) => {
        const div = document.createElement('div');
        div.className = 'alert alert-warning small py-2 mb-2';
        div.setAttribute('role', 'alert');
        const icon = document.createElement('i');
        icon.className = 'bi bi-exclamation-triangle me-1';
        div.append(icon, document.createTextNode(text));
        warningsBox.append(div);
      });
    }

    function setReady(on) {
      ready = on;
      // Dynamic ที่ยังไม่บันทึก: ภาพใช้รหัสจำลอง จึงยังดาวน์โหลดไม่ได้
      const blocked = isDynamic() && !hasRecord;
      downloadBtn.disabled = !on || blocked;
      downloadBtn.title = blocked ? 'บันทึก Dynamic QR ก่อนจึงจะดาวน์โหลดได้' : '';
    }

    function schedule(delay = 350) {
      clearTimeout(timer);
      timer = setTimeout(() => refresh(false), delay);
    }

    async function refresh(force) {
      if (controller) controller.abort();
      controller = new AbortController();
      const mySeq = ++seq;
      loading.classList.remove('d-none');
      try {
        const res = await fetch(form.dataset.previewUrl, { method: 'POST', body: new FormData(form), headers: headers(), signal: controller.signal });
        const json = await res.json().catch(() => null);
        if (mySeq !== seq) return;
        if (res.ok && json && json.status === 'success') {
          clearErrors();
          // SVG สร้างโดยเซิร์ฟเวอร์จากค่าที่ตรวจแล้ว (ไม่มีข้อความจากผู้ใช้ในภาพนอกจาก aria-label ที่ escape แล้ว)
          const doc = new DOMParser().parseFromString(json.data.svg, 'image/svg+xml');
          const svg = doc.documentElement;
          if (svg && svg.nodeName.toLowerCase() === 'svg') {
            preview.classList.remove('is-stale');
            preview.replaceChildren(document.importNode(svg, true));
          }
          meta.textContent = `เวอร์ชัน ${json.data.version} · ${json.data.modules}×${json.data.modules} โมดูล · ระดับ ${json.data.level} · ข้อมูล ${json.data.bytes.toLocaleString('th-TH')} ไบต์`;
          renderWarnings(json.data.warnings);
          updateDynamicNote(json.data.scan_url);
          setReady(true);
          updatePrintSize();
          return;
        }
        setReady(false);
        renderWarnings([]);
        meta.innerHTML = '&nbsp;';
        if (res.status === 422 && json) {
          showErrors(json.data, force);
          if (preview.querySelector('svg')) preview.classList.add('is-stale');
          else placeholder('กรอกข้อมูลด้านซ้ายเพื่อดูตัวอย่าง QR Code');
          if (force) Notify?.warning('กรุณาตรวจสอบข้อมูลที่กรอก');
        } else if (res.status === 419) {
          Notify?.error('เซสชันหมดอายุ กรุณาโหลดหน้านี้ใหม่');
        } else {
          placeholder('สร้างตัวอย่างไม่สำเร็จ');
          if (force) Notify?.error((json && json.message) || 'ไม่สามารถสร้าง QR Code ได้');
        }
      } catch (e) {
        if (e.name !== 'AbortError' && mySeq === seq) {
          setReady(false);
          placeholder('เชื่อมต่อเซิร์ฟเวอร์ไม่ได้');
          if (force) Notify?.error('เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ กรุณาลองใหม่');
        }
      } finally {
        if (mySeq === seq) loading.classList.add('d-none');
      }
    }

    // ตัวเลือกดาวน์โหลดไม่ต้องสร้างตัวอย่างใหม่
    const noPreview = new Set(['file_name', 'format', 'size_px', 'dpi', 'pdf_mm', 'pdf_page', 'name', 'description']);
    const onEdit = (e) => {
      const name = e.target.name;
      if (!name || noPreview.has(name)) return;
      touched.add(name);
      schedule(e.type === 'change' ? 0 : 350);
    };
    form.addEventListener('input', onEdit);
    form.addEventListener('change', onEdit);
    form.addEventListener('submit', (e) => e.preventDefault());

    $('qr-generate').addEventListener('click', () => refresh(true));

    // ---------------------------------------------------------------- ตัวช่วยในฟอร์ม
    const wifiEnc = $('q-wifi_encryption');
    const syncWifi = () => form.querySelectorAll('.js-wifi-pass').forEach((el) => el.classList.toggle('d-none', wifiEnc.value === 'nopass'));
    wifiEnc.addEventListener('change', syncWifi);
    syncWifi();

    $('qr-wifi-toggle').addEventListener('click', () => {
      const input = $('q-wifi_password');
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      $('qr-wifi-toggle').firstElementChild.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    });

    const text = $('q-text');
    text.addEventListener('input', () => { $('qr-text-count').textContent = text.value.length.toLocaleString('th-TH'); });

    const cornerCustom = $('q-corner_custom');
    const cornerColor = $('q-corner_color');
    const syncCorner = () => {
      cornerColor.disabled = !cornerCustom.checked;
      if (!cornerCustom.checked) cornerColor.value = $('q-fg_color').value;
    };
    cornerCustom.addEventListener('change', syncCorner);
    $('q-fg_color').addEventListener('input', syncCorner);

    const bgTransparent = $('q-bg_transparent');
    bgTransparent.addEventListener('change', () => { $('q-bg_color').disabled = bgTransparent.checked; });

    form.querySelectorAll('.qr-preset').forEach((b) => b.addEventListener('click', () => {
      $('q-fg_color').value = b.dataset.fg;
      $('q-bg_color').value = b.dataset.bg;
      bgTransparent.checked = false;
      $('q-bg_color').disabled = false;
      syncCorner();
      schedule(0);
    }));

    const ratio = $('q-logo_ratio');
    ratio.addEventListener('input', () => { $('qr-logo-ratio-val').textContent = `${ratio.value}%`; });
    const margin = $('q-margin');
    margin.addEventListener('input', () => { $('qr-margin-val').textContent = margin.value; });

    // ---------------------------------------------------------------- ตัวเลือกดาวน์โหลด
    const formatPanels = form.querySelectorAll('[data-format-panel]');
    const currentFormat = () => form.querySelector('input[name="format"]:checked')?.value || 'png';
    const syncFormat = () => {
      const f = currentFormat();
      formatPanels.forEach((p) => { p.hidden = !p.dataset.formatPanel.split(' ').includes(f); });
    };
    form.querySelectorAll('input[name="format"]').forEach((r) => r.addEventListener('change', syncFormat));
    syncFormat();

    function updatePrintSize() {
      const px = Number($('q-size_px').value);
      const dpi = Number($('q-dpi').value);
      const cm = (px / dpi) * 2.54;
      $('qr-print-size').textContent = `เมื่อพิมพ์ที่ ${dpi} DPI ได้ขนาดประมาณ ${cm.toLocaleString('th-TH', { maximumFractionDigits: 1 })} × ${cm.toLocaleString('th-TH', { maximumFractionDigits: 1 })} ซม.`;
    }
    $('q-size_px').addEventListener('change', updatePrintSize);
    $('q-dpi').addEventListener('change', updatePrintSize);
    updatePrintSize();

    const filenameFrom = (res, fallback) => {
      const cd = res.headers.get('Content-Disposition') || '';
      const star = cd.match(/filename\*=UTF-8''([^;]+)/i);
      if (star) {
        try { return decodeURIComponent(star[1]); } catch (e) { /* ใช้ชื่อสำรอง */ }
      }
      const plain = cd.match(/filename="([^"]+)"/i);
      return plain ? plain[1] : fallback;
    };

    downloadBtn.addEventListener('click', async () => {
      if (!ready) return;
      downloadBtn.disabled = true;
      Notify?.loading('กำลังสร้างไฟล์...');
      try {
        const res = await fetch(form.dataset.downloadUrl, { method: 'POST', body: new FormData(form), headers: headers() });
        const type = res.headers.get('Content-Type') || '';
        if (!res.ok || type.includes('application/json')) {
          const json = await res.json().catch(() => null);
          Notify?.close();
          if (res.status === 422 && json) {
            showErrors(json.data, true);
            Notify?.warning('กรุณาตรวจสอบข้อมูลที่กรอก');
          } else {
            Notify?.error(res.status === 419 ? 'เซสชันหมดอายุ กรุณาโหลดหน้านี้ใหม่' : 'ดาวน์โหลดไม่สำเร็จ กรุณาลองใหม่');
          }
          return;
        }
        const blob = await res.blob();
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = filenameFrom(res, `qrcode.${currentFormat()}`);
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(link.href), 10000);
        Notify?.close();
        Notify?.success(`ดาวน์โหลด ${link.download} เรียบร้อยแล้ว`);
      } catch (e) {
        Notify?.close();
        Notify?.error('เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ กรุณาลองใหม่');
      } finally {
        setReady(ready);
      }
    });

    // ---------------------------------------------------------------- โลโก้
    const logoInput = $('q-logo');
    const logoBox = $('qr-logo-current');
    const logoThumb = $('qr-logo-thumb');
    const levelSelect = $('q-error_correction');

    logoInput.addEventListener('change', async () => {
      const file = logoInput.files && logoInput.files[0];
      if (!file) return;
      logoInput.classList.remove('is-invalid');
      if (file.size > 2 * 1024 * 1024) {
        showErrors({ logo: ['ไฟล์โลโก้ต้องมีขนาดไม่เกิน 2 MB'] }, true);
        logoInput.value = '';
        return;
      }
      const body = new FormData();
      body.append('logo', file);
      body.append('_csrf', csrf);
      try {
        const res = await fetch(form.dataset.logoUrl, { method: 'POST', body, headers: headers() });
        const json = await res.json().catch(() => null);
        if (!res.ok || !json || json.status !== 'success') {
          showErrors(json && json.data ? json.data : { logo: ['อัปโหลดโลโก้ไม่สำเร็จ'] }, true);
          logoInput.value = '';
          return;
        }
        await removeLogo(false);
        logoToken.value = json.data.token;
        if (logoThumb.src.startsWith('blob:')) URL.revokeObjectURL(logoThumb.src);
        logoThumb.src = URL.createObjectURL(file);
        logoBox.classList.remove('d-none');
        if (['L', 'M'].includes(levelSelect.value)) {
          levelSelect.value = 'H';
          Notify?.info('ปรับระดับการแก้ไขข้อผิดพลาดเป็น H เพื่อให้สแกนได้แม้โลโก้บังบางส่วน');
        }
        schedule(0);
      } catch (e) {
        Notify?.error('อัปโหลดโลโก้ไม่สำเร็จ กรุณาลองใหม่');
      }
    });

    async function removeLogo(refreshPreview) {
      const token = logoToken.value;
      if (!token) return;
      logoToken.value = '';
      logoBox.classList.add('d-none');
      if (logoThumb.src.startsWith('blob:')) URL.revokeObjectURL(logoThumb.src);
      logoThumb.removeAttribute('src');
      fetch(`${form.dataset.logoUrl}/${encodeURIComponent(token)}`, { method: 'DELETE', headers: headers() }).catch(() => {});
      if (refreshPreview) schedule(0);
    }
    $('qr-logo-remove').addEventListener('click', () => {
      logoInput.value = '';
      removeLogo(true);
    });

    // โลโก้เดิมของ QR ที่บันทึกไว้ (หน้าแก้ไข)
    const logoSaved = $('q-logo_saved');
    const logoRemoveFlag = $('q-logo_remove');
    const savedBox = $('qr-logo-saved-box');
    const dropSavedLogo = () => {
      if (!logoSaved.value) return;
      logoSaved.value = '';
      logoRemoveFlag.value = '1';
      savedBox.classList.add('d-none');
    };
    $('qr-logo-saved-remove').addEventListener('click', () => { dropSavedLogo(); schedule(0); });
    logoInput.addEventListener('change', () => { if (logoInput.files && logoInput.files.length) dropSavedLogo(); });

    // ---------------------------------------------------------------- บันทึก
    const saveBtn = $('qr-save');
    if (saveBtn) {
      saveBtn.addEventListener('click', async () => {
        touched.add('name');
        const body = new FormData(form);
        if (form.dataset.saveMethod === 'PUT') body.append('_method', 'PUT');
        saveBtn.disabled = true;
        Notify?.loading('กำลังบันทึก...');
        try {
          const res = await fetch(form.dataset.saveUrl, { method: 'POST', body, headers: headers() });
          const json = await res.json().catch(() => null);
          if (res.ok && json && json.status === 'success') {
            window.location.assign(json.data.redirect);
            return;
          }
          Notify?.close();
          if (res.status === 422 && json) {
            showErrors(json.data, true);
            const first = form.querySelector('.is-invalid');
            if (first) first.scrollIntoView({ behavior: 'smooth', block: 'center' });
            Notify?.warning('กรุณาตรวจสอบข้อมูลที่กรอก');
          } else {
            Notify?.error(res.status === 419 ? 'เซสชันหมดอายุ กรุณาโหลดหน้านี้ใหม่'
              : res.status === 403 ? 'คุณไม่มีสิทธิ์บันทึก QR Code นี้' : 'บันทึกไม่สำเร็จ กรุณาลองใหม่');
          }
        } catch (e) {
          Notify?.close();
          Notify?.error('เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ กรุณาลองใหม่');
        }
        saveBtn.disabled = false;
      });
    }

    // ---------------------------------------------------------------- ค่าเริ่มต้นจาก QR ที่บันทึกไว้ (หน้าแก้ไข)
    const initialEl = document.getElementById('qr-initial');
    if (initialEl) {
      let data = {};
      try { data = JSON.parse(initialEl.textContent || '{}'); } catch (e) { data = {}; }
      Object.entries(data).forEach(([name, value]) => {
        if (['qr_type', 'logo_saved', 'mode', 'record_id'].includes(name)) return;
        const els = form.querySelectorAll(`[name="${CSS.escape(name)}"]`);
        els.forEach((el) => {
          if (el.type === 'checkbox') el.checked = String(value) === '1';
          else if (el.type === 'radio') el.checked = el.value === String(value);
          else el.value = value === null || value === undefined ? '' : String(value);
        });
      });
      if (data.logo_saved) {
        logoSaved.value = data.logo_saved;
        savedBox.classList.remove('d-none');
      }
      $('q-bg_color').disabled = bgTransparent.checked;
      cornerColor.disabled = !cornerCustom.checked;
      $('qr-logo-ratio-val').textContent = `${ratio.value}%`;
      $('qr-margin-val').textContent = margin.value;
      $('qr-text-count').textContent = text.value.length.toLocaleString('th-TH');
      syncWifi();
      syncFormat();
      typeButtons.forEach((b) => b.classList.toggle('active', b.dataset.qrType === data.qr_type));
      setType(data.qr_type || 'url');
    }
    syncMode();
  });
})();
