/**
 * Global setup: build the isolated stack and store one session (storageState)
 * per role, so tests do not run the login form 50 times — and do not trip the
 * login throttle (5 attempts / 5 minutes).
 */

const fs = require("fs");
const cfg = require("./lib/config");
const { build, resetRateLimits } = require("./lib/instance");
const { ensureSessions } = require("./lib/session");
const { seedContent } = require("./lib/content");

module.exports = async () => {
	const { child, seeded } = await build();
	fs.writeFileSync(cfg.pidFile, String(child.pid));
	console.log(
		`[e2e] instance: ${seeded} — server: ${cfg.BASE_URL} (pid ${child.pid})`,
	);

	const roles = await ensureSessions();
	// Content after sessions: the seed goes through the panel's own endpoints,
	// which need the admin session. See lib/content.js for why.
	const content = await seedContent("admin");
	resetRateLimits();
	console.log(
		`[e2e] sessions created for: ${roles.join(", ")} — seed content: ${content.collections.length} collections (${content.collections.join(", ") || "none created"}), ${content.pages} pages, ${content.entries} entries`,
	);
};
