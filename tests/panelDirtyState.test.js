/**
 * GODFILE-22 stage 4 — Dirty State Tracking (issue #181).
 *
 * The Dirty State region moved out of app.js to components/dirtyState.js.
 * This spec is the cut's net: the seam pins and the moved behaviour evaluated
 * for real — the snapshot capture, the dirty check (through the input/change
 * listeners), the clean marker, the save-in-progress toggle (with the save
 * button) and the beforeunload guard. The store contract (state lives in the
 * store, silent writes) is pinned by panelEditorDirtyState, which follows the
 * code; here the module's own behaviour is the net.
 */

const fs = require("fs");
const path = require("path");

// tests/setup.js mocks the document DOM methods; the listeners read real
// elements — the house restoration.
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.addEventListener = proto.addEventListener.bind(document);
global.document.removeEventListener = proto.removeEventListener.bind(document);
// setup.js mocks window.addEventListener AND window.dispatchEvent (a no-op
// jest.fn); the beforeunload guard registers on the real window at module
// load and the test dispatches on it — restore both from the prototype chain
// (the panelDialogs shape).
global.window.addEventListener = Object.getPrototypeOf(window).addEventListener.bind(
	window,
);
global.window.dispatchEvent = Object.getPrototypeOf(window).dispatchEvent.bind(window);

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const dirtySource = fs.readFileSync(
	path.join(PANEL_JS, "components", "dirtyState.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

// A controllable store — the module reads `store` bare (window global).
const storeState = { editorDirty: false, saveInProgress: false };
const storeSet = jest.fn((key, value) => {
	storeState[key] = value;
});
window.store = {
	get: jest.fn((key) => storeState[key]),
	set: storeSet,
};

// The save button setSaveInProgress toggles.
document.body.innerHTML =
	'<button id="save-entry-btn">Save</button><form id="entry-form"><input id="f-title" name="title" value="A"></form>';

beforeAll(() => {
	require(path.join(PANEL_JS, "components", "dirtyState.js"));
});

beforeEach(() => {
	jest.clearAllMocks();
	storeState.editorDirty = false;
	storeState.saveInProgress = false;
	window.store.get = jest.fn((key) => storeState[key]);
	window.store.set = jest.fn((key, value) => {
		storeState[key] = value;
	});
	// Reset the form + the save button.
	document.getElementById("f-title").value = "A";
	const btn = document.getElementById("save-entry-btn");
	btn.classList.remove("loading");
	btn.disabled = false;
	btn.setAttribute("aria-disabled", "false");
});

describe("the seam — publications, the region gone", () => {
	test("the module publishes its three surfaces", () => {
		expect(typeof window.captureFormSnapshot).toBe("function");
		expect(typeof window.markClean).toBe("function");
		expect(typeof window.setSaveInProgress).toBe("function");
		// checkDirty + the snapshot stay module-internal.
		expect(window.checkDirty).toBeUndefined();
	});

	test("the region left app.js without a trace; the module carries the code", () => {
		expect(appSource).not.toContain("function captureFormSnapshot");
		expect(appSource).not.toContain("function checkDirty");
		expect(appSource).not.toContain("function markClean");
		expect(appSource).not.toContain("function setSaveInProgress");
		expect(appSource).toContain("components/dirtyState.js");
		expect(indexPhp).toContain("glob(__DIR__ . '/js/components/*.js')");
		expect(dirtySource).toContain("function captureFormSnapshot()");
		expect(dirtySource).toContain("function checkDirty()");
		expect(dirtySource).toContain("function setSaveInProgress(inProgress)");
	});

	test("the bare reads in app.js resolve through the publications (unchanged)", () => {
		// initRoutes hands markClean + setSaveInProgress to initEntryActions;
		// the save paths capture + mark. The bare names are unchanged — they
		// resolve through the window publications at call / init time.
		expect(appSource).toContain("markClean,");
		expect(wiringSource).toContain("setSaveInProgress,");
	});
});

describe("the moved behaviour", () => {
	test("captureFormSnapshot snapshots the form and marks it clean", () => {
		window.captureFormSnapshot();
		// editorDirty set false (silent), snapshot taken.
		expect(window.store.set).toHaveBeenCalledWith("editorDirty", false, {
			silent: true,
		});
		// The form is clean now — an unchanged input does not dirty it.
		document
			.getElementById("entry-form")
			.dispatchEvent(new Event("input", { bubbles: true }));
		expect(storeState.editorDirty).toBe(false);
	});

	test("checkDirty fires from the input listener and sets the flag", () => {
		window.captureFormSnapshot();
		// Change a value → the input listener runs checkDirty → dirty.
		document.getElementById("f-title").value = "B";
		document
			.getElementById("entry-form")
			.dispatchEvent(new Event("input", { bubbles: true }));
		expect(storeState.editorDirty).toBe(true);
	});

	test("the change listener also runs checkDirty (select/checkbox/radio)", () => {
		window.captureFormSnapshot();
		document.getElementById("f-title").value = "C";
		document
			.getElementById("entry-form")
			.dispatchEvent(new Event("change", { bubbles: true }));
		expect(storeState.editorDirty).toBe(true);
	});

	test("an input outside the form does not dirty it", () => {
		window.captureFormSnapshot();
		const outside = document.createElement("input");
		document.body.appendChild(outside);
		outside.value = "x";
		outside.dispatchEvent(new Event("input", { bubbles: true }));
		expect(storeState.editorDirty).toBe(false);
		outside.remove();
	});

	test("the input listener only checks the editor forms — outside events never run it", () => {
		window.captureFormSnapshot();
		// Dirty the form.
		document.getElementById("f-title").value = "B";
		document
			.getElementById("entry-form")
			.dispatchEvent(new Event("input", { bubbles: true }));
		expect(storeState.editorDirty).toBe(true);
		// Remove the form. An input event outside it must NOT run checkDirty
		// — which, with no form to check, would write editorDirty=false. The
		// closest guard is the only thing standing between the two states.
		document.getElementById("entry-form").remove();
		const outside = document.createElement("input");
		document.body.appendChild(outside);
		outside.dispatchEvent(new Event("input", { bubbles: true }));
		expect(storeState.editorDirty).toBe(true);
		outside.remove();
		// Restore for other tests.
		document.body.insertAdjacentHTML(
			"beforeend",
			'<form id="entry-form"><input id="f-title" name="title" value="A"></form>',
		);
	});

	test("the change listener only checks the editor forms — outside events never run it", () => {
		window.captureFormSnapshot();
		document.getElementById("f-title").value = "B";
		document
			.getElementById("entry-form")
			.dispatchEvent(new Event("change", { bubbles: true }));
		expect(storeState.editorDirty).toBe(true);
		document.getElementById("entry-form").remove();
		const outside = document.createElement("input");
		document.body.appendChild(outside);
		outside.dispatchEvent(new Event("change", { bubbles: true }));
		expect(storeState.editorDirty).toBe(true);
		outside.remove();
		document.body.insertAdjacentHTML(
			"beforeend",
			'<form id="entry-form"><input id="f-title" name="title" value="A"></form>',
		);
	});

	test("markClean re-snapshots and clears the flag", () => {
		document.getElementById("f-title").value = "Z";
		document
			.getElementById("entry-form")
			.dispatchEvent(new Event("input", { bubbles: true }));
		expect(storeState.editorDirty).toBe(true);
		window.markClean();
		expect(storeState.editorDirty).toBe(false);
		// And the new value is the baseline now.
		document
			.getElementById("entry-form")
			.dispatchEvent(new Event("input", { bubbles: true }));
		expect(storeState.editorDirty).toBe(false);
	});

	test("setSaveInProgress toggles the flag and the save button", () => {
		window.setSaveInProgress(true);
		expect(storeState.saveInProgress).toBe(true);
		const btn = document.getElementById("save-entry-btn");
		expect(btn.classList.contains("loading")).toBe(true);
		expect(btn.disabled).toBe(true);
		expect(btn.getAttribute("aria-disabled")).toBe("true");
		window.setSaveInProgress(false);
		expect(storeState.saveInProgress).toBe(false);
		expect(btn.classList.contains("loading")).toBe(false);
		expect(btn.disabled).toBe(false);
	});

	test("the beforeunload guard fires only when dirty and not saving", () => {
		// Clean → no guard.
		let prevented = false;
		const cleanEvent = new Event("beforeunload", { cancelable: true });
		cleanEvent.preventDefault = () => {
			prevented = true;
		};
		window.dispatchEvent(cleanEvent);
		expect(prevented).toBe(false);

		// Dirty + not saving → guard.
		storeState.editorDirty = true;
		storeState.saveInProgress = false;
		const dirtyEvent = new Event("beforeunload", { cancelable: true });
		dirtyEvent.preventDefault = () => {
			prevented = true;
		};
		window.dispatchEvent(dirtyEvent);
		expect(prevented).toBe(true);

		// Dirty but saving → no guard.
		storeState.editorDirty = true;
		storeState.saveInProgress = true;
		prevented = false;
		const savingEvent = new Event("beforeunload", { cancelable: true });
		savingEvent.preventDefault = () => {
			prevented = true;
		};
		window.dispatchEvent(savingEvent);
		expect(prevented).toBe(false);
	});

	test("no form → capture snapshots null without throwing", () => {
		// Remove the form; the published capture + mark must not throw and
		// keep the flag clean (checkDirty is internal — the listeners are its
		// only callers, and with no form they never fire on a form).
		const form = document.getElementById("entry-form");
		form.remove();
		expect(() => window.captureFormSnapshot()).not.toThrow();
		expect(() => window.markClean()).not.toThrow();
		expect(storeState.editorDirty).toBe(false);
		// Restore for other tests.
		document.body.insertAdjacentHTML(
			"beforeend",
			'<form id="entry-form"><input id="f-title" name="title" value="A"></form>',
		);
	});
});