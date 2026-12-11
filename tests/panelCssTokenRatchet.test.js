/**
 * QUALITY-44 — the token debt of panel/css/admin.css becomes a measured rule.
 *
 * The audit (2026-12-08, F8) named it: admin.css "mixes tokens with raw hex
 * literals and !importants". Measured 2026-12-11 on the pre-migration tree,
 * the two dialects split the file's colours:
 *
 *   306 raw hex occurrences = 175 token-definition positions (the token
 *   values themselves — where a value legitimately lives) + 121 rule hexes
 *   + 10 hexes inside comments;
 *    77 raw !important occurrences = 75 in declarations + 2 comment mentions.
 *
 * The token system is real and dominant (2,432 var(--…) uses), but nothing
 * gated the other side: a new raw hex or !important could reach panel/css/
 * unnoticed, and the debt number was never recorded anywhere a test reads.
 * This is that test. It is the gate half of the ops-board row QUALITY-44;
 * the design decisions the inventory feeds (which hex becomes a new token,
 * which cascade an !important papers over) stay with the design model —
 * Decisions 0027/0028 — and travel in the PR description, not here.
 *
 * What the gate measures (the numbers, not the opinions):
 *
 *  1. **Rule-hex count** — hex literals in code, excluding the values of
 *     custom-property definitions inside the three token scope blocks
 *     (:root, :root[data-theme="light"], :root[data-theme="dark"]). The
 *     definitions are where a token's value lives; a rule hex is a colour
 *     hardcoded where the token ladder should speak. Hexes inside comments
 *     are documentation, not debt, and do not count.
 *  2. **!important count** — occurrences in code (comments excluded).
 *  3. **Reason coverage** — every !important in code carries a one-line
 *     reason comment on its own line or the line above. QUALITY-44 subtask 5:
 *     a kept !important carries its named reason so the ratchet can classify
 *     it — a !important with no reason is an unexplained cascade override,
 *     which is exactly the debt the row names.
 *
 * The baseline (tests/baselines/panel-css-tokens.txt) carries the two counts
 * and bites in both directions, the shape every ratchet here uses: a count
 * above the baseline is new debt; a count below it is debt that moved and the
 * baseline was not updated — either way the test fails naming the line to
 * fix. The baseline may only move DOWN (a raised number is a revert, not a
 * fix); the reason check has no baseline — it is 100% or red.
 *
 * The scanner ships rather than a parser dependency (vanilla-first, the same
 * line panelFunctionLength.test.js draws): comment stripping is
 * line-preserving, the scope-block tracking is the brace/selector walk the
 * QUALITY-44 inventory used, and the fixtures below pin the cases a hand
 * regex gets wrong — a hex in a comment, a hex in a definition inside a
 * theme block, a !important in a comment, a reason above vs. beside.
 *
 * Cross-checked at writing time against the inventory scripts of the row
 * (independent implementations of the same three numbers): rule hexes 121,
 * definitions 175, comment hexes 10, declaration !importants 75 — on both
 * sides, none missing, none extra.
 */

"use strict";

const fs = require("fs");
const path = require("path");

const PANEL_CSS = path.join(__dirname, "..", "panel", "css");
const BASELINE = path.join(__dirname, "baselines", "panel-css-tokens.txt");

// ── the scanner ─────────────────────────────────────────────────────────────

const HEX_AT = /#[0-9a-fA-F]{3,8}(?![0-9a-fA-F])/y; // sticky: match at lastIndex
const IMP_AT = /!important/y;
const DEF_LINE = /^\s*(--[\w-]+)\s*:/;
const SCOPE_BLOCK = /^:root(\[data-theme="(light|dark)"\])?$/;

/**
 * Scan one CSS file. Returns the three measured numbers plus the detail the
 * failures print.
 *
 * The walk is a single pass over every character, so the state a hex or an
 * !important is classified with is the state at its own position: a
 * single-line scope block (`:root { --a: #fff; }`) is open when its own
 * definition is read, a comment's interior never reaches the classifier, and
 * a definition is recognised by its segment — the text since the last `;`,
 * `{` or `}` — starting with `--name:`.
 *
 * @param {string} contents
 * @returns {{ruleHexes: Array, defHexes: Array, commentHexes: Array,
 *            importants: Array, unreasoned: Array}}
 */
function scanCss(contents) {
	const lines = contents.split("\n");
	// per-line facts for the reason check: the declaration's own line carries a
	// comment (beside it), or the line above is a comment line
	const lineHasComment = lines.map((l) => l.includes("/*") || l.includes("*/"));
	const lineIsCommentLine = lines.map((l) => {
		const t = l.trim();
		return t.startsWith("/*") || t.endsWith("*/");
	});

	const ruleHexes = [];
	const defHexes = [];
	const commentHexes = [];
	const importants = [];
	const stack = []; // selector stack, for the scope-block check
	let selBuf = ""; // text since the last ; { } — the pending selector
	let segBuf = ""; // text since the last ; { } — the pending segment
	let inComment = false;

	for (let i = 0; i < lines.length; i++) {
		const line = lines[i];
		let commentPart = "";
		let k = 0;
		while (k < line.length) {
			if (!inComment && line.startsWith("/*", k)) {
				inComment = true;
				k += 2;
				continue;
			}
			if (inComment && line.startsWith("*/", k)) {
				inComment = false;
				k += 2;
				continue;
			}
			if (inComment) {
				commentPart += line[k];
				k++;
				continue;
			}
			const ch = line[k];
			if (ch === "{") {
				stack.push(selBuf.trim().replace(/\s+/g, " ").slice(-160) || "(block)");
				selBuf = "";
				segBuf = "";
				k++;
				continue;
			}
			if (ch === "}") {
				stack.pop();
				selBuf = "";
				segBuf = "";
				k++;
				continue;
			}
			if (ch === ";") {
				selBuf = "";
				segBuf = "";
				k++;
				continue;
			}
			// a hex at this position?
			HEX_AT.lastIndex = 0;
			if (line[k] === "#") {
				HEX_AT.lastIndex = k;
				const m = HEX_AT.exec(line);
				if (m) {
					const isDef = DEF_LINE.test(segBuf);
					const inScope =
						stack.length > 0 && SCOPE_BLOCK.test(stack[stack.length - 1]);
					const entry = { value: m[0], line: i + 1 };
					if (isDef && inScope) defHexes.push(entry);
					else ruleHexes.push({ ...entry, selector: stack[stack.length - 1] || "(top level)" });
					k += m[0].length;
					continue;
				}
			}
			// an !important at this position?
			IMP_AT.lastIndex = k;
			if (IMP_AT.exec(line)) {
				importants.push({
					line: i + 1,
					selector: stack[stack.length - 1] || "(top level)",
					decl: line.trim().slice(0, 100),
					hasReason: lineHasComment[i] || (i > 0 && lineIsCommentLine[i - 1]),
				});
				k += "!important".length;
				continue;
			}
			selBuf += ch;
			segBuf += ch;
			k++;
		}
		// hexes inside this line's comment: documentation, not debt
		const cm = commentPart.match(/#[0-9a-fA-F]{3,8}(?![0-9a-fA-F])/g) || [];
		for (const value of cm) commentHexes.push({ value, line: i + 1 });
	}

	const unreasoned = importants.filter((x) => !x.hasReason);
	return { ruleHexes, defHexes, commentHexes, importants, unreasoned };
}

/**
 * Scan every CSS file under panel/css/ (the row's scope — style.css is
 * deliberately out: its token state is a frontend/design question and its
 * own future row).
 */
function scanPanelCss() {
	const files = fs
		.readdirSync(PANEL_CSS)
		.filter((f) => f.endsWith(".css"))
		.sort();
	const all = { ruleHexes: [], defHexes: [], commentHexes: [], importants: [], unreasoned: [] };
	for (const f of files) {
		const scan = scanCss(fs.readFileSync(path.join(PANEL_CSS, f), "utf8"));
		for (const key of Object.keys(all)) all[key].push(...scan[key]);
	}
	all.files = files;
	return all;
}

// ── the baseline ────────────────────────────────────────────────────────────

function readBaseline() {
	const text = fs.readFileSync(BASELINE, "utf8");
	const out = {};
	for (const line of text.split("\n")) {
		const t = line.trim();
		if (!t || t.startsWith("#")) continue;
		const m = t.match(/^(hex|important)\s+(\d+)$/);
		if (!m) throw new Error(`unparsable baseline line: "${line}"`);
		out[m[1]] = parseInt(m[2], 10);
	}
	return out;
}

// ── fixtures: the cases a hand regex gets wrong ─────────────────────────────

describe("the CSS token scanner — fixture pins", () => {
	test("a hex in a comment is documentation, not debt", () => {
		const scan = scanCss(":root { --a: #ffffff; }\n/* #ff0000 is a note */\n.x { color: #000000; }");
		expect(scan.ruleHexes.map((h) => h.value)).toEqual(["#000000"]);
		expect(scan.commentHexes.map((h) => h.value)).toEqual(["#ff0000"]);
	});

	test("a definition inside a theme scope block is not a rule hex", () => {
		const scan = scanCss(
			':root { --a: #ffffff; }\n:root[data-theme="dark"] { --a: #000000; }\n.x { color: #123456; }',
		);
		expect(scan.ruleHexes.map((h) => h.value)).toEqual(["#123456"]);
		expect(scan.defHexes.map((h) => h.value)).toEqual(["#ffffff", "#000000"]);
	});

	test("a definition outside a scope block counts as a rule hex", () => {
		const scan = scanCss(".x { --local: #123456; }");
		expect(scan.ruleHexes.map((h) => h.value)).toEqual(["#123456"]);
	});

	test("a !important in a comment does not count; a reason above or beside does", () => {
		const scan = scanCss(
			[
				".a { color: red !important; /* keep: beats the UA style */ }", // beside
				"/* reason: utility contract */", // above
				".b { display: none !important; }",
				"/* !important is mentioned here only */", // comment mention
			].join("\n"),
		);
		expect(scan.importants).toHaveLength(2);
		expect(scan.importants[0].hasReason).toBe(true);
		expect(scan.importants[1].hasReason).toBe(true);
		expect(scan.unreasoned).toHaveLength(0);
	});

	test("a !important with no reason is unreasoned", () => {
		const scan = scanCss(".a { color: red !important; }");
		expect(scan.importants).toHaveLength(1);
		expect(scan.unreasoned).toHaveLength(1);
	});
});

// ── the gate ────────────────────────────────────────────────────────────────

describe("panel CSS token ratchet (QUALITY-44)", () => {
	test("the baseline file exists and parses", () => {
		const b = readBaseline();
		expect(typeof b.hex).toBe("number");
		expect(typeof b.important).toBe("number");
	});

	test("the rule-hex count matches the baseline exactly", () => {
		const scan = scanPanelCss();
		const b = readBaseline();
		// The baseline only moves down — a lower number is debt paid: update
		// tests/baselines/panel-css-tokens.txt. A higher number is new raw hex
		// in a rule: move it onto the token ladder or name it in the inventory.
		expect(scan.ruleHexes.map((h) => `${h.value} @ ${h.line}`)).toHaveLength(b.hex);
	});

	test("the !important count matches the baseline exactly", () => {
		const scan = scanPanelCss();
		const b = readBaseline();
		// The baseline only moves down — an !important removal is debt paid:
		// update the baseline. A higher number is a new cascade override: it
		// needs a proven removal case or a named reason (next test).
		expect(scan.importants).toHaveLength(b.important);
	});

	test("every !important carries a one-line reason comment", () => {
		const scan = scanPanelCss();
		// QUALITY-44 subtask 5: a kept !important carries its named reason (a
		// one-line comment on the same line or the line above) so the ratchet
		// can classify it.
		expect(scan.unreasoned.map((x) => `${x.decl} @ line ${x.line}`)).toEqual([]);
	});
});
