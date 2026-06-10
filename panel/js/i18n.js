/**
 * i18n - Client-side internationalization for the admin panel.
 *
 * Provides a t() function for translating UI strings with:
 * - Fallback chain (current locale → default locale → key)
 * - Placeholder interpolation (:placeholder syntax)
 * - Missing translation detection (console.warn + visual marker)
 */

class I18n {
    constructor() {
        this.locale = 'en';
        this.defaultLocale = 'en';
        this.fallbackLocale = 'en';
        this.translations = {};
        this.missingTranslations = new Set();
    }

    /**
     * Initialize i18n with translations from the server.
     * @param {Object} data - Translation data from API (locale, translations, default_locale, fallback_locale)
     */
    init(data) {
        if (!data || !data.translations) return;

        this.locale = data.locale || 'en';
        this.defaultLocale = data.default_locale || 'en';
        this.fallbackLocale = data.fallback_locale || this.defaultLocale;
        this.translations[this.locale] = data.translations || {};

        // Track which keys are using fallback
        if (data.using_fallback_for && data.using_fallback_for.length > 0) {
            console.warn(`i18n: ${data.using_fallback_for.length} translations missing in '${this.locale}', falling back to '${this.fallbackLocale}'`);
        }

        // Apply direction attribute for RTL languages
        const rtlLocales = ['ar', 'he', 'fa', 'ur', 'yi'];
        document.documentElement.setAttribute('dir', rtlLocales.includes(this.locale) ? 'rtl' : 'ltr');
        document.documentElement.setAttribute('lang', this.locale);

        console.log(`i18n: Initialized with locale '${this.locale}'`);
    }

    /**
     * Translate a key to the current locale.
     *
     * Fallback chain: current locale → fallback/default locale → raw key
     * Supports :placeholder interpolation via params object.
     * Logs missing translations to console and marks them visually.
     *
     * @param {string} key - The translation key.
     * @param {Object} [params={}] - Optional key-value pairs for placeholder substitution.
     * @returns {string} The translated string, or the key if not found.
     */
    t(key, params = {}) {
        // Try current locale first
        let str = this._getTranslation(key);

        // If not found, log and mark as missing
        if (str === null) {
            this._handleMissing(key);
            return key;
        }

        // Interpolate :placeholders
        return this._interpolate(str, params);
    }

    /**
     * Translate with plural support.
     * Selects singular or plural form based on count.
     *
     * @param {string} singular - Translation key for singular form.
     * @param {string} plural - Translation key for plural form.
     * @param {number} count - The count to determine plurality.
     * @param {Object} [params={}] - Optional params for placeholder substitution.
     * @returns {string} The translated string.
     */
    p(singular, plural, count, params = {}) {
        const key = count === 1 ? singular : plural;
        const mergedParams = Object.assign({ count: count }, params);
        return this.t(key, mergedParams);
    }

    /**
     * Get the current locale code.
     * @returns {string} Current locale code.
     */
    getLocale() {
        return this.locale;
    }

    /**
     * Check if a translation key exists in the current locale.
     * @param {string} key - The translation key to check.
     * @returns {boolean} True if the key exists and is translated.
     */
    has(key) {
        return this._getTranslation(key) !== null;
    }

    /**
     * Get all missing translation keys (for debugging/dashboard).
     * @returns {string[]} Array of missing translation keys.
     */
    getMissing() {
        return Array.from(this.missingTranslations);
    }

    // ── Private Methods ──────────────────────────────────────

    /**
     * Look up a translation key through the fallback chain.
     * @param {string} key - The translation key.
     * @returns {string|null} The translated string, or null if not found.
     */
    _getTranslation(key) {
        // Try current locale
        if (this.translations[this.locale] && this.translations[this.locale][key]) {
            return this.translations[this.locale][key];
        }

        // Try fallback/default locale
        const fallback = this.fallbackLocale || this.defaultLocale;
        if (fallback !== this.locale && this.translations[fallback] && this.translations[fallback][key]) {
            return this.translations[fallback][key];
        }

        return null;
    }

    /**
     * Handle a missing translation key.
     * Logs to console and adds to the missing set for tracking.
     * @param {string} key - The missing translation key.
     */
    _handleMissing(key) {
        if (!this.missingTranslations.has(key)) {
            this.missingTranslations.add(key);
            console.warn(`i18n: Missing translation for key '${key}' in locale '${this.locale}'`);

            // Mark elements with data-i18n attribute for visual debugging
            const elements = document.querySelectorAll(`[data-i18n="${key}"]`);
            elements.forEach(el => {
                el.classList.add('translation-missing');
                if (!el.title) {
                    el.title = `[Missing: ${key}]`;
                }
            });
        }
    }

    /**
     * Interpolate :placeholders in a string using params.
     * @param {string} str - The string with placeholders.
     * @param {Object} params - Key-value pairs for substitution.
     * @returns {string} The interpolated string.
     */
    _interpolate(str, params) {
        for (const [k, v] of Object.entries(params)) {
            str = str.replace(':' + k, String(v));
        }
        return str;
    }
}

// Create and export a single global instance
window.i18n = new I18n();
