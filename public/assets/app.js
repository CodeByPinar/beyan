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

// Açık / koyu tema: seçim tarayıcıda saklanır; seçilmemişse sistem teması geçerli.
document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const d = document.documentElement;
    const dark = d.dataset.theme ? d.dataset.theme === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
    d.dataset.theme = dark ? 'light' : 'dark';
    try { localStorage.setItem('beyan-theme', d.dataset.theme); } catch (e) { /* yok say */ }
  });
});

// Dar ekranda kenar çubuğu çekmece olarak açılır.
document.querySelectorAll('[data-menu]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const open = document.body.classList.toggle('menu-open');
    document.querySelectorAll('.menu-btn').forEach((b) => b.setAttribute('aria-expanded', String(open)));
  });
});
document.addEventListener('keydown', (ev) => {
  if (ev.key === 'Escape') document.body.classList.remove('menu-open');
  // "/" ile aramaya odaklan (yazı alanında değilken).
  if (ev.key === '/' && !ev.target.closest('input, textarea, select, [contenteditable]')) {
    const q = document.querySelector('.top-search input');
    if (q) { ev.preventDefault(); q.focus(); }
  }
});
