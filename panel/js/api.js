/**
 * api client - fetch wrapper for gestalt api calls
 *
 * GODFILE-13: this file is the façade. The 65-member wrapper table it used
 * to hold whole now splits by the endpoint families its own section banners
 * declared: the slices live in panel/js/api/<domain>.js and extend
 * ApiClient.prototype. This file keeps the transport core — the constructor,
 * the five verbs, request()'s response policy, the CSRF trio — plus the load
 * contract, and it keeps the import path: js/api.js (the panel's script tag)
 * and require("@api") (Jest) still resolve here.
 *
 * Load contract, no build step (the QUALITY-43 store.js pattern):
 * - Browser: panel/index.php loads this file, then the slices, as classic
 *   scripts. A slice's bare `ApiClient` is the class declared here — a global
 *   lexical binding shared across classic scripts — and each slice extends
 *   ApiClient.prototype at load time. Prototype lookup is dynamic: the
 *   instance built below sees every slice method whatever the load order.
 * - Jest: there are no script tags, so the require below pulls the same
 *   slices after publishing the class as globalThis.ApiClient; the bare
 *   `ApiClient` in a slice resolves the same way. Same methods, one
 *   prototype, either context — same instance, same wire.
 */

class ApiClient {
	constructor() {
		// QUALITY-23: whether this client's own session is ending (see
		// beginSessionEnd()). False until logout() says otherwise.
		this.sessionEnding = false;
		// An unexpected 401 opens the login flow without adding another global.
		this.sessionExpired = false;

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

			// PANELUI-19: an unexpected 401 opens the existing login screen. The
			// original hash is kept for the post-login return; no /login content
			// route is registered, so navigating to one would create a dead end.
			if (response.status === 401 && !url.includes("/login")) {
				// One exception, the policy in beginSessionEnd(): the panel ended
				// this session itself, so this is the expected answer to a read that
				// was still in flight — not a failure to log, and not a second
				// redirect fighting the logout already under way.

				if (this.sessionEnding) {
					return data;
				}

				const remembered = this.rememberSessionReturn?.() === true;
				this.sessionExpired = true;
				if (!remembered) {
					// Without storage there is no return to preserve across reload;
					// explicitly choose the safe dashboard rather than a dead-end hash.
					window.history.replaceState(null, "", "#/dashboard");
				}
				if (typeof window.showLogin === "function") {
					window.showLogin();
				}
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
				// Decision 0063: a 409 carries the conflict itself (conflict_fields,
				// the fresh claim) — the store layers read it off the body to offer
				// the decided dialog instead of a toast sentence.
				failure.body = data;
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
}

// Global API instance — explicitly on window for reliable cross-script visibility
window.api = new ApiClient();

// Domain assembly (GODFILE-13) — the Jest side of the load contract. The
// browser assembles by load order: panel/index.php loads the slices as
// classic scripts right after this file, and each extends the global
// ApiClient class at load time. Under Jest there are no script tags, so
// publish the class and require the same slices — the identical prototype
// either way.
if (typeof module !== "undefined" && module.exports) {
	globalThis.ApiClient = ApiClient;
	require("./sessionExpiry.js");
	require("./api/auth.js");
	require("./api/pages.js");
	require("./api/files.js");
	require("./api/site.js");
	require("./api/collections.js");
	require("./api/entries.js");
	require("./api/trash.js");
	require("./api/revisions.js");
	require("./api/activity.js");
	require("./api/users.js");
	require("./api/search.js");
	require("./api/tokens.js");
	require("./api/mcp.js");
	require("./api/blueprints.js");
	require("./api/locales.js");
}

// Export for testing
if (typeof module !== "undefined" && module.exports) {
	module.exports = { ApiClient };
}
