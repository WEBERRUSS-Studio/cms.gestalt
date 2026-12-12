/**
 * Pins for the two save-path defects the QUALITY-52 wave A jobs measured
 * (issue #68, wave A). Both live in panel/js/app.js; the functions run for
 * real, extracted from the source — the panelStructureBlocks seam.
 *
 * 1. assembleFormDataPayload — structure inputs are named field[idx].sub;
 *    FormData flattens them into literal bracket keys, and PHP's form parser
 *    collapses those to one string per index (measured: nav_items[0].label +
 *    nav_items[0].url arrived as nav_items = ['/'], so every block failed
 *    "must be a block of fields" and the page-editor save was rejected).
 *    The helper nests them into real arrays — the E32 transport contract.
 *
 * 2. updateField's delegated index — data-params carries it as a string
 *    ('{"raw":"0"}'), and the duplicate check compares with !==: a string
 *    index never equals the loop's number, so the field was compared against
 *    itself and every update was rejected as a duplicate (measured: the
 *    keyboard job's relabel died on `Field name "title" is already in use.`).
 *    The normalization at the top is what the pin below fails against the
 *    unfixed code: with the string index, field 0 "duplicates" itself.
 */

const fs = require("fs");
const path = require("path");

const APP_JS = path.join(__dirname, "..", "panel", "js", "app.js");
const source = fs.readFileSync(APP_JS, "utf8");
// GODFILE-22 stage 3 (issue #177): updateField moved with the Blueprint
// Editor Functions region to components/blueprintFieldCrud.js — the
// extraction source follows the code (the body is byte-identical; only the
// file changed).
const CRUD_JS = path.join(
	__dirname,
	"..",
	"panel",
	"js",
	"components",
	"blueprintFieldCrud.js",
);
const crudSource = fs.readFileSync(CRUD_JS, "utf8");
// GODFILE-22 stage 4 (issue #179): the two payload helpers moved out of the
// Globals region to components/formDataPayload.js — the extraction source
// follows the code (the bodies are byte-identical; only the file changed).
const FORMDATA_JS = path.join(
	__dirname,
	"..",
	"panel",
	"js",
	"components",
	"formDataPayload.js",
);
const formDataSource = fs.readFileSync(FORMDATA_JS, "utf8");

/** Brace-match from the first `{` at/after `at`, slice from `sliceFrom`. */
function braceMatch(src, at, sliceFrom) {
	const open = src.indexOf("{", at);
	if (open === -1) throw new Error(`no body at ${sliceFrom}`);
	let depth = 0;
	for (let i = open; i < src.length; i++) {
		if (src[i] === "{") depth++;
		else if (src[i] === "}" && --depth === 0) {
			return src.slice(sliceFrom, i + 1);
		}
	}
	throw new Error(`unbalanced braces at ${sliceFrom}`);
}

function extractFn(name, src = source, label = "app.js") {
	const needle = `function ${name}(`;
	const at = src.indexOf(needle);
	if (at === -1) throw new Error(`${name} not found in ${label}`);
	return braceMatch(src, at, at);
}

function extractConst(name, src = source, label = "app.js") {
	const needle = `const ${name} = `;
	const at = src.indexOf(needle);
	if (at === -1) throw new Error(`${name} not found in ${label}`);
	return braceMatch(src, at, at + needle.length);
}

/** A FormData lookalike: the helper only ever calls .entries(). */
const fakeFormData = (entries) => ({ entries: () => entries[Symbol.iterator]() });

describe("assembleFormDataPayload (wave A finding: structure fields)", () => {
	// The extracted body closes over nestStructureInput — extracted too and
	// injected, the same seam panelStructureBlocks uses for its dependencies.
	const build = () =>
		new Function(
			"nestStructureInput",
			"return " + extractFn("assembleFormDataPayload", formDataSource, "formDataPayload.js"),
		)(new Function("return " + extractFn("nestStructureInput", formDataSource, "formDataPayload.js"))());

	test("bracket-dot keys nest into real blocks, not literal keys", () => {
		const payload = build()(
			fakeFormData([
				["nav_items[0].label", "Home"],
				["nav_items[0].url", "/"],
				["nav_items[1].label", "About"],
				["nav_items[1].url", "/about"],
				["title", "T"],
			]),
		);
		expect(payload.nav_items).toEqual([
			{ label: "Home", url: "/" },
			{ label: "About", url: "/about" },
		]);
		expect(payload.title).toBe("T");
		// The literal bracket keys must not survive into the payload — they
		// are what PHP collapses to strings.
		expect(
			Object.keys(payload).filter((k) => k.includes("[") && k.includes(".")),
		).toEqual([]);
	});

	test("blocks whose sub-fields are all blank are dropped", () => {
		const payload = build()(
			fakeFormData([
				["nav[0].label", "Home"],
				["nav[0].url", "/"],
				["nav[1].label", ""],
				["nav[1].url", ""],
			]),
		);
		expect(payload.nav).toEqual([{ label: "Home", url: "/" }]);
	});

	test("name[] keys accumulate and duplicate keys become arrays", () => {
		const payload = build()(
			fakeFormData([
				["tags[]", "a"],
				["tags[]", "b"],
				["dup", "1"],
				["dup", "2"],
			]),
		);
		expect(payload.tags).toEqual(["a", "b"]);
		expect(payload.dup).toEqual(["1", "2"]);
	});
});

describe("updateField (wave A finding: the delegated index is a string)", () => {
	// The dependencies updateField closes over, injected through the build.
	// `controls` is the config panel's inputs as the blueprint editor renders
	// them (getElementById per config-* id).
	const buildUpdate = (state, toasts, controls) => {
		const elements = {
			// The re-render targets: updateField writes innerHTML into both.
			"blueprint-field-list": { innerHTML: "" },
			"blueprint-editor-main": { innerHTML: "" },
			...controls,
		};
		const document = {
			getElementById: (id) => elements[id] ?? null,
			querySelectorAll: () => [],
		};
		return new Function(
			"blueprintState",
			"document",
			"showToast",
			"renderFieldList",
			"renderFieldConfigPanel",
			"initDragAndDrop",
			"i18n",
			"return " + extractConst("updateField", crudSource, "blueprintFieldCrud.js"),
		)(
			state,
			document,
			(text, type, duration) => toasts.push({ text, type, duration }),
			() => "",
			() => "",
			() => {},
			{ t: (key) => key },
		);
	};

	const teamState = () => ({
		fields: [
			{ name: "title", label: "Name", type: "text" },
			{ name: "slug", label: "Slug", type: "text" },
		],
		activeFieldIndex: 0,
	});

	// The config panel as the blueprint editor renders it for field 0: the
	// name input carries the field's own name — the delegation shape that
	// broke the duplicate check.
	const panelForField0 = {
		"config-name": { value: "title" },
		"config-label": { value: "Keyboard job field label" },
		"config-type": { value: "text" },
	};

	test("a string index updates the field instead of self-duplicating", () => {
		const state = teamState();
		const toasts = [];
		const updateField = buildUpdate(state, toasts, panelForField0);
		updateField("0");
		expect(state.fields[0].label).toBe("Keyboard job field label");
		expect(toasts).toEqual([
			{ text: "toast.field_updated", type: "success", duration: 2000 },
		]);
	});

	test("a real duplicate is still refused", () => {
		const state = teamState();
		const toasts = [];
		const updateField = buildUpdate(state, toasts, {
			"config-name": { value: "slug" },
			"config-label": { value: "clash" },
			"config-type": { value: "text" },
		});
		updateField("0");
		expect(state.fields[0].name).toBe("title");
		expect(toasts).toEqual([
			{ text: 'Field name "slug" is already in use.', type: "error", duration: undefined },
		]);
	});

	test("a numeric index still works (the moveField path passes numbers)", () => {
		const state = teamState();
		const toasts = [];
		const updateField = buildUpdate(state, toasts, {
			"config-name": { value: "slug" },
			"config-label": { value: "clash" },
			"config-type": { value: "text" },
		});
		// Field 1 keeps its own name; only the label changes.
		updateField(1);
		expect(state.fields[1].label).toBe("clash");
		expect(toasts.some((t) => t.type === "error")).toBe(false);
	});

	test("a non-numeric index is ignored, not crashed on", () => {
		const state = teamState();
		const toasts = [];
		const updateField = buildUpdate(state, toasts, panelForField0);
		expect(() => updateField("abc")).not.toThrow();
		expect(state.fields[0].label).toBe("Name");
	});
});