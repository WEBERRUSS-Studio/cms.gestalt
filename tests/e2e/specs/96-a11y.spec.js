/**
 * Accessibility pins — QUALITY-46 subtask 4. One pin per finding class of
 * the 2026-12-11 sweep (ops: .agents/audits/2026-12-11-panel-a11y-sweep.md):
 *
 *   F1  every swept control carries an accessible name
 *   F2  the confirm dialog traps Tab and returns focus to its trigger
 *   F3  Escape closes the open dialog (prompt included)
 *   F4  a bare Escape never destroys the persistent dialogs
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
