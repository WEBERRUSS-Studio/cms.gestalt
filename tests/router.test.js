/**
 * Router-Tests
 *
 * Testet client-side Routing für das gestalt Admin-Panel.
 */

// Import router after mocking (setup.js already mocks window.location)
const fs = require("fs");
const path = require("path");
const { Router } = require("../panel/js/router.js");

describe("Router", () => {
	let router;

	beforeEach(() => {
		// Reset hash before each test
		global.window.location.hash = "";
		router = new Router();
		jest.clearAllMocks();
	});

	// ========================
	// Test: Route-Registration
	// ========================

	test("register adds route", () => {
		const handler = jest.fn();
		router.register("/pages", handler);
		expect(router.routes.length).toBe(1);
		expect(router.routes[0].pattern).toBe("/pages");
	});

	test("register creates regex from pattern", () => {
		const handler = jest.fn();
		router.register("/pages/:slug", handler);
		expect(router.routes[0].regex).toBeInstanceOf(RegExp);
		// Test that the regex matches
		expect("/pages/about".match(router.routes[0].regex)).toBeTruthy();
	});

	test("register creates regex for parameterized route", () => {
		const handler = jest.fn();
		router.register("/entries/:id", handler);
		expect("/entries/123".match(router.routes[0].regex)).toBeTruthy();
		expect("/entries/abc".match(router.routes[0].regex)).toBeTruthy();
	});

	test("register does not match across slashes", () => {
		const handler = jest.fn();
		router.register("/pages/:slug", handler);
		// The regex should not match paths with additional segments
		expect("/pages/foo/bar".match(router.routes[0].regex)).toBeFalsy();
	});

	// ========================
	// Test: navigate()
	// ========================

	test("navigate sets hash", () => {
		router.navigate("/pages");
		expect(global.window.location.hash).toBe("#/pages");
	});

	test("navigate does not double-hash", () => {
		router.navigate("#/pages");
		expect(global.window.location.hash).toBe("#/pages");
	});

	// ========================
	// Test: getCurrentPath()
	// ========================

	test("getCurrentPath returns hash without #", () => {
		global.window.location.hash = "#/pages";
		expect(router.getCurrentPath()).toBe("/pages");
	});

	test("getCurrentPath returns slash for empty hash", () => {
		global.window.location.hash = "";
		expect(router.getCurrentPath()).toBe("/");
	});

	test("getCurrentPath handles complex paths", () => {
		global.window.location.hash = "#/collections/posts/123";
		expect(router.getCurrentPath()).toBe("/collections/posts/123");
	});

	// ========================
	// Test: handleRoute()
	// ========================

	test("handleRoute matches exact route", async () => {
		const handler = jest.fn();
		router.register("/pages", handler);
		global.window.location.hash = "#/pages";
		await router.handleRoute();
		expect(handler).toHaveBeenCalled();
	});

	test("handleRoute matches parameterized route", async () => {
		const handler = jest.fn();
		router.register("/pages/:slug", handler);
		global.window.location.hash = "#/pages/about";
		await router.handleRoute();
		expect(handler).toHaveBeenCalledWith({ slug: "about" });
	});

	test("handleRoute does not match non-existent route", async () => {
		const handler = jest.fn();
		router.register("/pages", handler);
		global.window.location.hash = "#/nonexistent";
		await router.handleRoute();
		expect(handler).not.toHaveBeenCalled();
	});

	test("handleRoute does not re-fire for same path", async () => {
		const handler = jest.fn();
		router.register("/pages", handler);
		global.window.location.hash = "#/pages";
		await router.handleRoute();
		await router.handleRoute(); // Should not fire again
		expect(handler).toHaveBeenCalledTimes(1);
	});

	test("handleRoute catches and logs route errors", async () => {
		const handler = jest.fn(() => {
			throw new Error("Route error");
		});
		router.register("/pages", handler);
		global.window.location.hash = "#/pages";
		// Should not throw
		await router.handleRoute();
		expect(console.error).toHaveBeenCalled();
	});

	test("handleRoute calls handler with correct params", async () => {
		const handler = jest.fn();
		router.register("/collections/:name/entries/:id", handler);
		global.window.location.hash = "#/collections/posts/entries/123";
		await router.handleRoute();
		expect(handler).toHaveBeenCalledWith({ name: "posts", id: "123" });
	});

	// ========================
	// Test: start() and refresh()
	// ========================

	test("start calls handleRoute", async () => {
		const handler = jest.fn();
		router.register("/pages", handler);
		global.window.location.hash = "#/pages";
		router.start();
		expect(handler).toHaveBeenCalled();
	});

	test("refresh re-routes after resetting currentPath", async () => {
		const handler = jest.fn();
		router.register("/pages", handler);
		global.window.location.hash = "#/pages";

		// First route
		await router.handleRoute();
		expect(handler).toHaveBeenCalledTimes(1);

		// Refresh should re-fire
		await router.refresh();
		expect(handler).toHaveBeenCalledTimes(2);
	});

	// ========================
	// Test: Multiple Routes
	// ========================

	test("handleRoute matches first matching route", async () => {
		const handler1 = jest.fn();
		const handler2 = jest.fn();
		router.register("/pages", handler1);
		router.register("/pages/:slug", handler2);
		global.window.location.hash = "#/pages";
		await router.handleRoute();
		expect(handler1).toHaveBeenCalled();
		expect(handler2).not.toHaveBeenCalled();
	});

	test("handleRoute tries all routes until match", async () => {
		const handler1 = jest.fn();
		const handler2 = jest.fn();
		router.register("/pages", handler1);
		router.register("/pages/:slug", handler2);
		global.window.location.hash = "#/pages/about";
		await router.handleRoute();
		expect(handler1).not.toHaveBeenCalled();
		expect(handler2).toHaveBeenCalledWith({ slug: "about" });
	});
});

// ========================
// Test: the no-match state (PANELUI-17, issue #520)
// ========================

describe("Router — the no-match state", () => {
	// tests/setup.js mocks document.getElementById to null; the view renders
	// into a real content-area (the house restoration — the wizard spec
	// carries the shape).
	const proto = Object.getPrototypeOf(document);
	global.document.getElementById = (id) => proto.getElementById.call(document, id);
	global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
	global.document.querySelectorAll = (sel) =>
		proto.querySelectorAll.call(document, sel);

	let router;
	let contentArea;
	let originalT;

	beforeEach(() => {
		global.window.location.hash = "";
		router = new Router();
		contentArea = document.createElement("div");
		contentArea.id = "content-area";
		contentArea.setAttribute("tabindex", "-1");
		document.body.appendChild(contentArea);
		// The stub is predictable: the keys echo, the hint carries its
		// path — the assertions pin the wiring, not the copy.
		originalT = window.i18n.t;
		window.i18n.t = jest.fn((key, params = {}) =>
			key === "route.not_found_hint"
				? `No panel route matches "${params.path}".`
				: key,
		);
	});

	afterEach(() => {
		window.i18n.t = originalT;
		contentArea.remove();
	});

	test("an unknown hash renders the not-found view, naming the path", async () => {
		const handler = jest.fn();
		router.register("/pages", handler);
		global.window.location.hash = "#/nonexistent-zone-xyz";
		await router.handleRoute();
		expect(handler).not.toHaveBeenCalled();
		expect(contentArea.innerHTML).toContain("route.not_found");
		expect(contentArea.innerHTML).toContain(
			'No panel route matches "/nonexistent-zone-xyz".',
		);
		const home = contentArea.querySelector('a[href="#/dashboard"]');
		expect(home).not.toBeNull();
		expect(home.textContent).toBe("managed.back_to_dashboard");
		// The view takes focus like every matched route.
		expect(document.activeElement).toBe(contentArea);
	});

	test("the not-found view replaces the previous view", async () => {
		router.register("/pages", jest.fn());
		contentArea.innerHTML = "<p>the stale view</p>";
		global.window.location.hash = "#/nonexistent-zone-xyz";
		await router.handleRoute();
		expect(contentArea.innerHTML).not.toContain("the stale view");
	});

	test("the path rides as text — the view is XSS-safe by construction", async () => {
		router.register("/pages", jest.fn());
		global.window.location.hash = '#/zone/<img src=x onerror="alert(1)">';
		await router.handleRoute();
		// No element was born from the payload — the browser's hash
		// encoding rides into the text as text.
		expect(contentArea.querySelector("img")).toBeNull();
		expect(contentArea.innerHTML).not.toContain("<img");
		expect(contentArea.textContent).toContain("/zone/");
		expect(contentArea.textContent).toContain("%3Cimg");
	});

	test("the view's keys ride the catalog in both languages", () => {
		// The view speaks three keys — two new, one reused (the home label).
		const catalog = (lang) =>
			JSON.parse(
				fs.readFileSync(
					path.join(__dirname, "..", "panel", "translations", `${lang}.json`),
					"utf8",
				),
			);
		const en = catalog("en");
		const de = catalog("de");
		for (const key of [
			"route.not_found",
			"route.not_found_hint",
			"managed.back_to_dashboard",
		]) {
			expect(typeof en[key]).toBe("string");
			expect(en[key].length).toBeGreaterThan(0);
			expect(typeof de[key]).toBe("string");
			expect(de[key].length).toBeGreaterThan(0);
		}
	});
});
