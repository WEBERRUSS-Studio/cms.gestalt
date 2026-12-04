/**
 * Usage scenario: extensions and updates.
 *
 * Extension installation runs through the ZIP upload only (decision
 * .agents/decisions/0006 — no marketplace is operated). The marketplace endpoint
 * stays in the code but must not answer with a catalogue: it either rejects the
 * call or reports success=false, and the panel must not link to it.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

test.describe("Extensions", () => {
	test("the shipped extension is listed with its version", async ({ page, api }) => {
		// The pinned "1.0.0" went red when C38 bumped the manifest to 1.0.2 - CI
		// does not run the E2E suite, so it stayed red unnoticed. The version under
		// test is the one the same installation reports.
		const list = await api.get("/api/extensions/index.php");
		const hello = (list.body?.data?.extensions || []).find(
			(extension) => extension.slug === "hello-world",
		);
		expect(hello, "hello-world is installed").toBeTruthy();

		await panel.goto(page, "#/extensions");
		await expect(page.locator("#content-area")).toContainText("Hello World", {
			timeout: 15000,
		});
		await expect(
			page.locator('.extension-card[data-extension="hello-world"] .extension-version'),
		).toContainText(hello.version);
		await expect(page.locator("#content-area")).not.toContainText(
			"CMS version unknown",
		);
	});

	test("a extension can be activated and deactivated", async ({ page, api }) => {
		// The bundled hello-world extension ships inactive, so the first click has to
		// be Activate — assuming the other way round made this test depend on the
		// order extensions happen to be listed in.
		await panel.goto(page, "#/extensions");
		const activate = page.locator('[data-action="activateExtension"]');
		const deactivate = page.locator('[data-action="deactivateExtension"]');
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

		const list = await api.get("/api/extensions/index.php");
		expect(list.body.success).toBe(true);
		expect(
			list.body.data.extensions.some((extension) => extension.name === "Hello World"),
			"extension still listed",
		).toBe(true);
	});

	test("the marketplace stays switched off (decision 0006)", async ({
		page,
	}) => {
		await panel.goto(page, "#/extensions");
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
		// ({"success":true,"extensions":[{"slug":"seo-optimizer",…}]}), which looks
		// exactly like a store that exists.
		const res = await api.get("/api/extensions/marketplace.php");
		expect(res.status, JSON.stringify(res.body)).toBe(503);
		expect(res.body.success, JSON.stringify(res.body)).toBe(false);
		expect(res.body, "no catalogue may be handed out").not.toHaveProperty(
			"extensions",
		);

		const show = await api.get(
			"/api/extensions/marketplace-show.php?slug=seo-optimizer",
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
		const list = await api.get("/api/extensions/index.php");
		expect(list.body.success, JSON.stringify(list.body)).toBe(true);
		const multi = list.body.data.extensions.filter((extension) =>
			/^[^.!?]+[.!?]\s/.test((extension.description || "").trim()),
		);
		expect(
			multi.length,
			"the instance has to carry a multi-sentence description to test this",
		).toBeGreaterThan(0);

		await panel.goto(page, "#/extensions");
		for (const extension of multi) {
			const card = page.locator(`.extension-card[data-extension="${extension.slug}"]`);
			const description = card.locator(".extension-description");
			await expect(description).toBeVisible();

			// innerText skips the display:none rest, so it answers what a reader sees.
			const visible = (await description.innerText()).trim();
			expect(
				visible,
				`closed card ${extension.slug} shows the first sentence only`,
			).toBe(extension.description.trim().match(/^(.*?[.!?])(?=\s|$)/)[1]);
			expect(
				visible.length,
				`closed card ${extension.slug} must not show the full text`,
			).toBeLessThan(extension.description.trim().length);

			const box = await description.evaluate((el) => {
				const style = getComputedStyle(el);
				return {
					clamp: style.webkitLineClamp,
					height: Math.round(el.getBoundingClientRect().height),
					lineHeight: parseFloat(style.lineHeight),
					truncated: el.scrollHeight > el.clientHeight + 1,
				};
			});
			expect(box.clamp, `closed card ${extension.slug} is clamped`).toBe("2");
			expect(
				box.height,
				`closed card ${extension.slug} stays within two lines`,
			).toBeLessThanOrEqual(Math.round(box.lineHeight * 2) + 1);
			expect(
				box.truncated,
				`the clamp must not cut the teaser itself (${extension.slug})`,
			).toBe(false);
			// nothing clamped may be unreachable: the card has to be able to open
			await expect(card).toHaveClass(/has-settings|has-more/);
		}
	});

	test("opening a card reveals the full description", async ({ page, api }) => {
		const list = await api.get("/api/extensions/index.php");
		// A extension without a settings page: before C35 such a card could not open
		// at all, so clamping it would have hidden part of its description.
		const target = list.body.data.extensions.find(
			(extension) =>
				!extension.panel_url && /^[^.!?]+[.!?]\s/.test((extension.description || "").trim()),
		);
		expect(
			target,
			"the instance has to carry a extension without a settings page",
		).toBeTruthy();

		await panel.goto(page, "#/extensions");
		const card = page.locator(`.extension-card[data-extension="${target.slug}"]`);
		await expect(card).toHaveClass(/has-more/);
		const description = card.locator(".extension-description");
		const collapsed = (await description.innerText()).trim();

		await card.locator(".extension-toggle").click();
		await expect(card).toHaveClass(/is-open/);
		await expect(card.locator(".extension-toggle")).toHaveAttribute(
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
