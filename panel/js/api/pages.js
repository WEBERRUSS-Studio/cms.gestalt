/**
 * The the pages endpoints of the API client — getPages, getPage, createPage, updatePage, deletePage (GODFILE-13).
 *
 * Moved verbatim from api.js (341–366); the façade keeps the transport core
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
	async getPages(locale) {
		const params = {};
		if (locale) params.locale = locale;
		return this.get(this.path("/api/pages/index.php"), params);
	},


	async getPage(slug, locale) {
		const params = { slug };
		if (locale) params.locale = locale;
		return this.get(this.path("/api/pages/show.php"), params);
	},


	async createPage(data) {
		return this.post(this.path("/api/pages/create.php"), data);
	},


	async updatePage(slug, data) {
		data._slug = slug;
		return this.post(this.path("/api/pages/update.php"), data);
	},


	async deletePage(slug, locale = null) {
		const data = { slug };
		if (locale) data.locale = locale;
		return this.delete(this.path("/api/pages/delete.php"), data);
	},
});
