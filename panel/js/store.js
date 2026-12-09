/**
 * Store - Centralized state management for the admin panel.
 */

class Store {
	constructor() {
		this.state = {
			user: null,
			role:
				typeof window !== "undefined" && window.cms_role ? window.cms_role : "user",
			theme: "auto",
			pages: [],
			currentPage: null,
			files: [],
			folders: [],
			currentSubdir: "/",
			siteConfig: null,
			collections: [],
			currentCollection: null,
			collectionBlueprint: null,
			collectionFormSchema: null,
			entries: [],
			// Bulk selection state (QUALITY-18 slice 2). These decide which rows
			// the bulk actions apply to; before this slice they were window-scoped
			// underscore globals — written from ten places across three files, read
			// from nine more — while the entries key already existed here and sat
			// dead. The store owns both now; the writes are silent because no view
			// subscribes and the bulk bar re-renders imperatively. (The old names
			// are deliberately not spelled out here: the source scan in
			// tests/panelSelectionState.test.js refuses them anywhere in panel/js,
			// comments included — that is the point.)
			selectedEntries: [],
			selectedFiles: [],
			// Editor dirty/save state (QUALITY-18 slice 1). These two decide whether
			// navigation discards unsaved work and whether a save is running; before
			// this slice they were window-scoped underscore globals — written from
			// seven places across two files, read from five, plus one bare read that
			// only worked because the assignment created an implicit global. The store
			// owns them now; the guards read them with `get`, and the writes are silent
			// because no view subscribes to them and dirty tracking fires on every
			// keystroke. (The old names are deliberately not spelled out here: the
			// source scan in tests/panelEditorDirtyState.test.js refuses them
			// anywhere in panel/js, comments included — that is the point.)
			editorDirty: false,
			saveInProgress: false,
			// Picker session state (QUALITY-18 slice 3). The seven slots below
			// were window-scoped underscore globals too — app.js-only UI ephemera
			// that decide what a picker targets, what it offers, and where it
			// navigates. The store owns them now; the writes are silent because
			// no view subscribes. (The old names are deliberately not spelled out
			// here: the source scan in tests/panelPickerState.test.js refuses
			// them anywhere in panel/js, comments included — that is the point.)
			blockPickerTarget: null,
			blockPickerOpener: null,
			blockPickerEscHandler: null,
			blockImageTarget: null,
			fileInputTarget: null,
			fileInputAccept: "",
			filePickerDir: "",
			currentEntry: null,
			users: [],
			// Locale state
			currentLocale: null,
			// Admin panel's own display language — independent of currentLocale,
			// which is which language of *content* (entries/pages) is being edited.
			uiLocale: null,
			availableLocales: [],
			defaultLocale: "en",
			uiTranslations: {},
			translationStatus: null,
			loading: false,
			error: null,
		};

		this.listeners = [];

		// PB-1: Entry cache for translation data (Map: collectionName → Map of entryId/locale → data)
		this._entryCache = new Map();

		// Permissions from PHP (single source of truth) — window.cms_permissions set by server
		this.permissions = window.cms_permissions || [];
	}

	/** Check if current user has a permission. */
	can(permission) {
		// Admin has all permissions
		if (this.state.role === "admin") return true;
		// Permissions are now a flat array from PHP (single source of truth)
		return this.permissions.includes(permission);
	}

	get(key) {
		return key ? this.state[key] : this.state;
	}

	/** Set a single key. `silent: true` skips the notify — for state no view
	 *  subscribes to, written on a hot path (QUALITY-18: dirty tracking fires
	 *  from every input event). */
	set(key, value, options = {}) {
		this.state[key] = value;
		if (!options.silent) this.notify();
	}

	/** Merge a partial object into state. */
	update(partial) {
		Object.assign(this.state, partial);
		this.notify();
	}

	subscribe(callback) {
		this.listeners.push(callback);
		return () => {
			this.listeners = this.listeners.filter((l) => l !== callback);
		};
	}

	notify() {
		this.listeners.forEach((cb) => cb(this.state));
	}

	// ── Auth ────────────────────────────────────────────────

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
			this.update({ error: err.message || "Login failed", loading: false });
			return false;
		}
	}

	async logout() {
		try {
			await api.logout();
		} catch {}
		this.update({ user: null, currentPage: null });
		window.location.reload();
	}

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
	}

	// ── Pages ───────────────────────────────────────────────

	async loadPages() {
		this.update({ loading: true, error: null });

		try {
			const res = await api.getPages(this.state.currentLocale);
			if (res.success) {
				this.update({ pages: res.data?.pages || [], loading: false });
			} else {
				this.update({ error: res.message, loading: false });
			}
		} catch (err) {
			this.update({ error: err.message, loading: false });
		}
	}

	async loadPage(slug) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.getPage(slug, this.state.currentLocale);
			if (res.success) {
				this.update({ currentPage: res.data, loading: false });
				return res.data;
			}
			this.update({ error: res.message, loading: false });
			return null;
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return null;
		}
	}

	async createPage(data) {
		this.update({ loading: true, error: null });

		try {
			// Ensure all required fields are sent to the API endpoint
			const payload = {
				slug: data.slug || "",
				title: data.title || data.slug || "",
				content: data.content || "",
				template: data.template || "default",
				locale: this.state.currentLocale || undefined,
			};

			const res = await api.createPage(payload);
			if (res.success) {
				await this.loadPages();
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	}

	async updatePage(slug, data) {
		this.update({ loading: true, error: null });

		try {
			const payload = {
				...data,
				locale: this.state.currentLocale || undefined,
			};
			const res = await api.updatePage(slug, payload);
			if (res.success) {
				await this.loadPages();
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	}

	async deletePage(slug, locale = null) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.deletePage(slug, locale);
			if (res.success) {
				await this.loadPages();
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	}

	// ── Files ───────────────────────────────────────────────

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
	}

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
	}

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
	}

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
	}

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
	}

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
	}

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
	}

	// ── Site Config ─────────────────────────────────────────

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
	}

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
	}

	// ── Collections ─────────────────────────────────────────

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
	}

	async loadCollection(name) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.getCollection(name, this.state.currentLocale);
			if (res.success) {
				const data = res.data || {};
				this.update({
					currentCollection: data.collection || null,
					collectionBlueprint: data.blueprint || null,
					collectionFormSchema: data.formSchema || null,
					entries: data.entries || [],
					loading: false,
				});
				return data;
			}
			this.update({ error: res.message, loading: false });
		} catch (err) {
			this.update({ error: err.message, loading: false });
		}
		return null;
	}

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
	}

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
	}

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
	}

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
	}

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
	}

	// ── Entries ─────────────────────────────────────────────

	async loadEntries(collectionName) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.getEntries(collectionName, this.state.currentLocale);
			if (res.success) {
				this.update({
					entries: res.data?.entries || [],
					loading: false,
				});
				return res.data?.entries || [];
			}
			this.update({ error: res.message, loading: false });
		} catch (err) {
			this.update({ error: err.message, loading: false });
		}
		return [];
	}

	async loadEntry(collectionName, entryId) {
		this.update({ loading: true, error: null });

		const currentLocale = this.state.currentLocale;
		const defaultLocale = this.state.defaultLocale || "en";

		// PB-1: Check cache first
		const cacheKey = entryId + "/" + currentLocale;
		const collectionCache = this._entryCache.get(collectionName);
		if (collectionCache?.has(cacheKey)) {
			const cached = collectionCache.get(cacheKey);
			// Move to end for LRU
			collectionCache.delete(cacheKey);
			collectionCache.set(cacheKey, cached);

			const defaultCacheKey = entryId + "/" + defaultLocale;
			let defaultEntry = null;
			if (
				currentLocale !== defaultLocale &&
				collectionCache.has(defaultCacheKey)
			) {
				defaultEntry = collectionCache.get(defaultCacheKey);
			}

			this.update({
				currentEntry: cached,
				defaultEntry: defaultEntry,
				loading: false,
			});
			return cached;
		}

		let res = null;

		// Try current locale first
		try {
			res = await api.getEntry(collectionName, entryId, currentLocale);
		} catch {
			// Network/request error — try default locale
			if (currentLocale !== defaultLocale) {
				try {
					res = await api.getEntry(collectionName, entryId, defaultLocale);
				} catch {
					// Both locales failed
				}
			}
		}

		// If current locale request returned 404, try default locale
		if (!res?.success && currentLocale !== defaultLocale) {
			try {
				const fallbackRes = await api.getEntry(
					collectionName,
					entryId,
					defaultLocale,
				);
				if (fallbackRes?.success) {
					res = fallbackRes;
				}
			} catch {
				// Fallback also failed
			}
		}

		if (res?.success) {
			const entry = res.data?.entry || null;

			// Also load the default locale entry for comparison (if different from current and entry exists)
			let defaultEntry = null;
			if (currentLocale !== defaultLocale) {
				try {
					const defaultRes = await api.getEntry(
						collectionName,
						entryId,
						defaultLocale,
					);
					if (defaultRes.success) {
						defaultEntry = defaultRes.data?.entry || null;
					}
				} catch {
					// Default entry might not exist, that's ok
				}
			}

			// PB-1: Store in cache with LRU eviction
			const MAX_CACHE = 10;
			if (!this._entryCache.has(collectionName)) {
				this._entryCache.set(collectionName, new Map());
			}
			const cacheMap = this._entryCache.get(collectionName);

			// Evict oldest entries if over limit
			while (cacheMap.size >= MAX_CACHE) {
				const firstKey = cacheMap.keys().next().value;
				cacheMap.delete(firstKey);
			}

			cacheMap.set(entryId + "/" + currentLocale, entry);
			if (defaultEntry && currentLocale !== defaultLocale) {
				// Re-check and evict for default entry too
				while (cacheMap.size >= MAX_CACHE) {
					const firstKey = cacheMap.keys().next().value;
					cacheMap.delete(firstKey);
				}
				cacheMap.set(entryId + "/" + defaultLocale, defaultEntry);
			}

			this.update({
				currentEntry: entry,
				defaultEntry: defaultEntry,
				loading: false,
			});
			return entry;
		}

		// Entry not found in any locale
		this.update({
			error: `Entry "${entryId}" not found in collection "${collectionName}".`,
			loading: false,
		});
		return null;
	}

	async createEntry(collectionName, data) {
		this.update({ loading: true, error: null });

		try {
			const payload = {
				collection: collectionName,
				...data,
				locale: this.state.currentLocale || undefined,
			};
			const res = await api.createEntry(payload);
			if (res.success) {
				// Force a fresh load of the collection to ensure the new entry appears
				await this.loadCollection(collectionName);
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return {
				success: false,
				message: res.message || "Unknown error",
				errors: res.errors || null,
			};
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	}

	async updateEntry(collectionName, entryId, data) {
		this.update({ loading: true, error: null });

		try {
			const payload = {
				...data,
				locale: this.state.currentLocale || undefined,
			};
			const res = await api.updateEntry(collectionName, entryId, payload);
			if (res.success) {
				// PB-1: Invalidate cache on save
				const currentLocale = this.state.currentLocale;
				const collectionCache = this._entryCache.get(collectionName);
				if (collectionCache) {
					collectionCache.delete(entryId + "/" + currentLocale);
				}
				await this.loadCollection(collectionName);
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return {
				success: false,
				message: res.message || "Unknown error",
				errors: res.errors || null,
			};
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	}

	// ── Users ───────────────────────────────────────────────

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
	}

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
	}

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
	}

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
	}

	// ── API Tokens ──────────────────────────────────────────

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
	}

	async createApiToken(data) {
		const res = await api.createApiToken(data);
		if (res.success) {
			return { meta: res.token, token: res.plaintext };
		}
		throw new Error(res.message || "Failed to create token");
	}

	async rotateApiToken(tokenId) {
		const res = await api.rotateApiToken(tokenId);
		if (res.success) {
			return { meta: res.token, token: res.plaintext };
		}
		throw new Error(res.message || "Failed to rotate token");
	}

	async revokeApiToken(tokenId) {
		const res = await api.revokeApiToken(tokenId);
		if (res.success) {
			return true;
		}
		throw new Error(res.message || "Failed to revoke token");
	}

	// ── Entries ─────────────────────────────────────────────

	async deleteEntry(collectionName, entryId, translationOnly = false) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.deleteEntry(
				collectionName,
				entryId,
				this.state.currentLocale,
				translationOnly,
			);
			if (res.success) {
				await this.loadCollection(collectionName);
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	}

	async duplicateEntry(collectionName, entryId, newTitle) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.duplicateEntry(collectionName, entryId, newTitle);
			if (res.success) {
				await this.loadEntries(collectionName);
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	}

	// ── Trash ───────────────────────────────────────────────

	async loadTrash(collectionName) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.getTrash(collectionName);
			if (res.success) {
				this.update({
					trash: res.data?.entries || [],
					trashPagination: res.data?.pagination || null,
					loading: false,
				});
				return res.data?.entries || [];
			}
			this.update({ error: res.message, loading: false });
		} catch (err) {
			this.update({ error: err.message, loading: false });
		}
		return [];
	}

	async restoreTrash(collectionName, slug) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.restoreTrash(collectionName, slug);
			if (res.success) {
				await this.loadTrash(collectionName);
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	}

	async deleteTrash(collectionName, slug) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.deleteTrash(collectionName, slug);
			if (res.success) {
				await this.loadTrash(collectionName);
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	}

	// ── Revisions ───────────────────────────────────────────

	async loadRevisions(collectionName, entryId) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.getRevisions(collectionName, entryId);
			if (res.success) {
				this.update({
					revisions: res.data?.revisions || [],
					loading: false,
				});
				return res.data?.revisions || [];
			}
			this.update({ error: res.message, loading: false });
		} catch (err) {
			this.update({ error: err.message, loading: false });
		}
		return [];
	}

	async restoreRevision(collectionName, entryId, revisionId) {
		this.update({ loading: true, error: null });

		try {
			const res = await api.restoreRevision(collectionName, entryId, revisionId);
			if (res.success) {
				await this.loadEntry(collectionName, entryId);
				await this.loadRevisions(collectionName, entryId);
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	}

	// ── Locales ──────────────────────────────────────────────

	async loadLocales() {
		try {
			const res = await api.getLocales();
			if (res.success) {
				const data = res.data || {};
				// Derive default locale from first position in array
				const locales = data.locales || [];
				this.update({
					availableLocales: locales,
					defaultLocale: locales.length > 0 ? locales[0].code : "en",
				});
				// Restore locale from localStorage or default to configured default
				const savedLocale = localStorage.getItem("gestalt.locale");
				if (
					savedLocale &&
					(data.locales || []).some((l) => l.code === savedLocale)
				) {
					this.set("currentLocale", savedLocale);
				} else {
					this.set("currentLocale", data.default_locale || "en");
				}
				// Restore the admin UI's own display language independently —
				// separate localStorage key, never tied to the content locale above.
				// Precedence (E36): an explicit local choice wins; otherwise ask the
				// server, which answers from the session the panel itself writes in
				// setUILocale() -> api.setLocale(). Before this, the boot fell straight
				// to default_locale and the session preference was written but never
				// read — a language switch did not survive another browser.
				const savedUILocale = localStorage.getItem("gestalt.uiLocale");
				if (
					savedUILocale &&
					(data.locales || []).some((l) => l.code === savedUILocale)
				) {
					this.set("uiLocale", savedUILocale);
				} else if (data.locale && (data.locales || []).some((l) => l.code === data.locale)) {
					this.set("uiLocale", data.locale);
				} else {
					this.set("uiLocale", data.default_locale || "en");
				}
				return data;
			}
		} catch (err) {
			console.error("Failed to load locales:", err);
		}
		return null;
	}

	/**
	 * Switch which language of *content* (entries/pages) is being viewed/edited.
	 * Does not touch the admin UI's own display language — see setUILocale().
	 */
	async setLocale(locale) {
		if (!this.state.availableLocales.some((l) => l.code === locale)) {
			return false;
		}

		this.set("currentLocale", locale);
		localStorage.setItem("gestalt.locale", locale);

		// Refresh all current data with new locale
		await this.refreshAllData();

		return true;
	}

	/**
	 * Switch the admin panel's own display language (nav labels, buttons, etc.).
	 * Independent of setLocale(), which switches content locale instead.
	 */
	async setUILocale(locale) {
		if (!this.state.availableLocales.some((l) => l.code === locale)) {
			return false;
		}

		// Persist to server best-effort — never block the client-side switch
		try {
			await api.setLocale(locale);
		} catch (err) {
			console.warn("i18n: Could not persist UI locale to server:", err);
		}

		this.set("uiLocale", locale);
		localStorage.setItem("gestalt.uiLocale", locale);

		// Reload UI translations for the new language
		await this.loadTranslations(locale);

		this.notify();
		if (typeof window.i18n !== "undefined") {
			window.i18n.applyDataI18n();
		}

		return true;
	}

	/**
	 * Periodically check for new translation versions.
	 */
	async pollTranslationUpdates() {
		try {
			const res = await api.getUITranslations(this.state.uiLocale);
			if (res.success && typeof window.i18n !== "undefined") {
				if (window.i18n.updateIfNewer(res.data)) {
					console.log("i18n: New translations detected and loaded.");
					this.notify();
				}
			}
		} catch (err) {
			console.error("Failed to poll translation updates:", err);
		}
	}

	/**
	 * Starts the translation polling loop.
	 */
	startTranslationPolling(intervalMs = 30000) {
		this.stopTranslationPolling();
		this._translationPollInterval = setInterval(
			() => this.pollTranslationUpdates(),
			intervalMs,
		);
	}

	/**
	 * Stops the translation polling loop.
	 */
	stopTranslationPolling() {
		if (this._translationPollInterval) {
			clearInterval(this._translationPollInterval);
			this._translationPollInterval = null;
		}
	}

	/**
	 * Load UI translations from the server and initialize i18n.
	 */
	async loadTranslations(locale) {
		const targetLocale =
			locale || this.state.uiLocale || this.state.defaultLocale;
		try {
			const res = await api.getUITranslations(targetLocale);
			if (res.success && res.data) {
				this.set("uiTranslations", res.data.translations || {});

				// Initialize the global i18n instance if available
				if (typeof window.i18n !== "undefined") {
					window.i18n.init(res.data);
				}

				return res.data;
			}
		} catch (err) {
			console.error("Failed to load UI translations:", err);
		}
		return null;
	}

	/**
	 * Refresh all current data after a locale change.
	 * Reloads the active view data with the new locale filter.
	 */
	async refreshAllData() {
		// Notify listeners so the UI can re-render with new translations
		this.notify();

		// If we have an active route handler, trigger a refresh via router
		if (typeof router !== "undefined" && typeof router.refresh === "function") {
			await router.refresh();
		}

		// Re-apply data-i18n to any elements rendered by the route handler
		if (typeof window.i18n !== "undefined") {
			window.i18n.applyDataI18n();
		}
	}

	async loadTranslationStatus(collectionName) {
		try {
			const res = await api.getTranslationStatus(
				collectionName,
				this.state.currentLocale,
			);
			if (res.success) {
				this.set("translationStatus", res.data);
				return res.data;
			}
		} catch (err) {
			console.error("Failed to load translation status:", err);
		}
		return null;
	}

	async translateEntry(collectionName, entryId, targetLocale) {
		this.update({ loading: true, error: null });
		try {
			// Handle pages separately
			if (collectionName === "pages") {
				const res = await api.translatePage(entryId, targetLocale);
				if (res.success) {
					await this.loadPages();
					this.set("loading", false);
					return res;
				}
				this.update({ error: res.message, loading: false });
				return { success: false, message: res.message || "Unknown error" };
			}

			const res = await api.translateEntry(collectionName, entryId, targetLocale);
			if (res.success) {
				await this.loadCollection(collectionName);
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	}

	async updateLocaleConfig(config) {
		this.update({ loading: true, error: null });
		try {
			const res = await api.updateLocaleConfig(config);
			if (res.success) {
				await this.loadLocales();
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	}

	async loadTranslationOverview(type, collection) {
		try {
			const res = await api.getTranslationOverview(type, collection);
			if (res.success) {
				this.set("translationOverview", res.data);
				return res.data;
			}
		} catch (err) {
			console.error("Failed to load translation overview:", err);
		}
		return null;
	}

	async bulkCreateEntryTranslations(collectionName, items, targetLocale) {
		this.update({ loading: true, error: null });
		try {
			const res = await api.bulkCreateTranslations(
				collectionName,
				items,
				targetLocale,
			);
			if (res.success) {
				await this.loadCollection(collectionName);
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	}

	async bulkCreatePageTranslations(items, targetLocale) {
		this.update({ loading: true, error: null });
		try {
			const res = await api.bulkCreatePageTranslations(items, targetLocale);
			if (res.success) {
				await this.loadPages();
				this.set("loading", false);
				return res;
			}
			this.update({ error: res.message, loading: false });
			return { success: false, message: res.message || "Unknown error" };
		} catch (err) {
			this.update({ error: err.message, loading: false });
			return { success: false, message: err.message };
		}
	}
}

// Global instance — explicitly on window for reliable cross-script visibility
window.store = new Store();

// Export for testing
if (typeof module !== "undefined" && module.exports) {
	module.exports = { Store };
}
