/**
 * GODFILE-22 stage 1 — the Page Blueprint Editor module (issue #130).
 *
 * The region issue #111's remaining-mass map measured (256 lines, verdict
 * "clean-with-declared-resolutions") moved verbatim out of app.js into
 * components/pageBlueprintEditor.js: the structured editor for a page's
 * _fields.yml plus the file picker filter it owns. The 6 actions reach the
 * module through the registry (captured at require time); the
 * window.filterFilePicker assignment moves with the region; openPageBlueprintEditor
 * reaches the app's Escape wiring through the host seam window.wireEscClose.
 * This spec is the cut's net: the seam pins and the behaviour evaluated for
 * real, with the window deps mocked in the shape the module resolves them.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "pageBlueprintEditor.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");

// tests/setup.js mocks document.getElementById to null; the component
// resolves contentArea at load time and the modal lives in the real DOM —
// the house restoration (the panelChrome spec carries the same shape).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);

document.body.innerHTML = '<div id="content-area"></div>';

const registered = new Map();
global.registerAction = (name, handler) => registered.set(name, handler);
global.window.registerAction = global.registerAction;

const i18n = { t: (key) => `t:${key}` };
const api = {
	getPageBlueprint: jest.fn(),
	updatePageBlueprint: jest.fn(),
};
const router = { refresh: jest.fn() };
const showToast = jest.fn();
const showConfirm = jest.fn();
const showLoading = jest.fn();
const hideLoading = jest.fn();
// The host seam: openPageBlueprintEditor calls the app's Escape wiring.
const wireEscClose = jest.fn();

global.i18n = i18n;
global.api = api;
global.router = router;
global.showToast = showToast;
global.showConfirm = showConfirm;
global.showLoading = showLoading;
global.hideLoading = hideLoading;
global.escapeHtml = (s) => String(s ?? "");
global.wireEscClose = wireEscClose;
global.window.wireEscClose = wireEscClose;

require("../panel/js/components/pageBlueprintEditor.js");

const contentArea = document.getElementById("content-area");

const FIELDS = {
	title: { type: "text", required: true },
	body: { type: "markdown", label: "Body" },
};
const TYPES = ["text", "textarea", "markdown", "image"];

const openEditor = async () => {
	api.getPageBlueprint.mockResolvedValue({
		success: true,
		data: { fields: JSON.parse(JSON.stringify(FIELDS)), allowedTypes: TYPES },
	});
	await act("openPageBlueprintEditor", "home");
};

beforeEach(() => {
	api.getPageBlueprint.mockReset();
	api.updatePageBlueprint.mockReset();
	router.refresh.mockReset();
	showToast.mockReset();
	showConfirm.mockReset();
	showLoading.mockReset();
	hideLoading.mockReset();
	wireEscClose.mockReset();
	contentArea.innerHTML = "";
});

const act = (name, ...args) => registered.get(name)(...args);
const rows = () =>
	[...document.querySelectorAll("#pb-field-list .pb-field-row")].map((r) =>
		r.dataset.pbName,
	);

describe("pageBlueprintEditor.js — the module seams (GODFILE-22 stage 1)", () => {
	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("const openPageBlueprintEditor");
		expect(appSource).not.toContain("const pbSaveBlueprint");
		expect(appSource).not.toContain("window.filterFilePicker =");
	});

	test("the Escape wiring's publication lives with its definition", () => {
		// GODFILE-22 stage 3 (issue #177): the Esc wiring moved with the
		// Blueprint Editor Functions region to
		// components/blueprintFieldRendering.js — its window.wireEscClose
		// publication moved with the region (the late-binding idiom this
		// module reads it bare at call time, unchanged).
		const renderingSource = fs.readFileSync(
			path.join(PANEL_JS, "components", "blueprintFieldRendering.js"),
			"utf8",
		);
		expect(renderingSource).toContain("window.wireEscClose = wireEscClose;");
		expect(appSource).not.toContain("window.wireEscClose = wireEscClose;");
	});

	test("the 6 actions register through the registry", () => {
		for (const name of [
			"openPageBlueprintEditor",
			"closePageBlueprintEditor",
			"pbAddField",
			"pbRemoveField",
			"pbMoveField",
			"pbSaveBlueprint",
		]) {
			expect(typeof registered.get(name)).toBe("function");
		}
	});

	test("the filterFilePicker global moves with the region", () => {
		expect(typeof window.filterFilePicker).toBe("function");
		expect(moduleSource).toContain("window.filterFilePicker = (query)");
	});

	test("the components glob wires it", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("openPageBlueprintEditor — evaluated for real", () => {
	test("a failed load toasts and opens nothing", async () => {
		api.getPageBlueprint.mockResolvedValue({
			success: false,
			message: "No blueprint.",
		});
		await act("openPageBlueprintEditor", "home");
		expect(showToast).toHaveBeenCalledWith("No blueprint.", "error");
		expect(document.getElementById("page-blueprint-modal")).toBeNull();
		expect(wireEscClose).toHaveBeenCalled();
		expect(showLoading).toHaveBeenCalled();
		expect(hideLoading).toHaveBeenCalled();
	});

	test("success builds the modal, the type options and the rows", async () => {
		await openEditor();
		const modal = document.getElementById("page-blueprint-modal");
		expect(modal).not.toBeNull();
		expect(modal.querySelector("h3").textContent).toContain("home");
		expect(modal.getAttribute("data-esc-guard")).toBe(
			"closePageBlueprintEditor",
		);
		const typeOptions = [...document
			.getElementById("pb-new-type")
			.querySelectorAll("option")].map((o) => o.value);
		expect(typeOptions).toEqual(TYPES);
		expect(rows()).toEqual(["title", "body"]);
		// The title row is protected: its select and remove button are disabled.
		const titleRow = document.querySelector('[data-pb-name="title"]');
		expect(titleRow.querySelector(".pb-prop-type").disabled).toBe(true);
		expect(titleRow.querySelector(".pb-prop-required").checked).toBe(true);
		expect(
			titleRow.querySelector('[data-action="pbRemoveField"]').disabled,
		).toBe(true);
		// The first field's "up" button is disabled, the last's "down" is not.
		const up0 = document.querySelector('[data-pb-name="title"] [data-action="pbMoveField"]');
		expect(up0.disabled).toBe(true);
		expect(hideLoading).toHaveBeenCalled();
	});
});

describe("closePageBlueprintEditor — evaluated for real", () => {
	test("a clean close removes the modal without asking", async () => {
		await openEditor();
		await act("closePageBlueprintEditor");
		expect(document.getElementById("page-blueprint-modal")).toBeNull();
		expect(showConfirm).not.toHaveBeenCalled();
	});

	test("dirty close asks; a refused discard keeps editing", async () => {
		await openEditor();
		document.getElementById("pb-new-name").value = "teaser";
		document.getElementById("pb-new-type").value = "text";
		act("pbAddField");
		expect(rows()).toContain("teaser");

		showConfirm.mockResolvedValue(false);
		await act("closePageBlueprintEditor");
		expect(showConfirm).toHaveBeenCalledWith(
			"t:confirm.discard_unsaved",
			"t:confirm.discard_title",
		);
		expect(document.getElementById("page-blueprint-modal")).not.toBeNull();

		showConfirm.mockResolvedValue(true);
		await act("closePageBlueprintEditor");
		expect(document.getElementById("page-blueprint-modal")).toBeNull();
	});
});

describe("pbAddField / pbRemoveField / pbMoveField — evaluated for real", () => {
	test("an invalid or duplicate name toasts and adds nothing", async () => {
		await openEditor();
		document.getElementById("pb-new-name").value = "1bad";
		act("pbAddField");
		expect(showToast).toHaveBeenCalledWith(expect.any(String), "error");
		document.getElementById("pb-new-name").value = "title";
		act("pbAddField");
		expect(showToast).toHaveBeenCalledWith(expect.any(String), "error");
		expect(rows()).toEqual(["title", "body"]);
	});

	test("a valid field joins the order and the inputs clear", async () => {
		await openEditor();
		document.getElementById("pb-new-name").value = "teaser";
		document.getElementById("pb-new-type").value = "image";
		document.getElementById("pb-new-label").value = "Teaser";
		act("pbAddField");
		expect(rows()).toEqual(["title", "body", "teaser"]);
		expect(document.getElementById("pb-new-name").value).toBe("");
		expect(document.getElementById("pb-new-label").value).toBe("");
	});

	test("remove: the title is protected, a valid index splices", async () => {
		await openEditor();
		act("pbRemoveField", 0); // title — protected
		expect(rows()).toEqual(["title", "body"]);
		act("pbRemoveField", 1); // body
		expect(rows()).toEqual(["title"]);
	});

	test("move: a valid swap reorders, an out-of-range move is a no-op", async () => {
		await openEditor();
		act("pbMoveField", 1, 1); // body -> after the (missing) third
		expect(rows()).toEqual(["title", "body"]); // no third field: no-op
		document.getElementById("pb-new-name").value = "teaser";
		document.getElementById("pb-new-type").value = "text";
		act("pbAddField");
		act("pbMoveField", 1, 1); // body <-> teaser
		expect(rows()).toEqual(["title", "teaser", "body"]);
		act("pbMoveField", -1, -1); // below the first: no-op
		expect(rows()).toEqual(["title", "teaser", "body"]);
	});
});

describe("pbSaveBlueprint — evaluated for real", () => {
	test("success saves the ordered fields, re-baselines and refreshes", async () => {
		await openEditor();
		document.getElementById("pb-new-name").value = "teaser";
		document.getElementById("pb-new-type").value = "text";
		act("pbAddField");
		api.updatePageBlueprint.mockResolvedValue({ success: true });
		await act("pbSaveBlueprint");
		expect(api.updatePageBlueprint).toHaveBeenCalledWith("home", {
			title: { type: "text", required: true },
			body: { type: "markdown", label: "Body" },
			teaser: { type: "text" },
		});
		expect(showToast).toHaveBeenCalledWith("Felder gespeichert.", "success");
		expect(document.getElementById("page-blueprint-modal")).toBeNull();
		expect(router.refresh).toHaveBeenCalled();
		expect(hideLoading).toHaveBeenCalled();
	});

	test("a failure surfaces the message with the field errors", async () => {
		await openEditor();
		api.updatePageBlueprint.mockResolvedValue({
			success: false,
			message: "Speichern fehlgeschlagen.",
			errors: { body: "bad type" },
		});
		await act("pbSaveBlueprint");
		expect(showToast).toHaveBeenCalledWith(
			"Speichern fehlgeschlagen.\nbody: bad type",
			"error",
			8000,
		);
		expect(router.refresh).not.toHaveBeenCalled();
	});

	test("without state nothing happens", async () => {
		// The failure path above keeps the modal — close it so the state is
		// null for this test (the close is clean: nothing was edited).
		await act("closePageBlueprintEditor");
		await act("pbSaveBlueprint");
		expect(api.updatePageBlueprint).not.toHaveBeenCalled();
		expect(showToast).not.toHaveBeenCalled();
	});
});

describe("filterFilePicker — evaluated for real", () => {
	test("the query filters the grid items by filename or name text", () => {
		document.body.insertAdjacentHTML(
			"beforeend",
			'<div id="file-picker-grid">' +
				'<div class="file-item" data-filename="photo.jpg"></div>' +
				'<div class="file-item"><span class="file-name">doc.pdf</span></div>' +
				'<div class="file-item" data-filename="notes.txt"></div>' +
				"</div>",
		);
		window.filterFilePicker(" photo ");
		let items = document.querySelectorAll("#file-picker-grid .file-item");
		expect(items[0].style.display).toBe("");
		expect(items[1].style.display).toBe("none");
		expect(items[2].style.display).toBe("none");

		window.filterFilePicker("DO"); // case-insensitive, .file-name fallback
		items = document.querySelectorAll("#file-picker-grid .file-item");
		expect(items[0].style.display).toBe("none");
		expect(items[1].style.display).toBe("");

		document.getElementById("file-picker-grid").remove();
	});
});