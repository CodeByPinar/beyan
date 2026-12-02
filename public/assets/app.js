// Beyan — küçük ilerletmeler. Uygulama JavaScript kapalıyken de çalışır.
'use strict';

document.addEventListener('click', (ev) => {
  const el = ev.target.closest('[data-confirm]');
  if (el && !window.confirm(el.dataset.confirm)) {
    ev.preventDefault();
  }
  if (ev.target.closest('[data-print]')) {
    window.print();
  }
});

// "Hariç" ya da "Karar yok" seçiliyken uygulama alanlarını gizle.
document.querySelectorAll('.entry-form').forEach((form) => {
  const sync = () => {
    const v = form.querySelector('input[name="applicable"]:checked');
    form.classList.toggle('is-not-applicable', !v || v.value !== '1');
  };
  form.addEventListener('change', sync);
  sync();
});
