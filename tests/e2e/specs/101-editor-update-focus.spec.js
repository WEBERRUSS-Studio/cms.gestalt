/**
 * PANELUI-23: successful asynchronous editor updates keep the keyboard
 * continuation point. The probes use the real blueprint config, entry Save
 * and page autosave paths; geometry is measured at the PANELUI-21 mobile hook.
 */

const fs = require("fs");
const path = require("path");
const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const cfg = require("../lib/config");

const NEWS = "news";
const MOBILE = { width: 390, height: 844 };

async function focusState(page) {
	return page.evaluate(() => ({
		id: document.activeElement?.id || null,
		action: document.activeElement?.getAttribute?.("data-action") || null,
		params: document.activeElement?.getAttribute?.("data-params") || null,
		insideConfig: Boolean(
			document.activeElement?.closest?.(".field-config-panel"),
		),
		insideEditor: Boolean(document.activeElement?.closest?.(".editor-container")),
	}));
}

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

function pageDir(slug) {
	const match = fs
		.readdirSync(path.join(cfg.INSTANCE_DIR, "content"))
		.find((name) => name.endsWith(`.${slug}`));
	expect(match, `no directory for ${slug}`).toBeTruthy();
	return path.join(cfg.INSTANCE_DIR, "content", match);
}

test.describe("PANELUI-23 editor update focus", () => {
	test("the measured Tab path keeps focus on the blueprint Update button", async ({
		page,
		api,
		sweep,
	}) => {
		const name = panel.unique("e2e-focus-blueprint");
		const created = await api.post("/api/collections/create.php", {
			name,
			title: name,
			template: "default",
			fields: "title,content",
		});
		expect(created.status, JSON.stringify(created.body)).toBeLessThan(400);
		sweep.push(async () => {
			await api.del("/api/collections/delete.php", { name });
		});

		await panel.goto(page, `#/collections/${name}/blueprint`);
		const label = page.locator("#config-label").first();
		await expect(label).toBeVisible();
		await label.focus();
		await label.fill("Keyboard focus");

		let tabs = 0;
		let reached = false;
		for (let index = 0; index < 35; index += 1) {
			await page.keyboard.press("Tab");
			tabs += 1;
			const action = await page.evaluate(
				() => document.activeElement?.getAttribute?.("data-action") || null,
			);
			if (action === "updateField") {
				reached = true;
				break;
			}
		}
		expect(reached, `Update was not reached by Tab (tabs=${tabs})`).toBe(true);
		expect(tabs).toBe(15);
		const before = await focusState(page);
		expect(before.action).toBe("updateField");

		await page.keyboard.press("Enter");
		await panel.waitForToast(page);
		await expect
			.poll(() => focusState(page))
			.toMatchObject({
				action: "updateField",
				params: before.params,
				insideConfig: true,
			});

		// The restored button is a real second keyboard action, not just a
		// focus assertion: Enter runs the same update again and emits a toast.
		const toastCount = await page.locator(".toast").count();
		await page.keyboard.press("Enter");
		await expect
			.poll(() => page.locator(".toast").count())
			.toBeGreaterThan(toastCount);
	});

	test("mobile entry Save restores focus and keeps the PANELUI-21 geometry", async ({
		page,
		api,
		sweep,
	}, testInfo) => {
		await page.setViewportSize(MOBILE);
		const title = panel.unique("E2E focus mobile");
		const entryId = await createEntry(api, title);
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", {
				collection: NEWS,
				entryId,
			});
		});
		await panel.goto(page, `#/collections/${NEWS}/entries/${entryId}`);
		await expect(page.locator("#field-title")).toBeVisible();
		await expect(page.locator("#save-entry-btn")).toBeVisible();

		const geometry = await page.locator(".editor-header").evaluate((header) => {
			const rect = (selector) => {
				const box = header.querySelector(selector).getBoundingClientRect();
				return {
					left: box.left,
					right: box.right,
					top: box.top,
					bottom: box.bottom,
				};
			};
			return {
				clientWidth: header.clientWidth,
				scrollWidth: header.scrollWidth,
				height: header.getBoundingClientRect().height,
				save: rect("#save-entry-btn"),
				history: rect('[data-action="openRevisionHistory"]'),
			};
		});
		const geometryPath = testInfo.outputPath("mobile-focus-geometry.json");
		fs.writeFileSync(geometryPath, JSON.stringify(geometry, null, 2));
		await testInfo.attach("mobile-focus-geometry", {
			path: geometryPath,
			contentType: "application/json",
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
		const save = page.locator("#save-entry-btn");
		await save.focus();
		const firstResponse = page.waitForResponse(
			(res) =>
				res.url().includes("/api/entries/update.php") &&
				res.request().method() === "POST",
		);
		await page.keyboard.press("Enter");
		expect((await firstResponse).ok(), "the first keyboard save succeeded").toBe(
			true,
		);
		await panel.waitForToast(page);
		await expect.poll(() => focusState(page)).toMatchObject({
			id: "save-entry-btn",
			insideEditor: true,
		});

		// A second Enter must reach the same Save button and issue the second
		// update; a focus drop to body would leave this request unanswered.
		const secondResponse = page.waitForResponse(
			(res) =>
				res.url().includes("/api/entries/update.php") &&
				res.request().method() === "POST",
		);
		await page.keyboard.press("Enter");
		expect((await secondResponse).ok(), "the second keyboard save succeeded").toBe(
			true,
		);
		await expect.poll(() => focusState(page)).toMatchObject({
			id: "save-entry-btn",
			insideEditor: true,
		});
	});

	test("background page autosave does not steal the current editor focus", async ({
		page,
		api,
		sweep,
	}) => {
		const slug = panel.unique("e2e-focus-autosave");
		const created = await api.post("/api/pages/create.php", {
			slug,
			title: "Autosave focus",
			template: "default",
			content: "before",
		});
		expect(created.status, JSON.stringify(created.body)).toBeLessThan(400);
		sweep.push(async () => {
			await api.del("/api/pages/delete.php", { _slug: slug });
		});

		// The legacy block editor is the autosave owner. The fixture removes
		// only the isolated instance's default blueprint; no project content is
		// touched. Its plain content migrates into one real text block.
		fs.rmSync(path.join(pageDir(slug), "_fields.yml"));
		await panel.goto(page, `#/pages/${slug}`);
		const block = page.locator(".block-inline-textarea").first();
		await expect(block).toBeVisible();
		const title = page.locator("#field-title");
		const response = page.waitForResponse(
			(res) =>
				res.url().includes("/api/pages/update.php") &&
				res.request().method() === "POST",
		);
		await block.fill("after");
		await title.focus();
		expect((await response).ok(), "the background autosave succeeded").toBe(true);
		await expect(page.locator("#autosave-status")).toHaveClass(/autosave-saved/);
		expect(await page.evaluate(() => document.activeElement?.id)).toBe(
			"field-title",
		);
	});
});
