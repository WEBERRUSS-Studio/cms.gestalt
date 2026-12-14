/**
 * GODFILE-22 stage 3 — the blueprint form generation subsystem (issue #160).
 *
 * The Blueprint Form Generation region of the stage-3 map (379 lines @ 5978)
 * moved out of the app.js IIFE into panel/js/blueprintForm.js: generateFieldHtml,
 * renderSectionHtml, generateFieldsHtml, isMainContentField and
 * generateFieldsHtmlSplit — the functions that turn a blueprint formSchema into
 * entry-form HTML. The four window publications move with the region (their
 * panel-globals rows are name-keyed and survive); the one app.js-top-level
 * dependency (fieldOptionRows) rides a ctx setter (initBlueprintForm).
 *
 * This spec is the cut's net: the seam pins, the pure isMainContentField, the
 * generateFieldHtml branches evaluated for real (with the window-global
 * dependencies stubbed — escapeHtml, icon, imagePreviewSrc, renderStructureBlock,
 * i18n, store), the field-generators, and the fieldOptionRows capture.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "blueprintForm.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

require(path.join(PANEL_JS, "blueprintForm.js"));

// The window globals the moved functions resolve bare at call time (the
// browser gets them from utilities.js / icons.js / store.js / i18n.js /
// structureFieldHelpers.js). The stubs are predictable so the assertions can
// pin the wiring, not just "it ran".
const storeValues = { currentLocale: "en" };
window.escapeHtml = (s) =>
	String(s ?? "").replace(
		/[&<>"']/g,
		(c) =>
			({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[
				c
			],
	);
window.icon = (name, size) => `<svg data-icon="${name}" data-size="${size}"></svg>`;
window.imagePreviewSrc = (v) => `/preview/${v}`;
// The EDT-03 value-shape reader (real one ships in utilities.js). The stub
// mirrors its contract — {path, focus} — so the assertions pin the field
// renderer's wiring (marker markup, the click action), not the parser.
window.parseImageFieldValue = (v) => {
	if (typeof v === "string" && v.trim().startsWith("{")) {
		try {
			const o = JSON.parse(v);
			if (o && typeof o.path === "string") {
				return {
					path: o.path,
					focus: Array.isArray(o.focus) && o.focus.length === 2
						? { x: o.focus[0], y: o.focus[1] }
						: null,
				};
			}
		} catch (err) {
			// fall through: the string stands as the path
		}
	}
	return { path: typeof v === "string" ? v : "", focus: null };
};
window.renderStructureBlock = (name, fields, block, i) =>
	`<div data-structure-block="${name}:${i}">${JSON.stringify(block)}</div>`;
window.i18n = { t: (key) => `t:${key}` };
window.store = { get: (key) => storeValues[key] };

// The injected dependency — a predictable option-row builder so the select
// branch's use of it is assertable (and mutation-detectable). value mirrors the
// option so the `value === opt.value` selected-check is observable.
const fieldOptionRows = (options) =>
	(options || []).map((o) => ({ value: o, label: "L-" + o }));

beforeAll(() => {
	window.initBlueprintForm({ fieldOptionRows });
});

describe("the seam — publications, the region gone, the wiring", () => {
	test("the module publishes its init + the four function publications", () => {
		const pubs = [...moduleSource.matchAll(/window\.(\w+)\s*=/g)].map((m) => m[1]);
		expect(pubs.sort()).toEqual([
			"generateFieldHtml",
			"generateFieldsHtml",
			"generateFieldsHtmlSplit",
			"initBlueprintForm",
			"renderSectionHtml",
		]);
	});

	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("function generateFieldHtml(");
		expect(appSource).not.toContain("function generateFieldsHtml(");
		expect(appSource).not.toContain("function generateFieldsHtmlSplit(");
		expect(appSource).not.toContain("function renderSectionHtml(");
		expect(appSource).not.toContain("function isMainContentField(");
		// The component carries the code.
		expect(moduleSource).toContain("function generateFieldHtml(name, schema, entryData)");
		expect(moduleSource).toContain("function generateFieldsHtmlSplit(formSchema, data)");
	});

	test("fieldOptionRows lives in the save/preview module; the wiring injects it via the init", () => {
		// GODFILE-22 stage 3 (issue #177): fieldOptionRows moved with the
		// Blueprint Editor Functions region to components/blueprintSavePreview.js
		// (it publishes window.fieldOptionRows). The one ctx dependency is
		// not removed — the wiring module (panel/js/wiring.js, GODFILE-22
		// stage 4) still injects it via the init, resolved through the
		// publication at initRoutes time.
		const saveSource = fs.readFileSync(
			path.join(PANEL_JS, "components", "blueprintSavePreview.js"),
			"utf8",
		);
		expect(saveSource).toContain("function fieldOptionRows(options)");
		expect(appSource).not.toContain("function fieldOptionRows(options)");
		expect(wiringSource).toContain("window.initBlueprintForm({ fieldOptionRows });");
	});

	test("index.php loads the module before the orchestrator", () => {
		const appIdx = indexPhp.indexOf("'app',");
		const bfIdx = indexPhp.indexOf("'blueprintForm',");
		expect(bfIdx).toBeGreaterThan(-1);
		expect(bfIdx).toBeLessThan(appIdx);
	});
});

// isMainContentField is private (not one of the four publications) — the split
// router is its observable surface, so the classification is pinned through it.
describe("isMainContentField — the classifier, via the split router", () => {
	test("long-form body types route to main", () => {
		const split = window.generateFieldsHtmlSplit(
			{
				body: { type: "markdown", label: "Body" },
				blocks: { type: "blocks", label: "Blocks" },
				struct: { type: "structure", label: "Struct", fields: [] },
				mdEditor: { type: "text", label: "Md", editor: "markdown" },
			},
			{},
		);
		expect(split.main).toContain('name="body"');
		expect(split.main).toContain('name="blocks"');
		expect(split.main).toContain('name="struct"');
		expect(split.main).toContain('name="mdEditor"');
		expect(split.sidebar).toBe("");
	});

	test("metadata types route to the sidebar", () => {
		const split = window.generateFieldsHtmlSplit(
			{
				status: { type: "select", label: "Status", options: ["a"] },
				when: { type: "date", label: "When" },
				tags: { type: "tags", label: "Tags" },
			},
			{},
		);
		expect(split.sidebar).toContain('name="status"');
		expect(split.sidebar).toContain('name="when"');
		expect(split.sidebar).toContain('name="tags"');
		expect(split.main).toBe("");
	});
});

describe("generateFieldHtml — evaluated for real", () => {
	test("a text field renders its input with the value", () => {
		const html = window.generateFieldHtml("title", { type: "text", label: "Title" }, { title: "Hello" });
		expect(html).toContain('<input type="text" name="title"');
		expect(html).toContain('value="Hello"');
		expect(html).toContain("<label");
		expect(html).toContain("Title");
	});

	test("the select branch builds its options through the injected fieldOptionRows", () => {
		const html = window.generateFieldHtml(
			"status",
			{ type: "select", label: "Status", options: ["draft", "live"] },
			{ status: "live" },
		);
		expect(html).toContain("<select");
		expect(html).toContain('<option value="draft" >L-draft</option>');
		expect(html).toContain('<option value="live" selected>L-live</option>');
	});

	test("the image branch routes its preview through imagePreviewSrc", () => {
		const html = window.generateFieldHtml(
			"hero",
			{ type: "image", label: "Hero", fieldType: "image" },
			{ hero: "hero.jpg" },
		);
		expect(html).toContain('/preview/hero.jpg');
		expect(html).toContain("image-field-preview");
	});

	test("a bare image value renders a click surface with a hidden marker", () => {
		const html = window.generateFieldHtml(
			"hero",
			{ type: "image", label: "Hero", fieldType: "image" },
			{ hero: "hero.jpg" },
		);
		expect(html).toContain('data-action="setImageFieldFocus"');
		expect(html).toContain('class="focus-marker is-hidden"');
	});

	test("a JSON image value renders its focus marker at the coordinates", () => {
		const html = window.generateFieldHtml(
			"hero",
			{ type: "image", label: "Hero", fieldType: "image" },
			{ hero: '{"path":"hero.jpg","focus":[0.25,0.75]}' },
		);
		expect(html).toContain('<span class="focus-marker"');
		expect(html).toContain("left:25.0%;top:75.0%");
		// the preview src is resolved through the parser, not the raw JSON
		expect(html).toContain("/preview/hero.jpg");
	});

	test("the structure branch renders its blocks through renderStructureBlock", () => {
		const html = window.generateFieldHtml(
			"blocks",
			{ type: "structure", label: "Blocks", fields: [{ name: "a" }] },
			{ blocks: [{ x: 1 }] },
		);
		expect(html).toContain('data-structure-block="blocks:0"');
		expect(html).toContain("structure-add-btn");
	});

	test("a markdown field names its help boundary through i18n", () => {
		const html = window.generateFieldHtml("body", { type: "markdown", label: "Body" }, {});
		expect(html).toContain("t:field.markdown_help");
		expect(html).toContain("markdown-editor");
	});

	test("the locale label resolves through store.get(currentLocale)", () => {
		storeValues.currentLocale = "de";
		try {
			const html = window.generateFieldHtml(
				"f",
				{ type: "text", label: "En", label_de: "De" },
				{},
			);
			expect(html).toContain(">De ");
		} finally {
			storeValues.currentLocale = "en";
		}
	});
});

describe("the field generators — generateFieldsHtml / Split / renderSectionHtml", () => {
	test("an empty schema generates nothing", () => {
		expect(window.generateFieldsHtml({}, {})).toBe("");
		expect(window.generateFieldsHtml(null, {})).toBe("");
	});

	test("fields render in order, sections wrap their fields", () => {
		const html = window.generateFieldsHtml(
			{
				a: { type: "text", label: "A" },
				sec: { type: "section", label: "Sec" },
				b: { type: "text", label: "B" },
			},
			{ a: "1", b: "2" },
		);
		expect(html).toContain('name="a"');
		expect(html).toContain("form-section");
		expect(html).toContain('name="b"');
		// The sectioned field sits inside the section wrapper.
		const sectionStart = html.indexOf("form-section");
		expect(html.indexOf('name="b"', sectionStart)).toBeGreaterThan(sectionStart);
	});

	test("the split routes long-form to main and metadata to the sidebar", () => {
		const split = window.generateFieldsHtmlSplit(
			{
				title: { type: "text", label: "Title" },
				body: { type: "markdown", label: "Body" },
				status: { type: "select", label: "Status", options: ["a"] },
			},
			{ title: "T", body: "B", status: "a" },
		);
		expect(split.main).toContain('name="body"');
		expect(split.sidebar).toContain('name="status"');
		// "title" is rendered separately by the caller — it sits in NEITHER
		// bucket (the split skips it: `if (name === "title") return;`).
		expect(split.main).not.toContain('name="title"');
		expect(split.sidebar).not.toContain('name="title"');
	});

	test("renderSectionHtml wraps the fields with title + chevron", () => {
		const html = window.renderSectionHtml({ label: "My Section" }, "<p>field</p>");
		expect(html).toContain('data-section="My Section"');
		expect(html).toContain("My Section");
		expect(html).toContain('<svg data-icon="chevron-down"');
		expect(html).toContain("<p>field</p>");
	});
});

describe("the fieldOptionRows capture — the ctx setter", () => {
	test("the select branch reads the injected reference, not a global", () => {
		// Re-init with a different builder; the select branch follows it. This
		// proves the captured reference is the seam (no window.fieldOptionRows).
		expect(window.fieldOptionRows).toBe(undefined);
		window.initBlueprintForm({
			fieldOptionRows: (options) => (options || []).map((o) => ({ value: "x", label: "X-" + o })),
		});
		const html = window.generateFieldHtml(
			"s",
			{ type: "select", label: "S", options: ["one"] },
			{},
		);
		expect(html).toContain('<option value="x" >X-one</option>');
		// Restore the original builder for any later test.
		window.initBlueprintForm({ fieldOptionRows });
	});
});