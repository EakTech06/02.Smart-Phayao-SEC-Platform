(() => {
  'use strict';

  /** ฟอร์มห้องบริการ: เปลี่ยนปีการศึกษา → แนะนำรหัสถัดไปของปีนั้น (ถ้าผู้ใช้ยังไม่ได้แก้รหัสเอง) */
  document.addEventListener('DOMContentLoaded', () => {
    const year = document.getElementById('f-academic_year_id');
    const code = document.getElementById('f-room_code');
    if (!year || !code) return;

    let suggested = code.dataset.auto === '1' ? code.value : null;
    year.addEventListener('change', () => {
      const next = year.selectedOptions[0] ? year.selectedOptions[0].dataset.nextCode : '';
      if (suggested !== null && code.value === suggested && next) {
        code.value = next;
        suggested = next;
      }
    });
    code.addEventListener('input', () => {
      code.value = code.value.toUpperCase();
    });
  });

  /**
   * ครูประจำชั้นหลายคน: ช่องพิมพ์ค้นหา (ARIA combobox) + รายการที่เลือก (เรียงลำดับได้, คนแรก = ครูหลัก)
   * - ค้นหาจากชื่อ/ตำแหน่ง ทุกคำที่พิมพ์ต้องพบ (ไม่สนช่องว่าง) · ↑/↓ เลื่อน, Enter เลือก, Esc ปิด,
   *   Backspace ในช่องว่างเอาคนสุดท้ายออก
   * - ไม่แสดงครูที่เลือกแล้ว และครูที่เป็นครูประจำชั้นห้องอื่นในปีการศึกษาที่เลือก
   * - เลือกได้ไม่เกิน data-max (เซิร์ฟเวอร์ตรวจซ้ำ)
   */
  document.addEventListener('DOMContentLoaded', () => {
    const picker = document.querySelector('[data-teacher-picker]');
    if (!picker) return;
    const max = parseInt(picker.dataset.max || '10', 10);
    const chosen = picker.querySelector('[data-teacher-chosen]');
    const input = picker.querySelector('[data-teacher-search]');
    const listbox = picker.querySelector('[data-teacher-listbox]');
    const counter = picker.querySelector('[data-teacher-count]');
    const yearSel = document.getElementById('f-academic_year_id');
    let teachers = [];
    try {
      teachers = JSON.parse(picker.querySelector('[data-teacher-data]').textContent || '[]');
    } catch (err) {
      teachers = [];
    }
    const byId = new Map(teachers.map((t) => [String(t.id), t]));
    const norm = (v) => String(v || '').toLowerCase().normalize('NFC').replace(/[\u200b-\u200d\ufeff]/g, '');
    teachers.forEach((t) => {
      t.hay = norm(t.name + ' ' + t.position);
      t.hayCompact = t.hay.replace(/\s+/g, '');
      t.nameHay = norm(t.name);
    });

    let results = [];
    let active = -1;

    const chips = () => Array.from(chosen.querySelectorAll('[data-teacher-chip]'));
    const chosenIds = () => new Set(chips().map((c) => c.dataset.id));
    const hasRoom = (t, year) => year !== '' && t.rooms && Object.prototype.hasOwnProperty.call(t.rooms, year);

    const el = (tag, cls, text) => {
      const node = document.createElement(tag);
      if (cls) node.className = cls;
      if (text !== undefined) node.textContent = text;
      return node;
    };
    // ใส่ข้อความพร้อมไฮไลต์คำค้นแรกที่พบ (สร้างด้วย text node ไม่ใช้ innerHTML)
    const highlight = (parent, text, term) => {
      const i = term ? norm(text).indexOf(term) : -1;
      if (i < 0) {
        parent.appendChild(document.createTextNode(text));
        return;
      }
      parent.appendChild(document.createTextNode(text.slice(0, i)));
      parent.appendChild(el('mark', '', text.slice(i, i + term.length)));
      parent.appendChild(document.createTextNode(text.slice(i + term.length)));
    };

    const renumber = () => {
      const all = chips();
      all.forEach((chip, i) => {
        chip.querySelector('[data-teacher-no]').textContent = String(i + 1);
        const up = chip.querySelector('[data-teacher-up]');
        up.disabled = i === 0;
        up.setAttribute('aria-label', i === 0 ? 'เลื่อนขึ้น' : (i === 1 ? 'เลื่อนขึ้นเป็นครูประจำชั้นหลัก' : 'เลื่อนขึ้นเป็นลำดับที่ ' + i));
      });
      const full = all.length >= max;
      input.disabled = full;
      input.placeholder = full
        ? 'เลือกครบ ' + max + ' คนแล้ว (เอาออกก่อนจึงเพิ่มได้)'
        : 'พิมพ์ชื่อหรือตำแหน่งเพื่อค้นหาครู แล้วกด Enter หรือแตะเพื่อเลือก';
      counter.textContent = 'เลือกแล้ว ' + all.length + '/' + max + ' คน'
        + (all.length > max ? ' · เกินจำนวนที่กำหนด กรุณาเอาออก ' + (all.length - max) + ' คน' : '');
      counter.classList.toggle('text-danger', all.length > max);
    };

    const addChip = (t) => {
      if (chips().length >= max || chosenIds().has(String(t.id))) return;
      const li = el('li', 'teacher-chip d-flex align-items-center gap-2 border rounded px-2 py-1');
      li.dataset.teacherChip = '';
      li.dataset.id = String(t.id);
      const hidden = el('input');
      hidden.type = 'hidden';
      hidden.name = 'teacher_ids[]';
      hidden.value = String(t.id);
      const no = el('span', 'badge text-bg-primary');
      no.dataset.teacherNo = '';
      const name = el('span', 'flex-grow-1 text-break', t.name);
      if (t.position) {
        name.appendChild(document.createTextNode(' '));
        name.appendChild(el('span', 'text-muted small', '— ' + t.position));
      }
      if (t.inactive) {
        name.appendChild(document.createTextNode(' '));
        name.appendChild(el('span', 'badge text-bg-warning', 'ไม่ปฏิบัติงาน'));
      }
      const up = el('button', 'btn btn-sm btn-outline-secondary');
      up.type = 'button';
      up.dataset.teacherUp = '';
      up.title = 'เลื่อนขึ้น';
      up.appendChild(el('i', 'bi bi-arrow-up'));
      const rm = el('button', 'btn btn-sm btn-outline-danger');
      rm.type = 'button';
      rm.dataset.teacherRemove = '';
      rm.title = 'เอาออก';
      rm.setAttribute('aria-label', 'เอาออก ' + t.name);
      rm.appendChild(el('i', 'bi bi-x-lg'));
      li.append(hidden, no, name, up, rm);
      chosen.appendChild(li);
      renumber();
    };

    const close = () => {
      listbox.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
      active = -1;
    };

    const setActive = (i) => {
      const opts = Array.from(listbox.querySelectorAll('[role="option"]'));
      if (opts.length === 0) return;
      active = (i + opts.length) % opts.length;
      opts.forEach((o, j) => {
        o.classList.toggle('active-option', j === active);
        o.setAttribute('aria-selected', j === active ? 'true' : 'false');
      });
      input.setAttribute('aria-activedescendant', opts[active].id);
      opts[active].scrollIntoView({ block: 'nearest' });
    };

    const search = () => {
      const q = norm(input.value).trim();
      const terms = q.split(/\s+/).filter(Boolean);
      const year = yearSel ? yearSel.value : '';
      const picked = chosenIds();
      results = teachers.filter((t) => !picked.has(String(t.id)) && !hasRoom(t, year)
        && terms.every((term) => t.hay.includes(term) || t.hayCompact.includes(term)));
      if (terms.length) {
        // ชื่อขึ้นต้น/มีคำค้นในชื่อมาก่อนคนที่ตรงแค่ตำแหน่ง
        const rank = (t) => (t.nameHay.includes(terms[0]) ? 0 : 1);
        results = results.map((t, i) => [t, i]).sort((a, b) => rank(a[0]) - rank(b[0]) || a[1] - b[1]).map((p) => p[0]);
      }
      listbox.replaceChildren();
      results.slice(0, 100).forEach((t, i) => {
        const li = el('li', 'list-group-item list-group-item-action');
        li.id = 'f-teacher-opt-' + t.id;
        li.setAttribute('role', 'option');
        li.setAttribute('aria-selected', 'false');
        li.dataset.index = String(i);
        const name = el('div');
        highlight(name, t.name, terms[0]);
        if (t.inactive) name.appendChild(el('span', 'badge text-bg-warning ms-1', 'ไม่ปฏิบัติงาน'));
        li.appendChild(name);
        if (t.position) {
          const pos = el('div', 'small text-muted');
          highlight(pos, t.position, terms[0]);
          li.appendChild(pos);
        }
        listbox.appendChild(li);
      });
      if (results.length === 0) {
        const none = el('li', 'list-group-item text-muted small', q ? 'ไม่พบครูที่ตรงกับ "' + input.value.trim() + '"' : 'ไม่มีครูให้เลือกเพิ่ม');
        none.setAttribute('aria-disabled', 'true');
        listbox.appendChild(none);
      } else if (results.length > 100) {
        listbox.appendChild(el('li', 'list-group-item text-muted small', 'แสดง 100 คนแรก · พิมพ์เพิ่มเพื่อกรองให้แคบลง'));
      }
      listbox.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      active = -1;
      input.removeAttribute('aria-activedescendant');
      if (terms.length && results.length) setActive(0);
    };

    const choose = (i) => {
      const t = results[i];
      if (!t) return;
      addChip(t);
      input.value = '';
      if (input.disabled) {
        close();
      } else {
        search();
        input.focus();
      }
    };

    input.addEventListener('input', search);
    input.addEventListener('focus', search);
    input.addEventListener('click', () => { if (listbox.hidden) search(); });
    input.addEventListener('blur', () => setTimeout(close, 150));
    input.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (listbox.hidden) search();
        setActive(active + (e.key === 'ArrowDown' ? 1 : -1));
      } else if (e.key === 'Enter') {
        // ไม่ให้ Enter ในช่องค้นหาส่งฟอร์ม
        e.preventDefault();
        if (!listbox.hidden && active >= 0) choose(active);
      } else if (e.key === 'Escape') {
        if (!listbox.hidden) {
          e.preventDefault();
          close();
        }
      } else if (e.key === 'Backspace' && input.value === '' && chips().length) {
        chips().pop().remove();
        renumber();
        search();
      }
    });
    // pointerdown + preventDefault: ช่องค้นหาไม่เสียโฟกัสก่อนแตะเลือก (มือถือ/เมาส์)
    listbox.addEventListener('pointerdown', (e) => e.preventDefault());
    listbox.addEventListener('click', (e) => {
      const opt = e.target.closest('[role="option"]');
      if (opt) choose(parseInt(opt.dataset.index, 10));
    });

    chosen.addEventListener('click', (e) => {
      const chip = e.target.closest('[data-teacher-chip]');
      if (!chip) return;
      if (e.target.closest('[data-teacher-remove]')) {
        const next = chip.nextElementSibling || chip.previousElementSibling;
        chip.remove();
        renumber();
        const target = next ? next.querySelector('[data-teacher-remove]') : null;
        (target || input).focus();
      } else if (e.target.closest('[data-teacher-up]') && chip.previousElementSibling) {
        chosen.insertBefore(chip, chip.previousElementSibling);
        renumber();
        const up = chip.querySelector('[data-teacher-up]');
        (up.disabled ? chip.querySelector('[data-teacher-remove]') : up).focus();
      }
    });
    if (yearSel) yearSel.addEventListener('change', () => { if (!listbox.hidden) search(); });
    renumber();
  });
})();
