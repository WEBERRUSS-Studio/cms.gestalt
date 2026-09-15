/**
 * Session handling outside the browser.
 *
 * global-setup writes one storageState file per role (API login) and the recon
 * tool uses the same functions. One login per role is enough because the login
 * throttle is per IP (5 attempts / 5 minutes).
 */

const { request } = require("@playwright/test");
const cfg = require("./config");
const { USERS, SESSION_ROLES } = require("./users");

/** API login; returns the RequestContext including the session cookie. */
async function loginSession(username, password) {
	const ctx = await request.newContext({ baseURL: cfg.BASE_URL });
	const token = (await (await ctx.get("/api/csrf-token.php")).json()).token;
	const res = await ctx.post("/api/login.php", {
		data: { username, password },
		headers: { "X-CSRF-Token": token },
	});
	const body = await res.json().catch(() => null);
	if (!res.ok() || !body || body.success !== true) {
		throw new Error(
			`login failed for ${username} (${res.status()}): ${JSON.stringify(body)}`,
		);
	}
	return ctx;
}

/** Write the storageState file of one role. */
async function writeState(role) {
	const ctx = await loginSession(USERS[role].username, USERS[role].password);
	await ctx.storageState({ path: cfg.stateFor(role) });
	await ctx.dispose();
	return cfg.stateFor(role);
}

/** Create sessions for every role the suite needs. */
async function ensureSessions() {
	for (const role of SESSION_ROLES) {
		await writeState(role);
	}
	return SESSION_ROLES;
}

module.exports = { loginSession, writeState, ensureSessions, SESSION_ROLES };
