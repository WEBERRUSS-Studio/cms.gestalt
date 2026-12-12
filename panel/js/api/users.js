/**
 * The the users endpoints of the API client — getUsers, createUser, updateUser, deleteUser, getCurrentUser (GODFILE-13).
 *
 * Moved verbatim from api.js (581–600); the façade keeps the transport core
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
	async getUsers() {
		return this.get(this.path("/api/users/index.php"));
	},


	async createUser(data) {
		return this.post(this.path("/api/users/create.php"), data);
	},


	async updateUser(username, data) {
		data.username = username;
		return this.post(this.path("/api/users/update.php"), data);
	},


	async deleteUser(username) {
		return this.delete(this.path("/api/users/delete.php"), { username });
	},


	async getCurrentUser() {
		return this.get(this.path("/api/users/me.php"));
	},
});
