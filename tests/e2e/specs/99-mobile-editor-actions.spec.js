/**
 * PANELUI-21: mobile entry actions must be visible without hidden overflow.
 *
 * The geometry probe measures the actual header and buttons at 390×844. The
 * keyboard and touch probes use the same existing entry and exercise the real
 * save/history controls rather than a synthetic click.
 */

const fs = require("fs");
const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

const NEWS = "news";
const MOBILE = { width: 390, height: 844 };

async function createEntry(api, title) {
	const created = await api.post("/api/entries/create.php", {
		collection: NEWS,
		title,
		status: "draft",
	});
	expect(created.status, JSON.stringify(created.body)).toBe(201);
	const list = await api.get(`/api/entries/index.php?collection=${NEWS}`);
	const entry = list.body.data.entries.find((item) => item.title === title);
	expect(entry, `entry ${title} is listed`).toBeTruthy();
	return entry.id;
}

async function openEditor(page, entryId) {
	await panel.goto(page, `#/collections/${NEWS}/entries/${entryId}`);
	await expect(page.locator("#field-title")).toBeVisible();
	await expect(page.locator("#save-entry-btn")).toBeVisible();
}

async function saveWithKeyboard(page) {
	await page.locator("#save-entry-btn").focus();
	const [response] = await Promise.all([
		page.waitForResponse(
			(res) =>
				res.url().includes("/api/entries/update.php") &&
				res.request().method() === "POST",
		),
		page.keyboard.press("Enter"),
	]);
	expect(response.ok(), "the keyboard save answered successfully").toBe(true);
	await panel.waitForToast(page);
}

async function openHistoryWithKeyboard(page) {
	const history = page.locator('[data-action="openRevisionHistory"]');
	await history.focus();
	await page.keyboard.press("Enter");
	await expect(page.locator("#revision-history-modal")).toBeVisible();
}

test.describe("PANELUI-21 mobile editor actions", () => {
	test("actions fit the mobile header and keyboard save/history work", async ({
		page,
		api,
		sweep,
	}, testInfo) => {
		await page.setViewportSize(MOBILE);
		const title = panel.unique("E2E Mobile keyboard");
		const entryId = await createEntry(api, title);
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", {
				collection: NEWS,
				entryId,
			});
		});
		await openEditor(page, entryId);

		const geometry = await page.locator(".editor-header").evaluate((header) => {
			const rect = (selector) => {
				const box = header.querySelector(selector).getBoundingClientRect();
				return { left: box.left, right: box.right, top: box.top, bottom: box.bottom };
			};
			return {
				clientWidth: header.clientWidth,
				scrollWidth: header.scrollWidth,
				height: header.getBoundingClientRect().height,
				save: rect("#save-entry-btn"),
				history: rect('[data-action="openRevisionHistory"]'),
			};
		});
		const geometryPath = testInfo.outputPath("mobile-geometry-after.json");
		fs.writeFileSync(geometryPath, JSON.stringify(geometry, null, 2));
		await testInfo.attach("mobile-geometry-after", {
			path: geometryPath,
			contentType: "application/json",
		});
		const screenshotPath = testInfo.outputPath("mobile-after.png");
		await page.screenshot({ path: screenshotPath, fullPage: true });
		await testInfo.attach("mobile-after", {
			path: screenshotPath,
			contentType: "image/png",
		});
		expect(
			geometry.scrollWidth,
			`hidden horizontal overflow: ${JSON.stringify(geometry)}`,
		).toBeLessThanOrEqual(geometry.clientWidth + 1);
		for (const box of [geometry.save, geometry.history]) {
			expect(box.left).toBeGreaterThanOrEqual(0);
			expect(box.right).toBeLessThanOrEqual(MOBILE.width);
			expect(box.top).toBeGreaterThanOrEqual(0);
			expect(box.bottom).toBeLessThanOrEqual(MOBILE.height);
		}

		await page.fill("#field-title", `${title} saved`);
		await saveWithKeyboard(page);
		const show = await api.get(
			`/api/entries/show.php?collection=${NEWS}&entryId=${entryId}`,
		);
		expect(show.body.data.entry.fields.title ?? show.body.data.entry.title).toBe(
			`${title} saved`,
		);
		await openHistoryWithKeyboard(page);
	});

	test("touch save and history use the visible mobile actions", async ({
		browser,
		api,
		sweep,
		probe,
	}) => {
		const title = panel.unique("E2E Mobile touch");
		const entryId = await createEntry(api, title);
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", {
				collection: NEWS,
				entryId,
			});
		});
		const { context, page } = await panel.openAs(browser, "admin", {
			viewport: MOBILE,
			hasTouch: true,
			isMobile: true,
		});
		probe.attach(page);
		try {
			await openEditor(page, entryId);
			await page.fill("#field-title", `${title} touched`);
			const [response] = await Promise.all([
				page.waitForResponse(
					(res) =>
						res.url().includes("/api/entries/update.php") &&
						res.request().method() === "POST",
				),
				page.locator("#save-entry-btn").tap(),
			]);
			expect(response.ok(), "the touch save answered successfully").toBe(true);
			await panel.waitForToast(page);
			const show = await api.get(
				`/api/entries/show.php?collection=${NEWS}&entryId=${entryId}`,
			);
			expect(show.body.data.entry.fields.title ?? show.body.data.entry.title).toBe(
				`${title} touched`,
			);
			await page.locator('[data-action="openRevisionHistory"]').tap();
			await expect(page.locator("#revision-history-modal")).toBeVisible();
		} finally {
			await context.close();
		}
	});

	test("the mobile hook does not change desktop geometry", async ({
		page,
		api,
		sweep,
	}) => {
		await page.setViewportSize({ width: 1280, height: 900 });
		const title = panel.unique("E2E Desktop geometry");
		const entryId = await createEntry(api, title);
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", {
				collection: NEWS,
				entryId,
			});
		});
		await openEditor(page, entryId);
		const snapshot = () =>
			page.locator(".editor-header").evaluate((header) => {
				const rect = (element) => {
					const box = element.getBoundingClientRect();
					return [box.x, box.y, box.width, box.height];
				};
				const actions = header.querySelector("#save-entry-btn").parentElement;
				return {
					header: rect(header),
					actions: rect(actions),
					controls: [...actions.querySelectorAll("button, a")].map(rect),
				};
			});
		const withMobileHook = await snapshot();
		await page.locator(".editor-header-actions").evaluate((element) => {
			element.classList.remove("editor-header-actions");
		});
		expect(await snapshot()).toEqual(withMobileHook);
	});
});
