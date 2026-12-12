/**
 * QUALITY-18 slice 2 — the bulk selection belongs to the store.
 *
 * The two selection slots decided which entries and which files the bulk
 * actions apply to — a wrong read acts on the wrong rows, which is why this
 * slice ranks behind the dirty/save pair only. They were written from ten
 * places across three files and read from nine more, while
 * `store.state.selectedEntries` already existed and sat dead: the parallel
 * state system the review named. This slice merges both slots into the
 * store — `selectedEntries` becomes alive, `selectedFiles` joins it — and
 * the route modules reset the selection through the store, not through the
 * global object.
 *
 * Three pins, the slice-1 shape:
 *
 *  1. the tripwire — neither name may appear anywhere in `panel/js`, bare
 *     identifiers included (slice 1's lesson: a bare read worked only because
 *     the assignment created an implicit global, and `window.`-qualified grep
 *     alone did not see it).
 *  2. the store owns both keys and they start empty — the dead key is alive
 *     now, and a write is visible to `get`.
 *  3. the views that react to the selection read it from the store, and the
 *     route modules reset it through the store. The tripwire can only see a
 *     read side if the name survived somewhere; these pins say the read side
 *     names the store even where the old name is gone.
 *
 * The bulk flow itself (checkbox → bar count → bulk action) is the E2E
 * suite's job — these tests pin the ownership, not the flow.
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

describe("QUALITY-18 slice 2 — bulk selection state lives in the store", () => {
	test("no panel file writes or reads the selection globals", () => {
		const offenders = [];
		// Bare identifiers too, not only `window.`-qualified ones — the same
		// lesson slice 1 measured the hard way (an implicit global made a bare
		// read work, and the E2E console probe was the gate that caught it).
		const forbidden = [
			/\bwindow\._selectedEntries\b/,
			/\bwindow\._selectedFiles\b/,
			/\b_selectedEntries\b/,
			/\b_selectedFiles\b/,
		];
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
			'window._selectedEntries = []; window._selectedFiles = []; if (_selectedFiles) use(_selectedFiles);';
		const hits = [
			/\bwindow\._selectedEntries\b/,
			/\bwindow\._selectedFiles\b/,
			/\b_selectedEntries\b/,
			/\b_selectedFiles\b/,
		].filter((re) => re.test(sample));
		expect(hits.length).toBe(4);
	});

	test("the store owns both selection keys and they start empty", () => {
		const store = new Store();
		expect(store.get("selectedEntries")).toEqual([]);
		expect(store.get("selectedFiles")).toEqual([]);

		store.set("selectedFiles", ["a.jpg"], { silent: true });
		expect(store.get("selectedFiles")).toEqual(["a.jpg"]);
	});

	test("the selection is read from the store where it decides something", () => {
		// GODFILE-22 stage 3 (issue #164): the bulk regions moved to
		// components/bulkOperations.js — the reads that decide the bar and
		// the actions live there now; the pins follow the code.
		const bulk = fs.readFileSync(
			path.join(PANEL_JS, "components", "bulkOperations.js"),
			"utf8",
		);
		// The bulk bar renders the counts and the bulk actions act on both.
		expect(bulk).toContain('store.get("selectedFiles")');
		expect(bulk).toContain('store.get("selectedEntries")');

		const files = fs.readFileSync(path.join(PANEL_JS, "routes", "files.js"), "utf8");
		expect(files).toContain('store.set("selectedFiles", [], { silent: true })');

		const collections = fs.readFileSync(
			path.join(PANEL_JS, "routes", "collections.js"),
			"utf8",
		);
		expect(collections).toContain('store.set("selectedEntries", [], { silent: true })');
	});
});