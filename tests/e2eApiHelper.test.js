jest.mock("@playwright/test", () => ({ request: { newContext: jest.fn() } }));

const { withToken } = require("./e2e/lib/api");

function http(status, { token = null, body = { success: true } } = {}) {
	return {
		status: () => status,
		headers: {
			get: (name) => (name === "X-CSRF-Token" ? token : null),
		},
		json: () => Promise.resolve(body),
	};
}

function context() {
	return {
		get: jest.fn(() => Promise.resolve(http(200, { body: { token: "initial" } }))),
		post: jest.fn(),
		delete: jest.fn(),
	};
}

describe("E2E API CSRF helper", () => {
	test("an automatically fetched token is replayed once with the 419 hand-out", async () => {
		const ctx = context();
		ctx.delete
			.mockResolvedValueOnce(
				http(419, { token: "replacement", body: { success: false } }),
			)
			.mockResolvedValueOnce(http(200, { token: "next" }));
		const api = withToken(ctx);

		const result = await api.del("/api/entries/delete.php", { entryId: "1" });

		expect(result.status).toBe(200);
		expect(ctx.delete).toHaveBeenCalledTimes(2);
		expect(ctx.delete.mock.calls[0][1].headers["X-CSRF-Token"]).toBe("initial");
		expect(ctx.delete.mock.calls[1][1].headers["X-CSRF-Token"]).toBe("replacement");
		expect(ctx.get).toHaveBeenCalledTimes(1);
	});

	test("a 419 without a hand-out refreshes the token before the single replay", async () => {
		const ctx = context();
		ctx.get
			.mockResolvedValueOnce(http(200, { body: { token: "initial" } }))
			.mockResolvedValueOnce(http(200, { body: { token: "refreshed" } }));
		ctx.post
			.mockResolvedValueOnce(http(419, { body: { success: false } }))
			.mockResolvedValueOnce(http(200, { token: "next" }));
		const api = withToken(ctx);

		const result = await api.post("/api/entries/create.php", { title: "x" });

		expect(result.status).toBe(200);
		expect(ctx.post).toHaveBeenCalledTimes(2);
		expect(ctx.get).toHaveBeenCalledTimes(2);
		expect(ctx.post.mock.calls[1][1].headers["X-CSRF-Token"]).toBe("refreshed");
	});

	test("an explicitly supplied token is not retried", async () => {
		const ctx = context();
		ctx.post.mockResolvedValue(http(419, { body: { success: false } }));
		const api = withToken(ctx);

		const result = await api.post("/api/entries/update.php", { title: "x" }, {
			token: "single-use",
		});

		expect(result.status).toBe(419);
		expect(ctx.post).toHaveBeenCalledTimes(1);
		expect(ctx.get).not.toHaveBeenCalled();
	});

	test("noCsrf requests keep their existing header contract", async () => {
		const ctx = context();
		ctx.post.mockResolvedValue(http(200));
		const api = withToken(ctx);

		await api.post("/api/mcp.php", { jsonrpc: "2.0" }, { noCsrf: true });

		expect(ctx.get).not.toHaveBeenCalled();
		expect(ctx.post.mock.calls[0][1].headers["X-CSRF-Token"]).toBeUndefined();
	});
});
