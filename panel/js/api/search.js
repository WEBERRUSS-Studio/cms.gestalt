/**
 * The the search endpoint of the API client — search (GODFILE-13).
 *
 * Moved verbatim from api.js (602–612); the façade keeps the transport core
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
	/**
	 * Full text search across collection entries.
	 * The panel's search box called api.search() which did not exist: the call
	 * threw a TypeError that the input handler swallowed, so the dropdown stayed
	 * hidden and no request was ever made.
	 */
	async search(query) {
		return this.get(this.path("/api/search.php"), { q: query });
	},
});
