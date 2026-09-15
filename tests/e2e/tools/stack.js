/**
 * Hält den isolierten E2E-Stack zum manuellen Erkunden offen.
 *
 *   node tests/e2e/tools/stack.js        # bauen + laufen lassen, Strg-C zum Beenden
 *   → http://127.0.0.1:8123/panel/       (Zugangsdaten: tests/e2e/lib/users.js)
 *
 * Der Server bleibt mit dem Instanzverzeichnis verbunden; E2E_KEEP=1 behält
 * die Kopie nach dem Beenden, sonst wird sie gelöscht.
 */

const { build, teardown } = require("../lib/instance");
const { ensureSessions } = require("../lib/session");
const cfg = require("../lib/config");
const { USERS } = require("../lib/users");

(async () => {
	const { child } = await build();
	const roles = await ensureSessions();
	console.log(`[stack] ${cfg.BASE_URL}/panel/ — Rollen: ${roles.join(", ")}`);
	for (const role of roles) {
		console.log(`[stack]   ${role.padEnd(12)} ${USERS[role].username} / ${USERS[role].password}`);
	}

	const stop = () => {
		teardown(child);
		process.exit(0);
	};
	process.on("SIGINT", stop);
	process.on("SIGTERM", stop);
})();
