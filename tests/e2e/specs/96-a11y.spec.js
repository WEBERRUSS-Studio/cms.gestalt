/**
 * Accessibility pins — QUALITY-46 subtask 4, extended by QUALITY-52 subtask 6.
 * One pin per finding class of the accessibility sweeps (ops zone):
 *
 *   F1  every swept control carries an accessible name
 *   F2  the confirm dialog traps Tab and returns focus to its trigger
 *   F3  Escape closes the open dialog (prompt included)
 *   F4  a bare Escape never destroys the persistent dialogs
 *   F5  the controls that had no keyboard entry at all are buttons (wave B:
 *       the upload drop zone, the lightbox thumbnail)
 *   F6  the shortcuts modal keeps the dialog contract (wave C: focus in,
 *       Tab trap, Escape closes, focus returns)
 *   F7  the lightbox keeps the dialog contract (wave C: Tab trap on top of
 *       wave B's focus-in/out)
 *   F8  the typeconfirm dialog gates OK on the exact name (wave C)
 *
 * Mutation-proof discipline: each pin was watched red with the fix it pins
 * removed (one aria-label dropped, the trap un-wired, the Escape exclusion
 * reverted) — the record lives in the ops task file.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

/** Regex-escape a literal for an attribute pattern. */
const rx = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");

test.describe("F1 — accessible names on the swept screens", () => {
	test("files screen: row checkboxes and the search input are named", async ({
		page,
	}) => {
		await panel.goto(page, "#/files");
		await expect(page.locator(".file-checkbox").first()).toBeVisible({
			timeout: 15000,
		});
		const boxes = page.locator(".file-checkbox");
		const count = await boxes.count();
		expect(count).toBeGreaterThan(0);
		// Locale-independent: the label must be present, must NOT be the
		// unresolved key (the translation loaded), and must carry the
		// interpolated filename. A suite run can reach this spec with the
		// panel in en or de — the pin names the contract, not the language.
		for (let i = 0; i < count; i++) {
			const box = boxes.nth(i);
			const filename = await box.getAttribute("data-filename");
			await expect(
				box,
				`file checkbox ${i} needs the filename in its accessible name`,
			).toHaveAttribute("aria-label", new RegExp(rx(filename)));
			const label = await box.getAttribute("aria-label");
			expect(label).not.toBe("files.select_file");
		}
		const search = page.locator("#file-search-input");
		await expect(search).toHaveAttribute("aria-label", /.+/);
		expect(await search.getAttribute("aria-label")).not.toBe(
			"files.search_placeholder",
		);
	});

	test("entry list: row checkboxes and select-all are named", async ({ page }) => {
		await panel.goto(page, "#/collections/news");
		await expect(page.locator(".entry-checkbox").first()).toBeVisible({
			timeout: 15000,
		});
		const boxes = page.locator(".entry-checkbox");
		const count = await boxes.count();
		expect(count).toBeGreaterThan(0);
		for (let i = 0; i < count; i++) {
			const box = boxes.nth(i);
			const entryId = await box.getAttribute("data-entry-id");
			await expect(
				box,
				`entry checkbox ${i} needs the entry id in its accessible name`,
			).toHaveAttribute("aria-label", new RegExp(rx(entryId)));
			const label = await box.getAttribute("aria-label");
			expect(label).not.toBe("bulk.select_entry");
		}
		const all = page.locator("#select-all-entries");
		await expect(all).toHaveAttribute("aria-label", /.+/);
		expect(await all.getAttribute("aria-label")).not.toBe("bulk.select_all");
	});
});

test.describe("F2 — dialog focus management", () => {
	test("the confirm dialog traps Tab and Escape returns focus", async ({
		page,
	}) => {
		await panel.goto(page, "#/dashboard");
		// A real trigger the dialog must return focus to after cancel: the
		// first VISIBLE focusable element (the first DOM match can sit in the
		// hidden login screen, where focus() is a no-op — the old pin picked
		// that one and measured body as the "trigger").
		await page.evaluate(() => {
			const t = Array.from(document.querySelectorAll("button, a[href]")).find(
				(el) => el.getClientRects().length > 0,
			);
			t.id = "a11y-pin-trigger";
			t.focus();
		});
		await expect
			.poll(
				() => page.evaluate(() => document.activeElement?.id),
				{ message: "the trigger holds focus before the dialog opens" },
			)
			.toBe("a11y-pin-trigger");
		await page.evaluate(() => {
			window.showConfirm("pin probe");
		});
		await expect(page.locator("#confirm-dialog")).toBeVisible();
		const inside = () =>
			page.evaluate(
				() =>
					document
						.getElementById("confirm-dialog")
						?.contains(document.activeElement) ?? false,
			);
		await expect
			.poll(inside, { message: "focus enters the dialog on open" })
			.toBe(true);
		// 12 Tab presses: focus never leaves the dialog (the old behaviour
		// walked out on the first one past the cancel button).
		for (let i = 0; i < 12; i++) {
			await page.keyboard.press("Tab");
			expect(await inside(), `Tab ${i + 1} escaped the dialog`).toBe(true);
		}
		// Escape cancels, hides, and returns focus to the trigger.
		await page.keyboard.press("Escape");
		await expect(page.locator("#confirm-dialog")).toBeHidden();
		await expect
			.poll(
				async () =>
					page.evaluate(() => document.activeElement?.id === "a11y-pin-trigger"),
				{ message: "focus returns to the trigger" },
			)
			.toBe(true);
	});
});

test.describe("F3/F4 — Escape behaviour", () => {
	test("the prompt dialog closes on Escape", async ({ page }) => {
		await panel.goto(page, "#/dashboard");
		await page.evaluate(() => {
			window.showPrompt("pin probe", "", "Pin");
		});
		await expect(page.locator("#prompt-dialog")).toBeVisible();
		await page.keyboard.press("Escape");
		await expect(page.locator("#prompt-dialog")).toBeHidden();
	});

	test("a bare Escape never destroys the persistent dialogs", async ({
		page,
	}) => {
		await panel.goto(page, "#/dashboard");
		await page.keyboard.press("Escape");
		await page.keyboard.press("Escape");
		await expect(page.locator("#confirm-dialog")).toHaveCount(1);
		await expect(page.locator("#prompt-dialog")).toHaveCount(1);
		await expect(page.locator("#typeconfirm-dialog")).toHaveCount(1);
		// And the type-confirm dialog still opens after the bare Escapes —
		// the old bug destroyed it for good and every later delete aborted
		// silently (showTypeConfirm resolves false on a missing node).
		const opened = await page.evaluate(async () => {
			const p = window.showTypeConfirm("xyz", "pin probe");
			await new Promise((r) => setTimeout(r, 150));
			const d = document.getElementById("typeconfirm-dialog");
			const ok = !!d && !d.classList.contains("is-hidden");
			document.getElementById("typeconfirm-cancel")?.click();
			await p;
			return ok;
		});
		expect(opened).toBe(true);
	});
});

test.describe("F5 — keyboard entry where there was none (wave B)", () => {
	test("the upload drop zone is a button with its action", async ({ page }) => {
		await panel.goto(page, "#/files");
		const zone = page.locator("#file-drop-zone");
		await expect(zone).toBeVisible({ timeout: 15000 });
		// The drop zone was a div with a click action until wave B — the
		// upload path had no keyboard entry at all. The pin names the
		// contract: a button carrying the manual trigger action.
		expect(await zone.evaluate((el) => el.tagName)).toBe("BUTTON");
		await expect(zone).toHaveAttribute(
			"data-action",
			"manual:triggerFileUpload",
		);
	});

	test("the lightbox thumbnail is a named button", async ({ page }) => {
		await panel.goto(page, "#/files");
		// The seed carries no images; the pin uploads one through the panel's
		// own API client (the same provisioning the sweep jobs use) and
		// re-enters the screen so the list renders it.
		await page.evaluate(async () => {
			const fd = new FormData();
			fd.append(
				"file",
				new Blob(
					['<svg xmlns="http://www.w3.org/2000/svg" width="4" height="4"><rect width="4" height="4" fill="#0ea5e9"/></svg>'],
					{ type: "image/svg+xml" },
				),
				"a11y-pin-thumb.svg",
			);
			await window.api.request(window.api.path("/api/files/upload.php"), {
				method: "POST",
				body: fd,
			});
		});
		await panel.goto(page, "#/files");
		const thumb = page.locator("button.file-thumbnail").first();
		await expect(thumb).toBeVisible({ timeout: 15000 });
		// The div + click + cursor:pointer shape had no keyboard entry; the
		// button carries an explicit name (the sweep's name chain reads the
		// element's own attributes, not a descendant img's alt).
		await expect(thumb).toHaveAttribute("data-action", "openImageLightbox");
		const label = await thumb.getAttribute("aria-label");
		expect(label).toBeTruthy();
		expect(label).not.toBe("files.open_image_preview");
	});
});

test.describe("F6/F7 — the dialog contract beyond the persistent dialogs (wave C)", () => {
	test("the shortcuts modal traps Tab and returns focus", async ({ page }) => {
		await panel.goto(page, "#/dashboard");
		// A known opener so the focus return is measurable — the same
		// first-visible-focusable trick the F2 pin uses (the first DOM match
		// can sit in the hidden login screen, where focus() is a no-op).
		await page.evaluate(() => {
			const t = Array.from(document.querySelectorAll("button, a[href]")).find(
				(el) => el.getClientRects().length > 0,
			);
			t.id = "a11y-pin-shortcuts-trigger";
			t.focus();
		});
		await expect
			.poll(() => page.evaluate(() => document.activeElement?.id), {
				message: "the opener holds focus before the modal opens",
			})
			.toBe("a11y-pin-shortcuts-trigger");
		await page.keyboard.press("?");
		await expect(page.locator("#shortcuts-modal")).toBeVisible();
		// Focus enters the modal — before wave C's fix it stayed outside.
		const inside = () =>
			page.evaluate(
				() =>
					document
						.getElementById("shortcuts-modal")
						?.contains(document.activeElement) ?? false,
			);
		await expect
			.poll(inside, { message: "focus enters the modal on open" })
			.toBe(true);
		for (let i = 0; i < 6; i++) {
			await page.keyboard.press("Tab");
			expect(await inside(), `Tab ${i + 1} escaped the modal`).toBe(true);
		}
		await page.keyboard.press("Escape");
		await expect(page.locator("#shortcuts-modal")).toHaveCount(0);
		await expect
			.poll(
				async () =>
					page.evaluate(
						() => document.activeElement?.id === "a11y-pin-shortcuts-trigger",
					),
				{ message: "focus returns to the opener" },
			)
			.toBe(true);
	});

	test("the lightbox traps Tab and returns focus to its trigger", async ({
		page,
	}) => {
		await panel.goto(page, "#/files");
		// Two images so the viewer has a step list (the seed carries none).
		await page.evaluate(async () => {
			for (const name of ["a11y-pin-lb-a.svg", "a11y-pin-lb-b.svg"]) {
				const fd = new FormData();
				fd.append(
					"file",
					new Blob(
						['<svg xmlns="http://www.w3.org/2000/svg" width="4" height="4"><rect width="4" height="4" fill="#0ea5e9"/></svg>'],
						{ type: "image/svg+xml" },
					),
					name,
				);
				await window.api.request(window.api.path("/api/files/upload.php"), {
					method: "POST",
					body: fd,
				});
			}
		});
		await panel.goto(page, "#/files");
		const thumb = page.locator("button.file-thumbnail").first();
		await expect(thumb).toBeVisible({ timeout: 15000 });
		await thumb.focus();
		await page.keyboard.press("Enter");
		await expect(page.locator("#image-lightbox")).toBeVisible();
		// Wave B: focus enters on the close button. Wave C: Tab cycles inside
		// the viewer — before the trap, past the copy-URL button Tab walked
		// out to the page behind the overlay.
		expect(
			await page.evaluate(
				() => document.activeElement?.classList.contains("lightbox-close"),
			),
		).toBe(true);
		const inside = () =>
			page.evaluate(
				() =>
					document
						.getElementById("image-lightbox")
						?.contains(document.activeElement) ?? false,
			);
		for (let i = 0; i < 6; i++) {
			await page.keyboard.press("Tab");
			expect(await inside(), `Tab ${i + 1} escaped the viewer`).toBe(true);
		}
		await page.keyboard.press("Escape");
		await expect(page.locator("#image-lightbox")).toHaveCount(0);
		await expect
			.poll(
				async () =>
					page.evaluate(
						() =>
							document.activeElement?.getAttribute("data-action") ===
							"openImageLightbox",
					),
				{ message: "focus returns to the thumbnail" },
			)
			.toBe(true);
	});
});

test.describe("F8 — the typeconfirm name gate (wave C)", () => {
	test("OK stays disabled until the exact name is typed, Enter confirms", async ({
		page,
	}) => {
		await panel.goto(page, "#/dashboard");
		const initiallyDisabled = await page.evaluate(async () => {
			const p = window.showTypeConfirm("pin-name", "pin probe");
			await new Promise((r) => setTimeout(r, 150));
			p.then((v) => {
				window.__pinTypeConfirmResult = v;
			});
			return document.getElementById("typeconfirm-ok")?.disabled === true;
		});
		expect(initiallyDisabled).toBe(true);
		// The input holds focus on open — type a mismatch, then the exact
		// name, all keyboard-only.
		await page.keyboard.type("wrong");
		expect(
			await page.evaluate(() => document.getElementById("typeconfirm-ok")?.disabled),
		).toBe(true);
		await page.keyboard.press("Control+a");
		await page.keyboard.type("pin-name");
		expect(
			await page.evaluate(
				() => document.getElementById("typeconfirm-ok")?.disabled === false,
			),
		).toBe(true);
		await page.keyboard.press("Enter");
		await expect
			.poll(() => page.evaluate(() => window.__pinTypeConfirmResult), {
				message: "Enter with the exact name confirms",
			})
			.toBe(true);
		await expect(page.locator("#typeconfirm-dialog")).toBeHidden();
	});
});

test.describe("F9 — the dialog contract beyond the persistent dialogs (PANELUI-15 wave)", () => {
	// The Tab-trail re-walk (the audit's observe7 shape): open the modal,
	// measure focus-in, walk Tab through it, close with Escape, and measure
	// the focus return. The old behaviour reddens here: Tab walked out of
	// the revision modals on the first press (measured), and the wizard
	// never took focus at all (it stayed on the opener button).

	/** Focus enters the modal and never leaves it across the Tab presses. */
	const tabTrailInside = async (page, modalSelector, presses = 12) => {
		const inside = () =>
			page.evaluate(
				(sel) =>
					document.querySelector(sel)?.contains(document.activeElement) ??
					false,
				modalSelector,
			);
		await expect
			.poll(inside, { message: "focus enters the modal on open" })
			.toBe(true);
		for (let i = 0; i < presses; i++) {
			await page.keyboard.press("Tab");
			expect(await inside(), `Tab ${i + 1} escaped the modal`).toBe(true);
		}
	};

	test("the revision modal keeps the dialog contract", async ({ page }) => {
		const title = panel.unique("E2E Rev-Contract");
		await panel.goto(page, "#/collections/news/entries/new");
		await page.fill("#field-title", title);
		await page.click("#save-entry-btn");
		await panel.waitForToast(page);
		// PANELUI-11: create lands on the entry's editor — the History
		// button is right there.
		await page.click('[data-action="openRevisionHistory"]');
		await expect(page.locator("#revision-history-modal")).toBeVisible();
		await tabTrailInside(page, "#revision-history-modal");
		await page.keyboard.press("Escape");
		await expect(page.locator("#revision-history-modal")).toBeHidden();
		await expect
			.poll(
				() =>
					page.evaluate(
						() =>
							document.activeElement?.getAttribute("data-action") ===
							"openRevisionHistory",
					),
				{ message: "focus returns to the opener" },
			)
			.toBe(true);
	});

	test("the create-folder modal keeps the dialog contract", async ({ page }) => {
		await panel.goto(page, "#/files");
		await page.click('[data-action="showCreateFolderModal"]');
		await expect(page.locator("#create-folder-modal")).toBeVisible();
		await tabTrailInside(page, "#create-folder-modal");
		await page.keyboard.press("Escape");
		await expect(page.locator("#create-folder-modal")).toBeHidden();
		await expect
			.poll(
				() =>
					page.evaluate(
						() =>
							document.activeElement?.getAttribute("data-action") ===
							"showCreateFolderModal",
					),
				{ message: "focus returns to the opener" },
			)
			.toBe(true);
	});

	test("the collection wizard keeps the dialog contract", async ({ page }) => {
		await panel.goto(page, "#/collections");
		await page.click('[data-action="showCreateCollectionModal"]');
		await expect(page.locator("#create-collection-modal")).toBeVisible();
		await tabTrailInside(page, "#create-collection-modal");
		await page.keyboard.press("Escape");
		await expect(page.locator("#create-collection-modal")).toBeHidden();
		await expect
			.poll(
				() =>
					page.evaluate(
						() =>
							document.activeElement?.getAttribute("data-action") ===
							"showCreateCollectionModal",
					),
				{ message: "focus returns to the opener" },
			)
			.toBe(true);
	});
});
