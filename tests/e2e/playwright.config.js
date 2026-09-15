/**
 * Playwright-Konfiguration der E2E-Suite.
 *
 * Ein Worker: cms.gestalt ist ein Flat-File-CMS — parallele Schreibzugriffe
 * auf dieselbe Content-Basis (site/config.php, Index-Cache) wären eine
 * Rennen-Situation, kein Produktverhalten. Tests fahren deshalb sequenziell
 * gegen eine eigene Instanz.
 *
 * Bewusst keine retries: ein rotender Test ist ein Bug, kein Konvergenz-
 * problem. verbose-Listing statt HTML-Report, damit CI und Konsole gleich sind.
 */

const { defineConfig, devices } = require("@playwright/test");
const cfg = require("./lib/config");

module.exports = defineConfig({
	testDir: "./specs",
	globalSetup: "./global-setup.js",
	globalTeardown: "./global-teardown.js",
	fullyParallel: false,
	workers: Number(process.env.E2E_WORKERS || 1),
	retries: 0,
	timeout: 60_000,
	expect: { timeout: 10_000 },
	outputDir: process.env.E2E_OUTPUT_DIR || "./.e2e-artifacts",

	reporter: process.env.CI
		? [["github"], ["dot"]]
		: [["list"], ["html", { outputFolder: "../.e2e/playwright-report", open: "never" }]],

	use: {
		baseURL: cfg.BASE_URL,
		storageState: cfg.stateFor("admin"),
		trace: "retain-on-failure",
		screenshot: "only-on-failure",
		video: "off",
		actionTimeout: 15_000,
		navigationTimeout: 30_000,
		launchOptions: {
			// Der Container ist die einzige Laufzeitumgebung der Suite; ohne
			// --no-sandbox startet Chromium dort nicht.
			args: ["--no-sandbox", "--disable-dev-shm-usage"],
		},
	},

	projects: [{ name: "panel", use: { ...devices["Desktop Chrome"] } }],
});
