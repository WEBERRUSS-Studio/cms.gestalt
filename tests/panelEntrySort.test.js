/**
 * GODFILE-22 stage 1 — the Entry Sort seam (issue #130).
 *
 * The clean region (issue #111's remaining-mass map: "clean — the
 * window.sortEntries row exists") moved verbatim out of app.js into
 * components/entrySort.js — the assignment IS the seam, so the consumer
 * (app.js's sort select) is unchanged. This spec is the cut's net: the
 * seam pins, the consumer pin and the behaviour evaluated for real (the
 * store/document/escapeHtml/i18n deps mocked in the shape the module
 * resolves them).
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "entrySort.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");

const i18n = {
	t: (key) => `t:${key}`,
};
const store = {
	get: jest.fn(),
	can: jest.fn(() => true),
};
const tbody = { innerHTML: "" };
global.document.getElementById = (id) => (id === "entries-tbody" ? tbody : null);

global.store = store;
global.i18n = i18n;
global.escapeHtml = (s) => String(s ?? "");

require("../panel/js/components/entrySort.js");

beforeEach(() => {
	store.get.mockReset();
	store.can.mockReset();
	store.can.mockReturnValue(true);
	tbody.innerHTML = "";
});

const rowTitles = () =>
	[...tbody.innerHTML.matchAll(/page-title-link">([^<]*)</g)].map((m) => m[1]);

describe("entrySort.js — the module seam (GODFILE-22 stage 1)", () => {
	test("the assignment left app.js; the consumer stays", () => {
		expect(appSource).not.toContain("window.sortEntries =");
		// The sort select's call site resolves the global unchanged.
		expect(appSource).toContain("sortEntries(collectionName, el.value)");
	});

	test("the module assigns the seam global", () => {
		expect(moduleSource).toContain("window.sortEntries =");
		expect(typeof window.sortEntries).toBe("function");
	});

	test("the components glob wires it", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("sortEntries — evaluated for real", () => {
	const entries = [
		{ title: "Beta", date: "2026-02-01", status: "published", slug: "beta" },
		{ title: "alpha", date: "2026-01-01", status: "draft", slug: "alpha" },
		{ title: "Gamma", date: "2026-03-01", status: "published", slug: "gamma" },
	];

	test("title-asc sorts case-insensitively", () => {
		store.get.mockReturnValue(entries);
		window.sortEntries("news", "title-asc");
		expect(rowTitles()).toEqual(["alpha", "Beta", "Gamma"]);
	});

	test("title-desc reverses it", () => {
		store.get.mockReturnValue(entries);
		window.sortEntries("news", "title-desc");
		expect(rowTitles()).toEqual(["Gamma", "Beta", "alpha"]);
	});

	test("date sorts chronologically", () => {
		store.get.mockReturnValue(entries);
		window.sortEntries("news", "date-asc");
		expect(rowTitles()).toEqual(["alpha", "Beta", "Gamma"]);
	});

	test("status sorts by status", () => {
		store.get.mockReturnValue(entries);
		window.sortEntries("news", "status-asc");
		// draft first, then the two published (stable: Beta before Gamma)
		expect(rowTitles()).toEqual(["alpha", "Beta", "Gamma"]);
	});

	test("an unknown field keeps the order", () => {
		store.get.mockReturnValue([...entries].reverse());
		window.sortEntries("news", "views-asc");
		expect(rowTitles()).toEqual(["Gamma", "alpha", "Beta"]);
	});

	test("an empty list renders the first-entry row", () => {
		store.get.mockReturnValue([]);
		window.sortEntries("news", "title-asc");
		expect(tbody.innerHTML).toContain("No entries yet. Create your first entry!");
		expect(tbody.innerHTML).toContain('colspan="4"');
	});

	test("a missing store key sorts nothing and renders the empty row", () => {
		store.get.mockReturnValue(undefined);
		expect(() => window.sortEntries("news", "title-asc")).not.toThrow();
		expect(tbody.innerHTML).toContain("No entries yet.");
	});

	test("a missing tbody does not throw", () => {
		store.get.mockReturnValue(entries);
		global.document.getElementById = () => null;
		expect(() => window.sortEntries("news", "title-asc")).not.toThrow();
		global.document.getElementById = (id) =>
			id === "entries-tbody" ? tbody : null;
	});

	test("the row carries the link, the date, the status and the actions", () => {
		store.get.mockReturnValue([entries[0]]);
		window.sortEntries("news", "title-asc");
		expect(tbody.innerHTML).toContain(
			'href="#/collections/news/entries/beta" class="page-title-link"',
		);
		expect(tbody.innerHTML).toContain("2026-02-01");
		expect(tbody.innerHTML).toContain('class="entry-status published"');
		expect(tbody.innerHTML).toContain("t:action.edit");
		expect(tbody.innerHTML).toContain('data-action="deleteEntry"');
	});

	// EDT-02 (Decision 0075): the scheduled state is visible in the list —
	// the badge AND the next-fire value the operator's cron will publish at.
	test("a scheduled entry carries the badge and the next-fire value", () => {
		const originalT = i18n.t;
		const params = [];
		i18n.t = (key, p) => {
			params.push(p);
			return `t:${key}`;
		};
		// PANELUI-16: the badge formats through the shared helper — the
		// stub is predictable so the assertion pins the wiring (the helper
		// receives the raw value, the interpolation carries the formatted
		// one), not the format itself.
		const originalFormat = window.formatPanelDateTime;
		window.formatPanelDateTime = (v) => `fmt:${v}`;
		try {
			store.get.mockReturnValue([
				{
					title: "Soon",
					date: "2026-04-01",
					status: "scheduled",
					slug: "soon",
					fields: { publish_at: "2026-04-15T09:30" },
				},
			]);
			window.sortEntries("news", "title-asc");
			expect(tbody.innerHTML).toContain('class="entry-status scheduled"');
			expect(tbody.innerHTML).toContain('class="entry-next-fire"');
			expect(tbody.innerHTML).toContain("t:entry.scheduled_for");
			expect(params).toEqual(
				expect.arrayContaining([{ time: "fmt:2026-04-15T09:30" }]),
			);
		} finally {
			i18n.t = originalT;
			window.formatPanelDateTime = originalFormat;
		}
	});

	test("the collections route renders the same scheduled leg", () => {
		// The list route owns its own row template; the next-fire sentence is
		// the same seam, pinned so the two templates cannot drift apart.
		const routeSource = fs.readFileSync(
			path.join(PANEL_JS, "routes", "collections.js"),
			"utf8",
		);
		expect(routeSource).toContain("entry-next-fire");
		expect(routeSource).toContain("entry.scheduled_for");
		// PANELUI-16: both templates format through the shared helper — the
		// raw publish_at cannot reach the interpolation again.
		expect(routeSource).toContain("formatPanelDateTime(entry.fields.publish_at)");
		expect(moduleSource).toContain("formatPanelDateTime(entry.fields.publish_at)");
		expect(routeSource).not.toContain("{ time: entry.fields.publish_at }");
		expect(moduleSource).not.toContain("{ time: entry.fields.publish_at }");
	});

	test("the actions honour the store's permissions", () => {
		store.can.mockReturnValue(false);
		store.get.mockReturnValue([entries[0]]);
		window.sortEntries("news", "title-asc");
		expect(tbody.innerHTML).not.toContain("t:action.edit");
		expect(tbody.innerHTML).not.toContain("t:action.delete");
	});

	test("read-only sorting renders titles as text and no selection controls", () => {
		store.can.mockImplementation((perm) => !["entry.edit", "entry.delete"].includes(perm));
		store.get.mockReturnValue([entries[0]]);
		window.sortEntries("news", "title-asc");
		expect(tbody.innerHTML).toContain('class="page-title-text"');
		expect(tbody.innerHTML).not.toContain("page-title-link");
		expect(tbody.innerHTML).not.toContain("entry-checkbox");
		expect(tbody.innerHTML).not.toContain("t:action.edit");
		expect(tbody.innerHTML).not.toContain('data-action="deleteEntry"');
	});

	test("sorting keeps selection for roles with a bulk permission", () => {
		store.can.mockImplementation((perm) => ["entry.edit", "entry.delete"].includes(perm));
		store.get.mockReturnValue([entries[0]]);
		window.sortEntries("news", "title-asc");
		expect(tbody.innerHTML).toContain('class="entry-checkbox"');
		expect(tbody.innerHTML).toContain('data-action-change="entryCheckboxChanged"');
		expect(tbody.innerHTML).toContain('class="page-title-link"');
	});

	test("a missing title falls back to the slug, then Untitled", () => {
		store.get.mockReturnValue([{ slug: "slug-only" }, {}]);
		window.sortEntries("news", "title-asc");
		// The sort key is (title || slug || "") — the empty key sorts first.
		expect(rowTitles()).toEqual(["Untitled", "slug-only"]);
	});
});