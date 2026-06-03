/**
 * theme.js — Three-state theme toggle (auto / light / dark).
 * Loads after store.js and icons.js, before app.js.
 * Manages the data-theme attribute on <html>, localStorage persistence,
 * and store sync.
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'gestalt-theme';
    var STATES = ['auto', 'light', 'dark'];
    var ICONS = { auto: 'monitor', light: 'sun', dark: 'moon' };
    var LABELS = { auto: 'Follow system theme', light: 'Light mode', dark: 'Dark mode' };

    /**
     * Read the stored theme preference from localStorage.
     * Falls back to 'auto' if missing or if localStorage is unavailable.
     */
    function getPreferred() {
        try {
            return localStorage.getItem(STORAGE_KEY) || 'auto';
        } catch (_) {
            return 'auto';
        }
    }

    /**
     * Apply a theme state: set/remove data-theme on <html>,
     * sync to store, and update the toggle button's icon and label.
     */
    function setTheme(theme) {
        var html = document.documentElement;
        if (theme === 'auto') {
            html.removeAttribute('data-theme');
        } else {
            html.setAttribute('data-theme', theme);
        }

        // Sync to store
        if (window.store) {
            store.set('theme', theme);
        }

        // Update button
        var btn = document.getElementById('theme-toggle');
        if (btn) {
            btn.innerHTML = window.icon(ICONS[theme], 16);
            btn.setAttribute('aria-label', 'Theme: ' + LABELS[theme] + '. Click to cycle.');
        }
    }

    /**
     * Cycle to the next theme state: auto → light → dark → auto.
     * Persists to localStorage and applies the change.
     */
    function cycle() {
        var current = getPreferred();
        var idx = STATES.indexOf(current);
        var next = STATES[(idx + 1) % STATES.length];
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
        btn.addEventListener('click', cycle);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();