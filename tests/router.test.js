/**
 * Router-Tests
 *
 * Testet client-side Routing für das gestalt Admin-Panel.
 */

// Import router after mocking (setup.js already mocks window.location)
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
