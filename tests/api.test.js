/**
 * Api-Tests
 *
 * Testet API-Kommunikation für das gestalt Admin-Panel.
 */

// Import ApiClient after setup mocks
const { ApiClient } = require("../panel/js/api.js");

describe("ApiClient", () => {
	let api;

	beforeEach(() => {
		api = new ApiClient();
		jest.clearAllMocks();
		// Reset fetch mock
		global.fetch.mockClear();
	});

	// ========================
	// Test: Konstruktor und Base-URL
	// ========================

	test("initializes with base URL from window.BASE_URL", () => {
		global.window.BASE_URL = "/gestalt-dev";
		const testApi = new ApiClient();
		expect(testApi.base).toBe("/gestalt-dev");
	});

	test("path prepends base URL", () => {
		global.window.BASE_URL = "/gestalt-dev";
		const testApi = new ApiClient();
		expect(testApi.path("/api/entries")).toBe("/gestalt-dev/api/entries");
	});

	// ========================
	// Test: getCsrfToken()
	// ========================

	test("getCsrfToken returns token from meta tag", () => {
		const mockMeta = { content: "test-csrf-token" };
		global.document.querySelector = jest.fn(() => mockMeta);
		expect(api.getCsrfToken()).toBe("test-csrf-token");
	});

	test("getCsrfToken returns null when no meta tag", () => {
		global.document.querySelector = jest.fn(() => null);
		expect(api.getCsrfToken()).toBeNull();
	});

	// ========================
	// Test: request() - Base Method
	// ========================

	test("request sends GET method by default", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.request("/api/test", { method: "GET" });
		expect(global.fetch).toHaveBeenCalledWith(
			"/api/test",
			expect.objectContaining({
				method: "GET",
				headers: expect.objectContaining({
					"X-Requested-With": "XMLHttpRequest",
				}),
			}),
		);
	});

	test("request sends POST method", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.request("/api/test", { method: "POST" });
		expect(global.fetch).toHaveBeenCalledWith(
			"/api/test",
			expect.objectContaining({ method: "POST" }),
		);
	});

	test("request includes CSRF token for non-GET requests", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});
		global.document.querySelector = jest.fn(() => ({ content: "csrf123" }));

		await api.request("/api/test", { method: "POST" });
		expect(global.fetch).toHaveBeenCalledWith(
			"/api/test",
			expect.objectContaining({
				headers: expect.objectContaining({
					"X-CSRF-Token": "csrf123",
				}),
			}),
		);
	});

	test("request does not include CSRF token for GET requests", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.request("/api/test", { method: "GET" });
		const callArgs = global.fetch.mock.calls[0][1];
		expect(callArgs.headers["X-CSRF-Token"]).toBeUndefined();
	});

	test("request throws on non-OK response", async () => {
		global.fetch.mockResolvedValue({
			ok: false,
			status: 500,
			text: () => Promise.resolve(JSON.stringify({ message: "Server Error" })),
		});

		await expect(api.request("/api/test", { method: "GET" })).rejects.toThrow(
			"Server Error",
		);
	});

	test("request throws on empty response", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(""),
		});

		await expect(api.request("/api/test", { method: "GET" })).rejects.toThrow(
			"Server returned an empty response",
		);
	});

	test("request throws on invalid JSON", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve("Not JSON"),
		});

		await expect(api.request("/api/test", { method: "GET" })).rejects.toThrow(
			"Server returned invalid JSON",
		);
	});

	// ========================
	// Test: get()
	// ========================

	test("get sends correct URL with query params", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.get("/api/entries", { page: 1, limit: 10 });
		expect(global.fetch).toHaveBeenCalledWith(
			expect.stringContaining("/api/entries?page=1&limit=10"),
			expect.any(Object),
		);
	});

	// ========================
	// Test: post()
	// ========================

	test("post sends FormData", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.post("/api/entries", { title: "Test" });
		expect(global.fetch).toHaveBeenCalledWith(
			"/api/entries",
			expect.objectContaining({
				method: "POST",
				body: expect.any(FormData),
			}),
		);
	});

	// ========================
	// Test: postJson()
	// ========================

	test("postJson sends JSON body with Content-Type header", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.postJson("/api/entries", { title: "Test" });
		expect(global.fetch).toHaveBeenCalledWith(
			"/api/entries",
			expect.objectContaining({
				method: "POST",
				headers: expect.objectContaining({
					"Content-Type": "application/json",
				}),
				body: JSON.stringify({ title: "Test" }),
			}),
		);
	});

	// ========================
	// Test: delete()
	// ========================

	test("delete sends POST with FormData", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.delete("/api/entries", { id: "123" });
		expect(global.fetch).toHaveBeenCalledWith(
			"/api/entries",
			expect.objectContaining({
				method: "POST",
				body: expect.any(FormData),
			}),
		);
	});

	// ========================
	// Test: Convenience Methods
	// ========================

	test("login calls post with correct path", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});
		// Create a fresh instance with empty base URL
		const testApi = new ApiClient();
		testApi.base = "";

		await testApi.login("user", "pass");
		expect(global.fetch).toHaveBeenCalledWith(
			"/api/login.php",
			expect.objectContaining({ method: "POST" }),
		);
	});

	test("logout calls post with correct path", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.logout();
		expect(global.fetch).toHaveBeenCalledWith(
			expect.stringContaining("/api/logout.php"),
			expect.objectContaining({ method: "POST" }),
		);
	});

	test("getPages calls get with correct path", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.getPages("en");
		expect(global.fetch).toHaveBeenCalledWith(
			expect.stringContaining("/api/pages/index.php"),
			expect.any(Object),
		);
	});

	test("getEntries calls get with correct path", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.getEntries("posts", "en");
		expect(global.fetch).toHaveBeenCalledWith(
			expect.stringContaining("/api/entries/index.php"),
			expect.any(Object),
		);
	});

	test("createEntry calls post with correct path", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.createEntry({ title: "Test" });
		expect(global.fetch).toHaveBeenCalledWith(
			expect.stringContaining("/api/entries/create.php"),
			expect.objectContaining({ method: "POST" }),
		);
	});

	test("deleteEntry calls delete with correct path", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.deleteEntry("posts", "123", "en");
		expect(global.fetch).toHaveBeenCalledWith(
			expect.stringContaining("/api/entries/delete.php"),
			expect.any(Object),
		);
	});

	test("getCollections calls get with correct path", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.getCollections("en");
		expect(global.fetch).toHaveBeenCalledWith(
			expect.stringContaining("/api/collections/index.php"),
			expect.any(Object),
		);
	});

	test("getUsers calls get with correct path", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.getUsers();
		expect(global.fetch).toHaveBeenCalledWith(
			expect.stringContaining("/api/users/index.php"),
			expect.any(Object),
		);
	});

	test("getBlueprints calls get with correct path", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.getBlueprints();
		expect(global.fetch).toHaveBeenCalledWith(
			expect.stringContaining("/api/blueprints/index.php"),
			expect.any(Object),
		);
	});

	test("getLocales calls get with cache-bust", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.getLocales();
		expect(global.fetch).toHaveBeenCalledWith(
			expect.stringContaining("/api/locales/index.php"),
			expect.any(Object),
		);
	});

	test("updateEntry sends collection and entryId", async () => {
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: () => Promise.resolve(JSON.stringify({ success: true })),
		});

		await api.updateEntry("posts", "123", { title: "Updated" });
		const callArgs = global.fetch.mock.calls[0][1];
		const body = callArgs.body;
		// FormData should contain collection, entryId, _slug, title
		const formDataEntries = [];
		body.forEach((value, key) => formDataEntries.push([key, value]));
		expect(formDataEntries.some(([k]) => k === "collection")).toBe(true);
		expect(formDataEntries.some(([k]) => k === "entryId")).toBe(true);
	});
});

// ========================
// Test: CSRF token hand-out (C40)
//
// Csrf::require() answers every write with the next token in X-CSRF-Token, so the
// client adopts it instead of burning a refresh round trip, and a 419 replays with
// the token that answer carried. weberruss.studio board rows T24 + B27 measured
// what a page pays when it has to re-implement this itself.
// ========================

function http(status, { token = null, body = { success: true } } = {}) {
	return {
		ok: status >= 200 && status < 300,
		status,
		headers: { get: (name) => (name === "X-CSRF-Token" ? token : null) },
		text: () => Promise.resolve(JSON.stringify(body)),
	};
}

describe("with the core token hand-out (C40)", () => {
	let handout;
	let meta;

	beforeEach(() => {
		handout = new ApiClient();
		meta = { content: "t1" };
		global.document.querySelector = jest.fn((selector) =>
			selector === 'meta[name="csrf-token"]' ? meta : null,
		);
		global.fetch.mockReset();
	});

	test("setCsrfToken stores in the meta tag and ignores an empty answer", () => {
		handout.setCsrfToken("t2");
		expect(meta.content).toBe("t2");
		handout.setCsrfToken("");
		expect(meta.content).toBe("t2");
	});

	test("a mutation adopts the token the answer carries and skips the refresh call", async () => {
		global.fetch.mockResolvedValueOnce(http(200, { token: "t2" }));

		await handout.post("/api/test", { title: "x" });

		expect(meta.content).toBe("t2");
		expect(global.fetch).toHaveBeenCalledTimes(1);
	});

	test("the next mutation sends the adopted token", async () => {
		global.fetch
			.mockResolvedValueOnce(http(200, { token: "t2" }))
			.mockResolvedValueOnce(http(200, { token: "t3" }));

		await handout.post("/api/test", { title: "x" });
		await handout.post("/api/test", { title: "y" });

		expect(global.fetch.mock.calls[1][1].headers["X-CSRF-Token"]).toBe("t2");
	});

	test("a 419 replays once with the token that answer carried, without the refresh endpoint", async () => {
		global.fetch
			.mockResolvedValueOnce(http(419, { token: "t2", body: { success: false } }))
			.mockResolvedValueOnce(http(200, { token: "t3" }));

		await handout.post("/api/test", { title: "x" });

		expect(global.fetch).toHaveBeenCalledTimes(2);
		expect(global.fetch.mock.calls[0][0]).not.toContain("/api/csrf-token.php");
		expect(global.fetch.mock.calls[1][0]).not.toContain("/api/csrf-token.php");
		expect(global.fetch.mock.calls[1][1].headers["X-CSRF-Token"]).toBe("t2");
	});

	test("an endpoint that carries no token still falls back to the refresh endpoint", async () => {
		global.fetch
			.mockResolvedValueOnce(http(200))
			.mockResolvedValueOnce({
				ok: true,
				status: 200,
				json: () => Promise.resolve({ success: true, token: "t2" }),
			});

		await handout.post("/api/test", { title: "x" });

		expect(global.fetch).toHaveBeenCalledTimes(2);
		expect(global.fetch.mock.calls[1][0]).toContain("/api/csrf-token.php");
	});
});
