/**
 * The the files endpoints of the API client — getFiles, uploadFile, deleteFile, renameFile, createFolder, deleteFolder, renameFolder (GODFILE-13).
 *
 * Moved verbatim from api.js (368–404); the façade keeps the transport core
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
	async getFiles(subdir = "") {
		return this.get(this.path("/api/files/index.php"), { subdir });
	},


	async uploadFile(file, subdir = "") {
		return this.upload(this.path("/api/files/upload.php"), file, { subdir });
	},


	async deleteFile(filename, subdir = "") {
		return this.delete(this.path("/api/files/delete.php"), { filename, subdir });
	},


	async renameFile(oldName, newName, subdir = "") {
		return this.post(this.path("/api/files/rename.php"), {
			oldName,
			newName,
			subdir,
		});
	},


	async createFolder(name, subdir = "") {
		return this.post(this.path("/api/files/folders.php"), { name, subdir });
	},


	async deleteFolder(path, recursive = false) {
		return this.post(this.path("/api/files/folder-delete.php"), {
			path,
			recursive: recursive ? "1" : "0",
		});
	},


	async renameFolder(oldPath, newName) {
		return this.post(this.path("/api/files/folder-rename.php"), {
			oldPath,
			newName,
		});
	},
});
