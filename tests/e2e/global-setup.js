/**
 * Global-Setup: isolierten Stack aufbauen und pro Rolle eine Session
 * (storageState) anlegen, damit Tests nicht 50× gegen das Login-Formular
 * laufen — und die Login-Sperre (5 Versuche / 5 min) nicht auslösen.
 */

const fs = require("fs");
const cfg = require("./lib/config");
const { build, resetRateLimits } = require("./lib/instance");
const { ensureSessions } = require("./lib/session");

module.exports = async () => {
	const { child, seeded } = await build();
	fs.writeFileSync(cfg.pidFile, String(child.pid));
	console.log(`[e2e] Instanz: ${seeded} — Server: ${cfg.BASE_URL} (pid ${child.pid})`);

	const roles = await ensureSessions();
	resetRateLimits();
	console.log(`[e2e] Sessions angelegt: ${roles.join(", ")}`);
};
