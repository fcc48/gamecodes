(() => {
  const saved = localStorage.getItem('theme');
  const theme = saved || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  document.documentElement.dataset.theme = theme;
  localStorage.removeItem('shellWidth');
})();

function getTranslations() {
  if (getTranslations._cache) return getTranslations._cache;
  const defaults = {
    btn_copied: '✓ Kopiert',
    btn_mark_used: 'Als benutzt',
    btn_mark_open: 'Als offen',
    btn_mark_used_title: 'Als verwendet markieren',
    btn_mark_open_title: 'Als offen markieren',
    status_used: 'Verwendet',
    status_open: 'Offen',
    toast_copied: 'Kopiert: {game}',
    toast_copy_failed: 'Kopieren fehlgeschlagen',
    toast_marked_used: 'Als verwendet markiert',
    toast_marked_open: 'Als offen markiert',
    toast_status_failed: 'Status konnte nicht geändert werden',
    err_unknown: 'Unbekannter Fehler',
    edit_dialog_title: 'GameKey #{id} bearbeiten',
    theme_to_light: 'Helles Theme aktivieren',
    theme_to_dark: 'Dunkles Theme aktivieren',
    theme_to_light_title: 'Helles Theme',
    theme_to_dark_title: 'Dunkles Theme',
  };
  const el = document.getElementById('app-i18n');
  if (el && el.textContent) {
    try {
      const parsed = JSON.parse(el.textContent);
      getTranslations._cache = Object.assign({}, defaults, parsed);
      return getTranslations._cache;
    } catch (_) {
      // fall through to defaults
    }
  }
  return defaults;
}

function tr(key, params) {
  let text = getTranslations()[key] || key;
  if (params) {
    Object.entries(params).forEach(([name, value]) => {
      text = text.replace(`{${name}}`, String(value));
    });
  }
  return text;
}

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
    showToast(tr('toast_copied', { game }));
    if (button) {
      const original = button.dataset.label || button.textContent;
      button.dataset.label = original;
      button.textContent = tr('btn_copied');
      button.classList.add('is-copied');
      clearTimeout(button._copyTimer);
      button._copyTimer = setTimeout(() => {
        button.textContent = original;
        button.classList.remove('is-copied');
      }, 1500);
    }
  } else {
    showToast(tr('toast_copy_failed'));
  }
}

window.addEventListener('DOMContentLoaded', () => {
  // Theme toggle
  const toggle = document.querySelector('[data-theme-toggle]');
  if (toggle) {
    const render = () => {
      const dark = document.documentElement.dataset.theme === 'dark';
      toggle.textContent = dark ? '☀' : '☾';
      toggle.setAttribute('aria-label', tr(dark ? 'theme_to_light' : 'theme_to_dark'));
      toggle.setAttribute('title', tr(dark ? 'theme_to_light_title' : 'theme_to_dark_title'));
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
        throw new Error(data?.error || tr('err_unknown'));
      }

      const isUsed = Number(data.used) === 1;
      const row = form.closest('tr');
      if (row) {
        row.classList.toggle('is-used', isUsed);
        const badge = row.querySelector('.cell-used .badge');
        if (badge) {
          badge.classList.toggle('badge-used', isUsed);
          badge.classList.toggle('badge-free', !isUsed);
          badge.textContent = tr(isUsed ? 'status_used' : 'status_open');
        }
        const editBtn = row.querySelector('[data-edit-btn]');
        if (editBtn) {
          editBtn.dataset.used = isUsed ? '1' : '0';
        }
      }
      if (button) {
        button.classList.toggle('is-used-state', isUsed);
        button.setAttribute('aria-pressed', isUsed ? 'true' : 'false');
        button.setAttribute('title', tr(isUsed ? 'btn_mark_open_title' : 'btn_mark_used_title'));
        button.textContent = tr(isUsed ? 'btn_mark_open' : 'btn_mark_used');
      }
      showToast(tr(isUsed ? 'toast_marked_used' : 'toast_marked_open'));
    } catch (_) {
      showToast(tr('toast_status_failed'));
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
      if (titleEl) titleEl.textContent = tr('edit_dialog_title', { id });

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
