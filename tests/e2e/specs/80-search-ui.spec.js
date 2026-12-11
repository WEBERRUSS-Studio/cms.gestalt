/**
 * Usage scenario: global search, presentation and operation
 * (theme, content locale, keyboard, sidebar, accessibility).
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const { SEARCH_TERM } = require("../lib/content");

test.describe("Global search", () => {
	test("a term lists results and links to the entry", async ({ page }) => {
		// Search spans collection entries only (Search walks Collection::all(); the
		// input placeholder says "search entries"), so the term has to come from
		// an entry, not from page content.
		await panel.goto(page, "#/dashboard");
		await page.fill("#global-search", SEARCH_TERM);
		await expect(page.locator("#search-results")).toBeVisible({ timeout: 15000 });
		const results = page.locator("#search-results .search-result-item");
		await expect(results.first()).toBeVisible();
		expect(await results.count()).toBeGreaterThan(0);
	});

	test("clearing the term hides the result dropdown", async ({ page }) => {
		await panel.goto(page, "#/dashboard");
		await page.fill("#global-search", SEARCH_TERM);
		await expect(page.locator("#search-results")).toBeVisible({ timeout: 15000 });
		await page.fill("#global-search", "");
		await expect(page.locator("#search-results")).toBeHidden();
	});

	test("a term without hits leaves the view usable", async ({ page }) => {
		await panel.goto(page, "#/dashboard");
		await page.fill("#global-search", "zz-this-text-does-not-exist-9f3");
		await expect(page.locator("#content-area")).toBeVisible();
	});

	test("the endpoint answers the reachable query classes unchanged", async ({ api }) => {
		// ARCH-11 instalment 2 rewrote api/search.php's parse path (the model's
		// Search::fromQuery()/getTerm() replaced the direct QueryParser import).
		// These pins describe the wire: the term class answers with hits, the
		// empty and the filter-only class answer 400. The filter-only 400 is
		// measured behaviour, not invented: QueryParser::parse is either the
		// simple-term branch or the operator branch — a query with filters has
		// an empty term, so the transport-side filter application was never
		// reachable through this endpoint (the 400 fired first).
		const hit = await api.get(`/api/search.php?q=${encodeURIComponent(SEARCH_TERM)}`);
		expect(hit.status).toBe(200);
		expect(hit.body.success, JSON.stringify(hit.body).slice(0, 200)).toBe(true);
		expect(hit.body.data.query).toBe(SEARCH_TERM);
		expect(hit.body.data.total_hits).toBeGreaterThan(0);

		const empty = await api.get("/api/search.php?q=");
		expect(empty.status).toBe(400);
		expect(empty.body.success).toBe(false);

		const filterOnly = await api.get("/api/search.php?q=status%3Dpublished");
		expect(filterOnly.status).toBe(400);
		expect(filterOnly.body.success).toBe(false);
	});
});

test.describe("Presentation", () => {
	test("the theme toggle applies and survives a reload", async ({ page }) => {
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

	test("the locale switcher offers the available content locales", async ({
		page,
	}) => {
		await panel.goto(page, "#/dashboard");
		await page.click(".locale-switcher-btn");
		const dropdown = page.locator(".locale-switcher-dropdown");
		await expect(dropdown).toBeVisible();
		await expect(dropdown.locator('[role="option"]')).toHaveCount(2);
	});

	test("switching the content locale updates the switcher", async ({ page }) => {
		await panel.goto(page, "#/dashboard");
		await page.click(".locale-switcher-btn");
		const deutsch = page
			.locator('.locale-switcher-dropdown [role="option"]', {
				hasText: /Deutsch/i,
			})
			.first();
		await expect(deutsch).toBeVisible();
		await deutsch.click();
		await expect(page.locator(".locale-switcher-code")).toHaveText(/de/i, {
			timeout: 15000,
		});
	});
});

test.describe("Operation", () => {
	test("Ctrl+K focuses the search field", async ({ page }) => {
		await panel.goto(page, "#/dashboard");
		await page.keyboard.press("Control+k");
		await expect(page.locator("#global-search")).toBeFocused();
	});

	test("Escape closes an open modal", async ({ page }) => {
		// Was a fixme with the finding written down: handleEscapeShortcut()
		// removed the LAST node matching ".modal-overlay, .lightbox" — the
		// always-present hidden dialogs — so the visible modal stayed open and
		// a shared dialog was destroyed. Fixed (QUALITY-46 F3/F4): the
		// persistent dialogs are excluded from the removal set and own their
		// Escape via the focus trap; dynamic overlays are still removed.
		await panel.goto(page, "#/users");
		await page.click('[data-action="showCreateUserModal"]');
		await expect(page.locator("#create-user-modal")).toBeVisible();
		await page.keyboard.press("Escape");
		await expect(page.locator("#create-user-modal")).toBeHidden({
			timeout: 10000,
		});
		// The persistent dialogs survive every Escape (the old bug destroyed
		// the last one in DOM order for good).
		await expect(page.locator("#confirm-dialog")).toHaveCount(1);
		await expect(page.locator("#typeconfirm-dialog")).toHaveCount(1);
	});

	test("sidebar navigation switches the route", async ({ page }) => {
		await panel.goto(page, "#/dashboard");
		await panel.navLink(page, "collections").click();
		await expect(page).toHaveURL(/#\/collections/);
		await expect(page.locator('.nav-link[data-route="collections"]')).toHaveClass(
			/active/,
		);
	});

	test("skip link and headings are there for assistive tech", async ({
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

	test("the breadcrumb follows the route", async ({ page }) => {
		await panel.goto(page, "#/collections/news");
		await expect(page.locator("#breadcrumbs")).toContainText(/collections/i);
		await expect(page.locator("#breadcrumbs")).toContainText("news");
	});
});
