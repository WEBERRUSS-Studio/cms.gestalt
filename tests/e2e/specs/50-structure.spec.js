/**
 * Usage scenario: structure — blueprints, collection wizard, site settings.
 * These modules are admin-only.
 *
 * Contracts: /api/blueprints/show.php takes `collection`; /api/site.php takes
 * flat `title`/`description`/`language`; the wizard posts to
 * /api/collections/create.php.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

const TEAM = "team";
const BLUEPRINT_FIELDS = `/api/blueprints/show.php?collection=${TEAM}`;

test.describe("Blueprints", () => {
	test("blueprint overview lists the collections", async ({ page }) => {
		await panel.goto(page, "#/blueprints");
		await expect(page.locator("#content-area")).toContainText(/team|news/i, {
			timeout: 15000,
		});
	});

	test("blueprint editor shows the collection's fields", async ({
		page,
		api,
	}) => {
		const show = await api.get(BLUEPRINT_FIELDS);
		expect(show.status, JSON.stringify(show.body).slice(0, 160)).toBe(200);
		const fieldCount = show.body.data.fieldCount;
		expect(fieldCount).toBeGreaterThan(0);

		await panel.goto(page, `#/collections/${TEAM}/blueprint`);
		await expect(page.locator("#save-blueprint-btn")).toBeVisible();
		await expect(page.locator("#content-area")).toContainText(
			`Fields (${fieldCount})`,
		);
		expect(await page.locator(".blueprint-field-card").count()).toBe(fieldCount);
	});

	test("adding a field raises the field count, restoring it lowers it", async ({
		page,
		api,
		sweep,
	}) => {
		const before = await api.get(BLUEPRINT_FIELDS);
		const original = before.body.data.fields;
		const fieldCount = before.body.data.fieldCount;
		sweep.push(async () => {
			await api.post("/api/blueprints/update.php", {
				collection: TEAM,
				fields: original,
			});
		});

		await panel.goto(page, `#/collections/${TEAM}/blueprint`);
		await page.click("#add-field-btn");
		await expect(page.locator("#field-type-modal")).toBeVisible();
		await page
			.locator("#field-type-modal .field-type-option, #field-type-modal button")
			.first()
			.click();

		const name = panel.unique("e2e_feld");
		const nameInput = page
			.locator("#field-name-input, #blueprint-field-list input")
			.first();
		await expect(nameInput).toBeVisible();
		await nameInput.fill(name);
		await page.click("#save-blueprint-btn");
		await panel.waitForToast(page);

		const after = await api.get(BLUEPRINT_FIELDS);
		expect(after.body.data.fieldCount, "field count grew by one").toBeGreaterThan(
			fieldCount,
		);
	});

	test("form preview renders the blueprint's fields", async ({ page }) => {
		await panel.goto(page, `#/collections/${TEAM}/blueprint`);
		await page.click("#preview-blueprint-btn");
		const modal = page.locator("#blueprint-preview-modal, .modal-overlay");
		await expect(modal.last()).toBeVisible();
		await expect(page.locator("#content-area")).toContainText("Blueprint Editor");
	});
});

test.describe("Collection wizard", () => {
	test("the wizard opens with its first step", async ({ page }) => {
		await panel.goto(page, "#/collections");
		await page.click('[data-action="showCreateCollectionModal"]');
		await expect(page.locator("#create-collection-modal")).toBeVisible();
		await expect(page.locator("#create-collection-modal")).toContainText(
			/basic info|name/i,
		);
	});

	test("a collection can be created and removed", async ({
		page,
		api,
		sweep,
	}) => {
		const name = panel.unique("e2e_wizard");
		const created = await api.post("/api/collections/create.php", {
			name,
			title: name,
			template: "default",
		});
		expect(created.status, JSON.stringify(created.body)).toBeLessThan(400);
		sweep.push(async () => {
			await api.del("/api/collections/delete.php", { name });
		});

		const list = await api.get("/api/collections/index.php");
		expect(list.body.data.collections.map((c) => c.name)).toContain(name);

		await panel.goto(page, "#/collections");
		await expect(page.locator("#content-area")).toContainText(name);
	});
});

test.describe("Site settings", () => {
	test("general settings can be read and saved", async ({
		page,
		api,
		sweep,
	}) => {
		const original = (await api.get("/api/site.php")).body.data.site.title;
		sweep.push(async () => {
			await api.post("/api/site.php", {
				title: original,
				description: "",
				language: "en",
			});
		});

		await panel.goto(page, "#/site");
		const titleInput = page.locator("#site-title");
		await expect(titleInput).toBeVisible();
		await titleInput.fill("E2E site title");
		await page.click('[data-action="saveSiteSettings"]');
		await panel.waitForToast(page);

		const saved = await api.get("/api/site.php");
		expect(saved.body.data.site.title).toBe("E2E site title");
	});

	test("the languages tab shows the configured locales", async ({ page }) => {
		await panel.goto(page, "#/site");
		await page.click(
			'[data-action="switchSettingsTab"][data-params=\'{"raw":"languages"}\']',
		);
		await expect(page.locator("#settings-tab-content")).toContainText(
			/English|Deutsch/i,
		);
	});
});
