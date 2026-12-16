/**
 * Usage scenario: dashboard as the start view.
 */

const { test, expect } = require("../fixtures");
const fs = require("fs");
const panel = require("../lib/panel");
const { instancePath } = require("../lib/instance");

test.beforeEach(async ({ page }) => {
	await panel.goto(page, "#/dashboard");
});

test.describe("Dashboard", () => {
	test("a revision file with missing keys does not take the dashboard down", async ({
		page,
		sweep,
	}) => {
		// Regression: the activity endpoint interpolated $data['version'] and
		// $data['entrySlug'] without a fallback, so one incomplete revision file
		// turned every dashboard request into a 500 — the panel looked broken
		// until the file was removed by hand.
		const dir = instancePath("content/revisions/e2e_regression/broken-entry");
		fs.mkdirSync(dir, { recursive: true });
		const file = `${dir}/1.json`;
		fs.writeFileSync(
			file,
			JSON.stringify({ changeSummary: "no version, no slug" }),
		);
		sweep.push(async () => fs.rmSync(dir, { recursive: true, force: true }));

		await panel.goto(page, "#/dashboard");
		await expect(page.locator("#content-area")).toContainText(
			/activity|Aktivit/i,
			{
				timeout: 15000,
			},
		);
	});

	test("counters are numbers and link into the modules", async ({ page }) => {
		const cards = page.locator(".stat-card-link");
		await expect(cards).toHaveCount(4);

		const values = await cards.locator(".stat-value").allInnerTexts();
		for (const value of values) {
			expect(value.trim(), "counter value is a number").toMatch(/^\d+$/);
		}

		const hrefs = await cards.evaluateAll((els) =>
			els.map((el) => el.getAttribute("href")),
		);
		expect(hrefs).toEqual(["#/pages", "#/collections", "#/files", "#/trash"]);
	});

	test("activity list shows entries with user and timestamp", async ({
		page,
	}) => {
		const items = page.locator(".activity-item");
		await expect(items.first()).toBeVisible();
		expect(await items.count()).toBeGreaterThan(0);

		const first = items.first();
		await expect(first.locator(".activity-title")).not.toBeEmpty();
		await expect(first.locator(".activity-time")).toContainText(
			/\d{4}-\d{2}-\d{2}/,
		);
		await expect(first.locator(".activity-user")).not.toBeEmpty();
	});

	test("pagination loads the next slice", async ({ page }) => {
		const pager = page.locator(
			".dashboard-pagination [data-action='loadDashboardPage']",
		);
		if ((await pager.count()) < 2) {
			test.skip(true, "activity fits on one page — pagination not exercisable");
		}
		const before = await page.locator(".activity-item").first().innerText();
		await pager.last().click();
		await page.waitForFunction(
			(previous) =>
				(document.querySelector(".activity-item")?.innerText || "") !== previous,
			before,
			{ timeout: 15000 },
		);
		const after = await page.locator(".activity-item").first().innerText();
		expect(after).not.toBe(before);
	});

	test("page title and sidebar marker are set", async ({ page }) => {
		await expect(page.locator("#page-title")).not.toBeEmpty();
		await expect(panel.navLink(page, "pages")).toBeVisible();
	});
});

test.describe("Unknown routes — the no-match state (PANELUI-17)", () => {
	// The audit's shape (UX-FS-12): an unknown hash used to keep the
	// previous view rendered — the loop ended, the method returned, and a
	// deep-link typo looked like a working link. The no-match state names
	// the failure and offers one way home.

	test("an in-SPA unknown hash replaces the view with the not-found state", async ({
		page,
	}) => {
		await panel.navigate(page, "#/nonexistent-zone-xyz");
		const view = page.locator("#route-not-found");
		await expect(view).toBeVisible();
		await expect(view).toContainText("Route not found");
		// The typo is named, so the link can be fixed.
		await expect(view).toContainText("/nonexistent-zone-xyz");
		// The way home is one click.
		await view.getByRole("link", { name: "Back to dashboard" }).click();
		await expect(page.locator("#route-not-found")).toHaveCount(0);
		expect(
			await page.evaluate(() => window.location.hash),
		).toBe("#/dashboard");
	});

	test("a fresh load on an unknown hash shows the not-found state", async ({
		page,
	}) => {
		await panel.goto(page, "#/nonexistent-zone-xyz");
		const view = page.locator("#route-not-found");
		await expect(view).toBeVisible();
		await expect(view).toContainText("/nonexistent-zone-xyz");
	});
});
