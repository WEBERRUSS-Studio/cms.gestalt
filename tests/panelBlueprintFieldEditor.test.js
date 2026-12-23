/**
 * GODFILE-22 stage 3 — Blueprint Field Editor (issue #177).
 *
 * The Blueprint Editor Functions region moved out in three modules: the
 * rendering surface (blueprintFieldRendering.js), the field operations
 * (blueprintFieldCrud.js) and the option rows + save + preview
 * (blueprintSavePreview.js). The state object stays in app.js and publishes
 * through window.blueprintState — this spec plays that role: it sets the
 * publication per test, exactly as app.js does (initially, and at the
 * reassignment site).
 *
 * This spec is the cut's net: the seam pins, the rendering surface (list,
 * config panel — including the cross-module fieldOptionRows read, empty
 * state, the Esc wiring with its confirm guard and registry guard), the
 * operations (select, type selector, add/update/remove, move, options),
 * the save/preview module (the row shapes, the payload, the preview) and
 * one full chain through the publications (addField -> renderFieldList).
 */

const fs = require("fs");
const path = require("path");

// tests/setup.js mocks the document DOM methods; the modules read real
// elements — the house restoration (the panelFileArea spec carries it),
// extended for the Esc listener: wireEscClose registers on document (the
// panelDialogs spec carries the same extension).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
global.document.querySelector = (sel) =>
	proto.querySelector.call(document, sel);
global.document.addEventListener = proto.addEventListener.bind(document);
global.document.removeEventListener = proto.removeEventListener.bind(document);

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const renderingSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "blueprintFieldRendering.js"),
	"utf8",
);
const crudSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "blueprintFieldCrud.js"),
	"utf8",
);
const saveSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "blueprintSavePreview.js"),
	"utf8",
);
// GODFILE-22 stage 4 (issue #191): the state object + the editor renderer
// moved to components/blueprintEditor.js.
const blueprintEditorSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "blueprintEditor.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

// The window globals the modules resolve bare at call time.
const registered = {};
window.registerAction = jest.fn((name, fn) => {
	registered[name] = fn;
});
window.i18n = { t: jest.fn((key, params) => (params ? `${key}|${JSON.stringify(params)}` : key)) };
window.icon = jest.fn((name, size) => `<svg data-icon="${name}"></svg>`);
window.escapeHtml = (s) =>
	String(s ?? "").replace(
		/[&<>"']/g,
		(c) =>
			({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[
				c
			],
	);
window.showToast = jest.fn();
window.showLoading = jest.fn();
window.hideLoading = jest.fn();
window.showConfirm = jest.fn(async () => true);
window.TranslationUX = { renderEntryForm: jest.fn(() => "<form>preview</form>") };
window.FormSections = { enhance: jest.fn() };
window.FieldConditions = { enhance: jest.fn() };

global.store.updateCollectionBlueprint = jest.fn(async () => ({ success: true }));
global.store.loadCollection = jest.fn(async () => ({ success: true }));

// The content-area must exist BEFORE the CRUD + save modules load — their
// IIFEs resolve it at load time (the fileArea.js pattern).
const contentArea = document.createElement("div");
contentArea.id = "content-area";
document.body.appendChild(contentArea);

// The two init deps — the action registry is a real Map (the Esc guard
// looks handlers up in it).
const actionRegistry = new Map();
const closeModal = jest.fn();

beforeAll(() => {
	require(path.join(PANEL_JS, "components", "blueprintFieldRendering.js"));
	require(path.join(PANEL_JS, "components", "blueprintFieldCrud.js"));
	require(path.join(PANEL_JS, "components", "blueprintSavePreview.js"));
	window.initBlueprintFieldRendering({ actionRegistry });
	window.initBlueprintFieldCrud({ closeModal });
});

/** The state object, as app.js publishes it. */
function setState(fields, activeFieldIndex = 0) {
	window.blueprintState = {
		collectionName: "news",
		fields,
		activeFieldIndex,
		dragIndex: -1,
	};
	return window.blueprintState;
}

/** The editor DOM the operations write into. */
function buildEditorDom() {
	document.body.insertAdjacentHTML(
		"beforeend",
		`
		<div class="blueprint-editor-sidebar"><h4>Fields</h4></div>
		<div class="blueprint-editor-main" id="blueprint-editor-main"></div>
		<div class="blueprint-field-list" id="blueprint-field-list"></div>`,
	);
}

beforeEach(() => {
	// Clean the dynamic DOM; keep #content-area (load-time resolved).
	for (const el of document.body.querySelectorAll(
		".modal-overlay, .blueprint-editor-sidebar, .blueprint-editor-main, .blueprint-field-list",
	)) {
		el.remove();
	}
	jest.clearAllMocks();
	window.i18n = {
		t: jest.fn((key, params) =>
			params ? `${key}|${JSON.stringify(params)}` : key,
		),
	};
	window.icon = jest.fn((name, size) => `<svg data-icon="${name}"></svg>`);
	window.showToast = jest.fn();
	window.showLoading = jest.fn();
	window.hideLoading = jest.fn();
	window.showConfirm = jest.fn(async () => true);
	window.TranslationUX = {
		renderEntryForm: jest.fn(() => "<form>preview</form>"),
	};
	window.FormSections = { enhance: jest.fn() };
	window.FieldConditions = { enhance: jest.fn() };
	global.store.updateCollectionBlueprint = jest.fn(async () => ({
		success: true,
	}));
	global.store.loadCollection = jest.fn(async () => ({ success: true }));
	actionRegistry.clear();
	setState([], -1);
});

describe("the seam — registrations, publications, the region gone", () => {
	test("the three modules register the 7 actions and publish their surfaces", () => {
		for (const name of [
			"selectField",
			"addField",
			"updateField",
			"removeField",
			"addOption",
			"removeOption",
			"moveField",
		]) {
			expect(registered[name]).toBeInstanceOf(Function);
		}
		for (const name of [
			"BLUEPRINT_FIELD_TYPES",
			"renderFieldList",
			"renderFieldConfigPanel",
			"renderBlueprintEmptyState",
			"wireEscClose",
			"initBlueprintFieldRendering",
		]) {
			expect(typeof window[name]).toBe(name === "BLUEPRINT_FIELD_TYPES" ? "object" : "function");
		}
		for (const name of [
			"showFieldTypeSelector",
			"initDragAndDrop",
			"initBlueprintFieldCrud",
		]) {
			expect(typeof window[name]).toBe("function");
		}
		for (const name of ["fieldOptionRows", "saveBlueprint", "previewBlueprintForm"]) {
			expect(typeof window[name]).toBe("function");
		}
		expect((renderingSource.match(/registerAction\("/g) || []).length).toBe(0);
		expect((crudSource.match(/registerAction\("/g) || []).length).toBe(7);
	});

	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("const BLUEPRINT_FIELD_TYPES =");
		expect(appSource).not.toContain("function renderFieldList");
		expect(appSource).not.toContain("const addField =");
		expect(appSource).not.toContain("async function saveBlueprint");
		// GODFILE-22 stage 4 (issue #191): the state object and the editor
		// renderer moved to components/blueprintEditor.js.
		expect(appSource).toContain("components/blueprintEditor.js");
		expect(blueprintEditorSource).toContain("let blueprintState = {");
		expect(blueprintEditorSource).toContain(
			"function renderBlueprintEditor(collectionName, fields)",
		);
		// The publication lines (initial + reassignment) and the two init calls.
		expect(blueprintEditorSource).toContain(
			"window.blueprintState = blueprintState;",
		);
		expect(wiringSource).toContain("window.initBlueprintFieldRendering({ actionRegistry });");
		expect(wiringSource).toContain("window.initBlueprintFieldCrud({ closeModal });");
		// The tombstones name the three modules.
		expect(appSource).toContain("components/blueprintFieldRendering.js");
		expect(appSource).toContain("components/blueprintFieldCrud.js");
		expect(appSource).toContain("components/blueprintSavePreview.js");
		expect(indexPhp).toContain("glob(__DIR__ . '/js/components/*.js')");
		// The modules carry the code.
		expect(renderingSource).toContain("const BLUEPRINT_FIELD_TYPES = [");
		expect(crudSource).toContain("const addField = (type) => {");
		expect(saveSource).toContain("async function saveBlueprint(collectionName)");
	});
});

describe("the rendering module", () => {
	test("renderFieldList: the empty state and the field cards", () => {
		setState([]);
		expect(window.renderFieldList()).toContain("No fields yet");

		setState(
			[
				{ name: "title", type: "text", label: "Title", required: true },
				{ name: "date", type: "date", label: "Date" },
			],
			1,
		);
		const html = window.renderFieldList();
		expect(html).toContain('data-index="0"');
		// The active class lands on the active index only.
		expect(html).toContain("blueprint-field-card active");
		expect(html.match(/blueprint-field-card active/g).length).toBe(1);
		expect(html.match(/blueprint-field-card/g).length).toBe(2);
		// The required star; the move buttons disabled at both ends.
		expect(html).toContain("field-required");
		expect(html).toContain('data-action="moveField"');
		expect(html).toContain("disabled");
		expect(html).toContain('data-action="removeField"');
	});

	test("renderFieldList: section fields group the fields after them", () => {
		setState([
			{ name: "meta", type: "section", label: "Meta" },
			{ name: "title", type: "text", label: "Title" },
		]);
		const html = window.renderFieldList();
		expect(html).toContain("is-section");
		expect(html).toContain("in-section");
	});

	test("renderFieldConfigPanel: the text field's config inputs", () => {
		setState([{ name: "title", type: "text", label: "Title" }]);
		const html = window.renderFieldConfigPanel(
			window.blueprintState.fields[0],
			0,
		);
		expect(html).toContain('id="config-name"');
		expect(html).toContain('id="config-label"');
		expect(html).toContain('id="config-required"');
		// A section field gets the simplified panel.
		const section = window.renderFieldConfigPanel(
			{ name: "meta", type: "section", label: "Meta" },
			1,
		);
		expect(section).not.toContain('id="config-required"');
	});

	test("renderFieldConfigPanel: the select options come from fieldOptionRows (the save module's publication)", () => {
		setState([{ name: "color", type: "select", label: "Color", options: ["red", "blue"] }]);
		const html = window.renderFieldConfigPanel(
			window.blueprintState.fields[0],
			0,
		);
		// Two option rows — the cross-module read resolved through the
		// window publication at call time.
		expect(html.match(/class="option-row"/g).length).toBe(2);
		expect(html).toContain('data-action="addOption"');
		expect(html).toContain('data-action="removeOption"');
	});

	test("the Esc wiring: the topmost modal closes; the confirm guard holds; the registry guard runs", () => {
		window.wireEscClose();
		// A plain modal — Esc removes it.
		document.body.insertAdjacentHTML(
			"beforeend",
			'<div class="modal-overlay" id="plain-modal"><p>x</p></div>',
		);
		document.dispatchEvent(
			new KeyboardEvent("keydown", { key: "Escape", bubbles: true, cancelable: true }),
		);
		expect(document.getElementById("plain-modal")).toBeNull();

		// A confirm on top owns the interaction — Esc leaves the modal alone.
		document.body.insertAdjacentHTML(
			"beforeend",
			`<div class="modal-overlay" id="guarded-modal"><p>x</p></div>
			 <div id="confirm-dialog" class="modal-overlay"><p>sure?</p></div>`,
		);
		document.dispatchEvent(
			new KeyboardEvent("keydown", { key: "Escape", bubbles: true, cancelable: true }),
		);
		expect(document.getElementById("guarded-modal")).not.toBeNull();
		document.getElementById("confirm-dialog").remove();
		document.getElementById("guarded-modal").remove();

		// The guarded modal runs its close action through the registry —
		// wired once, ever: one dispatch, one handler call.
		const handler = jest.fn();
		actionRegistry.set("closeGuarded", handler);
		document.body.insertAdjacentHTML(
			"beforeend",
			'<div class="modal-overlay" id="esc-guard-modal" data-esc-guard="closeGuarded"><p>x</p></div>',
		);
		window.wireEscClose(); // second call — the wired-once flag holds
		document.dispatchEvent(
			new KeyboardEvent("keydown", { key: "Escape", bubbles: true, cancelable: true }),
		);
		expect(handler).toHaveBeenCalledTimes(1);
		expect(document.getElementById("esc-guard-modal")).not.toBeNull();
		document.getElementById("esc-guard-modal").remove();
	});
});

describe("the operations module", () => {
	test("selectField: the active class moves, the config panel renders; bad indices return", () => {
		buildEditorDom();
		setState(
			[
				{ name: "title", type: "text", label: "Title" },
				{ name: "date", type: "date", label: "Date" },
			],
			0,
		);
		// The sidebar as the editor renders it — the cards selectField toggles.
		document.getElementById("blueprint-field-list").innerHTML =
			window.renderFieldList();
		registered.selectField("1");
		expect(window.blueprintState.activeFieldIndex).toBe(1);
		expect(
			document.getElementById("blueprint-editor-main").innerHTML,
		).toContain('id="config-name"');
		// The sidebar's active class followed.
		const cards = document.querySelectorAll(".blueprint-field-card");
		expect(cards[1].classList.contains("active")).toBe(true);

		registered.selectField("not-a-number");
		expect(window.blueprintState.activeFieldIndex).toBe(1);
		// The shipped order: the index lands before the field check — an
		// out-of-range index sticks (named, not fixed; the campaign's rule).
		registered.selectField(99);
		expect(window.blueprintState.activeFieldIndex).toBe(99);
	});

	test("showFieldTypeSelector: the categories, the type cards, the search filter", () => {
		window.showFieldTypeSelector();
		const modal = document.getElementById("field-type-modal");
		expect(modal).not.toBeNull();
		expect(modal.querySelectorAll(".field-type-category").length).toBeGreaterThan(1);
		expect(modal.querySelectorAll(".field-type-option").length).toBeGreaterThan(5);
		expect(modal.innerHTML).toContain('data-action="addField"');
		expect(modal.innerHTML).toContain('data-action="closeModal"');
		// The search: an empty query shows all; a type word keeps its own
		// match; a word nothing carries hides all and shows the no-match line.
		const input = modal.querySelector("#field-type-search");
		const first = modal.querySelector(".field-type-option");
		const all = modal.querySelectorAll(".field-type-option").length;
		input.value = "";
		input.dispatchEvent(new Event("input", { bubbles: true }));
		expect(
			[...modal.querySelectorAll(".field-type-option")].filter((opt) => !opt.hidden)
				.length,
		).toBe(all);
		input.value = first.dataset.search.split(" ").pop();
		input.dispatchEvent(new Event("input", { bubbles: true }));
		const visible = [...modal.querySelectorAll(".field-type-option")].filter(
			(opt) => !opt.hidden,
		);
		expect(visible).toContain(first);
		input.value = "zzz-no-such-type";
		input.dispatchEvent(new Event("input", { bubbles: true }));
		expect(modal.querySelector(".field-type-no-match").hidden).toBe(false);
		document.getElementById("field-type-modal").remove();
	});

	test("addField: closes the selector, names uniquely, re-renders the whole editor", () => {
		buildEditorDom();
		setState([{ name: "text", type: "text", label: "Text" }]);
		registered.addField("text");
		// The type-selector modal closed first.
		expect(closeModal).toHaveBeenCalled();
		// The unique name; the new field is active.
		expect(window.blueprintState.fields.length).toBe(2);
		expect(window.blueprintState.fields[1].name).toBe("text_1");
		expect(window.blueprintState.activeFieldIndex).toBe(1);
		// The list re-rendered through the rendering module's publication.
		expect(
			document.getElementById("blueprint-field-list").innerHTML,
		).toContain("text_1");
		expect(
			document.getElementById("blueprint-editor-main").innerHTML,
		).toContain('id="config-name"');
		// The sidebar count followed.
		expect(
			document.querySelector(".blueprint-editor-sidebar h4").textContent,
		).toContain("2");
	});

	test("updateField: the string index, the config values, the name rules", () => {
		buildEditorDom();
		setState([
			{ name: "title", type: "text", label: "Title" },
			{ name: "other", type: "text", label: "Other" },
		]);
		document.body.insertAdjacentHTML(
			"beforeend",
			`<input id="config-name" value="headline">
			 <input id="config-label" value="Headline">
			 <select id="config-type"><option value="text">text</option></select>
			 <input id="config-default" value="">
			 <input id="config-placeholder" value="ph">
			 <select id="config-width"><option value="50%">50%</option></select>
			 <input id="config-help" value="">
			 <input id="config-required" type="checkbox" checked>`,
		);
		// The delegated index arrives as a string.
		registered.updateField("0");
		const field = window.blueprintState.fields[0];
		expect(field.name).toBe("headline");
		expect(field.label).toBe("Headline");
		expect(field.placeholder).toBe("ph");
		expect(field.width).toBe("50%");
		expect(field.required).toBe(true);
		expect(window.showToast).toHaveBeenCalledWith("toast.field_updated", "success", 2000);

		// An invalid name is refused.
		document.getElementById("config-name").value = "not valid!";
		registered.updateField("0");
		expect(window.showToast).toHaveBeenCalledWith(
			"Field name must be alphanumeric with underscores (e.g. my_field).",
			"error",
		);
		// A duplicate name is refused.
		document.getElementById("config-name").value = "other";
		registered.updateField("0");
		expect(window.showToast).toHaveBeenCalledWith(
			'Field name "other" is already in use.',
			"error",
		);
		// The unchanged name passes — the string-index shape the body's
		// comment documents: without normalization the duplicate check
		// compared the field against itself and every update died here.
		// The mock clears first: toHaveBeenCalledWith is existential, and
		// the first call above already carried the success shape.
		window.showToast.mockClear();
		document.getElementById("config-name").value = "headline";
		registered.updateField("0");
		expect(window.showToast).toHaveBeenCalledWith(
			"toast.field_updated",
			"success",
			2000,
		);
		expect(window.showToast).not.toHaveBeenCalledWith(
			'Field name "headline" is already in use.',
			"error",
		);
	});

	test("updateField: the keyboard Update button keeps its place after the config rerender", () => {
		buildEditorDom();
		setState([{ name: "title", type: "text", label: "Title" }]);
		const main = document.getElementById("blueprint-editor-main");
		main.innerHTML = window.renderFieldConfigPanel(
			window.blueprintState.fields[0],
			0,
		);
		document.getElementById("blueprint-field-list").innerHTML =
			window.renderFieldList();
		const before = main.querySelector('[data-action="updateField"]');
		before.focus();
		const params = before.dataset.params;

		registered.updateField("0");

		const after = main.querySelector('[data-action="updateField"]');
		expect(after).not.toBe(before);
		expect(after.dataset.params).toBe(params);
		expect(document.activeElement).toBe(after);
	});

	test("updateField: a config rerender does not pull focus from another control", () => {
		buildEditorDom();
		setState([{ name: "title", type: "text", label: "Title" }]);
		const main = document.getElementById("blueprint-editor-main");
		main.innerHTML = window.renderFieldConfigPanel(
			window.blueprintState.fields[0],
			0,
		);
		const other = document.createElement("button");
		document.body.append(other);
		other.focus();

		registered.updateField("0");

		expect(document.activeElement).toBe(other);
	});

	test("removeField: the confirm refusal aborts; the success removes, adjusts and re-renders", async () => {
		buildEditorDom();
		setState([
			{ name: "title", type: "text", label: "Title" },
			{ name: "date", type: "date", label: "Date" },
		]);
		window.showConfirm = jest.fn(async () => false);
		await registered.removeField(0);
		expect(window.blueprintState.fields.length).toBe(2);

		window.showConfirm = jest.fn(async () => true);
		await registered.removeField(1);
		expect(window.blueprintState.fields.map((f) => f.name)).toEqual(["title"]);
		// The active index adjusted (was 0, list shrank — stays valid).
		expect(window.blueprintState.activeFieldIndex).toBe(0);
		expect(
			document.getElementById("blueprint-field-list").innerHTML,
		).toContain("title");

		// The last field out — the empty state takes the main panel.
		await registered.removeField(0);
		expect(window.blueprintState.fields.length).toBe(0);
		expect(
			document.getElementById("blueprint-editor-main").innerHTML,
		).toContain("No fields defined");
	});

	test("moveField: the reorder, the active index, the boundaries", () => {
		buildEditorDom();
		setState(
			[
				{ name: "a", type: "text", label: "A" },
				{ name: "b", type: "text", label: "B" },
				{ name: "c", type: "text", label: "C" },
			],
			0,
		);
		registered.moveField(0, 1);
		expect(window.blueprintState.fields.map((f) => f.name)).toEqual([
			"b",
			"a",
			"c",
		]);
		// The active index followed the field.
		expect(window.blueprintState.activeFieldIndex).toBe(1);
		// The boundary: nothing above index 0.
		registered.moveField(0, -1);
		expect(window.blueprintState.fields.map((f) => f.name)).toEqual([
			"b",
			"a",
			"c",
		]);
		// The boundary: nothing below the last.
		registered.moveField(2, 1);
		expect(window.blueprintState.fields.map((f) => f.name)).toEqual([
			"b",
			"a",
			"c",
		]);
	});

	test("addOption/removeOption: the select-only guards, the row push and splice", () => {
		buildEditorDom();
		setState([
			{ name: "color", type: "text", label: "Color" },
			{ name: "size", type: "select", label: "Size", options: ["s", "m"] },
		]);
		// A text field ignores the option actions.
		registered.addOption(0);
		expect(window.blueprintState.fields[0].options).toBeUndefined();

		registered.addOption(1);
		expect(window.blueprintState.fields[1].options.length).toBe(3);
		expect(window.blueprintState.fields[1].options[2]).toEqual({
			value: "",
			label: "",
		});
		// The config panel re-rendered with the new row.
		expect(
			document.getElementById("blueprint-editor-main").innerHTML.match(
				/class="option-row"/g,
			).length,
		).toBe(3);

		registered.removeOption(1, 0);
		expect(window.blueprintState.fields[1].options.length).toBe(2);
	});
});

describe("the save + preview module", () => {
	test("fieldOptionRows: the three stored shapes normalize to rows", () => {
		expect(window.fieldOptionRows(null)).toEqual([]);
		expect(window.fieldOptionRows(["red", "blue"])).toEqual([
			{ value: "red", label: "red" },
			{ value: "blue", label: "blue" },
		]);
		expect(
			window.fieldOptionRows([{ value: "s", label: "Small" }]),
		).toEqual([{ value: "s", label: "Small" }]);
	});

	test("saveBlueprint: the stored-map option shape passes through; empties drop", async () => {
		// The normalization is module-internal — its contract shows in the
		// payloads: a stored {value: label} map passes through, empty values
		// drop, a select without options stores none.
		setState([
			{ name: "size", type: "select", label: "Size", options: { s: "Small" } },
			{ name: "color", type: "select", label: "Color", options: ["", ""] },
			{ name: "note", type: "text", label: "Note" },
		]);
		await window.saveBlueprint("news");
		const payload =
			global.store.updateCollectionBlueprint.mock.calls[0][1];
		expect(payload.fields.size.options).toEqual({ s: "Small" });
		expect(payload.fields.color.options).toBeUndefined();
		expect(payload.fields.note.options).toBeUndefined();
	});

	test("saveBlueprint: the payload, the store call, the reload and the toasts", async () => {
		setState([
			{
				name: "title",
				type: "text",
				label: "Title",
				required: true,
				width: "100%",
				options: [],
			},
			{
				name: "color",
				type: "select",
				label: "Color",
				options: ["red", ""],
			},
		]);
		await window.saveBlueprint("news");
		expect(global.store.updateCollectionBlueprint).toHaveBeenCalledWith("news", {
			fields: {
				title: { type: "text", label: "Title", required: true, default: undefined },
				color: { type: "select", label: "Color", options: { red: "red" } },
			},
		});
		// The success path: toast + reload.
		expect(window.showToast).toHaveBeenCalledWith("toast.blueprint_saved", "success");
		expect(global.store.loadCollection).toHaveBeenCalledWith("news");
		// The loading indicators bracket the store call.
		expect(window.showLoading).toHaveBeenCalled();
		expect(window.hideLoading).toHaveBeenCalled();
		// The failure path: the server's message.
		global.store.updateCollectionBlueprint = jest.fn(async () => ({
			success: false,
			message: "nope",
		}));
		await window.saveBlueprint("news");
		expect(window.showToast).toHaveBeenCalledWith("nope", "error");
	});

	test("previewBlueprintForm: the schema, the render call, the modal in the content area", () => {
		setState([
			{ name: "color", type: "select", label: "Color", options: ["red"] },
		]);
		window.previewBlueprintForm("news");
		expect(window.TranslationUX.renderEntryForm).toHaveBeenCalled();
		const schema = window.TranslationUX.renderEntryForm.mock.calls[0][0];
		expect(schema.color.options).toEqual([{ value: "red", label: "red" }]);
		// The modal landed in the content area; the enhancers ran under it.
		const modal = document.getElementById("blueprint-preview-modal");
		expect(modal).not.toBeNull();
		expect(contentArea.contains(modal)).toBe(true);
		expect(window.FormSections.enhance).toHaveBeenCalled();
		expect(window.FieldConditions.enhance).toHaveBeenCalled();
	});
});

describe("the full chain through the publications", () => {
	test("addField renders through the rendering module's list publication", () => {
		buildEditorDom();
		setState([]);
		registered.addField("image");
		const list = document.getElementById("blueprint-field-list").innerHTML;
		expect(list).toContain("image");
		expect(list).toContain("field-type-badge");
		// The config panel shows the new field — the select-options path of
		// the rendering module reading fieldOptionRows from the save module.
		const main = document.getElementById("blueprint-editor-main").innerHTML;
		expect(main).toContain('id="config-name"');
	});
});
