/**
 * E40 — labels that had no catalog key at all.
 *
 * E39's counter can only see text that equals an English catalog value. A wider probe
 * (visible text that is not any German catalog value, data excluded by a named rule)
 * found a third class: literals the catalog has no key for. Measured in the live panel
 * (Apache worktree route, admin, UI `de`, 1440 x 900) over ten views: 51 occurrences,
 * 29 distinct strings.
 *
 * After the change: 30 occurrences, 21 distinct — and every one of those resolves to a
 * catalog key once the rendered `{count}` is substituted (measured key by key), or is
 * data / a product name by the named rule. Unresolved English UI labels: 0.
 *
 * Rendered German read back from the live DOM:
 *   #/site        Allgemein · Sprachen · System | Seitentitel · Beschreibung | Einstellungen speichern
 *   #/users       Neuer Benutzer · Alle Benutzer (1)
 *   #/blueprints  Blueprint bearbeiten · Einträge ansehen · 2 Felder
 *   #/pages       Alle Seiten (2)
 *   skip link     Zum Hauptinhalt springen
 */

const fs = require("fs");
const path = require("path");

const PANEL = path.join(__dirname, "..", "panel");
const app = fs.readFileSync(path.join(PANEL, "js", "app.js"), "utf8");
// GODFILE-22 stage 4 (issue #191): the blueprint fields_heading key moved
// with the editor renderer into components/blueprintEditor.js.
const blueprintEditorModule = fs.readFileSync(
	path.join(PANEL, "js", "components", "blueprintEditor.js"),
	"utf8",
);
// QUALITY-02 moved the pages route group to panel/js/routes/pages.js; the
// count-needle scan below covers both sources (heading.all_pages lives in the
// module's /pages list handler).
const pagesRoute = fs.readFileSync(
	path.join(PANEL, "js", "routes", "pages.js"),
	"utf8",
);
// QUALITY-02 moved the /extensions route to panel/js/routes/extensions.js;
// the filterChip needle below covers both sources.
const extensionsRoute = fs.readFileSync(
	path.join(PANEL, "js", "routes", "extensions.js"),
	"utf8",
);
// QUALITY-02 route wave: the /site card layout moved to routes/site.js. The
// catalog needles for the moved cards are read from the module source; the
// scan is widened, the assertion strength is unchanged.
const siteRoute = fs.readFileSync(path.join(PANEL, "js", "routes", "site.js"), "utf8");
// GODFILE-17 PR B (issue #107) moved the settings tab renderers and the
// site/locale form actions to components/settings.js; the settings needles
// below follow the code — the same widening mechanism as the route reads.
const settingsModule = fs.readFileSync(
	path.join(PANEL, "js", "components", "settings.js"),
	"utf8",
);
// GODFILE-22 stage 1 (issue #130) moved Collection Actions to
// components/collectionActions.js; the saveCollectionSettings needle below
// follows the code — the same widening mechanism.
const collectionActionsModule = fs.readFileSync(
	path.join(PANEL, "js", "components", "collectionActions.js"),
	"utf8",
);
// GODFILE-22 stage 1 (issue #130) moved the collection/blueprint card to
// components/dashboardViews.js; the card needles below follow the code —
// the same widening mechanism.
const dashboardViewsModule = fs.readFileSync(
	path.join(PANEL, "js", "components", "dashboardViews.js"),
	"utf8",
);
// GODFILE-22 stage 1 (issue #130) moved the translation overviews to
// components/translationOverviews.js; the count-needle scan below follows
// the code — the same widening mechanism.
const translationOverviewsModule = fs.readFileSync(
	path.join(PANEL, "js", "components", "translationOverviews.js"),
	"utf8",
);
const indexPhp = fs.readFileSync(path.join(PANEL, "index.php"), "utf8");
const en = JSON.parse(fs.readFileSync(path.join(PANEL, "translations", "en.json"), "utf8"));
const de = JSON.parse(fs.readFileSync(path.join(PANEL, "translations", "de.json"), "utf8"));

describe("E40: the literals that had no key are gone from the markup", () => {
	test("the skip link carries a catalog key", () => {
		expect(indexPhp).toContain('class="skip-link" data-i18n="a11y.skip_to_content"');
	});

	test("the blueprint card buttons are built from the catalog", () => {
		expect(app).not.toContain('class="btn btn-sm btn-primary">Edit Blueprint</a>');
		expect(app).not.toContain('class="btn btn-sm btn-outline">View Entries</a>');
		// the card markup lives in components/dashboardViews.js since
		// GODFILE-22 stage 1 (issue #130) — the literals stay gone from both
		// sources, the translated needles are read where the code is.
		expect(dashboardViewsModule).not.toContain('class="btn btn-sm btn-primary">Edit Blueprint</a>');
		expect(dashboardViewsModule).not.toContain('class="btn btn-sm btn-outline">View Entries</a>');
		expect(dashboardViewsModule).toContain('i18n.t("blueprint.edit")');
		expect(dashboardViewsModule).toContain('i18n.t("collection.view_entries")');
	});

	test("the settings cards, labels and save buttons are built from the catalog", () => {
		expect(app).not.toContain('<h4 class="extension-name">General</h4>');
		expect(siteRoute).not.toContain('<h4 class="extension-name">General</h4>');
		// GODFILE-17 PR B (issue #107): the settings markup lives in
		// components/settings.js now — the literals stay gone from both
		// sources, the translated needles are read where the code is.
		expect(app).not.toContain('<label for="site-title">Site Title</label>');
		expect(settingsModule).not.toContain(
			'<label for="site-title">Site Title</label>',
		);
		expect(app).not.toContain('<label for="site-description">Description</label>');
		expect(settingsModule).not.toContain(
			'<label for="site-description">Description</label>',
		);
		expect(app).not.toContain('data-action="saveSiteSettings">Save Settings<');
		expect(settingsModule).not.toContain(
			'data-action="saveSiteSettings">Save Settings<',
		);
		// the same call site, now translated — the modal lives in the
		// component since GODFILE-22 stage 1 (issue #130)
		expect(collectionActionsModule).toContain('data-action="saveCollectionSettings" data-params=\'{"raw":"${escapeHtml(name)}"}\'>${escapeHtml(i18n.t("settings.save"))}');
		// the card header lives in the extracted route module
		expect(siteRoute).toContain('i18n.t("settings.general")');
		expect(settingsModule).toContain('i18n.t("settings.site_title")');
		expect(settingsModule).toContain('i18n.t("settings.description")');
		expect(settingsModule).toContain('i18n.t("settings.save")');
	});

	test("the field count is a key with singular and plural form, both sites", () => {
		expect(app).not.toContain('field${fieldCount === 1 ? "" : "s"}');
		// PANELUI-02b: both card variants share one meta site, so the key is
		// selected once per card and the count span carries data-i18n, which is
		// what makes a locale switch re-label it without a re-render. The card
		// lives in components/dashboardViews.js since GODFILE-22 stage 1
		// (issue #130) — the needles are read where the code is.
		expect(dashboardViewsModule).toContain('fieldCount === 1 ? "field.count_one" : "field.count_many"');
		expect(dashboardViewsModule).toContain('i18n.t(fieldCountKey, { count: fieldCount })');
		expect(dashboardViewsModule).toContain('data-i18n="${fieldCountKey}" data-i18n-params');
	});

	test("the blueprint sidebar heading is a key at all five sites", () => {
		// GODFILE-22 stage 3 (issue #162): the wizard's step-4 review moved
		// to components/collectionWizard.js with its fields_heading site —
		// the scan follows the code (the count keeps its meaning).
		// GODFILE-22 stage 3 (issue #175): the presets loader moved to
		// components/blueprintPresets.js with the fifth site.
		// GODFILE-22 stage 3 (issue #177): two of the sidebar-heading sites
		// moved with the field-operations region to
		// components/blueprintFieldCrud.js — the scan follows the code (the
		// count keeps its meaning).
		const collectionWizard = fs.readFileSync(
			path.join(PANEL, "js", "components", "collectionWizard.js"),
			"utf8",
		);
		const blueprintPresets = fs.readFileSync(
			path.join(PANEL, "js", "components", "blueprintPresets.js"),
			"utf8",
		);
		const blueprintFieldCrud = fs.readFileSync(
			path.join(PANEL, "js", "components", "blueprintFieldCrud.js"),
			"utf8",
		);
		const combined =
			app +
			"\n" +
			collectionWizard +
			"\n" +
			blueprintPresets +
			"\n" +
			blueprintFieldCrud +
			// GODFILE-22 stage 4 (issue #191): the editor renderer's heading
			// moved with the cluster into components/blueprintEditor.js.
			"\n" +
			blueprintEditorModule;
		expect(combined).not.toContain("`Fields (${");
		expect(combined).not.toContain("<h4>Fields (");
		expect(combined).not.toContain("<strong>Fields (");
		const sites = combined.match(/i18n\.t\("blueprint\.fields_heading"/g) || [];
		if (sites.length < 5) {
			throw new Error(`expected at least 5 blueprint.fields_heading sites, found ${sites.length}`);
		}
	});

	test("counts are inside the key, not glued onto a translated label", () => {
		// `i18n.t("x") (n)` renders a value no catalog entry can match, which makes every
		// such count invisible to a translation audit.
		const glued =
			(app + "\n" + translationOverviewsModule).match(
				/i18n\.t\("[a-z0-9._-]+"\)\}\s*\(\$\{[^)]*\}\)/g,
			) || [];
		expect(glued).toEqual([]);
		// heading.all_pages moved with the /pages list route (QUALITY-02)
		expect(app + "\n" + pagesRoute).toContain('i18n.t("heading.all_pages", { count: pages.length })');
		// the translation overviews moved to the component (GODFILE-22 stage 1)
		expect(app + "\n" + translationOverviewsModule).toContain(
			'i18n.t("translation.filter_all_count", { count: items.length })',
		);
		expect(app + "\n" + blueprintEditorModule).toContain(
			'i18n.t("blueprint.fields_heading", { count: fields.length })',
		);
	});

	test("the extension filter chip takes its key as a literal so the guard can see it", () => {
		// the /extensions route moved to routes/extensions.js (QUALITY-02)
		expect(app + "\n" + extensionsRoute).toContain('const filterChip = (filter, key, count)');
		// the chip calls moved with the /extensions route (QUALITY-02)
		const ext = app + "\n" + extensionsRoute;
		for (const key of [
			"extension.filter_all_count",
			"extension.filter_active_count",
			"extension.filter_inactive_count",
		]) {
			expect(ext).toContain(`"${key}",`);
		}
		// A key built from a template literal is invisible to the catalog scanner.
		expect(ext).not.toContain("extension.filter_${filter}_count");
	});
});

describe("E40: every new key exists in both catalogs", () => {
	const KEYS = [
		"a11y.skip_to_content",
		"blueprint.edit",
		"blueprint.fields_heading",
		"collection.view_entries",
		"settings.general",
		"settings.site_title",
		"settings.description",
		"settings.save",
		"users.new",
		"field.count_one",
		"field.count_many",
		"field.help_placeholder",
		"extension.filter_all_count",
		"extension.filter_active_count",
		"extension.filter_inactive_count",
		"translation.filter_all_count",
		"translation.filter_untranslated_count",
		"translation.filter_outdated_count",
		"translation.filter_complete_count",
	];

	test("en and de both carry them, with the same placeholders", () => {
		const placeholders = (s) => (s.match(/\{\w+\}/g) || []).sort().join(",");
		for (const key of KEYS) {
			if (!en[key]) throw new Error(`en.json is missing ${key}`);
			if (!de[key]) throw new Error(`de.json is missing ${key}`);
			if (placeholders(en[key]) !== placeholders(de[key])) {
				throw new Error(`${key}: placeholders differ between en and de`);
			}
		}
	});

	test("the interpolated count keys actually interpolate", () => {
		const render = (catalog, key, vars) =>
			Object.entries(vars).reduce(
				(acc, [name, value]) => acc.replace(`{${name}}`, String(value)),
				catalog[key],
			);
		expect(render(de, "field.count_many", { count: 14 })).toBe("14 Felder");
		expect(render(de, "field.count_one", { count: 1 })).toBe("1 Feld");
		expect(render(de, "blueprint.fields_heading", { count: 7 })).toBe("Felder (7)");
		expect(render(de, "extension.filter_all_count", { count: 2 })).toBe("Alle (2)");
		expect(render(en, "extension.filter_inactive_count", { count: 2 })).toBe("Inactive (2)");
	});
});

describe("E40: the decision that extension manifest names stay", () => {
	test("the card name still comes from the extension record, not from a catalog key", () => {
		// Owner decision 2026-10-04: the manifest name is the extension's own name - it is the
		// same string as the install path and the extension's own documentation. Only the
		// core-authored cards (Allgemein / Sprachen / System) are catalog values.
		// the card markup moved with the /extensions route (QUALITY-02)
		expect(app + "\n" + extensionsRoute).toContain('<h4 class="extension-name"${metaTitle}>${escapeHtml(p.name)}</h4>');
		// the three core-authored card headers moved to routes/site.js with the /site layout
		expect(siteRoute).toContain('i18n.t("settings.general")');
		expect(siteRoute).toContain('i18n.t("settings.system")');
		expect(siteRoute).toContain('i18n.t("heading.languages")');
	});
});
