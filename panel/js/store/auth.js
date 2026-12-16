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
 */
function loginFailureMessage(err) {
	const retryAfter = Number(err.body?.retryAfter);
	if (err.status === 429 && retryAfter > 0) {
		const minutes = Math.ceil(retryAfter / 60);
		return retryAfter < 60
			? `Too many login attempts. Try again in ${retryAfter} seconds.`
			: `Too many login attempts. Try again in about ${minutes} minute${minutes === 1 ? "" : "s"}.`;
	}
	return err.message || "Login failed";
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
