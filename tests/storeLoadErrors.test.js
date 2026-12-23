/**
 * PANELUI-20 — failed resource loads stay distinguishable from real 404s.
 */

const { Store } = require("../panel/js/store.js");

describe("resource load error contract", () => {
	let store;

	beforeEach(() => {
		global.cms_permissions = [];
		global.api = {};
		store = new Store();
		store.update({
			currentLocale: "en",
			currentPage: { slug: "home" },
			currentCollection: { name: "news" },
			entries: [{ id: "hello" }],
		});
	});

	test("loadPage keeps a real 404 as not found", async () => {
		const notFound = new Error("page not found.");
		notFound.status = 404;
		global.api.getPage = jest.fn().mockRejectedValue(notFound);

		await expect(store.loadPage("ghost")).resolves.toBeNull();
		expect(store.get("error")).toBeNull();
		expect(store.get("currentPage")).toBeNull();
	});

	test("loadPage exposes a failed load and clears stale page data", async () => {
		const failure = new Error("Simulated page store outage");
		failure.status = 500;
		global.api.getPage = jest.fn().mockRejectedValue(failure);

		await expect(store.loadPage("home")).resolves.toBeNull();
		expect(store.get("error")).toBe("Simulated page store outage");
		expect(store.get("currentPage")).toBeNull();
		expect(store.get("loading")).toBe(false);
	});

	test("loadCollection exposes a failed load and clears stale collection data", async () => {
		const failure = new Error("Simulated collection store outage");
		failure.status = 500;
		global.api.getCollection = jest.fn().mockRejectedValue(failure);

		await expect(store.loadCollection("news")).resolves.toBeNull();
		expect(store.get("error")).toBe("Simulated collection store outage");
		expect(store.get("currentCollection")).toBeNull();
		expect(store.get("entries")).toEqual([]);
		expect(store.get("loading")).toBe(false);
	});

	test("loadCollection keeps a real 404 as not found", async () => {
		const notFound = new Error("collection not found.");
		notFound.status = 404;
		global.api.getCollection = jest.fn().mockRejectedValue(notFound);

		await expect(store.loadCollection("ghost")).resolves.toBeNull();
		expect(store.get("error")).toBeNull();
		expect(store.get("currentCollection")).toBeNull();
		expect(store.get("entries")).toEqual([]);
	});
});
