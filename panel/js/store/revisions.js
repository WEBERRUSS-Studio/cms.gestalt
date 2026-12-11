/**
 * The Revisions domain of the Store — loadRevisions, restoreRevision (QUALITY-43).
 *
 * Moved verbatim from store.js (998-1034); the façade keeps the class core
 * (state map, permissions, subscribe/notify) and the load contract. Browser:
 * panel/index.php loads this file as a classic <script> right after store.js —
 * the bare `Store` below is the class declaration in store.js, a global
 * lexical binding shared across classic scripts. Jest: store.js requires this
 * file after publishing the class as globalThis.Store. Either way the methods
 * land on Store.prototype — same class, same singleton, same subscription
 * semantics; store.js keeps the import path.
 */

Object.assign(Store.prototype, {
	async loadRevisions(collectionName, entryId) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.getRevisions(collectionName, entryId);
			if (res.success) {
				this.update({
					revisions: res.data?.revisions || [],
					loading: false,
				});
				return res.data?.revisions || [];
			}
			this.update({ error: res.message, loading: false });
		} catch (err) {
			this.update({ error: err.message, loading: false });
		}
		return [];
	},

	async restoreRevision(collectionName, entryId, revisionId) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.restoreRevision(collectionName, entryId, revisionId);
			if (res.success) {
				await this.loadEntry(collectionName, entryId);
				await this.loadRevisions(collectionName, entryId);
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	},
});
