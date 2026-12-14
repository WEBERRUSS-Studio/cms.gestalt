/**
 * QUALITY-30 — "Max 30 lines per function" becomes a measured rule for the panel.
 *
 * AGENTS.md:452 states it ("**Max 30 lines per function** — split otherwise") and
 * `.agents/rules/javascript.md:8` repeats it. Nothing checked it: the repository's
 * length ratchet, tests/core/CodeLengthRuleTest.php, sets `ROOTS = ['core/',
 * 'modules/']` (that file's line 38) — PHP only. So the PHP rule has been enforced
 * since 2026-12-07 and the JavaScript one has never been measured at all.
 *
 * Measured 2026-12-10 on `main` @ 68f9bf3c, over every .js under panel/js:
 * 571 named functions, **135 of them over the limit**, spread over 22 of the 24
 * files. The five largest bodies: blockEditor.js::initBlockEditor 980,
 * components/entryEditor.js::EntryEditorModule 960, routes/collections.js::register
 * 539, routes/files.js::register 269, blockMenu.js::initBlockMenu 266. (An earlier
 * revision of this header named renderPageEditor 250 and generateFieldHtml 229 as
 * #4 and #5 — those are #6 and #7; the list is sorted from the baseline, which is
 * the scanner's own measurement.) The average
 * named function in app.js is 27 lines and the median is 17 — the file's average
 * is healthy, which is exactly why nobody noticed: the rule is a maximum, not an
 * average. (This also corrects the sentence in FileCohesionRuleTest.php's header
 * that app.js "passes its JS analogue of that rule" — there was no JS analogue.)
 *
 * The measure is the same one the PHP ratchet states, so the number is not
 * arguable: the body's brace span — the line of the opening { through the line of
 * the matching }, inclusive. Signature, doc block and comments above the body are
 * not counted.
 *
 * Scope is `panel/js/`, because that is where the rule lives: AGENTS.md states it
 * under "Admin Panel (JavaScript)" and .agents/rules/javascript.md is titled
 * "JavaScript (admin panel)". `site/js/nav.js` (frontend) and
 * `panel/assets/lucide.min.js` (upstream artifact, already excluded by
 * FileCohesionRuleTest) are outside it.
 *
 * Only *named* units are measured — `function f()`, `const f = () => {}`,
 * `window.f = function`, an object/class member `f() {}` or `f: () => {}`. A
 * callback passed straight into a call is skipped: it is an argument to a call
 * site, not a unit someone navigates to by name. That is the same line
 * CodeLengthRuleTest draws for PHP closures, and QUALITY-65 (2026-12-14)
 * measured this hole and chose to keep it, named: 142 block-bodied callbacks
 * sat over the limit — largest components/entryActions.js 618, wiring.js 533,
 * pageEditor.js 520 and 509 — a hidden mass of 18 619 lines. The mass is the
 * initializer/registration shape, not unnamed logic debt: the QUALITY-64
 * extraction wave renames those units into named bodies this gate counts. The
 * exception sentence is pinned by the test that names it, so the hole cannot
 * drift back into invisibility.
 *
 * The scanner is shipped rather than a parser dependency (vanilla-first; the only
 * parser in node_modules is jest's own @babel/parser, not a declared dependency).
 * Its trust rests on two things, both below:
 *
 *  - cross-check, run while this was written: every shipped file parsed with
 *    @babel/parser and walked with its naming rules — **571 named functions on
 *    both sides, none missing, none extra, no span difference**, after one real
 *    disagreement was fixed (`async delete(endpoint)` in api.js is a method named
 *    `delete`, and a keyword-only filter would have skipped it). Re-measured
 *    2026-12-10 on three trees (`348d8ddc`, `43ef663d`, `7201105e`): the figure
 *    still holds — see the QUALITY-36 note at the end of this header. And re-verified
 *    the same day the way the ratchet needs it: an independent `@babel/parser` walk
 *    of all 24 files finds **every one of the 571 units at the same line with the
 *    same span — 0 disagreements**, so the numbers the baseline acts on are the
 *    parser's numbers, not the scanner's opinion;
 *  - the fixtures in this file, which pin the cases a brace counter gets wrong:
 *    braces in strings, template text, `${ }` expressions that contain strings,
 *    regex character classes, comments, `if/for/while/switch/catch` headers, and
 *    the `async` keyword sitting between `=` and the parameter list.
 *
 * The ratchet bites in both directions, like every other one here: a function
 * over the limit that is NOT listed in tests/baselines/js-code-length.txt fails;
 * a listed function that is gone, has come down to the limit, or whose number no
 * longer matches the measurement fails too, naming the line to fix.
 *
 * QUALITY-34 (2026-12-10) is the post-merge review of this gate, and it found the
 * claim above was **not what the code did**. The staleness check read
 * `fn.span < listed`, so a listed body could **grow** silently: `panel/js/app.js
 * ::renderTokenTable` was listed at 50 and measured 53 on `main` (PR #131 added
 * three comment lines inside the body) and CI was green. That is the failure class
 * a ratchet exists for, and it had been open since the row landed. The check is now
 * `fn.span !== listed`; the baseline carries the measured 53.
 *
 * The same review looked for shapes the scanner misreads, and each fix below is
 * measured against the shipped tree with the old and the new scanner side by side
 * (`mask_cmp` pattern): **no measurement of any shipped file moved**, while four
 * synthetic shapes changed behaviour — a comment inside a `${ }` interpolation used
 * to report a four-line body as **1 line** (the mask lost the body: the one failure
 * mode a length gate must not have, because it passes), a unit assigned through
 * `||=`/`??=`/`+=` had no name and was invisible, a member with two modifier
 * keywords (`static async get value()`) was invisible, and an uncloseable body now
 * fails loudly instead of measuring 1. The `/` ambiguity after `}` (division or
 * regex) was examined and left alone: 22 occurrences in shipped `panel/js`, every
 * one template text, and removing `}` from the value-start set changed no
 * measurement — a guess there would be churn, so the ambiguity stays a named limit.
 *
 * QUALITY-36 (2026-12-10) is the review of that review, and it fixed two claims this
 * header had made too generously.
 *
 *  - **A comparison is not an assignment.** The operator rule tested the *character*
 *    in front of the `=` against a class that contains `!`, so
 *    `a != function () {…}` named the unit `a`: the body measured right, the name
 *    pointed at nothing (measured on main @ `7201105e`: `a@2=3`). `<=`/`>=` were
 *    refused only by accident of the same guard, and `<<=`/`>>=` — assignments like
 *    every other compound operator — were unnamed. The rule is now a **whitelist** of
 *    the operators that hand a value to a target (`= += -= *= /= %= **= |= &= ^=
 *    <<= >>= ||= &&= ??=`) and nothing else, so an operator nobody has thought about
 *    stays invisible until someone adds it: the safe direction for a gate that
 *    reports debt. All 21 spellings are pinned by fixtures, red first for the three
 *    that were wrong.
 *  - **A class declaration is not a unit.** The rule is about functions, and a class
 *    body is not one. Its members are units (measured individually, fixture above),
 *    the file has its own ceiling (`FileCohesionRuleTest`), and a field initializer
 *    inside the class is not measured. Measured: a 31-line class body → **nothing
 *    measured**; @babel/parser finds 4 class declarations in shipped `panel/js`, the
 *    scanner names none and none is in the baseline. A decision, recorded here and
 *    pinned by a fixture, not an oversight.
 *
 * Hardening measured again, not asserted: old rule against new rule over all 24
 * shipped files — **571 named units, 135 over the limit, on both sides, drift 0**.
 *
 * Two numbers a review reported for this gate did **not** reproduce, and are recorded
 * as not-reproduced in QUALITY-36 rather than chased: 675 named units, and a
 * template-text `}` collapsing a six-line body to 1 line. Both trees printed 571 and
 * measured that body 6. The harness that printed the others applied its own naming
 * rule, not `measureFile`. Quote the figure the shipped gate prints, with the sha it
 * was printed on, or quote nothing.
 */

const fs = require("fs");
const path = require("path");

const REPO = path.join(__dirname, "..");
const PANEL_JS = path.join(REPO, "panel", "js");
const BASELINE = path.join(__dirname, "baselines", "js-code-length.txt");

const ID = "[A-Za-z_$][A-Za-z0-9_$]*";

/**
 * A copy of the source in which every character that is not code is a space:
 * comments, string and template text, regex bodies. Newlines survive, because the
 * measure counts lines. Braces that are data — `{}` inside a template literal,
 * `/\d{2}/` — would otherwise move the end of a body.
 */
function mask(src) {
	const out = src.split("");
	const n = src.length;
	const blank = (from, to) => {
		for (let k = Math.max(0, from); k < Math.min(to, n); k++) {
			if (out[k] !== "\n") out[k] = " ";
		}
	};
	const prevSignificant = (i) => {
		for (let k = i - 1; k >= 0; k--) {
			if (!/\s/.test(src[k])) return src[k];
		}
		return "";
	};
	const prevWord = (i) => {
		let k = i - 1;
		while (k >= 0 && /\s/.test(src[k])) k--;
		const end = k;
		while (k >= 0 && /[A-Za-z0-9_$]/.test(src[k])) k--;
		return src.slice(k + 1, end + 1);
	};
	/** The index of the `/` that closes a regex literal opened at `i`, or -1. */
	const closeRegex = (i) => {
		let j = i + 1;
		let inClass = false;
		while (j < n) {
			if (src[j] === "\\") {
				j += 2;
				continue;
			}
			if (src[j] === "[") inClass = true;
			else if (src[j] === "]") inClass = false;
			else if (src[j] === "/" && !inClass) return j;
			else if (src[j] === "\n") return -1;
			j++;
		}
		return -1;
	};
	/** A `//` or `/* … *\/` starting at `i`; returns the index after it. */
	const blankComment = (i) => {
		if (src[i + 1] === "/") {
			let j = i;
			while (j < n && src[j] !== "\n") j++;
			blank(i, j);
			return j;
		}
		let j = i + 2;
		while (j < n && !(src[j] === "*" && src[j + 1] === "/")) j++;
		blank(i, Math.min(j + 2, n));
		return Math.min(j + 2, n);
	};
	let i = 0;
	while (i < n) {
		const ch = src[i];
		if (ch === "/" && (src[i + 1] === "/" || src[i + 1] === "*")) {
			i = blankComment(i);
			continue;
		}
		if (ch === '"' || ch === "'") {
			let j = i + 1;
			while (j < n) {
				if (src[j] === "\\") {
					j += 2;
					continue;
				}
				if (src[j] === ch || src[j] === "\n") break;
				j++;
			}
			blank(i + 1, Math.min(j, n));
			i = Math.min(j + 1, n);
			continue;
		}
		if (ch === "`") {
			// template literal: its text is data, only `${ … }` is code
			let j = i + 1;
			while (j < n) {
				if (src[j] === "\\") {
					blank(j, j + 2);
					j += 2;
					continue;
				}
				if (src[j] === "`") break;
				if (src[j] === "$" && src[j + 1] === "{") {
					blank(j, j + 2);
					let k = j + 2;
					let depth = 1;
					while (k < n && depth > 0) {
						if (src[k] === "/" && (src[k + 1] === "/" || src[k + 1] === "*")) {
							// a comment inside an interpolation is not code: a `{` inside it
							// moves the interpolation's end, and with it the end of the body.
							// Measured before this was fixed: such a body measured 1 line.
							k = blankComment(k);
							continue;
						}
						if (src[k] === "{") depth++;
						else if (src[k] === "}") {
							depth--;
							if (depth === 0) break;
						} else if (src[k] === '"' || src[k] === "'" || src[k] === "`") {
							const quote = src[k];
							let m = k + 1;
							while (m < n) {
								if (src[m] === "\\") {
									m += 2;
									continue;
								}
								if (src[m] === quote) break;
								m++;
							}
							blank(k + 1, Math.min(m, n));
							k = m + 1;
							continue;
						}
						k++;
					}
					blank(k, k + 1);
					j = k + 1;
					continue;
				}
				if (src[j] !== "\n") out[j] = " ";
				j++;
			}
			blank(i, i + 1);
			if (j < n) blank(j, j + 1);
			i = Math.min(j + 1, n);
			continue;
		}
		if (ch === "/") {
			// a `/` opens a regex literal only where a value may start. A `/` right
			// after `}` is the ambiguous case (division or regex — only a parser knows
			// which). Measured 2026-12-10: 22 occurrences of `}` then `/` in shipped
			// panel/js, every one of them template text, and dropping `}` from this
			// set changed no measurement in the tree — so the heuristic stays, and the
			// ambiguity is named as a limit of the gate in the row, not fixed by guess.
			const before = prevSignificant(i);
			const word = prevWord(i);
			const canStartValue =
				before === "" ||
				"(,=[!&|?:;{}+-*/%<>~^".includes(before) ||
				[
					"return", "typeof", "instanceof", "in", "of", "new", "void",
					"do", "else", "case", "yield", "await", "throw",
				].includes(word);
			if (canStartValue) {
				const end = closeRegex(i);
				if (end !== -1) {
					blank(i + 1, end);
					i = end + 1;
					continue;
				}
			}
		}
		i++;
	}
	return out.join("");
}

/** Statement keywords: `if (…) {` is a branch, not a function body. */
const CONTROL = new Set([
	"if", "for", "while", "switch", "catch", "do", "else", "try", "finally",
	"return", "function", "typeof", "await", "yield", "new", "void", "in", "of",
	"case", "throw", "class",
]);
// `delete` is deliberately absent: it is a legal member name, and
// panel/js/api.js:106 has one (`async delete(endpoint, data = {}) {`); a keyword
// use can never be followed by a block body, so the body test settles it.

function lineIndex(text) {
	const starts = [0];
	for (let k = 0; k < text.length; k++) {
		if (text[k] === "\n") starts.push(k + 1);
	}
	return starts;
}

function lineOf(starts, index) {
	let lo = 0;
	let hi = starts.length - 1;
	while (lo < hi) {
		const mid = (lo + hi + 1) >> 1;
		if (starts[mid] <= index) lo = mid;
		else hi = mid - 1;
	}
	return lo + 1;
}

function matching(text, open, closeCh) {
	const openCh = text[open];
	let depth = 0;
	for (let k = open; k < text.length; k++) {
		if (text[k] === openCh) depth++;
		else if (text[k] === closeCh) {
			depth--;
			if (depth === 0) return k;
		}
	}
	return -1;
}

function matchingBack(text, close) {
	const closeCh = text[close];
	const openCh = closeCh === ")" ? "(" : "{";
	let depth = 0;
	for (let k = close; k >= 0; k--) {
		if (text[k] === closeCh) depth++;
		else if (text[k] === openCh) {
			depth--;
			if (depth === 0) return k;
		}
	}
	return -1;
}

function nextSignificant(text, from) {
	for (let k = from; k < text.length; k++) {
		if (!/\s/.test(text[k])) return k;
	}
	return -1;
}

function prevSignificant(text, from) {
	for (let k = from; k >= 0; k--) {
		if (!/\s/.test(text[k])) return k;
	}
	return -1;
}

/**
 * The name a function starting at `start` is known by: the target of an
 * assignment (`const f = …`, `window.f = …`, `this.f = …`) or the key of an
 * object property (`f: …`). `async` between the target and the function belongs
 * to the function. Anything else — a callback inside a call — has no name.
 */
function nameFromTarget(text, start) {
	let k = prevSignificant(text, start - 1);
	if (k >= 0 && /[A-Za-z0-9_$]/.test(text[k])) {
		const wordEnd = k;
		while (k >= 0 && /[A-Za-z0-9_$]/.test(text[k])) k--;
		if (text.slice(k + 1, wordEnd + 1) !== "async") return null;
		k = prevSignificant(text, k);
	}
	if (k < 0) return null;
	if (text[k] === ":") {
		const keyEnd = prevSignificant(text, k - 1);
		if (keyEnd < 0 || !/[A-Za-z0-9_$]/.test(text[keyEnd])) return null;
		let fromKey = keyEnd;
		while (fromKey >= 0 && /[A-Za-z0-9_$]/.test(text[fromKey])) fromKey--;
		const name = text.slice(fromKey + 1, keyEnd + 1);
		if (CONTROL.has(name)) return null;
		const beforeKey = prevSignificant(text, fromKey);
		if (beforeKey < 0 || !"{,".includes(text[beforeKey])) return null;
		return name;
	}
	if (text[k] !== "=" || text[k - 1] === "=" || text[k + 1] === "=") return null;
	// The operator in front of the `=` must be an assignment: it hands a value to the
	// target, which is what makes the target the unit. A comparison hands nothing to
	// anyone, so `a != function () {…}` names nobody — QUALITY-36, measured on main @
	// `7201105e`: the character test below's predecessor matched `!` and produced the
	// unit `a@2=3`, a name pointing at nothing while the body measured right.
	//
	// Whitelisted rather than blacklisted, so the set *is* the rule instead of a list
	// of exceptions: an operator nobody has thought about stays invisible here until
	// someone adds it, which is the safe direction for a gate that reports debt.
	// (`<<=`/`>>=` were the measured inconsistency: assignments like every other
	// compound operator, yet unnamed.)
	const ASSIGNMENT = new Set([
		"=", "+=", "-=", "*=", "/=", "%=", "**=", "|=", "&=", "^=",
		"<<=", ">>=", "||=", "&&=", "??=",
	]);
	const OP = /[+\-*/%&|^?<>=!]/;
	const prev = k >= 1 && OP.test(text[k - 1]) ? text[k - 1] : "";
	const prev2 = k >= 2 && OP.test(text[k - 2]) ? text[k - 2] : "";
	if (!ASSIGNMENT.has(prev2 + prev + "=")) return null;
	k -= prev === "" ? 0 : prev2 === prev ? 2 : 1;
	const end = prevSignificant(text, k - 1);
	if (end < 0 || !/[A-Za-z0-9_$]/.test(text[end])) return null;
	let from = end;
	while (from >= 0 && /[A-Za-z0-9_$]/.test(text[from])) from--;
	const name = text.slice(from + 1, end + 1);
	return name === "" || /^[0-9]/.test(name) ? null : name;
}

/** Every named function of one masked source, with its body span. */
function functionsIn(relPath, text, starts) {
	const found = [];
	const push = (name, brace) => {
		const start = lineOf(starts, brace);
		const end = matching(text, brace, "}");
		if (end === -1) {
			// The old behaviour measured lineOf(-1) = 1: a body the mask lost became
			// a one-line function, which is the one failure mode a length gate must
			// not have — it passes. Fail loudly instead, and say what to fix.
			throw new Error(
				`${relPath}: the body of "${name}" opened at line ${start} has no closing brace in the ` +
				"masked source — the scanner lost the body and would have measured it as 1 line. " +
				"Fix the mask or pin the case in a fixture; do not paper over it with a baseline entry."
			);
		}
		found.push({ file: relPath, name, line: start, span: lineOf(starts, end) - start + 1 });
	};

	// 1. `function name(…) { }` and `name = function (…) { }`
	for (const m of text.matchAll(new RegExp(`\\bfunction\\s*\\*?\\s*(${ID})?\\s*\\(`, "g"))) {
		const openParen = m.index + m[0].length - 1;
		const closeParen = matching(text, openParen, ")");
		if (closeParen === -1) continue;
		const brace = nextSignificant(text, closeParen + 1);
		if (brace === -1 || text[brace] !== "{") continue;
		const name = m[1] || nameFromTarget(text, m.index);
		if (!name) continue;
		push(name, brace);
	}

	// 2. `(…) => { }` reached through a name
	for (const m of text.matchAll(/=>/g)) {
		const brace = nextSignificant(text, m.index + 2);
		if (brace === -1 || text[brace] !== "{") continue;
		const before = prevSignificant(text, m.index - 1);
		let start;
		if (text[before] === ")") {
			start = matchingBack(text, before);
			if (start < 0) continue;
		} else if (/[A-Za-z0-9_$]/.test(text[before] || "")) {
			let k = before;
			while (k >= 0 && /[A-Za-z0-9_$]/.test(text[k])) k--;
			start = k + 1;
		} else {
			continue;
		}
		const name = nameFromTarget(text, start);
		if (!name) continue;
		push(name, brace);
	}

	// 3. class and object-literal members: `name(…) { }` at member position. Any
	// number of modifier keywords may sit in front of the name — `static async get
	// value() {` was invisible to a single-keyword pattern.
	for (const m of text.matchAll(new RegExp(`(?:^|[{};,])[ \\t\\n]*(?:(?:async|static|get|set)[ \\t]+)*(?:\\*[ \\t]*)?(${ID})[ \\t]*\\(`, "gm"))) {
		const name = m[1];
		if (CONTROL.has(name)) continue;
		const openParen = m.index + m[0].length - 1;
		const closeParen = matching(text, openParen, ")");
		if (closeParen === -1) continue;
		const brace = nextSignificant(text, closeParen + 1);
		if (brace === -1 || text[brace] !== "{") continue;
		push(name, brace);
	}

	return found.sort((a, b) => a.line - b.line);
}

/** One file, keyed `<path>::<name>`; a repeated name gets `#2`, `#3`, … */
function measureFile(relPath, src) {
	const text = mask(src);
	const keyed = new Map();
	for (const fn of functionsIn(relPath, text, lineIndex(text))) {
		let key = `${relPath}::${fn.name}`;
		let i = 2;
		while (keyed.has(key)) key = `${relPath}::${fn.name}#${i++}`;
		keyed.set(key, fn);
	}
	return keyed;
}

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

function measurePanelJs() {
	const all = new Map();
	for (const file of panelJsFiles(PANEL_JS).sort()) {
		const rel = path.relative(REPO, file);
		for (const [key, fn] of measureFile(rel, fs.readFileSync(file, "utf8"))) {
			all.set(key, fn);
		}
	}
	return all;
}

/** The limit as the rule document states it, not as a constant duplicated here. */
function ruleLimit() {
	const agents = fs.readFileSync(path.join(REPO, "AGENTS.md"), "utf8");
	const m = /[Mm]ax\.?\s+(\d+)\s+lines per function/.exec(agents);
	if (!m) {
		throw new Error(
			"AGENTS.md no longer states the JS limit as \"Max N lines per function\" — " +
				"update this test to read wherever the rule now lives."
		);
	}
	return Number(m[1]);
}

function baseline() {
	if (!fs.existsSync(BASELINE)) {
		throw new Error("the ratchet needs its baseline file: " + path.relative(REPO, BASELINE));
	}
	const entries = new Map();
	for (const raw of fs.readFileSync(BASELINE, "utf8").split(/\r?\n/)) {
		const line = raw.trim();
		if (line === "" || line.startsWith("#")) continue;
		const m = /^(.+::[A-Za-z0-9_$]+(?:#\d+)?)\s+(\d+)$/.exec(line);
		if (!m) throw new Error(`unparsable baseline line in ${path.relative(REPO, BASELINE)}: "${line}"`);
		entries.set(m[1], Number(m[2]));
	}
	return entries;
}

/** "<name>@<body line>=<span>" for a source string — how the fixtures assert. */
function measured(src) {
	return [...measureFile("fixture.js", src).values()].map(
		(fn) => `${fn.name}@${fn.line}=${fn.span}`
	);
}

describe("the JS function-length rule", () => {
	it("reads its limit from the rule document", () => {
		expect(ruleLimit()).toBe(30);
	});

	it("names the callback exception in the rule documents (QUALITY-65)", () => {
		// Option 2 of the row: the hole stays open and must stay named —
		// every document stating this limit states the exception too, in
		// this exact phrase, so the hole cannot silently become invisible
		// again. The PHP gate pins the same phrase for its documents.
		for (const doc of ["AGENTS.md", ".agents/rules/javascript.md"]) {
			expect(fs.readFileSync(path.join(REPO, doc), "utf8")).toContain(
				"anonymous callbacks are not measured"
			);
		}
	});

	it("counts the body span, comments and signature excluded", () => {
		// 4 body lines (18-21) plus both brace lines = 5
		expect(measured("/**\n * doc\n */\nfunction f(a) {\n\treturn a;\n}\n")).toEqual(["f@4=3"]);
	});

	it("is not moved by braces that are data", () => {
		const src = [
			"function f(x) {", //            1
			'\tconst s = " } { }";', //      2
			"\tconst t = ` } { ${x} }`;", // 3
			"\tconst u = `a ${`b {`} c`;", // 4  nested template inside an interpolation
			"\tconst r = /\\d{2}[}]x/;", //  5  regex with a brace and a class
			"\t// } {", //                   6
			"\t/* } { */", //                7
			"\treturn s + t + u + r;", //    8
			"}", //                          9
		].join("\n");
		expect(measured(src)).toEqual(["f@1=9"]);
	});

	it("does not lose a body through a comment inside an interpolation", () => {
		// The hole this row found: the interpolation scan masked quotes but not
		// comments, so the `{` in a comment there moved the interpolation's end —
		// and the body's end with it. Measured on the old scanner: **f@1=1**, a
		// four-line function reported as one line, i.e. a body that disappears
		// from a length gate. (The nested-template case on the line below was
		// already measured correctly; it is pinned so a future mask change cannot
		// regress it.)
		const src = [
			"function f(x) {", //                          1
			"\tconst t = `a ${ /* { */ x} b`;", //         2
			"\tconst u = `n ${x.replace(/\\d{2}/, \"\")}`;", // 3
			"\treturn t + u;", //                          4
			"}", //                                        5
		].join("\n");
		expect(measured(src)).toEqual(["f@1=5"]);
	});

	it("names a unit assigned through a compound operator", () => {
		// `panel.save ||= function …` names the unit `save`. The old scanner read
		// the target as the operator character and returned no name, so the unit
		// was invisible to the gate: measured on the old scanner, nothing at all.
		const src = [
			"const panel = {};", //           1
			"panel.save ||= function () {", // 2
			"\treturn 1;", //                 3
			"};", //                          4
			"store.onDone ??= () => {", //    5
			"\treturn 2;", //                 6
			"};", //                          7
		].join("\n");
		expect(measured(src)).toEqual(["save@2=3", "onDone@5=3"]);
	});

	it("does not read a comparison as an assignment", () => {
		// QUALITY-34 taught the gate to look at the operator in front of the `=`;
		// it did that by testing a *character* against a class that contains `!`, so
		// `a != function () {…}` named the unit `a` (measured on main @ 7201105e:
		// `a@2=3` — the body measured right, the name invented). A comparison hands
		// nothing to the target, so it cannot name one. `a /= function …` is an
		// assignment and stays named, which is what QUALITY-34's fixture asks for.
		const src = [
			"const a = 0;", //            1
			"if (a != function () {", // 2  a comparison: no unit
			"\treturn 1;", //           3
			"});", //                   4
			"a /= function () {", //    5  an assignment: named
			"\treturn 2;", //           6
			"};", //                    7
			"let b = 1;", //            8
			"if (b <= function () {", // 9  a comparison: no unit
			"\treturn 3;", //          10
			"});", //                  11
		].join("\n");
		expect(measured(src)).toEqual(["a@5=3"]);
	});

	it("names a unit handed a function by every assignment operator", () => {
		// The set is a whitelist on purpose: an operator is a unit assignment or it
		// is not, and a new operator stays invisible until someone adds it to the
		// set in nameFromTarget(). Measured before the fix on main @ 7201105e:
		// `!=` was named (defect), `<<=`/`>>=` were not (inconsistent with the
		// other bitwise/compound operators), everything else behaved.
		const ops = [
			"=", "+=", "-=", "*=", "/=", "%=", "**=", "|=", "&=", "^=",
			"<<=", ">>=", "||=", "&&=", "??=",
		];
		const rows = ops.map((op) => ({
			op,
			measured: measured(["let v = 0;", `v ${op} function () {`, "\treturn 1;", "};"].join("\n")),
		}));
		expect(rows).toEqual(ops.map((op) => ({ op, measured: ["v@2=3"] })));
	});

	it("does not name a comparison for any of its spellings", () => {
		const ops = ["==", "===", "!=", "!==", "<=", ">="];
		const rows = ops.map((op) => ({
			op,
			measured: measured(["let v = 0;", `if (v ${op} function () {`, "\treturn 1;", "});"].join("\n")),
		}));
		expect(rows).toEqual(ops.map((op) => ({ op, measured: [] })));
	});

	it("measures a class's members and not the class as a unit", () => {
		// The rule is "Max 30 lines per function" (AGENTS.md), and a class body is
		// not a function. Its members are units (the case above), the file has its
		// own ceiling (`tests/core/FileCohesionRuleTest.php`), and a field
		// initializer inside the class is not measured — recorded as a decision here
		// because the review of QUALITY-34 raised it: measured on main @ 7201105e, a
		// 31-line class body measures as nothing, and @babel/parser finds 4 class
		// declarations in shipped panel/js that the scanner does not name.
		const src = [
			"class TokenTable {", //           1
			"\trender() {", //                2
			"\t\treturn 1;", //               3
			"\t}", //                         4
			"}", //                           5
		].join("\n");
		expect(measured(src)).toEqual(["render@2=3"]);
	});

	it("numbers two units of one name in one file apart", () => {
		// The `#N` suffix is how a repeated name stays navigable instead of
		// overwriting its twin in the keyed map — and how a phantom entry (a
		// comparison naming a unit, QUALITY-36) shows up as a *stale* baseline entry
		// rather than as a vanishing one.
		const src = [
			"function dup() {", //        1
			"\treturn 1;", //            2
			"}", //                      3
			"window.dup = () => {", //   4
			"\treturn 2;", //            5
			"};", //                     6
		].join("\n");
		expect([...measureFile("fixture.js", src).keys()]).toEqual([
			"fixture.js::dup",
			"fixture.js::dup#2",
		]);
	});

	it("names a member carrying more than one modifier keyword", () => {
		// `static async get value()` — the member pattern allowed ONE keyword, so
		// this unit was invisible (measured on the old scanner: nothing at all).
		const src = [
			"class S {", //                    1
			"\tstatic async get value() {", // 2
			"\t\treturn 1;", //               3
			"\t}", //                         4
			"\tset name(v) {", //             5
			"\t\tthis.v = v;", //             6
			"\t}", //                         7
			"}", //                           8
		].join("\n");
		expect(measured(src)).toEqual(["value@2=3", "name@5=3"]);
	});

	it("refuses to measure a body whose end the mask lost", () => {
		// A body that cannot be closed used to measure lineOf(-1) = 1 — the one
		// failure mode a length gate must not have, because it passes. Now it
		// fails, and says which scanner part to fix.
		expect(() => measured("function broken() {\n\tif (x) {\n")).toThrow(
			/no closing brace in the masked source/
		);
	});

	it("names the units a person navigates to, and skips callbacks", () => {
		const src = [
			"function decl(a) { return a; }", //                    1
			"const arrow = (a) => {", //                            2
			"\treturn a;", //                                      3
			"};", //                                               4
			"window.assigned = async function (a) {", //           5
			"\treturn a;", //                                      6
			"};", //                                               7
			"const store = {", //                                  8
			"\tmethod() {", //                                     9
			"\t\treturn 1;", //                                   10
			"\t},", //                                            11
			"\tonDone: () => {", //                               12
			"\t\treturn 2;", //                                   13
			"\t},", //                                            14
			"};", //                                              15
			"class S {", //                                       16
			"\tasync load() {", //                                17
			"\t\treturn 3;", //                                   18
			"\t}", //                                             19
			"\tdelete(id) {", //                                  20
			"\t\treturn 4;", //                                   21
			"\t}", //                                             22
			"}", //                                               23
			"items.forEach((x) => {", //                           24
			"\tdoThing(x);", //                                   25
			"});", //                                             26
		].join("\n");
		expect(measured(src)).toEqual([
			"decl@1=1",
			"arrow@2=3",
			"assigned@5=3",
			"method@9=3",
			"onDone@12=3",
			"load@17=3",
			"delete@20=3",
		]);
	});

	it("refuses to read a statement header as a function", () => {
		const src = [
			"function run(a) {", //  1
			"\ttry {", //             2
			"\t\tif (a) {", //        3
			"\t\t\tfor (let i = 0; i < a; i++) {", // 4
			"\t\t\t\twhile (a) {", // 5
			"\t\t\t\t\tswitch (a) {", // 6
			"\t\t\t\t\t\tcase 1:", //  7
			"\t\t\t\t\t\t\tbreak;", // 8
			"\t\t\t\t\t}", //         9
			"\t\t\t\t}", //           10
			"\t\t\t}", //             11
			"\t\t}", //               12
			"\t} catch (e) {", //     13
			"\t\tthrow e;", //        14
			"\t}", //                 15
			"}", //                   16
		].join("\n");
		expect(measured(src)).toEqual(["run@1=16"]);
	});

	it("measures the boundary the rule states: 30 is inside, 31 is not", () => {
		const body = (lines) =>
			[
				"function f() {",
				...Array.from({ length: lines }, (_x, i) => `\tconst v${i} = ${i};`),
				"}",
			].join("\n");
		expect(measured(body(28))[0].split("=")[1]).toBe("30");
		expect(measured(body(29))[0].split("=")[1]).toBe("31");
	});
});

describe("the ratchet", () => {
	it("has a non-empty baseline — an empty list would pass vacuously", () => {
		expect(baseline().size).toBeGreaterThan(0);
	});

	it("refuses a named function over the limit that is not listed", () => {
		const limit = ruleLimit();
		const listed = baseline();
		const unlisted = [];
		for (const [key, fn] of measurePanelJs()) {
			if (fn.span > limit && !listed.has(key)) {
				unlisted.push(`${key} — ${fn.span} lines (limit ${limit})`);
			}
		}
		expect(unlisted).toEqual([]);
	});

	it("refuses a baseline entry that no longer matches the measurement", () => {
		const limit = ruleLimit();
		const measuredNow = measurePanelJs();
		const stale = [];
		for (const [key, listed] of baseline()) {
			const fn = measuredNow.get(key);
			if (!fn) {
				stale.push(`${key} — no longer exists; delete its line in tests/baselines/js-code-length.txt`);
			} else if (fn.span <= limit) {
				stale.push(`${key} — now ${fn.span} lines, inside the limit; delete its line in tests/baselines/js-code-length.txt`);
			} else if (fn.span !== listed) {
				stale.push(`${key} — measured ${fn.span}, listed ${listed}; correct the number in tests/baselines/js-code-length.txt`);
			}
		}
		expect(stale).toEqual([]);
	});
});
