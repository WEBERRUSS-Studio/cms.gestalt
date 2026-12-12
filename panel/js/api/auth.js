/**
 * The the session trio of the API client — login, logout, changePassword — the Convenience trio; QUALITY-23's quiet-window note travels inside logout (GODFILE-13).
 *
 * Moved verbatim from api.js (322–339); the façade keeps the transport core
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
	async login(username, password) {
		return this.post(this.path("/api/login.php"), { username, password });
	},


	async logout() {
		// Marked before the request: the quiet window has to cover the reads boot
		// left in flight, not only the ones started after the click (QUALITY-23).
		this.beginSessionEnd();
		return this.post(this.path("/api/logout.php"), {});
	},


	async changePassword(currentPassword, newPassword, confirmPassword) {
		return this.post(this.path("/api/users/change-password.php"), {
			currentPassword,
			newPassword,
			confirmPassword,
		});
	},
});
