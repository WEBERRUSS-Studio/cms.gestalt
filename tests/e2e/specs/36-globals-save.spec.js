/**
 * Usage scenario: edit one globals singleton through the panel.
 *
 * The singleton is a real entry write door, not a token-less settings write.
 * These scenarios pin the loaded claim, its refresh after a successful save,
 * and the visible Decision 0063 conflict surface.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

async function createGlobals(api) {
	const name = panel.unique("e2e-globals");
	const created = await api.post("/api/collections/create.php", {
		name,
		title: "E2E globals",
		type: "globals",
		fields: ["title"],
	});
	expect(created.status, JSON.stringify(created.body)).toBe(201);
	const blueprint = await api.post("/api/blueprints/update.php", {
		collection: name,
		blueprint: JSON.stringify({
			fields: { title: { type: "text", label: "Title", required: true } },
		}),
	});
	expect(blueprint.status, JSON.stringify(blueprint.body)).toBeLessThan(400);
	return name;
}

async function openGlobals(page, name) {
	await panel.goto(page, "#/globals");
	const card = page.locator(`.globals-card[data-globals="${name}"]`);
	await expect(card.locator(".globals-form")).toBeVisible();
	return card;
}

async function saveGlobals(page, card, title) {
	await card.locator('[name="title"]').fill(title);
	const pending = page.waitForResponse(
		(res) => res.url().endsWith("/api/entries/update.php") && res.request().method() === "POST",
	);
	await card.locator('[data-action="saveGlobalsCard"]').click();
	const response = await pending;
	expect(response.status(), await response.text()).toBe(200);
	await expect(card.locator(".globals-save-status")).toHaveClass(/ok/);
}

test.describe("globals singleton saves (Decision 0063)", () => {
	test("a marker edit and the next save both return HTTP 200, including after a toggle", async ({
		page,
		api,
		sweep,
	}) => {
		const name = await createGlobals(api);
		sweep.push(async () => {
			await api.post("/api/collections/delete.php", { name });
		});
		const card = await openGlobals(page, name);

		await saveGlobals(page, card, "First marker");
		await card.locator(".globals-card-toggle").click();
		await expect(card.locator(".globals-card-body")).toBeHidden();
		await card.locator(".globals-card-toggle").click();
		await expect(card.locator(".globals-card-body")).toBeVisible();
		await saveGlobals(page, card, "Second marker");

		const show = await api.get(`/api/entries/show.php?collection=${name}&entryId=globals`);
		expect(show.body.data.entry.title).toBe("Second marker");
	});

	test("a stale globals claim shows the conflict choices and keeps the local edit", async ({
		page,
		browser,
		api,
		sweep,
	}) => {
		const name = await createGlobals(api);
		sweep.push(async () => {
			await api.post("/api/collections/delete.php", { name });
		});
		const first = await openGlobals(page, name);
		const second = await panel.openAs(browser, "redakteur");
		try {
			const secondCard = await openGlobals(second.page, name);
			await saveGlobals(page, first, "Written by first editor");

			await secondCard.locator('[name="title"]').fill("Local edit");
			await secondCard.locator('[data-action="saveGlobalsCard"]').click();
			await expect(second.page.locator("#conflict-dialog")).toBeVisible();
			await expect(second.page.locator("#conflict-load")).toBeVisible();
			await expect(second.page.locator("#conflict-overwrite")).toBeVisible();
			await expect(secondCard.locator('[name="title"]')).toHaveValue("Local edit");

			await second.page.keyboard.press("Escape");
			await expect(second.page.locator("#conflict-dialog")).toBeHidden();
			await expect(secondCard.locator('[name="title"]')).toHaveValue("Local edit");

			// A second attempt meets the same stale claim. Overwrite must use the
			// fresh pair from that 409, not silently retry the old token.
			await secondCard.locator('[data-action="saveGlobalsCard"]').click();
			await expect(second.page.locator("#conflict-dialog")).toBeVisible();
			const retry = second.page.waitForResponse(
				(res) =>
					res.url().endsWith("/api/entries/update.php") &&
					res.request().method() === "POST",
			);
			await second.page.locator("#conflict-overwrite").click();
			const response = await retry;
			expect(response.status(), await response.text()).toBe(200);
			await expect(secondCard.locator(".globals-save-status")).toHaveClass(/ok/);

			const show = await api.get(`/api/entries/show.php?collection=${name}&entryId=globals`);
			expect(show.body.data.entry.title).toBe("Local edit");
		} finally {
			await second.context.close();
		}
	});
});
