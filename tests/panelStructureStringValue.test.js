/**
 * PANELUI-08 — the structure widget must render what is stored.
 *
 * api/pages/show.php delivers a structure field's value as a JSON **string**
 * (measured: data.content.principles_items = string(656) on content/01.home).
 * The widget in panel/js/app.js read it with
 *
 *     const structureValue = Array.isArray(value) ? value : [];
 *
 * — a string fails Array.isArray(), so a populated field rendered ZERO blocks
 * and carried no hidden input either. Every save (including the autosave)
 * therefore submitted nothing for the field and wrote it back empty.
 *
 * These tests render the real generateFieldHtml() and assert one
 * .structure-block per stored item for a JSON-string value, unchanged for an
 * array value, and a safe empty state for garbage.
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

/** Build generateFieldHtml with the helpers it uses, in the jsdom test realm. */
function buildGenerateFieldHtml() {
	const source = fs.readFileSync(APP_JS, "utf8");
	const fnSource = extractFunction(source, "generateFieldHtml");
	const factory = new Function(
		"escapeHtml",
		"fieldOptionRows",
		"imagePreviewSrc",
		"renderStructureBlock",
		"store",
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
		(name, fields, block, index) =>
			`<div class="structure-block" data-index="${index}"><span>${String(block?.name ?? "")}</span></div>`,
		{ get: () => "en" },
		{ t: (key) => key },
		(name, size) => `<svg data-icon="${name}" width="${size}" height="${size}"></svg>`,
	);
}

const SCHEMA = { type: "structure", label: "Principles", fields: [{ name: "name", type: "text" }] };

const STORED = [
	{ name: "The Interval", text: "In der Musik ist die Pause alles." },
	{ name: "The Form", text: "Typografie, Layout, Hierarchie." },
];

describe("structure widget value handling (PANELUI-08)", () => {
	let generateFieldHtml;

	beforeAll(() => {
		generateFieldHtml = buildGenerateFieldHtml();
	});

	function render(value) {
		const html = generateFieldHtml("principles_items", SCHEMA, { principles_items: value });
		const host = document.createElement("div");
		host.innerHTML = html;
		return host;
	}

	test("a JSON-string value renders one block per stored item", () => {
		const host = render(JSON.stringify(STORED));
		const blocks = host.querySelectorAll(".structure-block");
		expect(blocks.length).toBe(STORED.length);
		expect(blocks[0].textContent).toContain("The Interval");
		expect(blocks[1].textContent).toContain("The Form");
	});

	test("an array value keeps working unchanged", () => {
		const host = render(STORED);
		expect(host.querySelectorAll(".structure-block").length).toBe(STORED.length);
	});

	test("an empty string renders an empty, unbroken field", () => {
		const host = render("");
		expect(host.querySelectorAll(".structure-block").length).toBe(0);
		expect(host.querySelector(".structure-add-btn")).not.toBeNull();
	});

	test("garbage renders no blocks and does not throw", () => {
		const host = render("{not json");
		expect(host.querySelectorAll(".structure-block").length).toBe(0);
		expect(host.querySelector(".structure-add-btn")).not.toBeNull();
	});

	test("a JSON object (not a list) renders no blocks", () => {
		const host = render(JSON.stringify({ name: "not a list" }));
		expect(host.querySelectorAll(".structure-block").length).toBe(0);
	});
});