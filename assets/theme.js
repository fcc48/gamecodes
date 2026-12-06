(() => {
  const saved = localStorage.getItem('theme');
  const theme = saved || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  document.documentElement.dataset.theme = theme;
  localStorage.removeItem('shellWidth');

  // Keep the application shell and key list aligned with the viewport, including
  // when an older cached stylesheet still contains a max-width.
  const responsiveLayout = document.createElement('style');
  responsiveLayout.textContent = `
    .shell { width: 100vw !important; max-width: 100vw !important; margin-left: calc(50% - 50vw) !important; padding-inline: 16px !important; }
    .table-wrap, .table-wrap table { width: 100% !important; max-width: none !important; }
    .used-toggle-form { display: inline-flex; margin: 0 8px 0 0; }
    @media (max-width: 760px) { .shell { padding-inline: 10px !important; } }
  `;
  document.head.appendChild(responsiveLayout);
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

  // Place a CSRF-protected one-click Used toggle in the key row's action area,
  // next to the copy and edit controls.
  const table = Array.from(document.querySelectorAll('table')).find((candidate) =>
    Array.from(candidate.querySelectorAll('thead th')).some((th) => th.textContent.trim().toLowerCase() === 'used')
  );
  if (!table) return;

  const headers = Array.from(table.querySelectorAll('thead th'));
  const usedIndex = headers.findIndex((th) => th.textContent.trim().toLowerCase() === 'used');
  const csrfToken = document.querySelector('input[name="csrf_token"]')?.value;
  if (usedIndex < 0 || !csrfToken) return;

  table.querySelectorAll('tbody tr').forEach((row) => {
    const usedCell = row.cells[usedIndex];
    if (!usedCell || row.querySelector('.used-toggle-form')) return;

    const idCell = row.cells[0];
    const id = idCell?.querySelector('input[name="id"]')?.value || idCell?.textContent.trim();
    if (!/^\d+$/.test(id || '')) return;

    const form = document.createElement('form');
    form.method = 'post';
    form.action = 'toggle-used.php';
    form.className = 'used-toggle-form';

    const fields = {
      csrf_token: csrfToken,
      id,
      return_query: window.location.search
    };
    Object.entries(fields).forEach(([name, value]) => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = name;
      input.value = value;
      form.appendChild(input);
    });

    const button = document.createElement('button');
    button.type = 'submit';
    button.className = 'btn used-toggle-button';
    const currentlyUsed = /^(yes|ja|1|used)$/i.test(usedCell.textContent.trim());
    button.textContent = currentlyUsed ? 'Als unbenutzt markieren' : 'Als benutzt markieren';
    form.appendChild(button);

    // New compact action cell is placed after the copy cell and before edit.
    const copyIndex = headers.findIndex((th) => th.textContent.trim().toLowerCase().includes('kopieren'));
    const editIndex = headers.findIndex((th) => th.textContent.trim().toLowerCase().includes('bearbeit'));
    let actionAnchor = null;

    if (editIndex >= 0 && row.cells[editIndex]) {
      actionAnchor = row.cells[editIndex];
    } else if (copyIndex >= 0 && row.cells[copyIndex]) {
      actionAnchor = row.cells[copyIndex].nextElementSibling;
    }

    const actionCell = row.insertCell(editIndex >= 0 ? editIndex : row.cells.length);
    actionCell.appendChild(form);

    if (actionAnchor && actionAnchor !== actionCell) {
      actionAnchor.parentNode.insertBefore(actionCell, actionAnchor);
    }

    // Remove the old placement support if the script ever runs twice.
    usedCell.querySelectorAll('.used-toggle-form').forEach((oldForm) => {
      if (oldForm !== form) oldForm.remove();
    });
  });
});
