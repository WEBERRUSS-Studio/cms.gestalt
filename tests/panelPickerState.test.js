/**
 * QUALITY-18 slice 3 — the picker session state belongs to the store.
 *
 * The seven remaining `window._*` slots are all app.js-only UI ephemera:
 * what the block picker targets and how focus returns, what the file picker
 * offers (`accept`) and where it navigates, which field a selection lands
 * in. They decide user-visible behaviour — the picker must never offer a
 * pdf to an image field, never leave the root on a traversal shape — and
 * they lived outside the state system whose job it is to own them.
 *
 * This slice completes the `window._*` half of the row's Definition of
 * Done: after it, no read or write of an underscore global remains in
 * `panel/js`. Three pins, the slice-1/2 shape:
 *
 *  1. the tripwire — none of the seven names may appear anywhere in
 *     `panel/js`, bare identifiers included (slice 1's lesson).
 *  2. the store owns all seven keys with their start values.
 *  3. the read side names the store where the values decide something —
 *     the guarded directory write, the focus return, the target reads.
 *
 * The picker flows themselves (traversal refusal, accept filtering) are the
 * E2E suite's job — these tests pin the ownership, not the flow.
 */

const fs = require("fs");
const path = require("path");

const { Store } = require("../panel/js/store.js");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");

const SLOTS = [
	"blockPickerTarget",
	"blockPickerOpener",
	"blockPickerEscHandler",
	"blockImageTarget",
	"fileInputTarget",
	"fileInputAccept",
	"filePickerDir",
];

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

describe("QUALITY-18 slice 3 — picker session state lives in the store", () => {
	test("no panel file writes or reads the picker globals", () => {
		const offenders = [];
		// Bare identifiers too, not only `window.`-qualified ones — slice 1's
		// lesson: an implicit global made a bare read work and the scan that
		// only matched the qualified form stayed green while it did.
		const forbidden = SLOTS.flatMap((slot) => [
			new RegExp(`\\bwindow\\._${slot}\\b`),
			new RegExp(`\\b_${slot}\\b`),
		]);
		for (const file of panelJsFiles(PANEL_JS)) {
			const src = fs.readFileSync(file, "utf8");
			for (const re of forbidden) {
				if (re.test(src)) offenders.push(`${path.relative(PANEL_JS, file)}: ${re}`);
			}
		}
		expect(offenders).toEqual([]);
	});

	test("the scan is not vacuous: it detects the names it forbids", () => {
		// A guard that inspects nothing reads clean. Prove the scan fires.
		const sample =
			'window._filePickerDir = ""; const d = _blockImageTarget;' +
			' window._blockPickerTarget = null; const a = _fileInputAccept;';
		const hits = SLOTS.flatMap((slot) => [
			new RegExp(`\\bwindow\\._${slot}\\b`),
			new RegExp(`\\b_${slot}\\b`),
		]).filter((re) => re.test(sample));
		// filePickerDir: window + bare = 2 · blockImageTarget: bare = 1 ·
		// blockPickerTarget: window + bare = 2 · fileInputAccept: bare = 1.
		expect(hits.length).toBe(6);
	});

	test("the store owns all seven keys with their start values", () => {
		const store = new Store();
		expect(store.get("blockPickerTarget")).toBe(null);
		expect(store.get("blockPickerOpener")).toBe(null);
		expect(store.get("blockPickerEscHandler")).toBe(null);
		expect(store.get("blockImageTarget")).toBe(null);
		expect(store.get("fileInputTarget")).toBe(null);
		expect(store.get("fileInputAccept")).toBe("");
		expect(store.get("filePickerDir")).toBe("");

		store.set("filePickerDir", "work", { silent: true });
		expect(store.get("filePickerDir")).toBe("work");
	});

	test("the read side names the store where the values decide something", () => {
		// QUALITY-05 wave 3 + block sub-split: the block picker's reads moved
		// to blockPicker.js. GODFILE-22 stage 3 (issue #171): the file
		// picker's moved to components/revisionHistory.js — the pin reads
		// all four sources; the ownership rule does not move.
		const app = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8")
			+ fs.readFileSync(path.join(PANEL_JS, "blockEditor.js"), "utf8")
			+ fs.readFileSync(path.join(PANEL_JS, "blockPicker.js"), "utf8")
			+ fs.readFileSync(
				path.join(PANEL_JS, "components", "revisionHistory.js"),
				"utf8",
			);
		// The guarded directory write (PanelPickerPathTest pins the same line
		// from the PHP side), the focus return, and the two target reads.
		expect(app).toContain('store.set("filePickerDir", candidate, { silent: true })');
		expect(app).toContain('const opener = store.get("blockPickerOpener")');
		expect(app).toContain('const blockId = store.get("blockImageTarget")');
		expect(app).toContain('const fieldName = store.get("fileInputTarget")');
		expect(app).toContain('const dir = store.get("filePickerDir")');
	});
});