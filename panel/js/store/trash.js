/**
 * The Trash domain of the Store — loadTrash, restoreTrash, deleteTrash (QUALITY-43).
 *
 * Moved verbatim from store.js (940-994); the façade keeps the class core
 * (state map, permissions, subscribe/notify) and the load contract. Browser:
 * panel/index.php loads this file as a classic <script> right after store.js —
 * the bare `Store` below is the class declaration in store.js, a global
 * lexical binding shared across classic scripts. Jest: store.js requires this
 * file after publishing the class as globalThis.Store. Either way the methods
 * land on Store.prototype — same class, same singleton, same subscription
 * semantics; store.js keeps the import path.
 */

Object.assign(Store.prototype, {
	async loadTrash(collectionName) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.getTrash(collectionName);
			if (res.success) {
				this.update({
					trash: res.data?.entries || [],
					trashPagination: res.data?.pagination || null,
					loading: false,
				});
				return res.data?.entries || [];
			}
			this.update({ error: res.message, loading: false });
		} catch (err) {
			this.update({ error: err.message, loading: false });
		}
		return [];
	},

	async restoreTrash(collectionName, slug) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.restoreTrash(collectionName, slug);
			if (res.success) {
				await this.loadTrash(collectionName);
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

	async deleteTrash(collectionName, slug) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.deleteTrash(collectionName, slug);
			if (res.success) {
				await this.loadTrash(collectionName);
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
