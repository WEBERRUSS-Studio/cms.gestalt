/**
 * Conditional field visibility in the panel (v1.3 TASK-06).
 *
 * The story is the mismatch measured 2026-12-11: the server evaluated
 * blueprint `if:` conditions and STRIPPED hidden fields' values on every
 * save (Blueprint::filterConditionalFields), the panel never evaluated them
 * at all — every field always visible. Worse, the two could disagree on
 * types: a checked checkbox posts "1", and `show_author === true` evaluated
 * false against it, silently deleting the conditional field's value.
 *
 * window.FieldConditions mirrors modules/content/src/utils/condition-evaluator.php
 * and Blueprint::castForCondition(). This file pins:
 *   1. the evaluator semantics (the PHP contract table, run in jsdom),
 *   2. the typed read (checkbox → true, number string → numeric, garbage → null),
 *   3. enhance() hiding/disabling and reacting to input,
 *   4. parity with the PHP source (operators and cast list may not drift),
 *   5. the wiring — every form that renders a blueprint formSchema enhances
 *      its conditions.
 */

const fs = require("fs");
const path = require("path");

const ROOT = path.join(__dirname, "..");
const MODULE = path.join(ROOT, "panel", "js", "components", "fieldConditions.js");
const PHP_EVALUATOR = path.join(ROOT, "modules", "content", "src", "utils", "condition-evaluator.php");

/** Load the component in the jsdom realm and return window.FieldConditions. */
function loadModule() {
	const source = fs.readFileSync(MODULE, "utf8");
	// eslint-disable-next-line no-new-func
	new Function(source).call(window);
	return window.FieldConditions;
}

const { evaluate } = loadModule();

describe("FieldConditions.evaluate mirrors the PHP ConditionEvaluator", () => {
	test("strict equality is type-sensitive like PHP ===", () => {
		expect(evaluate("status === \"published\"", { status: "published" })).toBe(true);
		expect(evaluate("status === \"draft\"", { status: "published" })).toBe(false);
		expect(evaluate("count === 1", { count: "1" })).toBe(false);
	});

	test("relational operators are false against missing values", () => {
		expect(evaluate("count > 5", { count: 10 })).toBe(true);
		expect(evaluate("count > 5", { count: 3 })).toBe(false);
		expect(evaluate("count >= 5", {})).toBe(false);
		expect(evaluate("count <= 5", {})).toBe(false);
	});

	test("in / not_in with JSON lists, strict membership", () => {
		expect(evaluate("kind in [\"a\", \"b\"]", { kind: "b" })).toBe(true);
		expect(evaluate("kind in [\"a\", \"b\"]", { kind: "c" })).toBe(false);
		expect(evaluate("kind not_in [\"a\", \"b\"]", { kind: "c" })).toBe(true);
	});

	test("and:/or: groups combine clauses", () => {
		const data = { a: "x", b: 7 };
		expect(evaluate({ and: ["a === \"x\"", "b >= 5"] }, data)).toBe(true);
		expect(evaluate({ and: ["a === \"x\"", "b < 5"] }, data)).toBe(false);
		expect(evaluate({ or: ["a === \"y\"", "b < 5"] }, data)).toBe(false);
		expect(evaluate({ or: ["a === \"x\"", "b < 5"] }, data)).toBe(true);
	});

	test("not inverts the inner condition, like the PHP group set", () => {
		expect(evaluate({ not: "kind === \"special\"" }, { kind: "normal" })).toBe(true);
		expect(evaluate({ not: "kind === \"special\"" }, { kind: "special" })).toBe(false);
		expect(evaluate({ not: "kind === \"special\"" }, {})).toBe(true);
	});

	test("list form is any-true, an empty condition is true, unparseable is false", () => {
		expect(evaluate(["a === \"nope\"", "b === 7"], { a: "x", b: 7 })).toBe(true);
		expect(evaluate([], {})).toBe(true);
		expect(evaluate({}, {})).toBe(true);
		expect(evaluate("no operator here", { a: 1 })).toBe(false);
	});

	test("literals parse like PHP parseValue", () => {
		expect(evaluate("flag === true", { flag: true })).toBe(true);
		expect(evaluate("flag === false", { flag: false })).toBe(true);
		expect(evaluate("flag === true", { flag: "true" })).toBe(false);
		expect(evaluate("missing === null", {})).toBe(true);
		expect(evaluate("n === 1.5", { n: 1.5 })).toBe(true);
		expect(evaluate("s === plain", { s: "plain" })).toBe(true);
	});
});

describe("the typed form read matches Blueprint::castForCondition()", () => {
	const buildForm = () => {
		document.body.innerHTML = `
			<form id="entry-form">
				<div class="form-field"><input type="checkbox" id="field-show_author" name="show_author"></div>
				<div class="form-field"><input type="text" id="field-author_name" name="author_name" value="Ada"></div>
				<div class="form-field"><input type="number" id="field-count" name="count" value="7"></div>
			</form>`;
		// tests/setup.js mocks document.getElementById to null (panel router
		// tests need that); the real nodes are reachable from body.
		return document.body.querySelector("#entry-form");
	};
	const schema = () => ({
		show_author: { type: "checkbox" },
		author_name: { type: "text", if: { and: ["show_author === true"] } },
		count: { type: "number" },
	});

	test("enhance hides what evaluates false and disables its control", () => {
		const form = buildForm();
		loadModule().enhance(form, schema());

		const row = form.querySelector("#field-author_name").closest(".form-field");
		expect(row.classList.contains("is-hidden")).toBe(true); // unchecked: show_author === true is false
		expect(form.querySelector("#field-author_name").disabled).toBe(true);

		form.querySelector("#field-show_author").checked = true;
		form.dispatchEvent(new Event("change", { bubbles: true }));
		expect(row.classList.contains("is-hidden")).toBe(false);
		expect(form.querySelector("#field-author_name").disabled).toBe(false);
	});

	test("number conditions compare across input edits, garbage never compares", () => {
		const form = buildForm();
		const condSchema = {
			...schema(),
			count: { type: "number" },
		};
		condSchema.badge = { type: "text", if: { and: ["count >= 5"] } };
		condSchema.author_name.if = { and: ["show_author === true"] };
		form.insertAdjacentHTML(
			"beforeend",
			`<div class="form-field"><input type="text" id="field-badge" name="badge"></div>`,
		);
		loadModule().enhance(form, condSchema);

		expect(form.querySelector("#field-badge").closest(".form-field").classList.contains("is-hidden")).toBe(false);
		form.querySelector("#field-count").value = "3";
		form.dispatchEvent(new Event("input", { bubbles: true }));
		expect(form.querySelector("#field-badge").closest(".form-field").classList.contains("is-hidden")).toBe(true);

		form.querySelector("#field-count").value = "not-a-number";
		form.dispatchEvent(new Event("input", { bubbles: true }));
		expect(form.querySelector("#field-badge").closest(".form-field").classList.contains("is-hidden")).toBe(true);
	});

	test("a raw map condition evaluates false here exactly as in PHP", () => {
		// Parity, not support: Blueprint::normalizeCondition() rewrites the
		// map form into and-expressions at parse time, so a panel schema
		// never carries a raw map. If one arrives anyway, PHP's list
		// fallback answers false — the JS must answer the same, not
		// accidentally true.
		expect(evaluate({ show_author: true }, { show_author: true })).toBe(false);
		// The normalized form the server actually sends:
		expect(evaluate({ and: ["show_author === true"] }, { show_author: true })).toBe(true);
	});
});

describe("parity with the PHP side cannot drift silently", () => {
	test("every operator the PHP evaluator declares is implemented in JS", () => {
		const php = fs.readFileSync(PHP_EVALUATOR, "utf8");
		const block = php.match(/private const OPERATORS = \[([\s\S]*?)\];/);
		expect(block).not.toBeNull();
		const operators = [...block[1].matchAll(/'([^']+)'\s*=>/g)].map((m) => m[1]);
		expect(operators.length).toBeGreaterThanOrEqual(8);
		const js = fs.readFileSync(MODULE, "utf8");
		for (const op of operators) {
			expect(js).toContain(`"${op}"`);
		}
	});

	test("the server casts checkbox post shapes; the panel reads the live control", () => {
		// Same verdict, two routes: PHP sees posted strings ("1", "on", ...)
		// and casts them in ConditionEvaluator::castValue; the panel reads
		// control.checked directly. The pin: both halves stay present —
		// delete either and the truth table splits.
		const php = fs.readFileSync(PHP_EVALUATOR, "utf8");
		expect(php).toMatch(/in_array\(\$value, \[[^\]]+\], true\)/);
		const js = fs.readFileSync(MODULE, "utf8");
		expect(js).toMatch(/control\.type === "checkbox"/);
		expect(js).toMatch(/data\[name\] = control\.checked/);
	});
});

describe("every blueprint form the panel renders wires its conditions", () => {
	const routes = fs.readFileSync(path.join(ROOT, "panel", "js", "routes", "collections.js"), "utf8");
	const app = fs.readFileSync(path.join(ROOT, "panel", "js", "app.js"), "utf8");
	// GODFILE-22 stage 1 (issue #154) moved the page editor subsystem to
	// panel/js/pageEditor.js — renderPageEditor enhances the form there; the
	// scan follows the code.
	// GODFILE-22 stage 3 (issue #177): the blueprint-preview site moved
	// with the region to components/blueprintSavePreview.js — the scan
	// follows the code (the count keeps its meaning).
	const pageEditor = fs.readFileSync(
		path.join(ROOT, "panel", "js", "pageEditor.js"),
		"utf8",
	);
	const blueprintSavePreview = fs.readFileSync(
		path.join(ROOT, "panel", "js", "components", "blueprintSavePreview.js"),
		"utf8",
	);

	test("entry new, entry edit, page editor and blueprint preview all call enhance", () => {
	// QUALITY-64 (2026-12-14): the two entry-form enhance sites in
	// routes/collections.js became one shared enhanceEntryForm() that both
	// entry renderers call — per-form wiring unchanged, the call site shared.
	// The scan follows the code (one enhance + the one function both render
	// renderers call, three named sites counting the definition).
	expect((routes.match(/window\.FieldConditions\?\.enhance\(/g) || []).length).toBe(1);
	expect((routes.match(/enhanceEntryForm\(/g) || []).length).toBe(3);
		expect(
			(app + pageEditor + blueprintSavePreview).match(
				/window\.FieldConditions\?\.enhance\(/g,
			) || [],
		).toHaveLength(2);
	});

	test("the component exposes only evaluate and enhance and writes no markup", () => {
		const js = fs.readFileSync(MODULE, "utf8");
		expect(js).toContain("window.FieldConditions = { evaluate, enhance };");
		expect(js).not.toContain("innerHTML");
		expect(js).not.toContain("insertAdjacentHTML");
	});
});
