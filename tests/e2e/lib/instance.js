/**
 * Isolierter Test-Stack: Repo-Kopie + Seed + php -S.
 *
 * Die Suite schreibt ausschließlich in diese Kopie (.e2e/instance), damit die
 * echte Entwicklungsinstallation mitsamt ihrem Content unberührt bleibt —
 * E2E-Tests löschen und verändern Inhalte, das ist ihr Zweck.
 */

const fs = require("fs");
const path = require("path");
const { spawn, spawnSync } = require("child_process");
const cfg = require("./config");
const { USERS } = require("./users");

/** true, wenn kein Pfad-Segment und kein exakter Relativpfad ausgeschlossen ist. */
function keepPath(relPath) {
	const normalized = relPath.split(path.sep).join("/");
	if (cfg.COPY_EXCLUDE_PATHS.includes(normalized)) {
		return false;
	}
	return normalized.split("/").filter(Boolean).every((s) => !cfg.COPY_EXCLUDES.includes(s));
}

/** Kopiert das Repo in die Instanz (inkl. Content, ohne Abhängigkeiten). */
async function copyRepo() {
	fs.rmSync(cfg.INSTANCE_DIR, { recursive: true, force: true });
	fs.mkdirSync(cfg.INSTANCE_DIR, { recursive: true });
	await fs.promises.cp(cfg.REPO_DIR, cfg.INSTANCE_DIR, {
		recursive: true,
		filter: (src) => keepPath(path.relative(cfg.REPO_DIR, src)),
	});
}

/**
 * Schreibt site/config.php der Instanz über seed.php.
 * Die Rollenliste wird als JSON übergeben — eine Quelle der Wahrheit.
 */
function seedInstance() {
	const usersFile = path.join(cfg.E2E_DIR, "users.json");
	fs.writeFileSync(usersFile, JSON.stringify(USERS));
	const res = spawnSync(cfg.PHP_BIN, [path.join(__dirname, "seed.php"), cfg.INSTANCE_DIR, usersFile], {
		encoding: "utf8",
	});
	if (res.status !== 0) {
		throw new Error(`seed.php fehlgeschlagen: ${res.stderr || res.stdout}`);
	}
	return res.stdout.trim();
}

/** Leert ein Verzeichnis (Rate-Limits, Cache, Logs). */
function emptyDir(dir) {
	fs.mkdirSync(dir, { recursive: true });
	for (const entry of fs.readdirSync(dir)) {
		fs.rmSync(path.join(dir, entry), { recursive: true, force: true });
	}
}

/** Login- und API-Rate-Limits der Instanz zurücksetzen. */
function resetRateLimits() {
	emptyDir(path.join(cfg.INSTANCE_DIR, "core", "cache", "rate_limits"));
}

/** Inhalts-Cache der Instanz leeren. */
function flushContentCache() {
	emptyDir(path.join(cfg.INSTANCE_DIR, ".cache"));
}

/** Instanz-Unterpfad für Tests, die Datei-Nebenwirkungen prüfen. */
function instancePath(...segments) {
	return path.join(cfg.INSTANCE_DIR, ...segments);
}

/**
 * Eine 1×1-SVG als Fixture-Rasterdatei: das Panel rendert Thumbnails über GD,
 * und GD ist in der Testumgebung gerade nicht garantiert — Vektor wird
 * nicht skaliert und der Test hängt nicht an einer fehlenden Extension.
 */
const FIXTURE_SVG =
	'<svg xmlns="http://www.w3.org/2000/svg" width="8" height="8" viewBox="0 0 8 8">' +
	'<rect width="8" height="8" fill="#4f46e5"/></svg>';

/**
 * Verzeichnisse, die eine frische Installation hat, aber das Repo nicht
 * mitbringt (oder deren Inhalt bewusst nicht übernommen wurde), plus eine
 * Fixture-Datei für das Files-Modul.
 */
function prepareInstanceDirs() {
	for (const dir of ["uploads", "media", "content/.thumbs", "content/revisions", "content/trash"]) {
		fs.mkdirSync(instancePath(dir), { recursive: true });
	}
	fs.writeFileSync(instancePath("uploads", cfg.FIXTURE_FILE), FIXTURE_SVG);
	fs.writeFileSync(instancePath("uploads", "e2e-notiz.txt"), "E2E-Testdatei\n");
	fs.writeFileSync(
		instancePath(cfg.PROBE_FILE),
		JSON.stringify({ token: cfg.PROBE_TOKEN, note: "E2E-Instanz-Marker — siehe tests/e2e/lib/config.js" })
	);
}

/** Startet php -S auf der Instanz; Log nach .e2e/php-server.log. */
function startServer() {
	const out = fs.openSync(path.join(cfg.E2E_DIR, "php-server.log"), "w");
	const args = [
		"-d", "display_errors=0",
		"-d", "error_reporting=24575", // E_ALL & ~E_DEPRECATED & ~E_STRICT
		"-S", `127.0.0.1:${cfg.PORT}`,
		"-t", cfg.INSTANCE_DIR,
		"router.php",
	];
	const child = spawn(cfg.PHP_BIN, args, {
		cwd: cfg.INSTANCE_DIR,
		env: { ...process.env, PHP_CLI_SERVER_WORKERS: String(cfg.PHP_WORKERS) },
		stdio: ["ignore", out, out],
	});
	child.on("error", (err) => console.error("[e2e] php -S konnte nicht starten:", err.message));
	return child;
}

/**
 * Wartet, bis die API erreichbar ist UND unsere Instanz ausliefert.
 * Ein fremder Server auf demselben Port (z. B. eine manuell gestartete
 * Instanz) fällt hier auf, statt still gegen falsche Inhalte zu testen.
 */
async function waitForServer(child, timeoutMs = 30000) {
	const deadline = Date.now() + timeoutMs;
	while (Date.now() < deadline) {
		if (child && child.exitCode !== null) {
			throw new Error(`php -S wurde beendet (code ${child.exitCode}) — Log: ${path.join(cfg.E2E_DIR, "php-server.log")}`);
		}
		const probe = await readProbe();
		if (probe === cfg.PROBE_TOKEN) {
			return true;
		}
		if (probe !== null && probe !== cfg.PROBE_TOKEN) {
			throw new Error(`Port ${cfg.PORT} belegt: dort antwortet eine andere Instanz. freier Port oder E2E_PORT setzen`);
		}
		await new Promise((r) => setTimeout(r, 250));
	}
	throw new Error(`Test-Stack unter ${cfg.BASE_URL} nicht bereit — Log: ${path.join(cfg.E2E_DIR, "php-server.log")}`);
}

/** Liest den Instanz-Marker; null, wenn die Route noch nicht antwortet. */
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

/** Kompletter Aufbau: Kopie → Seed → Verzeichnisse → Server → bereit. */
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

/** Abbau: Server stoppen; Instanz bleibt mit E2E_KEEP=1 erhalten. */
function teardown(child) {
	if (child && !child.killed) {
		child.kill("SIGTERM");
	}
	if (process.env.E2E_KEEP !== "1") {
		fs.rmSync(cfg.INSTANCE_DIR, { recursive: true, force: true });
	}
}

module.exports = { build, teardown, resetRateLimits, flushContentCache, emptyDir, instancePath };
