(() => {
  const saved = localStorage.getItem('theme');
  const theme = saved || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  document.documentElement.dataset.theme = theme;

  const savedWidth = Number.parseInt(localStorage.getItem('shellWidth') || '1180', 10);
  if (Number.isFinite(savedWidth) && savedWidth >= 800 && savedWidth <= 2400) {
    document.documentElement.style.setProperty('--shell-width', `${savedWidth}px`);
  }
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

  const widthInput = document.querySelector('[data-shell-width]');
  if (!widthInput) return;

  const widthValue = document.querySelector('[data-shell-width-value]');
  const applyWidth = (width) => {
    const parsed = Number.parseInt(width, 10);
    if (!Number.isFinite(parsed)) return;
    const clamped = Math.min(2400, Math.max(800, parsed));
    widthInput.value = String(clamped);
    document.documentElement.style.setProperty('--shell-width', `${clamped}px`);
    if (widthValue) widthValue.textContent = `${clamped} px`;
  };

  const initial = Number.parseInt(localStorage.getItem('shellWidth') || '1180', 10);
  applyWidth(initial);

  widthInput.addEventListener('input', () => applyWidth(widthInput.value));
  widthInput.closest('form')?.addEventListener('submit', () => {
    localStorage.setItem('shellWidth', widthInput.value);
  });
  widthInput.addEventListener('change', () => {
    localStorage.setItem('shellWidth', widthInput.value);
  });
});
