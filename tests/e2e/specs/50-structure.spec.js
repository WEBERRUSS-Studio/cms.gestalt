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

	// Finding (2026-09-16): saving a blueprint is lossy — see the body.
	test.fixme("adding a field raises the field count, restoring it lowers it", async ({
		page,
		api,
		sweep,
	}) => {
		const before = await api.get(BLUEPRINT_FIELDS);
		const original = before.body.data.fields;
		const fieldCount = before.body.data.fieldCount;
		// blueprints/update.php takes the schema as a JSON string under
		// "blueprint" — a bare "fields" param is rejected, which used to leave the
		// added field in _fields.yml and break every later test on this collection.
		sweep.push(async () => {
			const restore = await api.post("/api/blueprints/update.php", {
				collection: TEAM,
				blueprint: JSON.stringify({ fields: original }),
			});
			expect(restore.body.success, JSON.stringify(restore.body)).toBe(true);
		});

		// The editor is seeded with all 11 fields (api/collections/show.php and
		// api/blueprints/show.php agree), but adding one and pressing Save
		// Blueprint leaves 3 in _fields.yml: eight field definitions are dropped.
		// Two defects on this path are already fixed — closeModal() only removed
		// #create-page-modal (the type picker stayed and blocked the editor) and
		// saveBlueprint() reassigned a const (pageerror, save did nothing). The
		// loss itself is in the payload/dumper: YamlParser::dumpFields() skips
		// every field whose config is not an array, which is where this resumes.
		await panel.goto(page, `#/collections/${TEAM}/blueprint`);
		await page.click("#add-field-btn");
		await expect(page.locator("#field-type-modal")).toBeVisible();
		// The modal's first button is the close "×" — pick a type by its label.
		// The option's textContent starts with newlines, so a text filter is
		// brittle; the type is carried in data-params.
		await page.click(
			'#field-type-modal .field-type-option[data-params=\'{"raw":"text"}\']',
		);

		const name = panel.unique("e2e_feld");
		const nameInput = page.locator('input[placeholder="field-name"]').last();
		await expect(nameInput).toBeVisible();
		await nameInput.fill(name);
		await page.click("#save-blueprint-btn");

		// The saved schema is the contract, not the toast; polling also absorbs
		// the delay of the atomic write behind the endpoint.
		await expect
			.poll(async () => (await api.get(BLUEPRINT_FIELDS)).body.data.fieldCount, {
				timeout: 15000,
				interval: 1000,
			})
			.toBeGreaterThan(fieldCount);
	});

	test.fixme("form preview renders the blueprint's fields", async ({ page }) => {
		// Finding: previewing the team blueprint throws
		// "(schema.options || []).map is not a function" — formSchema hands
		// select/tag options back as an object map, the preview expects an array.
		await panel.goto(page, `#/collections/${TEAM}/blueprint`);
		await page.click("#preview-blueprint-btn");
		await expect(page.locator("#blueprint-preview-modal")).toBeVisible();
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
		// create.php normalises the slug: underscores become hyphens.
		const name = panel.unique("e2e-wizard");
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

		// The panel writes site/config.php atomically under a fresh inode, so a
		// worker may serve the previous compiled file for a moment. Poll instead
		// of assuming an instantaneous read back.
		await expect
			.poll(async () => (await api.get("/api/site.php")).body.data.site.title, {
				timeout: 10000,
				interval: 1000,
			})
			.toBe("E2E site title");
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
