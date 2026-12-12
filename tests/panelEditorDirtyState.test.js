/**
 * QUALITY-18 slice 1 — the editor's dirty/save state belongs to the store.
 *
 * `window._isDirty` and `window._saveInProgress` decided whether navigation
 * discards unsaved work (a beforeunload prompt, two in-app locale-switch
 * guards) and whether a save is running. They were written from seven places
 * across two files and read from five — the seam QUALITY-18 exists to remove,
 * and the worst of the eleven `window._*` slots: the flag that prevents data
 * loss lived outside the state system whose job it is to own it.
 *
 * Three pins, in the order they would have caught the defect:
 *
 *  1. the tripwire — neither name may appear anywhere in `panel/js`. This is
 *     the shrinking-baseline pattern applied to the global namespace: a later
 *     slice adds its slot names here, the list of allowed globals never grows.
 *  2. the store owns the state — the two keys exist, start false, and a write
 *     is visible to `get`.
 *  3. the write semantics — dirty tracking fires on every keystroke
 *     (`checkDirty()` runs from input handlers) and no view subscribes to it,
 *     so the migration writes silently; a silent write must not wake
 *     subscribers, a normal one must. Pinning this keeps the store's notify
 *     contract honest instead of accidental.
 *
 * The runtime behaviour (the beforeunload prompt, the locale-switch confirm)
 * is the E2E suite's job — these tests pin the ownership, not the flow.
 */

const fs = require("fs");
const path = require("path");

const { Store } = require("../panel/js/store.js");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");

/** Every .js under panel/js, recursively — the scan surface of the tripwire. */
function panelJsFiles(dir) {
	return fs
		.readdirSync(dir, { withFileTypes: true })
		.flatMap((entry) => {
			const full = path.join(dir, entry.name);
			if (entry.isDirectory()) return panelJsFiles(full);
			return entry.name.endsWith(".js") ? [full] : [];
		});
}

describe("QUALITY-18 slice 1 — editor dirty/save state lives in the store", () => {
	test("no panel file writes or reads window._isDirty or window._saveInProgress", () => {
		const offenders = [];
		// Bare identifiers too, not only `window.`-qualified ones: `_saveInProgress`
		// used to be readable as a bare name only because the assignment created an
		// implicit global, and the first version of this scan missed that — the E2E
		// console-error probe found it instead (pageerror: _saveInProgress is not
		// defined). A name reachable through the global object is the same seam.
		const forbidden = [/\bwindow\._isDirty\b/, /\bwindow\._saveInProgress\b/, /\b_isDirty\b/, /\b_saveInProgress\b/];
		for (const file of panelJsFiles(PANEL_JS)) {
			const src = fs.readFileSync(file, "utf8");
			for (const re of forbidden) {
				if (re.test(src)) offenders.push(`${path.relative(PANEL_JS, file)}: ${re}`);
			}
		}
		expect(offenders).toEqual([]);
	});

	test("the scan is not vacuous: it detects the name it forbids", () => {
		// A guard that inspects nothing reads clean. Prove the scan fires before
		// trusting its silence.
		const sample = 'window._isDirty = false; if (_saveInProgress) return;';
		const hits = [/\bwindow\._isDirty\b/, /\bwindow\._saveInProgress\b/, /\b_isDirty\b/, /\b_saveInProgress\b/].filter(
			(re) => re.test(sample),
		);
		expect(hits.length).toBe(3); // window._isDirty, bare _isDirty, bare _saveInProgress
	});

	test("the store owns both keys and they start false", () => {
		const store = new Store();
		expect(store.get("editorDirty")).toBe(false);
		expect(store.get("saveInProgress")).toBe(false);

		store.set("editorDirty", true);
		expect(store.get("editorDirty")).toBe(true);
	});

	test("a silent write does not wake subscribers, a normal write does", () => {
		const store = new Store();
		const seen = [];
		store.subscribe(() => seen.push(store.get("editorDirty")));

		store.set("editorDirty", true, { silent: true });
		expect(seen).toEqual([]);
		expect(store.get("editorDirty")).toBe(true);

		store.set("editorDirty", false);
		expect(seen).toEqual([false]);
	});

	test("the navigation guards read the pair from the store, not from globals", () => {
		// The guard is one decision expressed across two keys: unsaved work AND
		// no save running. If the migration deleted the guard instead of moving
		// it, the source scan above would still pass — this pin says the guard
		// must exist and must read the store.
		//
		// GODFILE-14: the two guards live in the locale workflow module now —
		// entryEditor.js's IIFE split by its form sections (issue #101). The
		// pin follows the code; the rule does not move.
		const app = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
		const editor = fs.readFileSync(
			path.join(PANEL_JS, "components", "entryLocale.js"),
			"utf8",
		);
		// GODFILE-22 stage 1 (issue #154) moved the page locale workflow to
		// panel/js/pageLocale.js — the two page-locale guards live there now;
		// the scan follows the code.
		const pageLocale = fs.readFileSync(
			path.join(PANEL_JS, "pageLocale.js"),
			"utf8",
		);
		// GODFILE-22 stage 4 (issue #181) moved the Dirty State region to
		// components/dirtyState.js — the beforeunload guard lives there now;
		// the scan follows the code.
		const dirtyState = fs.readFileSync(
			path.join(PANEL_JS, "components", "dirtyState.js"),
			"utf8",
		);

		const guard = 'store.get("editorDirty") && !store.get("saveInProgress")';
		expect(
			(app + pageLocale + dirtyState).split(guard).length - 1,
		).toBe(3); // beforeunload + two locale switches
		expect(editor.split(guard).length - 1).toBe(2);
	});
});
