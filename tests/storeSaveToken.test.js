/**
 * Decision 0063 — the save path's version contract (store seam).
 *
 * The write doors require the version pair the record was loaded with. The
 * store owns the claim: updateEntry/updatePage attach it from the loaded
 * record (currentEntry/currentPage) and refresh it from the success response,
 * so the next save — explicit or autosave — claims the state THIS save
 * produced instead of conflicting with its own writer.
 *
 * Pins: the claim travels when it exists, is absent when the record carries
 * none (a record loaded before the contract; the endpoint's 400 sends the
 * editor to reload), and the refresh reads the response's fresh pair.
 */

const { Store } = require("../panel/js/store.js");

const TOKEN_A = "a".repeat(64);
const TOKEN_B = "b".repeat(64);
const TOKEN_C = "c".repeat(64);
const TOKEN_D = "d".repeat(64);
const FV_A = { title: "f".repeat(64) };
const FV_B = { title: "e".repeat(64) };
const FV_C = { title: "d".repeat(64) };
const FV_D = { title: "c".repeat(64) };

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

function httpError(status, body) {
	const err = new Error(body?.message || "Request failed");
	err.status = status;
	err.body = body;
	err.errors = body?.errors || null;
	err.fieldErrors = body?.fieldErrors || null;
	return err;
}

describe("the entry save carries the version claim (updateEntry)", () => {
	let store;
	let api;

	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
		store.update({ currentLocale: "de" });
		jest.spyOn(store, "loadCollection").mockResolvedValue(null);
	});

	test("a loaded record's claim rides the payload", async () => {
		store.update({ currentEntry: { id: "e1", version: TOKEN_A, field_versions: FV_A } });
		api.updateEntry = jest.fn(async () => ({ success: true, data: { data: {} } }));

		await store.updateEntry("news", "e1", { title: "y" });

		expect(api.updateEntry).toHaveBeenCalledWith("news", "e1", {
			title: "y",
			locale: "de",
			version: TOKEN_A,
			field_versions: FV_A,
		});
	});

	test("a record without a claim sends none (the endpoint answers the defined 400)", async () => {
		store.update({ currentEntry: { id: "e1" } });
		api.updateEntry = jest.fn(async () => ({ success: true, data: { data: {} } }));

		await store.updateEntry("news", "e1", { title: "y" });

		const payload = api.updateEntry.mock.calls[0][2];
		expect(payload.version).toBeUndefined();
		expect(payload.field_versions).toBeUndefined();
	});

	test("a successful save refreshes the claim from the response", async () => {
		store.update({ currentEntry: { id: "e1", version: TOKEN_A, field_versions: FV_A } });
		api.updateEntry = jest.fn(async () => ({
			success: true,
			data: { data: { version: TOKEN_B, field_versions: FV_B } },
		}));

		await store.updateEntry("news", "e1", { title: "y" });

		expect(store.get("currentEntry").version).toBe(TOKEN_B);
		expect(store.get("currentEntry").field_versions).toEqual(FV_B);
		// The refreshed record keeps everything else the load carried.
		expect(store.get("currentEntry").id).toBe("e1");
	});

	test("a response without a fresh pair leaves the loaded claim untouched", async () => {
		store.update({ currentEntry: { id: "e1", version: TOKEN_A, field_versions: FV_A } });
		api.updateEntry = jest.fn(async () => ({ success: true, data: { data: {} } }));

		await store.updateEntry("news", "e1", { title: "y" });

		expect(store.get("currentEntry").version).toBe(TOKEN_A);
	});
});

describe("bulk entry updates use the selected record's claim", () => {
	let store;
	let api;

	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
		store.update({
			currentLocale: "de",
			currentEntry: { id: "other", version: TOKEN_D, field_versions: FV_D },
			entries: [
				{ id: "2026-01-01.e1", base_id: "e1", version: TOKEN_A, field_versions: FV_A },
				{ id: "e2", version: TOKEN_C, field_versions: FV_C },
			],
		});
		jest.spyOn(store, "loadCollection").mockResolvedValue(null);
	});

	test("each selected record supplies its own version pair", async () => {
		api.updateEntry = jest.fn(async () => ({ success: true, data: { data: {} } }));

		await store.updateEntry("news", "e1", { status: "published" }, { claimFromList: true });
		await store.updateEntry("news", "e2", { status: "draft" }, { claimFromList: true });

		expect(api.updateEntry.mock.calls[0][2]).toMatchObject({
			status: "published",
			version: TOKEN_A,
			field_versions: FV_A,
		});
		expect(api.updateEntry.mock.calls[1][2]).toMatchObject({
			status: "draft",
			version: TOKEN_C,
			field_versions: FV_C,
		});
	});

	test("a successful write refreshes only that record for the next save", async () => {
		api.updateEntry = jest
			.fn()
			.mockResolvedValueOnce({
				success: true,
				data: { data: { version: TOKEN_B, field_versions: FV_B } },
			})
			.mockResolvedValueOnce({ success: true, data: { data: {} } });

		await store.updateEntry("news", "e1", { status: "published" }, { claimFromList: true });

		expect(store.get("entries")[0].version).toBe(TOKEN_B);
		expect(store.get("entries")[0].field_versions).toEqual(FV_B);
		expect(store.get("entries")[1].version).toBe(TOKEN_C);
		expect(store.get("currentEntry").version).toBe(TOKEN_D);

		await store.updateEntry("news", "e1", { status: "draft" }, { claimFromList: true });
		expect(api.updateEntry.mock.calls[1][2]).toMatchObject({
			version: TOKEN_B,
			field_versions: FV_B,
		});
	});

	test("only a bulk save prefers the list claim over a stale editor record", async () => {
		store.update({
			currentEntry: { id: "e1", version: TOKEN_D, field_versions: FV_D },
		});
		api.updateEntry = jest.fn(async () => ({ success: true, data: { data: {} } }));

		await store.updateEntry("news", "e1", { title: "editor save" });
		await store.updateEntry("news", "e1", { status: "published" }, { claimFromList: true });

		expect(api.updateEntry.mock.calls[0][2].version).toBe(TOKEN_D);
		expect(api.updateEntry.mock.calls[1][2]).toMatchObject({
			version: TOKEN_A,
			field_versions: FV_A,
		});
	});
});

describe("globals saves use their own loaded singleton claim", () => {
	let store;
	let api;

	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
		store.update({
			currentLocale: "en",
			currentEntry: { id: "editor", version: TOKEN_D, field_versions: FV_D },
		});
		jest.spyOn(store, "loadCollection").mockResolvedValue(null);
	});

	test("each globals card supplies its own claim without touching the editor record", async () => {
		store.setGlobalsEntry("site", { id: "globals", version: TOKEN_A, field_versions: FV_A });
		store.setGlobalsEntry("footer", { id: "globals", version: TOKEN_C, field_versions: FV_C });
		api.updateEntry = jest.fn(async () => ({ success: true, data: { data: {} } }));

		await store.updateEntry("site", "globals", { title: "marker" }, { claimFromGlobals: "site" });
		await store.updateEntry("footer", "globals", { title: "footer" }, { claimFromGlobals: "footer" });

		expect(api.updateEntry.mock.calls[0][2]).toMatchObject({
			version: TOKEN_A,
			field_versions: FV_A,
		});
		expect(api.updateEntry.mock.calls[1][2]).toMatchObject({
			version: TOKEN_C,
			field_versions: FV_C,
		});
		expect(store.get("currentEntry").version).toBe(TOKEN_D);
	});

	test("a globals save keeps the singleton's unlocalized write shape", async () => {
		store.update({ currentLocale: "de" });
		store.setGlobalsEntry("site", { id: "globals", version: TOKEN_A, field_versions: FV_A });
		api.updateEntry = jest.fn(async () => ({ success: true, data: { data: {} } }));

		await store.updateEntry("site", "globals", { title: "marker" }, { claimFromGlobals: "site" });

		expect(api.updateEntry.mock.calls[0][2]).not.toHaveProperty("locale");
	});

	test("a successful globals save refreshes the claim for the next save", async () => {
		store.setGlobalsEntry("site", { id: "globals", version: TOKEN_A, field_versions: FV_A });
		api.updateEntry = jest
			.fn()
			.mockResolvedValueOnce({
				success: true,
				data: { data: { version: TOKEN_B, field_versions: FV_B } },
			})
			.mockResolvedValueOnce({ success: true, data: { data: {} } });

		await store.updateEntry("site", "globals", { title: "first" }, { claimFromGlobals: "site" });
		await store.updateEntry("site", "globals", { title: "second" }, { claimFromGlobals: "site" });

		expect(api.updateEntry.mock.calls[1][2]).toMatchObject({
			version: TOKEN_B,
			field_versions: FV_B,
		});
	});

	test("a stale globals claim keeps its 409 payload and can be refreshed for overwrite", async () => {
		store.setGlobalsEntry("site", { id: "globals", version: TOKEN_A, field_versions: FV_A });
		api.updateEntry = jest.fn(async () => {
			throw httpError(409, {
				message: "Save conflict",
				conflict_fields: ["title"],
				current: { title: "theirs" },
				version: TOKEN_B,
				field_versions: FV_B,
			});
		});

		const result = await store.updateEntry(
			"site",
			"globals",
			{ title: "mine" },
			{ claimFromGlobals: "site" },
		);

		expect(result.status).toBe(409);
		expect(result.conflict).toMatchObject({ fields: ["title"], version: TOKEN_B });
		store.refreshGlobalsEntryClaim("site", result.conflict);
		expect(store.get("globalsEntries").site.version).toBe(TOKEN_B);
	});

	test("a missing-claim 400 keeps its status and field error for the card", async () => {
		store.setGlobalsEntry("site", { id: "globals" });
		api.updateEntry = jest.fn(async () => {
			throw httpError(400, {
				message: "The version token is required.",
				errors: { version: "Load the entry again." },
			});
		});

		const result = await store.updateEntry(
			"site",
			"globals",
			{ title: "marker" },
			{ claimFromGlobals: "site" },
		);

		expect(result).toMatchObject({
			success: false,
			status: 400,
			errors: { version: "Load the entry again." },
		});
		expect(result.conflict).toBeUndefined();
	});
});

describe("the page save carries the version claim (updatePage)", () => {
	let store;
	let api;

	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
		store.update({ currentLocale: "de" });
		jest.spyOn(store, "loadPages").mockResolvedValue(null);
	});

	test("a loaded page's claim rides the payload (autosave included)", async () => {
		store.update({ currentPage: { _slug: "01.home", version: TOKEN_A, field_versions: FV_A } });
		api.updatePage = jest.fn(async () => ({ success: true, data: {} }));

		await store.updatePage("01.home", { title: "y" });

		expect(api.updatePage).toHaveBeenCalledWith("01.home", {
			title: "y",
			locale: "de",
			version: TOKEN_A,
			field_versions: FV_A,
		});
	});

	test("a page without a claim sends none", async () => {
		store.update({ currentPage: { _slug: "01.home" } });
		api.updatePage = jest.fn(async () => ({ success: true, data: {} }));

		await store.updatePage("01.home", { title: "y" });

		const payload = api.updatePage.mock.calls[0][1];
		expect(payload.version).toBeUndefined();
		expect(payload.field_versions).toBeUndefined();
	});

	test("a successful save refreshes the claim from the response", async () => {
		store.update({ currentPage: { _slug: "01.home", version: TOKEN_A, field_versions: FV_A } });
		api.updatePage = jest.fn(async () => ({
			success: true,
			data: { version: TOKEN_B, field_versions: FV_B },
		}));

		await store.updatePage("01.home", { title: "y" });

		expect(store.get("currentPage").version).toBe(TOKEN_B);
		expect(store.get("currentPage").field_versions).toEqual(FV_B);
		expect(store.get("currentPage")._slug).toBe("01.home");
	});
});
