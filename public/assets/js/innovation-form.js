/* สื่อนวัตกรรม: รวมจำนวนกลุ่มเป้าหมายในตาราง 9 ประเภทความพิการแบบทันที */
(() => {
  'use strict';

  const update = (name) => {
    const total = Array.from(document.querySelectorAll(`[data-target-input="${name}"]`))
      .reduce((sum, el) => sum + Math.max(0, parseInt(el.value, 10) || 0), 0);
    document.querySelectorAll(`[data-target-total="${name}"]`).forEach((el) => { el.textContent = String(total); });
  };

  document.addEventListener('input', (e) => {
    const name = e.target instanceof HTMLElement ? e.target.dataset.targetInput : undefined;
    if (name) update(name);
  });

  // คู่มือ: เลือก "บุคคลพิการซ้อน" แล้วแสดงช่องเลือกประเภทย่อย (อย่างน้อย 2 ประเภท)
  const box = document.querySelector('[data-disability-multiple]');
  const multiple = document.querySelector('[data-disability-check][value="multiple"]');
  const sync = () => {
    if (!box || !multiple) return;
    box.hidden = !multiple.checked;
    box.querySelectorAll('input[type="checkbox"]').forEach((el) => { el.disabled = !multiple.checked; });
  };
  if (multiple) multiple.addEventListener('change', sync);
  sync();
})();
