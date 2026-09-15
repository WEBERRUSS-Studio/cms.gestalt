/**
 * Nutzungszenario: Suche, Darstellung und Bedienung (Theme, Locale, Tastatur,
 * Sidebar, Barrierefreiheit).
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

test.describe("Globale Suche", () => {
	test("Suchbegriff liefert Treffer und verlinkt zum Eintrag", async ({
		page,
	}) => {
		await panel.goto(page, "#/dashboard");
		await page.fill("#global-search", "Werkzeug");
		await expect(page.locator("#search-results")).toBeVisible({ timeout: 15000 });
		const results = page.locator(
			"#search-results a, #search-results .search-result",
		);
		await expect(results.first()).toBeVisible();
		expect(await results.count()).toBeGreaterThan(0);
	});

	test("leere Suche blendet das Ergebnis-Dropdown aus", async ({ page }) => {
		await panel.goto(page, "#/dashboard");
		await page.fill("#global-search", "Werkzeug");
		await expect(page.locator("#search-results")).toBeVisible({ timeout: 15000 });
		await page.fill("#global-search", "");
		await expect(page.locator("#search-results")).toBeHidden();
	});

	test("ohne Treffer bleibt die Ansicht bedienbar", async ({ page }) => {
		await panel.goto(page, "#/dashboard");
		await page.fill("#global-search", "zz-es-gibt-diesen-text-nicht-9f3");
		await expect(page.locator("#content-area")).toBeVisible();
	});
});

test.describe("Darstellung", () => {
	test("Theme-Umschaltung wirkt und bleibt über Reload", async ({ page }) => {
		await panel.goto(page, "#/dashboard");
		const before = await page.getAttribute("html", "data-theme");
		await page.click("#theme-toggle");
		await page.waitForFunction(
			(previous) =>
				document.documentElement.getAttribute("data-theme") !== previous,
			before,
			{ timeout: 10000 },
		);
		const stored = await page.evaluate(() =>
			localStorage.getItem("gestalt-theme"),
		);
		expect(["light", "dark"]).toContain(stored);

		await page.reload();
		await expect(page.locator("html")).toHaveAttribute("data-theme", stored);
	});

	test("Language-Umschalter zeigt die verfügbaren Content-Locales", async ({
		page,
	}) => {
		await panel.goto(page, "#/dashboard");
		await page.click(".locale-switcher-btn");
		const dropdown = page.locator(".locale-switcher-dropdown");
		await expect(dropdown).toBeVisible();
		await expect(dropdown).toContainText(/English|DEUTSCH|Deutsch/i);
	});

	test("Content-Locale wechseln überträgt sich auf die Liste", async ({
		page,
	}) => {
		await panel.goto(page, "#/dashboard");
		await page.click(".locale-switcher-btn");
		const deutsch = page
			.locator(
				".locale-switcher-dropdown [data-locale='de'], .locale-switcher-dropdown li",
				{ hasText: /Deutsch/i },
			)
			.first();
		await expect(deutsch).toBeVisible();
		await deutsch.click();
		await expect(page.locator(".locale-switcher-code")).toHaveText(/de/i, {
			timeout: 15000,
		});
	});
});

test.describe("Bedienung", () => {
	test("Tastenkürzel Ctrl+K fokussiert die Suche", async ({ page }) => {
		await panel.goto(page, "#/dashboard");
		await page.keyboard.press("Control+k");
		await expect(page.locator("#global-search")).toBeFocused();
	});

	test("Escape schließt ein geöffnetes Modal", async ({ page }) => {
		await panel.goto(page, "#/users");
		await page.click('[data-action="showCreateUserModal"]');
		await expect(page.locator("#create-user-modal")).toBeVisible();
		await page.keyboard.press("Escape");
		await expect(page.locator("#create-user-modal")).toBeHidden({
			timeout: 10000,
		});
	});

	test("Sidebar-Navigation wechselt die Route", async ({ page }) => {
		await panel.goto(page, "#/dashboard");
		await panel.navLink(page, "collections").click();
		await expect(page).toHaveURL(/#\/collections/);
		await expect(page.locator('.nav-link[data-route="collections"]')).toHaveClass(
			/active/,
		);
	});

	test("Skip-Link und Seitentitel sind für Assistenztechniken vorhanden", async ({
		page,
	}) => {
		await panel.goto(page, "#/dashboard");
		await expect(page.locator(".skip-link")).toHaveAttribute(
			"href",
			"#content-area",
		);
		await expect(page.locator("#content-area")).toHaveAttribute("tabindex", "-1");
		await expect(page.locator("#page-title")).not.toBeEmpty();
	});

	test("Breadcrumb folgt der Route", async ({ page }) => {
		await panel.goto(page, "#/collections/news");
		await expect(page.locator("#breadcrumbs")).toContainText(/collections/i);
		await expect(page.locator("#breadcrumbs")).toContainText("news");
	});
});
