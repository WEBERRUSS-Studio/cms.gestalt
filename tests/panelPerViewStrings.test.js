/**
 * E39 — the per-view labels go through the catalog.
 *
 * Measured in the live panel (Apache worktree route, admin, UI `de`, 1440 x 900),
 * counting visible elements whose own text equals an English catalog value while the
 * German value for that key differs:
 *
 *   view           before  after
 *   -------------  ------  -----
 *   #/dashboard        3      0
 *   #/pages            0      0
 *   #/collections      1      0
 *   #/globals          0      0
 *   #/files            1      0
 *   #/trash            0      0
 *   #/blueprints       1      0
 *   #/site             1      0
 *   #/users            4      0
 *   #/extensions          0      0
 *   total             11      0
 *
 * Rendered German after the change (same session):
 *   dashboard stats   Seiten · Einträge · Dateien · Im Papierkorb
 *   collection meta   0 Einträge
 *   file badges       Bild
 *   users table       Benutzername · Rolle · Aktionen · Bearbeiten · Löschen
 *   languages card    Sprachen · 2 konfiguriert
 *
 * A second counter — raw keys in the DOM — found four keys that panel markup
 * references through data-i18n but no catalog contains. E38 made those visible:
 * before, the static English fallback stayed in the markup; after, the translations
 * pass replaced it with the raw key. Measured on #/trash: <p>heading.trash_empty_desc
 * </p>. The catalog guard now scans data-i18n attributes as well (CatalogSplitTest).
 */

const fs = require("fs");
const path = require("path");

const PANEL = path.join(__dirname, "..", "panel");
const app = fs.readFileSync(path.join(PANEL, "js", "app.js"), "utf8");
// GODFILE-22 stage 1 (issue #130) moved the Utilities region — fileTypeLabel
// among it — to components/utilities.js; the extraction track follows the code.
const utilities = fs.readFileSync(
	path.join(PANEL, "js", "components", "utilities.js"),
	"utf8",
);
// QUALITY-02 moved the /files route to panel/js/routes/files.js; the badge
// scan below covers both sources (the file-grid badge lives in the module).
const filesRoute = fs.readFileSync(
	 path.join(PANEL, "js", "routes", "files.js"),
	"utf8",
);
// QUALITY-02 moved the /trash route to panel/js/routes/trash.js; the E39
// scan below covers both route modules (heading.trash_empty_desc lives there).
const trashRoute = fs.readFileSync(
	path.join(PANEL, "js", "routes", "trash.js"),
	"utf8",
);
// QUALITY-02 moved the admin views (blueprints/users/api-tokens) to
// panel/js/routes/admin.js; the users-table test and the FIXED scan below
// cover both sources.
const adminRoute = fs.readFileSync(
	path.join(PANEL, "js", "routes", "admin.js"),
	"utf8",
);
// GODFILE-22 stage 1 (issue #130) moved Dashboard + Collection Card Helper to
// components/dashboardViews.js; the dashboard/card needles below follow the
// code — the same widening mechanism as the route reads.
const dashboardViews = fs.readFileSync(
	path.join(PANEL, "js", "components", "dashboardViews.js"),
	"utf8",
);
const dashboardScan = app + "\n" + dashboardViews;
const en = JSON.parse(fs.readFileSync(path.join(PANEL, "translations", "en.json"), "utf8"));
const de = JSON.parse(fs.readFileSync(path.join(PANEL, "translations", "de.json"), "utf8"));

describe("E39: dashboard, users, files and settings labels come from the catalog", () => {
	test("the dashboard stat labels are translated, not literals", () => {
		for (const key of ["page.pages", "collection.entries_link", "page.files", "stat.in_trash"]) {
			const needle = '<div class="stat-label">${escapeHtml(i18n.t("' + key + '"))}</div>';
			if (!dashboardScan.includes(needle)) throw new Error(`stat-label for ${key} is not built from the catalog`);
		}
	});

	test("no hardcoded English remains in the dashboard stat block", () => {
		const block = dashboardScan.match(/<div class="dashboard-stats">[\s\S]*?<div class="dashboard-activity">/);
		if (!block) throw new Error("the dashboard stat block is no longer recognisable");
		for (const literal of [">Pages<", ">Entries<", ">Files<", ">In Trash<"]) {
			expect(block[0]).not.toContain(literal);
		}
	});

	test("the users table header and row buttons are translated", () => {
		// the users view moved to routes/admin.js with the admin group (QUALITY-02)
		const admin = app + "\n" + adminRoute;
		const table = admin.match(/<table class="page-table">\s*<thead>[\s\S]*?<\/thead>/);
		if (!table) throw new Error("the users table header is no longer recognisable");
		expect(table[0]).not.toContain("<th>Username</th>");
		expect(table[0]).not.toContain("<th>Role</th>");
		expect(table[0]).not.toContain("<th>Actions</th>");
		expect(admin).toContain(`data-action="deleteUserConfirm"`);
		const userRow = admin.match(/data-action="deleteUserConfirm"[\s\S]{0,220}/);
		expect(userRow[0]).toContain(`i18n.t("action.delete")`);
	});

	test("the entry-count word is a key with singular and plural form", () => {
		expect(dashboardScan).toContain(`i18n.t(entryCount === 1 ? "collection.entry_singular" : "collection.entry_plural")`);
		expect(dashboardScan).not.toContain(`? "entry" : "entries"`);
	});

	test("the file-type badge label is translated while the category stays the CSS hook", () => {
		// GODFILE-22 stage 3 (issue #171): the picker badge moved to
		// components/revisionHistory.js with the file-picker region — the
		// scan follows the code, the rule does not move.
		const revisionHistory = fs.readFileSync(
			path.join(PANEL, "js", "components", "revisionHistory.js"),
			"utf8",
		);
		const badge = (app + "\n" + filesRoute + "\n" + revisionHistory).match(/<span class="file-type-badge \$\{escapeHtml\(fileType\)\}">[^<]*<\/span>/g);
		if (!badge || badge.length < 2) {
			throw new Error(`expected both file-grid and picker badges, found ${badge ? badge.length : 0}`);
		}
		for (const site of badge) {
			expect(site).toContain("fileTypeLabel(fileType)");
			expect(site).not.toContain("escapeHtml(fileType)}</span>");
		}
	});

	test("fileTypeLabel falls back to the generic key for an unknown category", () => {
		const helper = utilities.match(
			/function fileTypeLabel\(category\)[\s\S]*?\n\t\}/,
		);
		if (!helper)
			throw new Error("fileTypeLabel() is missing from utilities.js");

		const known = { image: "Bild", document: "Dokument" };
		const i18n = {
			t(key) {
				if (key === "file.type_other") return "Datei";
				const cat = key.replace("file.type_", "");
				return cat in known ? known[cat] : key;
			},
		};
		const fn = new Function("i18n", helper[0] + "; return fileTypeLabel;")(i18n);

		expect(fn("image")).toBe("Bild");
		expect(fn("document")).toBe("Dokument");
		// An unknown category must not render its raw key.
		expect(fn("spreadsheet")).toBe("Datei");
	});

	test("the settings cards and locale sections are translated", () => {
		expect(app).not.toContain('<h4 class="extension-name">Languages</h4>');
		expect(app).not.toContain("<h4>Quick Add Languages</h4>");
		expect(app).not.toContain("<h4>Add Custom Language</h4>");
		expect(app).not.toContain("${locales.length} configured");
	});
});

describe("E39: every key the converted sites use exists in both catalogs", () => {
	const KEYS = [
		"page.pages",
		"page.files",
		"collection.entries_link",
		"stat.in_trash",
		"collection.entry_singular",
		"collection.entry_plural",
		"dashboard.page_info",
		"file.type_image",
		"file.type_document",
		"file.type_video",
		"file.type_audio",
		"file.type_archive",
		"file.type_other",
		"field.title_label",
		"table.role",
		"table.actions",
		"login.username",
		"action.edit",
		"action.delete",
		"heading.languages",
		"locale.quick_add",
		"locale.custom_add",
		"locale.configured",
		"users.none",
	];

	test("en and de both carry them", () => {
		for (const key of KEYS) {
			if (!en[key]) throw new Error(`en.json is missing ${key}`);
			if (!de[key]) throw new Error(`de.json is missing ${key}`);
		}
	});

	test("the interpolated keys keep their placeholders in both languages", () => {
		for (const key of ["dashboard.page_info", "locale.configured"]) {
			const placeholders = (s) => (s.match(/\{\w+\}/g) || []).sort().join(",");
			expect(placeholders(en[key])).toBe(placeholders(de[key]));
			expect(placeholders(de[key]).length).toBeGreaterThan(0);
		}
	});
});

describe("E39: the four data-i18n references that had no catalog entry", () => {
	const FIXED = [
		"heading.trash_empty_desc",
		"heading.no_activity_desc",
		"heading.no_blueprints_desc",
		"heading.no_files_desc",
	];

	test("they are referenced as attributes in the markup", () => {
		for (const key of FIXED) {
			// heading.no_files_desc moved with /files, heading.trash_empty_desc
			// with /trash (QUALITY-02); heading.no_activity_desc with the
			// dashboard region (GODFILE-22 stage 1, issue #130)
			expect(app + "\n" + filesRoute + "\n" + trashRoute + "\n" + adminRoute + "\n" + dashboardViews).toContain(`data-i18n="${key}"`);
		}
	});

	test("and they resolve in both catalogs", () => {
		for (const key of FIXED) {
			if (!en[key]) throw new Error(`en.json is missing ${key} - it would render as a raw key`);
			if (!de[key]) throw new Error(`de.json is missing ${key} - it would render as a raw key`);
		}
	});
});
