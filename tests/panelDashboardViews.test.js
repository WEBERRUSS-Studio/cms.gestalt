/**
 * GODFILE-22 stage 1 — the Dashboard + Collection Card Helper module
 * (issue #130).
 *
 * The two adjacent regions of issue #111's remaining-mass map moved
 * verbatim out of app.js into components/dashboardViews.js:
 * renderDashboard (+ getActivityIcon + DASHBOARD_ACTIVITY_LIMIT),
 * loadDashboardPage and renderCollectionCard. loadDashboardPage reaches
 * the module through the registry (captured at require time); the two
 * renderers and the limit reach the ctx factories through the seam object
 * window.DashboardViews; renderDashboard reaches the one sanitizer through
 * the host seam window.safeRender (app.js publishes it). This spec is the
 * cut's net: the seam pins and the behaviour evaluated for real, with the
 * window deps mocked in the shape the module resolves them.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "dashboardViews.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");

// tests/setup.js mocks document.getElementById to null; the component
// resolves contentArea and pageTitle at load time and renders into the
// real DOM — the house restoration (the panelChrome spec carries the same
// shape).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);

document.body.innerHTML =
	'<div id="content-area"></div><h1 id="page-title"></h1>';

const registered = new Map();
global.registerAction = (name, handler) => registered.set(name, handler);
global.window.registerAction = global.registerAction;

const i18n = {
	t: (key, params) => (params ? `${key}${JSON.stringify(params)}` : `t:${key}`),
};
const icon = (name) => `<i data-lucide="${name}"></i>`;
const store = { can: jest.fn(() => true), isManaged: jest.fn(() => false) };
const api = { getActivityLog: jest.fn() };
const showToast = jest.fn();
const showLoading = jest.fn();
const hideLoading = jest.fn();
// The host seam: the component's bare safeRender call resolves to this
// property at call time — the mock records what it would have rendered.
const safeRender = jest.fn();

global.i18n = i18n;
global.icon = icon;
global.store = store;
global.api = api;
global.escapeHtml = (s) => String(s ?? "");
global.showToast = showToast;
global.showLoading = showLoading;
global.hideLoading = hideLoading;
global.safeRender = safeRender;
global.window.safeRender = safeRender;

require("../panel/js/components/dashboardViews.js");

const contentArea = document.getElementById("content-area");
const pageTitle = document.getElementById("page-title");

beforeEach(() => {
	store.can.mockReset();
	store.can.mockReturnValue(true);
	store.isManaged.mockReset();
	store.isManaged.mockReturnValue(false);
	api.getActivityLog.mockReset();
	showToast.mockReset();
	showLoading.mockReset();
	hideLoading.mockReset();
	safeRender.mockReset();
	contentArea.innerHTML = "";
	pageTitle.textContent = "";
});

const act = (name, ...args) => registered.get(name)(...args);

describe("dashboardViews.js — the module seams (GODFILE-22 stage 1)", () => {
	test("the regions left app.js without a trace", () => {
		expect(appSource).not.toContain("function renderDashboard");
		expect(appSource).not.toContain("const DASHBOARD_ACTIVITY_LIMIT");
		expect(appSource).not.toContain("function renderCollectionCard");
		expect(appSource).not.toContain("const loadDashboardPage");
	});

	test("app.js publishes the host seam next to the definition", () => {
		expect(appSource).toContain("window.safeRender = safeRender;");
	});

	test("the ctx factories read the moved names through the seam", () => {
		const cardReads = wiringSource.match(
			/renderCollectionCard: DashboardViews\.renderCollectionCard,/g,
		);
		expect(cardReads).not.toBeNull();
		expect(cardReads.length).toBe(2); // collections + admin route ctx
		expect(wiringSource).toContain("DASHBOARD_ACTIVITY_LIMIT: DashboardViews.DASHBOARD_ACTIVITY_LIMIT,");
		expect(wiringSource).toContain("renderDashboard: DashboardViews.renderDashboard,");
	});

	test("the seam object carries the renderers and the limit", () => {
		expect(typeof window.DashboardViews.renderDashboard).toBe("function");
		expect(typeof window.DashboardViews.renderCollectionCard).toBe(
			"function",
		);
		expect(window.DashboardViews.DASHBOARD_ACTIVITY_LIMIT).toBe(12);
		expect(moduleSource).toContain("window.DashboardViews = {");
	});

	test("the refresh action registers through the registry", () => {
		expect(typeof registered.get("loadDashboardPage")).toBe("function");
	});

	test("the components glob wires it", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("renderDashboard — evaluated for real", () => {
	test("the stats render through the host seam and set the page title", () => {
		window.DashboardViews.renderDashboard({
			stats: { pages: 3, entries: 5, files: 2, trash: 1 },
			activities: [],
			pagination: {},
		});
		expect(safeRender).toHaveBeenCalledTimes(1);
		expect(safeRender.mock.calls[0][0]).toBe(contentArea);
		const html = safeRender.mock.calls[0][1];
		expect(html).toContain('<div class="stat-value">3</div>');
		expect(html).toContain('<div class="stat-value">5</div>');
		expect(html).toContain("t:page.pages");
		expect(html).toContain("t:collection.entries_link");
		expect(html).toContain("t:page.files");
		expect(html).toContain("t:stat.in_trash");
		expect(pageTitle.textContent).toBe("t:panel.dashboard");
	});

	test("the empty activity state carries the cataloged description", () => {
		window.DashboardViews.renderDashboard({ activities: [], pagination: {} });
		const html = safeRender.mock.calls[0][1];
		expect(html).toContain('data-i18n="heading.no_activity_desc"');
		expect(html).toContain("No activity yet");
	});

	test("an activity row carries the type icon and the user", () => {
		window.DashboardViews.renderDashboard({
			activities: [
				{
					type: "revision",
					title: "Restored page",
					description: "from 2026-12-01",
					collection: "news",
					timestampFormatted: "2026-12-02 10:00",
					user: "alice",
				},
			],
			pagination: {},
		});
		const html = safeRender.mock.calls[0][1];
		expect(html).toContain('<div class="activity-icon revision">');
		expect(html).toContain('<i data-lucide="rotate-ccw"></i>');
		expect(html).toContain("Restored page");
		expect(html).toContain("alice");
	});

	test("more than one page builds the pagination actions", () => {
		window.DashboardViews.renderDashboard({
			activities: [
				{ type: "page", title: "T", description: "d", timestampFormatted: "ts", user: "u" },
			],
			pagination: { total_pages: 3, current_page: 2 },
		});
		const html = safeRender.mock.calls[0][1];
		expect(html).toContain('data-action="loadDashboardPage"');
		expect(html).toContain('{"raw":"1"}'); // Previous
		expect(html).toContain('{"raw":"3"}'); // Next
		expect(html).toContain("dashboard.page_info");
	});
});

describe("renderCollectionCard — evaluated for real", () => {
	test("collection mode: the card links entries and gates the new-entry button", () => {
		const html = window.DashboardViews.renderCollectionCard(
			{ name: "news", blueprint: { fieldCount: 4 } },
			{},
		);
		expect(html).toContain('class="page-title-link"');
		expect(html).toContain('href="#/collections/news"');
		expect(html).toContain('href="#/collections/news/entries/new"');
		expect(html).toContain('field.count_many{"count":4}');
		expect(html).toContain("t:collection.entries_link");
	});

	test("the singular field-count key wins at one field", () => {
		const html = window.DashboardViews.renderCollectionCard(
			{ name: "news", blueprint: { fieldCount: 1 } },
			{},
		);
		expect(html).toContain('field.count_one{"count":1}');
		expect(html).not.toContain('field.count_many{"count":1}');
	});

	test("blueprint mode counts the blueprint's own keys", () => {
		const html = window.DashboardViews.renderCollectionCard(
			{ name: "news", blueprint: { title: {}, body: {}, tags: {} } },
			{ mode: "blueprint" },
		);
		expect(html).toContain('field.count_many{"count":3}');
		expect(html).toContain('href="#/collections/news/blueprint"');
	});

	// MGD-05: managed mode hides what the server refuses — the structure acts
	// (settings, duplicate, delete) leave the cards; the read links stay.
	test("managed: the structure acts leave the cards", () => {
		store.isManaged.mockReturnValue(true);

		const html = window.DashboardViews.renderCollectionCard(
			{ name: "news", blueprint: { fieldCount: 4 } },
			{},
		);
		expect(html).not.toContain("showCollectionSettings");
		expect(html).not.toContain("duplicateCollection");
		expect(html).not.toContain("deleteCollection");
		expect(html).toContain('href="#/collections/news"');

		const bpCard = window.DashboardViews.renderCollectionCard(
			{ name: "news", blueprint: { title: {} } },
			{ mode: "blueprint" },
		);
		expect(bpCard).not.toContain("deleteCollection");
		expect(bpCard).toContain('href="#/collections/news/blueprint"');
	});

	test("not managed: the structure acts render as before", () => {
		const html = window.DashboardViews.renderCollectionCard(
			{ name: "news", blueprint: { fieldCount: 4 } },
			{},
		);
		expect(html).toContain("showCollectionSettings");
		expect(html).toContain("duplicateCollection");
		expect(html).toContain("deleteCollection");
	});

	test("the globals singleton gets no new-entry button", () => {
		const html = window.DashboardViews.renderCollectionCard(
			{ name: "globals", isGlobals: true, blueprint: {} },
			{},
		);
		expect(html).not.toContain("/entries/new");
	});

	test("a denied entry.create permission drops the new-entry button only", () => {
		store.can.mockImplementation((perm) => perm !== "entry.create");
		const html = window.DashboardViews.renderCollectionCard(
			{ name: "news", blueprint: {} },
			{},
		);
		expect(html).not.toContain("/entries/new");
		expect(html).toContain('data-action="deleteCollection"');
		expect(html).toContain('data-action="showCollectionSettings"');
	});

	test("the delete/edit gates follow store.can", () => {
		store.can.mockReturnValue(false);
		const html = window.DashboardViews.renderCollectionCard(
			{ name: "news", blueprint: {} },
			{},
		);
		expect(html).not.toContain('data-action="showCollectionSettings"');
		expect(html).not.toContain('data-action="deleteCollection"');
		expect(html).not.toContain("/entries/new");
	});

	test("the edit-only permission keeps the settings button, drops delete", () => {
		store.can.mockImplementation((perm) => perm === "collection.edit");
		const html = window.DashboardViews.renderCollectionCard(
			{ name: "news", blueprint: {} },
			{},
		);
		expect(html).toContain('data-action="showCollectionSettings"');
		expect(html).not.toContain('data-action="deleteCollection"');
	});

	test("the coverage block renders the percent and its level when given", () => {
		const html = window.DashboardViews.renderCollectionCard(
			{ name: "news", blueprint: {} },
			{ coverage: { coverage_percent: 42 } },
		);
		expect(html).toContain("translation.percent_translated");
		expect(html).toContain('"pct":42');
		expect(html).toContain("level-warning"); // >= 30, < 100
		expect(html).not.toContain("level-complete");

		const low = window.DashboardViews.renderCollectionCard(
			{ name: "news", blueprint: {} },
			{ coverage: { coverage_percent: 10 } },
		);
		expect(low).toContain("level-danger");
	});
});

describe("loadDashboardPage — evaluated for real", () => {
	test("success fetches the capped page and renders through the seam", async () => {
		api.getActivityLog.mockResolvedValue({
			success: true,
			data: { stats: { pages: 1 }, activities: [], pagination: {} },
		});
		await act("loadDashboardPage", 1);
		expect(api.getActivityLog).toHaveBeenCalledWith(1, 12);
		expect(safeRender).toHaveBeenCalledTimes(1);
		expect(hideLoading).toHaveBeenCalled();
		expect(showLoading).toHaveBeenCalled();
	});

	test("a failed response renders nothing", async () => {
		api.getActivityLog.mockResolvedValue({ success: false });
		await act("loadDashboardPage", 2);
		expect(safeRender).not.toHaveBeenCalled();
		expect(hideLoading).toHaveBeenCalled();
	});

	test("a thrown error is logged and the loading flag clears", async () => {
		const errorSpy = jest.spyOn(console, "error").mockImplementation(() => {});
		api.getActivityLog.mockRejectedValue(new Error("offline"));
		await act("loadDashboardPage", 1);
		expect(errorSpy).toHaveBeenCalledWith("Dashboard error:", expect.any(Error));
		errorSpy.mockRestore();
		expect(safeRender).not.toHaveBeenCalled();
		expect(hideLoading).toHaveBeenCalled();
	});
});