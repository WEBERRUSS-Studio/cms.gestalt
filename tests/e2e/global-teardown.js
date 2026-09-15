/**
 * Global-Teardown: php -S beenden.
 *
 * Der Prozess wird über die PID-Datei gesucht, weil Playwright Setup und
 * Teardown in verschiedenen Prozessen laufen kann. Mit E2E_KEEP=1 bleibt die
 * Instanz erhalten (manuelle Nacharbeit am Stack).
 */

const fs = require("fs");
const cfg = require("./lib/config");

/** Beendet einen Prozess sanft, ignoriert "existiert nicht". */
function kill(pid) {
	try {
		process.kill(Number(pid), "SIGTERM");
	} catch {
		/* bereits weg */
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
