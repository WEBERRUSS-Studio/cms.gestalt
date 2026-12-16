/**
 * Store-Tests
 *
 * Testet State-Management für das gestalt Admin-Panel.
 */

const { Store } = require("../panel/js/store.js");

describe("Store", () => {
	let store;

	beforeEach(() => {
		// Mock window.cms_permissions (from PHP, single source of truth)
		global.cms_permissions = ["page.view", "collection.view", "entry.view"];
		store = new Store();
		jest.clearAllMocks();
	});

	// ========================
	// Test: Initialisierung
	// Saving a collection blueprint goes through the blueprint endpoint, which
	// writes _fields.yml. It used to post to collections/update.php, whose
	// hand-rolled YAML writer dropped the field name lines — eleven fields
	// became three on the next read.
	test("updateCollectionBlueprint saves through the blueprint endpoint", async () => {
		global.api.updateBlueprint = jest.fn().mockResolvedValue({ success: true });
		global.api.updateCollectionBlueprint = jest
			.fn()
			.mockResolvedValue({ success: true });
		global.api.loadCollection = jest.fn().mockResolvedValue([]);
		store.loadCollection = jest.fn().mockResolvedValue([]);

		await store.updateCollectionBlueprint("team", {
			fields: { title: { type: "text" } },
		});

		expect(global.api.updateBlueprint).toHaveBeenCalledWith("team", {
			fields: { title: { type: "text" } },
		});
		expect(global.api.updateCollectionBlueprint).not.toHaveBeenCalled();
	});

	// ========================

	test("initializes with correct default state", () => {
		expect(store.state.role).toBe("user");
		expect(store.state.loading).toBe(false);
		expect(store.state.error).toBeNull();
		expect(store.state.pages).toEqual([]);
		expect(store.state.entries).toEqual([]);
	});

	test("initializes with role from window.cms_role", () => {
		global.window.cms_role = "admin";
		const testStore = new Store();
		expect(testStore.state.role).toBe("admin");
	});

	// Decision 0060 — managed mode is a second, orthogonal condition: the
	// state carries it, isManaged() is the accessor, and the flag's absence
	// is the off state (the suite's default).
	test("managed mode initializes from window.cms_managed", () => {
		global.window.cms_managed = true;
		expect(new Store().isManaged()).toBe(true);

		global.window.cms_managed = false;
		expect(new Store().isManaged()).toBe(false);

		delete global.window.cms_managed;
		expect(new Store().isManaged()).toBe(false);
	});

	// ========================
	// Test: get() / set()
	// ========================

	test("get returns state value", () => {
		// Note: role may be 'admin' if window.cms_role is set in setup.js
		expect(["user", "admin", "redakteur", "editor"]).toContain(store.get("role"));
	});

	test("get returns entire state when key is falsy", () => {
		const state = store.get();
		expect(state).toEqual(store.state);
	});

	test("set updates state", () => {
		store.set("role", "admin");
		expect(store.get("role")).toBe("admin");
	});

	test("update merges partial state", () => {
		store.update({ role: "admin", loading: true });
		expect(store.get("role")).toBe("admin");
		expect(store.get("loading")).toBe(true);
		// Other state should remain unchanged
		expect(store.get("error")).toBeNull();
	});

	// ========================
	// Test: Event System
	// ========================

	test("subscribe adds listener", () => {
		const callback = jest.fn();
		store.subscribe(callback);
		store.set("role", "admin");
		expect(callback).toHaveBeenCalled();
	});

	test("subscribe returns unsubscribe function", () => {
		const callback = jest.fn();
		const unsubscribe = store.subscribe(callback);
		unsubscribe();
		store.set("role", "admin");
		expect(callback).not.toHaveBeenCalled();
	});

	test("notify calls all listeners with state", () => {
		const callback = jest.fn();
		store.subscribe(callback);
		store.set("role", "admin");
		expect(callback).toHaveBeenCalledWith(store.state);
	});

	// ========================
	// Test: can() - Permissions
	// ========================

	test("can returns true for admin", () => {
		store.set("role", "admin");
		expect(store.can("entries.create")).toBe(true);
		expect(store.can("users.manage")).toBe(true);
	});

	test("can checks role permissions", () => {
		// Set redakteur permissions
		global.cms_permissions = [
			"page.view",
			"page.edit",
			"page.create",
			"page.delete",
			"collection.view",
			"entry.view",
			"entry.edit",
			"entry.create",
			"entry.delete",
			"file.view",
			"file.edit",
			"file.create",
			"file.delete",
		];
		store = new Store();
		store.set("role", "redakteur");
		expect(store.can("entry.create")).toBe(true);
		expect(store.can("users.manage")).toBe(false);
	});

	test("can returns false for user without permission", () => {
		// Set user permissions
		global.cms_permissions = ["page.view", "collection.view", "entry.view"];
		store = new Store();
		store.set("role", "user");
		expect(store.can("entries.create")).toBe(false);
		expect(store.can("page.view")).toBe(true); // user has page.view
	});

	test("can handles unknown role", () => {
		store.set("role", "unknown");
		expect(store.can("entries.create")).toBe(false);
	});

	// ========================
	// Test: Theme
	// ========================

	test("theme initializes to auto", () => {
		expect(store.get("theme")).toBe("auto");
	});

	test("set updates theme", () => {
		store.set("theme", "dark");
		expect(store.get("theme")).toBe("dark");
	});

	// ========================
	// Test: Auth Methods
	// ========================

	test("login sets loading state", async () => {
		global.api.login = jest
			.fn()
			.mockResolvedValue({ success: true, data: { user: { role: "admin" } } });

		const result = await store.login("user", "pass");

		expect(result).toBe(true);
		expect(store.get("role")).toBe("admin");
	});

	test("login handles failure", async () => {
		global.api.login = jest
			.fn()
			.mockResolvedValue({ success: false, message: "Invalid credentials" });

		const result = await store.login("user", "wrong");

		expect(result).toBe(false);
		expect(store.get("error")).toBe("Invalid credentials");
	});

	// PANELUI-10 (issue #508): the lockout's wait is the one error a user
	// can act on — the 429 carries retryAfter (seconds until the window
	// resets); naming it removes the blind wait. The vague "later" sentence
	// is replaced, not appended to.
	//
	// PANELUI-14 (issue #514): the message comes from the catalog — the wave
	// moved the hardcoded English into the translation tables. These tests
	// seed a real I18n from the en catalog, so the assertions measure the
	// wiring (catalog string + interpolation), not a code string.
	const seedCatalogI18n = () => {
		const { I18n } = require("../panel/js/i18n.js");
		window.i18n = new I18n();
		window.i18n.init({
			locale: "en",
			translations: { en: require("../panel/translations/en.json") },
		});
	};

	test("login lockout names the wait in minutes", async () => {
		seedCatalogI18n();
		const locked = new Error("Too many login attempts. Please try again later.");
		locked.status = 429;
		locked.body = { success: false, message: locked.message, retryAfter: 265 };
		global.api.login = jest.fn().mockRejectedValue(locked);

		const result = await store.login("user", "wrong");

		expect(result).toBe(false);
		expect(store.get("error")).toMatch(/about 5 minutes/);
		expect(store.get("error")).not.toMatch(/later/);
	});

	test("login lockout names the seconds under a minute", async () => {
		seedCatalogI18n();
		const locked = new Error("Too many login attempts. Please try again later.");
		locked.status = 429;
		locked.body = { success: false, message: locked.message, retryAfter: 45 };
		global.api.login = jest.fn().mockRejectedValue(locked);

		await store.login("user", "wrong");

		expect(store.get("error")).toMatch(/45 seconds/);
	});

	test("login lockout singularises the one-minute arm", async () => {
		seedCatalogI18n();
		const locked = new Error("Too many login attempts. Please try again later.");
		locked.status = 429;
		locked.body = { success: false, message: locked.message, retryAfter: 60 };
		global.api.login = jest.fn().mockRejectedValue(locked);

		await store.login("user", "wrong");

		expect(store.get("error")).toMatch(/about 1 minute\./);
		expect(store.get("error")).not.toMatch(/1 minutes/);
	});

	// ========================
	// Test: Data Loading
	// ========================

	test("loadPages sets pages on success", async () => {
		global.api.getPages = jest.fn().mockResolvedValue({
			success: true,
			data: { pages: [{ slug: "about" }] },
		});

		await store.loadPages();

		expect(store.get("pages")).toEqual([{ slug: "about" }]);
		expect(store.get("loading")).toBe(false);
	});

	test("loadPages sets error on failure", async () => {
		global.api.getPages = jest
			.fn()
			.mockResolvedValue({ success: false, message: "Error" });

		await store.loadPages();

		expect(store.get("error")).toBe("Error");
		expect(store.get("loading")).toBe(false);
	});

	test("loadCollections sets collections on success", async () => {
		global.api.getCollections = jest.fn().mockResolvedValue({
			success: true,
			data: { collections: [{ name: "posts" }] },
		});

		await store.loadCollections();

		expect(store.get("collections")).toEqual([{ name: "posts" }]);
		expect(store.get("loading")).toBe(false);
	});

	test("loadEntries sets entries on success", async () => {
		global.api.getEntries = jest
			.fn()
			.mockResolvedValue({ success: true, data: { entries: [{ id: "1" }] } });

		await store.loadEntries("posts");

		expect(store.get("entries")).toEqual([{ id: "1" }]);
		expect(store.get("loading")).toBe(false);
	});

	// ========================
	// Test: Entry Cache
	// ========================

	test("has entry cache Map", () => {
		expect(store._entryCache).toBeInstanceOf(Map);
	});

	test("loadEntry uses cache", async () => {
		// Set current locale
		store.set("currentLocale", "en");
		store.set("defaultLocale", "en");

		// Pre-populate cache with correct key format (Map-based)
		const collectionCache = new Map();
		collectionCache.set("123/en", { id: "123", title: "Test" });
		store._entryCache.set("posts", collectionCache);

		global.api.getEntry = jest.fn().mockResolvedValue({
			success: true,
			data: { entry: { id: "123", title: "Test" } },
		});

		await store.loadEntry("posts", "123");

		// Should use cached entry
		expect(global.api.getEntry).not.toHaveBeenCalled();
	});
});
