/**
 * E2E-Konfiguration — Pfade, Port, Basis-URL des isolierten Test-Stacks.
 *
 * Alles über E2E_*-Umgebungsvariablen überschreibbar, damit die Suite
 * parallel zu einer laufenden Entwicklungsumgebung existieren kann.
 */

const path = require("path");
const os = require("os");

/** Root des Repos (tests/e2e/lib → zwei Ebenen hoch). */
const REPO_DIR = path.resolve(__dirname, "..", "..", "..");

/** Arbeitsverzeichnis aller E2E-Artefakte (gitignored). */
const E2E_DIR = process.env.E2E_DIR || path.join(REPO_DIR, ".e2e");

/**
 * Kopie des Repos, gegen die getestet wird — niemals das echte Checkout.
 * Sie liegt außerhalb des Repos, weil fs.cp nicht in ein Unterverzeichnis
 * der eigenen Quelle kopieren darf. Mit E2E_INSTANCE_DIR verschiebbar.
 */
const INSTANCE_DIR =
	process.env.E2E_INSTANCE_DIR || path.join(os.tmpdir(), "cms-gestalt-e2e", "instance");

/** Ablage der storageState-Dateien (eine pro Rolle). */
const STATE_DIR = path.join(E2E_DIR, "states");

/** storageState-Datei einer Rolle. */
const stateFor = (role) => path.join(STATE_DIR, `${role}.json`);

/** PID-Datei des php -S Servers (für den Teardown nach einem Absturz). */
const pidFile = path.join(E2E_DIR, "php-server.pid");

/** Port des php -S Testserver. */
const PORT = Number(process.env.E2E_PORT || 8123);

/** Basis-URL des Teststacks. */
const BASE_URL = process.env.E2E_BASE_URL || `http://127.0.0.1:${PORT}`;

/** Panel-URL innerhalb des Teststacks. */
const PANEL_URL = `${BASE_URL}/panel/`;

/** PHP-Binary und Worker-Anzahl des built-in Servers. */
const PHP_BIN = process.env.E2E_PHP || "php";
const PHP_WORKERS = Number(process.env.E2E_PHP_WORKERS || 4);

/** Verzeichnisse, die nicht in die Instanz-Kopie übernommen werden. */
const COPY_EXCLUDES = [
	".git",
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
 * Einzelne Relativpfade, die nie mitwandern:
 * - content/api_tokens.json: echte Token eines anderenBetriebssystems,
 *   für eine Frischinstallation falsch und vom Testleserrecht ausgeschlossen.
 * - site/config.php: wird von seed.php neu geschrieben.
 */
const COPY_EXCLUDE_PATHS = ["content/api_tokens.json", "site/config.php", "e2e-probe.json"];

/** Name der Fixture-Datei im Upload-Verzeichnis der Instanz. */
const FIXTURE_FILE = "e2e-faechchen.svg";

/**
 * Identitäts-Marker der Instanz: der Readiness-Check prüft nicht nur "Port
 * antwortet", sondern dass er UNSERE frisch erzeugte Instanz erwischt — ein
 * fremder Server auf demselben Port würde sonst gegen falsche Inhalte testen.
 */
const PROBE_FILE = "e2e-probe.json";
const PROBE_TOKEN = process.env.E2E_PROBE_TOKEN || require("crypto").randomUUID();

module.exports = {
	REPO_DIR,
	E2E_DIR,
	INSTANCE_DIR,
	STATE_DIR,
	stateFor,
	pidFile,
	FIXTURE_FILE,
	PORT,
	BASE_URL,
	PANEL_URL,
	PHP_BIN,
	PHP_WORKERS,
	COPY_EXCLUDES,
	COPY_EXCLUDE_PATHS,
	PROBE_FILE,
	PROBE_TOKEN,
};
