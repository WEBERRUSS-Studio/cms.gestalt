/**
 * The API Tokens domain of the Store — loadApiTokens, createApiToken, rotateApiToken, revokeApiToken (QUALITY-43).
 *
 * Moved verbatim from store.js (858-893); the façade keeps the class core
 * (state map, permissions, subscribe/notify) and the load contract. Browser:
 * panel/index.php loads this file as a classic <script> right after store.js —
 * the bare `Store` below is the class declaration in store.js, a global
 * lexical binding shared across classic scripts. Jest: store.js requires this
 * file after publishing the class as globalThis.Store. Either way the methods
 * land on Store.prototype — same class, same singleton, same subscription
 * semantics; store.js keeps the import path.
 */

Object.assign(Store.prototype, {
	async loadApiTokens() {
		try {
			const res = await api.getApiTokens();
			if (res.success) {
				this.set("apiTokens", res.tokens || []);
				return res.tokens || [];
			}
		} catch (err) {
			this.set("error", err.message);
		}
		return [];
	},

	async createApiToken(data) {
		const res = await api.createApiToken(data);
		if (res.success) {
			return { meta: res.token, token: res.plaintext };
		}
		throw new Error(res.message || "Failed to create token");
	},

	async rotateApiToken(tokenId) {
		const res = await api.rotateApiToken(tokenId);
		if (res.success) {
			return { meta: res.token, token: res.plaintext };
		}
		throw new Error(res.message || "Failed to rotate token");
	},

	async revokeApiToken(tokenId) {
		const res = await api.revokeApiToken(tokenId);
		if (res.success) {
			return true;
		}
		throw new Error(res.message || "Failed to revoke token");
	},
});
