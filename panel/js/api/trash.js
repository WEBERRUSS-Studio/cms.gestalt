/**
 * The the trash endpoints of the API client — getTrash, restoreTrash, deleteTrash, emptyTrash (GODFILE-13).
 *
 * Moved verbatim from api.js (501–525); the façade keeps the transport core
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
	// params carries the paging members (page, limit) the store's walk uses
	// (QUALITY-107) — optional, so every existing caller keeps its wire.
	async getTrash(collectionName, params = {}) {
		return this.get(this.path("/api/trash/index.php"), {
			collection: collectionName || "",
			...params,
		});
	},


	async restoreTrash(collectionName, slug) {
		return this.post(this.path("/api/trash/restore.php"), {
			collection: collectionName,
			slug,
		});
	},


	async deleteTrash(collectionName, slug) {
		return this.delete(this.path("/api/trash/delete.php"), {
			collection: collectionName,
			slug,
		});
	},


	async emptyTrash(collectionName) {
		return this.delete(this.path("/api/trash/index.php"), {
			collection: collectionName || "",
		});
	},
});
