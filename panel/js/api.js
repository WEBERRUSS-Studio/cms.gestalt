/**
 * api client - fetch wrapper for gestalt api calls
 */

class ApiClient {
	constructor() {
		// QUALITY-23: whether this client's own session is ending (see
		// beginSessionEnd()). False until logout() says otherwise.
		this.sessionEnding = false;

		// BASE_URL is injected by panel/index.php, e.g. '/gestalt-dev'
		// Fallback: derive from current pathname when window.BASE_URL is empty
		// (happens when the panel is served under a subdirectory and PHP
		// calculates the base path differently from the browser's URL).
		if (typeof window !== "undefined" && typeof window.BASE_URL === "string") {
			this.base = window.BASE_URL;
		} else {
			try {
				const path = window.location.pathname;
				// e.g. '/gestalt-dev/panel/js/app.js' → '/gestalt-dev'
				const panelMatch = path.match(/^(\/[^/]*\/panel)/);
				if (panelMatch) {
					this.base = panelMatch[1].replace(/\/panel$/, "");
				} else {
					// e.g. '/panel/js/app.js' → '' (root installation)
					this.base = "";
				}
			} catch {
				this.base = "";
			}
		}
	}

	/** Prepend base URL to an absolute path. */
	path(p) {
		return this.base + p;
	}

	/**
	 * The policy for the 401 that follows the panel's own logout, stated where
	 * the code reads it (QUALITY-23): **an expected 401 — one the panel caused by
	 * ending its own session — is an answer, not a failure.** It is neither
	 * logged nor redirected; the caller gets the server's own JSON, which is
	 * already `{success: false, …}` and every caller knows how to read.
	 *
	 * Set once, by logout(), and never cleared: the client instance dies with the
	 * page reload that ends the session, and a fresh page builds a fresh client.
	 * A muted session cannot leak into the next one — pinned by the Jest test.
	 */
	beginSessionEnd() {
		this.sessionEnding = true;
	}

	/**
	 * Make a GET request
	 */
	async get(endpoint, params = {}) {
		const url = new URL(endpoint, window.location.origin);

		Object.keys(params).forEach((key) => {
			url.searchParams.append(key, params[key]);
		});

		return this.request(url.pathname + url.search, { method: "GET" });
	}

	/**
	 * Make a POST request with JSON data
	 */
	async post(endpoint, data = {}) {
		const formData = new FormData();

		Object.keys(data).forEach((key) => {
			// E32: FormData.append() stringifies whatever it is given. An array of
			// structure blocks arrived at the API as the literal "[object Object]"
			// and was stored as text - the save reported success and the data was
			// gone. Non-scalars travel as JSON and are decoded by the endpoint.
			const value = data[key];
			formData.append(
				key,
				value !== null && typeof value === "object" ? JSON.stringify(value) : value,
			);
		});

		return this.request(endpoint, {
			method: "POST",
			body: formData,
		});
	}

	/**
	 * Make a POST request with JSON body (for API)
	 */
	async postJson(endpoint, data = {}) {
		return this.request(endpoint, {
			method: "POST",
			headers: {
				"Content-Type": "application/json",
			},
			body: JSON.stringify(data),
		});
	}

	/**
	 * Make a DELETE request
	 */
	async delete(endpoint, data = {}) {
		const formData = new FormData();

		Object.keys(data).forEach((key) => {
			formData.append("_" + key, data[key]);
		});

		return this.request(endpoint, {
			method: "POST",
			body: formData,
		});
	}

	/**
	 * Upload a file
	 */
	async upload(endpoint, file, extraData = {}) {
		const formData = new FormData();
		formData.append("file", file);

		Object.keys(extraData).forEach((key) => {
			formData.append(key, extraData[key]);
		});

		return this.request(endpoint, {
			method: "POST",
			body: formData,
		});
	}

	/**
	 * Base request method
	 */
	async request(url, options = {}) {
		const method = options.method || "GET";
		const headers = options.headers || {};

		// Add CSRF token for state-changing requests
		if (method !== "GET") {
			const token = this.getCsrfToken();
			if (token) {
				headers["X-CSRF-Token"] = token;
			}
		}

		try {
			// AbortController for request timeout (30s default)
			const controller = new AbortController();
			const timeoutId = setTimeout(() => controller.abort(), 30000);

			const response = await fetch(url, {
				...options,
				credentials: "include",
				signal: controller.signal,
				headers: {
					...headers,
					"X-Requested-With": "XMLHttpRequest",
				},
			});

			clearTimeout(timeoutId);

			// Read raw body first to detect empty responses
			const rawBody = await response.text();

			// Guard against empty response (backend crash, PHP fatal error, etc.)
			if (!rawBody || rawBody.trim() === "") {
				throw new Error(
					`Server returned an empty response (HTTP ${response.status}). The backend may have crashed.`,
				);
			}

			// Parse JSON only when body is non-empty
			let data;
			try {
				data = JSON.parse(rawBody);
			} catch {
				// If JSON parse fails, the backend returned non-JSON (likely an error page)
				throw new Error(
					`Server returned invalid JSON (HTTP ${response.status}): ${rawBody.substring(0, 200)}`,
				);
			}

			// C40: core's CSRF gate hands the next token back in X-CSRF-Token
			// (Csrf::require() in core/security/csrf.php). Adopting it here is what makes the
			// single-use token invisible to every caller, and it costs no round trip.
			const issued = response.headers?.get("X-CSRF-Token") || "";
			if (issued) {
				this.setCsrfToken(issued);
			}

			// Handle CSRF token expired (419) - refresh token and retry once.
			// Must run before the generic !response.ok throw below, since 419
			// is not `ok` and would otherwise always short-circuit into it.
			if (response.status === 419 && !options._csrfRetried) {
				// A core endpoint hands the replay token in the 419 answer itself (adopted
				// above); only an answer without one needs the separate refresh round trip.
				if (!issued) {
					await this.refreshCsrfToken();
				}
				return this.request(url, { ...options, _csrfRetried: true });
			}

			// CSRF tokens are single-use server-side: any state-changing request
			// that got PAST CSRF validation consumes the token from the pool, so the
			// cached meta token is now stale — this is true whether the endpoint then
			// returned success OR a validation/server error (2xx/4xx/5xx), and only a
			// 419 (handled above) leaves the token unconsumed. Proactively refresh so
			// the NEXT mutating request uses a valid token instead of always failing
			// its first attempt with 419 and leaning on the retry path (which made
			// every save after the first flaky). Refresh before any throw below, and only
			// when the answer carried no token — with C40 it is already current.
			if (method !== "GET" && !issued && response.status !== 419) {
				await this.refreshCsrfToken();
			}

			// Handle unauthorized - redirect to login with return URL preserved
			if (response.status === 401 && !url.includes("/login")) {
				// One exception, the policy in beginSessionEnd(): the panel ended
				// this session itself, so this is the expected answer to a read that
				// was still in flight — not a failure to log, and not a second
				// redirect fighting the logout already under way.

				if (this.sessionEnding) {
					return data;
				}

				const currentPath = window.location.hash || window.location.pathname;
				router.navigate(`/login?return=${encodeURIComponent(currentPath)}`);
				throw new Error("Unauthorized");
			}

			// Server-side gate of a pending forced password change (403): route to
			// the change screen instead of surfacing a generic error toast. The UI
			// gate on load is a nicety — this catches every mutation attempted
			// before/without it (deep links, stale tabs, direct API use).
			if (response.status === 403 && data && data.code === "force_password_change") {
				if (!(window.location.hash || "").startsWith("#/change-password")) {
					router.navigate("/change-password");
				}
				throw new Error(data.message || "Password change required");
			}

			if (!response.ok) {
				// E34: the caller needs the field-keyed map, not only the sentence. A
				// validation failure that names no field cannot be acted on in a form.
				const failure = new Error(data.message || "Request failed");
				failure.status = response.status;
				failure.errors = data && data.errors ? data.errors : null;
				failure.fieldErrors = data && data.fieldErrors ? data.fieldErrors : null;
				throw failure;
			}

			return data;
		} catch (error) {
			console.error("API Error:", error);
			throw error;
		}
	}

	/**
	 * Get CSRF token from meta tag or cookie
	 */
	getCsrfToken() {
		const meta = document.querySelector('meta[name="csrf-token"]');
		return meta ? meta.content : null;
	}

	/**
	 * Store a token the server handed out.
	 *
	 * The meta tag is the panel's single token store: api.js and the extension settings
	 * fragments (panelCsrf, panel/js/csrf.js) both read it, so neither can hold a
	 * token the other does not know about.
	 */
	setCsrfToken(token) {
		const meta = document.querySelector('meta[name="csrf-token"]');
		if (meta && token) {
			meta.content = token;
		}
	}

	/**
	 * Refresh the CSRF token from the server.
	 * Called automatically when a 419 response is received.
	 */
	async refreshCsrfToken() {
		try {
			const response = await fetch(this.path("/api/csrf-token.php"), {
				method: "GET",
				credentials: "include",
				headers: { "X-Requested-With": "XMLHttpRequest" },
			});
			const data = await response.json();
			if (data.token) {
				this.setCsrfToken(data.token);
				return true;
			}
		} catch (error) {
			console.error("Failed to refresh CSRF token:", error);
			// Only reload on repeated failures — first attempt just retries
			if (!this._csrfRetryAttempted) {
				this._csrfRetryAttempted = true;
				return false;
			}
			window.location.reload();
			return false;
		}
		return false;
	}

	// ===================================
	// Convenience Methods
	// ===================================

	async login(username, password) {
		return this.post(this.path("/api/login.php"), { username, password });
	}

	async logout() {
		// Marked before the request: the quiet window has to cover the reads boot
		// left in flight, not only the ones started after the click (QUALITY-23).
		this.beginSessionEnd();
		return this.post(this.path("/api/logout.php"), {});
	}

	async changePassword(currentPassword, newPassword, confirmPassword) {
		return this.post(this.path("/api/users/change-password.php"), {
			currentPassword,
			newPassword,
			confirmPassword,
		});
	}

	async getPages(locale) {
		const params = {};
		if (locale) params.locale = locale;
		return this.get(this.path("/api/pages/index.php"), params);
	}

	async getPage(slug, locale) {
		const params = { slug };
		if (locale) params.locale = locale;
		return this.get(this.path("/api/pages/show.php"), params);
	}

	async createPage(data) {
		return this.post(this.path("/api/pages/create.php"), data);
	}

	async updatePage(slug, data) {
		data._slug = slug;
		return this.post(this.path("/api/pages/update.php"), data);
	}

	async deletePage(slug, locale = null) {
		const data = { slug };
		if (locale) data.locale = locale;
		return this.delete(this.path("/api/pages/delete.php"), data);
	}

	async getFiles(subdir = "") {
		return this.get(this.path("/api/files/index.php"), { subdir });
	}

	async uploadFile(file, subdir = "") {
		return this.upload(this.path("/api/files/upload.php"), file, { subdir });
	}

	async deleteFile(filename, subdir = "") {
		return this.delete(this.path("/api/files/delete.php"), { filename, subdir });
	}

	async renameFile(oldName, newName, subdir = "") {
		return this.post(this.path("/api/files/rename.php"), {
			oldName,
			newName,
			subdir,
		});
	}

	async createFolder(name, subdir = "") {
		return this.post(this.path("/api/files/folders.php"), { name, subdir });
	}

	async deleteFolder(path, recursive = false) {
		return this.post(this.path("/api/files/folder-delete.php"), {
			path,
			recursive: recursive ? "1" : "0",
		});
	}

	async renameFolder(oldPath, newName) {
		return this.post(this.path("/api/files/folder-rename.php"), {
			oldPath,
			newName,
		});
	}

	async getSiteConfig() {
		return this.get(this.path("/api/site.php"));
	}

	// ── Collections ──────────────────────────────────────────

	async getCollections(locale) {
		const params = {};
		if (locale) params.locale = locale;
		return this.get(this.path("/api/collections/index.php"), params);
	}

	async getCollection(name, locale) {
		const params = { name };
		if (locale) params.locale = locale;
		return this.get(this.path("/api/collections/show.php"), params);
	}

	async createCollection(data) {
		return this.post(this.path("/api/collections/create.php"), data);
	}

	async updateCollection(name, data) {
		data.name = name;
		return this.post(this.path("/api/collections/update.php"), data);
	}

	async deleteCollection(name) {
		return this.delete(this.path("/api/collections/delete.php"), { name });
	}

	async duplicateCollection(name, newName) {
		return this.post(this.path("/api/collections/duplicate.php"), {
			name,
			newName,
		});
	}

	// ── Parts ──────────────────────────────────────────────

	async getComponents() {
		return this.get(this.path("/api/components/index.php"));
	}

	// ── Entries ──────────────────────────────────────────────

	async getEntries(collectionName, locale) {
		const params = { collection: collectionName };
		if (locale) params.locale = locale;
		return this.get(this.path("/api/entries/index.php"), params);
	}

	async getEntry(collectionName, entryId, locale) {
		const params = { collection: collectionName, entryId };
		if (locale) params.locale = locale;
		return this.get(this.path("/api/entries/show.php"), params);
	}

	async createEntry(data) {
		return this.post(this.path("/api/entries/create.php"), data);
	}

	async updateEntry(collectionName, entryId, data) {
		data.collection = collectionName;
		data.entryId = entryId;
		data._slug = entryId;
		return this.post(this.path("/api/entries/update.php"), data);
	}

	async deleteEntry(collectionName, entryId, locale, translationOnly = false) {
		const payload = { collection: collectionName, entryId };
		if (locale) payload.locale = locale;
		// Deletes only the {slug}.{locale}.md file instead of the whole entry
		if (translationOnly) payload.translationOnly = "true";
		return this.delete(this.path("/api/entries/delete.php"), payload);
	}

	async createEntryTranslation(collectionName, entryId, targetLocale) {
		return this.post(this.path("/api/entries/translate.php"), {
			collection: collectionName,
			entryId,
			targetLocale,
		});
	}

	async duplicateEntry(collectionName, entryId, newTitle) {
		return this.post(this.path("/api/entries/duplicate.php"), {
			collection: collectionName,
			entryId,
			newTitle,
		});
	}

	// ── Trash ────────────────────────────────────────────────

	async getTrash(collectionName) {
		return this.get(this.path("/api/trash/index.php"), {
			collection: collectionName || "",
		});
	}

	async restoreTrash(collectionName, slug) {
		return this.post(this.path("/api/trash/restore.php"), {
			collection: collectionName,
			slug,
		});
	}

	async deleteTrash(collectionName, slug) {
		return this.delete(this.path("/api/trash/delete.php"), {
			collection: collectionName,
			slug,
		});
	}

	async emptyTrash(collectionName) {
		return this.delete(this.path("/api/trash/index.php"), {
			collection: collectionName || "",
		});
	}

	// ── Revisions ────────────────────────────────────────────

	async getRevisions(collectionName, entryId) {
		return this.get(this.path("/api/revisions/index.php"), {
			collection: collectionName,
			slug: entryId,
		});
	}

	async getRevisionsWithType(collectionName, slug, type) {
		const params = { slug, type };
		if (collectionName) params.collection = collectionName;
		return this.get(this.path("/api/revisions/index.php"), params);
	}

	async getPageRevisions(pageSlug) {
		return this.get(this.path("/api/revisions/index.php"), {
			slug: pageSlug,
			type: "page",
		});
	}

	async restorePageRevision(pageSlug, version) {
		return this.post(this.path("/api/revisions/restore.php"), {
			slug: pageSlug,
			version,
			type: "page",
		});
	}

	async getRevision(collectionName, entryId, revisionId) {
		return this.get(this.path("/api/revisions/show.php"), {
			collection: collectionName,
			slug: entryId,
			version: revisionId,
		});
	}

	async restoreRevision(collectionName, entryId, revisionId) {
		return this.post(this.path("/api/revisions/restore.php"), {
			collection: collectionName,
			slug: entryId,
			version: revisionId,
		});
	}

	// ── Activity ──────────────────────────────────────────────

	async getActivityLog(page = 1, limit = 20) {
		return this.get(this.path("/api/activity/index.php"), { page, limit });
	}

	// ── Users ────────────────────────────────────────────────

	async getUsers() {
		return this.get(this.path("/api/users/index.php"));
	}

	async createUser(data) {
		return this.post(this.path("/api/users/create.php"), data);
	}

	async updateUser(username, data) {
		data.username = username;
		return this.post(this.path("/api/users/update.php"), data);
	}

	async deleteUser(username) {
		return this.delete(this.path("/api/users/delete.php"), { username });
	}

	async getCurrentUser() {
		return this.get(this.path("/api/users/me.php"));
	}

	// ── Search ───────────────────────────────────────────────

	/**
	 * Full text search across collection entries.
	 * The panel's search box called api.search() which did not exist: the call
	 * threw a TypeError that the input handler swallowed, so the dropdown stayed
	 * hidden and no request was ever made.
	 */
	async search(query) {
		return this.get(this.path("/api/search.php"), { q: query });
	}

	// ── API Tokens ───────────────────────────────────────────

	async getApiTokens() {
		return this.get(this.path("/api/tokens/index.php"));
	}

	async createApiToken(data) {
		return this.post(this.path("/api/tokens/create.php"), data);
	}

	async rotateApiToken(tokenId) {
		return this.post(this.path("/api/tokens/rotate.php"), {
			token_id: tokenId,
		});
	}

	async revokeApiToken(tokenId) {
		return this.post(this.path("/api/tokens/revoke.php"), {
			token_id: tokenId,
		});
	}

	// ── Blueprints ───────────────────────────────────────────

	async getBlueprints() {
		return this.get(this.path("/api/blueprints/index.php"));
	}

	async getBlueprint(collection) {
		return this.get(this.path("/api/blueprints/show.php"), { collection });
	}

	async updateBlueprint(collection, blueprint) {
		return this.post(this.path("/api/blueprints/update.php"), {
			collection,
			blueprint: JSON.stringify(blueprint),
		});
	}

	async getPageBlueprint(slug) {
		return this.get(this.path("/api/pages/blueprint.php"), { slug });
	}

	async updatePageBlueprint(slug, fields) {
		return this.post(this.path("/api/pages/blueprint.php"), {
			slug,
			fields: JSON.stringify(fields),
		});
	}

	// ── Site Config ──────────────────────────────────────────

	async updateSiteConfig(data) {
		return this.post(this.path("/api/site.php"), data);
	}

	// ── Locales ──────────────────────────────────────────────

	async getLocales() {
		// Add cache-bust to ensure fresh data after POST operations
		const cacheBust = new URLSearchParams({ _t: Date.now() });
		return this.get(`${this.path("/api/locales/index.php")}?${cacheBust}`);
	}

	async getUITranslations(locale) {
		const params = {};
		if (locale) params.locale = locale;
		return this.get(this.path("/api/locales/ui.php"), params);
	}

	async getTranslationDiff(source, target) {
		const params = {};
		if (source) params.source = source;
		if (target) params.target = target;
		return this.get(this.path("/api/locales/diff.php"), params);
	}

	async getTranslationStatus(collectionName, locale) {
		return this.get(this.path("/api/locales/translations.php"), {
			collection: collectionName,
			locale,
		});
	}

	async translateEntry(collectionName, entryId, targetLocale) {
		return this.post(this.path("/api/entries/translate.php"), {
			collection: collectionName,
			entryId,
			targetLocale,
		});
	}

	async translatePage(pageSlug, targetLocale) {
		return this.post(this.path("/api/pages/translate.php"), {
			pageSlug,
			targetLocale,
		});
	}

	async getTranslationOverview(type, collection) {
		const params = new URLSearchParams({ type });
		if (collection) {
			params.set("collection", collection);
		}
		return this.get(
			this.path("/api/locales/translations.php") + "?" + params.toString(),
		);
	}

	async setLocale(locale) {
		return this.post(this.path("/api/locales/index.php"), {
			action: "set",
			locale,
		});
	}

	async bulkCreateTranslations(collectionName, items, targetLocale) {
		return this.post(this.path("/api/entries/bulk-translate.php"), {
			collection: collectionName,
			items: JSON.stringify(items),
			targetLocale,
		});
	}

	// T4-3: Get translation coverage for all collections
	async getCollectionCoverage() {
		return this.get(
			this.path("/api/locales/translations.php") + "?type=collections",
		);
	}

	async bulkCreatePageTranslations(items, targetLocale) {
		return this.post(this.path("/api/pages/bulk-translate.php"), {
			items: JSON.stringify(items),
			targetLocale,
		});
	}

	async updateLocaleConfig(config) {
		return this.post(this.path("/api/locales/index.php"), {
			action: "update-all",
			locales: JSON.stringify(config.locales),
			default_locale: config.default_locale,
			fallback_locale: config.fallback_locale,
		});
	}
}

// Global API instance — explicitly on window for reliable cross-script visibility
window.api = new ApiClient();

// Export for testing
if (typeof module !== "undefined" && module.exports) {
	module.exports = { ApiClient };
}
