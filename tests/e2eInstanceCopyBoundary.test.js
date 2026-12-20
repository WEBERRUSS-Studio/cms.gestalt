/**
 * The E2E instance copy carries its own exclusion list — it is a different
 * boundary from the public one (testable is not the same as public), and that
 * is deliberate. What is not deliberate is drifting silently.
 *
 * Why this test exists: tests/e2e/lib/instance.js copies the whole repository
 * into INSTANCE_DIR with `keepPath`, which excludes a path when ANY of its
 * segments is named in COPY_EXCLUDES. The retired publication helper attached the
 * published branch as a generated worktree at ./github — 432 files, a second
 * complete copy of the application (measured 2026-12-07). `github` was in no
 * exclusion list, so every test instance carried that duplicate: slower
 * builds, and a stale second app tree inside the instance the instance is
 * supposed to be the only of.
 *
 * The list is also the answer to a question the public boundary cannot answer:
 * a generated folder is never test content, whether or not it is public.
 */
const cfg = require("./e2e/lib/config");

/**
 * Areas that are generated, host state, or dependencies — never instance
 * content, whatever the public boundary decides about them.
 */
const MUST_NOT_BE_COPIED = [
	".git", // the repository itself
	"github", // the generated published mirror (the retired publication helper)
	"vendor", // composer install
	"node_modules", // npm ci
	".cache", // runtime cache
	".logs", // app logs
	".backups", // backups
];

describe("the E2E instance copy refuses generated and host areas", () => {
	test.each(MUST_NOT_BE_COPIED)("COPY_EXCLUDES names %s", (area) => {
		expect(cfg.COPY_EXCLUDES).toContain(area);
	});

	test("the copy really leaves ./github out of the instance", () => {
		// keepPath is the filter fs.cp is handed; assert its decision for the
		// shape that measured 432 files today, not for the list alone.
		const keepPath = require("./e2e/lib/instance").keepPath;
		expect(keepPath("github")).toBe(false);
		expect(keepPath("github/index.php")).toBe(false);
		expect(keepPath("github/panel/index.php")).toBe(false);
		// and the copy still takes the real application
		expect(keepPath("core/application.php")).toBe(true);
		expect(keepPath("site/templates")).toBe(true);
	});
});
