/**
 * Router - Client-side HTML5 History-based routing for the admin panel SPA.
 * Supports exact routes ('/pages') and named-parameter patterns ('/pages/:slug').
 * Uses pushState/popstate for clean URLs without hash fragments.
 */

class Router {
	constructor() {
		this.routes = [];
		this.currentPath = null;

		window.addEventListener("hashchange", () => this.handleRoute());
	}

	/**
	 * Register a route.
	 *
	 * @param {string}   pattern  Path pattern, e.g. '/pages' or '/pages/:slug'
	 * @param {Function} handler  Called with a params object, e.g. { slug: 'about' }
	 */
	register(pattern, handler) {
		// Convert ':param' segments to named capture groups
		const regexStr =
			"^" + pattern.replace(/:([a-zA-Z_]+)/g, "(?<$1>[^/]+)") + "$";
		this.routes.push({ pattern, regex: new RegExp(regexStr), handler });
	}

	navigate(path) {
		const target = path.startsWith("#") ? path : "#" + path;
		if (window.location.hash === target) {
			// Assigning an unchanged hash fires no hashchange, and handleRoute()
			// skips the route it is already on — so "refresh by navigating to the
			// view I am in" was a silent no-op. The Files view relied on exactly
			// that after upload and delete: the endpoint already listed the new
			// file while the grid kept showing the old one.
			return this.refresh();
		}
		window.location.hash = target;
	}

	/** Re-run the handler of the current route, bypassing the same-path guard. */
	async refresh() {
		this.currentPath = null;
		await this.handleRoute();
	}

	getCurrentPath() {
		return window.location.hash.replace(/^#/, "") || "/";
	}

	/**
	 * PANELUI-19: accept only a registered internal hash route as a post-expiry
	 * return. The value is never assigned to location.href; invalid, external,
	 * unknown and traversal-like targets all take the dashboard fallback.
	 */
	validatedReturnPath(raw) {
		if (
			typeof raw !== "string" ||
			!raw.startsWith("/")
		) {
			return "/dashboard";
		}
		const path = raw.split("?", 1)[0];
		let decodedPath;
		try {
			decodedPath = decodeURIComponent(path);
		} catch {
			return "/dashboard";
		}
		if (
			decodedPath.startsWith("//") ||
			decodedPath.includes("\\") ||
			decodedPath.includes("#") ||
			decodedPath.includes("?") ||
			/[\u0000-\u001F\u007F]/.test(decodedPath)
		) {
			return "/dashboard";
		}
		const hasTraversal = decodedPath
			.split("/")
			.some((segment) => segment === "." || segment === "..");
		if (hasTraversal) return "/dashboard";
		return this.routes.some((route) => route.regex.test(decodedPath)) ? raw : "/dashboard";
	}

	/** Replace the hash without firing a route change before the login reload. */
	replaceCurrentPath(path) {
		const target = `#${path}`;
		if (window.location.hash !== target) {
			window.history.replaceState(null, "", target);
		}
	}

	async handleRoute() {
		if (window.api?.sessionExpired) return;
		const raw = this.getCurrentPath();

		if (raw === this.currentPath) {
			return;
		}

		this.currentPath = raw;

		// A route path may carry a query string (e.g. "/files?subdir=work") —
		// it takes part in the "did the route change" check above, but the
		// regexes are matched against the bare path only. Query values are
		// merged into the params object: "/files?subdir=work" reaches the
		// "/files" handler as { subdir: "work" }.
		const qIndex = raw.indexOf("?");
		const path = qIndex === -1 ? raw : raw.slice(0, qIndex);
		const query = qIndex === -1 ? "" : raw.slice(qIndex + 1);

		for (const route of this.routes) {
			const match = path.match(route.regex);
			if (match) {
				try {
					await route.handler({
						...(match.groups || {}),
						...Object.fromEntries(new URLSearchParams(query)),
					});
					// A handler may have received the session-expiry 401. Do not
					// move focus back into the hidden app after showLogin().
					if (window.api?.sessionExpired) return;
					// The view has just been rendered. i18n.applyDataI18n() used to run
					// only at init() and on a locale switch, so every [data-i18n] element a
					// route handler built kept the English text it was written with
					// (measured: heading.recent_activity, heading.trash_empty). This is the
					// single place where views render, so this is where translations apply.
					if (typeof window.i18n !== "undefined") {
						window.i18n.applyDataI18n();
					}
					// Move focus to content area for keyboard/screen-reader users
					const contentArea = document.getElementById("content-area");
					if (
						contentArea &&
						document.activeElement?.tagName !== "INPUT" &&
						document.activeElement?.tagName !== "TEXTAREA"
					) {
						contentArea.focus();
					}
				} catch (err) {
					console.error("Route error [" + route.pattern + "]:", err);
				}
				return;
			}
		}

		// PANELUI-17 (issue #520): the no-match branch the loop never had —
		// an unknown hash used to keep the previous view rendered, so a
		// deep-link typo looked like a working link. The not-found state
		// names the failure and offers one way home.
		this.renderRouteNotFound(raw);
	}

	/**
	 * The not-found state (PANELUI-17): a named 404 view carrying the path
	 * and one way home. Built with createElement + textContent — the path
	 * comes from the hash (user-controllable), so the view is XSS-safe by
	 * construction, with no escape dependency.
	 */
	renderRouteNotFound(raw) {
		if (window.api?.sessionExpired) return;
		const host = document.getElementById("content-area");
		if (typeof window.i18n === "undefined") {
			// The panel always carries the catalog; without it there is
			// nothing honest to say — fail visibly to the developer rather
			// than ad-hoc.
			console.error("Route not found and no catalog to name it: " + raw);
			return;
		}
		if (!host) {
			return;
		}
		host.innerHTML = "";
		const view = document.createElement("div");
		view.className = "empty-state";
		view.id = "route-not-found";
		const heading = document.createElement("h3");
		heading.textContent = window.i18n.t("route.not_found");
		const hint = document.createElement("p");
		hint.textContent = window.i18n.t("route.not_found_hint", { path: raw });
		const home = document.createElement("a");
		home.className = "btn btn-primary";
		home.href = "#/dashboard";
		home.textContent = window.i18n.t("managed.back_to_dashboard");
		view.append(heading, hint, home);
		host.appendChild(view);
		// The view takes focus like every matched route.
		host.focus();
	}

	start() {
		this.handleRoute();
	}

	/** Re-run the current route handler (used after locale switch). */
	refresh() {
		// Reset currentPath so handleRoute() will re-fire
		this.currentPath = null;
		return this.handleRoute();
	}
}

const router = new Router();

// Export for testing
if (typeof module !== "undefined" && module.exports) {
	module.exports = { Router };
}
