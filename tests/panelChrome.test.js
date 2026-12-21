/**
 * GODFILE-17 PR D — the panel chrome module (issue #111).
 *
 * Four measured regions moved verbatim out of app.js: the locale switcher,
 * the update notification, the global search and the mobile sidebar toggle.
 * The module is a classic-script IIFE (no ESM syntax), so require() executes
 * it exactly as the components glob does — the strongest net shape the house
 * carries. This spec is the row's AC-3 net: the seam pins and the behaviour
 * evaluated for real, with the window deps (store/api/escapeHtml/router/
 * showToast) mocked in the shape the module resolves them.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "panelChrome.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");

// tests/setup.js mocks the document/window DOM methods; the chrome fixtures
// and the module's load-time listener registrations need the real DOM — the
// house restoration (the dialogs/extensionCards specs carry the same shape).
function useRealDom() {
	const proto = Object.getPrototypeOf(document);
	global.document.getElementById = (id) =>
		proto.getElementById.call(document, id);
	global.document.querySelectorAll = (sel) =>
		proto.querySelectorAll.call(document, sel);
	global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
	global.document.addEventListener = (...args) =>
		proto.addEventListener.apply(document, args);
	global.document.removeEventListener = (...args) =>
		proto.removeEventListener.apply(document, args);
	// The module registers its hashchange listener at load time — the setup
	// mock stubs window.addEventListener, so restore the real one (it lives
	// on the prototype chain, found by descriptor walk).
	let proto2 = Object.getPrototypeOf(global.window);
	while (proto2) {
		const desc = Object.getOwnPropertyDescriptor(proto2, "addEventListener");
		if (desc) {
			global.window.addEventListener = (...args) =>
				desc.value.apply(global.window, args);
			break;
		}
		proto2 = Object.getPrototypeOf(proto2);
	}
	// window.dispatchEvent is mocked to a no-op — restore it the same way,
	// or the hashchange test dispatches into the mock and nothing fires.
	proto2 = Object.getPrototypeOf(global.window);
	while (proto2) {
		const desc = Object.getOwnPropertyDescriptor(proto2, "dispatchEvent");
		if (desc) {
			global.window.dispatchEvent = (...args) =>
				desc.value.apply(global.window, args);
			break;
		}
		proto2 = Object.getPrototypeOf(proto2);
	}
}

// The module registers at load time: store.subscribe (locale re-render),
// registerAction("toggleSidebar"), a hashchange listener and a
// DOMContentLoaded listener (overlay click). The fixtures are static markup
// (panel/index.php) — build them BEFORE the require; beforeEach rebuilds
// them fresh so accumulated listeners stay on detached elements (the
// double-toggle lesson: two init calls on one element toggle it twice).
const FIXTURE_HTML =
	'<aside class="sidebar"></aside>' +
	'<div id="sidebar-overlay"></div>' +
	'<input id="global-search" type="text">' +
	'<div id="search-results" class="search-results is-hidden"></div>' +
	'<div id="locale-switcher" class="locale-switcher is-hidden">' +
	'<button type="button" class="locale-switcher-btn" aria-expanded="false"></button>' +
	'<span class="locale-switcher-code">EN</span>' +
	'<div class="locale-switcher-dropdown is-hidden" role="listbox"></div>' +
	"</div>";

useRealDom();
document.body.innerHTML = FIXTURE_HTML;

const registered = new Map();
global.registerAction = (name, handler) => registered.set(name, handler);
global.window.registerAction = global.registerAction;

const store = {
	get: jest.fn(),
	can: jest.fn(),
	isManaged: jest.fn(() => false),
	loadLocales: jest.fn(),
	setUILocale: jest.fn(),
	subscribe: jest.fn(),
};
const api = { search: jest.fn(), get: jest.fn(), path: (p) => p };
const router = { navigate: jest.fn() };
const showToast = jest.fn();

global.store = store;
global.api = api;
global.escapeHtml = (s) => String(s ?? "");
global.router = router;
global.showToast = showToast;

require("../panel/js/components/panelChrome.js");

// The load-time registration counts — captured now, because beforeEach
// resets the mocks (the require ran once; the module cache holds it).
const loadTimeRegistrations = {
	subscribe: store.subscribe.mock.calls.length,
};

const wait = (ms) => new Promise((r) => setTimeout(r, ms));

beforeEach(() => {
	store.get.mockReset();
	store.can.mockReset();
	store.loadLocales.mockReset();
	store.setUILocale.mockReset();
	store.subscribe.mockReset();
	api.search.mockReset();
	api.get.mockReset();
	router.navigate.mockReset();
	showToast.mockReset();
	// Fresh fixtures per test: accumulated listeners stay on detached
	// elements (the double-toggle lesson).
	document.body.innerHTML = FIXTURE_HTML;
});

describe("panelChrome.js — the module seam (GODFILE-17 PR D)", () => {
	test("the four regions left app.js without a trace", () => {
		for (const gone of [
			"function initLocaleSwitcher",
			"function renderLocaleDropdown",
			"function checkForUpdateNotification",
			"function initGlobalSearch",
			"function renderSearchResults",
			"const toggleSidebar",
			"function closeSidebar",
		]) {
			expect(appSource).not.toContain(gone);
		}
	});

	test("init() reaches the three init-time helpers through the seam", () => {
		expect(wiringSource).toContain("PanelChrome.initGlobalSearch();");
		expect(wiringSource).toContain("PanelChrome.initLocaleSwitcher();");
		expect(wiringSource).toContain("PanelChrome.checkForUpdateNotification();");
	});

	test("the module exports the seam object and registers toggleSidebar", () => {
		expect(moduleSource).toContain("window.PanelChrome = {");
		expect(typeof window.PanelChrome.initGlobalSearch).toBe("function");
		expect(typeof window.PanelChrome.initLocaleSwitcher).toBe("function");
		expect(typeof window.PanelChrome.checkForUpdateNotification).toBe("function");
		expect(registered.has("toggleSidebar")).toBe(true);
		// The locale re-render subscription registers at load time (captured
		// at require time — the mock resets per test).
		expect(loadTimeRegistrations.subscribe).toBe(1);
	});

	test("the components glob wires it (index.php AC 3)", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("the locale switcher, evaluated for real", () => {
	test("a single locale hides the switcher", async () => {
		store.loadLocales.mockResolvedValue({ locales: [{ code: "de" }] });
		await window.PanelChrome.initLocaleSwitcher();
		const switcher = document.getElementById("locale-switcher");
		expect(switcher.style.display).toBe("none");
	});

	test("multiple locales render the dropdown and the uppercased code", async () => {
		store.loadLocales.mockResolvedValue({
			locales: [
				{ code: "de", name: "Deutsch" },
				{ code: "en", name: "English" },
			],
		});
		store.get.mockImplementation((key) =>
			key === "availableLocales"
				? [
						{ code: "de", name: "Deutsch" },
						{ code: "en", name: "English" },
					]
				: key === "uiLocale"
					? "de"
					: undefined,
		);

		await window.PanelChrome.initLocaleSwitcher();

		const switcher = document.getElementById("locale-switcher");
		expect(switcher.classList.contains("is-hidden")).toBe(false);
		expect(switcher.querySelector(".locale-switcher-code").textContent).toBe("DE");
		const options = switcher.querySelectorAll(".locale-switcher-dropdown button");
		expect(options).toHaveLength(2);
		expect(options[0].getAttribute("aria-selected")).toBe("true");
		expect(options[1].getAttribute("aria-selected")).toBe("false");
	});

	test("the button toggles the dropdown and an option switch sets the UI locale", async () => {
		store.loadLocales.mockResolvedValue({
			locales: [
				{ code: "de", name: "Deutsch" },
				{ code: "en", name: "English" },
			],
		});
		store.get.mockImplementation((key) =>
			key === "availableLocales"
				? [
						{ code: "de", name: "Deutsch" },
						{ code: "en", name: "English" },
					]
				: key === "uiLocale"
					? "de"
					: undefined,
		);
		store.setUILocale.mockResolvedValue(undefined);

		await window.PanelChrome.initLocaleSwitcher();

		const switcher = document.getElementById("locale-switcher");
		const btn = switcher.querySelector(".locale-switcher-btn");
		const dropdown = switcher.querySelector(".locale-switcher-dropdown");

		btn.dispatchEvent(new MouseEvent("click", { bubbles: true }));
		expect(dropdown.classList.contains("is-hidden")).toBe(false);
		expect(btn.getAttribute("aria-expanded")).toBe("true");

		const enOption = switcher.querySelectorAll(
			".locale-switcher-dropdown button",
		)[1];
		enOption.dispatchEvent(new MouseEvent("click", { bubbles: true }));
		await wait(0);
		expect(store.setUILocale).toHaveBeenCalledWith("en");
		expect(btn.getAttribute("aria-expanded")).toBe("false");
	});
});

describe("the update notification, evaluated for real", () => {
	beforeEach(() => {
		store.isManaged.mockReturnValue(false);
	});

	test("the permission gate refuses before any request", async () => {
		store.can.mockReturnValue(false);
		await window.PanelChrome.checkForUpdateNotification();
		expect(api.get).not.toHaveBeenCalled();
		expect(showToast).not.toHaveBeenCalled();
	});

	// MGD-05: the toast points at the Updates page — a dead end in managed
	// mode (the nav item is hidden, the page only explains). No request, no
	// toast: the operator channel learns of updates where it acts.
	test("managed mode: no notification points at the dead-end page", async () => {
		store.can.mockReturnValue(true);
		store.isManaged.mockReturnValue(true);
		await window.PanelChrome.checkForUpdateNotification();
		expect(api.get).not.toHaveBeenCalled();
		expect(showToast).not.toHaveBeenCalled();
	});

	test("an available update toasts the version", async () => {
		store.can.mockReturnValue(true);
		api.get.mockResolvedValue({
			success: true,
			data: { update_available: true, latest_version: "0.2.0" },
		});
		await window.PanelChrome.checkForUpdateNotification();
		expect(api.get).toHaveBeenCalledWith("/api/update/info.php");
		expect(showToast).toHaveBeenCalledWith(
			"Update available: version 0.2.0. Visit the Updates page for details.",
			"info",
		);
	});

	test("a failed check fails silently", async () => {
		store.can.mockReturnValue(true);
		api.get.mockRejectedValue(new Error("HTTP 500"));
		await expect(
			window.PanelChrome.checkForUpdateNotification(),
		).resolves.toBeUndefined();
		expect(showToast).not.toHaveBeenCalled();
	});
});

describe("the global search, evaluated for real", () => {
	const input = () => document.getElementById("global-search");
	const results = () => document.getElementById("search-results");

	test("a query under two characters searches nothing", async () => {
		window.PanelChrome.initGlobalSearch();
		input().value = "a";
		input().dispatchEvent(new Event("input", { bubbles: true }));
		await wait(350);
		expect(api.search).not.toHaveBeenCalled();
		expect(results().classList.contains("is-hidden")).toBe(true);
	});

	test("a query of two characters renders the results and shows the dropdown", async () => {
		window.PanelChrome.initGlobalSearch();
		api.search.mockResolvedValue({
			success: true,
			data: {
				results: [
					{
						collection: "news",
						collectionName: "News",
						slug: "hello",
						title: "Hello world",
						date: "2026-12-12",
					},
				],
			},
		});
		input().value = "hello";
		input().dispatchEvent(new Event("input", { bubbles: true }));
		await wait(350);
		expect(api.search).toHaveBeenCalledWith("hello");
		expect(results().classList.contains("is-hidden")).toBe(false);
		const item = results().querySelector(".search-result-item");
		expect(item).not.toBeNull();
		expect(item.dataset.collection).toBe("news");
		expect(item.dataset.slug).toBe("hello");
		expect(results().textContent).toContain("Hello world");

		// A result click navigates to the entry edit view and clears the input.
		item.dispatchEvent(new MouseEvent("click", { bubbles: true }));
		expect(router.navigate).toHaveBeenCalledWith(
			"/collections/news/entries/hello",
		);
		expect(input().value).toBe("");
	});

	test("result rows name published, draft and scheduled statuses", async () => {
		window.PanelChrome.initGlobalSearch();
		api.search.mockResolvedValue({
			success: true,
			data: {
				results: [
					{
						collection: "news",
						collectionName: "News",
						slug: "published",
						title: "Published",
						status: "published",
					},
					{
						collection: "news",
						collectionName: "News",
						slug: "draft",
						title: "Draft",
						status: "draft",
					},
					{
						collection: "news",
						collectionName: "News",
						slug: "scheduled",
						title: "Scheduled",
						status: "scheduled",
					},
				],
			},
		});
		input().value = "status";
		input().dispatchEvent(new Event("input", { bubbles: true }));
		await wait(350);

		const badges = results().querySelectorAll(".entry-status");
		expect(badges).toHaveLength(3);
		expect([...badges].map((badge) => badge.textContent)).toEqual([
			"published",
			"draft",
			"scheduled",
		]);
		expect(badges[0].classList.contains("published")).toBe(true);
		expect(badges[1].classList.contains("draft")).toBe(true);
		expect(badges[2].classList.contains("scheduled")).toBe(true);
	});

	test("a failed search hides the dropdown and logs", async () => {
		window.PanelChrome.initGlobalSearch();
		const errorSpy = jest.spyOn(console, "error").mockImplementation(() => {});
		api.search.mockRejectedValue(new Error("boom"));
		input().value = "hello";
		input().dispatchEvent(new Event("input", { bubbles: true }));
		await wait(350);
		expect(results().classList.contains("is-hidden")).toBe(true);
		expect(errorSpy).toHaveBeenCalled();
		errorSpy.mockRestore();
	});

	test("Ctrl+K focuses, Escape blurs and hides", async () => {
		window.PanelChrome.initGlobalSearch();
		document.dispatchEvent(
			new KeyboardEvent("keydown", { key: "k", ctrlKey: true, bubbles: true }),
		);
		expect(document.activeElement).toBe(input());
		document.dispatchEvent(
			new KeyboardEvent("keydown", { key: "Escape", bubbles: true }),
		);
		expect(document.activeElement).not.toBe(input());
	});
});

describe("the mobile sidebar, evaluated for real", () => {
	test("the toggle action opens and closes the sidebar with its overlay", () => {
		const sidebar = document.querySelector(".sidebar");
		const overlay = document.getElementById("sidebar-overlay");

		registered.get("toggleSidebar")();
		expect(sidebar.classList.contains("open")).toBe(true);
		expect(overlay.style.display).toBe("block");
		expect(document.body.style.overflow).toBe("hidden");

		registered.get("toggleSidebar")();
		expect(sidebar.classList.contains("open")).toBe(false);
		expect(overlay.style.display).toBe("none");
		expect(document.body.style.overflow).toBe("");
	});

	test("a route change closes the sidebar (hashchange + the short delay)", async () => {
		const sidebar = document.querySelector(".sidebar");
		registered.get("toggleSidebar")();
		expect(sidebar.classList.contains("open")).toBe(true);

		global.window.dispatchEvent(new Event("hashchange"));
		await wait(100);
		expect(sidebar.classList.contains("open")).toBe(false);
	});
});