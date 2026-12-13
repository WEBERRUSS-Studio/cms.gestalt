/**
 * Usage scenario: two editors, one field — Decision 0063 § 2 on the wire.
 *
 * The contract PR made the conflict machine-visible (409 + conflict fields +
 * fresh claim); this spec walks the decided surface in the panel: the dialog
 * with its three answers, keyboard-only (Escape is "Keep editing", Tab cycles,
 * Enter confirms), the field marking that survives the dialog and clears on
 * edit, and the two resolutions that change what lands on disk.
 *
 * Two sessions are two browser contexts (admin + redakteur) carrying separate
 * storage states — the same shape as a real two-editor collision. Both load
 * the record BEFORE either saves, so the second writer holds the stale claim.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

const NEWS = "news";

/** Create an entry over the API and return its id (the panel creates published). */
async function createEntry(api, title) {
	const created = await api.post("/api/entries/create.php", {
		collection: NEWS,
		title,
		status: "draft",
	});
	expect(created.status, JSON.stringify(created.body)).toBe(201);
	const list = await api.get(`/api/entries/index.php?collection=${NEWS}`);
	const entry = list.body.data.entries.find((e) => e.title === title);
	expect(entry, `entry ${title} is listed`).toBeTruthy();
	return entry.id;
}

/** Load the entry editor in a session and wait until the form is live. */
async function openEditor(page, entryId) {
	await panel.goto(page, `#/collections/${NEWS}/entries/${entryId}`);
	await expect(page.locator("#field-title")).toBeVisible();
	await expect(page.locator("#save-entry-btn")).toBeVisible();
}

/** The conflict dialog is up, keyboard focus sits on the safe answer. */
async function expectConflictDialog(page, field) {
	const dialog = page.locator("#conflict-dialog");
	await expect(dialog).toBeVisible();
	await expect(page.locator("#conflict-title")).toContainText(/conflict/i);
	await expect(page.locator("#conflict-message")).toContainText(field);
	// The default focus is "Keep editing" — losing local work must never be
	// the accidental answer (0063 § 2).
	const focused = await page.evaluate(() => document.activeElement?.id);
	expect(focused).toBe("conflict-keep");
}

test.describe("Save conflicts (Decision 0063)", () => {
	test("the second editor meets the dialog; Keep editing marks the field", async ({
		page,
		browser,
		api,
		sweep,
	}) => {
		const title = panel.unique("E2E Conflict");
		const entryId = await createEntry(api, title);
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", {
				collection: NEWS,
				entryId,
			});
		});

		// Both sessions load the record before either saves.
		await openEditor(page, entryId);
		const second = await panel.openAs(browser, "redakteur");
		try {
			await openEditor(second.page, entryId);

			// The first writer saves — the token moves on.
			await page.fill("#field-title", `${title} — first`);
			await page.click("#save-entry-btn");
			await panel.waitForToast(page);

			// The second writer saves with the claim it loaded: 409.
			await second.page.fill("#field-title", `${title} — second`);
			await second.page.click("#save-entry-btn");
			await expectConflictDialog(second.page, "title");

			// Keyboard-only: Escape is "Keep editing".
			await second.page.keyboard.press("Escape");
			await expect(second.page.locator("#conflict-dialog")).toBeHidden();

			// The conflicting field keeps its marker after the dialog closes.
			await expect(
				second.page.locator('#entry-form .form-field.field-conflict [name="title"]'),
			).toBeVisible();

			// Editing the field clears the marker.
			await second.page.fill("#field-title", `${title} — edited`);
			await expect(
				second.page.locator("#entry-form .form-field.field-conflict"),
			).toHaveCount(0);

			// The local edits are still there — nothing was reloaded.
			expect(
				(await second.page.inputValue("#field-title")).trim(),
			).toBe(`${title} — edited`);
		} finally {
			await second.context.close();
		}
	});

	test("Load their version discards the local edits", async ({
		page,
		browser,
		api,
		sweep,
	}) => {
		const title = panel.unique("E2E Conflict");
		const entryId = await createEntry(api, title);
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", {
				collection: NEWS,
				entryId,
			});
		});

		await openEditor(page, entryId);
		const second = await panel.openAs(browser, "redakteur");
		try {
			await openEditor(second.page, entryId);

			await page.fill("#field-title", `${title} — theirs`);
			await page.click("#save-entry-btn");
			await panel.waitForToast(page);

			await second.page.fill("#field-title", `${title} — mine`);
			await second.page.click("#save-entry-btn");
			await expectConflictDialog(second.page, "title");

			// Keyboard-only: Tab reaches "Load their version", Enter opens it;
			// the confirm dialog then asks before discarding local work.
			await second.page.keyboard.press("Tab");
			await second.page.keyboard.press("Enter");
			await expect(second.page.locator("#confirm-dialog")).toBeVisible();
			await expect(second.page.locator("#confirm-message")).toContainText(
				/discard/i,
			);
			// The safe default is Cancel — Tab reaches Confirm, Enter accepts.
			await second.page.keyboard.press("Tab");
			await second.page.keyboard.press("Enter");

			// The record reloads: the server's value is on screen, the local
			// edit is gone (0063 § 2: loading theirs discards local work).
			await expect
				.poll(async () => (await second.page.inputValue("#field-title")).trim(), {
					timeout: 10000,
				})
				.toBe(`${title} — theirs`);

			const show = await api.get(
				`/api/entries/show.php?collection=${NEWS}&entryId=${entryId}`,
			);
			expect(show.body.data.entry.title).toBe(`${title} — theirs`);
		} finally {
			await second.context.close();
		}
	});

	test("Overwrite their changes makes the local version win", async ({
		page,
		browser,
		api,
		sweep,
	}) => {
		const title = panel.unique("E2E Conflict");
		const entryId = await createEntry(api, title);
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", {
				collection: NEWS,
				entryId,
			});
		});

		await openEditor(page, entryId);
		const second = await panel.openAs(browser, "redakteur");
		try {
			await openEditor(second.page, entryId);

			await page.fill("#field-title", `${title} — theirs`);
			await page.click("#save-entry-btn");
			await panel.waitForToast(page);

			await second.page.fill("#field-title", `${title} — overwrite`);
			await second.page.click("#save-entry-btn");
			await expectConflictDialog(second.page, "title");

			// Keyboard-only: two Tabs reach "Overwrite their changes", Enter.
			// The retry carries the 409's fresh claim, so it lands.
			await second.page.keyboard.press("Tab");
			await second.page.keyboard.press("Tab");
			await second.page.keyboard.press("Enter");
			await panel.waitForToast(second.page);

			const show = await api.get(
				`/api/entries/show.php?collection=${NEWS}&entryId=${entryId}`,
			);
			expect(show.body.data.entry.title).toBe(`${title} — overwrite`);
		} finally {
			await second.context.close();
		}
	});

	test("the page editor meets the same dialog", async ({
		page,
		browser,
		api,
		sweep,
	}) => {
		const slug = panel.unique("e2e-konflikt");
		const created = await api.post("/api/pages/create.php", {
			slug,
			title: `E2E ${slug}`,
			template: "default",
		});
		expect(created.status, JSON.stringify(created.body)).toBeLessThan(400);
		sweep.push(async () => {
			await api.del("/api/pages/delete.php", { _slug: slug });
		});

		// Both sessions open the page editor before either saves.
		await panel.goto(page, `#/pages/${slug}`);
		await expect(page.locator("#field-title")).toBeVisible();
		const second = await panel.openAs(browser, "redakteur");
		try {
			await panel.goto(second.page, `#/pages/${slug}`);
			await expect(second.page.locator("#field-title")).toBeVisible();

			await page.fill("#field-title", `${slug} — theirs`);
			await page.click("#save-page-btn");
			await panel.waitForToast(page);

			await second.page.fill("#field-title", `${slug} — mine`);
			await second.page.click("#save-page-btn");
			await expectConflictDialog(second.page, "title");

			// Keep editing: the page keeps its local edits, autosave (when the
			// page carries a block editor) stays paused until a save succeeds.
			await second.page.keyboard.press("Escape");
			await expect(second.page.locator("#conflict-dialog")).toBeHidden();
			expect(
				(await second.page.inputValue("#field-title")).trim(),
			).toBe(`${slug} — mine`);
		} finally {
			await second.context.close();
		}
	});
});
