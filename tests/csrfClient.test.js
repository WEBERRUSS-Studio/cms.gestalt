/**
 * panelCsrf - the shared CSRF token client (C40).
 *
 * A CSRF token is single-use server-side (Csrf::validate() deletes what validated), so
 * a page that posts a token itself writes once per render unless it takes the token the
 * answer hands out. Nine extension settings doors had each re-implemented that in the
 * weberruss.studio snapshot (board rows T24 + B27). This module is the one client half
 * of the contract; the endpoint half is Csrf::require(), which answers every write with
 * the next token in X-CSRF-Token.
 *
 * The chain below is the one B27 measured per door: w1 (the rendered token), spent
 * (the same token again), replay (the token the 419 answer carried).
 */

require("../panel/js/csrf.js");

function answer(status, issued) {
	return {
		status,
		headers: {
			get: (name) => (name === "X-CSRF-Token" ? issued : null),
		},
	};
}

function postedToken(callIndex) {
	return global.fetch.mock.calls[callIndex][1].body.get("_csrf_token");
}

function heldToken() {
	const meta = document.querySelector('meta[name="csrf-token"]');
	return meta ? meta.content : null;
}

describe("panelCsrf", () => {
	beforeEach(() => {
		document.head.innerHTML = '<meta name="csrf-token" content="t1">';
		global.fetch = jest.fn();
	});

	test("posts the token the page currently holds", async () => {
		global.fetch.mockResolvedValueOnce(answer(200, "t2"));

		await window.panelCsrf.post("/extensions/password/api.php", new FormData());

		expect(global.fetch).toHaveBeenCalledTimes(1);
		expect(postedToken(0)).toBe("t1");
	});

	test("three writes from one render each carry the token the last answer handed out", async () => {
		global.fetch
			.mockResolvedValueOnce(answer(200, "t2"))
			.mockResolvedValueOnce(answer(200, "t3"))
			.mockResolvedValueOnce(answer(200, "t4"));

		for (let write = 0; write < 3; write++) {
			await window.panelCsrf.post("/api/x", new FormData());
		}

		expect([postedToken(0), postedToken(1), postedToken(2)]).toEqual(["t1", "t2", "t3"]);
		expect(heldToken()).toBe("t4");
	});

	test("a 419 is replayed once with the token that answer carried", async () => {
		global.fetch
			.mockResolvedValueOnce(answer(419, "t2"))
			.mockResolvedValueOnce(answer(200, "t3"));

		const response = await window.panelCsrf.post("/api/x", new FormData());

		expect(response.status).toBe(200);
		expect(global.fetch).toHaveBeenCalledTimes(2);
		expect(postedToken(1)).toBe("t2");
		expect(heldToken()).toBe("t3");
	});

	test("the replay happens once, never twice", async () => {
		global.fetch.mockResolvedValue(answer(419, "t2"));

		const response = await window.panelCsrf.post("/api/x", new FormData());

		expect(response.status).toBe(419);
		expect(global.fetch).toHaveBeenCalledTimes(2);
	});

	test("an answer without a token leaves the held token alone", async () => {
		global.fetch.mockResolvedValueOnce(answer(200, null));

		await window.panelCsrf.post("/api/x", new FormData());

		expect(heldToken()).toBe("t1");
	});

	test("a reused form never carries two tokens", async () => {
		global.fetch
			.mockResolvedValueOnce(answer(419, "t2"))
			.mockResolvedValueOnce(answer(200, "t3"));
		const form = new FormData();
		form.append("action", "save");

		await window.panelCsrf.post("/api/x", form);

		expect(global.fetch.mock.calls[1][1].body.getAll("_csrf_token")).toEqual(["t2"]);
		expect(global.fetch.mock.calls[1][1].body.get("action")).toBe("save");
	});

	test("a page without a meta tag posts no token and does not throw", async () => {
		document.head.innerHTML = "";
		global.fetch.mockResolvedValue(answer(419, null));

		const response = await window.panelCsrf.post("/api/x", {});

		expect(global.fetch).toHaveBeenCalledTimes(2);
		expect(postedToken(0)).toBeNull();
		expect(postedToken(1)).toBeNull();
		expect(response.status).toBe(419);
	});

	test("options.action adds the action field", async () => {
		global.fetch.mockResolvedValueOnce(answer(200, "t2"));

		await window.panelCsrf.post("/api/x", { value: "on" }, { action: "save" });

		const body = global.fetch.mock.calls[0][1].body;
		expect(body.get("action")).toBe("save");
		expect(body.get("value")).toBe("on");
	});
});
