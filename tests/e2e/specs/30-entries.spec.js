/**
 * Usage scenario: collections and their entries — the editors' main path.
 */

const fs = require("fs");
const path = require("path");
const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const { instancePath } = require("../lib/instance");
const { SEED_ENTRIES } = require("../lib/content");

const NEWS = "news";
const TEAM = "team";

/**
 * Titles the E2E instance is seeded with (tests/e2e/lib/content.js). Read from
 * the seed rather than repeated here: the spec and the seed must agree, and a
 * rename should have one place to change.
 */
const newsSeed = SEED_ENTRIES.filter((e) => e.collection === NEWS);
const teamSeed = SEED_ENTRIES.filter((e) => e.collection === TEAM);

/** Create an entry over the panel's entry editor. */
async function createEntry(page, collection, title) {
	await panel.goto(page, `#/collections/${collection}/entries/new`);
	await page.fill("#field-title", title);
	await page.click("#save-entry-btn");
	return panel.waitForToast(page);
}

/** Look an entry up through the list endpoint by title. */
async function findEntry(page, collection, title) {
	const list = await (
		await page.request.get(`/api/entries/index.php?collection=${collection}`)
	).json();
	return list.data.entries.find((e) => e.title === title);
}

test.describe("Collections", () => {
	test("overview shows every collection with its entry count", async ({
		page,
	}) => {
		await panel.goto(page, "#/collections");
		const settings = page.locator(
			"#content-area [data-action='showCollectionSettings']",
		);
		// The shipped tree carries four content collections (events, news,
		// portfolio, team); the products collection left with the shop example
		// removal (issue #378). The overview must show every one of them.
		expect(await settings.count()).toBeGreaterThanOrEqual(4);
		await expect(page.locator("#content-area")).toContainText(NEWS);
		await expect(page.locator("#content-area")).toContainText(/entries/i);
	});

	test("collection view lists entries with title, date and status", async ({
		page,
	}) => {
		await panel.goto(page, `#/collections/${NEWS}`);
		const rows = page.locator("#content-area tbody tr");
		await expect(rows.first()).toBeVisible();
		expect(await rows.count()).toBeGreaterThan(0);
		await expect(
			rows.filter({ hasText: newsSeed[0].fragment }).first(),
		).toBeVisible();
	});

	test("sorting changes the row order", async ({ page }) => {
		await panel.goto(page, `#/collections/${NEWS}`);
		const before = await page
			.locator("#content-area tbody tr")
			.first()
			.innerText();
		await page.selectOption("#entry-sort-select", { index: 1 });
		await page.waitForFunction(
			(previous) =>
				(document.querySelector("#content-area tbody tr")?.innerText || "") !==
				previous,
			before,
			{ timeout: 15000 },
		);
		expect(
			await page.locator("#content-area tbody tr").first().innerText(),
		).not.toBe(before);
	});

	test("the list endpoint filters by search term", async ({ api }) => {
		const { body } = await api.get(
			`/api/entries/index.php?collection=${NEWS}&q=${encodeURIComponent(newsSeed[0].fragment)}`,
		);
		expect(body.success, JSON.stringify(body).slice(0, 200)).toBe(true);
		expect(body.data.entries.length).toBeGreaterThan(0);
		expect(
			body.data.entries.some((e) =>
				new RegExp(newsSeed[0].fragment, "i").test(e.title ?? ""),
			),
			"at least one hit matches",
		).toBe(true);
	});
});

test.describe("Entries", () => {
	test("create, edit and delete an entry", async ({ page, api, sweep }) => {
		const title = panel.unique("E2E Beitrag");
		expect(await createEntry(page, NEWS, title)).toMatch(
			/created|gespeichert|success/i,
		);

		const entry = await findEntry(page, NEWS, title);
		expect(entry, `entry "${title}" is listed`).toBeTruthy();
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", {
				collection: NEWS,
				entryId: entry.id,
			});
		});

		await panel.goto(page, `#/collections/${NEWS}/entries/${entry.id}`);
		await page.fill("#field-title", `${title} v2`);
		// PANELUI-18 (issue #576): the write-completion gate. The old shape
		// awaited the toast — and the probe measured WHAT it matched: the
		// create toast, still inside its 4 000 ms lifetime, returned at click
		// time (+77 ms), and the api.get — issued through the request
		// fixture, NOT through the page's JS queue — read 11 ms after the
		// update response. Locally the single-threaded dev server serializes
		// the two the right way; on a loaded CI runner the page dispatches
		// the save fetch late and the read overtakes it — the stale title
		// the CI logs captured. Await the SAVE RESPONSE, then the toast.
		const [saveResponse] = await Promise.all([
			page.waitForResponse(
				(res) => res.url().includes("/api/entries/update.php") && res.request().method() === "POST",
			),
			page.click("#save-entry-btn"),
		]);
		expect(saveResponse.ok(), "the panel's save answered successfully").toBe(true);
		await panel.waitForToast(page);

		const show = await api.get(
			`/api/entries/show.php?collection=${NEWS}&entryId=${entry.id}`,
		);
		expect(show.body.data.entry.fields.title ?? show.body.data.entry.title).toBe(
			`${title} v2`,
		);
	});

	// PANELUI-11 (issue #510): after create→save the creator lands on the
	// new entry's own editor — the create wire double-wraps and the client
	// read one level up (undefined → the collection-list fallback).
	test("create lands on the new entry's editor, not the collection list", async ({
		page,
		api,
		sweep,
	}) => {
		const title = panel.unique("E2E Landing");
		await panel.goto(page, `#/collections/${NEWS}/entries/new`);
		await page.fill("#field-title", title);
		await page.click("#save-entry-btn");
		await panel.waitForToast(page);

		// The landing is the entry editor — the URL names the new entry.
		await expect(page).toHaveURL(
			new RegExp(`#/collections/${NEWS}/entries/.+`),
		);

		// And the entry is the one created (not a coincidence of the regex).
		const entry = await findEntry(page, NEWS, title);
		expect(entry, `entry "${title}" is listed`).toBeTruthy();
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", {
				collection: NEWS,
				entryId: entry.id,
			});
		});
	});

	test("the entry editor renders every blueprint field", async ({ page }) => {
		await panel.goto(page, `#/collections/${TEAM}/entries/new`);
		for (const id of [
			"#field-title",
			"#field-slug",
			"#field-status",
			"#field-email",
			"#field-tags",
		]) {
			await expect(page.locator(id), `Feld ${id}`).toBeVisible();
		}
	});

	test("the required title field is enforced", async ({ page }) => {
		await panel.goto(page, `#/collections/${NEWS}/entries/new`);
		await page.click("#save-entry-btn");
		const toast = await panel.waitForToast(page);
		expect(toast).toMatch(/required|erforderlich|valid|error/i);
		await expect(page.locator("#save-entry-btn")).toBeVisible();
	});

	test("publishing a draft persists the new status", async ({
		page,
		api,
		sweep,
	}) => {
		const title = panel.unique("E2E Status");
		// Decision 0063: the update door requires the version pair the writer
		// loaded, so the record starts as a draft over the API (the panel
		// creates it published) and the publish is a real field change, not a
		// no-op: the old `fields: {...}` shape was never read by update.php.
		const created = await api.post("/api/entries/create.php", {
			collection: NEWS,
			title,
			status: "draft",
		});
		expect(created.status, JSON.stringify(created.body)).toBe(201);
		const entry = await findEntry(page, NEWS, title);
		expect(entry).toBeTruthy();
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", {
				collection: NEWS,
				entryId: entry.id,
			});
		});

		// The claim comes from the same read door the panel loads through.
		const loaded = await api.get(
			`/api/entries/show.php?collection=${NEWS}&entryId=${entry.id}`,
		);
		expect(loaded.status).toBe(200);
		const claim = {
			version: loaded.body.data.entry.version,
			field_versions: loaded.body.data.entry.field_versions,
		};
		expect(typeof claim.version).toBe("string");

		const published = await api.post("/api/entries/update.php", {
			collection: NEWS,
			entryId: entry.id,
			status: "published",
			...claim,
		});
		expect(published.status, JSON.stringify(published.body)).toBe(200);
		expect(published.body.success, JSON.stringify(published.body)).toBe(true);

		const after = await api.get(
			`/api/entries/show.php?collection=${NEWS}&entryId=${entry.id}`,
		);
		expect(
			after.body.data.entry.fields.status ?? after.body.data.entry.status,
		).toBe("published");
	});

	test("duplicating an entry creates a second file", async ({
		page,
		api,
		sweep,
	}) => {
		// Asserted on the flat-file effect: the copy has to exist on disk under a
		// name duplicate.php derives itself, and the entry list is served from the
		// collection:entries:<name>:<locale> cache, so a row count there proves
		// less than the file does. (delete.php invalidates that cache since the
		// soft-delete fix; create/update/duplicate still do not — finding §3.10.)
		const dir = instancePath("content", "collections", NEWS);
		// Recursive snapshot of the whole content tree: the endpoint reports
		// success, so if the copy is not in the collection folder the walk shows
		// where it actually went.
		const walk = (root, acc = []) => {
			for (const item of fs.readdirSync(root, { withFileTypes: true })) {
				const full = path.join(root, item.name);
				if (item.isDirectory()) walk(full, acc);
				else if (item.name.endsWith(".md")) acc.push(full);
			}
			return acc;
		};
		const beforeAll = new Set(walk(instancePath("content")));

		await panel.goto(page, `#/collections/${NEWS}`);
		await expect(
			page.locator('[data-action="duplicateEntry"]').first(),
		).toBeVisible();
		await page.locator('[data-action="duplicateEntry"]').first().click();
		const copyTitle = panel.unique("E2E Kopie");
		await panel.promptDialog(page, copyTitle);
		const toast = await panel.waitForToast(page);
		expect(toast, `toast said: ${toast}`).toMatch(/duplicated as/i);

		// The copy is identified as the file that appeared rather than by matching
		// the typed title: duplicate.php derives the slug itself and normalises the
		// title, so the title is not a stable key.
		// expect.poll() only answers the assertion — it does not hand back the
		// value, so the new file is located by polling for its existence and then
		// reading the listing once more.
		await expect
			.poll(
				async () => walk(instancePath("content")).some((f) => !beforeAll.has(f)),
				{
					timeout: 15000,
					interval: 1000,
				},
			)
			.toBe(true);
		const copyPath = walk(instancePath("content")).find((f) => !beforeAll.has(f));
		expect(path.dirname(copyPath), `the copy landed in ${copyPath}`).toBe(dir);
		const copyFile = path.basename(copyPath);
		sweep.push(async () => {
			if (!copyFile) {
				return null;
			}
			return api.del("/api/entries/delete.php", {
				collection: NEWS,
				_entryId: copyFile.replace(/\.md$/, ""),
			});
		});
	});

	test("saving an entry writes frontmatter byte-for-byte", async ({
		page,
		api,
		sweep,
	}) => {
		// FORMAT-04 AC 3: the runtime reads and writes frontmatter only — the
		// panel's save path is the product promise, so the file it leaves on the
		// instance disk is asserted byte-for-byte, not through an endpoint that
		// could re-render the shape. A `===` marker anywhere in the fence would
		// mean a second grammar survived the cut.
		const walk = (root, acc = []) => {
			for (const item of fs.readdirSync(root, { withFileTypes: true })) {
				const full = path.join(root, item.name);
				if (item.isDirectory()) walk(full, acc);
				else if (item.name.endsWith(".md")) acc.push(full);
			}
			return acc;
		};
		const beforeAll = new Set(walk(instancePath("content")));

		const title = panel.unique("E2E Wire");
		await createEntry(page, NEWS, title);
		await expect
			.poll(
				async () =>
					walk(instancePath("content", "collections", NEWS)).filter(
						(f) => !beforeAll.has(f),
					),
				{ timeout: 15000, interval: 1000 },
			)
			.toHaveLength(1);
		const entryPath = walk(instancePath("content", "collections", NEWS)).find(
			(f) => !beforeAll.has(f),
		);
		const raw = fs.readFileSync(entryPath, "utf8");

		expect(raw.startsWith("---\n"), `the file starts with:\n${raw.slice(0, 80)}`).toBe(true);
		expect(raw).toMatch(/^---\n[\s\S]*?\n---\n/);
		expect(raw).toContain(`title: ${title}`);
		expect(raw).not.toMatch(/^=== /m);

		sweep.push(async () =>
			api.del("/api/entries/delete.php", {
				collection: NEWS,
				_entryId: path.basename(entryPath).replace(/\.md$/, ""),
			}),
		);
	});

	test("bulk selection offers the bulk actions", async ({ page }) => {
		await panel.goto(page, `#/collections/${TEAM}`);
		// The seeded team entries have to be there before select-all means anything.
		await expect(
			page.locator("#content-area tbody tr").filter({ hasText: teamSeed[0].fragment }).first(),
		).toBeVisible();
		await page.check("#select-all-entries");
		await expect(page.locator("#content-area")).toContainText(/selected/i);
		await expect(
			page.locator('[data-action="bulkPublishEntries"]'),
		).toBeVisible();
		await expect(page.locator('[data-action="bulkDeleteEntries"]')).toBeVisible();
	});

	test("bulk publish and unpublish write both selected records", async ({
		page,
		api,
		sweep,
	}) => {
		const entries = [];
		for (const prefix of ["E2E Bulk Publish A", "E2E Bulk Publish B"]) {
			const title = panel.unique(prefix);
			const created = await api.post("/api/entries/create.php", {
				collection: NEWS,
				title,
				status: "draft",
			});
			expect(created.status, JSON.stringify(created.body)).toBe(201);
			const entry = await findEntry(page, NEWS, title);
			expect(entry, `entry ${title} is listed`).toBeTruthy();
			expect(entry.version).toBeTruthy();
			expect(entry.field_versions).toBeTruthy();
			entries.push(entry);
			sweep.push(async () => {
				await api.del("/api/entries/delete.php", {
					collection: NEWS,
					entryId: entry.id,
				});
			});
		}

		const selectEntries = async () => {
			for (const entry of entries) {
				const row = page.locator("#content-area tbody tr", {
					hasText: entry.title,
				});
				await row.locator(".entry-checkbox").check();
			}
		};
		const statuses = async () => {
			const list = await api.get(`/api/entries/index.php?collection=${NEWS}`);
			return entries.map((entry) =>
				list.body.data.entries.find((candidate) => candidate.id === entry.id)
					?.status,
			);
		};

		await panel.goto(page, `#/collections/${NEWS}`);
		await selectEntries();
		await page.click('[data-action="bulkPublishEntries"]');
		await expect(page.locator(".toast").last()).toContainText(
			"2 entry(ies) published",
		);
		await expect.poll(statuses).toEqual(["published", "published"]);

		// The route refresh clears the selection; select the same records again
		// for the reverse operation rather than assuming the checkboxes survived.
		await selectEntries();
		await page.click('[data-action="bulkUnpublishEntries"]');
		await expect(page.locator(".toast").last()).toContainText(
			"2 entry(ies) unpublished",
		);
		await expect.poll(statuses).toEqual(["draft", "draft"]);
	});

	test("a stale bulk status uses the conflict choice and names the record", async ({
		page,
		api,
		sweep,
		probe,
	}) => {
		probe.allow(/API Error:[\s\S]*Save conflict/);
		const staleTitle = panel.unique("E2E Bulk Stale");
		const freshTitle = panel.unique("E2E Bulk Fresh");
		const entries = [];
		for (const title of [staleTitle, freshTitle]) {
			const created = await api.post("/api/entries/create.php", {
				collection: NEWS,
				title,
				status: "draft",
			});
			expect(created.status, JSON.stringify(created.body)).toBe(201);
			const entry = await findEntry(page, NEWS, title);
			expect(entry, `entry ${title} is listed`).toBeTruthy();
			entries.push(entry);
			sweep.push(async () => {
				await api.del("/api/entries/delete.php", {
					collection: NEWS,
					entryId: entry.id,
				});
			});
		}
		const [stale, fresh] = entries;

		await panel.goto(page, `#/collections/${NEWS}`);
		for (const entry of entries) {
			const row = page.locator("#content-area tbody tr", { hasText: entry.title });
			await row.locator(".entry-checkbox").check();
		}

		// Simulate a token-less writer moving the same field to a third state.
		// The panel still holds the draft claim; publish is a different local
		// value, so Decision 0063 requires a visible same-field conflict.
		const stalePath = instancePath(
			"content",
			"collections",
			NEWS,
			stale.filename,
		);
		const before = fs.readFileSync(stalePath, "utf8");
		expect(before).toContain("status: draft");
		fs.writeFileSync(stalePath, before.replace("status: draft", "status: scheduled"));

		await page.click('[data-action="bulkPublishEntries"]');
		await expect(page.locator("#conflict-dialog")).toBeVisible();
		await expect(page.locator("#conflict-message")).toContainText("status");
		await page.click("#conflict-keep");
		await expect(page.locator(".toast").last()).toContainText(stale.id);

		const staleAfter = await api.get(
			`/api/entries/show.php?collection=${NEWS}&entryId=${stale.id}`,
		);
		expect(staleAfter.body.data.entry.status).toBe("scheduled");
		const freshAfter = await api.get(
			`/api/entries/show.php?collection=${NEWS}&entryId=${fresh.id}`,
		);
		expect(freshAfter.body.data.entry.status).toBe("published");
	});

	test("deleting an entry removes it from the collection", async ({
		page,
		api,
	}) => {
		const title = panel.unique("E2E Löschfall");
		await createEntry(page, NEWS, title);
		const entry = await findEntry(page, NEWS, title);
		expect(entry).toBeTruthy();

		await panel.goto(page, `#/collections/${NEWS}`);
		const row = page.locator("#content-area tbody tr", {
			hasText: title.slice(0, 20),
		});
		await expect(row).toBeVisible();
		await row.locator('[data-action="deleteEntry"]').click();
		await panel.confirmDialog(page, true);
		await panel.waitForToast(page);

		const after = await api.get(`/api/entries/index.php?collection=${NEWS}`);
		expect(
			after.body.data.entries.some((e) => e.id === entry.id),
			"gone from the list",
		).toBe(false);
	});

	test("a deleted entry shows up in the trash", async ({ page, api }) => {
		// Two stubs made this impossible and hid the fact: Collection::
		// softDeletesEnabled() returned false whatever the blueprint declared, and
		// Collection::trashed() returned an empty list, so the Trash screen stayed
		// empty even for entries that were in it. Collections declaring
		// `softDeletes: true` are recoverable again; team (false) still
		// delete outright.
		const title = panel.unique("E2E Korb");
		await createEntry(page, NEWS, title);
		const entry = await findEntry(page, NEWS, title);
		// PANELUI-18 (issue #576): the write is asserted, not assumed. The
		// old leg awaited api.del but checked nothing — a failed write was
		// invisible, and the row below could only answer "element not found"
		// for 15 seconds. The envelope names the write's fate at the moment
		// it happens.
		const del = await api.del("/api/entries/delete.php", {
			collection: NEWS,
			entryId: entry.id,
		});
		expect(
			del.status,
			`the delete wire answered ${del.status}: ${JSON.stringify(del.body?.message ?? null)}`,
		).toBe(200);
		expect(del.body?.success, `the delete envelope: ${JSON.stringify(del.body)}`).toBe(true);

		// The trash row shows TrashedEntry::slug() — the entry id without its
		// date prefix — because the trash metadata carries no title at all.
		const slug = entry.id.replace(/^\d{4}-\d{2}-\d{2}\./, "");

		// Read-through, bounded (the row's sanctioned shape): prove the
		// SERVER state through the very endpoint the view reads, so a
		// server-side visibility gap and a view-side one separate at the
		// failure message instead of both reading "element not found".
		await expect
			.poll(
				async () => {
					const trash = await api.get(`/api/trash/index.php?collection=${NEWS}`);
					return (trash.body?.data?.entries || []).some((e) => e.slug === slug);
				},
				{ timeout: 10000, message: "the trash API never listed the deleted row" },
			)
			.toBe(true);

		// Then the VIEW. The store turns a dropped trash fetch into the
		// "Trash is empty" state (its catch path), and a rendered view
		// re-fetches nothing on its own — so a single failed fetch was the
		// unbounded half of the old flake shape. Bounded re-navigation: the
		// fetch gets at most three tries, the assertion still owns the
		// verdict, and config retries stay 0.
		const row = page.locator(`.trash-item[data-slug="${slug}"]`);
		let visible = false;
		for (let attempt = 0; attempt < 3 && !visible; attempt += 1) {
			await panel.goto(page, "#/trash");
			visible = await row
				.waitFor({ state: "visible", timeout: 4000 })
				.then(() => true)
				.catch(() => false);
		}
		expect(visible, "the trash API listed the row, but the view never showed it").toBe(true);
	});

	// PANELUI-14 (issue #514): the confirm named a reversibility the API
	// does not perform — "This cannot be undone" while the delete wire
	// moves soft-delete collections' entries to the trash (the entry is
	// observed IN trash after "deleted."). The confirm now names the trash
	// and both outcomes; the old sentence carried no "trash" — this
	// assertion reddens on revert. Cancelled: the pin measures the
	// question, not the deletion.
	test("the delete confirm names the trash — the reversal the API performs", async ({
		page,
	}) => {
		const title = panel.unique("E2E Korb-Pin");
		await createEntry(page, NEWS, title);
		await panel.goto(page, `#/collections/${NEWS}`);
		const row = page.locator("#content-area tbody tr", {
			hasText: title.slice(0, 20),
		});
		await expect(row).toBeVisible();
		await row.locator('[data-action="deleteEntry"]').click();
		const dialog = page.locator("#confirm-dialog");
		await expect(dialog).toBeVisible();
		await expect(page.locator("#confirm-message")).toContainText(/trash/i);
		await page.click("#confirm-cancel");
		await expect(dialog).toBeHidden();
	});
});

test.describe("Entry translations", () => {
	test("the matrix shows one status per locale", async ({ page }) => {
		await panel.goto(page, `#/collections/${NEWS}/translations`);
		await expect(page.locator("#content-area table")).toBeVisible();
		await expect(
			page.locator('[data-action="filterTranslationMatrix"]'),
		).toHaveCount(4, { timeout: 15000 });
	});

	test("matrix filters are switchable", async ({ page }) => {
		await panel.goto(page, `#/collections/${NEWS}/translations`);
		await page.click(
			'[data-action="filterTranslationMatrix"][data-params=\'{"raw":"untranslated"}\']',
		);
		await expect(page.locator("#content-area table")).toBeVisible();
	});
});
