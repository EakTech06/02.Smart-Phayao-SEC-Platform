/* งานวิจัย: แสดงประเภทย่อยเมื่อเลือก "บุคคลพิการซ้อน" และตรวจไฟล์ PDF ≤ 10 MB ก่อนอัปโหลด */
(() => {
  'use strict';

  const box = document.querySelector('[data-disability-multiple]');
  const sync = () => {
    if (!box) return;
    const select = document.querySelector('[data-disability-type]');
    const multiple = select !== null && select.value === 'multiple';
    box.hidden = !multiple;
    box.querySelectorAll('input[type="checkbox"]').forEach((el) => { el.disabled = !multiple; });
  };
  document.querySelectorAll('[data-disability-type]').forEach((el) => el.addEventListener('change', sync));
  sync();

  document.querySelectorAll('input[type="file"][data-max-bytes]').forEach((input) => {
    input.addEventListener('change', () => {
      const file = input.files && input.files[0];
      input.setCustomValidity('');
      if (!file) return;
      const max = Number(input.dataset.maxBytes);
      if (!/\.pdf$/i.test(file.name) && file.type !== 'application/pdf') {
        input.setCustomValidity('รองรับเฉพาะไฟล์ PDF');
      } else if (file.size > max) {
        input.setCustomValidity('ไฟล์ต้องมีขนาดไม่เกิน ' + Math.round(max / 1048576) + ' MB');
      }
      input.reportValidity();
    });
  });
})();
