/**
 * PANELUI-19 — session-expiry return storage and route validation.
 *
 * The return value is data from the current hash, never a navigation URL. It is
 * remembered only for a real 401 and accepted only when it matches a registered
 * internal panel route; every other value becomes the dashboard.
 */

const { ApiClient } = require("../panel/js/api.js");
const { Router } = require("../panel/js/router.js");

beforeEach(() => {
	window.sessionStorage.clear();
	window.location.hash = "";
	window.api.sessionExpired = false;
});

test("the expiry return survives a reload and is consumed once", () => {
	const client = new ApiClient();
	window.location.hash = "#/pages/impressum?locale=de";

	expect(client.rememberSessionReturn()).toBe(true);
	expect(client.consumeSessionReturn()).toBe("/pages/impressum?locale=de");
	expect(client.consumeSessionReturn()).toBeNull();
});

test("only registered internal panel routes are valid return targets", () => {
	const router = new Router();
	router.register("/pages/:slug", jest.fn());
	router.register("/dashboard", jest.fn());

	expect(router.validatedReturnPath("/pages/impressum?locale=de")).toBe(
		"/pages/impressum?locale=de",
	);
	expect(router.validatedReturnPath("/pages/my%20page")).toBe("/pages/my%20page");
	for (const target of [
		"/not-registered",
		"https://example.invalid/",
		"//example.invalid/",
		"javascript:alert(1)",
		"/pages/../secret",
		"/pages/%2e%2e/secret",
		"/pages/%2Fsecret",
		"/pages/impressum\\@example.invalid",
		"/pages/impressum%5c@example.invalid",
	]) {
		expect(router.validatedReturnPath(target)).toBe("/dashboard");
	}
});

test("replacing the return route does not emit a hashchange navigation", () => {
	const router = new Router();
	const replaceState = jest
		.spyOn(window.history, "replaceState")
		.mockImplementation(() => {});

	router.replaceCurrentPath("/dashboard");

	expect(replaceState).toHaveBeenCalledWith(null, "", "#/dashboard");
	replaceState.mockRestore();
});
