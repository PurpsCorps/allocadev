// Interaksi umum AlloCaDev
(() => {
  // Sidebar mobile
  document.querySelectorAll('[data-sidebar-open]').forEach(b => b.addEventListener('click', () => document.body.classList.add('nav-open')));
  document.querySelectorAll('[data-sidebar-close]').forEach(b => b.addEventListener('click', () => document.body.classList.remove('nav-open')));

  // Modal form yang dibuka otomatis (mode tambah / ubah)
  document.querySelectorAll('dialog[data-autoopen]').forEach(d => {
    if (typeof d.showModal === 'function') d.showModal(); else d.setAttribute('open', '');
    d.addEventListener('cancel', e => { e.preventDefault(); location.href = location.pathname; });
  });

  // Konfirmasi sebelum aksi yang tidak dapat dibatalkan
  document.querySelectorAll('form[data-confirm]').forEach(f => f.addEventListener('submit', e => {
    if (!confirm(f.dataset.confirm)) e.preventDefault();
  }));

  // Flash otomatis memudar
  setTimeout(() => document.querySelectorAll('.flash-success').forEach(el => {
    el.style.transition = 'opacity .4s'; el.style.opacity = '0';
    setTimeout(() => el.remove(), 450);
  }), 6000);
})();
