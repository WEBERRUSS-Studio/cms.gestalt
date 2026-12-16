/**
 * Usage scenario: the served discovery seam — DES-12 (issue #524).
 *
 * The audit measured the split on the served sandbox (OUT-FS-5): the
 * sitemap loc and the de hreflang-alternate said /de; the page's
 * canonical and its own hreflang alternates said /de/. Crawlers
 * string-match — the discovery seam split across two URLs. The recorded
 * decision: normalization at one point (Locale::urlFor, '' → '/'); this
 * pin measures the acceptance on the served site: sitemap loc == page
 * canonical == every hreflang href, both locales.
 */

const { test, expect } = require("../fixtures");
const cfg = require("../lib/config");

/** Regex-escape a literal (the base URL carries dots and a colon). */
const esc = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");

const locOf = (block) => block.match(/<loc>([^<]+)<\/loc>/)?.[1] || "";

const hreflangOf = (html, lang) =>
	html.match(
		new RegExp(`<link rel="alternate" hreflang="${lang}" href="([^"]+)"`),
	)?.[1];

const canonicalOf = (html) =>
	html.match(/<link rel="canonical" href="([^"]+)"/)?.[1];

test.describe("The served discovery seam (DES-12)", () => {
	test("the homepage agreement holds on the served site, both locales", async ({
		page,
	}) => {
		const base = cfg.BASE_URL;

		const sitemapRes = await page.request.get(`${base}/sitemap.xml`);
		expect(sitemapRes.status()).toBe(200);
		const xml = await sitemapRes.text();

		const blocks = xml.match(/<url>.*?<\/url>/gs) || [];
		// The home blocks: one per locale. The de home is the block whose
		// loc is the de root — in either slash form; the agreement under
		// test is which form the two doors carry.
		const enBlock = blocks.find((b) => locOf(b) === `${base}/`);
		const deRootRe = new RegExp(`^${esc(base)}/de/?$`);
		const deBlock = blocks.find((b) => deRootRe.test(locOf(b)));
		expect(enBlock, "the sitemap carries the en home").toBeTruthy();
		expect(deBlock, "the sitemap carries the de home").toBeTruthy();

		// The de home: the sitemap loc == the page canonical == the
		// hreflang, across both doors.
		const deLoc = locOf(deBlock);
		const dePage = await page.request.get(`${base}/de`);
		expect(dePage.status()).toBe(200);
		const deBody = await dePage.text();
		expect(canonicalOf(deBody), "de: canonical == sitemap loc").toBe(deLoc);
		expect(hreflangOf(deBody, "de"), "de: hreflang-de == sitemap loc").toBe(
			deLoc,
		);
		expect(
			deBlock.match(/hreflang="de" href="([^"]+)"/)?.[1],
			"de: the sitemap's own de alternate == its loc",
		).toBe(deLoc);

		// The en home: the same agreement.
		const enPage = await page.request.get(`${base}/`);
		expect(enPage.status()).toBe(200);
		const enBody = await enPage.text();
		expect(canonicalOf(enBody), "en: canonical == sitemap loc").toBe(`${base}/`);
		expect(hreflangOf(enBody, "en"), "en: hreflang-en == sitemap loc").toBe(
			`${base}/`,
		);
		expect(
			enBlock.match(/hreflang="en" href="([^"]+)"/)?.[1],
			"en: the sitemap's own en alternate == its loc",
		).toBe(`${base}/`);

		// The hreflang cluster names the same URLs from both pages.
		expect(
			hreflangOf(enBody, "de"),
			"the en page's de alternate == the de page's canonical",
		).toBe(deLoc);
		expect(
			hreflangOf(deBody, "en"),
			"the de page's en alternate == the en home",
		).toBe(`${base}/`);

		// x-default: both doors point at the default locale's root.
		expect(deBlock.match(/hreflang="x-default" href="([^"]+)"/)?.[1]).toBe(
			`${base}/`,
		);
		expect(hreflangOf(deBody, "x-default")).toBe(`${base}/`);
	});

	test("the served feed title reads the collection's display name (DES-15)", async ({
		page,
	}) => {
		// DES-15 (issue #538): the audit measured the split on the served
		// sandbox (OUT-FS-8) — /news/feed.xml read "News — …" while the
		// collection is named "Journal" (content/collections/news/_config.yml:
		// name: Journal, the nav's own label). Readers saw a different name
		// than the site does.
		const res = await page.request.get(`${cfg.BASE_URL}/news/feed.xml`);
		expect(res.status()).toBe(200);
		const xml = await res.text();

		const m = xml.match(/<feed[^>]*>[\s\S]*?<title>([^<]*)<\/title>/);
		expect(m, "the served feed carries a title").toBeTruthy();
		expect(
			m[1],
			"the feed title reads the collection name, not the slug",
		).toBe("Journal — gestalt E2E");
	});
});
