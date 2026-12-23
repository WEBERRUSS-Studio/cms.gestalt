/**
 * QUALITY-23 — the 401 that follows the panel's own logout is not an error.
 *
 * Measured, not invented: the E2E suite's zero-console-error guard tripped on
 * `tests/e2e/specs/01-auth.spec.js:109` (CI run 5354, job 25474) because boot had
 * a locale read in flight when the test clicked logout. The server answered its
 * ordinary 401 JSON; the client turned that into two `console.error` lines (its
 * own and the caller's catch) and a login redirect that competes with the logout
 * in progress. In CI that is a flake, in a browser it is what devtools shows
 * after every logout with a slow boot.
 */

const { ApiClient } = require("../panel/js/api.js");

const jsonResponse = (status, body) => ({
	ok: status >= 200 && status < 300,
	status,
	headers: { get: () => "" },
	text: () => Promise.resolve(JSON.stringify(body)),
});

// The CSRF refresh the client fires after every state-changing answer.
const csrfResponse = () => ({
	ok: true,
	status: 200,
	json: () => Promise.resolve({ token: "fresh-token" }),
});

const unauthenticated = () =>
	jsonResponse(401, { success: false, message: "Authentication required." });

describe("the 401 that follows the panel's own logout", () => {
	let api, consoleError;

	beforeEach(() => {
		api = new ApiClient();
		window.api = api;
		jest.clearAllMocks();
		window.showLogin = jest.fn();
		window.sessionStorage.clear();
		consoleError = jest.spyOn(console, "error").mockImplementation(() => {});
	});

	afterEach(() => consoleError.mockRestore());

	test("a read left in flight resolves with the server's answer and logs nothing", async () => {
		global.fetch
			.mockResolvedValueOnce(jsonResponse(200, { success: true })) // the logout
			.mockResolvedValueOnce(csrfResponse()) // the client's CSRF refresh
			.mockResolvedValueOnce(unauthenticated()); // the racing read

		await api.logout();
		const res = await api.request("/api/locales.php", { method: "GET" });

		expect(res).toEqual(
			expect.objectContaining({ success: false, message: "Authentication required." })
		);
		expect(consoleError).not.toHaveBeenCalled();
		// The panel is already on its way to the login screen; a second redirect
		// is what competes with the logout the user asked for.
		expect(global.router.navigate).not.toHaveBeenCalled();
		expect(window.showLogin).not.toHaveBeenCalled();
	});

	test("the same 401 without a deliberate logout shows the login", async () => {
		global.fetch.mockResolvedValue(unauthenticated());

		await expect(api.request("/api/locales.php", { method: "GET" })).rejects.toThrow(
			"Unauthorized"
		);
		expect(window.showLogin).toHaveBeenCalled();
		expect(global.router.navigate).not.toHaveBeenCalled();
		expect(consoleError).toHaveBeenCalled();
	});

	test("the quiet path is per client — a new session is not silently muted", async () => {
		global.fetch
			.mockResolvedValueOnce(jsonResponse(200, { success: true }))
			.mockResolvedValueOnce(csrfResponse())
			.mockResolvedValueOnce(unauthenticated());

		await api.logout();

		const afterRelogin = new ApiClient();
		await expect(afterRelogin.request("/api/locales.php", { method: "GET" })).rejects.toThrow(
			"Unauthorized"
		);
	});
});
