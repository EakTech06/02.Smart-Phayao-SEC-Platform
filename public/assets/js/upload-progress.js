/*
 * แถบความคืบหน้า % ขณะบันทึกฟอร์มที่แนบไฟล์ (ฟอร์มที่มี data-upload-progress)
 * ขั้นที่ 1 ส่งไฟล์ไปเซิร์ฟเวอร์: วัด % จริงจาก XHR upload progress (0–95%)
 * ขั้นที่ 2 เซิร์ฟเวอร์ตรวจและบันทึกไฟล์: วัด % ไม่ได้ จึงแสดงแถบกำลังทำงาน แล้วเปลี่ยนหน้าเมื่อเสร็จ (100%)
 * ไม่ได้เลือกไฟล์ หรือเบราว์เซอร์ไม่รองรับ → ส่งฟอร์มแบบปกติ
 * เซิร์ฟเวอร์ตอบ JSON: 200 {data: {redirect}} / 422 {data: {field: [msg]}}
 */
(() => {
  'use strict';

  const human = (n) => {
    if (n < 1024) return `${n} B`;
    if (n < 1024 * 1024) return `${(n / 1024).toLocaleString('th-TH', { maximumFractionDigits: 1 })} KB`;
    return `${(n / 1024 / 1024).toLocaleString('th-TH', { maximumFractionDigits: 1 })} MB`;
  };

  function buildBox(form) {
    const box = document.createElement('div');
    box.className = 'upload-progress-box border rounded p-2 mt-2 d-none';
    box.setAttribute('role', 'status');
    box.setAttribute('aria-live', 'polite');
    box.innerHTML = `
      <div class="d-flex justify-content-between align-items-center small mb-1 gap-2">
        <span class="fw-semibold" data-up="stage">กำลังบันทึก…</span>
        <span class="fw-semibold text-nowrap" data-up="percent">0%</span>
      </div>
      <div class="progress" role="progressbar" aria-label="ความคืบหน้าการบันทึก" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-up="progress" style="height: .75rem">
        <div class="progress-bar" data-up="bar" style="width: 0%"></div>
      </div>
      <div class="d-flex justify-content-between align-items-center small text-body-secondary mt-1 gap-2">
        <span data-up="bytes"></span>
        <button type="button" class="btn btn-link btn-sm p-0 text-danger d-none" data-up="cancel">ยกเลิก</button>
      </div>
      <div class="small text-danger mt-1 d-none" data-up="errors"></div>`;
    const anchor = form.querySelector('[data-upload-progress-anchor]');
    if (anchor) anchor.appendChild(box); else form.appendChild(box);
    const q = (k) => box.querySelector(`[data-up="${k}"]`);

    return { box, stage: q('stage'), percent: q('percent'), progress: q('progress'), bar: q('bar'), bytes: q('bytes'), cancel: q('cancel'), errors: q('errors') };
  }

  function attach(form) {
    let ui = null;
    let xhr = null;
    let busy = false;

    const setPercent = (p) => {
      const v = Math.max(0, Math.min(100, Math.round(p)));
      ui.bar.style.width = `${v}%`;
      ui.progress.setAttribute('aria-valuenow', String(v));
      ui.percent.textContent = `${v}%`;
    };
    const setStage = (kind, text) => {
      ui.stage.textContent = text;
      ui.bar.classList.remove('bg-success', 'bg-danger', 'bg-warning', 'progress-bar-striped', 'progress-bar-animated');
      if (kind === 'saving') ui.bar.classList.add('progress-bar-striped', 'progress-bar-animated');
      if (kind === 'done') ui.bar.classList.add('bg-success');
      if (kind === 'error') { ui.bar.classList.add('bg-danger'); ui.percent.textContent = 'ไม่สำเร็จ'; }
      if (kind === 'cancel') { ui.bar.classList.add('bg-warning'); ui.percent.textContent = 'ยกเลิกแล้ว'; }
    };
    const setBusy = (on) => {
      busy = on;
      form.querySelectorAll('button, input[type="submit"]').forEach((el) => {
        if (on) { el.dataset.upWasDisabled = el.disabled ? '1' : ''; el.disabled = true; } else if (el.dataset.upWasDisabled !== undefined) { el.disabled = el.dataset.upWasDisabled === '1'; delete el.dataset.upWasDisabled; }
      });
      ui.cancel.disabled = false;
      ui.cancel.classList.toggle('d-none', !on);
    };
    const clearErrors = () => {
      form.querySelectorAll('.is-invalid[data-up-invalid]').forEach((el) => { el.classList.remove('is-invalid'); delete el.dataset.upInvalid; });
      ui.errors.textContent = '';
      ui.errors.classList.add('d-none');
    };
    const showErrors = (errors) => {
      const msgs = [];
      Object.entries(errors || {}).forEach(([field, list]) => {
        const msg = Array.isArray(list) ? list[0] : String(list);
        msgs.push(msg);
        const el = form.querySelector(`[name="${CSS.escape(field)}"]`);
        if (el) { el.classList.add('is-invalid'); el.dataset.upInvalid = '1'; }
      });
      ui.errors.textContent = msgs.join(' · ');
      ui.errors.classList.toggle('d-none', msgs.length === 0);
      const first = form.querySelector('.is-invalid[data-up-invalid]');
      if (first) first.focus();
    };
    const fail = (msg) => {
      setStage('error', msg);
      ui.bytes.textContent = '';
      window.NotificationService?.error(msg);
      xhr = null;
      setBusy(false);
    };

    form.addEventListener('submit', (event) => {
      if (event.defaultPrevented) return; // เช่น data-confirm ที่ยังไม่ยืนยัน
      const files = Array.from(form.querySelectorAll('input[type="file"]')).flatMap((i) => Array.from(i.files || []));
      if (files.length === 0 || typeof XMLHttpRequest === 'undefined' || typeof FormData === 'undefined') return;
      event.preventDefault();
      if (busy) return;
      ui ??= buildBox(form);

      const total = files.reduce((s, f) => s + f.size, 0);
      const max = Number(form.dataset.maxBytes) || 0;
      clearErrors();
      ui.box.classList.remove('d-none');
      if (max > 0 && total > max) {
        fail(`ไฟล์รวม ${human(total)} เกินกำหนด ${human(max)}`);
        return;
      }

      let body;
      try { body = new FormData(form, event.submitter || undefined); } catch (e) {
        body = new FormData(form);
        if (event.submitter && event.submitter.name) body.append(event.submitter.name, event.submitter.value);
      }
      setPercent(0);
      setStage('uploading', files.length > 1 ? `กำลังส่งไฟล์ ${files.length} ไฟล์…` : `กำลังส่งไฟล์ ${files[0].name}…`);
      ui.bytes.textContent = `0 / ${human(total)}`;
      setBusy(true);

      xhr = new XMLHttpRequest();
      // ปุ่ม name="action" บัง form.action จึงอ่านจาก attribute
      xhr.open('POST', form.getAttribute('action') || window.location.href);
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.responseType = 'json';

      xhr.upload.addEventListener('progress', (e) => {
        if (!e.lengthComputable) return;
        setPercent((e.loaded / e.total) * 95);
        ui.bytes.textContent = `${human(Math.min(e.loaded, total))} / ${human(total)}`;
      });
      xhr.upload.addEventListener('load', () => {
        setPercent(95);
        ui.bytes.textContent = `${human(total)} / ${human(total)}`;
        ui.cancel.classList.add('d-none');
        setStage('saving', 'ส่งไฟล์ครบแล้ว · กำลังตรวจสอบและบันทึก…');
      });
      xhr.addEventListener('load', () => {
        const json = xhr.response;
        if (xhr.status >= 200 && xhr.status < 300 && json && json.status === 'success') {
          setPercent(100);
          setStage('done', 'บันทึกเรียบร้อย');
          busy = false;
          window.location.assign((json.data && json.data.redirect) || window.location.href);
          return;
        }
        if (xhr.status === 422 && json && json.data) {
          showErrors(json.data);
          fail('บันทึกไม่สำเร็จ กรุณาตรวจสอบข้อมูล');
          return;
        }
        const byStatus = { 413: 'ไฟล์มีขนาดใหญ่เกินกว่าที่เซิร์ฟเวอร์รับได้', 419: 'หน้าเว็บหมดอายุ กรุณาโหลดหน้านี้ใหม่', 403: 'คุณไม่มีสิทธิ์บันทึกข้อมูลนี้' };
        fail(byStatus[xhr.status] || (json && json.message) || 'บันทึกไม่สำเร็จ กรุณาลองใหม่');
      });
      xhr.addEventListener('error', () => fail('เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ กรุณาตรวจสอบอินเทอร์เน็ตแล้วลองใหม่'));
      xhr.addEventListener('abort', () => { setStage('cancel', 'ยกเลิกการส่งไฟล์แล้ว'); xhr = null; setBusy(false); });
      ui.cancel.onclick = () => { if (xhr) xhr.abort(); };
      xhr.send(body);
    });

    window.addEventListener('beforeunload', (e) => {
      if (!busy) return;
      e.preventDefault();
      e.returnValue = '';
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-upload-progress]').forEach(attach);
  });
})();
