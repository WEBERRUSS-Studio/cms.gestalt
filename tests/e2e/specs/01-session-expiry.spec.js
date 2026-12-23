/**
 * PANELUI-19 — an authenticated 401 is a login flow, not a content route.
 *
 * The tests expire the real browser session by clearing its cookies and then
 * issue a real authenticated API read. No server route or auth gate is mocked.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const { USERS } = require("../lib/users");

async function expireSession(page, probe) {
	probe.allow(/Unauthorized/);
	await page.context().clearCookies();
	const probePath = "/api/pages/index.php?e2e_session_expiry=1";
	const pending = page.waitForResponse((res) => res.url().includes(probePath), {
		timeout: 30_000,
	});
	await page.evaluate(async (path) => {
		try {
			await window.api.request(path);
		} catch {
			// The 401 is the behaviour under test; the client rejection is expected.
		}
	}, probePath);
	const response = await pending;
	expect(response.status(), `expiry probe answered ${response.status()}`).toBe(401);
	await panel.waitForLoginScreen(page);
}

test("desktop expiry survives reload and returns to the original route", async ({
	page,
	probe,
}) => {
	await panel.goto(page, "#/pages");
	await expireSession(page, probe);

	await expect(page.locator("#login-screen")).toBeVisible();
	await expect(page.locator("#username")).toBeFocused();
	await expect(page.locator("#route-not-found")).not.toBeVisible();
	expect(new URL(page.url()).hash).not.toContain("/login");

	await page.reload({ waitUntil: "domcontentloaded" });
	await panel.waitForLoginReady(page);
	await expect(page.locator("#username")).toBeFocused();
	expect(new URL(page.url()).hash).not.toContain("/login");

	await panel.login(page, "admin");
	await expect(page).toHaveURL(/#\/pages$/);
	await panel.waitReady(page);
});

test("mobile expiry shows and focuses the login at 390px", async ({
	browser,
	probe,
}) => {
	const { context, page } = await panel.openAs(browser, "admin", {
		viewport: { width: 390, height: 844 },
	});
	probe.attach(page);
	try {
		await panel.goto(page, "#/pages");
		await expireSession(page, probe);
		await expect(page.locator("#login-screen")).toBeVisible();
		await expect(page.locator("#username")).toBeFocused();
		await expect(page.locator("#route-not-found")).not.toBeVisible();
	} finally {
		await context.close();
	}
});

test("an external expiry return falls back to the dashboard", async ({
	page,
	probe,
}) => {
	await panel.goto(page, "#/pages");
	await page.evaluate(() => {
		window.location.hash = "#https://example.invalid/";
	});
	await expireSession(page, probe);
	await panel.login(page, "admin");
	await expect(page).toHaveURL(/#\/dashboard$/);
	await panel.waitReady(page);
});

test("dirty editor input survives expiry until an explicit discard", async ({
	page,
	probe,
}) => {
	const unsaved = "Unsaved session-expiry probe";
	await panel.goto(page, "#/collections/news/entries/new");
	await expect(page.locator("#field-title")).toBeVisible();
	await page.fill("#field-title", unsaved);
	await expect
		.poll(() => page.evaluate(() => window.store.get("editorDirty")))
		.toBe(true);

	await expireSession(page, probe);
	await expect(page.locator("#field-title")).toHaveValue(unsaved);
	await page.fill("#username", USERS.admin.username);
	await page.fill("#password", USERS.admin.password);
	await page.click('#login-form button[type="submit"]');
	await expect(page.locator("#confirm-dialog")).toBeVisible();
	await expect(page.locator("#confirm-message")).toContainText(
		/unsaved|ungespeicherten/i,
	);

	await page.click("#confirm-cancel");
	await expect(page.locator('#login-form button[type="submit"]')).toBeEnabled();
	await expect(page.locator("#field-title")).toHaveValue(unsaved);

	await page.click('#login-form button[type="submit"]');
	await expect(page.locator("#confirm-dialog")).toBeVisible();
	await page.click("#confirm-ok");
	await panel.waitForApp(page);
	await panel.waitReady(page);
	await expect(page.locator("#field-title")).toBeVisible();
	await expect(page.locator("#field-title")).not.toHaveValue(unsaved);
});

test("unknown routes keep their existing not-found state outside expiry", async ({
	page,
}) => {
	await panel.goto(page, "#/route-that-does-not-exist");
	await expect(page.locator("#route-not-found")).toBeVisible();
});
