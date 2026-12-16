/**
 * The the revisions endpoints of the API client — getRevisions, getRevisionsWithType, getPageRevisions, restorePageRevision, getRevision, restoreRevision (GODFILE-13).
 *
 * Moved verbatim from api.js (529–571); the façade keeps the transport core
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
	async getRevisions(collectionName, entryId) {
		return this.get(this.path("/api/revisions/index.php"), {
			collection: collectionName,
			slug: entryId,
		});
	},


	async getRevisionsWithType(collectionName, slug, type) {
		const params = { slug, type };
		if (collectionName) params.collection = collectionName;
		return this.get(this.path("/api/revisions/index.php"), params);
	},


	async getPageRevisions(pageSlug) {
		return this.get(this.path("/api/revisions/index.php"), {
			slug: pageSlug,
			type: "page",
		});
	},


	async restorePageRevision(pageSlug, version) {
		return this.post(this.path("/api/revisions/restore.php"), {
			slug: pageSlug,
			version,
			type: "page",
		});
	},


	async getRevision(collectionName, entryId, revisionId) {
		return this.get(this.path("/api/revisions/show.php"), {
			collection: collectionName,
			slug: entryId,
			version: revisionId,
		});
	},


	// EDT-06: the field-level diff between two revision snapshots — the
	// dialog's selection answer and the restore confirm's undo summary.
	async getRevisionDiff(collectionName, entryId, from, to, locale) {
		const params = { collection: collectionName, slug: entryId, from, to };
		if (locale) params.locale = locale;
		return this.get(this.path("/api/revisions/diff.php"), params);
	},


	// EDT-10: the page half of the same seam — the page modal renders the
	// selection answer the entry modal has. The wire is the endpoint's page
	// branch (type=page, the slug is the resource); the answer shape is the
	// entry's own (data.fields).
	async getPageRevisionDiff(pageSlug, from, to, locale) {
		const params = { slug: pageSlug, type: "page", from, to };
		if (locale) params.locale = locale;
		return this.get(this.path("/api/revisions/diff.php"), params);
	},


	async restoreRevision(collectionName, entryId, revisionId) {
		return this.post(this.path("/api/revisions/restore.php"), {
			collection: collectionName,
			slug: entryId,
			version: revisionId,
		});
	},
});
