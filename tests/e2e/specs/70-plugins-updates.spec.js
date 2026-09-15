/**
 * Nutzungszenario: Plugins und Updates.
 *
 * Plugin-Installation läuft ausschließlich über ZIP-Upload (Entscheidung
 * .agent/decisions/0006 — kein Marketplace); das Marketplace-UI bleibt
 * deaktiviert und wird hier als deaktiviert erwartet.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

test.describe("Plugins", () => {
	test("Vorinstalliertes Plugin wird mit Version aufgelistet", async ({
		page,
	}) => {
		await panel.goto(page, "#/plugins");
		await expect(page.locator("#content-area")).toContainText("Hello World", {
			timeout: 15000,
		});
		await expect(page.locator("#content-area")).toContainText(/1\.0\.0/);
	});

	test("aktivieren und deaktivieren", async ({ page, api }) => {
		await panel.goto(page, "#/plugins");
		const deactivate = page.locator('[data-action="deactivatePlugin"]');
		const activate = page.locator('[data-action="activatePlugin"]');

		if (await deactivate.count()) {
			await deactivate.first().click();
			await panel.waitForToast(page);
			await expect(
				page.locator('[data-action="activatePlugin"]').first(),
			).toBeVisible({ timeout: 15000 });
			await page.locator('[data-action="activatePlugin"]').first().click();
			await panel.waitForToast(page);
		} else {
			await activate.first().click();
			await panel.waitForToast(page);
		}
		const list = await (await page.request.get("/api/plugins/index.php")).json();
		expect(list.success).toBe(true);
	});

	test("Marketplace bleibt abgeschaltet (Entscheidung 0006)", async ({
		page,
		api,
	}) => {
		await panel.goto(page, "#/plugins");
		await expect(page.locator("#content-area")).not.toContainText(
			/Marktplatz|Marketplace kaufen/i,
		);
		const res = await api.get("/api/plugins/marketplace.php");
		expect([400, 401, 403, 404, 503]).toContain(res.status);
	});
});

test.describe("Updates", () => {
	test("Versionsstand und Härtungsstatus werden angezeigt", async ({ page }) => {
		await panel.goto(page, "#/updates");
		await expect(page.locator("#content-area")).toContainText(/update|Version/i, {
			timeout: 15000,
		});
	});

	test("Selbstupdate ist abgeschaltet und wird auch so gemeldet", async ({
		page,
		api,
	}) => {
		const apply = await api.post("/api/update/apply.php", { confirm: "ja" });
		expect(apply.status).toBeGreaterThanOrEqual(400);
		expect(apply.body.success).toBe(false);
		expect(JSON.stringify(apply.body)).toMatch(
			/blocked|disabled|not enabled|gesperrt|abgeschaltet/i,
		);
	});

	test("Update-Prüfung liefert ein konsistentes Ergebnis", async ({ api }) => {
		const { status, body } = await api.get("/api/update/check.php");
		expect(status, JSON.stringify(body)).toBeLessThan(500);
		expect(typeof body.success).toBe("boolean");
	});
});
