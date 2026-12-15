/*
 * ช่องเลือกข้อมูลห้องบริการ 3 ระดับแบบต่อเนื่อง (ประเภท → ลักษณะ → ห้องเรียน/สถานที่ให้บริการ)
 * - สร้างตัวเลือกจาก JSON ใน [data-ss-data] ทุกครั้งที่ระดับบนเปลี่ยน (ไม่ซ่อน <option> เพราะ iOS Safari ไม่รองรับ)
 * - เปลี่ยนระดับบน = ล้างค่าระดับล่าง
 * - ลักษณะที่ไม่มีรายการย่อย: ปิดช่องระดับ 3 และแจ้งว่าไม่ต้องเลือก
 * - แจ้งการเปลี่ยนค่าด้วย event "structure:change" (detail: {typeId, locationId}) ให้ฟอร์มอื่นใช้กรองต่อ เช่น ห้องบริการรายปี
 */
(() => {
  'use strict';

  const fill = (select, items, placeholder, value) => {
    select.replaceChildren();
    const first = document.createElement('option');
    first.value = '';
    first.textContent = placeholder;
    select.append(first);
    items.forEach((item) => {
      const opt = document.createElement('option');
      opt.value = String(item.id);
      opt.textContent = item.name + (item.active ? '' : ' (ปิดใช้งาน)');
      if (String(item.id) === String(value)) opt.selected = true;
      select.append(opt);
    });
    if (select.value !== String(value || '')) select.value = '';
  };

  document.querySelectorAll('[data-structure-select]').forEach((box) => {
    const json = box.querySelector('[data-ss-data]');
    const mode = box.querySelector('[data-ss-mode]');
    const type = box.querySelector('[data-ss-type]');
    const location = box.querySelector('[data-ss-location]');
    if (!json || !mode || !type || !location) return;
    let data;
    try { data = JSON.parse(json.textContent || '{}'); } catch { return; }
    const help = box.querySelector('[data-ss-location-help]');
    const reqMark = box.querySelector('[data-ss-location-req]');

    const emit = () => box.dispatchEvent(new CustomEvent('structure:change', {
      bubbles: true,
      detail: { modeId: mode.value, typeId: type.value, locationId: location.value },
    }));

    const renderTypes = (value) => {
      const items = data.types.filter((t) => String(t.parent) === mode.value);
      fill(type, items, mode.value ? '-- เลือกลักษณะ --' : '-- เลือกประเภทก่อน --', value);
      type.disabled = !mode.value;
    };
    const renderLocations = (value) => {
      const items = data.locations.filter((l) => String(l.parent) === type.value);
      const none = type.value !== '' && items.length === 0;
      fill(location, items, type.value ? (none ? '-- ไม่มีรายการย่อย --' : '-- เลือกห้องเรียน/สถานที่ --') : '-- เลือกลักษณะก่อน --', value);
      location.disabled = !type.value || none;
      if (reqMark) reqMark.hidden = none;
      if (help) help.textContent = none ? 'ลักษณะการรับบริการนี้ยังไม่มีรายการย่อย ไม่ต้องเลือก' : '';
    };

    renderTypes(type.value);
    renderLocations(location.value);

    mode.addEventListener('change', () => { renderTypes(''); renderLocations(''); emit(); });
    type.addEventListener('change', () => { renderLocations(''); emit(); });
    location.addEventListener('change', emit);
    // ให้ฟอร์มที่ฟัง event นี้ตั้งค่าเริ่มต้นได้หลังโหลดหน้า
    requestAnimationFrame(emit);
  });
})();
