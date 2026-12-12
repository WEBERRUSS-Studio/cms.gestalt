/**
 * GODFILE-22 stage 1 — the Translation Overviews module (issue #130).
 *
 * The region issue #111's remaining-mass map measured (282 lines, verdict
 * "inbound + safeRender + two adjacent-section seams") moved verbatim out
 * of app.js into components/translationOverviews.js: the collection and
 * page translation overviews plus the matrix filter they own. The two
 * renderers publish themselves for the ctx factories (which call at init
 * time); filterTranslationMatrix reaches the module through the registry;
 * the two adjacent-section helpers resolve through app.js's window
 * publications (the host seams). This spec is the cut's net: the seam pins
 * and the behaviour evaluated for real, with the module's deps mocked in
 * the shape it resolves them.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "translationOverviews.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");

// tests/setup.js mocks document.getElementById to null; the renderers read
// contentArea at load time and render into it — the house restoration.
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);

document.body.innerHTML = '<div id="content-area"></div>';

const registered = new Map();
global.registerAction = (name, handler) => registered.set(name, handler);
global.window.registerAction = global.registerAction;

global.escapeHtml = (s) =>
	String(s ?? "").replace(/[&<>"']/g, (c) => ({
		"&": "&amp;",
		"<": "&lt;",
		">": "&gt;",
		'"': "&quot;",
		"'": "&#39;",
	}[c]));
global.i18n = {
	t: (key, params) =>
		params ? `${key}${JSON.stringify(params)}` : `t:${key}`,
};

// The safeRender host seam (app.js publishes it — cut 4): capture the html
// and inject it, so the trailing filterTranslationMatrix("all") runs against
// the real DOM exactly as it does in the panel.
const rendered = [];
global.safeRender = (el, html) => {
	rendered.push({ el, html });
	el.innerHTML = html;
};
global.window.safeRender = global.safeRender;

// The two adjacent-section host seams (app.js publishes them): mocked so
// the calls are assertable and the markup stays small.
const bulkDropdownCalls = [];
const quickCreateCalls = [];
global.renderBulkCreateDropdown = (localeCodes, type) => {
	bulkDropdownCalls.push({ localeCodes, type });
	return `<div data-testid="bulk" data-codes="${localeCodes.join(",")}" data-type="${type}"></div>`;
};
global.renderQuickCreateButtons = (...args) => {
	quickCreateCalls.push(args);
	return `<div data-testid="quick"></div>`;
};
global.window.renderBulkCreateDropdown = global.renderBulkCreateDropdown;
global.window.renderQuickCreateButtons = global.renderQuickCreateButtons;

require("../panel/js/components/translationOverviews.js");

const contentArea = document.getElementById("content-area");

const LOCALES = {
	de: { name: "German", count: 2 },
	en: { name: "English", count: 0 },
};

const COLLECTION_OVERVIEW = {
	locales: LOCALES,
	coverage: { de: 100, en: 40 },
	items: [
		{
			slug: "hello",
			title: "Hello",
			overall_status: "complete",
			translations: { de: true, en: { exists: true, completion_percent: 40 } },
		},
		{
			slug: "world",
			title: "World",
			overall_status: "outdated",
			translations: {
				de: { exists: true, completion_percent: 100, is_outdated: true },
				en: false,
			},
		},
	],
};

const PAGE_OVERVIEW = {
	locales: LOCALES,
	coverage: { de: 50, en: 0 },
	items: [
		{ slug: "imprint", title: "Imprint", translations: { de: true, en: false } },
	],
};

beforeEach(() => {
	rendered.length = 0;
	bulkDropdownCalls.length = 0;
	quickCreateCalls.length = 0;
	contentArea.innerHTML = "";
});

describe("translationOverviews.js — the module seams (GODFILE-22 stage 1)", () => {
	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain(
			"function renderCollectionTranslationOverview(",
		);
		expect(appSource).not.toContain("function renderPageTranslationOverview(");
		expect(appSource).not.toContain("function filterTranslationMatrix(");
	});

	test("the ctx factories keep the bare names — they resolve through the publications", () => {
		// The factories call at init time, after the components glob.
		expect(wiringSource).toContain("renderCollectionTranslationOverview,");
		expect(wiringSource).toContain("renderPageTranslationOverview,");
		expect(moduleSource).toContain(
			"window.renderCollectionTranslationOverview = renderCollectionTranslationOverview;",
		);
		expect(moduleSource).toContain(
			"window.renderPageTranslationOverview = renderPageTranslationOverview;",
		);
		expect(typeof window.renderCollectionTranslationOverview).toBe("function");
		expect(typeof window.renderPageTranslationOverview).toBe("function");
	});

	test("the adjacent sections publish their host seams next to the definitions", () => {
		// GODFILE-22 stage 4 (issue #185): the adjacent sections moved to
		// components/translationCreation.js with the rest of the cluster —
		// the definitions + publications ride with them (the name-keyed
		// ratchet rows survive); the component resolves them bare at render.
		const creationSource = fs.readFileSync(
			path.join(PANEL_JS, "components", "translationCreation.js"),
			"utf8",
		);
		expect(creationSource).toContain(
			"window.renderBulkCreateDropdown = renderBulkCreateDropdown;",
		);
		expect(creationSource).toContain(
			"window.renderQuickCreateButtons = renderQuickCreateButtons;",
		);
		expect(creationSource).toContain(
			"function renderBulkCreateDropdown(localeCodes, type) {",
		);
		expect(creationSource).toContain("function renderQuickCreateButtons(");
		// The cluster left app.js without a trace.
		expect(appSource).not.toContain("window.renderBulkCreateDropdown");
		expect(appSource).not.toContain("window.renderQuickCreateButtons");
	});

	test("the filter action registers through the registry", () => {
		expect(typeof registered.get("filterTranslationMatrix")).toBe("function");
	});

	test("the components glob wires it", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("renderCollectionTranslationOverview — evaluated for real", () => {
	test("the header, coverage bars and filter bar render", () => {
		window.renderCollectionTranslationOverview(
			"news",
			{ name: "News" },
			COLLECTION_OVERVIEW,
		);
		expect(rendered.length).toBe(1);
		expect(rendered[0].el).toBe(contentArea);
		const html = rendered[0].html;
		// The bulk-create seam was called with the locale codes + type.
		expect(bulkDropdownCalls).toEqual([{ localeCodes: ["de", "en"], type: "entry" }]);
		// Coverage bars: de at 100 (full width, no medium/low class), en at
		// 40 (medium).
		expect(html).toContain("coverage-bar-fill medium");
		expect(html).toContain('style="width:100%"');
		expect(html).not.toContain("coverage-bar-fill low");
		expect(html).toContain("German");
		expect(html).toContain("2 / 2");
		expect(html).toContain("0 / 2");
		// The status counts ride the filter buttons (read through the DOM —
		// the serialization escapes the quotes).
		const btnText = [...document
			.querySelectorAll(".translation-filter-btn")].map((b) => b.textContent);
		expect(btnText).toContain('translation.filter_all_count{"count":2}');
		expect(btnText).toContain('translation.filter_untranslated_count{"count":0}');
		expect(btnText).toContain('translation.filter_outdated_count{"count":1}');
		expect(btnText).toContain('translation.filter_complete_count{"count":1}');
	});

	test("the matrix rows carry status, badges and the quick-create seam", () => {
		window.renderCollectionTranslationOverview(
			"news",
			{ name: "News" },
			COLLECTION_OVERVIEW,
		);
		const html = rendered[0].html;
		// Row statuses for the filter.
		expect(html).toContain('data-status="complete"');
		expect(html).toContain('data-status="outdated"');
		// de: complete (✓), en on hello: in-progress (40%), de on world:
		// outdated (⚠), en on world: missing (—).
		expect(html).toContain("translation-status-badge exists");
		expect(html).toContain("translation-status-badge in-progress");
		expect(html).toContain("40%");
		expect(html).toContain("translation-status-badge outdated");
		expect(html).toContain("translation-status-badge missing");
		// One quick-create call per item.
		expect(quickCreateCalls.length).toBe(2);
		expect(quickCreateCalls[0][0]).toBe("news");
		expect(quickCreateCalls[0][1].slug).toBe("hello");
	});

	test("an empty collection renders the no-items row", () => {
		window.renderCollectionTranslationOverview("news", { name: "News" }, {
			locales: LOCALES,
			items: [],
			coverage: {},
		});
		expect(rendered[0].html).toContain("t:translation.no_items");
		expect(quickCreateCalls.length).toBe(0);
	});

	test("the trailing filter init shows every row and the count", () => {
		window.renderCollectionTranslationOverview(
			"news",
			{ name: "News" },
			COLLECTION_OVERVIEW,
		);
		const rows = document.querySelectorAll(
			".translation-matrix-table tbody tr[data-status]",
		);
		expect(rows.length).toBe(2);
		for (const row of rows) expect(row.style.display).toBe("");
		expect(
			document.getElementById("trans-filter-count").textContent,
		).toContain('"count":2');
	});
});

describe("filterTranslationMatrix — evaluated for real", () => {
	test("the status filter hides the other rows and updates the active button", () => {
		window.renderCollectionTranslationOverview(
			"news",
			{ name: "News" },
			COLLECTION_OVERVIEW,
		);
		registered.get("filterTranslationMatrix")("outdated");
		const rows = document.querySelectorAll(
			".translation-matrix-table tbody tr[data-status]",
		);
		expect(rows[0].style.display).toBe("none"); // complete
		expect(rows[1].style.display).toBe(""); // outdated
		const buttons = document.querySelectorAll(".translation-filter-btn");
		const outdatedBtn = [...buttons].find(
			(b) => b.dataset.filter === "outdated",
		);
		expect(outdatedBtn.classList.contains("active")).toBe(true);
		expect(
			document.getElementById("trans-filter-count").textContent,
		).toContain('"count":1');
	});

	test("all brings every row back", () => {
		window.renderCollectionTranslationOverview(
			"news",
			{ name: "News" },
			COLLECTION_OVERVIEW,
		);
		registered.get("filterTranslationMatrix")("complete");
		registered.get("filterTranslationMatrix")("all");
		const rows = document.querySelectorAll(
			".translation-matrix-table tbody tr[data-status]",
		);
		for (const row of rows) expect(row.style.display).toBe("");
	});
});

describe("renderPageTranslationOverview — evaluated for real", () => {
	test("the page variant: bulk type, quick-create shape, boolean badges", () => {
		window.renderPageTranslationOverview(PAGE_OVERVIEW);
		expect(rendered.length).toBe(1);
		expect(bulkDropdownCalls).toEqual([{ localeCodes: ["de", "en"], type: "page" }]);
		expect(quickCreateCalls.length).toBe(1);
		// The page shape: null collection, the page, "page" type.
		expect(quickCreateCalls[0][0]).toBeNull();
		expect(quickCreateCalls[0][1].slug).toBe("imprint");
		expect(quickCreateCalls[0][4]).toBe("page");
		const html = rendered[0].html;
		// Boolean translations: exists ✓, missing —.
		expect(html).toContain("translation-status-badge exists");
		expect(html).toContain("translation-status-badge missing");
		// No filter bar on the pages overview.
		expect(html).not.toContain("translation-filter-bar");
		expect(html).toContain("translation.overview_title");
	});

	test("an empty page list renders the no-pages row", () => {
		window.renderPageTranslationOverview({ locales: LOCALES, items: [] });
		expect(rendered[0].html).toContain("t:translation.no_pages");
	});
});