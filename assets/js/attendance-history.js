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
    const empty = section.querySelector('[data-empty-roster]');
    if (empty) empty.checked = saved?.empty === true;
    section.querySelectorAll('[data-empty-gap]').forEach(box => {
      box.checked = Array.isArray(saved?.empty_gaps) && saved.empty_gaps.includes(box.dataset.emptyGap);
    });
    section.querySelectorAll('[data-review-kind]').forEach(group => {
      const key = group.dataset.reviewKind;
      const proposed = [...group.querySelectorAll('[data-key]')];
      const choose = (row, selected) => {
        row.querySelector('[data-include]').checked = selected === 'include';
        row.querySelector('[data-exclude]').checked = selected === 'exclude';
      };
      proposed.forEach(row => row.querySelectorAll('input').forEach(input => input.addEventListener('change', () => {
        if (input.checked) choose(row, input.hasAttribute('data-include') ? 'include' : 'exclude');
      })));
      const advanced = group.querySelector('[data-advanced]');
      const bulk = group.querySelector('[data-review-all]');
      if (bulk) {
        bulk.hidden = false;
        bulk.addEventListener('click', () => proposed.forEach(row => choose(row, 'include')));
      }
      advanced.querySelector('[data-add-row]').addEventListener('click', () => addRow(advanced).querySelector('select').focus());
      ['include','exclude'].forEach(decision => {
        const rows = saved?.[decision === 'include' ? key : `excluded_${key}`];
        if (!Array.isArray(rows)) return;
        rows.forEach(row => {
          if (!row || typeof row !== 'object') return;
          const existing = proposed.find(item => item.dataset.key === row.key &&
            Object.entries(JSON.parse(item.dataset.reviewValue)).every(([field,value]) => row[field] === value));
          if (existing) choose(existing, decision);
          else if (decision === 'include' || key === 'members') addRow(advanced, {...row, decision});
        });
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
      const result = {plan:[], members:[], excluded_plan:[], excluded_members:[], empty:false};
      section.querySelectorAll('[data-review-kind]:not([hidden])').forEach(group => {
        const key = group.dataset.reviewKind;
        if (key === 'members') {
          result.empty = section.querySelector('[data-empty-roster]')?.checked === true;
          result.empty_gaps = [...section.querySelectorAll('[data-empty-gap]:checked')].map(box => box.dataset.emptyGap);
        }
        group.querySelectorAll('[data-review-row]').forEach(row => {
          if (row.dataset.key) {
            const value = {...JSON.parse(row.dataset.reviewValue), key:row.dataset.key};
            if (row.querySelector('[data-include]').checked) result[key].push(value);
            if (row.querySelector('[data-exclude]').checked) result[`excluded_${key}`].push(value);
          } else {
            const {decision, ...value} = Object.fromEntries([...row.querySelectorAll('[data-review-field]')]
              .map(input => [input.dataset.reviewField,input.value]));
            result[decision === 'exclude' ? `excluded_${key}` : key].push(value);
          }
        });
      });
      return [section.dataset.reviewClass,result];
    }));
    historyForm.elements.review_data.value = JSON.stringify(data);
  });
}
