/**
 * Keeps the isolated E2E stack running for manual exploration.
 *
 *   node tests/e2e/tools/stack.js        # build + serve, Ctrl-C to stop
 *   → http://127.0.0.1:8123/panel/      (credentials: tests/e2e/lib/users.js)
 *
 * The server stays bound to the instance directory; E2E_KEEP=1 keeps the copy
 * after stopping, otherwise it is deleted.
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
		console.log(
			`[stack]   ${role.padEnd(12)} ${USERS[role].username} / ${USERS[role].password}`,
		);
	}

	const stop = () => {
		teardown(child);
		process.exit(0);
	};
	process.on("SIGINT", stop);
	process.on("SIGTERM", stop);
})();
