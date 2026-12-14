/**
 * QUALITY-29 — an API token name must survive the data-params attribute round trip.
 *
 * The token table builds its rows by string concatenation and hands them to
 * `innerHTML`. The rotate/revoke buttons carry the token id AND the token name
 * in a single-quoted `data-params` attribute, and until this row the name went
 * in through `JSON.stringify()` with no HTML escaping at all
 * (panel/js/app.js:3910, :3913). A name containing `'` therefore closed the
 * attribute in the parser and everything after it became attacker-chosen
 * markup on a button inside the admin panel. Server-side, the name was only
 * `strip_tags()` + truncate (api/tokens/create.php:50, Sanitizer::string) and
 * `ApiTokenManager::assertValidName()` checked length only — so the shape
 * reached storage and came back unchanged.
 *
 * The house idiom already exists twice in the same file — `escapeHtml(JSON.stringify(…))`
 * at app.js:4867 and :4353, and `btn.dataset.params = JSON.stringify(…)` in
 * blockEditor.js:249 / blockPicker.js:36, which never reaches the HTML parser at
 * all. This spec pins the idiom where it was missing and refuses its loss.
 *
 * Two legs:
 *   1. Behaviour — `renderTokenTable` is extracted from the file that ships
 *      it (GODFILE-22 stage 1, issue #130: the API Token Actions region —
 *      with `escapeHtml`, still in app.js — moved verbatim to
 *      components/userTokenActions.js; the component is a classic-script
 *      IIFE and cannot be imported, see tests/README.md) and run against a
 *      real jsdom tree. The attribute must parse back into the exact JSON
 *      object, hostile name included. Unescaped, the value is cut at the
 *      first `'` and this fails.
 *   2. Tripwire — no shipped panel file may interpolate a bare
 *      `JSON.stringify(…)` into a quoted `data-params` attribute. The scan is
 *      proven to see the shape it forbids, so a clean run means something.
 */

const fs = require("fs");
const path = require("path");

const PANEL_DIR = path.join(__dirname, "..", "panel", "js");
const APP_PATH = path.join(PANEL_DIR, "app.js");
const source = fs.readFileSync(APP_PATH, "utf8");
// GODFILE-22 stage 1 (issue #130): renderTokenTable ships in the component
// now — the extraction track follows the code, the gate keeps its meaning.
const COMPONENT_PATH = path.join(PANEL_DIR, "components", "userTokenActions.js");
const componentSource = fs.readFileSync(COMPONENT_PATH, "utf8");

/**
 * Brace-match one declaration out of a classic-script IIFE.
 * `start` is the exact declaration text, e.g. "window.renderTokenTable = () => {".
 */
function extractBlock(start, from = source, label = "panel/js/app.js") {
	const at = from.indexOf(start);
	if (at === -1) {
		throw new Error(`${start} is missing from ${label}`);
	}
	let depth = 0;
	let started = false;
	for (let i = at; i < from.length; i++) {
		const ch = from[i];
		if (ch === "{") {
			depth++;
			started = true;
		} else if (ch === "}") {
			depth--;
			if (started && depth === 0) {
				return from.slice(at, i + 1);
			}
		}
	}
	throw new Error(`${start} braces never balanced`);
}

// GODFILE-22 stage 1 (issue #130): escapeHtml moved with the Utilities region
// to components/utilities.js — the extraction track follows the code.
const UTILITIES_PATH = path.join(PANEL_DIR, "components", "utilities.js");
const utilitiesSource = fs.readFileSync(UTILITIES_PATH, "utf8");

// escapeHtml exactly as utilities.js ships it — the spec must not invent its own escaper.
const escapeHtml = new Function(
	"document",
	"return " +
		extractBlock(
			"function escapeHtml(str) {",
			utilitiesSource,
			"panel/js/components/utilities.js",
		)
)(document);

function makeNode() {
	return { style: {}, textContent: "", innerHTML: "", querySelector: () => null };
}

/**
 * Run app.js's renderTokenTable against a stub document and hand back what it
 * wrote into the tbody. tests/setup.js mocks document.getElementById to null
 * for every spec, so the panel specs never rely on a live DOM — the markup is
 * asserted as the string the renderer produced, which is exactly the string the
 * browser will hand to its HTML parser.
 */
function renderRowHtml(tokens) {
	const nodes = {
		"api-token-list": makeNode(),
		"token-tbody": makeNode(),
		"token-empty": makeNode(),
		"token-list-header": makeNode(),
	};
	const body = extractBlock(
		"window.renderTokenTable = () => {",
		componentSource,
		"panel/js/components/userTokenActions.js",
	).replace(/^window\.renderTokenTable\s*=\s*/, "");
	const renderTokenTable = new Function(
		"store",
		"i18n",
		"escapeHtml",
		"document",
		"return " + body
	)(
		{ state: { apiTokens: tokens } },
		{ t: (key, vars) => key + (vars && vars.count !== undefined ? ":" + vars.count : "") },
		escapeHtml,
		{ getElementById: (id) => nodes[id] || null }
	);
	renderTokenTable();
	return nodes["token-tbody"].innerHTML;
}

// What an HTML parser reads back out of a single-quoted attribute: entities are
// decoded, and an undecoded `'` in the source would have ENDED the attribute there.
function decodeAttribute(raw) {
	return raw
		.replace(/&#39;/g, "'")
		.replace(/&quot;/g, '"')
		.replace(/&lt;/g, "<")
		.replace(/&gt;/g, ">")
		.replace(/&amp;/g, "&");
}

function tokenWith(name) {
	return {
		id: "tok_675f0a4b1c2d3",
		name,
		permissions: ["entry.read"],
		user_id: "admin",
		created_at: 1_700_000_000,
		expires_at: 0,
	};
}

beforeEach(() => {
	document.body.innerHTML = "";
});

describe("QUALITY-29: the token name survives the data-params attribute", () => {
	const HOSTILE = "ci'deploy\"x <img>";

	function attributeValues(html) {
		const matches = html.match(/data-params='([^']*)'/g) || [];
		return matches.map((m) => m.slice("data-params='".length, -1));
	}

	test("rotate and revoke carry the whole name back out of the attribute", () => {
		const values = attributeValues(renderRowHtml([tokenWith(HOSTILE)]));
		expect(values.length).toBe(2);
		for (const value of values) {
			// Unescaped, the parser stops at the apostrophe and the read-back
			// value is the truncated `{"raw":"tok_…","name":"ci`.
			expect(JSON.parse(decodeAttribute(value))).toEqual({
				raw: "tok_675f0a4b1c2d3",
				name: HOSTILE,
				owner: "admin",
			});
		}
	});

	test("the injected tag never reaches the parser as a tag", () => {
		const html = renderRowHtml([tokenWith(HOSTILE)]);
		expect(html).not.toContain("<img");
		// The name is display text, escaped by the file's own escapeHtml().
		expect(html).toContain("<strong>" + escapeHtml(HOSTILE) + "</strong>");
	});

	test("an ordinary name still round-trips (the fix is not a name ban)", () => {
		const values = attributeValues(renderRowHtml([tokenWith("ci-deploy")]));
		expect(JSON.parse(decodeAttribute(values[0]))).toEqual({
			raw: "tok_675f0a4b1c2d3",
			name: "ci-deploy",
			owner: "admin",
		});
	});
});

describe("QUALITY-29 + QUALITY-35: no shipped panel file builds a data-params attribute from unescaped JSON", () => {
	// The forbidden shape: a `data-params` attribute whose value carries JSON that
	// did not go through the escaper. Measured holes in the single regex this used
	// to be — `/data-params=(?:"|')\$\{(?!escapeHtml\()[^}]*JSON\.stringify\(/`:
	//
	//   data-params='${escapeHtml(JSON.stringify(x))}'        not flagged   correct
	//   data-params='${window.escapeHtml(JSON.stringify(x))}' FLAGGED       false red
	//   data-params='p${JSON.stringify(v)}'                   not flagged   false clean
	//   data-params='{"a":1}${JSON.stringify(v)}'             not flagged   false clean
	//   data-params="' + JSON.stringify(v) + "'"              not flagged   false clean
	//
	// The old pattern required the interpolation to start immediately after the
	// opening quote and knew exactly one spelling of the escape. A guard whose
	// false-clean cases are the shapes nobody has written yet reports the present
	// and protects nothing (QUALITY-35).
	const ESCAPED = /^\s*(?:window\.)?escapeHtml\s*\(/;

	/** Every way one `data-params=` occurrence on this line builds its value unsafely. */
	function violations(line) {
		const found = [];
		const open = /data-params\s*=\s*(["'`])/g;
		let m;
		while ((m = open.exec(line)) !== null) {
			const quote = m[1];
			let end = m.index + m[0].length;
			while (end < line.length) {
				if (line[end] === "\\") {
					end += 2;
					continue;
				}
				if (line[end] === quote) break;
				end++;
			}
			const value = line.slice(m.index + m[0].length, end);

			// Raw JSON must live inside an interpolation that escapes it — wherever
			// that interpolation sits in the value, and however the value is built.
			for (const jm of value.matchAll(/JSON\.stringify\s*\(/g)) {
				const last = value.slice(0, jm.index).lastIndexOf("${");
				if (last === -1 || !ESCAPED.test(value.slice(last + 2))) {
					found.push(`JSON.stringify not inside an escaped interpolation: ${value.slice(0, 60)}`);
				}
			}

			// The concatenation form: `data-params="' + JSON.stringify(v) + '"'`.
			if (/\s*\+\s*JSON\.stringify\s*\(/.test(line.slice(end + 1, end + 48))) {
				found.push("JSON concatenated into the attribute");
			}
		}
		return found;
	}

	function jsFiles(dir) {
		let out = [];
		for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
			const full = path.join(dir, entry.name);
			if (entry.isDirectory()) {
				out = out.concat(jsFiles(full));
			} else if (entry.name.endsWith(".js")) {
				out.push(full);
			}
		}
		return out;
	}

	test("the scan sees the shape it forbids (non-vacuity)", () => {
		// \${ keeps the interpolation literal — the test file must not evaluate it.
		const planted = `data-params='\${JSON.stringify({ raw: t.id, name: t.name })}'`;
		expect(violations(planted)).not.toEqual([]);
		// and it accepts the house idiom
		const allowed = `data-params='\${escapeHtml(JSON.stringify({ name: "news" }))}'`;
		expect(violations(allowed)).toEqual([]);
	});

	test("the five shapes the old pattern got wrong are now right", () => {
		const probes = [
			[`data-params='\${escapeHtml(JSON.stringify({ name }))}'`, "the house idiom", false],
			[`data-params='\${window.escapeHtml(JSON.stringify({ name }))}'`, "the same escape behind a namespace", false],
			[`data-params='p\${JSON.stringify(v)}'`, "text before the interpolation", true],
			[`data-params='{"a":1}\${JSON.stringify(v)}'`, "JSON of its own before the interpolation", true],
			[`html += 'data-params="' + JSON.stringify(v) + '"'`, "string concatenation", true],
		];
		const rows = probes.map(([source, label]) => ({ label, flagged: violations(source).length > 0 }));
		expect(rows).toEqual([
			{ label: "the house idiom", flagged: false },
			{ label: "the same escape behind a namespace", flagged: false },
			{ label: "text before the interpolation", flagged: true },
			{ label: "JSON of its own before the interpolation", flagged: true },
			{ label: "string concatenation", flagged: true },
		]);
	});

	test("a plain interpolation without JSON is not this row's business", () => {
		// The scan is about JSON reaching an attribute unescaped. A numeric or
		// already-escaped interpolation into data-params is a different question and
		// must not turn this gate into a wall of false reds (measured: shipped
		// panel/js carries ~100 such attributes, e.g. app.js:424 '{"raw":"${currentPage - 1}"}').
		expect(violations(`data-params='{"raw":"\${currentPage - 1}"}'`)).toEqual([]);
		expect(violations(`data-params='{"index":\${index}}'`)).toEqual([]);
	});

	test("no shipped file carries it", () => {
		const offenders = [];
		for (const file of jsFiles(PANEL_DIR)) {
			const lines = fs.readFileSync(file, "utf8").split("\n");
			lines.forEach((line, index) => {
				const found = violations(line);
				if (found.length > 0) {
					offenders.push(`${path.relative(path.join(__dirname, ".."), file)}:${index + 1} — ${found[0]}`);
				}
			});
		}
		expect(offenders).toEqual([]);
	});
});
