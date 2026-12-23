/**
 * E34 — a rejected globals save has to name the field it rejected.
 *
 * Measured in the live panel before the fix: a save that the API rejected answered
 * "Validation failed." and nothing else — 0 marked fields, 0 aria-invalid, focus left
 * on a div. In a 16-field form across 4 sections that is not an answer.
 *
 * These tests run the real panel functions (extracted from the panel sources)
 * against a form that mirrors the globals markup: plain .form-field controls
 * and a structure group, which has no control named after its field.
 */

const fs = require("fs");
const path = require("path");

const APP_JS = path.join(__dirname, "../panel/js/app.js");
// GODFILE-22 stage 3 (issue #173): the validation trio moved to
// components/entryActions.js — the extractor reads the composite; the
// rule does not move.
const ENTRY_ACTIONS_JS = path.join(
	__dirname,
	"../panel/js/components/entryActions.js",
);
// GODFILE-22 stage 4 (issue #179): markGlobalsFieldErrors moved with the
// Globals region to components/globalsArea.js — the extractor reads the
// composite; the rule does not move.
const GLOBALS_AREA_JS = path.join(
	__dirname,
	"../panel/js/components/globalsArea.js",
);

/** The extraction source: app.js plus the modules the functions moved to. */
const PANEL_VALIDATION_SOURCES = () =>
	fs.readFileSync(APP_JS, "utf8") +
	"\n" +
	fs.readFileSync(ENTRY_ACTIONS_JS, "utf8") +
	"\n" +
	fs.readFileSync(GLOBALS_AREA_JS, "utf8");

function extractFunction(source, name) {
	const at = source.indexOf(`function ${name}(`);
	if (at < 0) throw new Error(`${name} not found in app.js — the extractor is stale`);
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

const NAMES = ["showFieldError", "clearFieldError", "clearAllFieldErrors", "markGlobalsFieldErrors"];

function buildPanelValidation() {
	const source = PANEL_VALIDATION_SOURCES();
	const bodies = NAMES.map((n) => extractFunction(source, n));
	// The four functions call each other; declare them in one shared scope.
	// CSS.escape is a browser global that this jsdom realm does not expose - shimmed.
	const factory = new Function(
		"CSS",
		`${bodies.join("\n\n")}\nreturn { ${NAMES.join(", ")} };`,
	);
	return factory({ escape: (s) => String(s).replace(/["\\[\]]/g, (c) => "\\" + c) });
	return factory();
}

/** Markup shaped like the globals form: two plain fields and one structure group. */
function buildForm() {
	document.body.innerHTML = `
		<form class="globals-form">
			<div class="form-field full-width">
				<label for="field-phone">Telefon <span class="required">*</span></label>
				<input type="text" name="phone" id="field-phone" value="" aria-invalid="false" aria-describedby="field-phone-help">
				<div class="help-text" id="field-phone-help">Wird als tel:-Link ausgeliefert.</div>
			</div>
			<div class="form-field full-width">
				<label for="field-email">E-Mail <span class="required">*</span></label>
				<input type="email" name="email" id="field-email" value="" aria-invalid="false">
			</div>
			<div class="form-field full-width">
				<label for="field-social_items">Social Media (Label + Link)</label>
				<div class="structure-field" id="structure-social_items" data-field-name="social_items">
					<div class="structure-blocks" id="structure-social_items-blocks"></div>
					<button type="button" class="structure-add-btn">+ Add Block</button>
				</div>
			</div>
		</form>`;
	return document.querySelector("form.globals-form");
}

describe("globals save reports field errors (E34)", () => {
	let panel;

	beforeAll(() => {
		panel = buildPanelValidation();
	});

	test("the extractor found the real functions", () => {
		const source = PANEL_VALIDATION_SOURCES();
		for (const name of NAMES) {
			expect(extractFunction(source, name)).toContain(`function ${name}(`);
		}
	});

	test("a required field is marked, described and focused", () => {
		const form = buildForm();
		const count = panel.markGlobalsFieldErrors(form, { phone: ["Telefon is required."] });

		const wrap = form.querySelector('[for="field-phone"]').closest(".form-field");
		const input = form.querySelector('[name="phone"]');

		expect(count).toBe(1);
		expect(wrap.classList.contains("field-error")).toBe(true);
		expect(input.getAttribute("aria-invalid")).toBe("true");
		const message = wrap.querySelector(".field-error-message");
		expect(message).not.toBeNull();
		expect(message.textContent).toBe("Telefon is required.");
		expect(message.getAttribute("role")).toBe("alert");
		// The help link survives - an error adds to it, it does not replace it.
		expect(input.getAttribute("aria-describedby")).toContain("field-phone-help");
		// The jump that the old flow never made.
		expect(document.activeElement).toBe(input);
	});

	test("a structure group is marked where no control carries the name", () => {
		const form = buildForm();
		const count = panel.markGlobalsFieldErrors(form, {
			social_items: ["Social Media (Label + Link) block 1: Label is required."],
		});

		const group = form.querySelector('.structure-field[data-field-name="social_items"]');
		expect(count).toBe(1);
		expect(group.classList.contains("field-error")).toBe(true);
		expect(group.getAttribute("aria-invalid")).toBe("true");
		const message = group.querySelector(":scope > .field-error-message");
		expect(message).not.toBeNull();
		expect(message.textContent).toBe("Social Media (Label + Link) block 1: Label is required.");
		expect(message.getAttribute("role")).toBe("alert");
	});

	test("both payload shapes are accepted (string or list)", () => {
		const form = buildForm();
		const count = panel.markGlobalsFieldErrors(form, {
			phone: "Telefon is required.",
			email: ["E-Mail is required.", "E-Mail must be a valid email address."],
		});
		expect(count).toBe(2);
		expect(form.querySelector('[name="phone"]').getAttribute("aria-invalid")).toBe("true");
		const messages = [...form.querySelectorAll(".form-field.field-error .field-error-message")].map((e) => e.textContent);
		expect(messages).toContain("Telefon is required.");
		// The first message of a field is the one shown.
		expect(messages).toContain("E-Mail is required.");
	});

	test("clearing removes both kinds of mark before the next attempt", () => {
		const form = buildForm();
		panel.markGlobalsFieldErrors(form, {
			phone: ["Telefon is required."],
			social_items: ["block 1: Label is required."],
		});
		expect(form.querySelectorAll(".field-error").length).toBe(2);

		panel.clearAllFieldErrors(form);

		expect(form.querySelectorAll(".field-error").length).toBe(0);
		expect(form.querySelectorAll(".field-error-message").length).toBe(0);
		expect(form.querySelectorAll('[aria-invalid="true"]').length).toBe(0);
		expect(form.querySelector('[name="phone"]').getAttribute("aria-describedby")).toBe("field-phone-help");
	});

	test("an unknown field name marks nothing and reports zero", () => {
		const form = buildForm();
		expect(panel.markGlobalsFieldErrors(form, { ghost_field: ["nope"] })).toBe(0);
		expect(form.querySelectorAll(".field-error").length).toBe(0);
	});

	test("the globals save runs the client-side check before the request", () => {
		// GODFILE-22 stage 4 (issue #179): the saveGlobalsCard registration
		// moved with the Globals region to components/globalsArea.js — the
		// scan follows the code.
		const source = fs.readFileSync(GLOBALS_AREA_JS, "utf8");
		const at = source.indexOf('registerAction("saveGlobalsCard"');
		expect(at).toBeGreaterThan(0);
		// The registration also owns the conflict branches; do not truncate it
		// before the server-error mapping this characterization asserts.
		const handler = source.slice(at);
		expect(handler).toContain("clearAllFieldErrors(form)");
		expect(handler).toContain("validateForm(form, _globalsFormSchemas[name]");
		expect(handler).toContain("markGlobalsFieldErrors(form, localErrors)");
		// and it maps what the server answered, not only what the client found
		expect(handler).toContain("err?.fieldErrors");
		expect(handler).toContain("markGlobalsFieldErrors(form, serverErrors)");
	});

	test("the schema the form was rendered with is kept for the save", () => {
		const source = fs.readFileSync(GLOBALS_AREA_JS, "utf8");
		expect(source).toContain("_globalsFormSchemas[name] = formSchema");
	});
});
