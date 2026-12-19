/**
 * store/trash.js — the paging contract (QUALITY-107).
 *
 * The trash API caps a page at 100 and defaults to 20; the store used to
 * fetch one page without params, so a trash past the cap was silently
 * invisible — and "Empty Trash" (which iterates the loaded list) could never
 * empty a large trash even once the delete path was fixed. These pins walk
 * loadTrash across pages: the store pages through until the answer says
 * there is no more, a single-page trash costs one fetch, and a failed page
 * surfaces its error instead of looping.
 */

const { Store } = require("../panel/js/store.js");

function mk(i) {
	return { collectionName: "news", slug: `e-${i}` };
}

function page(entries, current, total, perPage) {
	return {
		entries,
		pagination: {
			current_page: current,
			per_page: perPage,
			total,
			total_pages: Math.ceil(total / perPage),
			has_more: current * perPage < total,
		},
	};
}

describe("store loadTrash — paging through the API cap (QUALITY-107)", () => {
	let store;

	beforeEach(() => {
		global.cms_permissions = ["file.edit", "entry.view"];
		store = new Store();
	});

	test("loadTrash pages until has_more is false and aggregates every entry", async () => {
		const pages = {
			1: page([mk(1), mk(2)], 1, 5, 2),
			2: page([mk(3), mk(4)], 2, 5, 2),
			3: page([mk(5)], 3, 5, 2),
		};
		const calls = [];
		global.api = {
			getTrash: jest.fn(async (_collection, params = {}) => {
				calls.push(params);
				return { success: true, data: pages[params.page ?? 1] };
			}),
		};

		const entries = await store.loadTrash("news");

		expect(entries.map((e) => e.slug)).toEqual([
			"e-1",
			"e-2",
			"e-3",
			"e-4",
			"e-5",
		]);
		expect(store.get("trash")).toHaveLength(5);
		expect(global.api.getTrash).toHaveBeenCalledTimes(3);
		// Every page after the first walks forward — and asks for the API's
		// cap, so the walk is bounded, not one item at a time.
		expect(calls[1].page).toBe(2);
		expect(calls[1].limit).toBe(100);
	});

	test("a single-page trash is one fetch — no extra round trips", async () => {
		global.api = {
			getTrash: jest.fn(async () => ({
				success: true,
				data: page([mk(1)], 1, 1, 100),
			})),
		};

		const entries = await store.loadTrash("news");

		expect(entries).toHaveLength(1);
		expect(global.api.getTrash).toHaveBeenCalledTimes(1);
	});

	test("a failed page surfaces the error and stops the walk", async () => {
		global.api = {
			getTrash: jest.fn(async () => ({
				success: false,
				message: "boom",
			})),
		};

		const entries = await store.loadTrash("news");

		expect(entries).toEqual([]);
		expect(store.get("error")).toBe("boom");
		expect(global.api.getTrash).toHaveBeenCalledTimes(1);
	});

	test("a rejected request retains the error instead of confirming an empty trash", async () => {
		global.api = {
			getTrash: jest.fn(async () => {
				throw new Error("network down");
			}),
		};

		const entries = await store.loadTrash("news");

		expect(entries).toEqual([]);
		expect(store.get("error")).toBe("network down");
		expect(store.get("loading")).toBe(false);
	});
});
