/*
 * ข้อมูลห้องบริการ > ข้อมูลหลัก 3 ระดับ
 * - Modal เพิ่ม/แก้ไข: ปุ่ม [data-ss-create] (data-parent = เลือกรายการแม่ให้) และ [data-ss-edit] (JSON ของรายการ)
 * - บันทึกไม่ผ่าน: เปิด Modal อีกครั้งพร้อมค่าที่กรอก ([data-ss-reopen])
 * - ค้นหาในหน้า (รหัส/ชื่อ) · สวิตช์ปิดใช้งานถามยืนยันก่อน (ยกเลิก = สวิตช์กลับที่เดิม)
 */
(() => {
  'use strict';

  const modal = document.querySelector('[data-ss-modal]');
  if (modal) {
    const form = modal.querySelector('form');
    const title = modal.querySelector('[data-ss-title]');
    const method = modal.querySelector('[data-ss-method]');
    const idInput = modal.querySelector('[data-ss-id]');
    const field = (name) => modal.querySelector(`[data-ss-field="${name}"]`);
    const parentHelp = modal.querySelector('[data-ss-parent-help]');
    const levelName = modal.dataset.levelName || '';

    const clearErrors = () => {
      modal.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
      modal.querySelectorAll('.invalid-feedback, .modal-body > .alert').forEach((el) => el.remove());
    };
    const setValue = (name, value) => {
      const el = field(name);
      if (!el) return;
      if (el.type === 'checkbox') el.checked = Boolean(value);
      else el.value = value === null || value === undefined || value === 0 ? '' : String(value);
    };

    const openCreate = (parentId) => {
      clearErrors();
      form.action = modal.dataset.createAction;
      method.disabled = true;
      idInput.value = '';
      title.textContent = 'เพิ่ม' + levelName;
      ['code', 'name_th', 'department_id', 'sort_order'].forEach((n) => setValue(n, ''));
      setValue('parent_id', parentId || '');
      setValue('is_active', true);
      const parent = field('parent_id');
      if (parent) parent.disabled = false;
      if (parentHelp) parentHelp.hidden = true;
    };

    const openEdit = (data) => {
      clearErrors();
      form.action = data.action;
      method.disabled = false;
      idInput.value = String(data.id);
      title.textContent = 'แก้ไข' + levelName;
      const dept = field('department_id');
      // หน่วยที่ผูกกับรายการนี้อยู่แล้วไม่อยู่ในรายการตัวเลือก (ตัวเลือกแสดงเฉพาะหน่วยที่ยังว่าง) จึงเติมให้
      if (dept && data.department_id && !dept.querySelector(`option[value="${data.department_id}"]`)) {
        const opt = document.createElement('option');
        opt.value = String(data.department_id);
        opt.textContent = data.department_name || ('หน่วย #' + data.department_id);
        dept.append(opt);
      }
      ['code', 'name_th', 'parent_id', 'department_id', 'sort_order'].forEach((n) => setValue(n, data[n]));
      setValue('is_active', Number(data.is_active) === 1);
      const parent = field('parent_id');
      if (parent) {
        // ใช้งานแล้ว: ล็อกรายการแม่ (select ที่ disabled ไม่ถูกส่ง จึงส่งค่าเดิมผ่าน hidden)
        parent.disabled = Boolean(data.locked_parent);
        let hidden = form.querySelector('input[type="hidden"][name="parent_id"]');
        if (data.locked_parent) {
          if (!hidden) {
            hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'parent_id';
            form.append(hidden);
          }
          hidden.value = String(data.parent_id);
        } else if (hidden) {
          hidden.remove();
        }
      }
      if (parentHelp) parentHelp.hidden = !data.locked_parent;
    };

    document.querySelectorAll('[data-ss-create]').forEach((btn) => {
      btn.addEventListener('click', () => openCreate(btn.dataset.parent || ''));
    });
    document.querySelectorAll('[data-ss-edit]').forEach((btn) => {
      btn.addEventListener('click', () => {
        try { openEdit(JSON.parse(btn.dataset.ssEdit)); } catch { /* ข้อมูลไม่ถูกต้อง */ }
      });
    });
    form.addEventListener('submit', () => {
      const code = field('code');
      if (code) code.value = code.value.trim().toUpperCase();
    });

    if (modal.hasAttribute('data-ss-reopen') && window.bootstrap) {
      window.bootstrap.Modal.getOrCreateInstance(modal).show();
    }
  }

  // ค้นหาในหน้า
  const search = document.querySelector('[data-ss-search]');
  if (search) {
    const empty = document.querySelector('[data-ss-empty]');
    search.addEventListener('input', () => {
      const q = search.value.trim().toLowerCase();
      let shown = 0;
      document.querySelectorAll('[data-ss-row]').forEach((row) => {
        const hit = q === '' || (row.dataset.search || '').includes(q);
        row.hidden = !hit;
        if (hit) shown += 1;
      });
      document.querySelectorAll('[data-ss-group]').forEach((g) => {
        const rows = g.querySelectorAll('[data-ss-row]');
        g.hidden = q !== '' && rows.length > 0 && [...rows].every((r) => r.hidden);
        if (q !== '' && rows.length === 0) g.hidden = true;
      });
      if (empty) empty.hidden = q === '' || shown > 0;
    });
  }

  // สวิตช์เปิด/ปิดการใช้งาน
  document.querySelectorAll('form[data-ss-toggle]').forEach((form) => {
    const box = form.querySelector('input[type="checkbox"]');
    if (!box) return;
    box.addEventListener('change', () => {
      if (box.checked) {
        form.submit();
        return;
      }
      const used = parseInt(form.dataset.used || '0', 10);
      const text = 'รายการที่ปิดจะไม่แสดงในการเลือกห้องบริการและการลงทะเบียนนักเรียนใหม่'
        + (used > 0 ? ` (มีห้องบริการ/นักเรียนอ้างถึงอยู่ ${used} รายการ ข้อมูลเดิมยังคงอยู่)` : '');
      const revert = () => { box.checked = true; };
      const ask = window.ConfirmService
        ? window.ConfirmService.confirm({ title: 'ปิดการใช้งาน ' + form.dataset.name + '?', text, icon: 'warning', confirmText: 'ปิดการใช้งาน', cancelText: 'ยกเลิก' })
        : Promise.resolve(window.confirm(text));
      ask.then((ok) => (ok ? form.submit() : revert()));
    });
  });
})();
