/**
 * Usage scenario: the served front door — EDT-09 (issue #522).
 *
 * The audit measured the front door on the served sandbox (OUT-FS-2 +
 * OUT-FS-4): the landing shipped 20 `href="#"` links (empty nav URLs, the
 * template's '#' fallbacks, the CTA defaults) and the chrome linked
 * /demo, which the shipped content tree does not carry. The recorded
 * decision: strip, not wire — the front door ships no links that do
 * nothing. These pins hold the served shape; the audit's own measurement
 * is the red they redden against.
 */

const { test, expect } = require("../fixtures");
const cfg = require("../lib/config");
const { SEED_PAGES } = require("../lib/content");

const chromeUrl = `${cfg.BASE_URL}/${SEED_PAGES[0].slug}`;

/** Anchors whose href is the dead '#' — the shape the strip removes. */
const deadHrefs = (body) => body.match(/<a[^>]+href="#"/g) || [];

/** Anchors pointing at /demo in any locale-prefixed form. */
const demoLinks = (body) => body.match(/<a[^>]+href="[^"]*\/demo[^"]*"/g) || [];

test.describe("The served front door (EDT-09)", () => {
	test("the landing ships no link that does nothing", async ({ page }) => {
		const res = await page.request.get(`${cfg.BASE_URL}/`);
		expect(res.status()).toBe(200);
		const body = await res.text();
		// The wall of dead links is gone…
		expect(deadHrefs(body), body.match(/<a[^>]+href="#"/)?.[0]).toEqual([]);
		// …and the page still renders — the brand anchors it.
		expect(body).toContain("landing-nav-brand");
	});

test("the front door carries the skip link, and the target sits past the nav", async ({
		page,
	}) => {
		// DES-13 (issue #532): the recorded decision scoped the landing in —
		// the front door gets a target + skip link. The served pin proves the
		// bypass is real, not degenerate: the landing's nav sits inside
		// <main> (the FigCraft SOT), so the target rides on the first content
		// section after the nav — the link precedes the nav, the target
		// follows it, and activating the link moves the focus start past the
		// nav like every other page's skip link.
		const res = await page.request.get(`${cfg.BASE_URL}/`);
		expect(res.status()).toBe(200);
		const body = await res.text();

		const skipIdx = body.indexOf('class="skip-to-content"');
		const navIdx = body.indexOf('landing-nav');
		const targetIdx = body.indexOf('id="main-content"');

		expect(skipIdx, "the served front door carries the skip link").toBeGreaterThan(
			-1,
		);
		expect(targetIdx, "the served front door carries the #main-content target").toBeGreaterThan(
			-1,
		);
		expect(body).toContain('href="#main-content" class="skip-to-content"');
		// The order is the bypass: link before the nav, target after it.
		expect(skipIdx, "the skip link precedes the nav — it is the first stop").toBeLessThan(navIdx);
		expect(
			targetIdx,
			"the target sits past the nav — activating the link skips it",
		).toBeGreaterThan(navIdx);
	});

	test("the served head declares the icon, and the icon is served", async ({
		page,
	}) => {
		// DES-14 (issue #536): the recorded decision — icon ships. The
		// declared icon stops the implicit /favicon.ico request the audit
		// measured 404ing on every visit; the file is the shipped logo SVG.
		const res = await page.request.get(`${cfg.BASE_URL}/`);
		expect(res.status()).toBe(200);
		const body = await res.text();

		const m = body.match(
			/<link rel="icon" type="image\/svg\+xml" href="([^"]+)"/,
		);
		expect(m, "the served head declares the icon link").toBeTruthy();

		const iconRes = await page.request.get(new URL(m[1], cfg.BASE_URL).href);
		expect(iconRes.status(), "the icon file is served").toBe(200);
		expect(
			iconRes.headers()["content-type"],
			"the icon serves as SVG",
		).toContain("image/svg+xml");

		// head.php carries it on every page, not just the front door.
		const chrome = await page.request.get(chromeUrl);
		expect(chrome.status()).toBe(200);
		expect(
			await chrome.text(),
			"the chrome page declares the icon too",
		).toContain('rel="icon"');
	
	});

	test("the chrome carries no /demo link; the live nav stays", async ({
		page,
	}) => {
		const res = await page.request.get(chromeUrl);
		expect(res.status()).toBe(200);
		const body = await res.text();
		expect(demoLinks(body), body.match(/<a[^>]+href="[^"]*\/demo[^"]*"/)?.[0]).toEqual(
			[],
		);
		// The strip is not a gutting: the live entries stay.
		expect(body).toContain("/news");
		expect(body).not.toContain("/about");
	});
});
