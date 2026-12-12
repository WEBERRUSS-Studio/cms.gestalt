/**
 * GODFILE-14 — the entry render module (issue #101).
 *
 * The form renderer and the missing-fields indicator. The pins below are the
 * module seam's contract: the surface the façade exposes through
 * window.TranslationUX and the two branches every caller reads.
 */

require("../panel/js/components/entryFields.js");
require("../panel/js/components/entryRender.js");

describe("entryRender — the form renderer (GODFILE-14)", () => {
	let storeState;

	beforeEach(() => {
		storeState = {
			currentLocale: "en",
			defaultLocale: "en",
			defaultEntry: null,
			collectionFormSchema: {},
		};
		global.store = {
			get: (key) => storeState[key],
			can: () => true,
		};
		global.renderSectionHtml = jest.fn(
			(section, html) => `<section>${html}</section>`,
		);
		global.generateFieldHtml = jest.fn(() => "<input>");
		global.generateFieldsHtml = jest.fn(() => "<fields/>");
		global.generateFieldsHtmlSplit = jest.fn(() => ({
			main: "<main>",
			sidebar: "<sidebar>",
		}));
		window.EntryLocale = { renderEntryLocaleTabs: () => "<tabs/>" };
		global.escapeHtml = (s) => String(s);
		global.icon = () => "";
		global.i18n = { t: (k) => k };
	});

	test("the module exposes its three names", () => {
		for (const name of [
			"renderEntryForm",
			"renderMissingFieldsIndicator",
			"updateMissingFieldsIndicator",
		]) {
			expect(typeof window.EntryRender[name]).toBe("function");
		}
	});

	test("an empty schema is the named empty state, not a crash", () => {
		const out = window.EntryRender.renderEntryForm({}, {}, "news", null);
		expect(out).toContain("No form fields defined");
	});

	test("the default-locale branch renders the split layout with the locale tabs", () => {
		const out = window.EntryRender.renderEntryForm(
			{ title: { type: "text" } },
			{ fields: { title: "x" } },
			"news",
			"e1",
		);
		expect(out).toContain('<form id="entry-form"');
		expect(out).toContain("entry-editor-layout");
		expect(out).toContain("<tabs/>");
	});

	test("the translation branch routes through the source-aware generator", () => {
		storeState.currentLocale = "de";
		storeState.defaultEntry = { fields: { title: "src" } };
		const out = window.EntryRender.renderEntryForm(
			{ title: { type: "text" } },
			{ fields: { title: "" } },
			"news",
			"e1",
		);
		expect(global.generateFieldsHtmlSplit).not.toHaveBeenCalled();
		expect(out).toContain("field-source");
	});

	test("the missing-fields indicator stays empty for the default locale", () => {
		expect(
			window.EntryRender.renderMissingFieldsIndicator({}, { title: {} }),
		).toBe("");
	});
});