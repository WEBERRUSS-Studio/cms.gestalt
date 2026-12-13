/**
 * MGD-05 — managed mode in the panel (Decision 0060).
 *
 * The server refuses structure acts (MGD-03); the panel must not offer what
 * the server refuses, and must explain the read-only state instead of showing
 * an error toast. These specs pin the panel side of the promise for an admin
 * session with the flag on — the flag-off side is the suite's default state
 * (every other spec runs unmanaged).
 *
 * Flag handling: the suite shares ONE instance, so the flag is per-test state
 * — the spec writes/clears the instance's site/managed.php directly (the
 * instancePath precedent, 10-dashboard.spec.js), and afterAll restores the
 * default (flag absent). The seed.php route would seed the flag for the whole
 * suite — every structure spec after it would run managed. ManagedMode reads
 * the flag per request (never cached), so toggling mid-suite is safe.
 */

const fs = require("fs");
const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const { instancePath } = require("../lib/instance");
const { SEED_COLLECTIONS } = require("../lib/content");

const FLAG = instancePath("site/managed.php");
const COLLECTION = SEED_COLLECTIONS[0].name;

test.beforeAll(() => {
	fs.writeFileSync(FLAG, "<?php return true;\n");
});

test.afterAll(() => {
	fs.rmSync(FLAG, { force: true });
});

test.describe("Managed mode (panel)", () => {
	test("the Updates nav item is hidden", async ({ page }) => {
		await panel.goto(page, "#/pages");
		await expect(page.locator("#content-area")).toBeVisible({ timeout: 15000 });
		await expect(page.locator('.nav-link[data-route="updates"]')).toHaveCount(0);
	});

	test("the blueprints overview renders the cards without the create button", async ({
		page,
	}) => {
		await panel.goto(page, "#/blueprints");
		await expect(page.locator(".collection-card").first()).toBeVisible({
			timeout: 15000,
		});
		await expect(page.locator('[data-action="showCreateCollectionModal"]')).toHaveCount(0);
	});

	test("the collections list hides the structure acts", async ({ page }) => {
		await panel.goto(page, "#/collections");
		await expect(page.locator(".collection-card").first()).toBeVisible({
			timeout: 15000,
		});
		await expect(page.locator('[data-action="showCreateCollectionModal"]')).toHaveCount(0);
		await expect(page.locator('[data-action="duplicateCollection"]')).toHaveCount(0);
		await expect(page.locator('[data-action="deleteCollection"]')).toHaveCount(0);
	});

	test("the blueprint page renders read-only with the managed notice", async ({
		page,
	}) => {
		await panel.goto(page, `#/collections/${COLLECTION}/blueprint`);
		const area = page.locator("#content-area");
		// The managed notice explains, and the fields stay visible — asserted
		// structurally: an earlier spec may leave the UI locale switched, and
		// the notice's wording follows it.
		await expect(area.locator(".alert-info")).toBeVisible({ timeout: 15000 });
		await expect(area.locator(".entry-table")).toBeVisible();
		await expect(area).toContainText("title");
		// …and the editor is gone — the notice explains instead of a toast.
		await expect(page.locator("#save-blueprint-btn")).toHaveCount(0);
		await expect(page.locator("#add-field-btn")).toHaveCount(0);
		await expect(page.locator(".blueprint-editor")).toHaveCount(0);
	});

	test("the updates deep link shows the managed state, not a dead end", async ({
		page,
	}) => {
		await panel.goto(page, "#/updates");
		const area = page.locator("#content-area");
		// The managed state renders with a way back — structural, not wording
		// (the locale may be switched by an earlier spec), and the dashboard
		// never renders: no check runs, no action appears.
		await expect(area.locator('a[href="#/"]')).toBeVisible({ timeout: 15000 });
		await expect(page.locator("#update-status")).toHaveCount(0);
		await expect(page.locator('[data-action="downloadUpdate"]')).toHaveCount(0);
	});
});