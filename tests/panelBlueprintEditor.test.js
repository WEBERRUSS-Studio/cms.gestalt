/**
 * GODFILE-22 stage 4 — Blueprint Editor state + renderer (issue #191).
 *
 * The state cluster moved out of app.js to components/blueprintEditor.js:
 * the state object (blueprintState), its initial publication, and
 * renderBlueprintEditor. The module resolves contentArea at load time (the
 * globalsArea.js precedent), so the spec stands the fixture up BEFORE the
 * require. The eleven render references resolve bare at call time through
 * their window publications — the spec supplies them as mocks; safeRender
 * spies AND renders (the wiring tests need the buttons in the DOM).
 *
 * The marker mocks (escapeHtml, icon, i18n) make the calls observable: the
 * mutations "escape removed" / "icon args dropped" / "count dropped" change
 * the rendered html, which the assertions see.
 */

const fs = require("fs");
const path = require("path");

// tests/setup.js mocks document.getElementById -> null; the module resolves
// contentArea at load time — restore from the prototype (the house shape).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "blueprintEditor.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

// The marker mocks — every one records its calls; the html assertions read
// the markers back.
window.escapeHtml = (s) => `[esc:${s}]`;
window.i18n = {
	t: (key, opts) =>
		opts && opts.count !== undefined ? `${key}:${opts.count}` : key,
};
window.icon = (name, size) => `icon:${name}:${size}`;
window.renderFieldList = jest.fn(() => "<field-list/>");
window.renderFieldConfigPanel = jest.fn(
	(field, idx) => `config:${field && field.id}:${idx}`,
);
window.renderBlueprintEmptyState = jest.fn(() => "<empty/>");
window.safeRender = jest.fn((el, html) => {
	el.innerHTML = html;
});
window.syncBlueprintState = jest.fn();
window.showFieldTypeSelector = jest.fn();
window.saveBlueprint = jest.fn();
window.previewBlueprintForm = jest.fn();
window.openPresetModal = jest.fn();
window.initDragAndDrop = jest.fn();

const FIELDS = [
	{ id: "title", type: "text" },
	{ id: "teaser", type: "text" },
];

beforeAll(() => {
	document.body.innerHTML = '<div id="content-area"></div>';
	require(path.join(PANEL_JS, "components", "blueprintEditor.js"));
});

beforeEach(() => {
	jest.clearAllMocks();
});

describe("the seam — the cluster moved, the publications follow", () => {
	test("the cluster left app.js; the module carries it", () => {
		expect(appSource).not.toContain("let blueprintState = {");
		expect(appSource).not.toContain(
			"function renderBlueprintEditor(collectionName, fields)",
		);
		expect(appSource).toContain("components/blueprintEditor.js");
		expect(moduleSource).toContain("let blueprintState = {");
		expect(moduleSource).toContain(
			"function renderBlueprintEditor(collectionName, fields)",
		);
		expect(moduleSource).toContain(
			'const contentArea = document.getElementById("content-area");',
		);
		expect(indexPhp).toContain("glob(__DIR__ . '/js/components/*.js')");
	});

	test("the renderer publishes; the state row survives name-keyed", () => {
		expect(typeof window.renderBlueprintEditor).toBe("function");
		expect(moduleSource).toContain(
			"window.renderBlueprintEditor = renderBlueprintEditor;",
		);
		// Both assignment sites (initial + reassignment) moved with the
		// cluster — the name-keyed row's count stays 2.
		expect(
			(appSource.match(/window\.blueprintState = blueprintState;/g) || [])
				.length,
		).toBe(0);
		expect(
			(moduleSource.match(/window\.blueprintState = blueprintState;/g) || [])
				.length,
		).toBe(2);
	});
});

describe("the state object", () => {
	test("the initial publication carries the empty shape", () => {
		// A fresh require would rebuild it; the shape is the contract.
		expect(moduleSource).toContain('collectionName: "",');
		expect(moduleSource).toContain("fields: [],");
		expect(moduleSource).toContain("activeFieldIndex: -1,");
		expect(moduleSource).toContain("dragIndex: -1,");
	});

	test("a render with fields assigns the fresh state (index 0)", () => {
		window.renderBlueprintEditor("news", FIELDS);
		expect(window.blueprintState).toEqual({
			collectionName: "news",
			fields: FIELDS,
			activeFieldIndex: 0,
			dragIndex: -1,
		});
	});

	test("a render without fields starts at index -1", () => {
		window.renderBlueprintEditor("news", []);
		expect(window.blueprintState.activeFieldIndex).toBe(-1);
	});

	test("the reassignment site syncs the presets module", () => {
		window.renderBlueprintEditor("news", FIELDS);
		expect(window.syncBlueprintState).toHaveBeenCalledWith(
			window.blueprintState,
		);
		expect(window.syncBlueprintState.mock.calls[0][0]).toBe(
			window.blueprintState,
		);
	});
});

describe("the rendered html", () => {
	test("the back button carries the encoded url + the escaped name", () => {
		window.renderBlueprintEditor("my collection", FIELDS);
		const html = window.safeRender.mock.calls[0][1];
		expect(html).toContain('/collections/my%20collection');
		expect(html).toContain("[esc:my collection]");
	});

	test("the sidebar heading takes the field count", () => {
		window.renderBlueprintEditor("news", FIELDS);
		const html = window.safeRender.mock.calls[0][1];
		expect(html).toContain("blueprint.fields_heading:2");
	});

	test("the field list rides the module's renderer", () => {
		window.renderBlueprintEditor("news", FIELDS);
		expect(window.renderFieldList).toHaveBeenCalled();
		const html = window.safeRender.mock.calls[0][1];
		expect(html).toContain("<field-list/>");
	});

	test("the add-field button carries the plus icon", () => {
		window.renderBlueprintEditor("news", FIELDS);
		const html = window.safeRender.mock.calls[0][1];
		expect(html).toContain("icon:plus:16");
	});

	test("fields present: the config panel takes fields[0] at index 0", () => {
		window.renderBlueprintEditor("news", FIELDS);
		expect(window.renderFieldConfigPanel).toHaveBeenCalledWith(FIELDS[0], 0);
		expect(window.renderBlueprintEmptyState).not.toHaveBeenCalled();
	});

	test("no fields: the empty state renders, the config panel does not", () => {
		window.renderBlueprintEditor("news", []);
		expect(window.renderBlueprintEmptyState).toHaveBeenCalled();
		expect(window.renderFieldConfigPanel).not.toHaveBeenCalled();
	});

	test("safeRender takes the content area + the html", () => {
		window.renderBlueprintEditor("news", FIELDS);
		expect(window.safeRender).toHaveBeenCalledWith(
			document.getElementById("content-area"),
			expect.any(String),
		);
	});
});

describe("the button wiring", () => {
	test("add-field opens the field-type selector", () => {
		window.renderBlueprintEditor("news", FIELDS);
		document
			.getElementById("add-field-btn")
			.dispatchEvent(new MouseEvent("click", { bubbles: true }));
		expect(window.showFieldTypeSelector).toHaveBeenCalled();
	});

	test("save saves the rendered collection", () => {
		window.renderBlueprintEditor("news", FIELDS);
		document
			.getElementById("save-blueprint-btn")
			.dispatchEvent(new MouseEvent("click", { bubbles: true }));
		expect(window.saveBlueprint).toHaveBeenCalledWith("news");
	});

	test("preview previews the rendered collection", () => {
		window.renderBlueprintEditor("news", FIELDS);
		document
			.getElementById("preview-blueprint-btn")
			.dispatchEvent(new MouseEvent("click", { bubbles: true }));
		expect(window.previewBlueprintForm).toHaveBeenCalledWith("news");
	});

	test("load-preset opens the preset modal", () => {
		window.renderBlueprintEditor("news", FIELDS);
		document
			.getElementById("load-preset-btn")
			.dispatchEvent(new MouseEvent("click", { bubbles: true }));
		expect(window.openPresetModal).toHaveBeenCalled();
	});

	test("drag and drop attaches after every render", () => {
		window.renderBlueprintEditor("news", FIELDS);
		expect(window.initDragAndDrop).toHaveBeenCalledTimes(1);
	});
});
// ==================================================================
// MGD-05 — the managed read-only view (Decision 0060): the fields stay
// visible, the write surface is gone; the server refuses the write
// (MGD-03) and the view explains the state instead of toasting an error.
// ==================================================================

describe("the managed read-only view", () => {
	beforeEach(() => {
		document.body.innerHTML =
			'<div id="content-area"></div><h1 id="page-title"></h1>';
		window.setActiveNav = jest.fn();
		window.setBreadcrumbs = jest.fn();
		window.store = {
			loadCollection: jest.fn(async () => true),
			get: jest.fn((key) =>
				key === "collectionBlueprint"
					? { title: { type: "text", label: "Title", required: true } }
					: null,
			),
		};
	});

	test("the fields render with the managed notice — no write surface", async () => {
		await window.renderManagedBlueprintReadonly("news");
		const area = document.getElementById("content-area");
		expect(area.innerHTML).toContain("managed.notice");
		expect(area.innerHTML).toContain("managed.blueprint_readonly");
		expect(area.innerHTML).toContain("[esc:title]");
		expect(area.innerHTML).toContain("[esc:text]");
		expect(area.innerHTML).not.toContain("save-blueprint-btn");
		expect(window.setActiveNav).toHaveBeenCalledWith("collections");
		expect(window.setBreadcrumbs).toHaveBeenCalledWith([
			{ label: "Collections", href: "/collections" },
			{ label: "news", href: "/collections/news" },
			{ label: "Blueprint" },
		]);
		expect(document.getElementById("page-title").textContent).toBe(
			"page.blueprints",
		);
	});

	test("a collection that will not load renders the error shape", async () => {
		window.store.loadCollection = jest.fn(async () => false);
		await window.renderManagedBlueprintReadonly("ghost");
		const area = document.getElementById("content-area");
		expect(area.innerHTML).toContain("could not be loaded");
		expect(area.innerHTML).toContain("[esc:ghost]");
	});

	test("the view publishes beside the editor", () => {
		expect(typeof window.renderManagedBlueprintReadonly).toBe("function");
		expect(moduleSource).toContain(
			"window.renderManagedBlueprintReadonly = renderManagedBlueprintReadonly;",
		);
	});
});
