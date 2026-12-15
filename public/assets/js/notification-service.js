/*
 * ระบบแจ้งเตือนกลาง (Centralized Notification Service) ของ Smart Phayao SEC Platform
 * ใช้ SweetAlert2 เป็นหลัก ถ้าโหลดไม่ได้จะถอยไปใช้ alert()/confirm() ของเบราว์เซอร์
 *
 *   NotificationService.success('บันทึกการแก้ไขเรียบร้อยแล้ว');
 *   NotificationService.error('ไม่สามารถบันทึกข้อมูลได้');
 *   NotificationService.warning('กรุณาตรวจสอบข้อมูลก่อนดำเนินการ');
 *   NotificationService.info('ระบบจะปิดปรับปรุงเวลา 18:00 น.', 'แจ้งให้ทราบ');
 *   NotificationService.loading('กำลังบันทึกข้อมูล...');  ...  NotificationService.close();
 *
 *   if (await ConfirmService.delete({ text: 'คุณต้องการลบข้อมูลนี้ใช่หรือไม่?' })) { form.submit(); }
 *   if (await NotificationService.confirm({ title: 'ระงับบัญชีนี้?', icon: 'warning' })) { ... }
 *   const r = await NotificationService.prompt({ title: 'ข้อความ', value: '', maxlength: 1000 }); // { value } | { deleted } | null
 *
 * ทุกฟังก์ชันรับข้อความเป็น "ข้อความล้วน" (แสดงผ่าน textContent) จึงปลอดภัยจาก XSS
 * การยืนยันฝั่ง JS เป็นเพียง UX — Server ต้องตรวจสิทธิ์และ CSRF ทุกครั้ง
 *
 * Flash Message จาก PHP (Core\Flash) ถูกส่งมาใน <script type="application/json" id="flash-message">
 * และแสดงอัตโนมัติเมื่อโหลดหน้า (ดู templates/notify_assets.php)
 */
(() => {
  'use strict';

  if (window.NotificationService) return; // ป้องกันโหลดซ้ำ

  const DEFAULT_TITLES = {
    success: 'สำเร็จ',
    error: 'เกิดข้อผิดพลาด',
    warning: 'คำเตือน',
    info: 'แจ้งให้ทราบ',
    question: 'ยืนยันการดำเนินการ',
  };

  // ระยะเวลาแสดงผลตามประเภท (ms); null = รอผู้ใช้กดปิด
  const DURATIONS = { success: 2500, info: 4000, warning: null, error: null };

  const BUTTONS = {
    confirm: 'btn btn-primary px-4',
    danger: 'btn btn-danger px-4',
    cancel: 'btn btn-outline-secondary px-4',
  };

  const hasSwal = () => typeof window.Swal !== 'undefined' && typeof window.Swal.fire === 'function';

  const reduceMotion = () => window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const toText = (value) => (value === undefined || value === null ? '' : String(value));

  /*
   * กันแจ้งเตือนซ้อนกัน: SweetAlert2 แสดงได้ทีละหน้าต่าง หน้าต่างใหม่จะแทนที่หน้าต่างเดิม
   * - หน้าต่างที่ต้องให้ผู้ใช้ตอบ (confirm / error / warning) จะไม่ถูกแทนที่ หน้าต่างถัดไปจะรอจนปิด
   * - หน้าต่างที่ปิดเองได้ (success / info / loading) แทนที่ได้ทันที
   */
  let current = null; // { blocking: boolean, done: Promise }

  /*
   * กัน XSS/HTML Injection: SweetAlert2 แสดง title และข้อความบนปุ่มเป็น HTML (มีแค่ text ที่เป็นข้อความล้วน)
   * จึงแปลง title -> titleText, escape ข้อความปุ่ม และตัดตัวเลือกที่รับ HTML ทิ้ง
   * เว้นแต่ผู้เรียกระบุ allowHtml: true เอง (ต้องเป็น HTML ที่เชื่อถือได้เท่านั้น)
   */
  const HTML_KEYS = ['html', 'footer', 'iconHtml', 'closeButtonHtml', 'loaderHtml'];
  const BUTTON_KEYS = ['confirmButtonText', 'cancelButtonText', 'denyButtonText'];
  const ESC = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
  const escapeHtml = (value) => toText(value).replace(/[&<>"']/g, (c) => ESC[c]);
  const sanitize = (options) => {
    const out = { ...options };
    const allow = out.allowHtml === true;
    delete out.allowHtml;
    if (allow) return out;
    if (out.title !== undefined) {
      if (out.titleText === undefined) out.titleText = toText(out.title);
      delete out.title;
    }
    HTML_KEYS.forEach((k) => { delete out[k]; });
    BUTTON_KEYS.forEach((k) => { if (out[k] !== undefined) out[k] = escapeHtml(out[k]); });
    return out;
  };

  const show = (rawOptions, blocking) => {
    const options = sanitize(rawOptions);
    const run = () => {
      const done = window.Swal.fire(options);
      const entry = { blocking, done };
      current = entry;
      done.finally(() => { if (current === entry) current = null; });
      return done;
    };
    if (current && current.blocking && window.Swal.isVisible()) {
      return current.done.then(run, run);
    }
    return run();
  };

  const baseOptions = () => ({
    buttonsStyling: false,
    reverseButtons: true, // ปุ่มยกเลิกอยู่ซ้าย ปุ่มยืนยันอยู่ขวา
    returnFocus: true,
    heightAuto: false, // ไม่ไปแก้ height ของ html/body (layout ใช้ min-height 100vh)
    ...(reduceMotion() ? { showClass: { popup: '' }, hideClass: { popup: '' } } : {}),
    customClass: {
      container: 'sps-swal',
      popup: 'sps-swal-popup',
      actions: 'gap-2',
      confirmButton: BUTTONS.confirm,
      cancelButton: BUTTONS.cancel,
      denyButton: BUTTONS.danger,
    },
  });

  /** รองรับ success('ข้อความ'), success('ข้อความ', 'หัวเรื่อง'), success({ title, text, timer, ... }) */
  const normalize = (type, message, title, extra) => {
    let opts = {};
    if (message && typeof message === 'object') {
      opts = { ...message };
    } else {
      opts = { text: toText(message), title: title === undefined ? undefined : toText(title), ...(extra || {}) };
    }
    if (opts.message !== undefined && opts.text === undefined) opts.text = toText(opts.message);
    delete opts.message;
    // HTML ถูกกรองใน show() เว้นแต่ระบุ allowHtml: true
    if (!opts.title) opts.title = DEFAULT_TITLES[type] || '';
    return opts;
  };

  const notify = (type, message, title, extra) => {
    const opts = normalize(type, message, title, extra);
    // ข้อความยาวให้เวลาอ่านนานขึ้น (สูงสุด 8 วินาที) และหยุดนับเวลาเมื่อชี้เมาส์ค้าง
    const base = DURATIONS[type];
    const timer = opts.timer !== undefined ? opts.timer
      : (typeof base === 'number' ? Math.min(8000, base + Math.max(0, (opts.text || '').length - 30) * 45) : base);
    delete opts.timer;

    if (!hasSwal()) {
      window.alert([opts.title, opts.text].filter(Boolean).join('\n'));
      return Promise.resolve({ isConfirmed: true });
    }

    const autoClose = typeof timer === 'number' && timer > 0;
    return show({
      ...baseOptions(),
      icon: type,
      showConfirmButton: !autoClose, // ไม่แสดงปุ่มเมื่อปิดเองอัตโนมัติ
      confirmButtonText: 'ตกลง',
      timer: autoClose ? timer : undefined,
      timerProgressBar: autoClose,
      didOpen: autoClose ? (popup) => {
        popup.addEventListener('mouseenter', window.Swal.stopTimer);
        popup.addEventListener('mouseleave', window.Swal.resumeTimer);
      } : undefined,
      ...opts,
    }, !autoClose);
  };

  /** กล่องยืนยัน คืน Promise<boolean> — true เมื่อกดยืนยันเท่านั้น (ยกเลิก/Esc/คลิกนอกกรอบ = false) */
  const confirm = (options = {}) => {
    const opts = typeof options === 'string' ? { title: options } : { ...options };
    const danger = Boolean(opts.danger);
    const title = toText(opts.title) || DEFAULT_TITLES.question;
    const text = toText(opts.text !== undefined ? opts.text : opts.message);

    if (!hasSwal()) {
      return Promise.resolve(window.confirm([title, text].filter(Boolean).join('\n')));
    }

    return show({
      ...baseOptions(),
      icon: opts.icon || (danger ? 'warning' : 'question'),
      title,
      text,
      showCancelButton: true,
      confirmButtonText: toText(opts.confirmText) || 'ยืนยัน',
      cancelButtonText: toText(opts.cancelText) || 'ยกเลิก',
      allowHtml: opts.allowHtml === true,
      focusCancel: danger, // งานอันตราย: โฟกัสปุ่มยกเลิกก่อน กด Enter พลาดจะไม่ลบ
      allowOutsideClick: true,
      customClass: {
        ...baseOptions().customClass,
        confirmButton: danger ? BUTTONS.danger : BUTTONS.confirm,
      },
    }, true).then((result) => Boolean(result && result.isConfirmed));
  };

  const confirmDelete = (options = {}) => {
    const opts = typeof options === 'string' ? { text: options } : { ...options };
    return confirm({
      title: 'ยืนยันการลบข้อมูล?',
      text: 'คุณต้องการลบข้อมูลนี้ใช่หรือไม่? เมื่อลบแล้วจะไม่สามารถกู้คืนได้',
      confirmText: 'ยืนยันการลบ',
      cancelText: 'ยกเลิก',
      icon: 'warning',
      ...opts,
      danger: true,
    });
  };

  /** หน้าต่างกำลังดำเนินการ (ปิดด้วย close() หรือเรียก success/error ต่อได้เลย) */
  const loading = (title = 'กำลังดำเนินการ...', text = 'กรุณารอสักครู่') => {
    if (!hasSwal()) return Promise.resolve();
    show({
      ...baseOptions(),
      title: toText(title),
      text: toText(text),
      allowOutsideClick: false,
      allowEscapeKey: false,
      showConfirmButton: false,
      didOpen: () => window.Swal.showLoading(),
    }, false);
    return Promise.resolve();
  };

  /**
   * กล่องรับข้อความ (textarea/text) คืน Promise:
   *   { value: 'ข้อความ' } เมื่อกดตกลง, { deleted: true } เมื่อกดปุ่มลบ (ตั้ง deleteText), null เมื่อยกเลิก
   */
  const prompt = (options = {}) => {
    const opts = typeof options === 'string' ? { title: options } : { ...options };
    const title = toText(opts.title) || 'กรอกข้อความ';
    const initial = toText(opts.value);
    if (!hasSwal()) {
      const v = window.prompt(title, initial);
      return Promise.resolve(v === null ? null : { value: v.trim() });
    }
    return show({
      ...baseOptions(),
      title,
      text: toText(opts.text),
      input: opts.input === 'text' ? 'text' : 'textarea',
      inputValue: initial,
      inputAttributes: { maxlength: String(opts.maxlength || 1000), 'aria-label': toText(opts.label) || title },
      showCancelButton: true,
      showDenyButton: Boolean(opts.deleteText),
      denyButtonText: toText(opts.deleteText),
      confirmButtonText: toText(opts.confirmText) || 'ตกลง',
      cancelButtonText: toText(opts.cancelText) || 'ยกเลิก',
    }, true).then((r) => {
      if (r.isDenied) return { deleted: true };
      return r.isConfirmed ? { value: String(r.value || '').trim() } : null;
    });
  };

  const close = () => {
    if (hasSwal()) window.Swal.close();
  };

  /**
   * แจ้งผลสถานะ HTTP มาตรฐานจาก AJAX: 401 เซสชันหมดอายุ, 419 โทเคนหมดอายุ, 403 ไม่มีสิทธิ์
   * คืน true เมื่อจัดการแล้ว (ผู้เรียกไม่ต้องแจ้งซ้ำ); 401/419 แจ้งครั้งเดียวต่อหน้า แล้วโหลดหน้าใหม่
   */
  let sessionNotified = false;
  const httpStatus = (status) => {
    if (status === 401 || status === 419) {
      if (!sessionNotified) {
        sessionNotified = true;
        const expired = status === 401;
        notify('warning',
          expired ? 'เซสชันหมดอายุ กรุณาเข้าสู่ระบบใหม่' : 'หน้าเว็บหมดอายุ กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง',
          expired ? 'หมดเวลาใช้งาน' : 'หน้าเว็บหมดอายุ',
          { confirmButtonText: expired ? 'เข้าสู่ระบบ' : 'โหลดหน้าใหม่', allowOutsideClick: false })
          .then(() => window.location.reload());
      }
      return true;
    }
    if (status === 403) {
      notify('error', 'คุณไม่มีสิทธิ์ดำเนินการนี้ หากต้องการใช้งานกรุณาติดต่อผู้ดูแลระบบ', 'ไม่มีสิทธิ์เข้าถึง');
      return true;
    }
    return false;
  };

  /**
   * Bootstrap Alert ในหน้า (เทียบเท่า alert_box() ฝั่ง PHP) แทรกไว้บนสุดของ target
   *   NotificationService.alert('#form-alerts', 'warning', 'กรุณากรอกข้อมูลให้ครบ', { replace: true })
   * type: success | danger | warning | info | primary (รับ error เป็น danger) คืน element ที่สร้าง
   */
  const ALERT_ICONS = {
    success: 'check-circle-fill', danger: 'x-octagon-fill', warning: 'exclamation-triangle-fill',
    info: 'info-circle-fill', primary: 'bell-fill',
  };
  const inlineAlert = (target, type, message, options = {}) => {
    const box = typeof target === 'string' ? document.querySelector(target) : target;
    if (!box) return null;
    let kind = type === 'error' ? 'danger' : type;
    if (!ALERT_ICONS[kind]) kind = 'info';
    const dismissible = options.dismissible !== false;
    if (options.replace) box.querySelectorAll(':scope > .alert[data-inline-alert]').forEach((n) => n.remove());

    const el = document.createElement('div');
    el.className = `alert alert-${kind} d-flex align-items-start gap-2${dismissible ? ' alert-dismissible fade show' : ''}`;
    el.dataset.inlineAlert = '';
    if (kind === 'danger' || kind === 'warning') el.setAttribute('role', 'alert');
    else { el.setAttribute('role', 'status'); el.setAttribute('aria-live', 'polite'); }
    const icon = document.createElement('i');
    icon.className = `bi bi-${ALERT_ICONS[kind]} flex-shrink-0 mt-1`;
    icon.setAttribute('aria-hidden', 'true');
    const body = document.createElement('div');
    body.className = 'flex-grow-1 text-break';
    if (options.title) {
      const t = document.createElement('div');
      t.className = 'fw-semibold';
      t.textContent = toText(options.title);
      body.appendChild(t);
    }
    body.appendChild(document.createTextNode(toText(message)));
    el.append(icon, body);
    if (dismissible) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn-close';
      btn.setAttribute('data-bs-dismiss', 'alert');
      btn.setAttribute('aria-label', 'ปิด');
      el.appendChild(btn);
    }
    box.prepend(el);
    return el;
  };

  /** แสดง Flash Message ที่ PHP ส่งมา: { type, title, message } */
  const flash = (payload) => {
    if (!payload || typeof payload !== 'object') return Promise.resolve();
    const type = ['success', 'error', 'warning', 'info'].includes(payload.type) ? payload.type : 'info';
    return notify(type, toText(payload.message), toText(payload.title) || undefined);
  };

  const NotificationService = {
    success: (message, title, options) => notify('success', message, title, options),
    error: (message, title, options) => notify('error', message, title, options),
    warning: (message, title, options) => notify('warning', message, title, options),
    info: (message, title, options) => notify('info', message, title, options),
    confirm,
    delete: confirmDelete,
    prompt,
    loading,
    close,
    flash,
    httpStatus,
    alert: inlineAlert,
  };

  const ConfirmService = {
    confirm,
    delete: confirmDelete,
    /** ยืนยันแล้วจึงส่งฟอร์ม (ใช้ requestSubmit เพื่อให้ HTML validation และ submitter ทำงาน) */
    submit: async (form, options = {}, submitter = null) => {
      const ok = await (options.danger || options.delete ? confirmDelete(options) : confirm(options));
      if (!ok || !form) return false;
      form.dataset.confirmed = '1';
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
      } else {
        form.submit();
      }
      return true;
    },
  };

  window.NotificationService = Object.freeze(NotificationService);
  window.ConfirmService = Object.freeze(ConfirmService);

  // ------------------------------------------------------------ Flash Message จาก PHP
  const showFlash = () => {
    const node = document.getElementById('flash-message');
    if (!node) return;
    node.remove(); // แสดงครั้งเดียว
    let data = null;
    try { data = JSON.parse(node.textContent || 'null'); } catch (e) { return; /* ข้อมูลเสีย: ไม่แสดง */ }
    const list = Array.isArray(data) ? data : [data];
    // แสดงทีละข้อความตามลำดับ (รอข้อความก่อนหน้าปิดก่อน)
    list.reduce((chain, item) => chain.then(() => flash(item)), Promise.resolve()).catch(() => {});
  };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', showFlash);
  } else {
    showFlash();
  }
})();
