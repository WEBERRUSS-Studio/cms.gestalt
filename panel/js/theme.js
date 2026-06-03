/**
 * theme.js — Binary theme toggle (light / dark).
 * Loads after store.js and icons.js, before app.js.
 * Manages the data-theme attribute on <html>, localStorage persistence,
 * and store sync.
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'gestalt-theme';
    var THEME_DARK = 'dark';
    var THEME_LIGHT = 'light';

    /**
     * Read the stored theme preference from localStorage.
     * Falls back to system preference if missing or invalid.
     */
    function getPreferred() {
        try {
            var stored = localStorage.getItem(STORAGE_KEY);
            if (stored === THEME_LIGHT || stored === THEME_DARK) {
                return stored;
            }
        } catch (_) {}
        
        // Fallback: use system preference
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            return THEME_DARK;
        }
        return THEME_LIGHT;
    }

    /**
     * Apply a theme: set data-theme on <html>,
     * sync to store, and update the toggle button state.
     */
    function setTheme(theme) {
        var html = document.documentElement;
        html.setAttribute('data-theme', theme);

        // Sync to store
        if (window.store) {
            store.set('theme', theme);
        }

        // Update button aria-checked
        var btn = document.getElementById('theme-toggle');
        if (btn) {
            var isDark = theme === THEME_DARK;
            btn.setAttribute('aria-checked', isDark.toString());
            btn.setAttribute('aria-label', 'Switch to ' + (isDark ? 'light' : 'dark') + ' mode');
        }
    }

    /**
     * Toggle between light and dark.
     * Persists to localStorage and applies the change.
     */
    function toggle() {
        var current = getPreferred();
        var next = current === THEME_DARK ? THEME_LIGHT : THEME_DARK;
        try {
            localStorage.setItem(STORAGE_KEY, next);
        } catch (_) {}
        setTheme(next);
    }

    function init() {
        var btn = document.getElementById('theme-toggle');
        if (!btn) return;

        // Apply the stored preference on load
        setTheme(getPreferred());

        // Attach click handler
        btn.addEventListener('click', toggle);
        
        // Listen for system theme changes (if user hasn't set preference)
        if (window.matchMedia) {
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function(e) {
                // Only update if no stored preference
                try {
                    if (!localStorage.getItem(STORAGE_KEY)) {
                        setTheme(e.matches ? THEME_DARK : THEME_LIGHT);
                    }
                } catch (_) {}
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
