/**
 * i18n - Client-side internationalization for the admin panel.
 *
 * Provides a t() function for translating UI strings with:
 * - Fallback chain (current locale → default locale → key)
 * - Placeholder interpolation ({placeholder} syntax)
 * - Missing translation detection (console.warn + visual marker)
 */

class I18n {
	constructor() {
		this.locale = "en";
		this.defaultLocale = "en";
		this.fallbackLocale = "en";
		this.translations = {};
		this.missingTranslations = new Set();
		this.version = 0;
	}

	/**
	 * Initialize i18n with translations from the server.
	 *
	 * @param {Object} data - Translation data from API (locale, translations, default_locale, fallback_locale, version)
	 * @param {Object} [options] - `{applyRoot}` scopes the data-i18n apply to
	 *   a subtree (PANELUI-12: the pre-auth catalog subset carries the login
	 *   screen's keys only — a whole-document apply would mark every key
	 *   outside the subset missing). Defaults to the document.
	 */
	init(data, options = {}) {
		if (!data || !data.translations) return;

		this.locale = data.locale || "en";
		this.defaultLocale = data.default_locale || "en";
		this.fallbackLocale = data.fallback_locale || this.defaultLocale;
		this.translations = data.translations || {};
		this.version = data.version || 0;

		// Track which keys are using fallback
		if (data.using_fallback_for && data.using_fallback_for.length > 0) {
			console.warn(
				`i18n: ${data.using_fallback_for.length} translations missing in '${this.locale}', falling back to '${this.fallbackLocale}'`,
			);
		}

		// Apply direction attribute for RTL languages
		const rtlLocales = ["ar", "he", "fa", "ur", "yi"];
		document.documentElement.setAttribute(
			"dir",
			rtlLocales.includes(this.locale) ? "rtl" : "ltr",
		);
		document.documentElement.setAttribute("lang", this.locale);

		console.log(
			`i18n: Initialized with locale '${this.locale}' (version: ${this.version})`,
		);

		this.applyDataI18n(options.applyRoot || document);
	}

	/**
	 * Update translations if the version has changed.
	 * @param {Object} data - New translation data from API
	 * @returns {boolean} True if updated, false otherwise.
	 */
	updateIfNewer(data) {
		if (data && data.version > this.version) {
			this.init(data);
			return true;
		}
		return false;
	}

	/**
	 * Translate a key to the current locale.
	 *
	 * Fallback chain: current locale → fallback/default locale → raw key
	 * Supports {placeholder} interpolation via params object.
	 * Logs missing translations to console and marks them visually.
	 *
	 * @param {string} key - The translation key.
	 * @param {Object} [params={}] - Optional key-value pairs for placeholder substitution.
	 * @returns {string} The translated string, or the key if not found.
	 */
	t(key, params = {}) {
		// Try current locale first
		const str = this._getTranslation(key);

		// If not found, log and mark as missing
		if (str === null) {
			this._handleMissing(key);
			return key;
		}

		// Interpolate {placeholders}
		return this._interpolate(str, params);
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

	/**
	 * Apply translations to elements with data-i18n and data-i18n-attr attributes.
	 * Called on i18n.init() and when locale changes.
	 *
	 * @param {Element|Document} [root=document] - the subtree to apply to
	 *   (PANELUI-12: the pre-auth path applies the catalog subset to the
	 *   login screen only — the subset carries its keys only).
	 */
	applyDataI18n(root = document) {
		// Translate text content
		root.querySelectorAll("[data-i18n]").forEach((el) => {
			const key = el.getAttribute("data-i18n");
			if (key) {
				const paramsAttr = el.getAttribute("data-i18n-params");
				let params = {};
				if (paramsAttr) {
					try {
						params = JSON.parse(paramsAttr);
					} catch {
						// ignore malformed params, fall back to no interpolation
					}
				}
				el.textContent = this.t(key, params);
			}
		});

		// Translate attributes
		root.querySelectorAll("[data-i18n-attr]").forEach((el) => {
			const attrSpec = el.getAttribute("data-i18n-attr");
			if (attrSpec) {
				const colonIndex = attrSpec.indexOf(":");
				if (colonIndex > 0) {
					const attrName = attrSpec.substring(0, colonIndex);
					const key = attrSpec.substring(colonIndex + 1);
					el.setAttribute(attrName, this.t(key));
				}
			}
		});

		// Translate elements where textContent equals an i18n key
		// (handles keys rendered as textContent that weren't originally data-i18n)
		root.querySelectorAll("[data-i18n-key]").forEach((el) => {
			const key = el.getAttribute("data-i18n-key");
			if (key) {
				el.textContent = this.t(key);
			}
		});
	}

	/**
	 * Translate a key with placeholder interpolation.
	 * Alias for t() — exported for convenience in templates.
	 * @param {string} key - The translation key.
	 * @param {Object} [params={}] - Optional params for {placeholder} substitution.
	 * @returns {string} The translated string.
	 */
	translate(key, params = {}) {
		return this.t(key, params);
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
		if (
			fallback !== this.locale &&
			this.translations[fallback] &&
			this.translations[fallback][key]
		) {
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
			console.warn(
				`i18n: Missing translation for key '${key}' in locale '${this.locale}'`,
			);

			// Mark elements with data-i18n attribute for visual debugging
			const elements = document.querySelectorAll(`[data-i18n="${key}"]`);
			elements.forEach((el) => {
				el.classList.add("translation-missing");
				if (!el.title) {
					el.title = `[Missing: ${key}]`;
				}
			});
		}
	}

	/**
	 * Interpolate {placeholders} in a string using params.
	 * @param {string} str - The string with placeholders.
	 * @param {Object} params - Key-value pairs for substitution.
	 * @returns {string} The interpolated string.
	 */
	_interpolate(str, params) {
		for (const [k, v] of Object.entries(params)) {
			str = str.replace("{" + k + "}", String(v));
		}
		return str;
	}
}

// Create and export a single global instance
window.i18n = new I18n();

// Export for testing
if (typeof module !== "undefined" && module.exports) {
	module.exports = { I18n };
}
