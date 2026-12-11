/**
 * store.js — characterization of the branches the action table does not pin
 * (QUALITY-43, "net first").
 *
 * storeActions.test.js walks the action surface method by method: every
 * shipped action reaches its api wrapper once and leaves loading off, plus
 * the refused/rejected variants of the same. What a single generic answer
 * cannot reach stayed unpinned — and it is exactly where a file cut breaks
 * silently:
 *
 *  - loadEntry's cache: the hit path (including the default-locale pairing
 *    read from cache), the ten-per-collection LRU eviction, and the
 *    refused-current-locale fallback to the default locale;
 *  - updateEntry's cache invalidation on save, and its field-error pass-through;
 *  - uploadFile's return shape on a refused or throwing upload;
 *  - loadLocales' restore precedence (saved content locale, saved UI locale,
 *    the server's locale, the default — each only while still offered);
 *  - setUILocale's persistence-failure warn (the switch survives);
 *  - the translation loop: pollTranslationUpdates' i18n hand-off, the
 *    polling callback itself, refreshAllData's router hop;
 *  - the five members the action table never named: translateEntry,
 *    updateLocaleConfig, loadTranslationOverview, bulkCreateEntryTranslations,
 *    bulkCreatePageTranslations;
 *  - the subscriber order the subscribe/notify contract promises.
 *
 * These pins must pass against the class BEFORE the QUALITY-43 split — they
 * are the net the domain slices are cut behind. Characterization, not
 * improvement: a branch that behaves oddly today is pinned as it behaves.
 */

const { Store } = require("../panel/js/store.js");

/** One response generous enough for every reader (storeActions' shape). */
const GENERIC = { success: true, message: "ok", data: {} };

function apiStub() {
	return new Proxy(
		{},
		{
			get(target, prop) {
				if (!(prop in target)) {
					target[prop] = jest.fn(async () => ({ ...GENERIC }));
				}
				return target[prop];
			},
		},
	);
}

describe("the entry cache and the locale fallback (loadEntry)", () => {
	let store;
	let api;
	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
		store.update({ currentLocale: "de", defaultLocale: "en" });
		api.getEntry = jest.fn(async (collection, id, locale) => ({
			success: true,
			data: { entry: { id, locale } },
		}));
	});

	test("a cache hit answers without the api and pairs the default locale from cache", async () => {
		const first = await store.loadEntry("news", "e1");
		expect(first).toEqual({ id: "e1", locale: "de" });
		// Two api calls: the current locale, then the default-locale comparison.
		expect(api.getEntry).toHaveBeenCalledTimes(2);
		expect(store.get("defaultEntry")).toEqual({ id: "e1", locale: "en" });

		const second = await store.loadEntry("news", "e1");
		// Answered from cache — no further api call — pairing from cache too.
		expect(second).toEqual(first);
		expect(api.getEntry).toHaveBeenCalledTimes(2);
		expect(store.get("defaultEntry")).toEqual({ id: "e1", locale: "en" });
	});

	test("the cache evicts oldest-first at ten entries per collection", async () => {
		const seeded = new Map();
		for (let i = 0; i < 10; i++) seeded.set(`k${i}/de`, { id: `k${i}` });
		store._entryCache.set("news", seeded);

		await store.loadEntry("news", "e1");

		const cache = store._entryCache.get("news");
		expect(cache.size).toBe(10);
		expect(cache.has("k0/de")).toBe(false); // evicted for the loaded entry
		expect(cache.has("k1/de")).toBe(false); // evicted for the default pairing
		expect(cache.has("e1/de")).toBe(true);
		expect(cache.has("e1/en")).toBe(true);
	});

	test("a refused current-locale answer falls back to the default locale", async () => {
		api.getEntry = jest.fn(async (collection, id, locale) =>
			locale === "de"
				? { success: false, message: "not in de" }
				: { success: true, data: { entry: { id, locale } } },
		);

		const entry = await store.loadEntry("news", "e1");

		expect(entry).toEqual({ id: "e1", locale: "en" });
		expect(api.getEntry).toHaveBeenCalledWith("news", "e1", "de");
		expect(api.getEntry).toHaveBeenCalledWith("news", "e1", "en");
		// The fallback result also rides the default-locale comparison load.
		expect(store.get("defaultEntry")).toEqual({ id: "e1", locale: "en" });
	});

	test("an entry missing everywhere refuses with a named message", async () => {
		api.getEntry = jest.fn(async () => ({ success: false, message: "404" }));

		const entry = await store.loadEntry("news", "e1");

		expect(entry).toBe(null);
		expect(store.get("error")).toContain("e1");
		expect(store.get("loading")).toBe(false);
	});
});

describe("the save path's cache contract (updateEntry)", () => {
	let store;
	let api;
	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
		store.update({ currentLocale: "de" });
	});

	test("a successful save invalidates the entry's cached locale copy", async () => {
		const cache = new Map([["e1/de", { id: "e1", stale: true }]]);
		store._entryCache.set("news", cache);
		api.updateEntry = jest.fn(async () => ({ success: true }));
		const loadCollection = jest
			.spyOn(store, "loadCollection")
			.mockResolvedValue(null);

		const res = await store.updateEntry("news", "e1", { title: "y" });

		expect(res.success).toBe(true);
		expect(api.updateEntry).toHaveBeenCalledWith("news", "e1", {
			title: "y",
			locale: "de",
		});
		expect(cache.has("e1/de")).toBe(false);
		expect(loadCollection).toHaveBeenCalledWith("news");
		expect(store.get("loading")).toBe(false);
	});

	test("a refused save passes the field errors through", async () => {
		api.updateEntry = jest.fn(async () => ({
			success: false,
			message: "bad",
			errors: { title: "required" },
		}));

		const res = await store.updateEntry("news", "e1", { title: "" });

		expect(res).toEqual({
			success: false,
			message: "bad",
			errors: { title: "required" },
		});
		expect(store.get("error")).toBe("bad");
		expect(store.get("loading")).toBe(false);
	});
});

describe("the upload return shape (uploadFile)", () => {
	let store;
	let api;
	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
	});

	test("a refused upload returns the server's message and lands it in state", async () => {
		api.uploadFile = jest.fn(async () => ({ success: false, message: "denied" }));

		const res = await store.uploadFile({ name: "x.png" }, "/");

		expect(res).toEqual({ success: false, message: "denied" });
		expect(store.get("error")).toBe("denied");
		expect(store.get("loading")).toBe(false);
	});

	test("a throwing upload returns the error message, never a bare throw", async () => {
		api.uploadFile = jest.fn(async () => {
			throw new Error("network gone");
		});

		const res = await store.uploadFile({ name: "x.png" }, "/");

		expect(res).toEqual({ success: false, message: "network gone" });
		expect(store.get("error")).toBe("network gone");
		expect(store.get("loading")).toBe(false);
	});
});

/**
 * jsdom exposes localStorage as a getter on Window, so assigning
 * `global.localStorage` silently does nothing — only defineProperty
 * replaces it (the lesson tests/panelUiLocale.test.js measured;
 * tests/setup.js assigns and has never taken effect).
 */
function installLocalStorage(getItemImpl) {
	const mock = {
		getItem: jest.fn(getItemImpl),
		setItem: jest.fn(),
		removeItem: jest.fn(),
		clear: jest.fn(),
	};
	Object.defineProperty(globalThis, "localStorage", {
		value: mock,
		configurable: true,
		writable: true,
	});
	return mock;
}

describe("the locale restore precedence (loadLocales)", () => {
	let store;
	let api;
	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
		installLocalStorage(() => null);
		api.getLocales = jest.fn(async () => ({
			success: true,
			data: {
				locales: [{ code: "en" }, { code: "de" }, { code: "fr" }],
				default_locale: "en",
				locale: "en",
			},
		}));
	});
	afterEach(() => {
		// Leave a neutral mock behind — the describes below run in this file
		// share the global.
		installLocalStorage(() => null);
	});

	test("a saved content locale restores only while it is still offered", async () => {
		installLocalStorage((key) => (key === "gestalt.locale" ? "de" : null));

		await store.loadLocales();

		expect(store.get("currentLocale")).toBe("de");
		expect(store.get("defaultLocale")).toBe("en"); // first position wins
	});

	test("a saved locale that is no longer offered falls back to the default", async () => {
		installLocalStorage((key) => (key === "gestalt.locale" ? "xx" : null));

		await store.loadLocales();

		expect(store.get("currentLocale")).toBe("en");
	});

	test("a saved UI locale wins over the server's answer", async () => {
		installLocalStorage((key) => (key === "gestalt.uiLocale" ? "fr" : null));

		await store.loadLocales();

		expect(store.get("uiLocale")).toBe("fr");
	});

	test("without a saved UI locale the server's locale answers", async () => {
		api.getLocales = jest.fn(async () => ({
			success: true,
			data: {
				locales: [{ code: "en" }, { code: "de" }],
				default_locale: "en",
				locale: "de",
			},
		}));

		await store.loadLocales();

		expect(store.get("uiLocale")).toBe("de");
	});

	test("a UI locale the server does not offer falls to the default", async () => {
		api.getLocales = jest.fn(async () => ({
			success: true,
			data: {
				locales: [{ code: "en" }],
				default_locale: "en",
				locale: "xx",
			},
		}));

		await store.loadLocales();

		expect(store.get("uiLocale")).toBe("en");
	});
});

describe("the UI locale switch under a failed persistence (setUILocale)", () => {
	let store;
	let api;
	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
		store.update({ availableLocales: [{ code: "de" }] });
	});

	test("a locale persistence failure warns but does not block the switch", async () => {
		api.setLocale = jest.fn(async () => {
			throw new Error("offline");
		});
		const warn = jest.spyOn(console, "warn").mockImplementation(() => {});

		const result = await store.setUILocale("de");

		expect(result).toBe(true);
		expect(store.get("uiLocale")).toBe("de");
		expect(warn).toHaveBeenCalled();
		warn.mockRestore();
	});
});

describe("the translation polling loop", () => {
	let store;
	let api;
	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
		store.update({ uiLocale: "de" });
	});
	afterEach(() => {
		store.stopTranslationPolling();
		delete window.i18n;
		jest.useRealTimers();
	});

	test("a newer translation set reaches i18n and notifies the subscribers", async () => {
		api.getUITranslations = jest.fn(async () => ({
			success: true,
			data: { version: 2 },
		}));
		window.i18n = { updateIfNewer: jest.fn(() => true) };
		const log = jest.spyOn(console, "log").mockImplementation(() => {});
		let notified = 0;
		store.subscribe(() => notified++);

		await store.pollTranslationUpdates();

		expect(api.getUITranslations).toHaveBeenCalledWith("de");
		expect(window.i18n.updateIfNewer).toHaveBeenCalledWith({ version: 2 });
		expect(notified).toBe(1);
		log.mockRestore();
	});

	test("a polling round that changes nothing stays silent", async () => {
		api.getUITranslations = jest.fn(async () => ({
			success: true,
			data: { version: 1 },
		}));
		window.i18n = { updateIfNewer: jest.fn(() => false) };
		const log = jest.spyOn(console, "log").mockImplementation(() => {});
		let notified = 0;
		store.subscribe(() => notified++);

		await store.pollTranslationUpdates();

		expect(notified).toBe(0);
		expect(log).not.toHaveBeenCalled();
		log.mockRestore();
	});

	test("a transport failure during polling is logged, never thrown", async () => {
		api.getUITranslations = jest.fn(async () => {
			throw new Error("offline");
		});
		const err = jest.spyOn(console, "error").mockImplementation(() => {});

		await expect(store.pollTranslationUpdates()).resolves.toBeUndefined();

		expect(err).toHaveBeenCalled();
		err.mockRestore();
	});

	test("the interval callback actually polls, and stopping ends it", () => {
		jest.useFakeTimers();
		api.getUITranslations = jest.fn(async () => ({ success: true, data: {} }));

		store.startTranslationPolling(1000);
		jest.advanceTimersByTime(1000);

		expect(api.getUITranslations).toHaveBeenCalledWith("de");

		store.stopTranslationPolling();
		jest.advanceTimersByTime(5000);
		expect(api.getUITranslations).toHaveBeenCalledTimes(1);
	});
});

describe("refreshAllData's router hop", () => {
	let store;
	beforeEach(() => {
		global.cms_permissions = [];
		global.api = apiStub();
		store = new Store();
	});
	afterEach(() => {
		delete global.router;
		delete window.i18n;
	});

	test("with a router present it refreshes and re-applies the data-i18n", async () => {
		global.router = { refresh: jest.fn(async () => {}) };
		window.i18n = { applyDataI18n: jest.fn() };
		let notified = 0;
		store.subscribe(() => notified++);

		await store.refreshAllData();

		expect(global.router.refresh).toHaveBeenCalled();
		expect(window.i18n.applyDataI18n).toHaveBeenCalled();
		expect(notified).toBeGreaterThanOrEqual(1);
	});

	test("without a router it still notifies and re-applies", async () => {
		window.i18n = { applyDataI18n: jest.fn() };

		await expect(store.refreshAllData()).resolves.toBeUndefined();

		expect(window.i18n.applyDataI18n).toHaveBeenCalled();
	});
});

describe("translateEntry — the member the action table never named", () => {
	let store;
	let api;
	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
	});

	test("pages translate through the page endpoint and reload the page list", async () => {
		api.translatePage = jest.fn(async () => ({ success: true, message: "ok" }));
		const loadPages = jest.spyOn(store, "loadPages").mockResolvedValue([]);

		const res = await store.translateEntry("pages", "01.home", "de");

		expect(api.translatePage).toHaveBeenCalledWith("01.home", "de");
		expect(loadPages).toHaveBeenCalled();
		expect(res.success).toBe(true);
		expect(store.get("loading")).toBe(false);
	});

	test("a refused page translation lands in state", async () => {
		api.translatePage = jest.fn(async () => ({
			success: false,
			message: "denied",
		}));

		const res = await store.translateEntry("pages", "01.home", "de");

		expect(res).toEqual({ success: false, message: "denied" });
		expect(store.get("error")).toBe("denied");
		expect(store.get("loading")).toBe(false);
	});

	test("collection entries translate through the entry endpoint and reload the collection", async () => {
		api.translateEntry = jest.fn(async () => ({ success: true, message: "ok" }));
		const loadCollection = jest
			.spyOn(store, "loadCollection")
			.mockResolvedValue(null);

		const res = await store.translateEntry("news", "e1", "de");

		expect(api.translateEntry).toHaveBeenCalledWith("news", "e1", "de");
		expect(loadCollection).toHaveBeenCalledWith("news");
		expect(res.success).toBe(true);
		expect(store.get("loading")).toBe(false);
	});

	test("a refusal without a message still names the unknown-error default", async () => {
		api.translateEntry = jest.fn(async () => ({ success: false }));

		const res = await store.translateEntry("news", "e1", "de");

		expect(res).toEqual({ success: false, message: "Unknown error" });
	});

	test("a throwing translation returns the error message", async () => {
		api.translateEntry = jest.fn(async () => {
			throw new Error("network gone");
		});

		const res = await store.translateEntry("news", "e1", "de");

		expect(res).toEqual({ success: false, message: "network gone" });
		expect(store.get("loading")).toBe(false);
	});
});

describe("updateLocaleConfig — the member the action table never named", () => {
	let store;
	let api;
	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
	});

	test("a successful config write reloads the locale list", async () => {
		api.updateLocaleConfig = jest.fn(async () => ({ success: true }));
		const loadLocales = jest
			.spyOn(store, "loadLocales")
			.mockResolvedValue(null);

		const res = await store.updateLocaleConfig({ default_locale: "de" });

		expect(api.updateLocaleConfig).toHaveBeenCalledWith({
			default_locale: "de",
		});
		expect(loadLocales).toHaveBeenCalled();
		expect(res.success).toBe(true);
		expect(store.get("loading")).toBe(false);
	});

	test("a refused config write lands in state", async () => {
		api.updateLocaleConfig = jest.fn(async () => ({
			success: false,
			message: "denied",
		}));

		const res = await store.updateLocaleConfig({});

		expect(res).toEqual({ success: false, message: "denied" });
		expect(store.get("error")).toBe("denied");
		expect(store.get("loading")).toBe(false);
	});

	test("a throwing config write returns the error message", async () => {
		api.updateLocaleConfig = jest.fn(async () => {
			throw new Error("offline");
		});

		const res = await store.updateLocaleConfig({});

		expect(res).toEqual({ success: false, message: "offline" });
		expect(store.get("loading")).toBe(false);
	});
});

describe("loadTranslationOverview — the member the action table never named", () => {
	let store;
	let api;
	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
	});

	test("the overview lands in state under its own key", async () => {
		api.getTranslationOverview = jest.fn(async () => ({
			success: true,
			data: { entries: 3, pages: 1 },
		}));

		const data = await store.loadTranslationOverview("collection", "news");

		expect(api.getTranslationOverview).toHaveBeenCalledWith(
			"collection",
			"news",
		);
		expect(data).toEqual({ entries: 3, pages: 1 });
		// The key is dynamic — the constructor's state map does not carry it.
		expect(store.get("translationOverview")).toEqual({ entries: 3, pages: 1 });
	});

	test("a refused overview answers null without touching state", async () => {
		api.getTranslationOverview = jest.fn(async () => ({ success: false }));

		const data = await store.loadTranslationOverview("collection", "news");

		expect(data).toBe(null);
		expect(store.get("translationOverview")).toBe(undefined);
	});

	test("a throwing overview is logged and answers null", async () => {
		api.getTranslationOverview = jest.fn(async () => {
			throw new Error("offline");
		});
		const err = jest.spyOn(console, "error").mockImplementation(() => {});

		const data = await store.loadTranslationOverview("collection", "news");

		expect(data).toBe(null);
		expect(err).toHaveBeenCalled();
		err.mockRestore();
	});
});

describe("bulkCreateEntryTranslations — the member the action table never named", () => {
	let store;
	let api;
	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
	});

	test("the bulk translation rides the collection endpoint and reloads it", async () => {
		api.bulkCreateTranslations = jest.fn(async () => ({ success: true }));
		const loadCollection = jest
			.spyOn(store, "loadCollection")
			.mockResolvedValue(null);
		const items = [{ id: "e1" }];

		const res = await store.bulkCreateEntryTranslations("news", items, "de");

		expect(api.bulkCreateTranslations).toHaveBeenCalledWith("news", items, "de");
		expect(loadCollection).toHaveBeenCalledWith("news");
		expect(res.success).toBe(true);
		expect(store.get("loading")).toBe(false);
	});

	test("a refused bulk translation lands in state", async () => {
		api.bulkCreateTranslations = jest.fn(async () => ({
			success: false,
			message: "denied",
		}));

		const res = await store.bulkCreateEntryTranslations("news", [], "de");

		expect(res).toEqual({ success: false, message: "denied" });
		expect(store.get("error")).toBe("denied");
		expect(store.get("loading")).toBe(false);
	});

	test("a throwing bulk translation returns the error message", async () => {
		api.bulkCreateTranslations = jest.fn(async () => {
			throw new Error("offline");
		});

		const res = await store.bulkCreateEntryTranslations("news", [], "de");

		expect(res).toEqual({ success: false, message: "offline" });
		expect(store.get("loading")).toBe(false);
	});
});

describe("bulkCreatePageTranslations — the member the action table never named", () => {
	let store;
	let api;
	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
	});

	test("the page bulk translation reloads the page list", async () => {
		api.bulkCreatePageTranslations = jest.fn(async () => ({ success: true }));
		const loadPages = jest.spyOn(store, "loadPages").mockResolvedValue([]);
		const items = [{ slug: "01.home" }];

		const res = await store.bulkCreatePageTranslations(items, "de");

		expect(api.bulkCreatePageTranslations).toHaveBeenCalledWith(items, "de");
		expect(loadPages).toHaveBeenCalled();
		expect(res.success).toBe(true);
		expect(store.get("loading")).toBe(false);
	});

	test("a refused page bulk translation lands in state", async () => {
		api.bulkCreatePageTranslations = jest.fn(async () => ({
			success: false,
			message: "denied",
		}));

		const res = await store.bulkCreatePageTranslations([], "de");

		expect(res).toEqual({ success: false, message: "denied" });
		expect(store.get("error")).toBe("denied");
		expect(store.get("loading")).toBe(false);
	});

	test("a throwing page bulk translation returns the error message", async () => {
		api.bulkCreatePageTranslations = jest.fn(async () => {
			throw new Error("offline");
		});

		const res = await store.bulkCreatePageTranslations([], "de");

		expect(res).toEqual({ success: false, message: "offline" });
		expect(store.get("loading")).toBe(false);
	});
});

describe("the subscribe/notify contract the slices must not disturb", () => {
	let store;
	beforeEach(() => {
		global.cms_permissions = [];
		global.api = apiStub();
		store = new Store();
	});

	test("subscribers are notified in registration order, and leave individually", () => {
		const order = [];
		const offFirst = store.subscribe(() => order.push("first"));
		store.subscribe(() => order.push("second"));

		store.set("theme", "dark");
		expect(order).toEqual(["first", "second"]);

		offFirst();
		order.length = 0;
		store.set("theme", "light");
		expect(order).toEqual(["second"]);
	});
});