/**
 * csrf client - the token lifecycle, in one place (C40).
 *
 * A CSRF token in this CMS is single-use: Csrf::validate() deletes the token that
 * validated (core/security/csrf.php), so the second write from one page render
 * answers 419 unless the page takes the token that answer handed out. Measured in
 * the weberruss.studio snapshot (board row B27): nine extension settings doors had each
 * re-implemented that recovery, and the panel's own api client carried it a third
 * time. This module is the client half of one contract; the endpoint half is
 * Csrf::require(), which answers every write with the next token in X-CSRF-Token.
 *
 * The token lives in the page's meta[name="csrf-token"] tag - the same tag api.js
 * reads and writes - so the SPA and an embedded extension fragment can never hold two
 * different tokens. A standalone extension settings page renders that meta tag itself.
 */
(function () {
	function metaTag() {
		return document.querySelector('meta[name="csrf-token"]');
	}

	/** The token the next request has to carry ("" when the page has none). */
	function token() {
		const meta = metaTag();
		return meta ? String(meta.content || "") : "";
	}

	/** Take the token an answer handed out. Empty answers change nothing. */
	function setToken(next) {
		const meta = metaTag();
		if (meta && next) {
			meta.content = String(next);
		}
	}

	/**
	 * POST a form and resolve with the Response.
	 *
	 * `fields` is a FormData or a plain object; options.action adds the action
	 * field. The token is re-attached on every attempt, the token an answer carries
	 * is taken, and one 419 is replayed once with the token that answer handed out -
	 * that replay is the whole reason the hand-out exists.
	 */
	async function post(url, fields = {}, options = {}) {
		const form = fields instanceof FormData ? fields : new FormData();
		if (!(fields instanceof FormData)) {
			// shortcut: scalar values only - a nested object would arrive as
			// "[object Object]". A extension settings form posts scalars; if a door ever
			// needs structure, it posts a FormData it built itself (api.js E32 pattern).
			Object.entries(fields || {}).forEach(([key, value]) => form.append(key, value));
		}
		if (options.action) {
			form.set("action", options.action);
		}

		const attempt = async (replayed) => {
			form.delete("_csrf_token");
			const current = token();
			if (current) {
				form.set("_csrf_token", current);
			}

			const response = await fetch(url, {
				method: "POST",
				body: form,
				credentials: options.credentials || "same-origin",
				headers: options.headers || {},
			});

			// Optional chaining: a Response always has headers, the test doubles do not.
			setToken(response.headers?.get("X-CSRF-Token") || "");

			if (response.status === 419 && !replayed) {
				return attempt(true);
			}
			return response;
		};

		return attempt(false);
	}

	window.panelCsrf = { token, setToken, post };
})();
