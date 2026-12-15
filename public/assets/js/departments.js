/* ข้อมูลฝ่าย (สังกัดหลัก/รอง/ย่อย): สวิตช์เปิด-ปิดการใช้งาน (ปิด = ถามยืนยันก่อน, ยกเลิก = สวิตช์กลับที่เดิม) */
(() => {
  'use strict';

  document.querySelectorAll('form[data-department-toggle]').forEach((form) => {
    const box = form.querySelector('input[type="checkbox"]');
    if (!box) return;
    box.addEventListener('change', () => {
      if (box.checked) {
        form.submit();
        return;
      }
      const n = parseInt(form.dataset.employees || '0', 10);
      const kind = form.dataset.kind || 'ฝ่าย/งาน';
      const text = kind + 'ที่ปิดจะไม่แสดงในตัวเลือกของฟอร์มต่าง ๆ'
        + (n > 0 ? ` (บุคลากรที่สังกัดอยู่ ${n} คน ยังคงสังกัดเดิม)` : '');
      const revert = () => { box.checked = true; };
      ConfirmService.confirm({
        title: 'ปิดการใช้งาน ' + form.dataset.name + '?', text, icon: 'warning',
        confirmText: 'ปิดการใช้งาน', cancelText: 'ยกเลิก',
      }).then((ok) => (ok ? form.submit() : revert()));
    });
  });
})();
