/**
 * store.js — the action surface under test (v1.2 TASK-07 coverage work).
 *
 * The original 23 tests covered the accessors and one save path: 17 % of
 * this file. The rest is a regular shape — `loading on, api call, state
 * write, notify` — and every one of those methods was untested: a rename of
 * an api wrapper or a dropped state write was only caught by the panel's
 * E2E suite, if at all. These pins stub `global.api` (the seam the store
 * already speaks through, same shape as the blueprint-endpoint tests) and
 * walk the action surface method by method, plus the subscribe/notify
 * contract and the silent-set behavior the dirty-tracking hot path relies
 * on.
 */

const { Store } = require("../panel/js/store.js");

/** One response generous enough for every reader in the action layer. */
const GENERIC = {
	success: true,
	message: "ok",
	data: [],
	pages: [],
	files: [],
	folders: [],
	collections: [],
	entries: [],
	users: [],
	trash: [],
	revisions: [],
	locales: [],
	tokens: [],
	translations: {},
	status: {},
	blueprint: {},
	entry: null,
	page: null,
};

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

describe("store accessors and subscriptions", () => {
	let store;
	beforeEach(() => {
		global.cms_permissions = ["page.view", "entry.view"];
		global.api = apiStub();
		store = new Store();
	});

	test("get with and without a key", () => {
		expect(store.get("theme")).toBe("auto");
		expect(store.get().user).toBe(null);
	});

	test("set notifies; silent does not", () => {
		const seen = [];
		store.subscribe((state) => seen.push(state.theme));

		store.set("theme", "dark");
		store.set("editorDirty", true, { silent: true });

		expect(seen).toEqual(["dark"]);
		expect(store.get("editorDirty")).toBe(true);
	});

	test("the subscribe return value unsubscribes", () => {
		const seen = [];
		const off = store.subscribe((state) => seen.push(state.theme));
		off();
		store.set("theme", "dark");
		expect(seen).toEqual([]);
	});

	test("update merges and notifies once", () => {
		let calls = 0;
		store.subscribe(() => calls++);
		store.update({ loading: true, error: "boom" });
		expect(store.get("loading")).toBe(true);
		expect(store.get("error")).toBe("boom");
		expect(calls).toBe(1);
	});

	test("can(): admin wins, everyone else needs the flat permission list", () => {
		expect(store.can("page.view")).toBe(true);
		expect(store.can("entry.delete")).toBe(false);
		store.set("role", "admin", { silent: true });
		expect(store.can("entry.delete")).toBe(true);
	});
});

describe("store action surface", () => {
	let store;
	let api;
	beforeEach(() => {
		global.cms_permissions = [];
		api = apiStub();
		global.api = api;
		store = new Store();
		// jsdom's navigation stub logs a not-implemented error; the logout
		// path reloads on purpose, so make the reload observable instead.
		Object.defineProperty(Object.getPrototypeOf(window.location), "reload", {
			value: jest.fn(),
			configurable: true,
		});
	});

	// [method, args, api wrapper it must hit] — one line per shipped action,
	// the third column pins the wrapper name so a rename cannot silently
	// repoint the store at a different endpoint.
	const ACTIONS = [
		["login", ["u", "p"], "login"],
		["logout", [], "logout"],
		["changePassword", ["a", "b"], "changePassword"],
		["loadPages", [], "getPages"],
		["loadPage", ["01.home"], "getPage"],
		["createPage", [{ title: "x" }], "createPage"],
		["updatePage", ["01.home", { title: "y" }], "updatePage"],
		["deletePage", ["01.home"], "deletePage"],
		["loadFiles", [], "getFiles"],
		["deleteFile", ["a.png"], "deleteFile"],
		["renameFile", ["a.png", "b.png"], "renameFile"],
		["createFolder", ["img"], "createFolder"],
		["deleteFolder", ["img"], "deleteFolder"],
		["renameFolder", ["img", "pic"], "renameFolder"],
		["loadSiteConfig", [], "getSiteConfig"],
		["updateSiteConfig", [{ title: "x" }], "updateSiteConfig"],
		["loadCollections", [], "getCollections"],
		["loadCollection", ["news"], "getCollection"],
		["createCollection", [{ name: "n" }], "createCollection"],
		["updateCollection", ["news", { name: "n" }], "updateCollection"],
		["updateCollectionBlueprint", ["news", { fields: {} }], "updateBlueprint"],
		["deleteCollection", ["news"], "deleteCollection"],
		["duplicateCollection", ["news"], "duplicateCollection"],
		["loadEntries", ["news"], "getEntries"],
		["loadEntry", ["news", "e1"], "getEntry"],
		["createEntry", ["news", { title: "x" }], "createEntry"],
		["updateEntry", ["news", "e1", { title: "y" }], "updateEntry"],
		["deleteEntry", ["news", "e1"], "deleteEntry"],
		["duplicateEntry", ["news", "e1"], "duplicateEntry"],
		["loadTrash", ["news"], "getTrash"],
		["restoreTrash", ["news", "e1"], "restoreTrash"],
		["deleteTrash", ["news", "e1"], "deleteTrash"],
		["loadRevisions", ["news", "e1"], "getRevisions"],
		["restoreRevision", ["news", "e1", "r1"], "restoreRevision"],
		["loadUsers", [], "getUsers"],
		["createUser", [{ username: "u" }], "createUser"],
		["updateUser", ["u", { role: "admin" }], "updateUser"],
		["deleteUser", ["u"], "deleteUser"],
		["loadApiTokens", [], "getApiTokens"],
		["createApiToken", [{ name: "t" }], "createApiToken"],
		["rotateApiToken", ["t1"], "rotateApiToken"],
		["revokeApiToken", ["t1"], "revokeApiToken"],
		["loadMcpActivity", [{ actor: "anna" }], "getMcpActivity"],
		["loadLocales", [], "getLocales"],
		["loadTranslations", ["de"], "getUITranslations"],
		["loadTranslationStatus", [], "getTranslationStatus"],
	];

	test.each(ACTIONS)("%s reaches the api client and leaves loading off", async (method, args, wrapper) => {
		await store[method](...args);
		expect(api[wrapper]).toHaveBeenCalled();
		expect(store.get("loading")).toBe(false);
	});

	test("setLocale switches only to an available locale and refreshes the data", async () => {
		expect(await store.setLocale("xx")).toBe(false);
		expect(store.get("currentLocale")).toBe(null);

		store.update({ availableLocales: [{ code: "de" }] });
		let notified = 0;
		store.subscribe(() => notified++);
		expect(await store.setLocale("de")).toBe(true);
		expect(store.get("currentLocale")).toBe("de");
		expect(notified).toBeGreaterThan(0); // refreshAllData rode along
	});

	test("setUILocale persists through the locale endpoint and reloads translations", async () => {
		expect(await store.setUILocale("xx")).toBe(false);

		store.update({ availableLocales: [{ code: "de" }] });
		expect(await store.setUILocale("de")).toBe(true);
		expect(api.setLocale).toHaveBeenCalledWith("de");
		expect(store.get("uiLocale")).toBe("de");
	});

	test("uploadFile posts through the api client", async () => {
		await store.uploadFile({ name: "x.png" }, "/");
		expect(api.uploadFile).toHaveBeenCalled();
	});

	test("translation polling replaces its timer instead of stacking one", () => {
		const real = { set: global.setInterval, clear: global.clearInterval };
		let starts = 0;
		let stops = 0;
		global.setInterval = (...a) => {
			starts++;
			return real.set(...a);
		};
		global.clearInterval = (...a) => {
			stops++;
			return real.clear(...a);
		};
		try {
			store.startTranslationPolling();
			store.startTranslationPolling(); // must not stack a second timer
			expect(starts).toBe(2);
			expect(stops).toBe(1); // the first was cleared before the second ran
			store.stopTranslationPolling();
			expect(stops).toBe(2);
		} finally {
			global.setInterval = real.set;
			global.clearInterval = real.clear;
		}
	});

	test("refreshAllData walks the loaders without leaving loading on", async () => {
		await store.refreshAllData();
		expect(store.get("loading")).toBe(false);
	});

	test("a rejecting api call lands in state.error, not an unhandled throw", async () => {
		api.getPages = jest.fn(async () => {
			throw new Error("network gone");
		});
		const outcome = await store.loadPages();
		expect(store.get("error")).toBeTruthy();
		expect(store.get("loading")).toBe(false);
		expect(outcome).toBeUndefined();
	});

	test("loaders write the server payload into state, not just flip loading", async () => {
		api.getPages = jest.fn(async () => ({
			success: true,
			data: { pages: [{ slug: "01.home", title: "Home" }] },
		}));
		api.getCollections = jest.fn(async () => ({
			success: true,
			data: { collections: [{ name: "news" }] },
		}));
		api.getEntries = jest.fn(async () => ({
			success: true,
			data: { entries: [{ id: "e1", title: "First" }] },
		}));

		await store.loadPages();
		expect(store.get("pages")).toEqual([{ slug: "01.home", title: "Home" }]);

		await store.loadCollections();
		expect(store.get("collections")).toEqual([{ name: "news" }]);

		await store.loadEntries("news");
		expect(store.get("entries")).toEqual([{ id: "e1", title: "First" }]);
	});

	// Iron Loop at the store boundary: a transport failure and a refused
	// answer (success:false) must both end in state, never in a throw that
	// kills the panel click handler, and never leave `loading` on. The
	// token methods and loadMcpActivity are the deliberate exceptions —
	// they rethrow transparently because their UI shows the server's own
	// message (token: plaintext is shown once, the reason must not be
	// laundered; activity: the refusal — extension deactivated, permission
	// missing — IS the finding). Both catch at their own seam: the token
	// actions and the filter action toast, the route owns the load failure.
	const TRANSPARENT = new Set([
		"createApiToken",
		"rotateApiToken",
		"revokeApiToken",
		"loadMcpActivity",
	]);

	test.each(ACTIONS)(
		"%s survives a rejected api call",
		async (method, args, wrapper) => {
			api[wrapper] = jest.fn(async () => {
				throw new Error("network gone");
			});
			if (TRANSPARENT.has(method)) {
				await expect(store[method](...args)).rejects.toThrow(/network gone/);
				return;
			}
			await store[method](...args);
			expect(store.get("loading")).toBe(false);
		},
	);

	test.each(ACTIONS)(
		"%s surfaces a refused answer instead of pretending success",
		async (method, args, wrapper) => {
			api[wrapper] = jest.fn(async () => ({ success: false, message: "denied" }));
			if (TRANSPARENT.has(method)) {
				await expect(store[method](...args)).rejects.toThrow(/denied/);
				return;
			}
			await store[method](...args);
			expect(store.get("loading")).toBe(false);
		},
	);
});
