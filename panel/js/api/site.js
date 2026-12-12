/**
 * The the site-config endpoints of the API client — getSiteConfig, updateSiteConfig — the file's own "Site Config" domain; the pair sat at 406 and 666, the banner placement a measured artifact (GODFILE-13).
 *
 * Moved verbatim from api.js (406–408 + 666–668); the façade keeps the transport core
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
	async getSiteConfig() {
		return this.get(this.path("/api/site.php"));
	},

	async updateSiteConfig(data) {
		return this.post(this.path("/api/site.php"), data);
	},
});
