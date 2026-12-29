/**
 * API access for preconditions, assertions and clean-up.
 *
 * Mutations need a single-use CSRF token (Csrf::validate removes it from the
 * pool once accepted), so a fresh one is fetched before every mutation — the
 * same contract panel/js/api.js follows.
 *
 * makeApi() works on any Playwright RequestContext: the built-in `request`
 * fixture (which uses the config's baseURL + storageState, i.e. the admin
 * session) or a separate context of another role.
 */

const { request } = require("@playwright/test");
const cfg = require("./config");
const { stateFile } = require("./panel");

/**
 * CSRF-aware helper object on top of a RequestContext.
 * @param {import("@playwright/test").APIRequestContext} ctx
 */
function makeApi(ctx) {
	return {
		/** Equip the `request` fixture and own contexts with .csrfToken(). */
		async token() {
			return ctx.csrfToken();
		},
		status(res) {
			return res.status();
		},
		async get(url) {
			const res = await ctx.get(url);
			return { res, status: res.status(), body: await json(res) };
		},
		async post(url, data, options = {}) {
			return mutate(ctx, "post", url, data, options);
		},
		async del(url, data, options = {}) {
			return mutate(ctx, "delete", url, data, options);
		},
	};
}

/** Send a mutation, recovering one automatically fetched token after a 419. */
async function mutate(ctx, method, url, data, options) {
	const headers = { ...(options.headers || {}) };
	const automaticCsrf = !options.noCsrf && options.token === undefined;
	if (!options.noCsrf) {
		headers["X-CSRF-Token"] = options.token ?? (await ctx.csrfToken());
	}

	let res = await ctx[method](url, { data, headers });
	if (automaticCsrf && res.status() === 419) {
		const issued = res.headers?.get("X-CSRF-Token") || "";
		const retryHeaders = {
			...headers,
			"X-CSRF-Token": issued || (await ctx.csrfToken()),
		};
		res = await ctx[method](url, { data, headers: retryHeaders });
	}

	return { res, status: res.status(), body: await json(res) };
}

async function json(res) {
	return res.json().catch(() => null);
}

/** RequestContext holding a role's session, plus the CSRF helpers. */
async function apiContext(role = "admin") {
	const ctx = await request.newContext({
		baseURL: cfg.BASE_URL,
		storageState: role ? stateFile(role) : undefined,
	});
	return withToken(ctx);
}

/** Equip the `request` fixture and own contexts with .csrfToken(). */
function withToken(ctx) {
	ctx.csrfToken = async () => {
		const res = await ctx.get("/api/csrf-token.php");
		const body = await res.json().catch(() => ({ token: "" }));
		return body.token || "";
	};
	return makeApi(ctx);
}

module.exports = { apiContext, makeApi, withToken };
