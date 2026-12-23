/**
 * PANELUI-27 — the reusable modal variants in a real browser.
 *
 * Geometry is measured from the rendered drawer, not inferred from a CSS
 * assertion. The keyboard probe uses the same focus trap as the other panel
 * dialogs and checks that closing returns focus to the actual opener.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

async function openProbe(page, variant = "drawer") {
	return page.evaluate((variantName) => {
		const trigger = document.createElement("button");
		trigger.id = "modal-probe-trigger";
		trigger.type = "button";
		trigger.textContent = "Open probe";
		document.body.append(trigger);
		trigger.focus();

		const content = document.createElement("div");
		const action = document.createElement("button");
		action.id = "modal-probe-action";
		action.type = "button";
		action.textContent = "Content action";
		content.append(action);
		const controller = window.showModal({
			title: "Probe details",
			content,
			variant: variantName,
		});
		const rect = controller.dialog.getBoundingClientRect();
		return {
			width: rect.width,
			height: rect.height,
			rightGap: window.innerWidth - rect.right,
			viewportHeight: window.innerHeight,
			focusInside: controller.dialog.contains(document.activeElement),
		};
	}, variant);
}

test("the desktop drawer is 560px, full height, and keeps keyboard focus", async ({
	page,
}) => {
	await panel.goto(page, "#/dashboard");
	const geometry = await openProbe(page);
	expect(geometry.width).toBe(560);
	expect(geometry.height).toBe(geometry.viewportHeight);
	expect(geometry.rightGap).toBe(0);
	expect(geometry.focusInside).toBe(true);

	const close = page.locator(".modal-drawer .modal-close");
	await expect(close).toBeFocused();
	await page.keyboard.press("Shift+Tab");
	await expect(page.locator("#modal-probe-action")).toBeFocused();
	await page.keyboard.press("Tab");
	await expect(close).toBeFocused();
	await page.keyboard.press("Escape");
	await expect(page.locator(".modal-drawer-overlay")).toHaveCount(0);
	await expect(page.locator("#modal-probe-trigger")).toBeFocused();

	await openProbe(page);
	await page.locator(".modal-drawer-overlay").click({ position: { x: 10, y: 10 } });
	await expect(page.locator(".modal-drawer-overlay")).toHaveCount(0);
	await expect(page.locator("#modal-probe-trigger").last()).toBeFocused();
});

test("the small-screen drawer uses the full viewport and closes by button", async ({
	page,
}) => {
	await page.setViewportSize({ width: 390, height: 844 });
	await panel.goto(page, "#/dashboard");
	const geometry = await openProbe(page);
	expect(geometry.width).toBe(390);
	expect(geometry.height).toBe(844);
	expect(geometry.rightGap).toBe(0);

	await page.locator(".modal-drawer .modal-close").click();
	await expect(page.locator(".modal-drawer-overlay")).toHaveCount(0);
	await expect(page.locator("#modal-probe-trigger")).toBeFocused();
});
