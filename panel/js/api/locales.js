/**
 * The the locales endpoints of the API client — getLocales, getUITranslations, getTranslationDiff, getTranslationStatus, translateEntry, translatePage, getTranslationOverview, setLocale, bulkCreateTranslations, getCollectionCoverage, bulkCreatePageTranslations, updateLocaleConfig (GODFILE-13).
 *
 * Moved verbatim from api.js (672–759); the façade keeps the transport core
 * (the verbs, request()'s response policy, the CSRF trio) and the load
 * contract. Browser: panel/index.php loads this file as a classic <script>
 * right after api.js — the bare `ApiClient` below is the class declaration
 * in api.js, a global lexical binding shared across classic scripts. Jest:
 * api.js requires this file after publishing the class as
 * globalThis.ApiClient. Either way the methods land on ApiClient.prototype —
 * same class, same instance, same wire: every path() string and request
 * shape is verbatim (PILLAR-07, issue #99).
 */

Object.assign(ApiClient.prototype, {
	async getLocales() {
		// Add cache-bust to ensure fresh data after POST operations
		const cacheBust = new URLSearchParams({ _t: Date.now() });
		return this.get(`${this.path("/api/locales/index.php")}?${cacheBust}`);
	},


	async getUITranslations(locale) {
		const params = {};
		if (locale) params.locale = locale;
		return this.get(this.path("/api/locales/ui.php"), params);
	},


	async getTranslationDiff(source, target) {
		const params = {};
		if (source) params.source = source;
		if (target) params.target = target;
		return this.get(this.path("/api/locales/diff.php"), params);
	},


	async getTranslationStatus(collectionName, locale) {
		return this.get(this.path("/api/locales/translations.php"), {
			collection: collectionName,
			locale,
		});
	},


	async translateEntry(collectionName, entryId, targetLocale) {
		return this.post(this.path("/api/entries/translate.php"), {
			collection: collectionName,
			entryId,
			targetLocale,
		});
	},


	async translatePage(pageSlug, targetLocale) {
		return this.post(this.path("/api/pages/translate.php"), {
			pageSlug,
			targetLocale,
		});
	},


	async getTranslationOverview(type, collection) {
		const params = new URLSearchParams({ type });
		if (collection) {
			params.set("collection", collection);
		}
		return this.get(
			this.path("/api/locales/translations.php") + "?" + params.toString(),
		);
	},


	async setLocale(locale) {
		return this.post(this.path("/api/locales/index.php"), {
			action: "set",
			locale,
		});
	},


	async bulkCreateTranslations(collectionName, items, targetLocale) {
		return this.post(this.path("/api/entries/bulk-translate.php"), {
			collection: collectionName,
			items: JSON.stringify(items),
			targetLocale,
		});
	},


	// T4-3: Get translation coverage for all collections
	async getCollectionCoverage() {
		return this.get(
			this.path("/api/locales/translations.php") + "?type=collections",
		);
	},


	async bulkCreatePageTranslations(items, targetLocale) {
		return this.post(this.path("/api/pages/bulk-translate.php"), {
			items: JSON.stringify(items),
			targetLocale,
		});
	},


	async updateLocaleConfig(config) {
		return this.post(this.path("/api/locales/index.php"), {
			action: "update-all",
			locales: JSON.stringify(config.locales),
			default_locale: config.default_locale,
			fallback_locale: config.fallback_locale,
		});
	},
});
