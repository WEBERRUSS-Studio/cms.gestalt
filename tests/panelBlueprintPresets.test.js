/**
 * GODFILE-22 stage 3 — Blueprint Presets (issue #175).
 *
 * The region moved verbatim out of app.js (243 lines): the preset
 * catalogue, the picker modal (focus trap + scroll lock), the field-merge
 * loader. The two registry registrations ride with it; the six references
 * reach the module through initBlueprintPresets (the host-seam idiom);
 * syncBlueprintState keeps the module's state object current at the
 * reassignment site; openPresetModal publishes (the Load Preset button's
 * click listener resolves through it at render time).
 *
 * This spec is the cut's net: the seam pins, the init wiring observed
 * through openPresetModal (the six references' reader), the modal (the
 * duplicate marks, the a11y trap), loadPreset (the merge, the confirm
 * refusal, the DOM updates) and the sync (the reassignment observed).
 */

const fs = require("fs");
const path = require("path");

// tests/setup.js mocks the document DOM methods; the modal reads real
// elements — the house restoration (the panelFileArea spec carries it),
// extended for the trap: the focus trap registers its keydown listener on
// document (the panelDialogs spec carries the same extension).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
global.document.querySelector = (sel) =>
	proto.querySelector.call(document, sel);
global.document.addEventListener = proto.addEventListener.bind(document);
global.document.removeEventListener = proto.removeEventListener.bind(document);

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const presetsSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "blueprintPresets.js"),
	"utf8",
);
// GODFILE-22 stage 4 (issue #191): the state cluster + the reassignment
// site (the syncBlueprintState call) moved to components/blueprintEditor.js.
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

// The window globals the module resolves bare at call time.
const registered = {};
window.registerAction = jest.fn((name, fn) => {
	registered[name] = fn;
});
window.i18n = { t: jest.fn((key) => key) };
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
window.showConfirm = jest.fn(async () => true);

// The six references — mutable per test through the init.
const deps = {
	blueprintState: { collectionName: "", fields: [], activeFieldIndex: -1 },
	BLUEPRINT_FIELD_TYPES: [
		{ type: "text", icon: "type" },
		{ type: "image", icon: "image" },
	],
	renderFieldList: jest.fn(() => "<div>fields</div>"),
	renderFieldConfigPanel: jest.fn(() => "<div>config</div>"),
	initDragAndDrop: jest.fn(),
	wireEscClose: jest.fn(),
};

beforeAll(() => {
	require(path.join(PANEL_JS, "components", "blueprintPresets.js"));
});

beforeEach(() => {
	// The init runs per test — the module holds exactly these references.
	window.initBlueprintPresets(deps);
	// The editor DOM the loader writes into.
	document.body.innerHTML = `
		<div class="blueprint-editor-sidebar"><h4>Fields</h4></div>
		<div class="blueprint-editor-main" id="blueprint-editor-main"></div>
		<div class="blueprint-field-list" id="blueprint-field-list"></div>`;
	jest.clearAllMocks();
	window.i18n = { t: jest.fn((key) => key) };
	window.icon = jest.fn((name, size) => `<svg data-icon="${name}"></svg>`);
	window.showToast = jest.fn();
	window.showConfirm = jest.fn(async () => true);
	deps.renderFieldList.mockReturnValue("<div>fields</div>");
	deps.renderFieldConfigPanel.mockReturnValue("<div>config</div>");
});

/** A fresh state object, as renderBlueprintEditor builds per render. */
function setState(fields) {
	const next = {
		collectionName: "news",
		fields,
		activeFieldIndex: fields.length > 0 ? 0 : -1,
		dragIndex: -1,
	};
	window.syncBlueprintState(next);
	return next;
}

describe("the seam — registrations, publications, the region gone", () => {
	test("blueprintPresets registers its 2 actions and publishes its 3 names", () => {
		for (const name of ["closePresetModal", "loadPreset"]) {
			expect(registered[name]).toBeInstanceOf(Function);
		}
		for (const name of [
			"initBlueprintPresets",
			"syncBlueprintState",
			"openPresetModal",
		]) {
			expect(typeof window[name]).toBe("function");
		}
		expect((presetsSource.match(/registerAction\("/g) || []).length).toBe(2);
	});

	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("const BLUEPRINT_PRESETS =");
		expect(appSource).not.toContain("function openPresetModal");
		expect(appSource).not.toContain("const loadPreset =");
		// The tombstone names the module and the two seam calls.
		expect(appSource).toContain("panel/js/components/blueprintPresets.js");
		expect(wiringSource).toContain("window.initBlueprintPresets({");
		// GODFILE-22 stage 4 (issue #191): the sync call rides the cluster
		// into components/blueprintEditor.js.
		expect(appSource).toContain("components/blueprintEditor.js");
		expect(blueprintEditorSource).toContain(
			"window.syncBlueprintState(blueprintState);",
		);
		// The index.php glob loads the component after app.js.
		expect(indexPhp).toContain("glob(__DIR__ . '/js/components/*.js')");
		// The module carries the code.
		expect(presetsSource).toContain('"blog-post": {');
		expect(presetsSource).toContain("window.openPresetModal = openPresetModal;");
	});
});

describe("the init wiring — observed through openPresetModal", () => {
	test("the init state is the first one the modal reads, before any sync", () => {
		// The app's first reader could be a modal before the first editor
		// render — the init value must be the one it sees. Re-init with a
		// fresh state object and open without syncing.
		const initState = {
			collectionName: "events",
			fields: [{ name: "title" }, { name: "time" }],
			activeFieldIndex: 0,
			dragIndex: -1,
		};
		window.initBlueprintPresets({ ...deps, blueprintState: initState });
		window.openPresetModal();
		expect(
			document
				.querySelector('[data-params=\'{"raw":"event"}\']')
				.innerHTML,
		).toContain("5 new · 2 already there");
		registered.closePresetModal();
	});

	test("the modal renders the five presets with duplicate marks and type icons", () => {
		setState([
			{ name: "title", type: "text", label: "Title" },
			{ name: "date", type: "date", label: "Date" },
		]);
		window.openPresetModal();
		const modal = document.getElementById("preset-modal");
		expect(modal).not.toBeNull();
		// Five catalogue cards.
		const cards = modal.querySelectorAll(".preset-card");
		expect(cards.length).toBe(5);
		// The blog-post card marks title + date as already there…
		const blog = modal.querySelector('[data-params=\'{"raw":"blog-post"}\']');
		expect(blog.innerHTML).toContain("5 new · 2 already there");
		// …the team-member card has no overlap.
		const team = modal.querySelector('[data-params=\'{"raw":"team-member"}\']');
		expect(team.innerHTML).toContain("6 fields");
		// The chips carry the type icon from BLUEPRINT_FIELD_TYPES.
		expect(blog.querySelectorAll(".preset-chip.is-dup").length).toBe(2);
		expect(window.icon).toHaveBeenCalledWith("image", 14);
		// Esc/click-outside parity + the a11y activation ran.
		expect(deps.wireEscClose).toHaveBeenCalled();
		expect(document.body.style.overflow).toBe("hidden");
		registered.closePresetModal();
	});

	test("syncBlueprintState: the reassignment site keeps the module current", () => {
		setState([{ name: "title" }]);
		// The first render's state — the modal sees one field.
		window.openPresetModal();
		expect(
			document
				.querySelector('[data-params=\'{"raw":"blog-post"}\']')
				.innerHTML,
		).toContain("6 new · 1 already there");
		registered.closePresetModal();
		// renderBlueprintEditor assigns a FRESH object — the sync replaces
		// the module's state, so the next modal reads the new fields.
		setState([{ name: "title" }, { name: "author" }]);
		window.openPresetModal();
		expect(
			document
				.querySelector('[data-params=\'{"raw":"blog-post"}\']')
				.innerHTML,
		).toContain("5 new · 2 already there");
		registered.closePresetModal();
	});
});

describe("loadPreset — the field merge", () => {
	test("an unknown key changes nothing", async () => {
		const state = setState([]);
		await registered.loadPreset("no-such-preset");
		expect(state.fields).toEqual([]);
		expect(window.showToast).not.toHaveBeenCalled();
	});

	test("a clean merge: fields append, the DOM updates, the first new field opens", async () => {
		const state = setState([{ name: "title" }]);
		await registered.loadPreset("team-member");
		// team-member carries six fields, none of them `title` — all merge.
		expect(state.fields.length).toBe(7);
		expect(state.fields.map((f) => f.name)).toContain("name");
		// The sidebar list re-renders + drag and drop re-attaches.
		expect(document.getElementById("blueprint-field-list").innerHTML).toBe(
			"<div>fields</div>",
		);
		expect(deps.initDragAndDrop).toHaveBeenCalled();
		// The first new field opens in the config panel.
		expect(deps.renderFieldConfigPanel).toHaveBeenCalledWith(
			expect.objectContaining({ name: "name" }),
			1,
		);
		// The sidebar count + the toast.
		expect(window.i18n.t).toHaveBeenCalledWith("blueprint.fields_heading", {
			count: 7,
		});
		expect(window.showToast).toHaveBeenCalledWith(
			'Loaded "Team Member" preset (6 new fields).',
			"success",
		);
		// The modal closed.
		expect(document.getElementById("preset-modal")).toBeNull();
	});

	test("duplicates: the confirm refusal changes nothing; the allow skips them", async () => {
		const state = setState([{ name: "title" }, { name: "date" }]);
		// The blog-post preset carries both names.
		window.showConfirm = jest.fn(async () => false);
		await registered.loadPreset("blog-post");
		expect(window.showConfirm).toHaveBeenCalledWith(
			expect.stringContaining("title"),
		);
		expect(state.fields.length).toBe(2);

		// The allow: the seven blog-post fields minus the two duplicates.
		window.showConfirm = jest.fn(async () => true);
		await registered.loadPreset("blog-post");
		// The two duplicates were skipped — no name appears twice.
		expect(state.fields.length).toBe(7);
		const names = state.fields.map((f) => f.name);
		expect(new Set(names).size).toBe(names.length);
		expect(window.showToast).toHaveBeenCalledWith(
			'Loaded "Blog Post" preset (5 new fields).',
			"success",
		);
	});
});

describe("the picker modal — dismissal and the a11y trap", () => {
	test("closePresetModal removes the modal and restores the scroll + focus", () => {
		const opener = document.createElement("button");
		opener.textContent = "Load Preset";
		document.body.appendChild(opener);
		opener.focus();
		window.openPresetModal();
		expect(document.body.style.overflow).toBe("hidden");
		registered.closePresetModal();
		expect(document.getElementById("preset-modal")).toBeNull();
		expect(document.body.style.overflow).toBe("");
		expect(document.activeElement).toBe(opener);
	});

	test("the focus trap wraps Tab at both ends", () => {
		window.openPresetModal();
		const modal = document.getElementById("preset-modal");
		const focusables = modal.querySelectorAll(
			"button, [href], input, select, textarea, [tabindex]:not([tabindex='-1'])",
		);
		expect(focusables.length).toBeGreaterThan(1);
		const first = focusables[0];
		const last = focusables[focusables.length - 1];
		// Shift+Tab on the first wraps to the last.
		first.focus();
		document.dispatchEvent(
			new KeyboardEvent("keydown", {
				key: "Tab",
				shiftKey: true,
				bubbles: true,
				cancelable: true,
			}),
		);
		expect(document.activeElement).toBe(last);
		// Tab on the last wraps to the first.
		last.focus();
		document.dispatchEvent(
			new KeyboardEvent("keydown", {
				key: "Tab",
				bubbles: true,
				cancelable: true,
			}),
		);
		expect(document.activeElement).toBe(first);
		registered.closePresetModal();
	});
});
