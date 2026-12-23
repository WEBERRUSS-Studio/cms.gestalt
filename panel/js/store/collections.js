/**
 * The Collections domain of the Store — loadCollections, loadCollection, createCollection, updateCollection, updateCollectionBlueprint, deleteCollection, duplicateCollection (QUALITY-43).
 *
 * Moved verbatim from store.js (449-582); the façade keeps the class core
 * (state map, permissions, subscribe/notify) and the load contract. Browser:
 * panel/index.php loads this file as a classic <script> right after store.js —
 * the bare `Store` below is the class declaration in store.js, a global
 * lexical binding shared across classic scripts. Jest: store.js requires this
 * file after publishing the class as globalThis.Store. Either way the methods
 * land on Store.prototype — same class, same singleton, same subscription
 * semantics; store.js keeps the import path.
 */

Object.assign(Store.prototype, {
	async loadCollections() {
		this.update({ loading: true, error: null });

		try {
			const res = await api.getCollections(this.state.currentLocale);
			if (res.success) {
				this.update({
					collections: res.data?.collections || [],
					loading: false,
				});
				return res.data?.collections || [];
			}
			this.update({ error: res.message, loading: false });
		} catch (err) {
			this.update({ error: err.message, loading: false });
		}
		return [];
	},

	_setCollectionData(data) {
		this.update({
			currentCollection: data.collection || null,
			collectionBlueprint: data.blueprint || null,
			collectionFormSchema: data.formSchema || null,
			entries: data.entries || [],
			loading: false,
		});
		return data;
	},

	_failCollectionLoad(err) {
		const notFound = err.status === 404 || err.message === "collection not found.";
		this.update({
			currentCollection: null,
			collectionBlueprint: null,
			collectionFormSchema: null,
			entries: [],
			error: notFound ? null : err.message,
			loading: false,
		});
		return null;
	},

	async loadCollection(name) {
		this.update({ loading: true, error: null });
		try {
			const res = await api.getCollection(name, this.state.currentLocale);
			if (res.success) return this._setCollectionData(res.data || {});
			return this._failCollectionLoad(res);
		} catch (err) {
			return this._failCollectionLoad(err);
		}
	},

	async createCollection(data) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.createCollection(data);
			if (res.success) {
				await this.loadCollections();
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

	async updateCollection(name, data) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.updateCollection(name, data);
			if (res.success) {
				await this.loadCollections();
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

	async updateCollectionBlueprint(name, blueprint) {
		this.update({ loading: true, error: null });

		try {
			// updateBlueprint is the one that writes _fields.yml; the method this
			// used to call posted the schema to collections/update.php, whose
			// writer collapsed the field list.
			const res = await api.updateBlueprint(name, blueprint);
			if (res.success) {
				await this.loadCollection(name);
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

	async deleteCollection(name) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.deleteCollection(name);
			if (res.success) {
				await this.loadCollections();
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

	async duplicateCollection(name, newName) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.duplicateCollection(name, newName);
			if (res.success) {
				await this.loadCollections();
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
