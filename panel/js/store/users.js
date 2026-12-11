/**
 * The Users domain of the Store — loadUsers, createUser, updateUser, deleteUser (QUALITY-43).
 *
 * Moved verbatim from store.js (790-854); the façade keeps the class core
 * (state map, permissions, subscribe/notify) and the load contract. Browser:
 * panel/index.php loads this file as a classic <script> right after store.js —
 * the bare `Store` below is the class declaration in store.js, a global
 * lexical binding shared across classic scripts. Jest: store.js requires this
 * file after publishing the class as globalThis.Store. Either way the methods
 * land on Store.prototype — same class, same singleton, same subscription
 * semantics; store.js keeps the import path.
 */

Object.assign(Store.prototype, {
	async loadUsers() {
		this.update({ loading: true, error: null });
		try {
			const res = await api.getUsers();
			if (res.success) {
				this.update({ users: res.data?.users || [], loading: false });
				return res.data?.users || [];
			}
			this.update({ error: res.message, loading: false });
		} catch (err) {
			this.update({ error: err.message, loading: false });
		}
		return [];
	},

	async createUser(data) {
		this.update({ loading: true, error: null });
		try {
			const res = await api.createUser(data);
			if (res.success) {
				await this.loadUsers();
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

	async updateUser(username, data) {
		this.update({ loading: true, error: null });
		try {
			const res = await api.updateUser(username, data);
			if (res.success) {
				await this.loadUsers();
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

	async deleteUser(username) {
		this.update({ loading: true, error: null });
		try {
			const res = await api.deleteUser(username);
			if (res.success) {
				await this.loadUsers();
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
