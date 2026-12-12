/**
 * The the activity endpoint of the API client — getActivityLog (GODFILE-13).
 *
 * Moved verbatim from api.js (575–577); the façade keeps the transport core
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
	async getActivityLog(page = 1, limit = 20) {
		return this.get(this.path("/api/activity/index.php"), { page, limit });
	},
});
