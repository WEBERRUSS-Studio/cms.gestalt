/**
 * C35 — the extension card shows a one-sentence teaser of its description
 * (clamped to two lines) collapsed, and the full text when the card is open.
 *
 * Measured before the change (panel at 1440 px, description measure 720 px,
 * line-height 19.5 px), rendering the description strings this installation
 * ships in its extension.json files (145-286 characters):
 *
 *   card              chars   description lines before   after
 *   ---------------   -----   ------------------------   -----
 *   hello-world        145            2                   2
 *   password           286            4                   1
 *   image-variants     213            3                   2
 *   live-presence      216            3                   2
 *   live-stream        239            3                   2
 *   open-weather       253            4                   2
 *   rss                245            4                   2
 *   seo                243            3                   2
 *   server-stats       244            4                   2
 *   slideshow          250            4                   2
 *   tts                244            4                   2
 *   ---------------------------------------------------------------
 *   eleven cards      2578           38 lines            21 lines
 *
 * i.e. 331.5 px of description text removed from the collapsed list, and no
 * teaser cut by the clamp (truncatedTeaser = false for all eleven, read back
 * from the live DOM with scrollHeight > clientHeight).
 *
 * jsdom does not resolve -webkit-line-clamp, so this file proves the split, the
 * scoping of the clamp rules, and that every clamped card can open. The rendered
 * line counts above come from the browser run recorded in the C35 audit doc, and
 * the two behavioural cases are asserted in tests/e2e/specs/70-extensions-updates.
 */

const fs = require("fs");
const path = require("path");

const PANEL = path.join(__dirname, "..", "panel");
const app = fs.readFileSync(path.join(PANEL, "js", "app.js"), "utf8");
// GODFILE-17 PR C (issue #109) moved the card wiring to
// components/extensionCards.js; the description split and the card-markup
// needles below follow the code — the scan is widened, the assertion
// strength is unchanged (the QUALITY-02 mechanism).
const extensionCards = fs.readFileSync(
	path.join(PANEL, "js", "components", "extensionCards.js"),
	"utf8",
);
// QUALITY-02 moved the /extensions route to panel/js/routes/extensions.js;
// the card-markup needles below cover both sources.
const extensionsRoute = fs.readFileSync(
	path.join(PANEL, "js", "routes", "extensions.js"),
	"utf8",
);
const { readPanelCss } = require('./panelCssSupport');
const css = readPanelCss();
const en = JSON.parse(fs.readFileSync(path.join(PANEL, "translations", "en.json"), "utf8"));
const de = JSON.parse(fs.readFileSync(path.join(PANEL, "translations", "de.json"), "utf8"));

/** Load the shipped split (the house pattern for panel helpers). */
function loadSplit() {
	// GODFILE-17 PR C (issue #109): the description split moved to
	// components/extensionCards.js — the split is read where the code is.
	const start = extensionCards.indexOf("function extensionDescriptionParts(description) {");
	if (start === -1) throw new Error("the description split is no longer in components/extensionCards.js");
	let depth = 0;
	for (let i = extensionCards.indexOf("{", start); i < extensionCards.length; i++) {
		if (extensionCards[i] === "{") depth++;
		if (extensionCards[i] === "}" && --depth === 0) {
			return new Function(`return (${extensionCards.slice(start, i + 1)})`)();
		}
	}
	throw new Error("the description split is not readable");
}

const split = loadSplit();

/** Every description the bundled extensions carry — the real input of the view. */
function shippedDescriptions() {
	const dir = path.join(__dirname, "..", "extensions");
	return fs
		.readdirSync(dir)
		.map((slug) => path.join(dir, slug, "extension.json"))
		.filter((file) => fs.existsSync(file))
		.map((file) => {
			try {
				return JSON.parse(fs.readFileSync(file, "utf8")).description || "";
			} catch {
				return "";
			}
		})
		.filter(Boolean);
}

describe("C35: the teaser is the first sentence, the rest belongs to the open card", () => {
	test("a multi-sentence description splits at the sentence boundary", () => {
		expect(
			split("Protects every public page behind a single shared password. The gate runs before routing: until a visitor passes it, all pages answer 401."),
		).toEqual({
			teaser: "Protects every public page behind a single shared password.",
			rest: "The gate runs before routing: until a visitor passes it, all pages answer 401.",
		});
	});

	test("a version number or a file name inside a sentence does not end it", () => {
		for (const [description, teaser, rest = ""] of [
			["Publish any collection as an RSS 2.0 feed: one endpoint per feed.", "Publish any collection as an RSS 2.0 feed: one endpoint per feed."],
			// "api.php" must not end the teaser; the sentence that really ends does
			[
				"Live telemetry: api.php answers from a shared cache. One scrape per window.",
				"Live telemetry: api.php answers from a shared cache.",
				"One scrape per window.",
			],
			// documented limit: an abbreviation on a period ends the teaser early
			[
				"Works with e.g. Apache and nginx alike, nothing to configure.",
				"Works with e.g.",
				"Apache and nginx alike, nothing to configure.",
			],
		]) {
			expect(split(description)).toEqual({ teaser, rest });
		}
	});

	test("!? end a sentence too", () => {
		expect(split("Is it safe? Yes — it never rewrites the original file. Nothing else.").teaser).toBe(
			"Is it safe?",
		);
	});

	test("a description without a sentence end stays whole", () => {
		expect(split("One long thing that never ends")).toEqual({
			teaser: "One long thing that never ends",
			rest: "",
		});
	});

	test("an empty or missing description yields no teaser and no expander", () => {
		for (const value of ["", "   ", undefined, null]) {
			expect(split(value)).toEqual({ teaser: "", rest: "" });
		}
	});

	test("the teaser plus the rest is always the whole description", () => {
		for (const description of shippedDescriptions()) {
			const { teaser, rest } = split(description);
			expect(`${teaser} ${rest}`.replace(/\s+/g, " ").trim()).toBe(
				description.replace(/\s+/g, " ").trim(),
				`teaser + rest must be the full text of "${description.slice(0, 40)}…"`,
			);
			expect(teaser).not.toBe("");
		}
	});

	test("every shipped description is one sentence at most two lines long", () => {
		// 2 lines at the card's 720 px measure held ~155 characters (measured:
		// the longest shipped teaser is 151 characters and renders as 2 lines).
		for (const description of shippedDescriptions()) {
			expect(split(description).teaser.length).toBeLessThanOrEqual(155);
		}
	});
});

describe("C35: the collapsed card clamps, the open card shows the full text", () => {
	const clampRules = [...css.matchAll(/([^{}]*\.extension-description[^{}]*)\{([^}]*)\}/g)].map(
		([, selector, body]) => ({ selector: selector.trim().replace(/\s+/g, " "), body }),
	);

	test("a closed card clamps its description to two lines", () => {
		const clamped = clampRules.filter(
			(rule) =>
				/-webkit-line-clamp:\s*2/.test(rule.body) &&
				/\.extension-card\.has-(settings|more):not\(\.is-open\) \.extension-description\b/.test(
					rule.selector,
				),
		);
		expect(clamped.length).toBeGreaterThan(0);
	});

	test("the clamp is never applied without the closed state", () => {
		for (const rule of clampRules) {
			if (!/-webkit-line-clamp/.test(rule.body)) continue;
			expect(rule.selector).toMatch(/:not\(\.is-open\)/);
		}
	});

	test("the text after the first sentence is hidden only while the card is closed", () => {
		const hidden = clampRules.filter(
			(rule) =>
				/display:\s*none/.test(rule.body) &&
				/\.extension-description-more/.test(rule.selector) &&
				/:not\(\.is-open\)/.test(rule.selector),
		);
		expect(hidden.length).toBeGreaterThan(0);
		for (const rule of clampRules) {
			if (/\.extension-description-more/.test(rule.selector) && /display:\s*none/.test(rule.body)) {
				expect(rule.selector).toMatch(/:not\(\.is-open\)/);
			}
		}
	});

	test("the markup renders the teaser and the rest as separate parts", () => {
		// the card markup moved with the /extensions route (QUALITY-02)
		const view = app + "\n" + extensionsRoute;
		expect(view).toContain('<span class="extension-description-more">');
		expect(view).toContain("escapeHtml(descriptionParts.teaser)");
	});

	test("a card without a settings page still opens for its full description", () => {
		// the card class moved with the /extensions route (QUALITY-02); the
		// toggle selectors moved to components/extensionCards.js (GODFILE-17 PR C,
		// issue #109 — bindExtensionCardToggles)
		expect(app + "\n" + extensionsRoute + "\n" + extensionCards).toContain('${hasMore ? " has-more" : ""}');
		expect(extensionCards).toContain('".extension-card.has-settings, .extension-card.has-more"');
		// the toggle must not require a settings slot any more
		expect(extensionCards).toContain("if (!card) return;");
		expect(extensionCards).toContain("if (slot) slot.hidden = !open;");
	});

	test("only a card that can open clamps — a card with no toggle stays readable", () => {
		for (const rule of clampRules) {
			if (!/-webkit-line-clamp/.test(rule.body)) continue;
			expect(rule.selector).toMatch(/\.has-settings|\.has-more/);
		}
	});

	test("the affordance of a description-only card carries a catalog key in both locales", () => {
		// the hint markup moved with the /extensions route (QUALITY-02)
		expect(app + "\n" + extensionsRoute + "\n" + extensionCards).toContain('i18n.t(hasSettings ? "extension.settings_label" : "extension.more_label")');
		expect(typeof en["extension.more_label"]).toBe("string");
		expect(typeof de["extension.more_label"]).toBe("string");
	});
});
