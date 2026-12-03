document.addEventListener('DOMContentLoaded', () => {
  const sidebarToggles = document.querySelectorAll('[data-sidebar-toggle]');
  const sidebarBackdrop = document.getElementById('sidebar-backdrop');
  const setSidebar = (open) => {
    document.body.classList.toggle('sidebar-open', open);
    sidebarToggles.forEach((btn) => btn.setAttribute('aria-expanded', open ? 'true' : 'false'));
    try { localStorage.setItem('rst_sidebar', open ? 'open' : 'closed'); } catch (e) {}
  };
  if (sidebarToggles.length) {
    let saved = null;
    try { saved = localStorage.getItem('rst_sidebar'); } catch (e) {}
    setSidebar(saved === 'open');
    sidebarToggles.forEach((btn) => btn.addEventListener('click', () => setSidebar(!document.body.classList.contains('sidebar-open'))));
  }
  if (sidebarBackdrop) sidebarBackdrop.addEventListener('click', () => setSidebar(false));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setSidebar(false); });

  const recurrence = document.getElementById('recurrence_type');
  const weekdays = document.getElementById('weekdays');
  if (recurrence && weekdays) {
    const toggle = () => {
      weekdays.style.display = recurrence.value === 'weekly' ? '' : 'none';
    };
    recurrence.addEventListener('change', toggle);
    toggle();
  }

  const modalEl = document.getElementById('confirmModal');
  const modalText = document.getElementById('confirmModalText');
  const modalYes = document.getElementById('confirmModalYes');
  let pendingYes = null;
  window.showConfirm = (message, onYes) => {
    if (!modalEl || !window.bootstrap) { if (onYes) onYes(); return; }
    modalText.textContent = message;
    pendingYes = onYes || null;
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
  };
  if (modalYes) {
    modalYes.addEventListener('click', () => {
      bootstrap.Modal.getOrCreateInstance(modalEl).hide();
      const fn = pendingYes;
      pendingYes = null;
      if (fn) fn();
    });
  }

  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      if (form.dataset.confirmed === '1') return;
      e.preventDefault();
      window.showConfirm(form.dataset.confirm, () => {
        form.dataset.confirmed = '1';
        form.requestSubmit();
      });
    });
  });
});
