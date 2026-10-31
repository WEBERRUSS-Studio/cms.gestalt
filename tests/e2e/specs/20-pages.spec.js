/**
 * Usage scenario: pages — open the editor, create, edit, translate, delete.
 *
 * Contract worth knowing: the panel prefixes delete payloads with an underscore
 * (pages/delete.php reads `_slug`, files/delete.php reads `_filename`), while
 * create/update take plain field names.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const cfg = require("../lib/config");
const { SEED_PAGES } = require("../lib/content");

/**
 * The page the editor tests work on. It comes from the seed, not from the
 * engine's demo skeleton: a project checkout carries its own pages (measured:
 * the weberruss.studio instance has 01.home/02.services/03.studio/04.live and
 * no `about`, so this spec failed there for a reason that was not the panel's).
 */
const BASE_PAGE = SEED_PAGES[0].slug;

test.describe("Pages", () => {
	test("the pages overview lists the site's pages", async ({ page }) => {
		// #/pages used to render an informational alert: of all the routes the
		// panel registers it was the only one without a real handler, even though
		// store.loadPages() had the data. It is a table now, so assert rows.
		await panel.goto(page, "#/pages");
		const list = page.locator("#content-area tbody tr");
		await expect(list.first()).toBeVisible();
		// The seeded pages are the only pages the suite can count on — how many
		// pages a project ships is the project's own decision.
		expect(
			await list.count(),
			"every seeded page is a row",
		).toBeGreaterThanOrEqual(SEED_PAGES.length);

		// Each seeded page is a row and opens its own editor.
		for (const seeded of SEED_PAGES) {
			await expect(
				page.locator(`#content-area a[href="#/pages/${seeded.slug}"]`),
				`seeded page ${seeded.slug} is listed`,
			).toBeVisible();
		}

		await page.locator(`#content-area a[href="#/pages/${BASE_PAGE}"]`).click();
		await expect(page.locator("#field-title")).toBeVisible();
	});

	test("page editor opens with the page's own fields", async ({ page }) => {
		await panel.goto(page, `#/pages/${BASE_PAGE}`);
		await expect(page.locator("#field-title")).toBeVisible();
		await expect(page.locator("#save-page-btn")).toBeVisible();
		expect((await page.inputValue("#field-title")).trim()).not.toBe("");
	});

	test("create page, edit it, verify through the API", async ({
		page,
		api,
		sweep,
	}) => {
		const slug = panel.unique("e2e-seite");
		const created = await api.post("/api/pages/create.php", {
			slug,
			title: `E2E page ${slug}`,
			template: "default",
		});
		expect(created.status, JSON.stringify(created.body)).toBeLessThan(400);
		sweep.push(async () => {
			await api.del("/api/pages/delete.php", { _slug: slug });
		});

		await panel.goto(page, `#/pages/${slug}`);
		await page.fill("#field-title", "E2E page renamed");
		await page.click("#save-page-btn");
		await panel.waitForToast(page);

		const show = await api.get(`/api/pages/show.php?slug=${slug}`);
		expect(show.body.data.content.title ?? show.body.data.title).toBe(
			"E2E page renamed",
		);
	});

	test("deleting a page removes it from the list", async ({ api }) => {
		const slug = panel.unique("e2e-zu-löschen");
		expect(
			(
				await api.post("/api/pages/create.php", {
					slug,
					title: "Löschen",
					template: "default",
				})
			).status,
		).toBeLessThan(400);

		const deleted = await api.del("/api/pages/delete.php", { _slug: slug });
		expect(deleted.body.success, JSON.stringify(deleted.body)).toBe(true);

		const list = await api.get("/api/pages/index.php");
		expect(list.body.data.pages.map((p) => p.slug)).not.toContain(slug);
	});

	test("traversal in the slug cannot leave content/", async ({ api, sweep }) => {
		const traversalSlug = "../../escaped-outside";
		const res = await api.post("/api/pages/create.php", {
			slug: traversalSlug,
			title: "Traversal",
			template: "default",
		});
		sweep.push(async () => {
			await api.del("/api/pages/delete.php", { _slug: traversalSlug });
		});

		// Expected: rejected, or normalised to a slug inside content/ — but
		// never a path that escapes it.
		const list = await api.get("/api/pages/index.php");
		const slugs = (list.body.data?.pages || []).map((entry) => entry.slug);
		for (const slug of slugs) {
			expect(slug).not.toContain("..");
			expect(slug).not.toContain("/");
		}
		expect(res.status, JSON.stringify(res.body)).toBeLessThan(500);
	});

	test("translation overview lists both locales of the stock", async ({
		page,
	}) => {
		await panel.goto(page, "#/pages/translations");
		await expect(page.locator("#content-area table")).toBeVisible();
		const header = await page.locator("#content-area thead").innerText();
		expect(header).toMatch(/English/i);
		expect(header).toMatch(/Deutsch/i);
	});

	test("create the missing translation of a page", async ({ api, sweep }) => {
		const slug = panel.unique("e2e-uebersetzt");
		expect(
			(
				await api.post("/api/pages/create.php", {
					slug,
					title: "English only",
					template: "default",
				})
			).status,
		).toBeLessThan(400);
		sweep.push(async () => {
			await api.del("/api/pages/delete.php", { _slug: slug });
		});

		const translated = await api.post("/api/pages/translate.php", {
			pageSlug: slug,
			targetLocale: "de",
		});
		expect(translated.body.success, JSON.stringify(translated.body)).toBe(true);

		const de = await api.get(`/api/pages/show.php?slug=${slug}&locale=de`);
		expect(de.body.success).toBe(true);
		expect(de.body.data.locale ?? "de").toBe("de");
	});

	test("unsaved edits do not reach the stored page", async ({ page, api }) => {
		const slug = panel.unique("e2e-dirty");
		await api.post("/api/pages/create.php", {
			slug,
			title: "Sauber",
			template: "default",
		});
		await panel.goto(page, `#/pages/${slug}`);
		await page.fill("#field-title", "ungsverlauf");
		await page.reload({ waitUntil: "domcontentloaded" });
		await panel.waitReady(page);
		await expect(page.locator("#field-title")).not.toHaveValue("ungsverlauf");

		const show = await api.get(`/api/pages/show.php?slug=${slug}`);
		expect(show.body.data.content.title ?? show.body.data.title).toBe("Sauber");
		await api.del("/api/pages/delete.php", { _slug: slug });
	});

	test("the frontend renders the page route of a seeded page", async ({ page }) => {
		const res = await page.request.get(`${cfg.BASE_URL}/${BASE_PAGE}`);
		expect(res.status()).toBe(200);
		expect(await res.text()).toContain("<");
	});
});
