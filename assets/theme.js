(() => {
  const saved = localStorage.getItem('theme');
  const theme = saved || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  document.documentElement.dataset.theme = theme;
  localStorage.removeItem('shellWidth');

  // Override any stale cached stylesheet width limits and make the app shell
  // span the viewport on every page using the shared theme script.
  const responsiveLayout = document.createElement('style');
  responsiveLayout.textContent = `
    .shell {
      width: 100vw !important;
      max-width: 100vw !important;
      margin-left: calc(50% - 50vw) !important;
      padding-inline: 16px !important;
    }
    .table-wrap {
      width: 100% !important;
      max-width: none !important;
    }
    .table-wrap table {
      width: 100% !important;
      max-width: none !important;
    }
    @media (max-width: 760px) {
      .shell { padding-inline: 10px !important; }
    }
  `;
  document.head.appendChild(responsiveLayout);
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
