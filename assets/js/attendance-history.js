'use strict';

const historyClasses = document.querySelector('#history-classes');
if (historyClasses) {
  const choices = [...historyClasses.querySelectorAll('input[type="checkbox"]')];
  const actions = historyClasses.querySelector('[data-class-actions]');
  const counter = actions.querySelector('[data-class-count]');
  const refresh = () => {
    const count = choices.filter(choice => choice.checked).length;
    counter.textContent = `${count.toLocaleString('fa-IR')} کلاس انتخاب‌شده`;
    if (choices.length) choices[0].setCustomValidity(count ? '' : 'حداقل یک کلاس انتخاب کنید.');
  };
  actions.hidden = !choices.length;
  actions.querySelectorAll('[data-class-select]').forEach(button => button.addEventListener('click', () => {
    choices.forEach(choice => { choice.checked = button.dataset.classSelect === 'all'; });
    refresh();
  }));
  historyClasses.addEventListener('change', refresh);
  refresh();
}

const historyForm = document.querySelector('#history-confirm');
if (historyForm) {
  const classes = [...historyForm.querySelectorAll('[data-review-class]')];
  const draft = JSON.parse(historyForm.dataset.draft);
  const source = historyForm.querySelector('#history-source');
  const reference = historyForm.querySelector('#history-source-ref');
  const kind = historyForm.querySelector('#history-kind');
  let inputNumber = 0;

  function addRow(advanced, saved = {}) {
    const row = advanced.querySelector('template').content.firstElementChild.cloneNode(true);
    row.querySelectorAll('[data-review-field]').forEach(input => {
      if (typeof saved[input.dataset.reviewField] === 'string') input.value = saved[input.dataset.reviewField];
      if (!input.matches('.jalali-date')) return;
      input.id = `history-extra-date-${++inputNumber}`;
      input.previousElementSibling.htmlFor = input.id;
    });
    advanced.querySelector('[data-extra-rows]').append(row);
    row.dispatchEvent(new CustomEvent('jalali:attach', {bubbles:true}));
    advanced.open = true;
    row.querySelector('[data-remove-row]').addEventListener('click', () => {
      row.remove();
      advanced.querySelector('[data-add-row]').focus();
    });
    return row;
  }

  function syncFields() {
    reference.required = source.value !== 'review';
    classes.forEach(section => section.querySelectorAll('[data-review-kind]').forEach(group => {
      const disabled = (kind.value === 'roster' && group.dataset.reviewKind === 'plan') ||
        (kind.value === 'timetable' && group.dataset.reviewKind === 'members');
      group.hidden = disabled;
      group.querySelectorAll('input,select,button').forEach(control => { control.disabled = disabled; });
    }));
  }

  classes.forEach(section => {
    const saved = draft?.[section.dataset.reviewClass];
    section.querySelector('[data-empty-roster]').checked = saved?.empty === true;
    section.querySelectorAll('[data-review-kind]').forEach(group => {
      const rows = saved?.[group.dataset.reviewKind];
      const advanced = group.querySelector('[data-advanced]');
      const bulk = group.querySelector('[data-review-all]');
      if (bulk) {
        bulk.hidden = false;
        bulk.addEventListener('click', () => group.querySelectorAll('[data-include]').forEach(input => { input.checked = true; }));
      }
      advanced.querySelector('[data-add-row]').addEventListener('click', () => addRow(advanced).querySelector('select').focus());
      if (Array.isArray(rows)) rows.forEach(row => {
        const existing = [...group.querySelectorAll('[data-key]')].find(item => item.dataset.key === row?.key &&
          Object.entries(JSON.parse(item.dataset.reviewValue)).every(([field,value]) => row[field] === value));
        if (existing) existing.querySelector('[data-include]').checked = true;
        else if (row && typeof row === 'object') addRow(advanced, row);
      });
    });
  });
  source.addEventListener('change', syncFields);
  kind.addEventListener('change', syncFields);
  syncFields();
  historyForm.querySelector('[data-confirm-history]').disabled = false;
  historyForm.addEventListener('invalid', event => {
    const advanced = event.target.closest('details');
    if (advanced) advanced.open = true;
  }, true);
  historyForm.addEventListener('submit', () => {
    const data = Object.fromEntries(classes.map(section => {
      const result = {plan:[], members:[], empty:section.querySelector('[data-empty-roster]').checked};
      section.querySelectorAll('[data-review-kind]:not([hidden])').forEach(group => {
        result[group.dataset.reviewKind] = [...group.querySelectorAll('[data-review-row]')].flatMap(row => {
          if (row.dataset.key) {
            return row.querySelector('[data-include]').checked ? [{...JSON.parse(row.dataset.reviewValue), key:row.dataset.key}] : [];
          }
          return [Object.fromEntries([...row.querySelectorAll('[data-review-field]')].map(input => [input.dataset.reviewField,input.value]))];
        });
      });
      return [section.dataset.reviewClass,result];
    }));
    historyForm.elements.review_data.value = JSON.stringify(data);
  });
}
