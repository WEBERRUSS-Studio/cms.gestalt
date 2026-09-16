/**
 * Global teardown: stop php -S.
 *
 * The process is looked up through the PID file because Playwright may run
 * setup and teardown in different processes. E2E_KEEP=1 keeps the instance
 * around for manual follow-up work on the stack.
 */

const fs = require("fs");
const cfg = require("./lib/config");

/** Stops a process gently and ignores does-not-exist. */
function kill(pid) {
	try {
		process.kill(Number(pid), "SIGTERM");
	} catch {
		/* already gone */
	}
}

module.exports = async () => {
	if (!fs.existsSync(cfg.pidFile)) {
		return;
	}
	kill(fs.readFileSync(cfg.pidFile, "utf8").trim());
	fs.unlinkSync(cfg.pidFile);
	if (process.env.E2E_KEEP !== "1") {
		fs.rmSync(cfg.INSTANCE_DIR, { recursive: true, force: true });
	}
};
