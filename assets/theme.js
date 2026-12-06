(() => {
  const saved = localStorage.getItem('theme');
  const theme = saved || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  document.documentElement.dataset.theme = theme;

  // Use the available browser width rather than a user-configured fixed maximum.
  document.documentElement.style.setProperty('--shell-width', '100vw');
})();

window.addEventListener('DOMContentLoaded', () => {
  const toggle = document.querySelector('[data-theme-toggle]');
  if (toggle) {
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
  }

  // Remove the obsolete width configuration from the settings page.
  document.querySelector('[data-shell-width]')?.closest('section')?.remove();
});
