(() => {
  const saved = localStorage.getItem('theme');
  const theme = saved || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  document.documentElement.dataset.theme = theme;
  localStorage.removeItem('shellWidth');
})();

function showToast(message) {
  let toast = document.getElementById('app-toast');
  if (!toast) {
    toast = document.createElement('div');
    toast.id = 'app-toast';
    toast.className = 'toast';
    toast.setAttribute('role', 'status');
    toast.setAttribute('aria-live', 'polite');
    document.body.appendChild(toast);
  }
  toast.textContent = message;
  toast.classList.add('is-visible');
  clearTimeout(showToast._timer);
  showToast._timer = setTimeout(() => {
    toast.classList.remove('is-visible');
  }, 1800);
}

async function copyGameCode(game, code, button) {
  const text = `${game}\t${code}`;
  let ok = false;
  try {
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(text);
      ok = true;
    }
  } catch (_) {
    ok = false;
  }

  if (!ok) {
    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();
    try {
      ok = document.execCommand('copy');
    } catch (_) {
      ok = false;
    }
    textarea.remove();
  }

  if (ok) {
    showToast(`Kopiert: ${game}`);
    if (button) {
      const original = button.dataset.label || button.textContent;
      button.dataset.label = original;
      button.textContent = '✓ Kopiert';
      button.classList.add('is-copied');
      clearTimeout(button._copyTimer);
      button._copyTimer = setTimeout(() => {
        button.textContent = original;
        button.classList.remove('is-copied');
      }, 1500);
    }
  } else {
    showToast('Kopieren fehlgeschlagen');
  }
}

window.addEventListener('DOMContentLoaded', () => {
  // Theme toggle
  const toggle = document.querySelector('[data-theme-toggle]');
  if (toggle) {
    const render = () => {
      const dark = document.documentElement.dataset.theme === 'dark';
      toggle.textContent = dark ? '☀' : '☾';
      toggle.setAttribute('aria-label', dark ? 'Helles Theme aktivieren' : 'Dunkles Theme aktivieren');
      toggle.setAttribute('title', dark ? 'Helles Theme' : 'Dunkles Theme');
    };
    toggle.addEventListener('click', () => {
      const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
      document.documentElement.dataset.theme = next;
      localStorage.setItem('theme', next);
      render();
    });
    render();
  }

  // Remember collapsible card state (desktop defaults open for data-default-open="desktop")
  document.querySelectorAll('details[data-collapsible-key]').forEach((details) => {
    const key = `collapse:${details.dataset.collapsibleKey}`;
    const stored = localStorage.getItem(key);
    if (details.dataset.forceOpen === '1') {
      details.open = true;
    } else if (stored === '1') {
      details.open = true;
    } else if (stored === '0') {
      details.open = false;
    } else if (details.dataset.defaultOpen === 'desktop') {
      details.open = window.matchMedia('(min-width: 901px)').matches;
    }
    details.addEventListener('toggle', () => {
      localStorage.setItem(key, details.open ? '1' : '0');
    });
  });

  // Copy buttons using data attributes
  document.addEventListener('click', (event) => {
    const copyBtn = event.target.closest('[data-copy-btn]');
    if (!copyBtn) return;
    copyGameCode(copyBtn.dataset.game || '', copyBtn.dataset.code || '', copyBtn);
  });

  // One-click Used toggle without page reload (falls back to normal POST if JS is disabled)
  document.addEventListener('submit', async (event) => {
    const form = event.target.closest('[data-toggle-used-form]');
    if (!form) return;
    event.preventDefault();

    const button = form.querySelector('button[type="submit"]');
    if (button && button.disabled) return;
    if (button) button.disabled = true;

    try {
      const response = await fetch(window.location.href, {
        method: 'POST',
        body: new FormData(form),
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'fetch',
        },
      });
      if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
      }
      const data = await response.json();
      if (!data || !data.ok) {
        throw new Error(data?.error || 'Unbekannter Fehler');
      }

      const isUsed = Number(data.used) === 1;
      const row = form.closest('tr');
      if (row) {
        row.classList.toggle('is-used', isUsed);
        const badge = row.querySelector('.cell-used .badge');
        if (badge) {
          badge.classList.toggle('badge-used', isUsed);
          badge.classList.toggle('badge-free', !isUsed);
          badge.textContent = isUsed ? 'Verwendet' : 'Offen';
        }
        const editBtn = row.querySelector('[data-edit-btn]');
        if (editBtn) {
          editBtn.dataset.used = isUsed ? '1' : '0';
        }
      }
      if (button) {
        button.classList.toggle('is-used-state', isUsed);
        button.setAttribute('aria-pressed', isUsed ? 'true' : 'false');
        button.setAttribute('title', isUsed ? 'Als offen markieren' : 'Als verwendet markieren');
        button.textContent = isUsed ? 'Als offen' : 'Als benutzt';
      }
      showToast(isUsed ? 'Als verwendet markiert' : 'Als offen markiert');
    } catch (_) {
      showToast('Status konnte nicht geändert werden');
    } finally {
      if (button) button.disabled = false;
    }
  });

  // Edit modal dialog
  const dialog = document.getElementById('editDialog');
  if (dialog && typeof dialog.showModal === 'function') {
    const field = (name) => dialog.querySelector(`[name="${name}"]`);
    const titleEl = dialog.querySelector('[data-edit-title]');

    document.addEventListener('click', (event) => {
      const editBtn = event.target.closest('[data-edit-btn]');
      if (!editBtn) return;

      const id = editBtn.dataset.id || '';
      dialog.querySelectorAll('input[name="id"]').forEach((el) => {
        el.value = id;
      });
      if (field('provider')) field('provider').value = editBtn.dataset.provider || '';
      if (field('system')) field('system').value = editBtn.dataset.system || '';
      if (field('bundle')) field('bundle').value = editBtn.dataset.bundle || '';
      if (field('game')) field('game').value = editBtn.dataset.game || '';
      if (field('code')) field('code').value = editBtn.dataset.code || '';
      if (field('comment')) field('comment').value = editBtn.dataset.comment || '';
      if (field('used')) field('used').checked = editBtn.dataset.used === '1';
      if (titleEl) titleEl.textContent = `GameKey #${id} bearbeiten`;

      dialog.showModal();
    });

    dialog.querySelectorAll('[data-dialog-close]').forEach((btn) => {
      btn.addEventListener('click', () => dialog.close());
    });

    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) {
        dialog.close();
      }
    });
  }
});
