/**
 * The Auth session domain of the Store — login, logout, changePassword (QUALITY-43).
 *
 * Moved verbatim from store.js (123-176); the façade keeps the class core
 * (state map, permissions, subscribe/notify) and the load contract. Browser:
 * panel/index.php loads this file as a classic <script> right after store.js —
 * the bare `Store` below is the class declaration in store.js, a global
 * lexical binding shared across classic scripts. Jest: store.js requires this
 * file after publishing the class as globalThis.Store. Either way the methods
 * land on Store.prototype — same class, same singleton, same subscription
 * semantics; store.js keeps the import path.
 */

/**
 * PANELUI-10 (issue #508): the failure message a login attempt leaves in
 * the store. A lockout (429) carries the wait — retryAfter, seconds until
 * the rate window resets; naming it removes the blind wait, so the
 * server's vague "later" sentence is replaced, not appended to. Non-429
 * failures keep the server's message.
 *
 * PANELUI-14 (issue #514): the sentences come from the catalog — the
 * hardcoded English sat outside it. Three keys carry the wait's arms
 * (seconds / one minute / {minutes} minutes; the plural arm the code
 * picks); the pre-auth seed subset carries them (the lockout happens
 * pre-auth). The guard keeps the module honest when i18n is absent
 * (degraded environments): the server's message survives, nothing
 * crashes, no raw key renders.
 */
function loginFailureMessage(err) {
	const t = window.i18n && window.i18n.t ? (key, params) => window.i18n.t(key, params) : null;
	const retryAfter = Number(err.body?.retryAfter);
	if (err.status === 429 && retryAfter > 0) {
		if (!t) {
			// Degraded: no catalog. The server's message is the fallback.
			return err.message || "";
		}
		const minutes = Math.ceil(retryAfter / 60);
		if (retryAfter < 60) {
			return t("login.lockout_seconds", { seconds: retryAfter });
		}
		return minutes === 1
			? t("login.lockout_minute")
			: t("login.lockout_minutes", { minutes });
	}
	return err.message || (t ? t("error.login_failed") : "");
}

Object.assign(Store.prototype, {
	async login(username, password) {
		this.update({ loading: true, error: null });

		try {
			const response = await api.login(username, password);

			if (response.success) {
				const userData = response.data?.user || response.user || {};
				this.update({
					user: userData,
					role: userData.role || "user",
					loading: false,
				});
				return true;
			}

			this.update({ error: response.message, loading: false });
			return false;
		} catch (err) {
			this.update({ error: loginFailureMessage(err), loading: false });
			return false;
		}
	},

	async logout() {
		try {
			await api.logout();
		} catch {}
		this.update({ user: null, currentPage: null });
		window.location.reload();
	},

	async changePassword(currentPassword, newPassword, confirmPassword) {
		this.update({ loading: true, error: null });

		try {
			const response = await api.changePassword(
				currentPassword,
				newPassword,
				confirmPassword,
			);
			this.update({ loading: false });
			return response;
		} catch (err) {
			this.update({
				error: err.message || "Failed to change password",
				loading: false,
			});
			return {
				success: false,
				message: err.message || "Failed to change password",
			};
		}
	},
});
