/**
 * QUALITY-18 subtask 5 — the global seam may not regrow.
 *
 * The route wave (QUALITY-02) gave the route modules an injected ctx, but
 * the panel still reaches application code through the global object: 168
 * `window.<name> =` assignments at the measurement that opened this row,
 * 165 after the dead exports went. Without a gate, the next feature adds
 * the next global and the count only grows — the seam QUALITY-18 exists to
 * remove, refilled by convenience.
 *
 * The ratchet is the CodeLengthRuleTest shape (tests/core/
 * FileCohesionRuleTest.php) applied to the global namespace, and the
 * baseline is tests/baselines/panel-globals.txt — name, site count, and
 * the reason the entry is allowed to exist. Three ways it bites, each
 * measured as a mutation before this test was trusted:
 *
 *  1. a new name fails, naming the file — "a new global is refused by a
 *     test, not by review" (the row's DoD);
 *  2. a site-count change fails, naming the line to correct — a global
 *     gaining or losing a write is a conscious act, and the baseline
 *     records it;
 *  3. a stale entry fails — when a migration lands, its line is removed;
 *     forgetting to remove it is refused, which is what keeps the list a
 *     shrinking record of the debt rather than a museum.
 *
 * The scan surface matches the slice tripwires (panelEditorDirtyState,
 * panelSelectionState, panelPickerState): every .js under panel/js,
 * comments included — a name reachable through the global object is the
 * seam regardless of where it is spelled.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const BASELINE = path.join(__dirname, "baselines", "panel-globals.txt");

/** The pinned shape: an assignment to a window property. */
const ASSIGNMENT = /window\.([A-Za-z_$][A-Za-z0-9_$]*)\s*=[^=]/g;

/** Every .js under panel/js, recursively — the scan surface. */
function panelJsFiles(dir) {
	return fs
		.readdirSync(dir, { withFileTypes: true })
		.flatMap((entry) => {
			const full = path.join(dir, entry.name);
			if (entry.isDirectory()) return panelJsFiles(full);
			return entry.name.endsWith(".js") ? [full] : [];
		});
}

/** name → { count, files } over one source, labelled with its file. */
function scanAssignments(src, label) {
	const found = new Map();
	for (const m of src.matchAll(ASSIGNMENT)) {
		const entry = found.get(m[1]) || { count: 0, files: [] };
		entry.count++;
		entry.files.push(label);
		found.set(m[1], entry);
	}
	return found;
}

function scanTree() {
	const tree = new Map();
	for (const file of panelJsFiles(PANEL_JS)) {
		const rel = path.relative(PANEL_JS, file);
		for (const [name, entry] of scanAssignments(fs.readFileSync(file, "utf8"), rel)) {
			const hit = tree.get(name) || { count: 0, files: [] };
			hit.count += entry.count;
			hit.files.push(...entry.files);
			tree.set(name, hit);
		}
	}
	return tree;
}

/** The baseline: name → { count, reason }. Malformed lines fail the parse. */
function parseBaseline() {
	const entries = new Map();
	for (const line of fs.readFileSync(BASELINE, "utf8").split("\n")) {
		const trimmed = line.trim();
		if (!trimmed || trimmed.startsWith("#")) continue;
		const m = trimmed.match(
			/^([A-Za-z_$][A-Za-z0-9_$]*)\s+(\d+)\s+(seam|action|cross-file|internal)$/,
		);
		if (!m) throw new Error(`baseline line malformed: ${trimmed}`);
		entries.set(m[1], { count: Number(m[2]), reason: m[3] });
	}
	return entries;
}

describe("QUALITY-18 subtask 5 — the panel global seam does not regrow", () => {
	test("a new global is refused, naming the file it was found in", () => {
		const tree = scanTree();
		const baseline = parseBaseline();
		const fresh = [];
		for (const [name, hit] of tree) {
			if (!baseline.has(name)) fresh.push(`${name} (${hit.files.join(", ")})`);
		}
		expect(fresh).toEqual([]);
	});

	test("every listed name keeps its exact site count", () => {
		const tree = scanTree();
		const baseline = parseBaseline();
		const wrong = [];
		for (const [name, listed] of baseline) {
			const measured = tree.get(name);
			// A name with no assignment left is the stale test's finding —
			// reporting it here too would bury the clearer message.
			if (!measured) continue;
			const count = measured.count;
			if (count !== listed.count) {
				wrong.push(
					`${name} — measured ${count}, listed ${listed.count}; correct the line in tests/baselines/panel-globals.txt`,
				);
			}
		}
		expect(wrong).toEqual([]);
	});

	test("the baseline carries no stale entry", () => {
		const tree = scanTree();
		const baseline = parseBaseline();
		const stale = [];
		for (const name of baseline.keys()) {
			if (!tree.has(name)) {
				stale.push(
					`${name} — no assignment remains; remove the line (the list only shrinks; a completed migration looks exactly like this)`,
				);
			}
		}
		expect(stale).toEqual([]);
	});

	test("the scan is not vacuous: it detects the shape it pins", () => {
		// A guard that inspects nothing reads clean. The sample carries the
		// three shapes that matter: a real assignment, the same spelling
		// inside a comment (comments are in the surface — the slice
		// tripwires caught their own migrations' comments that way), and a
		// read (no assignment — not the seam).
		const sample = [
			"window.mutantGlobal = 1;",
			"// window.commentMention = 2 — a doc comment still publishes",
			"const readOnly = window.someExistingGlobal;",
			"if (window.compare === 1) {}",
		].join("\n");
		const found = scanAssignments(sample, "sample");
		expect([...found.keys()].sort()).toEqual(["commentMention", "mutantGlobal"]);
		expect(found.get("mutantGlobal").count).toBe(1);
	});

	test("the baseline parser refuses a malformed line", () => {
		// The reason column is the DoD's "every entry carries a reason" —
		// a line without one, or with an unknown key, is refused, not
		// silently accepted.
		const good = "exampleGlobal 1 internal\n";
		const bad = [
			"exampleGlobal 1 nonsense\n",
			"exampleGlobal 1\n",
			"exampleGlobal one internal\n",
		];
		for (const line of bad) {
			expect(() => {
				const m = line
					.trim()
					.match(
						/^([A-Za-z_$][A-Za-z0-9_$]*)\s+(\d+)\s+(seam|action|cross-file|internal)$/,
					);
				if (!m) throw new Error("malformed");
			}).toThrow();
		}
		const ok = good
			.trim()
			.match(/^([A-Za-z_$][A-Za-z0-9_$]*)\s+(\d+)\s+(seam|action|cross-file|internal)$/);
		expect(ok).toBeTruthy();
	});
});