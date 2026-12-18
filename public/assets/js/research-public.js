/*
 * หน้าสาธารณะ: ปรับขนาดตัวอักษร (ui.fontscale), คัดลอกการอ้างอิง/ลิงก์, แชร์ผ่านเมนูของอุปกรณ์
 * ไม่มีสคริปต์ภายนอก ปุ่มแชร์ Facebook/LINE/X เป็นลิงก์ธรรมดา
 */
(() => {
  'use strict';

  const root = document.documentElement;
  const SCALES = ['100', '115', '130'];
  const store = {
    get: (key) => { try { return localStorage.getItem(key); } catch (e) { return null; } },
    set: (key, value) => { try { localStorage.setItem(key, value); } catch (e) { /* private mode */ } },
  };

  // ---------------------------------------------------------------- ขนาดตัวอักษร
  const currentScale = () => root.getAttribute('data-font-scale') || '100';
  const applyScale = (scale, silent = false) => {
    if (scale === '100') {
      root.removeAttribute('data-font-scale');
    } else {
      root.setAttribute('data-font-scale', scale);
    }
    store.set('ui.fontscale', scale);
    document.querySelectorAll('[data-font-scale]').forEach((btn) => {
      const action = btn.getAttribute('data-font-scale');
      btn.setAttribute('aria-pressed', action === 'reset' ? String(scale === '100') : 'false');
      if (action === 'down') btn.disabled = scale === SCALES[0];
      if (action === 'up') btn.disabled = scale === SCALES[SCALES.length - 1];
    });
    if (!silent) announce('ขนาดตัวอักษร ' + scale + '%');
  };
  document.addEventListener('click', (event) => {
    const btn = event.target.closest('button[data-font-scale]');
    if (!btn) return;
    const i = SCALES.indexOf(currentScale());
    const action = btn.getAttribute('data-font-scale');
    const next = action === 'reset' ? '100' : SCALES[Math.max(0, Math.min(SCALES.length - 1, i + (action === 'up' ? 1 : -1)))];
    applyScale(next);
  });

  // ---------------------------------------------------------------- แจ้งผลให้โปรแกรมอ่านหน้าจอ
  let live = null;
  function announce(text) {
    if (!live) {
      live = document.createElement('div');
      live.className = 'visually-hidden';
      live.setAttribute('aria-live', 'polite');
      document.body.appendChild(live);
    }
    live.textContent = '';
    window.setTimeout(() => { live.textContent = text; }, 50);
  }

  // ---------------------------------------------------------------- คัดลอก
  const copyText = async (text) => {
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(text);
      return;
    }
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    document.execCommand('copy');
    ta.remove();
  };
  document.addEventListener('click', async (event) => {
    const btn = event.target.closest('[data-copy-target], [data-copy-text]');
    if (!btn) return;
    const target = btn.getAttribute('data-copy-target');
    const el = target ? document.getElementById(target) : null;
    const text = el ? (el.getAttribute('data-copy-value') || el.textContent.trim()) : (btn.getAttribute('data-copy-text') || '');
    if (text === '') return;
    const label = btn.querySelector('[data-copy-label]') || btn;
    const original = label.textContent;
    try {
      await copyText(text);
      label.textContent = 'คัดลอกแล้ว';
      announce('คัดลอกแล้ว');
    } catch (e) {
      label.textContent = 'คัดลอกไม่สำเร็จ';
    }
    window.setTimeout(() => { label.textContent = original; }, 2000);
  });

  // ---------------------------------------------------------------- แชร์ผ่านเมนูของอุปกรณ์ (มือถือ)
  document.querySelectorAll('[data-native-share]').forEach((btn) => {
    if (!navigator.share) {
      btn.hidden = true;
      return;
    }
    btn.hidden = false;
    btn.addEventListener('click', () => {
      navigator.share({ title: btn.getAttribute('data-share-title') || document.title, url: btn.getAttribute('data-share-url') || location.href }).catch(() => {});
    });
  });

  applyScale(SCALES.indexOf(currentScale()) >= 0 ? currentScale() : '100', true);
})();
