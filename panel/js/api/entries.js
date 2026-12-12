/**
 * The the entries endpoints of the API client — getEntries, getEntry, createEntry, updateEntry, deleteEntry, createEntryTranslation, duplicateEntry (GODFILE-13).
 *
 * Moved verbatim from api.js (452–497); the façade keeps the transport core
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
	async getEntries(collectionName, locale) {
		const params = { collection: collectionName };
		if (locale) params.locale = locale;
		return this.get(this.path("/api/entries/index.php"), params);
	},


	async getEntry(collectionName, entryId, locale) {
		const params = { collection: collectionName, entryId };
		if (locale) params.locale = locale;
		return this.get(this.path("/api/entries/show.php"), params);
	},


	async createEntry(data) {
		return this.post(this.path("/api/entries/create.php"), data);
	},


	async updateEntry(collectionName, entryId, data) {
		data.collection = collectionName;
		data.entryId = entryId;
		data._slug = entryId;
		return this.post(this.path("/api/entries/update.php"), data);
	},


	async deleteEntry(collectionName, entryId, locale, translationOnly = false) {
		const payload = { collection: collectionName, entryId };
		if (locale) payload.locale = locale;
		// Deletes only the {slug}.{locale}.md file instead of the whole entry
		if (translationOnly) payload.translationOnly = "true";
		return this.delete(this.path("/api/entries/delete.php"), payload);
	},


	async createEntryTranslation(collectionName, entryId, targetLocale) {
		return this.post(this.path("/api/entries/translate.php"), {
			collection: collectionName,
			entryId,
			targetLocale,
		});
	},


	async duplicateEntry(collectionName, entryId, newTitle) {
		return this.post(this.path("/api/entries/duplicate.php"), {
			collection: collectionName,
			entryId,
			newTitle,
		});
	},
});
