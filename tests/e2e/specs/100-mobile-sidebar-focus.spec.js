/**
 * PANELUI-22: the mobile sidebar is a keyboard-contained navigation surface.
 * These probes use the real hamburger, overlay and route link.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

const MOBILE = { width: 390, height: 844 };

async function openSidebar(page) {
	await page.setViewportSize(MOBILE);
	await panel.goto(page, "#/dashboard");
	await page.locator("#hamburger-btn").click();
	await expect(page.locator(".sidebar")).toHaveClass(/open/);
}

async function expectFocusOutsideSidebar(page) {
	expect(
		await page.evaluate(() =>
			Boolean(
				document.querySelector(".sidebar")?.contains(document.activeElement),
			),
		),
	).toBe(false);
}

test.describe("PANELUI-22 mobile sidebar focus", () => {
	test("opening contains Tab and Escape closes and returns focus", async ({
		page,
	}) => {
		await openSidebar(page);
		const sidebar = page.locator(".sidebar");
		const inside = () =>
			page.evaluate(() =>
				Boolean(
					document.querySelector(".sidebar")?.contains(document.activeElement),
				),
			);
		await expect.poll(inside).toBe(true);
		for (let index = 0; index < 12; index += 1) {
			await page.keyboard.press("Tab");
			expect(await inside(), `Tab ${index + 1} escaped the sidebar`).toBe(true);
		}

		await page.keyboard.press("Escape");
		await expect(sidebar).not.toHaveClass(/open/);
		await expect(page.locator("#sidebar-overlay")).toBeHidden();
		await expect(page.locator("body")).not.toHaveCSS("overflow", "hidden");
		await expect(page.locator("#hamburger-btn")).toBeFocused();
	});

	test("overlay and route changes clean up without a stale trap", async ({
		page,
	}) => {
		await openSidebar(page);
		await page.locator("#sidebar-overlay").click({ position: { x: 380, y: 400 } });
		await expect(page.locator(".sidebar")).not.toHaveClass(/open/);
		await expect(page.locator("body")).not.toHaveCSS("overflow", "hidden");
		await page.keyboard.press("Tab");
		await expectFocusOutsideSidebar(page);

		await openSidebar(page);
		await page.locator('.sidebar a[href="#/pages"]').click();
		await expect(page).toHaveURL(/#\/pages/);
		await expect(page.locator(".sidebar")).not.toHaveClass(/open/);
		await expect(page.locator("body")).not.toHaveCSS("overflow", "hidden");
		await expectFocusOutsideSidebar(page);
		await page.keyboard.press("Tab");
		await expectFocusOutsideSidebar(page);
	});
});
