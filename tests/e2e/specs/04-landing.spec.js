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

	test("the chrome carries no /demo link; the live nav stays", async ({
		page,
	}) => {
		const res = await page.request.get(`${cfg.BASE_URL}/about`);
		expect(res.status()).toBe(200);
		const body = await res.text();
		expect(demoLinks(body), body.match(/<a[^>]+href="[^"]*\/demo[^"]*"/)?.[0]).toEqual(
			[],
		);
		// The strip is not a gutting: the live entries stay.
		expect(body).toContain("/news");
		expect(body).toContain("/about");
	});
});
