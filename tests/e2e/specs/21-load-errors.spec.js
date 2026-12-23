/**
 * PANELUI-20 — failed loads are errors with retry, not missing/empty content.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const { SEED_PAGES } = require("../lib/content");

const BASE_PAGE = SEED_PAGES[0].slug;
const NEWS = "news";

function outageBody(message) {
	return JSON.stringify({ success: false, message });
}

async function interceptOutage(page, endpoint, message) {
	const pattern = `**${endpoint}?*`;
	await page.route(pattern, (route) =>
		route.fulfill({
			status: 500,
			contentType: "application/json",
			body: outageBody(message),
		}),
	);
	return pattern;
}

async function allowExpectedOutageConsole(probe, offline = false) {
	probe.allow(/API Error:/);
	if (offline) probe.allow(/Failed to load locales:/);
}

test("page HTTP 500 names the load error and retry restores the editor", async ({
	page,
	probe,
}) => {
	await allowExpectedOutageConsole(probe);
	const pattern = await interceptOutage(
		page,
		"/api/pages/show.php",
		"Simulated page store outage",
	);
	await panel.goto(page, `#/pages/${BASE_PAGE}`);

	const error = page.locator("#page-load-error");
	await expect(error).toBeVisible();
	await expect(error).toContainText("Failed to load page");
	await expect(error).toContainText("Simulated page store outage");
	await expect(page.locator("#field-title")).toHaveCount(0);
	await expect(page.locator("#content-area")).not.toContainText(
		"The page you are looking for does not exist.",
	);

	await page.unroute(pattern);
	await error.locator('[data-action="router.navigate"]').click();
	await expect(page.locator("#field-title")).toBeVisible();
});

test("collection HTTP 500 suppresses empty content and create actions", async ({
	page,
	probe,
}) => {
	await allowExpectedOutageConsole(probe);
	const pattern = await interceptOutage(
		page,
		"/api/collections/show.php",
		"Simulated collection store outage",
	);
	await panel.goto(page, `#/collections/${NEWS}`);

	const error = page.locator("#collection-load-error");
	await expect(error).toBeVisible();
	await expect(error).toContainText("Failed to load collection");
	await expect(error).toContainText("Simulated collection store outage");
	await expect(page.locator("#content-area")).not.toContainText(
		"No entries yet. Create your first entry!",
	);
	await expect(
		page.locator(`#content-area a[href="#/collections/${NEWS}/entries/new"]`),
	).toHaveCount(0);

	await page.unroute(pattern);
	await error.locator('[data-action="router.navigate"]').click();
	await expect(page.locator("#content-area tbody tr").first()).toBeVisible();
});

test("offline page load names the error and retry restores the editor", async ({
	page,
	probe,
}) => {
	await allowExpectedOutageConsole(probe, true);
	await panel.goto(page, "#/dashboard");
	await page.context().setOffline(true);
	await page.evaluate((hash) => {
		window.location.hash = hash;
	}, `#/pages/${BASE_PAGE}`);

	const error = page.locator("#page-load-error");
	await expect(error).toBeVisible();
	await expect(error).toContainText("Failed to load page");
	await expect(error).toContainText("Failed to fetch");
	await expect(page.locator("#field-title")).toHaveCount(0);

	await page.context().setOffline(false);
	await error.locator('[data-action="router.navigate"]').click();
	await expect(page.locator("#field-title")).toBeVisible();
});

test("offline collection load names the error and retry restores entries", async ({
	page,
	probe,
}) => {
	await allowExpectedOutageConsole(probe, true);
	await panel.goto(page, "#/dashboard");
	await page.context().setOffline(true);
	await page.evaluate((hash) => {
		window.location.hash = hash;
	}, `#/collections/${NEWS}`);

	const error = page.locator("#collection-load-error");
	await expect(error).toBeVisible();
	await expect(error).toContainText("Failed to load collection");
	await expect(error).toContainText("Failed to fetch");
	await expect(page.locator("#content-area")).not.toContainText(
		"No entries yet. Create your first entry!",
	);
	await expect(
		page.locator(`#content-area a[href="#/collections/${NEWS}/entries/new"]`),
	).toHaveCount(0);

	await page.context().setOffline(false);
	await error.locator('[data-action="router.navigate"]').click();
	await expect(page.locator("#content-area tbody tr").first()).toBeVisible();
});

test("a missing collection is not rendered as an empty collection", async ({
	page,
	probe,
}) => {
	await allowExpectedOutageConsole(probe);
	const name = panel.unique("e2e-missing");
	await panel.goto(page, `#/collections/${name}`);
	await expect(page.locator("#collection-not-found")).toBeVisible();
	await expect(page.locator("#content-area")).not.toContainText(
		"No entries yet. Create your first entry!",
	);
	await expect(
		page.locator(`#content-area a[href="#/collections/${name}/entries/new"]`),
	).toHaveCount(0);
});

test("a genuinely empty collection keeps its empty state and create action", async ({
	page,
	api,
	sweep,
}) => {
	const name = panel.unique("e2e-empty");
	const created = await api.post("/api/collections/create.php", {
		name,
		title: name,
		template: "default",
	});
	expect(created.status, JSON.stringify(created.body)).toBeLessThan(400);
	sweep.push(async () => {
		await api.del("/api/collections/delete.php", { name });
	});

	await panel.goto(page, `#/collections/${name}`);
	await expect(page.locator("#content-area")).toContainText(
		"No entries yet. Create your first entry!",
	);
	await expect(
		page.locator(`#content-area a[href="#/collections/${name}/entries/new"]`),
	).toBeVisible();
});

test("offline save retains input and retry persists it", async ({
	page,
	probe,
	api,
	sweep,
}) => {
	await allowExpectedOutageConsole(probe);
	const title = panel.unique("E2E offline save");
	await panel.goto(page, `#/collections/${NEWS}/entries/new`);
	await page.fill("#field-title", title);
	sweep.push(async (apiClient) => {
		const list = await apiClient.get(`/api/entries/index.php?collection=${NEWS}`);
		const entry = list.body.data.entries.find((item) => item.title === title);
		if (entry) {
			await apiClient.del("/api/entries/delete.php", {
				collection: NEWS,
				entryId: entry.id,
			});
		}
	});

	await page.context().setOffline(true);
	await page.click("#save-entry-btn");
	await panel.waitForToast(page, "Failed to fetch", "error");
	await expect(page.locator("#field-title")).toHaveValue(title);
	await expect(page.locator("#save-entry-btn")).toBeEnabled();

	await page.context().setOffline(false);
	const [saveResponse] = await Promise.all([
		page.waitForResponse(
			(response) =>
				response.url().includes("/api/entries/create.php") &&
				response.request().method() === "POST",
		),
		page.click("#save-entry-btn"),
	]);
	expect(saveResponse.ok(), "the retry save answered successfully").toBe(true);

	const list = await api.get(`/api/entries/index.php?collection=${NEWS}`);
	expect(list.body.data.entries.some((entry) => entry.title === title)).toBe(true);
});
