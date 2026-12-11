/**
 * The Site Config domain of the Store — loadSiteConfig, updateSiteConfig (QUALITY-43).
 *
 * Moved verbatim from store.js (417-445); the façade keeps the class core
 * (state map, permissions, subscribe/notify) and the load contract. Browser:
 * panel/index.php loads this file as a classic <script> right after store.js —
 * the bare `Store` below is the class declaration in store.js, a global
 * lexical binding shared across classic scripts. Jest: store.js requires this
 * file after publishing the class as globalThis.Store. Either way the methods
 * land on Store.prototype — same class, same singleton, same subscription
 * semantics; store.js keeps the import path.
 */

Object.assign(Store.prototype, {
	async loadSiteConfig() {
		try {
			const res = await api.getSiteConfig();
			if (res.success) {
				this.set("siteConfig", res.data);
				return res.data;
			}
		} catch (err) {
			console.error("Failed to load site config:", err);
		}
		return null;
	},

	async updateSiteConfig(data) {
		this.update({ loading: true, error: null });
		try {
			const res = await api.updateSiteConfig(data);
			if (res.success) {
				await this.loadSiteConfig();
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
