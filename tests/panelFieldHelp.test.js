/**
 * E33 — a field with help text must still render its control.
 *
 * Measured defect (panel/js/app.js, introduced d1298c6, 2026-06-12): the
 * aria-describedby attribute was spliced into the control markup after the fact
 * with
 *
 *     enhancedInput.replace(/^<([a-zA-Z0-9_-]+)/, "$1" + ariaDescribedby)
 *
 * The capture group is the tag name WITHOUT the leading "<", and the replacement
 * drops it. Every field that declares `help` therefore rendered as literal
 * text — `input aria-describedby="…" type="text" name="phone" …&gt;` — and no
 * control existed to type into. In the studio site 8 fields across 2 blueprints
 * declare help, among them the required `phone` and `email` of the contact
 * globals: the form could never be saved ("Validation failed.") because the
 * inputs its own blueprint requires were not in the document.
 *
 * The fix puts aria-describedby in each control template and deletes the splice.
 * These tests render the real function and assert the control is a real element.
 */

const fs = require("fs");
const path = require("path");

// GODFILE-22 stage 3 (issue #160): generateFieldHtml moved from app.js to
// blueprintForm.js (verbatim) — the extractor's source follows the code.
const APP_JS = path.join(__dirname, "../panel/js/blueprintForm.js");

/** Extract one top-level function's source text by brace counting. */
function extractFunction(source, name) {
	const at = source.indexOf(`function ${name}(`);
	if (at < 0) throw new Error(`${name} not found in blueprintForm.js — the extractor is stale`);
	let depth = 0;
	let started = false;
	for (let i = at; i < source.length; i++) {
		const ch = source[i];
		if (ch === "{") {
			depth++;
			started = true;
		} else if (ch === "}") {
			depth--;
			if (started && depth === 0) return source.slice(at, i + 1);
		}
	}
	throw new Error(`unbalanced braces while extracting ${name}`);
}

/** Drop line and block comments so a source-level guard cannot be tripped by prose. */
function stripComments(source) {
	return source.replace(/\/\*[\s\S]*?\*\//g, "").replace(/(^|[^:"])\/\/.*$/gm, "$1");
}

/** Build generateFieldHtml with the helpers it uses, in the jsdom test realm. */
function buildGenerateFieldHtml() {
	const source = fs.readFileSync(APP_JS, "utf8");
	const fnSource = extractFunction(source, "generateFieldHtml");
	const factory = new Function(
		"escapeHtml",
		"fieldOptionRows",
		"imagePreviewSrc",
		"parseImageFieldValue",
		"renderStructureBlock",
		"store",
		// The blocks widget renders its preview toggle with a translated label
		// and a lucide icon, so generateFieldHtml depends on these as well.
		"i18n",
		"icon",
		`return ${fnSource};`,
	);
	return factory(
		(s) =>
			String(s ?? "").replace(
				/[&<>"']/g,
				(c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]),
			),
		(schema) =>
			Object.entries(schema.options || {}).map(([value, label]) => ({
				value,
				label: typeof label === "string" ? label : value,
			})),
		() => "/uploads/x.png",
		(v) => ({ path: typeof v === "string" ? v : "", focus: null }),
		(name, fields, block, index) =>
			`<div class="structure-block" data-index="${index}"><span>Block ${index + 1}</span></div>`,
		{ get: () => "en" },
		{ t: (key) => key },
		(name, size) => `<svg data-icon="${name}" width="${size}" height="${size}"></svg>`,
	);
}

// Every widget type the blueprint system can put help text on.
const TYPES = [
	["text", { type: "text" }],
	["textarea", { type: "textarea" }],
	["number", { type: "number", min: 0, max: 9 }],
	["email", { type: "email" }],
	["url", { type: "url" }],
	["tel", { type: "tel" }],
	["date", { type: "date" }],
	["time", { type: "time" }],
	["checkbox", { type: "checkbox" }],
	["select", { type: "select", options: { open: "Offen" } }],
	["multiselect", { type: "multiselect", options: { a: "A" } }],
	["tags", { type: "tags" }],
	["file", { type: "file", fieldType: "file" }],
	["image", { type: "file", fieldType: "image" }],
	["markdown", { type: "markdown" }],
	["structure", { type: "structure", fields: [{ name: "label", type: "text" }] }],
	["blocks", { type: "blocks" }],
];

describe("field rendering with help text (E33)", () => {
	let generateFieldHtml;

	beforeAll(() => {
		generateFieldHtml = buildGenerateFieldHtml();
	});

	test("the extractor found the real function and its widget branches", () => {
		const source = fs.readFileSync(APP_JS, "utf8");
		const body = extractFunction(source, "generateFieldHtml");
		// Non-vacuity guard: if the widget branches move out of this function the
		// assertions below would silently test nothing.
		const branches = (body.match(/case "/g) || []).length;
		expect(branches).toBeGreaterThanOrEqual(TYPES.length);
	});

	test("the post-hoc aria-describedby splice is gone", () => {
		const source = fs.readFileSync(APP_JS, "utf8");
		const body = stripComments(extractFunction(source, "generateFieldHtml"));
		expect(body).not.toMatch(/\^\s*<\(\[a-zA-Z0-9_-\]\+\)/);
		expect(body).not.toMatch(/"\$1"\s*\+\s*ariaDescribedby/);
		// aria-describedby must reach the control templates themselves
		expect((body.match(/\$\{ariaDescribedby\}/g) || []).length).toBeGreaterThanOrEqual(TYPES.length);
	});

	test.each(TYPES)("%s: renders a real control and keeps the help link", (type, schema) => {
		const html = generateFieldHtml("probe_field", { ...schema, label: "Probe", help: "Some help" }, {});
		const host = document.createElement("div");
		host.innerHTML = html;

		// The defect signature: the tag survives only as text, so no element exists.
		expect(host.textContent).not.toMatch(/aria-describedby/);

		const help = host.querySelector(".help-text");
		expect(help).not.toBeNull();
		expect(help.id).toBe("field-probe_field-help");

		const described = host.querySelector('[aria-describedby="field-probe_field-help"]');
		expect(described).not.toBeNull();

		// A control the user can actually operate (structure/blocks are groups).
		const control = host.querySelector(
			'input[name="probe_field"], textarea[name="probe_field"], select[name="probe_field"], select[name="probe_field[]"], .structure-field, .block-editor-area',
		);
		expect(control).not.toBeNull();
	});

	test.each(TYPES.filter(([type]) => type !== "markdown" && type !== "select" && type !== "multiselect"))(
		"%s: without help there is no dangling aria-describedby",
		(type, schema) => {
			const html = generateFieldHtml("probe_field", { ...schema, label: "Probe" }, {});
			const host = document.createElement("div");
			host.innerHTML = html;
			expect(host.querySelector("[aria-describedby]")).toBeNull();
			expect(host.querySelector(".help-text")).toBeNull();
		},
	);

	// EDT-08 / Decision 0083: a select/multiselect without blueprint help still
	// names its door — the option set is structure the admin edits, so the
	// default hint renders and the aria link is to a real element, never dangling.
	test.each([["select"], ["multiselect"]])(
		"%s: without blueprint help the field names its admin door",
		(type) => {
			const html = generateFieldHtml("probe_field", { type, label: "Probe", options: { a: "A" } }, {});
			const host = document.createElement("div");
			host.innerHTML = html;

			const help = host.querySelector(".help-text");
			expect(help).not.toBeNull();
			expect(help.id).toBe("field-probe_field-help");
			// This factory's i18n.t returns the key; the real strings live in
			// panel/translations/{en,de}.json under it.
			expect(help.textContent).toBe("field.select_options_hint");

			const described = host.querySelector('[aria-describedby="field-probe_field-help"]');
			expect(described).not.toBeNull();
		},
	);

	// QUALITY-15: a markdown field without blueprint help still names the
	// parser boundary — the default help is rendered, so the aria link is to a
	// real element, never dangling (the E33 invariant above still holds).
	test("markdown: without blueprint help the field names its boundary", () => {
		const html = generateFieldHtml("probe_field", { type: "markdown", label: "Probe" }, {});
		const host = document.createElement("div");
		host.innerHTML = html;

		const help = host.querySelector(".help-text");
		expect(help).not.toBeNull();
		expect(help.id).toBe("field-probe_field-help");
		// This factory's i18n.t returns the key; the real strings live in
		// site/translations/{en,de}.json under it.
		expect(help.textContent).toBe("field.markdown_help");

		const described = host.querySelector('[aria-describedby="field-probe_field-help"]');
		expect(described).not.toBeNull();
	});

	test("required field with help keeps its required attribute", () => {
		const html = generateFieldHtml(
			"phone",
			{ type: "text", label: "Telefon", required: true, help: "tel:-Link" },
			{},
		);
		const host = document.createElement("div");
		host.innerHTML = html;
		const input = host.querySelector('input[name="phone"]');
		expect(input).not.toBeNull();
		expect(input.required).toBe(true);
		expect(input.getAttribute("aria-describedby")).toBe("field-phone-help");
		expect(host.querySelector("label[for='field-phone'] span.required")).not.toBeNull();
	});
});
