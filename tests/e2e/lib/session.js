/**
 * Session-Handling abseits des Browsers.
 *
 * global-setup legt für jede Rolle eine storageState-Datei an (API-Login),
 * das Recon-Tool nutzt dieselben Funktionen. Ein Login pro Rolle reicht,
 * weil die Login-Sperre pro IP gilt (5 Versuche / 5 min).
 */

const { request } = require("@playwright/test");
const cfg = require("./config");
const { USERS } = require("./users");

/** Rollen, für die die Suite vorab Sessions anlegt. */
const SESSION_ROLES = ["admin", "redakteur", "autor", "mitarbeiter", "firstlogin"];

/** API-Login; liefert den RequestContext inkl. Session-Cookie. */
async function loginSession(username, password) {
	const ctx = await request.newContext({ baseURL: cfg.BASE_URL });
	const token = (await (await ctx.get("/api/csrf-token.php")).json()).token;
	const res = await ctx.post("/api/login.php", {
		data: { username, password },
		headers: { "X-CSRF-Token": token },
	});
	const body = await res.json().catch(() => null);
	if (!res.ok() || !body || body.success !== true) {
		throw new Error(`Login ${username} fehlgeschlagen (${res.status()}): ${JSON.stringify(body)}`);
	}
	return ctx;
}

/** storageState-Datei für eine Rolle schreiben. */
async function writeState(role) {
	const ctx = await loginSession(USERS[role].username, USERS[role].password);
	await ctx.storageState({ path: cfg.stateFor(role) });
	await ctx.dispose();
	return cfg.stateFor(role);
}

/** Sessions für alle benötigten Rollen anlegen. */
async function ensureSessions() {
	for (const role of SESSION_ROLES) {
		await writeState(role);
	}
	return SESSION_ROLES;
}

module.exports = { loginSession, writeState, ensureSessions, SESSION_ROLES };
