/**
 * Playwright configuration of the E2E suite.
 *
 * One worker: cms.gestalt is a flat-file CMS — parallel writes against the
 * same content base (site/config.php, index cache) would be a race condition,
 * not product behaviour. Tests therefore run sequentially against their own
 * instance.
 *
 * Deliberately no retries: a flaky test is a bug, not a convergence problem.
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
		? [
				["github"],
				["dot"],
				["html", { outputFolder: "../.e2e/playwright-report", open: "never" }],
			]
		: [
				["list"],
				["html", { outputFolder: "../.e2e/playwright-report", open: "never" }],
			],

	use: {
		baseURL: cfg.BASE_URL,
		storageState: cfg.stateFor("admin"),
		trace: "retain-on-failure",
		screenshot: "only-on-failure",
		video: "off",
		actionTimeout: 15_000,
		navigationTimeout: 30_000,
		launchOptions: {
			// The container is the suite's only runtime environment; without
			// --no-sandbox Chromium does not start in there without the flag.
			args: ["--no-sandbox", "--disable-dev-shm-usage"],
		},
	},

	projects: [{ name: "panel", use: { ...devices["Desktop Chrome"] } }],
});
