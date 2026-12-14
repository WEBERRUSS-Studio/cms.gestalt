/**
 * Usage scenario: an editor clicks a focus point into an image field (EDT-03,
 * Decision 0077) — the crop anchor for cover presets, stored on the entry.
 *
 * The value grammar this spec walks is the additive one the decision names:
 * an image field holds the bare path or the JSON shape
 * {"path": …, "focus": [x, y]} with 0..1 coordinates. The panel's whole crop
 * UI is a click on the preview; the saved entry answers the focus through
 * the fields map (the editor's own values) while the top-level wire field
 * stays the path it always was — both shapes are asserted here.
 *
 * No GD is needed and none is assumed: the round trip is value machinery.
 * The generation leg lives in tests/core/files/ImageVariantsTest.php, whose
 * arms hold with and without GD.
 *
 * The `probe` fixture of ../fixtures.js fails the test on any console error.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

const COLLECTION = "events";

/** A real SVG (uploads allow svg) — the browser preview loads it without GD. */
const SVG_BYTES =
	'<svg xmlns="http://www.w3.org/2000/svg" width="80" height="60">' +
	'<rect width="80" height="60" fill="#2563eb"/></svg>';

test.describe("Image field focus (EDT-03)", () => {
	test("a click on the preview round-trips the focus through the save", async ({
		page,
		api,
		sweep,
	}) => {
		const name = panel.unique("e2e-focus") + ".svg";
		const uploaded = await page.request.post("/api/files/upload.php", {
			multipart: {
				file: { name, mimeType: "image/svg+xml", buffer: Buffer.from(SVG_BYTES) },
			},
			headers: { "X-CSRF-Token": await api.token() },
		});
		expect(uploaded.status(), JSON.stringify(await uploaded.json())).toBeLessThan(400);
		const uploadedBody = await uploaded.json();
		const portable = uploadedBody.data.url; // /uploads/<name>
		sweep.push(async () => {
			await api.post("/api/files/delete.php", { _filename: uploadedBody.data.filename });
		});

		const title = panel.unique("e2e-fokus");
		await panel.goto(page, `#/collections/${COLLECTION}/entries/new`);
		await page.fill("#field-title", title);
		await page.fill("#field-image", portable);

		// The preview reacts to the typed path (the input delegation) — the
		// click surface only exists once an image is resolvable.
		const preview = page.locator("#field-image-preview");
		await expect(preview).toBeVisible();
		await expect(preview.locator("img")).toBeVisible();

		// One click, off-centre into the 80×60 preview: that is the crop
		// anchor. The marker answers in the panel immediately.
		await preview.click({ position: { x: 60, y: 40 } });
		const marker = preview.locator(".focus-marker");
		await expect(marker).toBeVisible();

		const entered = JSON.parse(await page.inputValue("#field-image"));
		expect(entered.path).toBe(portable);
		expect(entered.focus).toHaveLength(2);
		for (const coordinate of entered.focus) {
			expect(coordinate).toBeGreaterThanOrEqual(0);
			expect(coordinate).toBeLessThanOrEqual(1);
		}

		await page.click("#save-entry-btn");
		await panel.waitForToast(page);

		const list = await (
			await page.request.get(`/api/entries/index.php?collection=${COLLECTION}`)
		).json();
		const entry = list.data.entries.find((e) => e.title === title);
		expect(entry, `entry "${title}" is listed`).toBeTruthy();
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", { collection: COLLECTION, entryId: entry.id });
		});

		const shown = await (await page.request.get(`/api/entries/show.php?collection=${COLLECTION}&entryId=${entry.id}`)).json();
		// The top-level wire field stays the path (Decision 0077 rule 5);
		// the fields map carries the full value the editor entered.
		expect(shown.data.entry.image).toBe(portable);
		const stored = JSON.parse(shown.data.entry.fields.image);
		expect(stored.path).toBe(portable);
		expect(stored.focus).toEqual(entered.focus);

		// Re-opening the form renders the marker — the focus is not a
		// one-session scratch, it rides the stored value.
		await panel.goto(page, `#/collections/${COLLECTION}/entries/${entry.id}`);
		await page.reload();
		await expect(page.locator("#field-image-preview .focus-marker")).toBeVisible();
	});

	test("a bare path value keeps the old shape — the marker stays hidden", async ({
		page,
		api,
		sweep,
	}) => {
		const title = panel.unique("e2e-bare");
		await panel.goto(page, `#/collections/${COLLECTION}/entries/new`);
		await page.fill("#field-title", title);
		await page.fill("#field-image", "/uploads/never-uploaded.png");

		const marker = page.locator("#field-image-preview .focus-marker");
		// The marker ships hidden for a bare path — only a click creates
		// the JSON shape. (The preview itself also hides when the file
		// fails to load; the load-error capture is the old contract.)
		await expect(marker).toBeHidden();

		await page.click("#save-entry-btn");
		await panel.waitForToast(page);

		const list = await (
			await page.request.get(`/api/entries/index.php?collection=${COLLECTION}`)
		).json();
		const entry = list.data.entries.find((e) => e.title === title);
		expect(entry, `entry "${title}" is listed`).toBeTruthy();
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", { collection: COLLECTION, entryId: entry.id });
		});

		const shown = await (await page.request.get(`/api/entries/show.php?collection=${COLLECTION}&entryId=${entry.id}`)).json();
		expect(shown.data.entry.image).toBe("/uploads/never-uploaded.png");
	});
});
