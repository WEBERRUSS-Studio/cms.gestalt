/**
 * Usage scenario: the file picker inside a form field reaches the uploads tree.
 *
 * Task E30. The picker used to list only the top level of uploads. The studio
 * originals live in a subfolder (uploads/studio/, decision B12), so a redactor
 * could not reach the frontpage assets from a form at all.
 *
 * Contracts read from the endpoints, not assumed:
 * - /api/files/index.php takes `subdir` and returns `folders` plus `files`,
 *   each file carrying a portable `url` that already contains the subfolder.
 * - /api/files/upload.php takes `subdir` (single segment, validated).
 * - /api/files/folders.php creates a folder, folder-delete.php removes it.
 * - Traversal shapes (`..`, `../..`, `studio/../../etc`) are refused by the
 *   endpoint with 400 — the containment decision stays on the server.
 *
 * The `probe` fixture of ../fixtures.js fails the test on any console error.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

/**
 * The collection whose blueprint declares an image field. The seed creates it
 * when the instance's content does not carry it (SEED_COLLECTIONS in
 * ../lib/content.js), so this spec runs in a project checkout too.
 */
const COLLECTION = "events";

function pickerItems(page) {
	return page.locator("#file-picker-grid .file-item:visible");
}

function folderTiles(page) {
	return page.locator("#file-picker-grid .file-folder-item:visible");
}

function itemNamed(page, name) {
	return page.locator("#file-picker-grid .file-item").filter({ hasText: name }).first();
}

test.describe("File picker in a form field", () => {
	test("the picker lists folders and reaches a file inside one", async ({
		page,
		api,
		sweep,
	}) => {
		const folder = panel.unique("e2e-medien");
		const created = await api.post("/api/files/folders.php", { name: folder, subdir: "" });
		expect(created.status, JSON.stringify(created.body)).toBeLessThan(400);
		sweep.push(async () => {
			await api.post("/api/files/folder-delete.php", { path: folder, recursive: "1" });
		});

		// An image inside the folder — the thing the picker must be able to reach.
		// The endpoint consumes a real multipart upload ($_FILES['file']), so this
		// goes through Playwright's multipart form support, not a JSON post.
		const uploaded = await page.request.post(`/api/files/upload.php?subdir=${folder}`, {
			multipart: {
				file: {
					name: "e2e-cover.svg",
					mimeType: "image/svg+xml",
					buffer: Buffer.from(
						'<svg xmlns="http://www.w3.org/2000/svg" width="8" height="8"><rect width="8" height="8" fill="#c6ffd5"/></svg>',
					),
				},
			},
			headers: { "X-CSRF-Token": await api.token() },
		});
		expect(uploaded.status(), await uploaded.text()).toBeLessThan(400);
		const listed = await api.get(`/api/files/index.php?subdir=${folder}`);
		const file = (listed.body.data?.files || [])[0];
		expect(file, "the upload landed in the folder").toBeTruthy();
		expect(file.url, "the endpoint reports the portable url including the folder")
			.toContain(`/uploads/${folder}/`);

		await panel.goto(page, `#/collections/${COLLECTION}/entries/new`);
		const field = page.locator("#field-image");
		await expect(field).toBeVisible({ timeout: 15000 });

		await page.locator('[data-action="browseFiles"]').click();
		const grid = page.locator("#file-picker-grid");
		await expect(grid).toBeVisible({ timeout: 15000 });

		// The folder is offered, the file inside it is not yet visible.
		await expect(folderTiles(page).filter({ hasText: folder })).toBeVisible();
		await expect(itemNamed(page, file.filename)).toHaveCount(0);

		await folderTiles(page).filter({ hasText: folder }).click();
		await expect(itemNamed(page, file.filename)).toBeVisible({ timeout: 15000 });

		// The path bar names the directory that is listed.
		await expect(page.locator(".file-picker-path")).toContainText(folder);

		await itemNamed(page, file.filename).click();
		await expect(field).toHaveValue(new RegExp(`/uploads/${folder}/${file.filename.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")}`));
		await expect(page.locator("#file-picker-modal")).toHaveCount(0);
	});

	test("the path bar navigates back to the uploads root", async ({ page, api, sweep }) => {
		const folder = panel.unique("e2e-pfad");
		const created = await api.post("/api/files/folders.php", { name: folder, subdir: "" });
		expect(created.status, JSON.stringify(created.body)).toBeLessThan(400);
		sweep.push(async () => {
			await api.post("/api/files/folder-delete.php", { path: folder, recursive: "1" });
		});

		await panel.goto(page, `#/collections/${COLLECTION}/entries/new`);
		await expect(page.locator("#field-image")).toBeVisible({ timeout: 15000 });
		await page.locator('[data-action="browseFiles"]').click();
		await expect(page.locator("#file-picker-grid")).toBeVisible({ timeout: 15000 });

		const rootFiles = await pickerItems(page).count();
		expect(rootFiles, "the root listing shows files").toBeGreaterThan(0);

		await folderTiles(page).filter({ hasText: folder }).click();
		await expect(page.locator(".file-picker-path")).toContainText(folder);

		await page.locator(".file-picker-path-segment").first().click();
		await expect(page.locator("#file-picker-grid")).toBeVisible();
		await expect(pickerItems(page)).toHaveCount(rootFiles);
		// The current segment is not a button any more — it is where you are.
		const current = page.locator(".file-picker-path-segment.is-current");
		await expect(current).toHaveCount(0);
	});

	test("a traversal attempt never leaves the uploads tree", async ({ page }) => {
		await panel.goto(page, `#/collections/${COLLECTION}/entries/new`);
		await expect(page.locator("#field-image")).toBeVisible({ timeout: 15000 });
		await page.locator('[data-action="browseFiles"]').click();
		await expect(page.locator("#file-picker-grid")).toBeVisible({ timeout: 15000 });

		const before = await pickerItems(page).count();

		// The panel guard refuses these before they are ever sent.
		for (const shape of ["..", "../..", "studio/../../etc", "%2e%2e"]) {
			await page.evaluate((dir) => window.openFilePickerDir(dir), shape);
		}

		await expect(pickerItems(page)).toHaveCount(before);
		await expect(page.locator(".file-picker-path")).toContainText("Uploads");
		const state = await page.evaluate(() => window.store.get("filePickerDir"));
		expect(state, "the picker never leaves the root").toBe("");

		// And the endpoint refuses them too — the decision is not panel-side only.
		for (const shape of ["..", "../..", "studio/../../etc"]) {
			const res = await page.request.get(`/api/files/index.php?subdir=${encodeURIComponent(shape)}`);
			expect(res.status(), `subdir ${shape} must not be served`).toBe(400);
		}
	});
});
