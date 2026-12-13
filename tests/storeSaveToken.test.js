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
const FV_A = { title: "f".repeat(64) };
const FV_B = { title: "e".repeat(64) };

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
