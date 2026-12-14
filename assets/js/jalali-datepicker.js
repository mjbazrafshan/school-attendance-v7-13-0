(function () {
  'use strict';

  const monthNames = [
    'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
    'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'
  ];
  const weekDays = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'];
  const faDigits = '۰۱۲۳۴۵۶۷۸۹';
  const gDays = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];

  function toAsciiDigits(value) {
    return String(value).replace(/[۰-۹٠-٩]/g, ch => {
      const faIndex = faDigits.indexOf(ch);
      if (faIndex >= 0) return String(faIndex);
      return String('٠١٢٣٤٥٦٧٨٩'.indexOf(ch));
    });
  }

  function toPersianDigits(value) {
    return String(value).replace(/\d/g, d => faDigits[Number(d)]);
  }

  function gregorianToJalali(gy, gm, gd) {
    let jy;
    if (gy > 1600) { jy = 979; gy -= 1600; }
    else { jy = 0; gy -= 621; }
    const gy2 = gm > 2 ? gy + 1 : gy;
    let days = 365 * gy + Math.floor((gy2 + 3) / 4) - Math.floor((gy2 + 99) / 100)
      + Math.floor((gy2 + 399) / 400) - 80 + gd + gDays[gm - 1];
    jy += 33 * Math.floor(days / 12053);
    days %= 12053;
    jy += 4 * Math.floor(days / 1461);
    days %= 1461;
    if (days > 365) {
      jy += Math.floor((days - 1) / 365);
      days = (days - 1) % 365;
    }
    let jm, jd;
    if (days < 186) {
      jm = 1 + Math.floor(days / 31);
      jd = 1 + (days % 31);
    } else {
      jm = 7 + Math.floor((days - 186) / 30);
      jd = 1 + ((days - 186) % 30);
    }
    return [jy, jm, jd];
  }

  function jalaliToGregorian(jy, jm, jd) {
    if (jy < 1200 || jy > 1600 || jm < 1 || jm > 12 || jd < 1 || jd > 31) return null;
    let gy = jy > 979 ? 1600 : 621;
    if (jy > 979) jy -= 979;
    let days = 365 * jy + Math.floor(jy / 33) * 8 + Math.floor(((jy % 33) + 3) / 4) + 78 + jd;
    if (jm < 7) days += (jm - 1) * 31;
    else days += ((jm - 7) * 30) + 186;
    gy += 400 * Math.floor(days / 146097);
    days %= 146097;
    if (days > 36524) {
      days -= 1;
      gy += 100 * Math.floor(days / 36524);
      days %= 36524;
      if (days >= 365) days += 1;
    }
    gy += 4 * Math.floor(days / 1461);
    days %= 1461;
    if (days > 365) {
      gy += Math.floor((days - 1) / 365);
      days = (days - 1) % 365;
    }
    let gd = days + 1;
    const monthLengths = [31, ((gy % 4 === 0 && (gy % 100 !== 0 || gy % 400 === 0)) ? 29 : 28), 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    let gm = 0;
    while (gm < 12 && gd > monthLengths[gm]) {
      gd -= monthLengths[gm];
      gm += 1;
    }
    return [gy, gm + 1, gd];
  }

  function validJalaliDate(year, month, day) {
    const g = jalaliToGregorian(year, month, day);
    if (!g) return false;
    const back = gregorianToJalali(g[0], g[1], g[2]);
    return back[0] === year && back[1] === month && back[2] === day;
  }

  function monthLength(year, month) {
    for (let day = 31; day >= 29; day -= 1) {
      if (validJalaliDate(year, month, day)) return day;
    }
    return month <= 6 ? 31 : 30;
  }

  function parseInputDate(input) {
    const raw = toAsciiDigits(input.value || '').trim();
    const match = raw.match(/^(\d{4})[/-](\d{1,2})[/-](\d{1,2})$/);
    if (!match) return null;
    let year = Number(match[1]), month = Number(match[2]), day = Number(match[3]);
    if (year > 1700) {
      const j = gregorianToJalali(year, month, day);
      return { year: j[0], month: j[1], day: j[2] };
    }
    if (!validJalaliDate(year, month, day)) return null;
    return { year, month, day };
  }

  function todayJalali() {
    const now = new Date();
    const j = gregorianToJalali(now.getFullYear(), now.getMonth() + 1, now.getDate());
    return { year: j[0], month: j[1], day: j[2] };
  }

  function formatJalali(date) {
    return toPersianDigits(String(date.year).padStart(4, '0') + '/' + String(date.month).padStart(2, '0') + '/' + String(date.day).padStart(2, '0'));
  }

  function makeButton(className, label, title) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = className;
    button.textContent = label;
    if (title) button.setAttribute('aria-label', title);
    return button;
  }

  function attachPicker(input) {
    if (input.dataset.jalaliPickerReady === '1') return;
    input.dataset.jalaliPickerReady = '1';
    input.readOnly = true;
    input.setAttribute('aria-haspopup', 'dialog');
    if (!input.hasAttribute('aria-label') && !input.hasAttribute('aria-labelledby') && !input.labels?.length) {
      input.setAttribute('aria-label', 'انتخاب تاریخ شمسی');
    }
    input.setAttribute('placeholder', input.getAttribute('placeholder') || 'برای انتخاب تاریخ کلیک کنید');

    const wrapper = document.createElement('div');
    wrapper.className = 'jalali-picker-wrap';
    input.parentNode.insertBefore(wrapper, input);
    wrapper.appendChild(input);
    input.classList.add('jalali-picker-input');
    const trigger = makeButton('jalali-picker-trigger', '▦', 'باز کردن تقویم شمسی');
    trigger.setAttribute('aria-expanded', 'false');
    wrapper.appendChild(trigger);

    const panel = document.createElement('div');
    panel.className = 'jalali-calendar-panel';
    panel.hidden = true;
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-label', 'تقویم شمسی');
    wrapper.appendChild(panel);

    let view = parseInputDate(input) || todayJalali();
    let selected = parseInputDate(input);

    function setMonth(year, month) {
      while (month < 1) { month += 12; year -= 1; }
      while (month > 12) { month -= 12; year += 1; }
      view = { year, month, day: 1 };
      render();
    }

    function close() {
      panel.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
    }

    function positionPanel() {
      if (panel.hidden) return;
      const anchor = wrapper.getBoundingClientRect();
      const width = Math.min(306, Math.max(240, window.innerWidth - 32));
      panel.style.position = 'fixed';
      panel.style.width = width + 'px';
      panel.style.maxWidth = 'calc(100vw - 32px)';
      panel.style.right = 'auto';
      panel.style.left = '0px';
      panel.style.top = '0px';
      const box = panel.getBoundingClientRect();
      const left = Math.max(16, Math.min(anchor.right - box.width, window.innerWidth - box.width - 16));
      let top = anchor.bottom + 8;
      if (top + box.height > window.innerHeight - 8 && anchor.top > box.height + 16) {
        top = anchor.top - box.height - 8;
      }
      top = Math.max(8, Math.min(top, window.innerHeight - box.height - 8));
      panel.style.left = left + 'px';
      panel.style.top = top + 'px';
    }

    function chooseDay(day) {
      const next = { year: view.year, month: view.month, day };
      if (!validJalaliDate(next.year, next.month, next.day)) return;
      selected = next;
      input.value = formatJalali(next);
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
      close();
    }

    function render() {
      panel.replaceChildren();
      const header = document.createElement('div');
      header.className = 'jalali-calendar-header';
      const prev = makeButton('jalali-calendar-nav', '‹', 'ماه قبل');
      const title = document.createElement('strong');
      title.className = 'jalali-calendar-title';
      title.textContent = monthNames[view.month - 1] + ' ' + toPersianDigits(view.year);
      const next = makeButton('jalali-calendar-nav', '›', 'ماه بعد');
      prev.addEventListener('click', () => setMonth(view.year, view.month - 1));
      next.addEventListener('click', () => setMonth(view.year, view.month + 1));
      header.append(prev, title, next);
      panel.appendChild(header);

      const grid = document.createElement('div');
      grid.className = 'jalali-calendar-grid';
      weekDays.forEach(dayName => {
        const dayHead = document.createElement('span');
        dayHead.className = 'jalali-calendar-weekday';
        dayHead.textContent = dayName;
        grid.appendChild(dayHead);
      });

      const firstGregorian = jalaliToGregorian(view.year, view.month, 1);
      const firstWeekday = (new Date(firstGregorian[0], firstGregorian[1] - 1, firstGregorian[2]).getDay() + 1) % 7;
      for (let i = 0; i < firstWeekday; i += 1) {
        const blank = document.createElement('span');
        blank.className = 'jalali-calendar-blank';
        grid.appendChild(blank);
      }
      const maxDay = monthLength(view.year, view.month);
      const today = todayJalali();
      for (let day = 1; day <= maxDay; day += 1) {
        const button = makeButton('jalali-calendar-day', toPersianDigits(day), 'انتخاب روز ' + day);
        if (selected && selected.year === view.year && selected.month === view.month && selected.day === day) button.classList.add('is-selected');
        if (today.year === view.year && today.month === view.month && today.day === day) button.classList.add('is-today');
        button.addEventListener('click', () => chooseDay(day));
        grid.appendChild(button);
      }
      panel.appendChild(grid);

      const footer = document.createElement('div');
      footer.className = 'jalali-calendar-footer';
      const todayButton = makeButton('jalali-calendar-action', 'امروز');
      todayButton.addEventListener('click', () => {
        const todayDate = todayJalali();
        view = { year: todayDate.year, month: todayDate.month, day: 1 };
        chooseDay(todayDate.day);
      });
      footer.appendChild(todayButton);
      if (!input.required) {
        const clearButton = makeButton('jalali-calendar-action is-muted', 'پاک کردن تاریخ');
        clearButton.addEventListener('click', () => {
          selected = null;
          input.value = '';
          input.dispatchEvent(new Event('input', { bubbles: true }));
          input.dispatchEvent(new Event('change', { bubbles: true }));
          close();
        });
        footer.appendChild(clearButton);
      }
      panel.appendChild(footer);
      if (!panel.hidden) positionPanel();
    }

    function open() {
      const current = parseInputDate(input) || todayJalali();
      view = { year: current.year, month: current.month, day: 1 };
      selected = parseInputDate(input);
      render();
      panel.hidden = false;
      trigger.setAttribute('aria-expanded', 'true');
      positionPanel();
    }

    trigger.addEventListener('click', () => panel.hidden ? open() : close());
    input.addEventListener('click', open);
    input.addEventListener('keydown', event => {
      if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); open(); }
      if (event.key === 'Escape') close();
    });
    wrapper.addEventListener('keydown', event => { if (event.key === 'Escape') close(); });
    document.addEventListener('click', event => {
      if (!event.composedPath().includes(wrapper)) close();
    });
    window.addEventListener('resize', close);
    window.addEventListener('scroll', () => { if (!panel.hidden) close(); }, true);
  }

  document.addEventListener('jalali:attach', event => {
    event.target.querySelectorAll('input.jalali-date').forEach(attachPicker);
  });

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('input.jalali-date').forEach(attachPicker);
  });
})();
