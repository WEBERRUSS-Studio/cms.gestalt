/**
 * Usage scenario: security in day-to-day panel work.
 *
 * Not a pentest: these are the boundaries the product has to hold against
 * ordinary editorial input — output escaping, CSRF single use, path
 * validation, security headers, session identity and rate limits.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const cfg = require("../lib/config");

const XSS_MARKER = "e2eXssExecuted";

/** A title with markup traps, the kind editorial text can produce. */
const XSS_TITLE = `<img src=x onerror="window.${XSS_MARKER}=1">${XSS_MARKER}`;

/** Entries are created with flat field names (collection, title, status). */
async function createEntry(api, fields) {
	return api.post("/api/entries/create.php", { collection: "news", ...fields });
}

test.describe("Output escaping", () => {
	test("markup inside a title is never executed", async ({
		page,
		api,
		sweep,
	}) => {
		const created = await createEntry(api, { title: XSS_TITLE, status: "draft" });
		expect(created.status, JSON.stringify(created.body)).toBeLessThan(400);

		const list = await api.get("/api/entries/index.php?collection=news");
		const entry = list.body.data.entries.find((e) =>
			(e.title || "").includes(XSS_MARKER),
		);
		expect(entry, "entry with the markup title exists").toBeTruthy();
		sweep.push(async () => {
			await api.post("/api/entries/delete.php", {
				collection: "news",
				_entryId: entry.id,
			});
		});

		await panel.goto(page, "#/collections/news");
		const row = page.locator("#content-area tbody tr", { hasText: XSS_MARKER });
		await expect(row).toBeVisible({ timeout: 15000 });
		await expect(row.locator("img")).toHaveCount(0);

		const executed = await page.evaluate(
			(marker) => window[marker] === 1,
			XSS_MARKER,
		);
		expect(executed, "onerror did not run").toBe(false);
	});

	test("the frontend escapes the same title", async ({ page, api, sweep }) => {
		const created = await createEntry(api, {
			title: XSS_TITLE,
			status: "published",
		});
		expect(created.status).toBeLessThan(400);
		const list = await api.get("/api/entries/index.php?collection=news");
		const entry = list.body.data.entries.find((e) =>
			(e.title || "").includes(XSS_MARKER),
		);
		sweep.push(async () => {
			await api.post("/api/entries/delete.php", {
				collection: "news",
				_entryId: entry.id,
			});
		});

		const site = await page.request.get(`${cfg.BASE_URL}/news/${entry.slug}`);
		expect(site.status()).toBeLessThan(500);
		expect(await site.text()).not.toContain(`onerror="window.${XSS_MARKER}`);
	});
});

test.describe("Request boundaries", () => {
	test("a CSRF token is single use: reusing it fails", async ({ api }) => {
		const token = await api.token();
		const payload = { collection: "news", entryId: "does-not-exist", fields: {} };
		const first = await api.post("/api/entries/update.php", payload, { token });
		const second = await api.post("/api/entries/update.php", payload, { token });
		expect(first.status, JSON.stringify(first.body)).toBeLessThan(500);
		expect(second.status, "reuse is refused").toBe(419);
	});

	test("path traversal in file parameters is held", async ({ api }) => {
		for (const probe of [
			"../../site/config.php",
			"..%2F..%2Fsite%2Fconfig.php",
			"/etc/passwd",
		]) {
			const res = await api.get(
				`/api/files/index.php?folder=${encodeURIComponent(probe)}`,
			);
			expect(res.status, probe).toBeLessThan(500);
			const body = JSON.stringify(res.body);
			expect(body, probe).not.toMatch(/\$argon2id\$/);
			expect(body, probe).not.toMatch(/root:x:0:0/);
		}
	});

	test("security headers are on the panel response", async ({ page }) => {
		const res = await page.request.get(cfg.PANEL_URL);
		const headers = res.headers();
		expect(headers["content-security-policy"]).toBeTruthy();
		expect(headers["content-security-policy"]).toMatch(/nonce-|strict-dynamic/);
		expect(
			["deny", "sameorigin"].some((v) =>
				(headers["x-frame-options"] || "").toLowerCase().includes(v),
			),
		).toBe(true);
		expect(headers["x-content-type-options"]).toMatch(/nosniff/i);
	});

	test("the CSP learns frame-src and admits the declared embed origins", async ({
		page,
	}) => {
		// SEC-12 / Decision 0089: the policy builder's third argument is the
		// wiring — security() aggregates the activated design packages'
		// embed_hosts and the emitted header carries them. The unit pins
		// (CspPolicyTest) hold the builder and the aggregation; this pin holds
		// the wire: the header an actual response carries.
		const res = await page.request.get(`${cfg.BASE_URL}/`);
		const csp = res.headers()["content-security-policy"] || "";
		expect(csp).toMatch(/frame-src/);
		expect(csp).toMatch(/frame-src[^;]*www\.youtube-nocookie\.com/);
		expect(csp).toMatch(/frame-src[^;]*player\.vimeo\.com/);
	});

	test("logging in rotates the session id (no fixation)", async ({
		browser,
	}) => {
		const { context, page } = await panel.openLoggedOut(browser);
		const before = (await context.cookies())
			.map((c) => `${c.name}=${c.value}`)
			.join(";");
		await panel.login(page, "autor");
		await panel.waitForApp(page);
		const after = (await context.cookies())
			.map((c) => `${c.name}=${c.value}`)
			.join(";");
		expect(after).not.toBe(before);
		await context.close();
	});

	test("password hashes never leave the API", async ({ api }) => {
		const list = await api.get("/api/users/index.php");
		expect(list.status).toBe(200);
		expect(JSON.stringify(list.body)).not.toMatch(/\$argon2id\$|\$2y\$/);
	});

	test("the per-endpoint read limit kicks in (100 requests / minute)", async ({
		api,
	}) => {
		let blocked = 0;
		for (let i = 0; i < 105; i += 1) {
			const res = await api.get("/api/locales/index.php");
			if (res.status === 429) {
				blocked += 1;
			}
		}
		expect(
			blocked,
			"the rate limiter refused at least one request",
		).toBeGreaterThan(0);
	});
});
