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

// The trash API caps a page at 100 and defaults to 20
// (api/trash/index.php): one unparamed fetch made a trash past the cap
// silently invisible and left "Empty Trash" iterating a truncated list
// (QUALITY-107). The store pages through until the answer says there is no
// more. The page cap bounds a pathological trash — 20 pages × 100; larger
// than this is a data problem, not a list problem, and the walk must not be
// unbounded.
const TRASH_PAGE_LIMIT = 100;
const TRASH_MAX_PAGES = 20;

Object.assign(Store.prototype, {
	async loadTrash(collectionName) {
		this.update({ loading: true, error: null });

		try {
			const entries = [];
			let pagination = null;
			for (let page = 1; page <= TRASH_MAX_PAGES; page++) {
				const res = await api.getTrash(collectionName, {
					page,
					limit: TRASH_PAGE_LIMIT,
				});
				if (!res.success) {
					this.update({ error: res.message, loading: false });
					return [];
				}
				entries.push(...(res.data?.entries || []));
				pagination = res.data?.pagination || null;
				if (!pagination?.has_more) break;
			}
			this.update({
				trash: entries,
				trashPagination: pagination,
				loading: false,
			});
			return entries;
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
