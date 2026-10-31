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
	test("the shipped plugin is listed with its version", async ({ page, api }) => {
		// The pinned "1.0.0" went red when C38 bumped the manifest to 1.0.2 - CI
		// does not run the E2E suite, so it stayed red unnoticed. The version under
		// test is the one the same installation reports.
		const list = await api.get("/api/plugins/index.php");
		const hello = (list.body?.data?.plugins || []).find(
			(plugin) => plugin.slug === "hello-world",
		);
		expect(hello, "hello-world is installed").toBeTruthy();

		await panel.goto(page, "#/plugins");
		await expect(page.locator("#content-area")).toContainText("Hello World", {
			timeout: 15000,
		});
		await expect(
			page.locator('.plugin-card[data-plugin="hello-world"] .plugin-version'),
		).toContainText(hello.version);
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

	/**
	 * C35 — the collapsed card carries a one-sentence teaser clamped to two lines,
	 * the full text appears when the card is open. Measured before: the shipped
	 * descriptions render 3-4 lines per card (panel 1440 px, 720 px measure,
	 * line-height 19.5 px), which made the list unscannable.
	 */
	test("a closed card shows the first sentence only, clamped to two lines", async ({
		page,
		api,
	}) => {
		const list = await api.get("/api/plugins/index.php");
		expect(list.body.success, JSON.stringify(list.body)).toBe(true);
		const multi = list.body.data.plugins.filter((plugin) =>
			/^[^.!?]+[.!?]\s/.test((plugin.description || "").trim()),
		);
		expect(
			multi.length,
			"the instance has to carry a multi-sentence description to test this",
		).toBeGreaterThan(0);

		await panel.goto(page, "#/plugins");
		for (const plugin of multi) {
			const card = page.locator(`.plugin-card[data-plugin="${plugin.slug}"]`);
			const description = card.locator(".plugin-description");
			await expect(description).toBeVisible();

			// innerText skips the display:none rest, so it answers what a reader sees.
			const visible = (await description.innerText()).trim();
			expect(
				visible,
				`closed card ${plugin.slug} shows the first sentence only`,
			).toBe(plugin.description.trim().match(/^(.*?[.!?])(?=\s|$)/)[1]);
			expect(
				visible.length,
				`closed card ${plugin.slug} must not show the full text`,
			).toBeLessThan(plugin.description.trim().length);

			const box = await description.evaluate((el) => {
				const style = getComputedStyle(el);
				return {
					clamp: style.webkitLineClamp,
					height: Math.round(el.getBoundingClientRect().height),
					lineHeight: parseFloat(style.lineHeight),
					truncated: el.scrollHeight > el.clientHeight + 1,
				};
			});
			expect(box.clamp, `closed card ${plugin.slug} is clamped`).toBe("2");
			expect(
				box.height,
				`closed card ${plugin.slug} stays within two lines`,
			).toBeLessThanOrEqual(Math.round(box.lineHeight * 2) + 1);
			expect(
				box.truncated,
				`the clamp must not cut the teaser itself (${plugin.slug})`,
			).toBe(false);
			// nothing clamped may be unreachable: the card has to be able to open
			await expect(card).toHaveClass(/has-settings|has-more/);
		}
	});

	test("opening a card reveals the full description", async ({ page, api }) => {
		const list = await api.get("/api/plugins/index.php");
		// A plugin without a settings page: before C35 such a card could not open
		// at all, so clamping it would have hidden part of its description.
		const target = list.body.data.plugins.find(
			(plugin) =>
				!plugin.panel_url && /^[^.!?]+[.!?]\s/.test((plugin.description || "").trim()),
		);
		expect(
			target,
			"the instance has to carry a plugin without a settings page",
		).toBeTruthy();

		await panel.goto(page, "#/plugins");
		const card = page.locator(`.plugin-card[data-plugin="${target.slug}"]`);
		await expect(card).toHaveClass(/has-more/);
		const description = card.locator(".plugin-description");
		const collapsed = (await description.innerText()).trim();

		await card.locator(".plugin-toggle").click();
		await expect(card).toHaveClass(/is-open/);
		await expect(card.locator(".plugin-toggle")).toHaveAttribute(
			"aria-expanded",
			"true",
		);

		const opened = await description.evaluate((el) =>
			el.innerText.replace(/\s+/g, " ").trim(),
		);
		expect(opened).toBe(target.description.replace(/\s+/g, " ").trim());
		expect(opened.length, "the open card shows more text than the closed one").toBeGreaterThan(
			collapsed.length,
		);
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
