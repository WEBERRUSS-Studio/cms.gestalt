/**
 * E2E configuration — paths, port and base URL of the isolated test stack.
 *
 * Everything is overridable through E2E_* environment variables so the suite
 * can run next to a live development installation.
 */

const path = require("path");
const os = require("os");

/** Repo root (two levels above tests/e2e/lib). */
const REPO_DIR = path.resolve(__dirname, "..", "..", "..");

/** Working directory for all E2E artifacts (gitignored). */
const E2E_DIR = process.env.E2E_DIR || path.join(REPO_DIR, ".e2e");

/**
 * Repo copy the suite tests against — never the real checkout. It lives
 * outside the repo because fs.cp may not copy into a subdirectory of its own
 * source. Relocate with E2E_INSTANCE_DIR.
 */
const INSTANCE_DIR =
	process.env.E2E_INSTANCE_DIR ||
	path.join(os.tmpdir(), "cms-gestalt-e2e", "instance");

/** Where the storageState files live (one per role). */
const STATE_DIR = path.join(E2E_DIR, "states");

/** storageState file of a given role. */
const stateFor = (role) => path.join(STATE_DIR, `${role}.json`);

/** PID file of the php -S server (used by teardown after a crash). */
const pidFile = path.join(E2E_DIR, "php-server.pid");

/** Port of the php -S test server. */
const PORT = Number(process.env.E2E_PORT || 8123);

/**
 * Interface the php -S server binds to, and the host the specs and the human
 * open it under. Loopback is the default — CI needs no listener anyone else
 * can reach. `E2E_HOST=LAN-HOST` (the host's WireGuard address) also serves
 * the stack to a browser on the LAN, which is how a panel change gets looked
 * at rather than only measured; the address has to exist on this machine,
 * `ip -4 -o addr` shows whether it does. Binding a stack whose seed users
 * have known passwords is a network exposure, so it is opt-in per run.
 */
const HOST = process.env.E2E_HOST || "127.0.0.1";

/** Base URL of the test stack. */
const BASE_URL = process.env.E2E_BASE_URL || `http://${HOST}:${PORT}`;

/** Panel URL inside the test stack. */
const PANEL_URL = `${BASE_URL}/panel/`;

/** PHP binary and worker count of the built-in server. */
const PHP_BIN = process.env.E2E_PHP || "php";
const PHP_WORKERS = Number(process.env.E2E_PHP_WORKERS || 4);

/** Directories that are never copied into the instance. */
const COPY_EXCLUDES = [
	".git",
	// The retired publication helper attached the published branch as a generated
	// worktree at ./github — a second, complete copy of the application (432
	// files measured 2026-12-07). Without this line every instance copy carried
	// that duplicate; tests/e2eInstanceCopyBoundary.test.js pins it.
	"github",
	".e2e",
	"node_modules",
	"vendor",
	"dist",
	"coverage",
	".cache",
	".logs",
	".backups",
	".opcache_cache",
	".updates",
	".thumbs",
	"uploads",
	"media",
	".phpunit.result.cache",
];

/**
 * Individual relative paths that are never copied:
 * - content/api_tokens.json: real tokens of another installation — wrong for
 *   a fresh instance and not even readable by the test user.
 * - site/config.php: seed.php writes it from scratch.
 */
const COPY_EXCLUDE_PATHS = [
	"content/api_tokens.json",
	"site/config.php",
	"e2e-probe.json",
];

/** Name of the fixture file in the instance's upload directory. */
const FIXTURE_FILE = "e2e-faechchen.svg";

/**
 * Content locales of the instance.
 *
 * Single source: instance.js hands this list to tests/e2e/lib/seed.php, which
 * writes it into the instance's site/config.php. A spec that asserts on the
 * configured locales reads it here, so the seed and the assertion cannot drift.
 */
const LOCALES = ["en", "de"];

/**
 * Edit-claim TTL of the instance (EDT-01) — seed.php writes this exact value
 * into site/config.php as `editClaim.ttl`; a spec polling for TTL expiry reads
 * it here, so seed and assertion cannot drift (the LOCALES precedent).
 */
const E2E_CLAIM_TTL = 15;

/**
 * Identity marker of the instance: the readiness check does not settle for "port
 * answers" only, it verifies that OUR freshly built instance answers — a
 * foreign server on the same port would otherwise test the wrong content.
 */
const PROBE_FILE = "e2e-probe.json";
const PROBE_TOKEN =
	process.env.E2E_PROBE_TOKEN || require("crypto").randomUUID();

module.exports = {
	REPO_DIR,
	E2E_DIR,
	INSTANCE_DIR,
	STATE_DIR,
	stateFor,
	pidFile,
	FIXTURE_FILE,
	LOCALES,
	E2E_CLAIM_TTL,
	PORT,
	HOST,
	BASE_URL,
	PANEL_URL,
	PHP_BIN,
	PHP_WORKERS,
	COPY_EXCLUDES,
	COPY_EXCLUDE_PATHS,
	PROBE_FILE,
	PROBE_TOKEN,
};
