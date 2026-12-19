/* Global theme controller: persistent dark/light mode with navbar-origin circular reveal. */
(() => {
    'use strict';

    const root = document.documentElement;
    const button = document.getElementById('theme-toggle');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const storageKey = 'aise-exam-theme';

    const currentTheme = () => root.dataset.theme === 'light' ? 'light' : 'dark';

    const updateControls = (theme) => {
        const next = theme === 'light' ? 'dark' : 'light';
        if (button) {
            const icon = button.querySelector('.theme-toggle-icon');
            const label = button.querySelector('.theme-toggle-label');
            if (icon) icon.textContent = next === 'light' ? '☼' : '☾';
            if (label) label.textContent = next === 'light' ? 'Terang' : 'Gelap';
            button.setAttribute('aria-label', `Beralih ke mode ${next === 'light' ? 'terang' : 'gelap'}`);
            button.setAttribute('aria-pressed', String(theme === 'light'));
            button.title = `Aktifkan mode ${next === 'light' ? 'terang' : 'gelap'}`;
        }

        // Keep the existing exam-specific light palette in sync with the global theme.
        document.querySelectorAll('.exam-shell').forEach((shell) => {
            shell.dataset.theme = theme;
        });
    };

    const applyTheme = (theme) => {
        root.dataset.theme = theme;
        updateControls(theme);
        try { window.localStorage.setItem(storageKey, theme); } catch (_) { /* Storage may be disabled. */ }
    };

    updateControls(currentTheme());

    if (!button) return;

    button.addEventListener('click', () => {
        const nextTheme = currentTheme() === 'dark' ? 'light' : 'dark';

        if (reducedMotion.matches || typeof document.startViewTransition !== 'function') {
            applyTheme(nextTheme);
            return;
        }

        const rect = button.getBoundingClientRect();
        const originX = rect.left + rect.width / 2;
        const originY = rect.top + rect.height / 2;
        root.style.setProperty('--theme-origin-x', `${originX}px`);
        root.style.setProperty('--theme-origin-y', `${originY}px`);

        try {
            document.startViewTransition(() => applyTheme(nextTheme));
        } catch (_) {
            // If the browser rejects a view transition, theme switching must still work.
            applyTheme(nextTheme);
        }
    });
})();
