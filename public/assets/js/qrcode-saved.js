/* QR Code ที่บันทึกไว้: ดาวน์โหลดซ้ำ (PNG / SVG / PDF) จากหน้ารายละเอียด */
(() => {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('qr-saved-download');
    if (!form) return;
    const Notify = window.NotificationService;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const button = form.querySelector('button[type="submit"]');
    const panels = form.querySelectorAll('[data-format-panel]');
    const format = () => form.querySelector('input[name="format"]:checked')?.value || 'png';
    const sync = () => panels.forEach((p) => { p.hidden = !p.dataset.formatPanel.split(' ').includes(format()); });
    form.querySelectorAll('input[name="format"]').forEach((r) => r.addEventListener('change', sync));
    sync();

    const filenameFrom = (res, fallback) => {
      const cd = res.headers.get('Content-Disposition') || '';
      const star = cd.match(/filename\*=UTF-8''([^;]+)/i);
      if (star) {
        try { return decodeURIComponent(star[1]); } catch (e) { /* ใช้ชื่อสำรอง */ }
      }
      return fallback;
    };

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      button.disabled = true;
      Notify?.loading('กำลังสร้างไฟล์...');
      try {
        const res = await fetch(form.dataset.downloadUrl, {
          method: 'POST',
          body: new FormData(form),
          headers: { 'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        });
        const type = res.headers.get('Content-Type') || '';
        Notify?.close();
        if (!res.ok || type.includes('application/json')) {
          const json = await res.json().catch(() => null);
          const msg = json && json.data ? Object.values(json.data).flat()[0] : null;
          Notify?.error(res.status === 419 ? 'เซสชันหมดอายุ กรุณาโหลดหน้านี้ใหม่' : (msg || 'ดาวน์โหลดไม่สำเร็จ กรุณาลองใหม่'));
          return;
        }
        const blob = await res.blob();
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = filenameFrom(res, `qrcode.${format()}`);
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(link.href), 10000);
        Notify?.success(`ดาวน์โหลด ${link.download} เรียบร้อยแล้ว`);
      } catch (err) {
        Notify?.close();
        Notify?.error('เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ กรุณาลองใหม่');
      } finally {
        button.disabled = false;
      }
    });
  });
})();
