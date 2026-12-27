(() => {
  const root = document.documentElement;
  const THEME_KEY = 'sgc-campo-theme';
  const LEGACY_KEY = 'sgc-theme';

  const getStoredTheme = () => {
    try {
      const value = localStorage.getItem(THEME_KEY) || localStorage.getItem(LEGACY_KEY);
      return value === 'dark' ? 'dark' : 'light';
    } catch {
      return 'light';
    }
  };

  const syncControls = (theme) => {
    const dark = theme === 'dark';
    document.querySelectorAll('[data-public-theme-toggle]').forEach((button) => {
      button.setAttribute('aria-pressed', String(dark));
      button.setAttribute('title', dark ? 'Ativar tema claro' : 'Ativar tema escuro');
      button.setAttribute('aria-label', dark ? 'Ativar tema claro' : 'Ativar tema escuro');
    });
    const checkbox = document.getElementById('sgcDarkMode');
    if (checkbox && checkbox.type === 'checkbox') {
      checkbox.checked = dark;
    }
  };

  const applyTheme = (theme, { persist = false } = {}) => {
    const dark = theme === 'dark';
    const next = dark ? 'dark' : 'light';
    root.dataset.theme = next;

    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) {
      meta.content = dark ? '#0f1514' : '#173c2e';
    }

    const manifest = document.querySelector('link[rel="manifest"]');
    if (manifest) {
      manifest.href = dark ? '/manifest-dark.json?v=campo' : '/manifest.json?v=campo';
    }

    if (persist) {
      try {
        localStorage.setItem(THEME_KEY, next);
      } catch {}
    }

    syncControls(next);
  };

  applyTheme(getStoredTheme());

  document.addEventListener('click', (event) => {
    const toggle = event.target.closest?.('[data-public-theme-toggle]');
    if (!toggle) return;
    applyTheme(root.dataset.theme === 'dark' ? 'light' : 'dark', { persist: true });
  });

  document.addEventListener('change', (event) => {
    const target = event.target;
    if (target && target.id === 'sgcDarkMode' && target.type === 'checkbox') {
      applyTheme(target.checked ? 'dark' : 'light', { persist: true });
    }
  });

  document.addEventListener('DOMContentLoaded', () => {
    syncControls(root.dataset.theme === 'dark' ? 'dark' : 'light');
  });
})();
