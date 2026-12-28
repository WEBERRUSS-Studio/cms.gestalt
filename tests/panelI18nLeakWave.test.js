/**
 * PANELUI-14 (issue #514) — the i18n leak wave.
 *
 * The wave's shape, pinned so the next ad-hoc string reddens: every named
 * site carries its catalog read (positive) and no longer the ad-hoc
 * literal (negative — reverting a site reddens). The catalog carries every
 * new key in both languages (completeness), and the pre-auth seed subset
 * (PANELUI-12) carries the lockout keys — the lockout happens pre-auth, so
 * the subset must reach it.
 */

const fs = require("fs");
const path = require("path");

const PANEL_DIR = path.join(__dirname, "..", "panel");
const read = (rel) => fs.readFileSync(path.join(PANEL_DIR, rel), "utf8");
const en = JSON.parse(read("translations/en.json"));
const de = JSON.parse(read("translations/de.json"));

const count = (src, needle) =>
	(src.match(new RegExp(needle.replace(/[.*+?^${}()|[\]\\]/g, "\\$&"), "g")) ||
		[]).length;

describe("the leak wave — named sites wired, ad-hoc literals gone", () => {
	test("utilities.js: the toast titles come from the catalog", () => {
		const src = read("js/components/utilities.js");
		expect(src).toContain('i18n.t("toast.title_');
		expect(src).not.toContain('success: "Success"');
		expect(src).not.toContain('error: "Error"');
	});

	test("entryActions.js: the toasts, the confirm and the trashed flag come from the catalog", () => {
		const src = read("js/components/entryActions.js");
		expect(src).toContain('i18n.t("toast.entry_updated")');
		expect(src).toContain('i18n.t("toast.entry_created")');
		expect(src).toContain('i18n.t("toast.translation_saved"');
		expect(src).toContain('i18n.t("confirm.delete_entry"');
		expect(src).toContain('i18n.t("toast.entry_trashed"');
		expect(src).toContain('i18n.t("toast.entry_deleted"');
		// The failure fallback of the same block — the key existed all along.
		expect(src).toContain('i18n.t("toast.failed_delete_entry")');
		// The flag the client used to ignore drives the outcome: the trashed
		// arm names the trash, the hard arm says deleted.
		expect(src).toContain("result.trashed");
		expect(src).not.toContain("Entry updated successfully.");
		expect(src).not.toContain("Entry created successfully.");
		expect(src).not.toContain("This cannot be undone.");
		expect(src).not.toContain('Entry "${entryId}" deleted.');
	});

	test("trash.js: the count and the button come from the catalog", () => {
		const src = read("js/routes/trash.js");
		expect(src).toContain('i18n.t("trash.count"');
		expect(src).toContain('i18n.t("trash.empty_button")');
		expect(src).toContain('i18n.t("trash.access_denied")');
		expect(src).not.toContain("You do not have permission to access the trash.");
		expect(src).not.toContain("item(s)");
		expect(src).not.toContain(">Empty Trash<");
	});

	test("trash.js: the remaining row metadata and restore action come from the catalog", () => {
		const src = read("js/routes/trash.js");
		expect(src).toContain('i18n.t("trash.deleted_at"');
		expect(src).toContain('i18n.t("trash.deleted_by"');
		expect(src).toContain('i18n.t("action.restore")');
		expect(src).not.toContain("deleted ${escapeHtml(deletedAt)}");
		expect(src).not.toContain("by ${escapeHtml(deletedBy)}");
		expect(src).not.toContain(">Restore</button>");
	});

	test("fileUsage.js: the permanent-delete confirm and both sweep outcomes come from the catalog", () => {
		const src = read("js/components/fileUsage.js");
		expect(src).toContain('i18n.t("confirm.delete_permanent"');
		expect(src).toContain('i18n.t("toast.empty_trash_success"');
		expect(src).toContain('i18n.t("toast.empty_trash_partial"');
		expect(src).not.toContain('Permanently delete "${slug}"? This cannot be undone.');
		expect(src).not.toContain("Deleted ${deleted} item(s) permanently.");
		expect(src).not.toContain("Deleted ${deleted} of ${total} item(s) — ${failed} remain.");
	});

	test("revisionHistory.js: both timelines' strings come from the catalog", () => {
		const src = read("js/components/revisionHistory.js");
		expect(count(src, 'i18n.t("revision.no_summary")')).toBe(2);
		expect(count(src, 'i18n.t("revision.restore")')).toBe(2);
		expect(count(src, 'i18n.t("revision.restore_confirm")')).toBe(2);
		expect(src).not.toContain('|| "no summary"');
		expect(src).not.toContain(">Restore</button>");
		expect(src).not.toContain(
			'"Restore this revision? Current changes will be saved as a new revision."',
		);
	});

	test("fileArea.js: the folder-rename actions come from the catalog", () => {
		const src = read("js/components/fileArea.js");
		expect(src).toContain('i18n.t("action.save")');
		expect(src).toContain('i18n.t("action.cancel")');
		expect(src).not.toContain("'>Save</button>");
		expect(src).not.toContain("'>Cancel</button>");
	});

	test("keyboardShortcuts.js: the modal's title and actions come from the catalog", () => {
		const src = read("js/keyboardShortcuts.js");
		expect(src).toContain('i18n.t("shortcuts.title")');
		expect(src).toContain("shortcuts.action_save");
		expect(src).toContain("shortcuts.action_close");
		expect(src).toContain("shortcuts.action_navigate");
		expect(src).toContain("shortcuts.action_back");
		expect(src).toContain("shortcuts.action_show");
		expect(src).not.toContain("<h3>Keyboard Shortcuts</h3>");
		expect(src).not.toContain('"Save entry / blueprint"');
		expect(src).not.toContain('"Close modal / lightbox"');
	});

	test("settings.js: the languages description comes from the catalog", () => {
		const src = read("js/components/settings.js");
		expect(src).toContain('i18n.t("settings.languages_desc")');
		expect(src).not.toContain("Configure the languages available");
	});

	test("updates.js: the heading and the loading line come from the catalog", () => {
		const src = read("js/routes/updates.js");
		expect(src).toContain('i18n.t("updates.title")');
		expect(src).toContain('i18n.t("updates.loading")');
		expect(src).not.toContain("<h3>System Updates</h3>");
		expect(src).not.toContain("Loading update info...");
	});

	test("index.php: the dialog h3s carry data-i18n; the subset carries the lockout keys", () => {
		const src = read("index.php");
		// The prompt and typeconfirm h3s — the keys existed, the attributes
		// were missing (the sibling conflict h3 carried one all along).
		expect(src).toContain('data-i18n="prompt.title"');
		expect(src).toContain('data-i18n="confirm.type_to_confirm_title"');
		// The confirm family's static title — showConfirm reads the catalog,
		// the markup now matches.
		expect(src).toContain('data-i18n="confirm-title"');
		// The lockout happens pre-auth: PANELUI-12's subset must carry the
		// three lockout keys or the message falls through to the key.
		expect(src).toContain("'login.lockout_seconds'");
		expect(src).toContain("'login.lockout_minute'");
		expect(src).toContain("'login.lockout_minutes'");
	});

	test("entryRender.js: the history tooltip uses the modal's own heading key", () => {
		const src = read("js/components/entryRender.js");
		expect(src).toContain('i18n.t("page.history")');
		// UX-FS-13: the tooltip and the modal heading must not disagree
		// inside one locale — the hardcoded title is gone.
		expect(src).not.toContain('title="Revision History"');
	});

	test("store/auth.js: the lockout message comes from the catalog", () => {
		const src = read("js/store/auth.js");
		// The guard binds t() when i18n is present (degraded environments
		// keep the server's message instead of crashing) — the keys are the
		// pin, not the call shape.
		expect(src).toContain('"login.lockout_seconds"');
		expect(src).toContain('"login.lockout_minute"');
		expect(src).toContain('"login.lockout_minutes"');
		expect(src).toContain('"error.login_failed"');
		expect(src).not.toContain("Too many login attempts");
		expect(src).not.toContain('"Login failed"');
	});
});

describe("the wave's keys — the catalog carries them in both languages", () => {
	const NEW_KEYS = [
		"toast.title_success",
		"toast.title_error",
		"toast.title_warning",
		"toast.title_info",
		"toast.entry_updated",
		"toast.entry_created",
		"toast.translation_saved",
		"toast.entry_trashed",
		"toast.entry_deleted",
		"confirm.delete_entry",
		"trash.count",
		"trash.empty_button",
		"trash.access_denied",
		"trash.deleted_at",
		"trash.deleted_by",
		"action.restore",
		"confirm.delete_permanent",
		"toast.empty_trash_success",
		"toast.empty_trash_partial",
		"revision.no_summary",
		"revision.restore",
		"revision.restore_confirm",
		"shortcuts.title",
		"shortcuts.action_save",
		"shortcuts.action_close",
		"shortcuts.action_navigate",
		"shortcuts.action_back",
		"shortcuts.action_show",
		"settings.languages_desc",
		"updates.title",
		"updates.loading",
		"login.lockout_seconds",
		"login.lockout_minute",
		"login.lockout_minutes",
	];

	test.each(NEW_KEYS)("the catalog carries %s in en and de", (key) => {
		expect(typeof en[key]).toBe("string");
		expect(en[key].length).toBeGreaterThan(0);
		expect(typeof de[key]).toBe("string");
		expect(de[key].length).toBeGreaterThan(0);
	});

	test("the residual trash keys keep their placeholders aligned", () => {
		const keys = [
			"trash.deleted_at",
			"trash.deleted_by",
			"confirm.delete_permanent",
			"toast.empty_trash_success",
			"toast.empty_trash_partial",
		];
		const placeholders = (value) => (value.match(/\{\w+\}/g) || []).sort().join(",");
		for (const key of keys) {
			expect(placeholders(en[key])).toBe(placeholders(de[key]));
		}
		expect(de["trash.deleted_at"]).toBe("gelöscht {date}");
		expect(de["trash.deleted_by"]).toBe("von {user}");
		expect(de["action.restore"]).toBe("Wiederherstellen");
	});

	test("the real catalog interpolator renders the residual German messages", () => {
		const { I18n } = require("../panel/js/i18n.js");
		const render = (key, params = {}) => {
			const translator = new I18n();
			translator.locale = "de";
			translator.translations = { en, de };
			return translator.t(key, params);
		};

		expect(render("trash.deleted_at", { date: "01.12.2026" })).toBe(
			"gelöscht 01.12.2026",
		);
		expect(render("trash.deleted_by", { user: "admin" })).toBe("von admin");
		expect(render("action.restore")).toBe("Wiederherstellen");
		expect(render("confirm.delete_permanent", { slug: "old-1" })).toBe(
			'"old-1" endgültig löschen? Dies kann nicht rückgängig gemacht werden.',
		);
		expect(render("toast.empty_trash_success", { deleted: 3 })).toBe(
			"3 Eintrag(e) endgültig gelöscht.",
		);
		expect(
			render("toast.empty_trash_partial", { deleted: 1, total: 3, failed: 2 }),
		).toBe("1 von 3 Eintrag(e) gelöscht — 2 verbleiben.");
	});

	test("the trash access denial renders in both locales without a raw key", () => {
		const { I18n } = require("../panel/js/i18n.js");
		const render = (locale) => {
			const translator = new I18n();
			translator.locale = locale;
			translator.translations = { en, de };
			return translator.t("trash.access_denied");
		};

		expect(render("en")).toBe("You do not have permission to access the trash.");
		expect(render("de")).toBe("Du hast keine Berechtigung, auf den Papierkorb zuzugreifen.");
	});
});
