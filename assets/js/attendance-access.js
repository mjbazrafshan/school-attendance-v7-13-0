(() => {
  'use strict';
  const form = document.querySelector('#ha-form');
  if (!form) return;
  const links = JSON.parse(document.querySelector('#ha-map').textContent);
  const number = new Intl.NumberFormat('fa-IR');
  const clean = s => s.replace(/ي/g,'ی').replace(/ك/g,'ک').replace(/[\s\u200c]/g,'').toLowerCase();
  const groups = [...form.querySelectorAll('[data-group]')];
  const hints = {
    add:'مجوزهای فعلی با همان مهلت حفظ می‌شوند.',
    extend:'فقط مهلت مجوزهای معتبر و کوتاه‌تر افزایش می‌یابد.',
    revoke:'فقط مجوزهای درس‌ها و دبیران انتخابی در این بازه لغو می‌شوند.',
    close:'تمام مجوزهای کلاس‌های انتخابی در این بازه بسته می‌شوند. سوابق حضور باقی می‌مانند.'
  };
  function update() {
    const action = form.elements.operation.value;
    const close = action === 'close';
    form.querySelector('#ha-help').textContent = hints[action];
    form.querySelector('#ha-term').hidden = !['add','extend'].includes(action);
    form.querySelector('#ha-custom').hidden = form.elements.duration.value !== 'date';
    form.querySelector('#ha-again').hidden = form.elements.regrant.disabled = action !== 'add';
    let scope = links;
    let valid = true;
    groups.forEach((group,index) => {
      const field = group.dataset.group;
      const available = new Set(scope.map(link => link[index]));
      const search = clean(group.querySelector('[type=search]').value);
      const selected = new Set();
      let total = 0, visible = 0;
      group.hidden = close && index > 0;
      for (const box of group.querySelectorAll('[type=checkbox]')) {
        const label = box.closest('label');
        const id = Number(box.value);
        box.disabled = index > 0 && !available.has(id);
        label.hidden = box.disabled || !clean(label.textContent).includes(search);
        if (!label.hidden) visible++;
        if (box.disabled) continue;
        total++;
        if (box.checked || group.hidden) selected.add(id);
      }
      group.querySelector('small').hidden = visible > 0;
      group.querySelector('[data-total]').textContent = (selected.size === total && total ? 'همه · ' : '') + number.format(selected.size);
      form.querySelector('[data-count="'+field+'"]').textContent = number.format(selected.size);
      valid &&= selected.size > 0;
      scope = scope.filter(link => selected.has(link[index]));
    });
    form.querySelector('[type=submit]').disabled = !valid;
    form.querySelector('#ha-guide').textContent = valid ? 'تا تأیید نهایی، تغییری ثبت نمی‌شود.' : 'کلاس، درس و دبیر را انتخاب کنید. اگر درسی نیست، برنامه را بررسی کنید.';
  }
  groups.forEach(group => {
    group.querySelector('[type=search]').addEventListener('input',update);
    group.querySelectorAll('[data-set]').forEach(button => button.addEventListener('click',() => {
      for (const box of group.querySelectorAll('[type=checkbox]')) {
        if (!box.disabled) box.checked = button.dataset.set === 'all';
      }
      update();
    }));
  });
  form.addEventListener('change',update);
  // A full close always includes all subjects and teachers, also when a class was filtered.
  form.addEventListener('formdata',event => {
    if (form.elements.operation.value !== 'close') return;
    for (const group of groups.slice(1)) {
      const name = group.dataset.group+'[]';
      event.formData.delete(name);
      group.querySelectorAll('[type=checkbox]').forEach(box => event.formData.append(name,box.value));
    }
  });
  window.addEventListener('pageshow',update);
  update();
})();
