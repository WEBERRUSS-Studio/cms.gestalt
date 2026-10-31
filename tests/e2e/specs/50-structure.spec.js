/**
 * Usage scenario: structure — blueprints, collection wizard, site settings.
 * These modules are admin-only.
 *
 * Contracts: /api/blueprints/show.php takes `collection`; /api/site.php takes
 * flat `title`/`description`/`language`; the wizard posts to
 * /api/collections/create.php.
 */

const fs = require("fs");
const path = require("path");
const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const cfg = require("../lib/config");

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

	test("adding a field keeps the other fields, restoring undoes it", async ({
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

		// Saving a blueprint used to be lossy. The editor posted the schema to
		// collections/update.php, whose hand-rolled writer emitted each field's
		// properties without ever writing the field name line, so the eleven
		// fields collapsed to three and every option map turned into a list. The
		// editor now goes through blueprints/update.php and the shared dumper, so
		// the count grows by exactly one and nothing else changes.
		await panel.goto(page, `#/collections/${TEAM}/blueprint`);
		await page.click("#add-field-btn");
		await expect(page.locator("#field-type-modal")).toBeVisible();
		// The modal's first button is the close "×" — pick a type by its label.
		// The option's textContent starts with newlines, so a text filter is
		// brittle; the type is carried in data-params.
		await page.click(
			'#field-type-modal .field-type-option[data-params=\'{"raw":"text"}\']',
		);

		// Field names are validated as /^[a-zA-Z_][a-zA-Z0-9_]*$/ — panel.unique()
		// separates with hyphens, so they have to become underscores here.
		const name = panel.unique("e2e_feld").replace(/-/g, "_");
		const nameInput = page.locator('input[placeholder="field-name"]').last();
		await expect(nameInput).toBeVisible();
		await nameInput.fill(name);
		// The config panel only reaches the editor state through "Update Field";
		// without it the field keeps the auto-generated name (text, text_1, …).
		await page
			.locator('button[data-action="updateField"]', { hasText: /Update Field/ })
			.click();
		await page.click("#save-blueprint-btn");

		// The saved schema is the contract, not the toast; polling also absorbs
		// the delay of the atomic write behind the endpoint.
		await expect
			.poll(async () => (await api.get(BLUEPRINT_FIELDS)).body.data.fieldCount, {
				timeout: 15000,
				interval: 1000,
			})
			.toBe(fieldCount + 1);

		const after = await api.get(BLUEPRINT_FIELDS);
		expect(
			Object.keys(after.body.data.fields),
			"the new field is there",
		).toContain(name);
		expect(
			after.body.data.fields.status?.type,
			"existing field types survive the save",
		).toBe("select");
		expect(after.body.data.fields.status?.label, "labels survive the save").toBe(
			"Status",
		);
		expect(
			Object.keys(after.body.data.fields.status?.options ?? {}),
			"option maps survive as maps, not as a list",
		).toEqual(["published", "draft"]);
	});

	test("form preview renders the blueprint's fields", async ({ page }) => {
		// Previewing used to throw "(schema.options || []).map is not a
		// function": formSchema hands select and tag options back as the stored
		// {value: label} map while every renderer expected the editor's row list.
		// The options therefore have to show up here, not just the modal.
		await panel.goto(page, `#/collections/${TEAM}/blueprint`);
		await page.click("#preview-blueprint-btn");
		const modal = page.locator("#blueprint-preview-modal");
		await expect(modal).toBeVisible();
		await expect(modal.locator("select#field-status option")).toHaveCount(2);
		await expect(modal).toContainText("Veröffentlicht");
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
		// The settings view is a card layout since E13: switching a tab expands its
		// card and renders into that card's slot. `#settings-tab-content` was the id
		// of the earlier tab panel and no longer exists in panel/js/app.js — the
		// assertion followed the DOM that is actually rendered.
		await panel.goto(page, "#/site");
		await page.click(
			'[data-action="switchSettingsTab"][data-params=\'{"raw":"languages"}\']',
		);

		const slot = page.locator("#settings-slot-languages");
		await expect(slot).toBeVisible({ timeout: 15000 });

		const items = slot.locator(".locale-item");
		await expect(items.first()).toBeVisible();
		expect(
			await items.count(),
			"every configured locale is a row",
		).toBeGreaterThanOrEqual(2);

		// The configured codes come from site/config.php (locale.available_locales).
		for (const code of cfg.LOCALES) {
			await expect(slot.locator(`.locale-item[data-locale="${code}"]`)).toBeVisible();
		}

		// The first locale is the default, and it is the one that cannot be removed.
		await expect(items.first()).toContainText(/default/i);
		await expect(items.first().locator('[data-action="removeLocale"]')).toHaveCount(0);
	});
});

test.describe("Collection settings", () => {
	test("saving the settings keeps everything the collection declares", async ({
		page,
		api,
		sweep,
	}) => {
		// The modal sends title, template and entryTemplate only. The endpoint used
		// to answer by rebuilding _config.yml from the six keys its own code knows,
		// so one click on Save deleted everything the collection declared beyond
		// them. Measured on the shipped news config before the fix: 1513 B became
		// 196 B, the 12-field blueprint (labels, types, option maps, required flags)
		// collapsed into a bare name list, and `softDeletes: true` and
		// `revisions: false` were gone. Losing softDeletes is data loss: the entry
		// deleted afterwards is gone from disk instead of going to the trash, and no
		// later setting can bring it back (C44).
		//
		// The fixture authors its own collection file, because "a project's own
		// _config.yml" is the state under test and no panel dialog produces it.
		const name = "e2e-c44";
		const dir = path.join(cfg.INSTANCE_DIR, "content", "collections", name);
		const file = path.join(dir, "_config.yml");

		await api.del("/api/collections/delete.php", { name });
		sweep.push(async (api) => {
			await api.del("/api/collections/delete.php", { name });
		});
		const created = await api.post("/api/collections/create.php", {
			name,
			title: "E2E C44",
			template: name,
			softDeletes: true,
		});
		expect(created.status, JSON.stringify(created.body)).toBe(201);

		fs.writeFileSync(
			file,
			[
				"name: E2E C44",
				`template: ${name}`,
				"entryTemplate: e2e-c44.php",
				"softDeletes: true",
				"revisions: false",
				// A key core does not know: a consuming project declares its own, and
				// a writer has no right to discard what it does not understand.
				"c44custom: kept",
				"blueprint:",
				"  fields:",
				"    title:",
				"      type: text",
				"      label: Titel",
				"      required: true",
				"    status:",
				"      type: select",
				"      label: Status",
				"      options:",
				"        published: Veröffentlicht",
				"        draft: Entwurf",
				"",
			].join("\n"),
		);

		await panel.goto(page, "#/collections");
		const gear = page.locator(
			`[data-action="showCollectionSettings"][data-params='{"raw":"${name}"}']`,
		);
		await expect(gear).toBeVisible({ timeout: 15000 });
		await gear.click();
		await expect(page.locator("#collection-settings-modal")).toBeVisible();
		// The Save press is the defect's trigger, so the test does what the user
		// does: change nothing and save.
		await page.click('[data-action="saveCollectionSettings"]');
		await panel.waitForToast(page);

		const after = fs.readFileSync(file, "utf8");
		expect(after, "the trash flag survives the settings save").toContain(
			"softDeletes: true",
		);
		expect(after, "a deliberate false stays false").toContain("revisions: false");
		expect(after, "a key core does not know survives").toContain("c44custom: kept");
		expect(after, "the inline blueprint survives").toContain(
			"        published: Veröffentlicht",
		);

		// The consequence, measured on the entry: the delete goes to the trash, so
		// the entry is recoverable (30-entries proves the trash screen shows it).
		const entry = await api.post("/api/entries/create.php", {
			collection: name,
			title: panel.unique("E2E C44 entry"),
			date: "2026-10-31",
			status: "published",
			content: "recoverable",
		});
		expect(entry.status, JSON.stringify(entry.body)).toBe(201);
		const id = entry.body.data.data.id;

		const removed = await api.del("/api/entries/delete.php", {
			collection: name,
			entryId: id,
		});
		expect(removed.status, JSON.stringify(removed.body)).toBe(200);
		expect(
			removed.body.data.trashed,
			"a collection that declares softDeletes still soft-deletes after its settings were saved",
			).toBe(true);
	});
});
