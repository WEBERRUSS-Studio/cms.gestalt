const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

const CONFIRM_EN =
	"Delete 1 selected entry(ies)? Depending on the collection, they move to the trash or are permanently deleted.";
const CONFIRM_DE =
	"1 ausgewählte Eintrag(e) löschen? Je nach Sammlung werden sie in den Papierkorb verschoben oder endgültig gelöscht.";

async function createFixture(api, name, softDeletes) {
	const collection = await api.post("/api/collections/create.php", {
		name,
		title: name,
		template: name,
		softDeletes,
	});
	expect(collection.body.success, JSON.stringify(collection.body)).toBe(true);
	const blueprint = await api.post("/api/blueprints/update.php", {
		collection: name,
		blueprint: JSON.stringify({
			fields: {
				title: { type: "text", label: "Title", required: true },
				date: { type: "date", label: "Date", default: "today" },
				status: {
					type: "select",
					label: "Status",
					default: "draft",
					options: { draft: "Draft", published: "Published" },
				},
			},
		}),
	});
	expect(blueprint.body.success, JSON.stringify(blueprint.body)).toBe(true);
}

async function createEntry(api, collection, title) {
	const created = await api.post("/api/entries/create.php", {
		collection,
		title,
		date: "2026-12-23",
		status: "draft",
	});
	expect(created.body.success, JSON.stringify(created.body)).toBe(true);
	const entryId = created.body.data?.data?.id;
	expect(entryId, JSON.stringify(created.body)).toBeTruthy();
	return entryId;
}

async function openAndSelect(page, collection) {
	await panel.goto(page, `#/collections/${collection}`);
	const checkbox = page.locator(".entry-checkbox").first();
	await expect(checkbox).toBeVisible();
	await checkbox.check();
	const action = page.locator('[data-action="bulkDeleteEntries"]');
	await expect(action).toBeVisible();
	await action.click();
}

async function entrySnapshot(api, collection) {
	const result = await api.get(`/api/entries/index.php?collection=${collection}`);
	return result.body?.data?.entries || [];
}

async function entryListed(api, collection, entryId) {
	return (await entrySnapshot(api, collection)).some((entry) => entry.id === entryId);
}

async function trashListed(api, collection, slug) {
	const result = await api.get(`/api/trash/index.php?collection=${collection}`);
	return (result.body?.data?.entries || []).some((entry) => entry.slug === slug);
}

function registerCleanup(sweep, api, name, getEntryId) {
	sweep.push(async () => {
		await api.post("/api/collections/delete.php", { name });
	});
	sweep.push(async () => {
		const entryId = getEntryId();
		if (!entryId) return;
		const slug = entryId.replace(/^\d{4}-\d{2}-\d{2}\./, "");
		await api.post("/api/trash/delete.php", { collection: name, slug });
	});
}

test("bulk soft delete executes the trash outcome and reports it truthfully", async ({
	page,
	api,
	sweep,
}) => {
	const collection = panel.unique("bulk-soft");
	let entryId;
	registerCleanup(sweep, api, collection, () => entryId);
	await page.addInitScript(() => localStorage.setItem("gestalt.uiLocale", "en"));
	await createFixture(api, collection, true);
	entryId = await createEntry(api, collection, panel.unique("Soft fixture"));
	const slug = entryId.replace(/^\d{4}-\d{2}-\d{2}\./, "");
	await openAndSelect(page, collection);
	await expect(page.locator("#confirm-message")).toContainText(CONFIRM_EN);

	const responsePromise = page.waitForResponse(
		(response) =>
			response.url().includes("/api/entries/delete.php") &&
			response.request().method() === "POST",
	);
	await panel.confirmDialog(page, true);
	const response = await responsePromise;
	const payload = await response.json();
	expect(payload.success).toBe(true);
	expect(payload.data.trashed).toBe(true);
	await expect(page.locator(".toast").last()).toContainText(
		"1 entry(ies) moved to the trash.",
	);
	await expect.poll(() => entryListed(api, collection, entryId)).toBe(false);
	await expect.poll(() => trashListed(api, collection, slug)).toBe(true);
});

test("bulk hard delete executes the permanent outcome and reports it truthfully", async ({
	page,
	api,
	sweep,
}) => {
	const collection = panel.unique("bulk-hard");
	let entryId;
	registerCleanup(sweep, api, collection, () => entryId);
	await page.addInitScript(() => localStorage.setItem("gestalt.uiLocale", "en"));
	await createFixture(api, collection, false);
	entryId = await createEntry(api, collection, panel.unique("Hard fixture"));
	const slug = entryId.replace(/^\d{4}-\d{2}-\d{2}\./, "");
	await openAndSelect(page, collection);

	const responsePromise = page.waitForResponse(
		(response) =>
			response.url().includes("/api/entries/delete.php") &&
			response.request().method() === "POST",
	);
	await panel.confirmDialog(page, true);
	const response = await responsePromise;
	const payload = await response.json();
	expect(payload.success).toBe(true);
	expect(payload.data.trashed).toBe(false);
	await expect(page.locator(".toast").last()).toContainText(
		"1 entry(ies) permanently deleted.",
	);
	await expect.poll(() => entryListed(api, collection, entryId)).toBe(false);
	await expect.poll(() => trashListed(api, collection, slug)).toBe(false);
});

test("German bulk delete cancellation is localized and sends no delete request", async ({
	page,
	api,
	sweep,
}) => {
	const collection = panel.unique("bulk-cancel");
	let entryId;
	registerCleanup(sweep, api, collection, () => entryId);
	await page.addInitScript(() => localStorage.setItem("gestalt.uiLocale", "de"));
	await createFixture(api, collection, true);
	entryId = await createEntry(api, collection, panel.unique("Cancel fixture"));
	const beforeCancel = await entrySnapshot(api, collection);
	const deleteRequests = [];
	page.on("request", (request) => {
		if (request.url().includes("/api/entries/delete.php")) deleteRequests.push(request);
	});
	await openAndSelect(page, collection);
	await expect.poll(() => page.evaluate(() => window.i18n.getLocale())).toBe("de");
	await expect(page.locator("#confirm-message")).toContainText(CONFIRM_DE);
	await panel.confirmDialog(page, false);
	expect(deleteRequests).toHaveLength(0);
	expect(await entrySnapshot(api, collection)).toEqual(beforeCancel);
	expect(await entryListed(api, collection, entryId)).toBe(true);
});
