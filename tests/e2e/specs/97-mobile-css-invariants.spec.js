/**
 * Mobile-width CSS invariants — QUALITY-44's net.
 *
 * The row removes !importants from the ≤768px/≤480px blocks where the
 * specificity math proves the declaration wins without the flag (ops row
 * QUALITY-44, subtask 5). The E2E suite this joins runs on Desktop Chrome
 * only — a desktop viewport never enters those media blocks, so the suite's
 * own net could not see a mobile regression. This spec is that net: every
 * pin is a RESOLVED computed style at 375×667 (both media blocks active),
 * measured on the tree before the removals and re-measured after — the
 * removals must leave every one of them unchanged, and the spec stays in the
 * suite as the standing net for the mobile cascade the design leg will
 * restructure.
 *
 * What is deliberately NOT pinned here, and why (the record travels in the
 * PR):
 *   - .lightbox-details / .lightbox-image-container (5879, 5880, 6002): the
 *     lightbox is built on demand and needs an image file in the files view;
 *     their removals rest on the specificity math in the PR (every competitor
 *     is equal-or-lower specificity and earlier in source).
 *   - .editor-preview (5810, 5811) and .confirm-modal-actions (6012): dead
 *     selectors — no template in the tree renders those classes (the confirm
 *     dialog renders .confirm-actions). A declaration on a selector that
 *     matches nothing wins over nothing; the PR records the finding.
 *   - .translation-missing (9419): needs a translations screen with missing
 *     keys — content-state dependent; the rule is desktop-width anyway.
 *
 * Locale-independent: every pin is a computed style, never text.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

const MOBILE = { width: 375, height: 667 }; // ≤768 AND ≤480 blocks both active

/** One screen at mobile width: goto, wait for the app, hand back the page. */
async function openAt(page, hash) {
	await page.setViewportSize(MOBILE);
	await panel.goto(page, hash);
	await panel.waitReady(page);
	return page;
}

test.describe("mobile width — the cascade the removals touch (QUALITY-44)", () => {
	test("sidebar and content area keep their mobile layout", async ({ page }) => {
		await openAt(page, "#/dashboard");
		// 5577/5580 (kept): width min(85vw, 320px) = 318.75px at 375, display flex
		await expect(page.locator(".sidebar").first()).toHaveCSS("width", "318.75px");
		await expect(page.locator(".sidebar").first()).toHaveCSS("display", "flex");
		// 5601 (removed): nav links start-aligned — the media rule is later in
		// source than .sidebar-nav a (0,1,1) and out-specifies it (0,1,2)
		const navLink = page.locator(".sidebar-nav li a").first();
		await expect(navLink).toHaveCSS("justify-content", "flex-start");
		// 5668/5669 (removed): content area padding 16, no sidebar offset —
		// every competitor (.content-area rules) is earlier in source
		await expect(page.locator(".content-area").first()).toHaveCSS("padding", "16px");
		await expect(page.locator(".content-area").first()).toHaveCSS("margin-left", "0px");
		// 6027 (removed, ≤480): sidebar footer padding 12/16 — the base rule
		// (.sidebar-footer @733) carries the same values and is earlier
		await expect(page.locator(".sidebar-footer").first()).toHaveCSS("padding", "12px 16px");
	});

	test("dashboard stats keep their mobile grid", async ({ page }) => {
		await openAt(page, "#/dashboard");
		// 5870 (removed): gap 12 — the base rule (@1516, 16px) is earlier
		await expect(page.locator(".dashboard-stats").first()).toHaveCSS("gap", "12px");
		// 5869 (kept): two columns — repeat(2, 1fr) with !important
		const tracks = await page
			.locator(".dashboard-stats")
			.first()
			.evaluate((el) => getComputedStyle(el).gridTemplateColumns.split(" ").length);
		expect(tracks).toBe(2);
	});

	test("the pages table keeps its mobile table layout", async ({ page }) => {
		await openAt(page, "#/pages");
		const table = page.locator(".page-table").first();
		// 5686/5694/5699/5704/5714 (kept): the display chain
		await expect(table).toHaveCSS("display", "table");
		await expect(page.locator(".page-table thead").first()).toHaveCSS("display", "table-header-group");
		await expect(page.locator(".page-table tbody").first()).toHaveCSS("display", "table-row-group");
		await expect(page.locator(".page-table tr").first()).toHaveCSS("display", "table-row");
		await expect(page.locator(".page-table td").first()).toHaveCSS("display", "table-cell");
		// 5689 (removed): white-space normal — no competitor declares it
		await expect(table).toHaveCSS("white-space", "normal");
		// 5962 (removed, ≤480): min-width 0 — the 768-block rule (@5685, 600px)
		// is same-specificity and earlier; this block wins on source order
		await expect(table).toHaveCSS("min-width", "0px");
		// 5705/5706/5707 (removed): rows carry no margin, border, radius —
		// no competitor declares these on tr
		await expect(page.locator(".page-table tr").first()).toHaveCSS("margin", "0px");
		await expect(page.locator(".page-table tr").first()).toHaveCSS("border-bottom-width", "0px");
		await expect(page.locator(".page-table tr").first()).toHaveCSS("border-radius", "0px");
		// 5717 (removed): cells left-aligned — the only competitor (@1163)
		// carries the same value at equal specificity, earlier
		await expect(page.locator(".page-table td").first()).toHaveCSS("text-align", "left");
	});

	test("collections and files grids keep their mobile stacking", async ({ page }) => {
		await openAt(page, "#/collections");
		// 5800 (removed): single column — the base rule (@2365) is earlier
		const tracks = await page
			.locator(".collection-grid")
			.first()
			.evaluate((el) => getComputedStyle(el).gridTemplateColumns.split(" ").length);
		expect(tracks).toBe(1);
		// 5801 (removed): gap 16 — the base rule carries the same value, earlier
		await expect(page.locator(".collection-grid").first()).toHaveCSS("gap", "16px");
		// 5993 (removed, ≤480): card actions stack — the 480-block rule
		// (@4113) carries the same value and is earlier
		await expect(page.locator(".collection-card .actions").first()).toHaveCSS("flex-direction", "column");

		await openAt(page, "#/files");
		// 5729 (removed): gap 8 — every .file-grid competitor is earlier
		await expect(page.locator(".file-grid").first()).toHaveCSS("gap", "8px");
	});

	test("the entry editor keeps its mobile stacking", async ({ page }) => {
		// the seeded collections are news/events/team (lib/content.js)
		await openAt(page, "#/collections/news/entries/new");
		// the live editor layout (≤900px block): single column, static sidebar
		const tracks = await page
			.locator(".entry-editor-layout")
			.first()
			.evaluate((el) => getComputedStyle(el).gridTemplateColumns.split(" ").length);
		expect(tracks).toBe(1);
		await expect(page.locator(".entry-editor-sidebar").first()).toHaveCSS("position", "static");
		// NOTE: the mobile rules for .editor-body (5806), .editor-preview
		// (5810/5811) and .form-grid (5816) target selectors the tree does not
		// render at this width — .editor-body/.editor-preview are dead (the
		// editor renders .entry-editor-*), .form-grid needs a sectioned
		// blueprint (the seeds are flat). Their removals rest on the
		// specificity math in the PR; the finding travels there, too.
	});

	test("the blueprint editor keeps its mobile stacking", async ({ page }) => {
		await openAt(page, "#/collections/news/blueprint");
		// 5821 (kept): the editor stacks
		await expect(page.locator(".blueprint-editor").first()).toHaveCSS("flex-direction", "column");
		// 5829 (removed): the sidebar column carries no right border — no
		// competitor declares border-right on it
		await expect(page.locator(".blueprint-editor-sidebar").first()).toHaveCSS("border-right-width", "0px");
	});

	test("the create-folder modal keeps its mobile fit", async ({ page }) => {
		await openAt(page, "#/files");
		await page.click('[data-action="showCreateFolderModal"]');
		const modal = page.locator("#create-folder-modal .modal").first();
		await expect(modal).toBeVisible({ timeout: 15000 });
		// 5742-5746 (kept): width/max-width calc(100vw - 16px) = 359px, margin
		// 8, max-height calc(100vh - 16px) = 651px, overflow auto
		await expect(modal).toHaveCSS("width", "359px");
		await expect(modal).toHaveCSS("max-width", "359px");
		await expect(modal).toHaveCSS("margin", "8px");
		await expect(modal).toHaveCSS("max-height", "651px");
		await expect(modal).toHaveCSS("overflow-y", "auto");
		// 5750/5754/5758 (removed): header/footer/body padding — the base
		// rules (@1402/@1422/@1426) and the earlier media rules (@4052) are
		// same-specificity and earlier; the media block wins on source order.
		// NOTE: #create-page-modal is NOT the pin here — nothing in the tree
		// triggers its showCreatePageModal action; the finding travels in the PR.
		await expect(page.locator("#create-folder-modal .modal-header").first()).toHaveCSS("padding", "16px");
		await expect(page.locator("#create-folder-modal .modal-body").first()).toHaveCSS("padding", "16px");
		await expect(page.locator("#create-folder-modal .modal-footer").first()).toHaveCSS("padding", "12px 16px");
	});

	test("toasts keep their mobile placement", async ({ page }) => {
		await openAt(page, "#/dashboard");
		// the container is created on the first toast — trigger one through
		// the panel's own API, held open long enough to measure
		await page.evaluate(() => window.showToast("quality-44 pin", "info", 30000));
		const container = page.locator(".toast-container").first();
		await expect(container).toBeVisible({ timeout: 15000 });
		// 5885-5888 (removed): 8px insets, no max-width — the competitors
		// (@2797, @4096) are same-specificity and earlier
		await expect(container).toHaveCSS("top", "8px");
		await expect(container).toHaveCSS("right", "8px");
		await expect(container).toHaveCSS("left", "8px");
		await expect(container).toHaveCSS("max-width", "none");
	});
});
