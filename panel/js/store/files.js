/**
 * The Files domain of the Store — loadFiles, uploadFile, deleteFile, renameFile, createFolder, deleteFolder, renameFolder (QUALITY-43).
 *
 * Moved verbatim from store.js (281-413); the façade keeps the class core
 * (state map, permissions, subscribe/notify) and the load contract. Browser:
 * panel/index.php loads this file as a classic <script> right after store.js —
 * the bare `Store` below is the class declaration in store.js, a global
 * lexical binding shared across classic scripts. Jest: store.js requires this
 * file after publishing the class as globalThis.Store. Either way the methods
 * land on Store.prototype — same class, same singleton, same subscription
 * semantics; store.js keeps the import path.
 */

Object.assign(Store.prototype, {
	async loadFiles(subdir = "") {
		this.update({ loading: true, error: null });

		try {
			const res = await api.getFiles(subdir);
			if (res.success) {
				this.update({
					files: res.data?.files || [],
					folders: res.data?.folders || [],
					currentSubdir: res.data?.directory || "/",
					loading: false,
				});
			} else {
				this.update({ error: res.message, loading: false });
			}
		} catch (err) {
			this.update({ error: err.message, loading: false });
		}
	},

	async uploadFile(file, subdir = "") {
		this.update({ loading: true, error: null });

		try {
			const res = await api.uploadFile(file, subdir);
			if (res.success) {
				await this.loadFiles(subdir);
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

	async deleteFile(filename, subdir = "") {
		this.update({ loading: true, error: null });

		try {
			const res = await api.deleteFile(filename, subdir);
			if (res.success) {
				await this.loadFiles(subdir);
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

	async renameFile(oldName, newName, subdir = "") {
		this.update({ loading: true, error: null });

		try {
			const res = await api.renameFile(oldName, newName, subdir);
			if (res.success) {
				await this.loadFiles(subdir);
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

	async createFolder(name, subdir = "") {
		this.update({ loading: true, error: null });

		try {
			const res = await api.createFolder(name, subdir);
			if (res.success) {
				await this.loadFiles(subdir);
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

	async deleteFolder(path, recursive = false) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.deleteFolder(path, recursive);
			if (res.success) {
				await this.loadFiles(
					path.includes("/") ? path.substring(0, path.lastIndexOf("/")) : "",
				);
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

	async renameFolder(oldPath, newName) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.renameFolder(oldPath, newName);
			if (res.success) {
				await this.loadFiles(
					oldPath.includes("/")
						? oldPath.substring(0, oldPath.lastIndexOf("/"))
						: "",
				);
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
