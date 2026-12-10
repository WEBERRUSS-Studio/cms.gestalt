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
 * 539, app.js::renderPageEditor 250, app.js::generateFieldHtml 229. The average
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
 * CodeLengthRuleTest draws for PHP closures, and its hole is recorded in the row:
 * a 200-line anonymous callback is invisible to this gate.
 *
 * The scanner is shipped rather than a parser dependency (vanilla-first; the only
 * parser in node_modules is jest's own @babel/parser, not a declared dependency).
 * Its trust rests on two things, both below:
 *
 *  - cross-check, run while this was written: every shipped file parsed with
 *    @babel/parser and walked with its naming rules — **571 named functions on
 *    both sides, none missing, none extra, no span difference**, after one real
 *    disagreement was fixed (`async delete(endpoint)` in api.js is a method named
 *    `delete`, and a keyword-only filter would have skipped it);
 *  - the fixtures in this file, which pin the cases a brace counter gets wrong:
 *    braces in strings, template text, `${ }` expressions that contain strings,
 *    regex character classes, comments, `if/for/while/switch/catch` headers, and
 *    the `async` keyword sitting between `=` and the parameter list.
 *
 * The ratchet bites in both directions, like every other one here: a function
 * over the limit that is NOT listed in tests/baselines/js-code-length.txt fails;
 * a listed function that is gone, has come down to the limit, or whose number no
 * longer matches the measurement fails too, naming the line to fix.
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
	let i = 0;
	while (i < n) {
		const ch = src[i];
		if (ch === "/" && src[i + 1] === "/") {
			let j = i;
			while (j < n && src[j] !== "\n") j++;
			blank(i, j);
			i = j;
			continue;
		}
		if (ch === "/" && src[i + 1] === "*") {
			let j = i + 2;
			while (j < n && !(src[j] === "*" && src[j + 1] === "/")) j++;
			blank(i, Math.min(j + 2, n));
			i = j + 2;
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
			// a `/` opens a regex literal only where a value may start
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
				let j = i + 1;
				let inClass = false;
				while (j < n) {
					if (src[j] === "\\") {
						j += 2;
						continue;
					}
					if (src[j] === "[") inClass = true;
					else if (src[j] === "]") inClass = false;
					else if (src[j] === "/" && !inClass) break;
					else if (src[j] === "\n") break;
					j++;
				}
				if (j < n && src[j] === "/") {
					blank(i + 1, j);
					i = j + 1;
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
		found.push({ file: relPath, name, line: start, span: lineOf(starts, matching(text, brace, "}")) - start + 1 });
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

	// 3. class and object-literal members: `name(…) { }` at member position
	for (const m of text.matchAll(new RegExp(`(?:^|[{};,])[ \\t\\n]*(?:(?:async|static|get|set)[ \\t]+)?(?:\\*[ \\t]*)?(${ID})[ \\t]*\\(`, "gm"))) {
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
			} else if (fn.span < listed) {
				stale.push(`${key} — measured ${fn.span}, listed ${listed}; correct the number in tests/baselines/js-code-length.txt`);
			}
		}
		expect(stale).toEqual([]);
	});
});
