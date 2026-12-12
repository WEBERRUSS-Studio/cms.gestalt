/**
 * The the blueprint endpoints of the API client — getBlueprints, getBlueprint, updateBlueprint, getPageBlueprint, updatePageBlueprint (GODFILE-13).
 *
 * Moved verbatim from api.js (638–662); the façade keeps the transport core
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
	async getBlueprints() {
		return this.get(this.path("/api/blueprints/index.php"));
	},


	async getBlueprint(collection) {
		return this.get(this.path("/api/blueprints/show.php"), { collection });
	},


	async updateBlueprint(collection, blueprint) {
		return this.post(this.path("/api/blueprints/update.php"), {
			collection,
			blueprint: JSON.stringify(blueprint),
		});
	},


	async getPageBlueprint(slug) {
		return this.get(this.path("/api/pages/blueprint.php"), { slug });
	},


	async updatePageBlueprint(slug, fields) {
		return this.post(this.path("/api/pages/blueprint.php"), {
			slug,
			fields: JSON.stringify(fields),
		});
	},
});
