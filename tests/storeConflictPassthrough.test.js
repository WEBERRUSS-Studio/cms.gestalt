/**
 * Decision 0063 — the 409 survives the store layer.
 *
 * The store slices used to drop every failed result into {success:false,
 * message} — a conflict became a toast sentence. The 409 carries the decided
 * payload (conflict_fields, the fresh claim); the save flow needs it to offer
 * the dialog. These tests pin the passthrough for both write doors and the
 * negative: every other failure keeps its old shape.
 */

const { Store } = require("../panel/js/store.js");

const TOKEN_A = "a".repeat(64);
const TOKEN_B = "b".repeat(64);
const FV_A = { title: "f".repeat(64) };
const FV_B = { title: "e".repeat(64) };

/** The Error api.js's request() throws for a non-OK answer (0063: .body). */
function httpError(status, body) {
	const err = new Error(body?.message || "Request failed");
	err.status = status;
	err.body = body;
	return err;
}

function conflictBody(fields) {
	return {
		success: false,
		message: "Save conflict: someone else saved this record first.",
		errors: { fields },
		conflict_fields: fields,
		current: { title: "theirs" },
		version: TOKEN_B,
		field_versions: FV_B,
	};
}

function apiStub() {
	return new Proxy(
		{},
		{
			get(target, prop) {
				if (!(prop in target)) {
					target[prop] = jest.fn(async () => ({ success: true, message: "ok", data: {} }));
				}
				return target[prop];
			},
		},
	);
}

describe("a 409 rides through the store layers (updateEntry / updatePage)", () => {
	let store;
	let api;

	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
		jest.spyOn(store, "loadCollection").mockResolvedValue(null);
	});

	test("updateEntry: the conflict payload reaches the caller", async () => {
		api.updateEntry = jest.fn(async () => {
			throw httpError(409, conflictBody(["title"]));
		});

		const result = await store.updateEntry("news", "e1", { title: "mine" });

		expect(result.success).toBe(false);
		expect(result.status).toBe(409);
		expect(result.conflict).toEqual({
			fields: ["title"],
			current: { title: "theirs" },
			version: TOKEN_B,
			field_versions: FV_B,
		});
	});

	test("updatePage: the conflict payload reaches the caller", async () => {
		api.updatePage = jest.fn(async () => {
			throw httpError(409, conflictBody(["content", "blocks"]));
		});

		const result = await store.updatePage("home", { title: "mine" });

		expect(result.success).toBe(false);
		expect(result.status).toBe(409);
		expect(result.conflict.fields).toEqual(["content", "blocks"]);
		expect(result.conflict.version).toBe(TOKEN_B);
	});

	test("a non-409 failure keeps the old shape (no conflict key)", async () => {
		api.updateEntry = jest.fn(async () => {
			throw httpError(422, { success: false, message: "Validation failed", errors: { title: ["required"] } });
		});

		const result = await store.updateEntry("news", "e1", { title: "" });

		expect(result).toEqual({ success: false, message: "Validation failed" });
		expect(result.conflict).toBeUndefined();
	});

	test("a 409-shaped body without conflict_fields is not a conflict", async () => {
		// The guard reads conflict_fields — a 409 that somehow lacks it stays
		// the old failure shape rather than handing the flow an empty dialog.
		api.updatePage = jest.fn(async () => {
			throw httpError(409, { success: false, message: "Conflict" });
		});

		const result = await store.updatePage("home", { title: "mine" });

		expect(result.success).toBe(false);
		expect(result.conflict).toBeUndefined();
	});
});
