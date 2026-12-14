/**
 * Shared fixtures of the E2E suite.
 *
 * - `page`  : already signed in as admin through storageState
 *             (playwright.config). Other roles: openAs(browser, role).
 * - `probe` : collects console errors and uncaught exceptions — automatic for
 *             `page`, and attach() adds further pages/contexts. Any test that
 *             ends with entries fails (Iron Loop: console errors are errors).
 *             Errors a negative test provokes on purpose are declared through
 *             allow(/pattern/); network and resource errors are always ignored.
 * - `api`   : CSRF-aware API helpers on the config's `request` fixture, i.e.
 *             already carrying the admin session.
 * - `sweep` : list of clean-up functions run in reverse order after the test
 *             (flat-file content must not pile up garbage).
 *
 * Rate limits of the instance are reset before every test so the login
 * throttle (5 attempts / 5 minutes per IP) never becomes a test artifact.
 */

const base = require("@playwright/test");
const { expect } = base;
const { withToken } = require("./lib/api");
const { resetRateLimits } = require("./lib/instance");

/** Resource and network errors are not a panel bug. */
const IGNORED_CONSOLE = [/Failed to load resource/i, /net::ERR_/i];

const test = base.test.extend({
	probe: [
		async ({ page }, use, testInfo) => {
			const problems = [];
			const allowed = [];
			const record = (text) => {
				if (!allowed.some((re) => re.test(text))) {
					problems.push(text);
				}
			};
			// The config's `trace` option reaches the fixture's own contexts
			// only. Tests that build their own context through browser.newContext()
			// (the auth specs' anonymous pages) had no trace at all — their failed
			// runs produced no artifact to diagnose with (issue #395). Every page
			// handed to attach() gets its context traced from now on; on a failed
			// test the traces land in the output dir, which CI uploads.
			const started = new Map();
			let traceSeq = 0;
			const attach = (target) => {
				const ctx = target.context ? target.context() : null;
				if (ctx && ctx !== page.context() && !started.has(ctx)) {
					started.set(
						ctx,
						ctx.tracing
							.start({ screenshots: true, snapshots: true })
							.then(() => true)
							.catch(() => false),
					);
				}
				target.on("console", (msg) => {
					if (msg.type() !== "error") {
						return;
					}
					if (!IGNORED_CONSOLE.some((re) => re.test(msg.text()))) {
						record(`console.error: ${msg.text()}`);
					}
				});
				target.on("pageerror", (err) => record(`pageerror: ${err.message}`));
				return target;
			};
			attach(page);
			await use({ problems, attach, allow: (re) => allowed.push(re) });
			const failed = testInfo.status !== testInfo.expectedStatus;
			for (const [ctx, start] of started) {
				// A context whose start() never landed has no trace to stop —
				// calling stop() on it would throw into the report.
				if (!(await start)) {
					continue;
				}
				try {
					if (failed) {
						traceSeq += 1;
						const file = testInfo.outputPath(`trace-${traceSeq}.zip`);
						await ctx.tracing.stop({ path: file });
						await testInfo.attach(`trace-${traceSeq}`, {
							path: file,
							contentType: "application/zip",
						});
					} else {
						await ctx.tracing.stop();
					}
				} catch {
					// A context the test already closed carries no trace to save.
				}
			}
			expect(
				problems,
				`unexpected console errors/exceptions:\n  ${problems.join("\n  ")}`,
			).toEqual([]);
		},
		{ auto: true },
	],

	/**
	 * API access built on the built-in `request` fixture — that one inherits the
	 * config's baseURL and storageState, so it is already signed in as admin.
	 */
	api: async ({ request }, use) => {
		await use(withToken(request));
	},

	/**
	 * Clean-up tasks: a test pushes functions in, they receive the `api` helper
	 * and run in reverse order after the test.
	 */
	sweep: async ({ api }, use) => {
		const tasks = [];
		await use(tasks);
		for (const task of tasks.reverse()) {
			await task(api).catch(() => null);
		}
	},
});

test.beforeEach(async () => {
	resetRateLimits();
});

// A page that is still finishing its boot when a test ends keeps sending
// requests; those land in the next test and can trip the limiter there. Reset
// again on the way out so request volume never leaks across tests.
test.afterEach(async () => {
	resetRateLimits();
});

module.exports = { test, expect, base };
