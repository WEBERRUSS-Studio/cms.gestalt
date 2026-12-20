/**
 * Usage scenario: files — list, search, upload, rename, folders, trash.
 *
 * Contracts read from the endpoints: delete takes `_filename`, rename takes
 * `oldName`/`newName`, folder create takes `name`/`subdir`, folder delete takes
 * `path`; folders are listed by /api/files/index.php (folders.php answers GET
 * with "Method not allowed"). Uploaded names get a unique suffix from the
 * server, so assertions match by prefix. The file filter hides rows instead of
 * removing them, so visible rows are counted with `:visible`.
 */

const fs = require("fs");
const os = require("os");
const path = require("path");
const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const cfg = require("../lib/config");
const { instancePath, resetRateLimits } = require("../lib/instance");

const FIXTURE_SVG = cfg.FIXTURE_FILE;
const FIXTURE_TXT = "e2e-notiz.txt";

/**
 * Payload classes the sanitizer **strips** instead of rejecting - the inputs of
 * `SanitizerTest::testSanitizeSvgRemovesSelfClosingScriptElement`,
 * `…RemovesXmlEventsHandlerElement` and `…RemovesSmilAnimationEventInjection`.
 * None of them returns `null`, so `api/files/upload.php` answers 200 and writes
 * the sanitizer's result into `uploads/` - a directory served inline. The C49
 * case pins the refusal leg; these pin the strip-and-store leg, which only the
 * bytes on disk can decide.
 */
const STRIP_CASES = [
	{
		file: "e2e-c50-selfclosing",
		title: "a self-closing external script svg is stored without the script element",
		svg: '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><script xlink:href="https://evil.example/x.js"/></svg>',
		forbidden: [/script/i, /evil\.example/],
	},
	{
		file: "e2e-c50-handler",
		title: "an xml-events handler svg is stored without the handler element",
		svg: '<svg xmlns="http://www.w3.org/2000/svg"><handler xmlns:ev="http://www.w3.org/2001/xml-events" event="load">alert(1)</handler></svg>',
		forbidden: [/handler/i, /alert/],
	},
	{
		file: "e2e-c50-smil",
		title: "a SMIL set-onload svg is stored without the set element",
		svg: '<svg xmlns="http://www.w3.org/2000/svg"><circle cx="5" cy="5" r="4"><set attributeName="onload" to="alert(1)"/></circle></svg>',
		forbidden: [/onload/i, /<set/],
	},
];

/** File names in the instance's uploads directory - the disk side of an upload. */
function uploadFiles() {
	return fs.readdirSync(instancePath("uploads")).sort();
}

/** Rows are .file-item; the action buttons exist once per visible row. */
function fileRows(page) {
	return page.locator("#content-area .file-item:visible");
}

/** Small SVG on disk so the browser can send it as an upload. */
function tmpUpload(name = "e2e-hochgeladen.svg") {
	const file = path.join(os.tmpdir(), name);
	fs.writeFileSync(
		file,
		'<svg xmlns="http://www.w3.org/2000/svg" width="4" height="4"><rect width="4" height="4" fill="#0ea5e9"/></svg>',
	);
	return file;
}

test.describe("Files", () => {
	test("inventory files are listed with name and size", async ({ page }) => {
		await panel.goto(page, "#/files");
		await expect(page.locator("#content-area")).toContainText(FIXTURE_SVG);
		await expect(page.locator("#content-area")).toContainText(FIXTURE_TXT);
	});

	test("search narrows the list to matching files", async ({ page }) => {
		await panel.goto(page, "#/files");
		const before = await fileRows(page).count();
		await page.fill("#file-search-input", "notiz");
		await expect
			.poll(async () => fileRows(page).count(), { timeout: 15000, interval: 1000 })
			.toBeLessThan(before);
		await expect(page.locator("#content-area")).toContainText(FIXTURE_TXT);
	});

	test("upload adds a file and delete removes it again", async ({
		page,
		api,
		sweep,
	}) => {
		await panel.goto(page, "#/files");
		const before = await fileRows(page).count();

		await page.setInputFiles("#file-upload-input", tmpUpload());
		const toast = await panel.waitForToast(page);
		expect(toast, `toast said: ${toast}`).toMatch(/uploaded successfully/i);

		// The upload reported success, so the file has to be visible in the list.
		// Checked against the endpoint first: when the listing itself stays at the
		// old files the panel cannot show them, and the failure is a server-side
		// one rather than a rendering one.
		await expect
			.poll(
				async () => {
					const j = await (await page.request.get("/api/files/index.php")).json();
					return (j.data?.files || []).map((f) => f.filename).join(",");
				},
				{ timeout: 15000, interval: 1000 },
			)
			.toContain("e2e-hochgeladen");

		await expect
			.poll(async () => fileRows(page).count(), { timeout: 15000, interval: 1000 })
			.toBeGreaterThan(before);
		await expect(page.locator("#content-area")).toContainText(/e2e-hochgeladen/);

		const listed = await (await page.request.get("/api/files/index.php")).json();
		const uploaded = listed.data.files.find((f) =>
			f.filename.startsWith("e2e-hochgeladen"),
		);
		expect(uploaded, "upload landed in the file list").toBeTruthy();
		sweep.push(async () => {
			await api.post("/api/files/delete.php", { _filename: uploaded.filename });
		});
	});

	test("a disallowed file type is rejected by the endpoint", async ({ api }) => {
		const { status, body } = await api.post("/api/files/upload.php", {
			files: [{ name: "e2e-schad.php", mimeType: "application/x-httpd-php" }],
		});
		expect(status).toBeLessThan(500);
		expect(body.success, JSON.stringify(body).slice(0, 200)).toBe(false);

		const listed = await api.get("/api/files/index.php");
		expect(JSON.stringify(listed.body)).not.toContain("e2e-schad.php");
	});

	test("an executable svg is refused over HTTP and nothing is written to disk", async ({
		api,
		request,
	}) => {
		// The payload of SanitizerTest::testSanitizeSvgRejectsUnclosedScriptElement,
		// sent through the door the panel uses. The sanitizer's rejection alone does
		// not protect an installation: what protects it is the endpoint refusing the
		// upload and writing nothing, `uploads/` being served inline.
		const before = uploadFiles();
		const res = await request.post("/api/files/upload.php", {
			headers: { "X-CSRF-Token": await api.token() },
			multipart: {
				file: {
					name: "e2e-c49-script.svg",
					mimeType: "image/svg+xml",
					buffer: Buffer.from(
						'<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</svg>',
						"utf8",
					),
				},
			},
		});
		const body = await res.json().catch(() => null);
		expect(res.status(), JSON.stringify(body)).toBe(400);
		expect(body?.success, JSON.stringify(body)).toBe(false);

		// Refused means refused on disk: no new file in the uploads directory, and
		// the endpoint's own listing never names the payload.
		expect(uploadFiles(), "uploads/ changed although the endpoint refused").toEqual(
			before,
		);
		const listed = await api.get("/api/files/index.php");
		expect(JSON.stringify(listed.body)).not.toContain("e2e-c49-script");
	});

	for (const c of STRIP_CASES) {
		test(`${c.title} (C50)`, async ({ api, request, sweep }) => {
			const before = uploadFiles();
			const res = await request.post("/api/files/upload.php", {
				headers: { "X-CSRF-Token": await api.token() },
				multipart: {
					file: {
						name: `${c.file}.svg`,
						mimeType: "image/svg+xml",
						buffer: Buffer.from(c.svg, "utf8"),
					},
				},
			});
			const body = await res.json().catch(() => null);

			// This class is not refused: the door answers 200, so nothing but the
			// stored bytes stands between the payload and an inline view.
			expect(res.status(), JSON.stringify(body)).toBe(200);
			expect(body?.success, JSON.stringify(body)).toBe(true);

			const stored = uploadFiles().filter((f) => !before.includes(f));
			expect(stored, "uploads/ gained exactly one file").toHaveLength(1);
			const bytes = fs.readFileSync(instancePath("uploads", stored[0]), "utf8");
			expect(
				Buffer.byteLength(bytes),
				`stored as: ${bytes}`,
			).toBeLessThan(Buffer.byteLength(c.svg));
			for (const re of c.forbidden) {
				expect(bytes, `stored as: ${bytes}`).not.toMatch(re);
			}
			// C51: the shrink above must be visible in the response too. `data.size`
			// used to be `$_FILES['size']`, read before the sanitizer rewrote the temp
			// file, so these three answered 137/131/126 B for 85/42/76 B on disk.
			expect(
				body.data.size,
				`response size ${body.data.size} against ${Buffer.byteLength(bytes)} B on disk`,
			).toBe(Buffer.byteLength(bytes));
			sweep.push(async (api) => {
				await api.post("/api/files/delete.php", { _filename: stored[0] });
			});
		});
	}

	test("the upload response names the stored file, not the client's numbers (C51)", async ({
		api,
		request,
		sweep,
	}) => {
		// The other half of the C50 measurement: the response block emitted
		// `$_FILES` values, so `size` was the pre-sanitization byte count and
		// `mimeType` whatever the client declared. The type is declared wrong here
		// on purpose, and the payload is one byte shorter than what the sanitizer
		// writes (it normalizes with a trailing newline), so the drift is pinned in
		// the direction the strip cases cannot show.
		const svg =
			'<svg xmlns="http://www.w3.org/2000/svg" width="4" height="4"><circle cx="2" cy="2" r="1"/></svg>';
		const before = uploadFiles();
		const res = await request.post("/api/files/upload.php", {
			headers: { "X-CSRF-Token": await api.token() },
			multipart: {
				file: {
					name: "e2e-c51-honest.svg",
					mimeType: "text/plain",
					buffer: Buffer.from(svg, "utf8"),
				},
			},
		});
		const body = await res.json().catch(() => null);
		expect(res.status(), JSON.stringify(body)).toBe(200);
		expect(body?.success, JSON.stringify(body)).toBe(true);

		const stored = uploadFiles().filter((f) => !before.includes(f));
		expect(stored, "uploads/ gained exactly one file").toHaveLength(1);
		const onDisk = fs.readFileSync(instancePath("uploads", stored[0]));
		expect(onDisk.length, "the sanitizer must normalize, not pass through").toBeGreaterThan(
			Buffer.byteLength(svg),
		);
		expect(
			body.data.size,
			`response size ${body.data.size} against ${onDisk.length} B on disk (client sent ${Buffer.byteLength(svg)} B)`,
		).toBe(onDisk.length);
		expect(
			body.data.mimeType,
			`the response named the declared type: ${JSON.stringify(body.data)}`,
		).toBe("image/svg+xml");

		// The URL the response itself names serves exactly those bytes.
		const served = await request.get(body.data.url);
		expect(served.status()).toBe(200);
		expect(
			(await served.body()).length,
			"served bytes against stored bytes",
		).toBe(onDisk.length);

		sweep.push(async (api) => {
			await api.post("/api/files/delete.php", { _filename: stored[0] });
		});
	});

	test("rename through the inline editor", async ({ page, api, sweep }) => {
		await panel.goto(page, "#/files");
		const row = page
			.locator("#content-area .file-item")
			.filter({ hasText: FIXTURE_TXT })
			.first();
		await row.locator('[data-action="startRename"]').click();
		const input = page.locator(".rename-input");
		await expect(input).toBeVisible();
		await input.fill("e2e-umbenannt.txt");
		await page.click('[data-action="confirmRename"]');
		await panel.waitForToast(page);

		const listed = await api.get("/api/files/index.php");
		expect(
			listed.body.data.files.some((f) => f.filename === "e2e-umbenannt.txt"),
			"renamed file exists",
		).toBe(true);
		sweep.push(async () => {
			await api.post("/api/files/rename.php", {
				oldName: "e2e-umbenannt.txt",
				newName: FIXTURE_TXT,
			});
		});
	});

	test("folder can be created and removed", async ({ page, api, sweep }) => {
		const folder = panel.unique("e2e-ordner");
		const created = await api.post("/api/files/folders.php", {
			name: folder,
			subdir: "",
		});
		expect(created.status, JSON.stringify(created.body)).toBeLessThan(400);
		sweep.push(async () => {
			await api.post("/api/files/folder-delete.php", {
				path: folder,
				recursive: "1",
			});
		});

		const listed = await api.get("/api/files/index.php");
		expect(
			JSON.stringify(listed.body),
			"folder shows up in the listing",
		).toContain(folder);

		await panel.goto(page, "#/files");
		await expect(page.locator("#content-area")).toContainText(folder);
	});
});

test.describe("Trash", () => {
	test("empty trash shows the empty state", async ({ page }) => {
		await panel.goto(page, "#/trash");
		const items = await page.locator(".trash-item").count();
		const empty = await page.locator(".empty-state").count();
		expect(items === 0 ? empty >= 1 : true).toBe(true);
	});

	test("a trashed entry can be restored", async ({ page, api }) => {
		// Self-contained on purpose: relying on whatever an earlier spec happened
		// to leave in the trash made this depend on file order.
		const title = panel.unique("E2E Wiederherstellung");
		const created = await api.post("/api/entries/create.php", {
			collection: "news",
			title,
			status: "draft",
		});
		expect(created.body.success, JSON.stringify(created.body)).toBe(true);
		// jsonApiSuccess() wraps its payload, so the entry arrives under data.data.
		const entryId = created.body.data?.data?.id;
		expect(entryId, "the endpoint reports the new entry id").toBeTruthy();
		const trashSlug = entryId.replace(/^\d{4}-\d{2}-\d{2}\./, "");

		const trashed = await api.del("/api/entries/delete.php", {
			collection: "news",
			entryId,
		});
		expect(trashed.body.success, JSON.stringify(trashed.body)).toBe(true);
		expect(trashed.body.data.trashed, "news declares softDeletes").toBe(true);

		await panel.goto(page, "#/trash");
		const item = page.locator(`.trash-item[data-slug="${trashSlug}"]`);
		await expect(item).toBeVisible({ timeout: 15000 });
		// restoreTrashItem asks for confirmation first — the toast only arrives
		// once that dialog is answered.
		await item.locator("[data-action='restoreTrashItem']").click();
		await panel.confirmDialog(page, true);
		await panel.waitForToast(page);

		// Asserted in the trash, not the entry list: that list is served from a
		// cache the entry endpoints never invalidate (finding §3.10).
		await panel.goto(page, "#/trash");
		await expect(item).toHaveCount(0);
	});

	// QUALITY-93 (DATA-FS-3): the freed filename is reusable — create()'s
	// collision counter scans the collection directory only, and the trashed
	// file no longer lives there — so a new entry can occupy a trashed entry's
	// exact name (the create endpoint accepts date and slug from the request).
	// Restoring onto the impostor used to report success, delete the metadata
	// and orphan the trashed content. The wire pin: 409 naming the occupant,
	// the trashed entry still listed, the impostor alive.
	test("restoring onto a reused name refuses with 409, the trashed entry stays listed", async ({ api }) => {
		const title = panel.unique("E2E Kollision");
		const slug = panel.unique("e2e-kollision");
		const date = "2026-12-10";

		const created = await api.post("/api/entries/create.php", {
			collection: "news",
			title,
			date,
			slug,
			status: "draft",
		});
		expect(created.body.success, JSON.stringify(created.body)).toBe(true);
		const entryId = created.body.data?.data?.id;
		expect(entryId, "the endpoint reports the new entry id").toBeTruthy();
		const trashSlug = entryId.replace(/^\d{4}-\d{2}-\d{2}\./, "");

		const trashed = await api.del("/api/entries/delete.php", {
			collection: "news",
			entryId,
		});
		expect(trashed.body.success, JSON.stringify(trashed.body)).toBe(true);

		// The impostor: same date + slug through the normal door — the freed
		// name is reused, the collision shape the campaign measured.
		const impostor = await api.post("/api/entries/create.php", {
			collection: "news",
			title: title + " impostor",
			date,
			slug,
			status: "draft",
		});
		expect(impostor.body.success, JSON.stringify(impostor.body)).toBe(true);
		const impostorId = impostor.body.data?.data?.id;
		expect(impostorId, "the freed filename was reused — the collision shape").toBe(entryId);

		// The refusal: 409 — the codebase's conflict status — naming the
		// occupant. (Before the fix this answered 200 "entry restored
		// successfully." while it deleted the metadata and orphaned the
		// trashed content.)
		const restored = await api.post("/api/trash/restore.php", {
			collection: "news",
			slug: trashSlug,
		});
		expect(restored.status, JSON.stringify(restored.body)).toBe(409);
		expect(restored.body.success).toBe(false);
		expect(restored.body.message).toContain("occupied");

		// The trashed entry is still listed — content and metadata intact.
		const listed = await api.get("/api/trash/index.php?limit=100");
		expect(JSON.stringify(listed.body)).toContain(trashSlug);

		// Clean up — the collision means both items share one trash slug.
		// Both shapes measured while writing this sweep (trashing the
		// impostor clobbered the original's trash file; permanently-deleting
		// the original first unlinked the impostor's live file) are guards
		// now — QUALITY-108 (issue #544), carried on the board as the row
		// this sweep's comments filed. The sweep pins both legs: trashing
		// the impostor onto its trashed namesake answers 409 naming the
		// occupant instead of clobbering, and purging the trashed original
		// leaves the live impostor untouched. The safe order exists — purge,
		// then trash, then purge again — and leaves the suite clean.
		const refused = await api.del("/api/entries/delete.php", {
			collection: "news",
			entryId: impostorId,
		});
		expect(refused.status, JSON.stringify(refused.body)).toBe(409);
		expect(refused.body.success).toBe(false);
		expect(refused.body.message).toContain("already exists");
		// The entry id is the filename without the .md — the alarm names the
		// file on disk.
		expect(refused.body.data?.occupied_by, "the alarm names the occupant").toBe(
			`${entryId}.md`,
		);

		const firstPurge = await api.post("/api/trash/delete.php", {
			collection: "news",
			slug: trashSlug,
		});
		expect(firstPurge.body.success, JSON.stringify(firstPurge.body)).toBe(true);

		// The trash target freed by the purge — trashing the impostor lands.
		const swept = await api.del("/api/entries/delete.php", {
			collection: "news",
			entryId: impostorId,
		});
		expect(swept.body.success, JSON.stringify(swept.body)).toBe(true);
		const gone = await api.post("/api/trash/delete.php", {
			collection: "news",
			slug: trashSlug,
		});
		expect(gone.body.success, JSON.stringify(gone.body)).toBe(true);
	});

	// QUALITY-108 rank 14: byte identity is not an ownership signal. Seed the
	// legacy pair directly (the HTTP create door mints a fresh ___id), then
	// require the purge to leave all three artifacts and name the conflict.
	test("purging a byte-identical trash/live pair refuses with 409 and preserves every artifact", async ({
		api,
		sweep,
	}) => {
		const created = await api.post("/api/entries/create.php", {
			collection: "news",
			title: panel.unique("E2E identical pair"),
			date: "2026-12-10",
			status: "draft",
		});
		expect(created.body.success, JSON.stringify(created.body)).toBe(true);
		const entryId = created.body.data?.data?.id;
		const trashSlug = entryId.replace(/^\d{4}-\d{2}-\d{2}\./, "");
		const trashed = await api.del("/api/entries/delete.php", {
			collection: "news",
			entryId,
		});
		expect(trashed.body.success, JSON.stringify(trashed.body)).toBe(true);

		const filename = `${entryId}.md`;
		const trashPath = instancePath("content", "trash", "news", filename);
		const livePath = instancePath("content", "collections", "news", filename);
		expect(fs.existsSync(trashPath), "the normal trash door moved the content").toBe(true);
		fs.copyFileSync(trashPath, livePath);
		sweep.push(async () => {
			if (fs.existsSync(livePath)) fs.unlinkSync(livePath);
			await api.post("/api/trash/delete.php", {
				collection: "news",
				slug: trashSlug,
			}).catch(() => {});
		});

		const purged = await api.post("/api/trash/delete.php", {
			collection: "news",
			slug: trashSlug,
		});
		expect(purged.status, JSON.stringify(purged.body)).toBe(409);
		expect(purged.body.success).toBe(false);
		expect(purged.body.message).toContain("ambiguous");
		expect(purged.body.data?.occupied_by).toBe(filename);
		expect(fs.existsSync(livePath), "the live copy survives").toBe(true);
		expect(fs.existsSync(trashPath), "the trashed content survives").toBe(true);
		expect(fs.existsSync(`${trashPath}.trash.json`), "the metadata survives").toBe(true);
	});

	// QUALITY-106: the panel's permanent-delete path was dead end-to-end —
	// ApiClient.delete() prefixes every key with "_", the endpoint read only
	// the bare "collection", and every delete 400ed. This is the wire pin:
	// the row delete must answer 200 and the item must be gone.
	test("a trashed entry can be permanently deleted from its row", async ({ page, api }) => {
		const title = panel.unique("E2E Endgültig löschen");
		const created = await api.post("/api/entries/create.php", {
			collection: "news",
			title,
			status: "draft",
		});
		expect(created.body.success, JSON.stringify(created.body)).toBe(true);
		const entryId = created.body.data?.data?.id;
		expect(entryId, "the endpoint reports the new entry id").toBeTruthy();
		const trashSlug = entryId.replace(/^\d{4}-\d{2}-\d{2}\./, "");

		const trashed = await api.del("/api/entries/delete.php", {
			collection: "news",
			entryId,
		});
		expect(trashed.body.success, JSON.stringify(trashed.body)).toBe(true);

		await panel.goto(page, "#/trash");
		const item = page.locator(`.trash-item[data-slug="${trashSlug}"]`);
		await expect(item).toBeVisible({ timeout: 15000 });
		await item.locator("[data-action='deleteTrashItem']").click();
		await panel.confirmDialog(page, true);
		// The honest toast: success only because the item is actually gone.
		await panel.waitForToast(page, null, "success");

		await panel.goto(page, "#/trash");
		await expect(item).toHaveCount(0);
	});

	// QUALITY-107: the API caps a trash page at 20 by default and the store
	// asked for no page — a trash past the cap was silently invisible and
	// "Empty Trash" iterated the truncated list. This walk seeds past the cap
	// and empties the whole thing: every item visible, every item gone, the
	// success toast honest.
	//
	// The trash is shared suite-wide and permanent delete is rate-limited
	// (30/60s), so the test owns its trash state: it empties whatever earlier
	// specs left behind first, and gives the walk an explicit fresh budget.
	// The limiter is test noise by the fixture's own contract (it resets
	// before and after every test) — the subject here is the walk, not the
	// budget. Measured on CI: leftovers from earlier specs pushed the sweep
	// past 30 deletes and the 429s reddened the honest-error leg.
	test("Empty Trash empties a trash past the API cap, honestly", async ({ page, api }) => {
		// Empty the leftovers: delete until the listing is empty, resetting
		// the limiter whenever the budget runs out.
		for (;;) {
			const listed = await api.get("/api/trash/index.php?limit=100");
			const entries = listed.body.data?.entries || [];
			if (entries.length === 0) {
				break;
			}
			let budgetSpent = false;
			for (const item of entries) {
				// POST, not DELETE: the endpoint's door is POST (the panel's
				// delete() verb rides POST with _-prefixed keys); the bare
				// names below are the endpoint's first-choice params.
				const res = await api.post("/api/trash/delete.php", {
					collection: item.collectionName || "",
					slug: item.slug || "",
				});
				if (res.status === 429) {
					budgetSpent = true;
					break;
				}
				expect(res.body.success, JSON.stringify(res.body)).toBe(true);
			}
			if (budgetSpent) {
				resetRateLimits();
			}
		}

		for (let i = 0; i < 25; i++) {
			const created = await api.post("/api/entries/create.php", {
				collection: "news",
				title: panel.unique(`E2E Papierkorb ${i}`),
				status: "draft",
			});
			const entryId = created.body.data?.data?.id;
			expect(entryId, `seed ${i}`).toBeTruthy();
			const trashed = await api.del("/api/entries/delete.php", {
				collection: "news",
				entryId,
			});
			expect(trashed.body.success, `trash ${i}`).toBe(true);
		}

		// A fresh trash-delete budget for the walk itself.
		resetRateLimits();

		await panel.goto(page, "#/trash");
		// Past the old 20-cap: more than the truncated page is rendered.
		await expect
			.poll(async () => page.locator(".trash-item").count(), { timeout: 15000 })
			.toBeGreaterThan(20);

		await page.locator("[data-action='emptyTrashAll']").click();
		await panel.confirmDialog(page, true);
		await panel.waitForToast(page, null, "success");

		await panel.goto(page, "#/trash");
		await expect(page.locator(".trash-item")).toHaveCount(0);
	});
});
