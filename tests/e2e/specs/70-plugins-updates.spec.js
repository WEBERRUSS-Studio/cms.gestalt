/**
 * Usage scenario: plugins and updates.
 *
 * Plugin installation runs through the ZIP upload only (decision
 * .agents/decisions/0006 — no marketplace is operated). The marketplace endpoint
 * stays in the code but must not answer with a catalogue: it either rejects the
 * call or reports success=false, and the panel must not link to it.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

test.describe("Plugins", () => {
	test("the shipped plugin is listed with its version", async ({ page }) => {
		await panel.goto(page, "#/plugins");
		await expect(page.locator("#content-area")).toContainText("Hello World", {
			timeout: 15000,
		});
		await expect(page.locator("#content-area")).toContainText(/1\.0\.0/);
		await expect(page.locator("#content-area")).not.toContainText(
			"CMS version unknown",
		);
	});

	test("a plugin can be activated and deactivated", async ({ page, api }) => {
		// The bundled hello-world plugin ships inactive, so the first click has to
		// be Activate — assuming the other way round made this test depend on the
		// order plugins happen to be listed in.
		await panel.goto(page, "#/plugins");
		const activate = page.locator('[data-action="activatePlugin"]');
		const deactivate = page.locator('[data-action="deactivatePlugin"]');
		await expect(activate.first().or(deactivate.first()).first()).toBeVisible({
			timeout: 15000,
		});

		const pairs =
			(await activate.count()) > 0
				? [activate, deactivate]
				: [deactivate, activate];
		const [first, second] = pairs;
		await first.first().click();
		await panel.waitForToast(page);
		await expect(second.first()).toBeVisible({ timeout: 15000 });
		await second.first().click();
		await panel.waitForToast(page);

		const list = await api.get("/api/plugins/index.php");
		expect(list.body.success).toBe(true);
		expect(
			list.body.data.plugins.some((plugin) => plugin.name === "Hello World"),
			"plugin still listed",
		).toBe(true);
	});

	test("the marketplace stays switched off (decision 0006)", async ({
		page,
	}) => {
		await panel.goto(page, "#/plugins");
		await expect(page.locator("#content-area")).not.toContainText(
			/marketplace|store|catalog/i,
		);
		// not.toHaveAttribute on a locator that matches nothing fails as
		// "element(s) not found" — counting the offending links is the assertion.
		await expect(
			page.locator('#content-area a[href*="marketplace"]'),
		).toHaveCount(0);
	});

	test("the marketplace endpoint stays disabled, per decision 0006", async ({
		api,
	}) => {
		// cms.gestalt operates no marketplace (.agents/decisions/0006). The
		// endpoints stay in the code but have to refuse unless an operator turns
		// them on: they used to answer 200 with a fabricated catalogue
		// ({"success":true,"plugins":[{"slug":"seo-optimizer",…}]}), which looks
		// exactly like a store that exists.
		const res = await api.get("/api/plugins/marketplace.php");
		expect(res.status, JSON.stringify(res.body)).toBe(503);
		expect(res.body.success, JSON.stringify(res.body)).toBe(false);
		expect(res.body, "no catalogue may be handed out").not.toHaveProperty(
			"plugins",
		);

		const show = await api.get(
			"/api/plugins/marketplace-show.php?slug=seo-optimizer",
		);
		expect(show.status, JSON.stringify(show.body)).toBe(503);
	});
});

test.describe("Updates", () => {
	test("the update screen shows the installed version", async ({ page }) => {
		await panel.goto(page, "#/updates");
		await expect(page.locator("#content-area")).toContainText(/update|version/i, {
			timeout: 15000,
		});
	});

	test("self-update is disabled and says so", async ({ api }) => {
		// The endpoint validates the parameter before it reaches the gate, so
		// both orders are asserted: missing version -> 4xx, with version -> blocked.
		const withoutVersion = await api.post("/api/update/apply.php", {});
		expect(withoutVersion.status).toBeGreaterThanOrEqual(400);

		const blocked = await api.post("/api/update/apply.php", { version: "9.9.9" });
		expect(blocked.status).toBeGreaterThanOrEqual(400);
		expect(blocked.body.success).toBe(false);
		expect(JSON.stringify(blocked.body)).toMatch(
			/not enabled|disabled|blocked|signatur|signature/i,
		);
	});

	test("the update check answers consistently", async ({ api }) => {
		const { status, body } = await api.get("/api/update/check.php");
		expect(status, JSON.stringify(body)).toBeLessThan(500);
		expect(typeof body.success).toBe("boolean");
	});
});
