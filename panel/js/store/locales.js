/**
 * The Locales domain of the Store — loadLocales, setLocale, setUILocale, pollTranslationUpdates, startTranslationPolling, stopTranslationPolling, loadTranslations, refreshAllData, loadTranslationStatus, translateEntry, updateLocaleConfig, loadTranslationOverview, bulkCreateEntryTranslations, bulkCreatePageTranslations (QUALITY-43).
 *
 * Moved verbatim from store.js (1038-1325); the façade keeps the class core
 * (state map, permissions, subscribe/notify) and the load contract. Browser:
 * panel/index.php loads this file as a classic <script> right after store.js —
 * the bare `Store` below is the class declaration in store.js, a global
 * lexical binding shared across classic scripts. Jest: store.js requires this
 * file after publishing the class as globalThis.Store. Either way the methods
 * land on Store.prototype — same class, same singleton, same subscription
 * semantics; store.js keeps the import path.
 */

Object.assign(Store.prototype, {
	async loadLocales() {
		try {
			const res = await api.getLocales();
			if (res.success) {
				const data = res.data || {};
				// Derive default locale from first position in array
				const locales = data.locales || [];
				this.update({
					availableLocales: locales,
					defaultLocale: locales.length > 0 ? locales[0].code : "en",
				});
				// Restore locale from localStorage or default to configured default
				const savedLocale = localStorage.getItem("gestalt.locale");
				if (
					savedLocale &&
					(data.locales || []).some((l) => l.code === savedLocale)
				) {
					this.set("currentLocale", savedLocale);
				} else {
					this.set("currentLocale", data.default_locale || "en");
				}
				// Restore the admin UI's own display language independently —
				// separate localStorage key, never tied to the content locale above.
				// Precedence (E36): an explicit local choice wins; otherwise ask the
				// server, which answers from the session the panel itself writes in
				// setUILocale() -> api.setLocale(). Before this, the boot fell straight
				// to default_locale and the session preference was written but never
				// read — a language switch did not survive another browser.
				const savedUILocale = localStorage.getItem("gestalt.uiLocale");
				if (
					savedUILocale &&
					(data.locales || []).some((l) => l.code === savedUILocale)
				) {
					this.set("uiLocale", savedUILocale);
				} else if (data.locale && (data.locales || []).some((l) => l.code === data.locale)) {
					this.set("uiLocale", data.locale);
				} else {
					this.set("uiLocale", data.default_locale || "en");
				}
				return data;
			}
		} catch (err) {
			console.error("Failed to load locales:", err);
		}
		return null;
	},

	/**
	 * Switch which language of *content* (entries/pages) is being viewed/edited.
	 * Does not touch the admin UI's own display language — see setUILocale().
	 */
	async setLocale(locale) {
		if (!this.state.availableLocales.some((l) => l.code === locale)) {
			return false;
		}

		this.set("currentLocale", locale);
		localStorage.setItem("gestalt.locale", locale);

		// Refresh all current data with new locale
		await this.refreshAllData();

		return true;
	},

	/**
	 * Switch the admin panel's own display language (nav labels, buttons, etc.).
	 * Independent of setLocale(), which switches content locale instead.
	 */
	async setUILocale(locale) {
		if (!this.state.availableLocales.some((l) => l.code === locale)) {
			return false;
		}

		// Persist to server best-effort — never block the client-side switch
		try {
			await api.setLocale(locale);
		} catch (err) {
			console.warn("i18n: Could not persist UI locale to server:", err);
		}

		this.set("uiLocale", locale);
		localStorage.setItem("gestalt.uiLocale", locale);

		// Reload UI translations for the new language
		await this.loadTranslations(locale);

		this.notify();
		if (typeof window.i18n !== "undefined") {
			window.i18n.applyDataI18n();
		}

		return true;
	},

	/**
	 * Periodically check for new translation versions.
	 */
	async pollTranslationUpdates() {
		try {
			const res = await api.getUITranslations(this.state.uiLocale);
			if (res.success && typeof window.i18n !== "undefined") {
				if (window.i18n.updateIfNewer(res.data)) {
					console.log("i18n: New translations detected and loaded.");
					this.notify();
				}
			}
		} catch (err) {
			console.error("Failed to poll translation updates:", err);
		}
	},

	/**
	 * Starts the translation polling loop.
	 */
	startTranslationPolling(intervalMs = 30000) {
		this.stopTranslationPolling();
		this._translationPollInterval = setInterval(
			() => this.pollTranslationUpdates(),
			intervalMs,
		);
	},

	/**
	 * Stops the translation polling loop.
	 */
	stopTranslationPolling() {
		if (this._translationPollInterval) {
			clearInterval(this._translationPollInterval);
			this._translationPollInterval = null;
		}
	},

	/**
	 * Load UI translations from the server and initialize i18n.
	 */
	async loadTranslations(locale) {
		const targetLocale =
			locale || this.state.uiLocale || this.state.defaultLocale;
		try {
			const res = await api.getUITranslations(targetLocale);
			if (res.success && res.data) {
				this.set("uiTranslations", res.data.translations || {});

				// Initialize the global i18n instance if available
				if (typeof window.i18n !== "undefined") {
					window.i18n.init(res.data);
				}

				return res.data;
			}
		} catch (err) {
			console.error("Failed to load UI translations:", err);
		}
		return null;
	},

	/**
	 * Refresh all current data after a locale change.
	 * Reloads the active view data with the new locale filter.
	 */
	async refreshAllData() {
		// Notify listeners so the UI can re-render with new translations
		this.notify();

		// If we have an active route handler, trigger a refresh via router
		if (typeof router !== "undefined" && typeof router.refresh === "function") {
			await router.refresh();
		}

		// Re-apply data-i18n to any elements rendered by the route handler
		if (typeof window.i18n !== "undefined") {
			window.i18n.applyDataI18n();
		}
	},

	async loadTranslationStatus(collectionName) {
		try {
			const res = await api.getTranslationStatus(
				collectionName,
				this.state.currentLocale,
			);
			if (res.success) {
				this.set("translationStatus", res.data);
				return res.data;
			}
		} catch (err) {
			console.error("Failed to load translation status:", err);
		}
		return null;
	},

	async translateEntry(collectionName, entryId, targetLocale) {
		this.update({ loading: true, error: null });
		try {
			// Handle pages separately
			if (collectionName === "pages") {
				const res = await api.translatePage(entryId, targetLocale);
				if (res.success) {
					await this.loadPages();
					this.set("loading", false);
					return res;
				}
				this.update({ error: res.message, loading: false });
				return { success: false, message: res.message || "Unknown error" };
			}

			const res = await api.translateEntry(collectionName, entryId, targetLocale);
			if (res.success) {
				await this.loadCollection(collectionName);
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	},

	async updateLocaleConfig(config) {
		this.update({ loading: true, error: null });
		try {
			const res = await api.updateLocaleConfig(config);
			if (res.success) {
				await this.loadLocales();
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	},

	async loadTranslationOverview(type, collection) {
		try {
			const res = await api.getTranslationOverview(type, collection);
			if (res.success) {
				this.set("translationOverview", res.data);
				return res.data;
			}
		} catch (err) {
			console.error("Failed to load translation overview:", err);
		}
		return null;
	},

	async bulkCreateEntryTranslations(collectionName, items, targetLocale) {
		this.update({ loading: true, error: null });
		try {
			const res = await api.bulkCreateTranslations(
				collectionName,
				items,
				targetLocale,
			);
			if (res.success) {
				await this.loadCollection(collectionName);
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	},

	async bulkCreatePageTranslations(items, targetLocale) {
		this.update({ loading: true, error: null });
		try {
			const res = await api.bulkCreatePageTranslations(items, targetLocale);
			if (res.success) {
				await this.loadPages();
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	},
});
