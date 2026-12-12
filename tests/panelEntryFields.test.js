/**
 * GODFILE-14 — the entry fields module (issue #101).
 *
 * entryEditor.js's IIFE split by its form sections; this module carries the
 * pure field generation + translation progress. The pins below are the module
 * seam's contract: the exposed surface and the behaviour the entry editor and
 * the page editor both read through window.TranslationUX.
 */

require("../panel/js/components/entryFields.js");

describe("entryFields — the entry editor's pure helpers (GODFILE-14)", () => {
	test("the module exposes its six names", () => {
		for (const name of [
			"getFieldValue",
			"generateFieldHtmlWithSource",
			"generateFieldsHtmlWithSource",
			"getProgressLevelClass",
			"calculateTranslationProgress",
			"debounce",
		]) {
			expect(typeof window.EntryFields[name]).toBe("function");
		}
	});

	test("calculateTranslationProgress counts filled fields against the schema", () => {
		const schema = { title: {}, body: {}, tags: {} };
		const res = window.EntryFields.calculateTranslationProgress(
			{ fields: { title: "x", body: "" } },
			schema,
		);
		expect(res.filled).toBe(1);
		expect(res.total).toBe(3);
		expect(res.percent).toBe(33);
		expect(res.missingFields).toContain("body");
		expect(res.missingFields).toContain("tags");
	});

	test("an empty or absent input is zero, not a division", () => {
		expect(window.EntryFields.calculateTranslationProgress(null, {})).toEqual({
			percent: 0,
			filled: 0,
			total: 0,
			missingFields: [],
		});
	});

	test("the level class thresholds are the measured ones", () => {
		expect(window.EntryFields.getProgressLevelClass(10)).toBe("level-danger");
		expect(window.EntryFields.getProgressLevelClass(50)).toBe("level-warning");
		expect(window.EntryFields.getProgressLevelClass(90)).toBe("");
	});

	test("getFieldValue reads the fields map, then the bare key", () => {
		expect(window.EntryFields.getFieldValue({ fields: { a: "1" } }, "a")).toBe(
			"1",
		);
		expect(window.EntryFields.getFieldValue({ b: "2" }, "b")).toBe("2");
		expect(window.EntryFields.getFieldValue({}, "c")).toBe("");
	});

	test("generateFieldsHtmlWithSource routes section fields through renderSectionHtml", () => {
		global.renderSectionHtml = jest.fn(
			(section, html) => `<section>${html}</section>`,
		);
		global.generateFieldHtml = jest.fn(() => "<input>");
		global.escapeHtml = (s) => String(s);
		global.icon = () => "";
		global.i18n = { t: (k) => k };

		const out = window.EntryFields.generateFieldsHtmlWithSource(
			{
				meta: { type: "section", label: "Meta" },
				tags: { type: "tags" },
				title: { type: "text" },
			},
			{},
			{},
		);
		expect(global.renderSectionHtml).toHaveBeenCalledTimes(1);
		expect(out).toContain("<section>");
		expect(out).toContain("field-row");
	});

	test("debounce fires once after the quiet window", () => {
		jest.useFakeTimers();
		const fn = jest.fn();
		const debounced = window.EntryFields.debounce(fn, 200);
		debounced();
		debounced();
		debounced();
		jest.advanceTimersByTime(150);
		expect(fn).not.toHaveBeenCalled();
		jest.advanceTimersByTime(250);
		expect(fn).toHaveBeenCalledTimes(1);
		jest.useRealTimers();
	});
});