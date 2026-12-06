(() => {
  const saved = localStorage.getItem('theme');
  const theme = saved || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  document.documentElement.dataset.theme = theme;

  // Remove obsolete width configuration persisted by earlier versions.
  localStorage.removeItem('shellWidth');
})();

window.addEventListener('DOMContentLoaded', () => {
  const toggle = document.querySelector('[data-theme-toggle]');
  if (!toggle) return;

  const render = () => {
    const dark = document.documentElement.dataset.theme === 'dark';
    toggle.innerHTML = dark ? '☀' : '☾';
    toggle.setAttribute('aria-label', dark ? 'Helles Theme aktivieren' : 'Dunkles Theme aktivieren');
  };

  toggle.addEventListener('click', () => {
    const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = next;
    localStorage.setItem('theme', next);
    render();
  });
  render();
});
