/**
 * The the collections endpoints of the API client — getCollections, getCollection, createCollection, updateCollection, deleteCollection, duplicateCollection + getComponents (the Parts banner — the component picker belongs to collection blueprints, the fold recorded in issue #99) (GODFILE-13).
 *
 * Moved verbatim from api.js (412–442 + 446–448); the façade keeps the transport core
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
	async getCollections(locale) {
		const params = {};
		if (locale) params.locale = locale;
		return this.get(this.path("/api/collections/index.php"), params);
	},


	async getCollection(name, locale) {
		const params = { name };
		if (locale) params.locale = locale;
		return this.get(this.path("/api/collections/show.php"), params);
	},


	async createCollection(data) {
		return this.post(this.path("/api/collections/create.php"), data);
	},


	async updateCollection(name, data) {
		data.name = name;
		return this.post(this.path("/api/collections/update.php"), data);
	},


	async deleteCollection(name) {
		return this.delete(this.path("/api/collections/delete.php"), { name });
	},


	async duplicateCollection(name, newName) {
		return this.post(this.path("/api/collections/duplicate.php"), {
			name,
			newName,
		});
	},

	async getComponents() {
		return this.get(this.path("/api/components/index.php"));
	},
});
