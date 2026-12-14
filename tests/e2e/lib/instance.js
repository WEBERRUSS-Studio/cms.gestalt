/**
 * Isolated test stack: repo copy + seed + php -S.
 *
 * The suite only ever writes into this copy, so the real development
 * installation and its content stay untouched — E2E tests create, change and
 * delete content, that is their purpose.
 */

const fs = require("fs");
const net = require("net");
const path = require("path");
const { spawn, spawnSync } = require("child_process");
const cfg = require("./config");
const { USERS } = require("./users");

/** True when no path segment and no exact relative path is excluded. */
function keepPath(relPath) {
	const normalized = relPath.split(path.sep).join("/");
	if (cfg.COPY_EXCLUDE_PATHS.includes(normalized)) {
		return false;
	}
	return normalized
		.split("/")
		.filter(Boolean)
		.every((s) => !cfg.COPY_EXCLUDES.includes(s));
}

/** Copies the repo into the instance (content included, dependencies excluded). */
async function copyRepo() {
	fs.rmSync(cfg.INSTANCE_DIR, { recursive: true, force: true });
	fs.mkdirSync(cfg.INSTANCE_DIR, { recursive: true });
	await fs.promises.cp(cfg.REPO_DIR, cfg.INSTANCE_DIR, {
		recursive: true,
		filter: (src) => keepPath(path.relative(cfg.REPO_DIR, src)),
	});
}

/**
 * Writes the instance's site/config.php through seed.php.
 * The account list and the content locales are handed over as JSON — one
 * source of truth each (tests/e2e/lib/users.js, config.LOCALES).
 */
function seedInstance() {
	const usersFile = path.join(cfg.E2E_DIR, "users.json");
	fs.writeFileSync(usersFile, JSON.stringify(USERS));
	const localesFile = path.join(cfg.E2E_DIR, "locales.json");
	fs.writeFileSync(localesFile, JSON.stringify(cfg.LOCALES));
	const res = spawnSync(
		cfg.PHP_BIN,
		[path.join(__dirname, "seed.php"), cfg.INSTANCE_DIR, usersFile, localesFile],
		{
			encoding: "utf8",
		},
	);
	if (res.status !== 0) {
		throw new Error(`seed.php fehlgeschlagen: ${res.stderr || res.stdout}`);
	}
	return res.stdout.trim();
}

/** Empt a directory (rate limits, cache, logs). */
function emptyDir(dir) {
	fs.mkdirSync(dir, { recursive: true });
	for (const entry of fs.readdirSync(dir)) {
		fs.rmSync(path.join(dir, entry), { recursive: true, force: true });
	}
}

/** Reset the instance's login and API rate limits. */
function resetRateLimits() {
	// SEC-02 moved the store under the refused cache root — a stale path
	// here empties nothing and the login budget silently stays spent.
	emptyDir(path.join(cfg.INSTANCE_DIR, ".cache", "rate_limits"));
	// Pre-SEC-02 location, kept until no seeded instance carries it:
	emptyDir(path.join(cfg.INSTANCE_DIR, "core", "cache", "rate_limits"));
}

/** Empty the instance's content cache. */
function flushContentCache() {
	emptyDir(path.join(cfg.INSTANCE_DIR, ".cache"));
}

/** Instance sub-path for tests that assert file side effects. */
function instancePath(...segments) {
	return path.join(cfg.INSTANCE_DIR, ...segments);
}

/**
 * Run the instance's own CLI — the operator channel (cli/gestalt) — against
 * the instance. EXTUX-04 (Decision 0059) moved the extension lifecycle out
 * of the panel: a spec that needs an extension active no longer POSTs an
 * endpoint that no longer exists, it runs the door an operator runs. The CLI
 * boots core-only (no vendor), and the instance copy carries cli/ + core/.
 * Throws on a non-zero exit — a failed act is a failed test, not a skip.
 */
function runCli(...args) {
	const res = spawnSync(
		cfg.PHP_BIN,
		[path.join(cfg.INSTANCE_DIR, "cli", "gestalt"), ...args],
		{ cwd: cfg.INSTANCE_DIR, encoding: "utf8" },
	);
	if (res.status !== 0) {
		throw new Error(
			`cli gestalt ${args.join(" ")} fehlgeschlagen: ${res.stderr || res.stdout}`,
		);
	}
	return res.stdout;
}

/**
 * A tiny SVG as the fixture upload: the panel renders thumbnails through GD,
 * and GD is not guaranteed in the test environment — a vector is never scaled,
 * so the test does not hinge on a missing extension.
 */
const FIXTURE_SVG =
	'<svg xmlns="http://www.w3.org/2000/svg" width="8" height="8" viewBox="0 0 8 8">' +
	'<rect width="8" height="8" fill="#4f46e5"/></svg>';

/**
 * Directories a fresh installation has but the repo does not ship (or whose
 * content was deliberately not copied), plus a fixture file for the Files
 * module.
 */
function prepareInstanceDirs() {
	for (const dir of [
		"uploads",
		"media",
		"content/.thumbs",
		"content/revisions",
		"content/trash",
	]) {
		fs.mkdirSync(instancePath(dir), { recursive: true });
	}
	fs.writeFileSync(instancePath("uploads", cfg.FIXTURE_FILE), FIXTURE_SVG);
	fs.writeFileSync(instancePath("uploads", "e2e-notiz.txt"), "E2E-Testdatei\n");
	fs.writeFileSync(
		instancePath(cfg.PROBE_FILE),
		JSON.stringify({
			token: cfg.PROBE_TOKEN,
			note: "E2E-Instanz-Marker — siehe tests/e2e/lib/config.js",
		}),
	);
}

/** Startet php -S auf der Instanz; Log nach .e2e/php-server.log. */
function startServer() {
	const out = fs.openSync(path.join(cfg.E2E_DIR, "php-server.log"), "w");
	const args = [
		"-d",
		"display_errors=0",
		"-d",
		"error_reporting=24575", // E_ALL & ~E_DEPRECATED & ~E_STRICT
		// The panel's atomic write replaces site/config.php under a new inode;
		// OPcache would keep serving the compiled old file for up to its
		// revalidation interval, which reads as "saved, but GET returns the old
		// value". For the test instance the CLI cache is switched off entirely.
		// Measured 2026-12-12: opcache.enable_cli=0 ALONE does not switch it
		// off when PHP_CLI_SERVER_WORKERS is set — the workers keep serving the
		// compiled file (isolated reproduction, QUALITY-52 wave B). Both
		// switches together do, in every worker mode.
		"-d",
		"opcache.enable=0",
		"-d",
		"opcache.enable_cli=0",
		"-d",
		"realpath_cache_ttl=0",
		"-S",
		// cfg.HOST, not loopback: see the HOST block in lib/config.js.
		`${cfg.HOST}:${cfg.PORT}`,
		"-t",
		cfg.INSTANCE_DIR,
		// Not the project's router.php: that one delegates api/<folder>/show.php
		// to the folder's index.php. See lib/server-router.php.
		path.join(__dirname, "server-router.php"),
	];
	const child = spawn(cfg.PHP_BIN, args, {
		cwd: cfg.INSTANCE_DIR,
		env: { ...process.env, PHP_CLI_SERVER_WORKERS: String(cfg.PHP_WORKERS) },
		stdio: ["ignore", out, out],
	});
	child.on("error", (err) =>
		console.error("[e2e] php -S konnte nicht starten:", err.message),
	);
	return child;
}

/**
 * Waits until the API answers AND serves our instance. A foreign server on
 * the same port (e.g. a manually started stack) fails here instead of silently
 * testing the wrong content.
 */
async function waitForServer(child, timeoutMs = 30000) {
	const deadline = Date.now() + timeoutMs;
	while (Date.now() < deadline) {
		if (child && child.exitCode !== null) {
			throw new Error(
				`php -S exited (code ${child.exitCode}) — log: ${path.join(cfg.E2E_DIR, "php-server.log")}`,
			);
		}
		const probe = await readProbe();
		if (probe === cfg.PROBE_TOKEN) {
			// One liveness re-check before declaring readiness: when a previous
			// run left its server on the port (a crashed run skips teardown),
			// this run's php -S fails to bind and exits while the ORPHAN answers
			// the probe — the instance directory was recreated under the same
			// path, so the token matches and the stale process would be adopted
			// silently. Measured 2026-12-12 (QUALITY-52 wave B): the adopted
			// orphan served stale compiled config.php for every read-back.
			await new Promise((r) => setTimeout(r, 300));
			if (child && child.exitCode !== null && child.exitCode !== 0) {
				throw new Error(
					`php -S exited (code ${child.exitCode}) right after the port started answering — ` +
						`if the log says "Address already in use", a previous run left its server on ` +
						`port ${cfg.PORT}; free the port or set E2E_PORT. Log: ${path.join(
							cfg.E2E_DIR,
							"php-server.log",
						)}`,
				);
			}
			return true;
		}
		if (probe !== null && probe !== cfg.PROBE_TOKEN) {
			throw new Error(
				`port ${cfg.PORT} is taken: a different instance answers there. use a free port or set E2E_PORT`,
			);
		}
		await new Promise((r) => setTimeout(r, 250));
	}
	throw new Error(
		`test stack not ready at ${cfg.BASE_URL} — log: ${path.join(cfg.E2E_DIR, "php-server.log")}`,
	);
}

/** Reads the instance marker; null while the route does not answer yet. */
async function readProbe() {
	try {
		const res = await fetch(`${cfg.BASE_URL}/${cfg.PROBE_FILE}`);
		if (!res.ok) {
			return null;
		}
		const body = await res.json();
		return typeof body.token === "string" ? body.token : null;
	} catch {
		return null;
	}
}

/** Full build: copy → seed → directories → server → ready. */
async function build() {
	fs.mkdirSync(cfg.E2E_DIR, { recursive: true });
	fs.mkdirSync(cfg.STATE_DIR, { recursive: true });
	await copyRepo();
	const seeded = seedInstance();
	prepareInstanceDirs();
	const child = startServer();
	await waitForServer(child);
	return { child, seeded };
}

/** Tear down: stop the server; the instance survives with E2E_KEEP=1. */
function teardown(child) {
	if (child && !child.killed) {
		child.kill("SIGTERM");
	}
	if (process.env.E2E_KEEP !== "1") {
		fs.rmSync(cfg.INSTANCE_DIR, { recursive: true, force: true });
	}
}

module.exports = {
	build,
	teardown,
	resetRateLimits,
	flushContentCache,
	emptyDir,
	instancePath,
	runCli,
	// exported for tests/e2eInstanceCopyBoundary.test.js — the filter fs.cp is
	// handed is the thing that decides what an instance holds, so it is asserted
	// directly rather than through the list it reads.
	keepPath,
};
