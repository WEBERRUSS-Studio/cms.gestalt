/**
 * API-Helper für Vorbedingungen und Aufräumarbeit.
 *
 * Sitzt auf derselben Session wie der Browser (storageState pro Rolle) und
 * respektiert die CSRF-Einmaligkeit des Panels: vor jeder Mutation wird ein
 * frischer Token geholt. Für Endpunkt-Assertions in den Specs siehe unten.
 */

const { request } = require("@playwright/test");
const cfg = require("./config");
const { stateFile } = require("./panel");

/** CSRF-Token der gespeicherten Session holen (nicht verbrauchbar hier). */
async function freshToken(ctx) {
	const res = await ctx.get("/api/csrf-token.php");
	const body = await res.json();
	return body.token;
}

/**
 * APIRequestContext mit der Session einer Rolle anlegen.
 * Aufrufer sind responsible für `ctx.dispose()`.
 */
async function apiContext(role = "admin") {
	return request.newContext({
		baseURL: cfg.BASE_URL,
		storageState: role ? stateFile(role) : undefined,
	});
}

/** GET gegen einen Endpunkt, als JSON geparst. */
async function get(ctx, url) {
	const res = await ctx.get(url);
	return { status: res.status(), body: await res.json().catch(() => null) };
}

/** POST mit frischem CSRF-Token. */
async function post(ctx, url, data) {
	const res = await ctx.post(url, { data, headers: { "X-CSRF-Token": await freshToken(ctx) } });
	return { status: res.status(), body: await res.json().catch(() => null) };
}

/** DELETE mit frischem CSRF-Token. */
async function del(ctx, url, data) {
	const res = await ctx.delete(url, {
		data,
		headers: { "X-CSRF-Token": await freshToken(ctx) },
	});
	return { status: res.status(), body: await res.json().catch(() => null) };
}

/** POST, bei dem der CSRF-Token absichtlich falsch/weggelassen ist. */
async function postWithoutCsrf(ctx, url, data) {
	const res = await ctx.post(url, { data, headers: { "X-CSRF-Token": "0000-invalid" } });
	return { status: res.status(), body: await res.json().catch(() => null) };
}

/** Session-Cookie-Namen aus der storageState lesen. */
function sessionCookieName(ctxState) {
	const cookies = (ctxState && ctxState.cookies) || [];
	return cookies.length ? cookies[0].name : null;
}

module.exports = { apiContext, freshToken, get, post, del, postWithoutCsrf, sessionCookieName, BASE_URL: cfg.BASE_URL };
