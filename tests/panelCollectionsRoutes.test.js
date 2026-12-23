/**
 * QUALITY-02 — characterization test for the collections route group
 * (route wave, task #7).
 *
 * The six registrations lived in the app.js IIFE (region 6001–6510) before
 * their extraction to panel/js/routes/collections.js: /collections,
 * /collections/:name, /collections/:name/entries/new,
 * /collections/:name/entries/:entryId, /collections/:name/blueprint and
 * /collections/:name/translations.
 *
 * This spec pins the behaviour read off those handlers before the move:
 * permission denial before any load, the loading-flag and store-call order,
 * the permission-gated action buttons, the globals singleton notice, the
 * blueprint load-failure branch, and the renderer delegations
 * (renderCollectionCard, renderBlueprintEditor,
 * renderCollectionTranslationOverview).
 *
 * The module is exercised through its real seam — register(router, ctx)
 * with a fake router and a fake dependency closure, jsdom as usual for the
 * panel specs. The window.* globals the handlers use (api, TranslationUX,
 * saveEntry) are faked on globalThis — they are bare references in app.js
 * and stay bare in the module, resolved at call time exactly as before.
 * The bulk selection reset no longer travels through a window global:
 * QUALITY-18 slice 2 moved it into the store, so the spec pins the
 * store.set call instead. The moved handlers' own module state
 * (_slugManuallyEdited) travels with the module.
 *
 * QUALITY-64 (2026-12-14) moved the six handler bodies out of register()
 * into named module functions, so the seam compiles the whole module and
 * its collection-load-state companion. ESM import/export markers are
 * stripped for the test harness; every pin below still drives
 * register(router, ctx) and the registered handlers, unchanged.
 */

const fs = require("fs");
const path = require("path");

const MODULE_PATH = path.join(__dirname, "..", "panel", "js", "routes", "collections.js");
const DETAIL_MODULE_PATH = path.join(__dirname, "..", "panel", "js", "routes", "collectionLoadStates.js");
const PERMISSIONS_MODULE_PATH = path.join(__dirname, "..", "panel", "js", "routes", "entryListPermissions.js");
const source = fs.readFileSync(MODULE_PATH, "utf8");
const detailSource = fs.readFileSync(DETAIL_MODULE_PATH, "utf8");
const permissionsSource = fs.readFileSync(PERMISSIONS_MODULE_PATH, "utf8");
const moduleSource = [detailSource, permissionsSource, source]
	.join("\n")
	.replace(/^import\s+.*$/gm, "")
	.replace(/^export\s+/gm, "");

const register = new Function(`${moduleSource}\nreturn register;`)();

const ALL_PERMS = [
	"collection.view",
	"collection.create",
	"collection.edit",
	"entry.create",
	"entry.edit",
	"entry.delete",
];

const COLLECTIONS = [
	{ name: "news", title: "News" },
	{ name: "events", title: "Events" },
];

const ENTRIES = [
	{
		title: "Hello",
		slug: "hello",
		base_id: "hello",
		date: "2026-12-01",
		status: "published",
	},
];

function buildCtx(overrides = {}) {
	const perms = new Set(overrides.perms || ALL_PERMS);
	const storeState = {
		collections: COLLECTIONS,
		currentCollection: { name: "news", isGlobals: false },
		entries: ENTRIES,
		collectionBlueprint: { title: { type: "text", label: "Title" } },
		collectionFormSchema: { fields: { title: { type: "text" } } },
		availableLocales: [{ code: "en", name: "English" }],
		currentEntry: null,
		// the store holds the locale CODE as a string — the handler compares it
		// against the string defaultLocale and interpolates it directly
		currentLocale: "en",
		defaultLocale: "en",
		defaultEntry: null,
		error: null,
		...(overrides.storeState || {}),
	};
	const store = {
		can: jest.fn((perm) => (overrides.denied ? false : perms.has(perm))),
		isManaged: jest.fn(() => overrides.managed === true),
		get: jest.fn((key) => storeState[key]),
		set: jest.fn(),
		loadCollections: jest.fn(async () => COLLECTIONS),
		loadCollection: jest.fn(async () => storeState.currentCollection),
		loadLocales: jest.fn(async () => []),
		loadEntry: jest.fn(async () => storeState.currentEntry),
		loadTranslationOverview: jest.fn(async () => ({ locales: {}, items: [] })),
		...(overrides.store || {}),
	};
	const ctx = {
		store,
		i18n: {
			t: jest.fn((key, params) => (params ? `${key}::${JSON.stringify(params)}` : key)),
		},
		icon: jest.fn(() => "<svg></svg>"),
		escapeHtml: jest.fn((s) => String(s)),
		safeRender: jest.fn(),
		pageTitle: { textContent: "" },
		contentArea: { innerHTML: "" },
		setActiveNav: jest.fn(),
		setBreadcrumbs: jest.fn(),
		renderCollectionCard: jest.fn(() => "<div class='collection-card'></div>"),
		imagePreviewSrc: jest.fn(() => ""),
		updateBulkActionBar: jest.fn(),
		initAllEntryBlockFields: jest.fn(),
		generateSlug: jest.fn((v) => String(v).toLowerCase()),
		captureFormSnapshot: jest.fn(),
		showLoading: jest.fn(),
		hideLoading: jest.fn(),
		renderBlueprintEditor: jest.fn(),
		renderCollectionTranslationOverview: jest.fn(),
		...(overrides.ctx || {}),
	};
	return { ctx, store, storeState };
}

function captureHandlers(overrides = {}) {
	const { ctx, store, storeState } = buildCtx(overrides);
	const registrations = [];
	register(
		{ register: (routePath, handler) => registrations.push({ routePath, handler }) },
		ctx,
	);
	return { registrations, ctx, store, storeState };
}

function findRoute(registrations, routePath) {
	const reg = registrations.find((r) => r.routePath === routePath);
	if (!reg) throw new Error(`route ${routePath} is not registered`);
	return reg;
}

beforeEach(() => {
	global.api = { getCollectionCoverage: jest.fn(async () => ({ success: true, data: { items: [] } })) };
	global.TranslationUX = {
		renderEntryForm: jest.fn(() => "<form id='entry-form'></form>"),
		updateTranslationProgress: jest.fn(),
	};
	global.saveEntry = jest.fn();
});

describe("collections route group module", () => {
	test("registers the six collection routes in source order", () => {
		const { registrations } = captureHandlers();
		expect(registrations.map((r) => r.routePath)).toEqual([
			"/collections",
			"/collections/:name",
			"/collections/:name/entries/new",
			"/collections/:name/entries/:entryId",
			"/collections/:name/blueprint",
			"/collections/:name/translations",
		]);
	});

	test("/collections denies before any load", async () => {
		const { registrations, ctx, store } = captureHandlers({ denied: true });
		await findRoute(registrations, "/collections").handler();
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(ctx.contentArea.innerHTML).toContain("You do not have permission to view collections.");
		expect(store.loadCollections).not.toHaveBeenCalled();
		expect(ctx.showLoading).not.toHaveBeenCalled();
	});

	test("/collections empty: loading flags, heading, empty state, no cards", async () => {
		const { registrations, ctx, store, storeState } = captureHandlers();
		storeState.collections = [];
		await findRoute(registrations, "/collections").handler();
		expect(ctx.setActiveNav).toHaveBeenCalledWith("collections");
		expect(ctx.pageTitle.textContent).toBe("panel.collections");
		expect(ctx.setBreadcrumbs).toHaveBeenCalledWith([]);
		expect(ctx.showLoading).toHaveBeenCalled();
		expect(store.loadCollections).toHaveBeenCalled();
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain('data-i18n="heading.all_collections"');
		expect(html).toContain('data-i18n="heading.no_collections"');
		expect(ctx.icon).toHaveBeenCalledWith("align-justify", 48);
		expect(ctx.renderCollectionCard).not.toHaveBeenCalled();
		expect(ctx.hideLoading).toHaveBeenCalled();
	});

	test("/collections with items: one card per collection, coverage map passed", async () => {
		const { registrations, ctx } = captureHandlers();
		global.api.getCollectionCoverage = jest.fn(async () => ({
			success: true,
			data: { items: [{ name: "news", coverage: 80 }] },
		}));
		await findRoute(registrations, "/collections").handler();
		expect(ctx.renderCollectionCard).toHaveBeenCalledTimes(2);
		const firstCall = ctx.renderCollectionCard.mock.calls[0];
		expect(firstCall[0]).toEqual(COLLECTIONS[0]);
		expect(firstCall[1]).toEqual({ mode: "collection", coverage: { name: "news", coverage: 80 } });
		const secondCall = ctx.renderCollectionCard.mock.calls[1];
		expect(secondCall[1]).toEqual({ mode: "collection", coverage: null });
	});

	test("/collections/:name denies before any load", async () => {
		const { registrations, ctx, store } = captureHandlers({ denied: true });
		await findRoute(registrations, "/collections/:name").handler({ name: "news" });
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(store.loadCollection).not.toHaveBeenCalled();
	});

	test("/collections/:name happy: parallel loads, entry table, gated actions, selection reset", async () => {
		const { registrations, ctx, store, storeState } = captureHandlers();
		storeState.entries = ENTRIES;
		await findRoute(registrations, "/collections/:name").handler({ name: "news" });
		expect(store.loadCollection).toHaveBeenCalledWith("news");
		expect(store.loadLocales).toHaveBeenCalled();
		expect(store.set).toHaveBeenCalledWith("selectedEntries", [], { silent: true });
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("entry-table");
		expect(html).toContain("#/collections/news/entries/hello");
		expect(html).toContain('data-action="deleteEntry"');
		expect(html).toContain('data-action="duplicateEntry"');
		expect(html).toContain('data-action="router.navigate"');
		expect(ctx.updateBulkActionBar).toHaveBeenCalled();
		expect(ctx.hideLoading).toHaveBeenCalled();
	});

	test("/collections/:name read-only: titles are text and mutation/selection controls are hidden", async () => {
		const { registrations, ctx } = captureHandlers({
			perms: ["collection.view", "entry.view"],
		});
		await findRoute(registrations, "/collections/:name").handler({ name: "news" });
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("Hello");
		expect(html).toContain('class="page-title-text"');
		expect(html).not.toContain('class="page-title-link"');
		expect(html).not.toContain('class="entry-checkbox"');
		expect(html).not.toContain('id="select-all-entries"');
		expect(html).not.toContain('data-action="deleteEntry"');
		expect(html).not.toContain('data-action="duplicateEntry"');
		expect(html).not.toContain("collection.new_entry");
	});

	test("/collections/:name autor: edit/create actions and selection remain without delete", async () => {
		const { registrations, ctx } = captureHandlers({
			perms: ["collection.view", "entry.view", "entry.edit", "entry.create"],
		});
		await findRoute(registrations, "/collections/:name").handler({ name: "news" });
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain('class="page-title-link"');
		expect(html).toContain('class="entry-checkbox"');
		expect(html).toContain('id="select-all-entries"');
		expect(html).toContain('data-action="duplicateEntry"');
		expect(html).toContain("collection.new_entry");
		expect(html).not.toContain('data-action="deleteEntry"');
	});

	test("/collections/:name read-only empty: the empty state has no create or selection controls", async () => {
		const { registrations, ctx, storeState } = captureHandlers({
			perms: ["collection.view", "entry.view"],
			storeState: { entries: [], error: null },
		});
		await findRoute(registrations, "/collections/:name").handler({ name: "news" });
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("collection.no_entries");
		expect(html).not.toContain("collection.new_entry");
		expect(html).not.toContain('class="entry-checkbox"');
		expect(html).not.toContain('id="select-all-entries"');
	});

	test("/collections/:name load failure: error and retry, no empty state or mutation actions", async () => {
		const { registrations, ctx, store } = captureHandlers({
			storeState: {
				error: "Simulated collection store outage",
				currentCollection: null,
				entries: [],
			},
		});
		store.loadCollection = jest.fn(async () => null);
		await findRoute(registrations, "/collections/:name").handler({ name: "news" });
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("error.failed_load_collection");
		expect(html).toContain("action.retry");
		expect(html).not.toContain("collection.no_entries");
		expect(html).not.toContain("collection.new_entry");
		expect(ctx.updateBulkActionBar).not.toHaveBeenCalled();
	});

	test("/collections/:name missing resource: not-found, no empty state or create action", async () => {
		const { registrations, ctx, store } = captureHandlers({
			storeState: { currentCollection: null, entries: [], error: null },
		});
		store.loadCollection = jest.fn(async () => null);
		await findRoute(registrations, "/collections/:name").handler({ name: "ghost" });
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("collection-not-found");
		expect(html).toContain("error.not_found");
		expect(html).not.toContain("collection.no_entries");
		expect(html).not.toContain("collection.new_entry");
		expect(ctx.updateBulkActionBar).not.toHaveBeenCalled();
	});

	test("/collections/:name genuinely empty: localized empty state and create action remain", async () => {
		const { registrations, ctx, storeState } = captureHandlers({
			storeState: { entries: [], error: null },
		});
		await findRoute(registrations, "/collections/:name").handler({ name: "news" });
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("collection.no_entries");
		expect(html).toContain("collection.new_entry");
	});

	test("/collections/:name/entries/new denies without entry.create", async () => {
		const { registrations, ctx, store } = captureHandlers({ denied: true });
		await findRoute(registrations, "/collections/:name/entries/new").handler({ name: "news" });
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(store.loadCollection).not.toHaveBeenCalled();
	});

	test("entries/new on a globals collection shows the singleton notice", async () => {
		const { registrations, ctx, storeState } = captureHandlers();
		storeState.currentCollection = { name: "globals", isGlobals: true };
		await findRoute(registrations, "/collections/:name/entries/new").handler({ name: "globals" });
		expect(ctx.contentArea.innerHTML).toContain("globals.singleton_notice");
		expect(ctx.contentArea.innerHTML).toContain("globals.edit_in_globals");
		expect(ctx.contentArea.innerHTML).toContain("#/globals");
		expect(global.TranslationUX.renderEntryForm).not.toHaveBeenCalled();
	});

	test("entries/new happy: form render, block fields, snapshot capture", async () => {
		const { registrations, ctx, store, storeState } = captureHandlers();
		storeState.collectionFormSchema = { fields: { title: { type: "text" } } };
		await findRoute(registrations, "/collections/:name/entries/new").handler({ name: "news" });
		expect(store.loadCollection).toHaveBeenCalledWith("news");
		expect(global.TranslationUX.renderEntryForm).toHaveBeenCalledWith(
			storeState.collectionFormSchema,
			null,
			"news",
			"",
		);
		expect(ctx.initAllEntryBlockFields).toHaveBeenCalled();
		expect(ctx.captureFormSnapshot).toHaveBeenCalled();
		expect(ctx.setBreadcrumbs).toHaveBeenCalledWith([
			{ label: "Collections", href: "/collections" },
			{ label: "news", href: "/collections/news" },
			{ label: "New Entry" },
		]);
	});

	test("entries/:entryId denies without entry.edit", async () => {
		const { registrations, ctx, store } = captureHandlers({ denied: true });
		await findRoute(registrations, "/collections/:name/entries/:entryId").handler({
			name: "news",
			entryId: "hello",
		});
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(store.loadEntry).not.toHaveBeenCalled();
	});

	test("entries/:entryId with an entry: form render, progress update, snapshot", async () => {
		const { registrations, ctx, store, storeState } = captureHandlers();
		storeState.currentEntry = { base_id: "hello", slug: "hello.de", title: "Hello" };
		await findRoute(registrations, "/collections/:name/entries/:entryId").handler({
			name: "news",
			entryId: "hello",
		});
		expect(store.loadEntry).toHaveBeenCalledWith("news", "hello");
		expect(global.TranslationUX.renderEntryForm).toHaveBeenCalledWith(
			storeState.collectionFormSchema,
			storeState.currentEntry,
			"news",
			"hello",
		);
		expect(global.TranslationUX.updateTranslationProgress).toHaveBeenCalled();
		expect(ctx.initAllEntryBlockFields).toHaveBeenCalled();
		expect(ctx.captureFormSnapshot).toHaveBeenCalled();
	});

	test("entries/:entryId without an entry: locale notice + create-translation button", async () => {
		const { registrations, ctx, storeState } = captureHandlers();
		storeState.currentEntry = null;
		storeState.currentLocale = "de";
		await findRoute(registrations, "/collections/:name/entries/:entryId").handler({
			name: "news",
			entryId: "hello",
		});
		expect(ctx.contentArea.innerHTML).toContain("translation.none_for_locale");
		expect(ctx.contentArea.innerHTML).toContain('data-action="createEntryTranslationFromEditor"');
		expect(ctx.contentArea.innerHTML).toContain('"targetLocale":"de"');
		expect(global.TranslationUX.renderEntryForm).not.toHaveBeenCalled();
	});

	test("/collections/:name/blueprint denies without collection.edit", async () => {
		const { registrations, ctx, store } = captureHandlers({ denied: true });
		await findRoute(registrations, "/collections/:name/blueprint").handler({ name: "news" });
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(store.loadCollection).not.toHaveBeenCalled();
	});

	test("blueprint load failure: error branch, editor not rendered", async () => {
		const { registrations, ctx, store } = captureHandlers();
		store.loadCollection = jest.fn(async () => null);
		store.get = jest.fn((key) => (key === "error" ? "It may have been renamed or deleted." : null));
		await findRoute(registrations, "/collections/:name/blueprint").handler({ name: "news" });
		expect(ctx.contentArea.innerHTML).toContain("blueprint-load-error");
		expect(ctx.contentArea.innerHTML).toContain("could not be loaded");
		expect(ctx.renderBlueprintEditor).not.toHaveBeenCalled();
	});

	test("blueprint happy: fields object becomes the ordered array for the editor", async () => {
		const { registrations, ctx, storeState } = captureHandlers();
		storeState.collectionBlueprint = {
			title: { type: "text", label: "Title" },
			lead: { type: "text", label: "Lead" },
		};
		await findRoute(registrations, "/collections/:name/blueprint").handler({ name: "news" });
		expect(ctx.renderBlueprintEditor).toHaveBeenCalledWith("news", [
			{ name: "title", type: "text", label: "Title" },
			{ name: "lead", type: "text", label: "Lead" },
		]);
	});

	test("/collections/:name/translations denies without collection.view", async () => {
		const { registrations, ctx, store } = captureHandlers({ denied: true });
		await findRoute(registrations, "/collections/:name/translations").handler({ name: "news" });
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(store.loadTranslationOverview).not.toHaveBeenCalled();
	});

	test("translations happy: overview loaded and delegated to the renderer", async () => {
		const { registrations, ctx, store, storeState } = captureHandlers();
		const overview = { locales: { en: {} }, items: [], coverage: {} };
		store.loadTranslationOverview = jest.fn(async () => overview);
		await findRoute(registrations, "/collections/:name/translations").handler({ name: "news" });
		expect(store.loadCollection).toHaveBeenCalledWith("news");
		expect(store.loadTranslationOverview).toHaveBeenCalledWith("entries", "news");
		expect(ctx.renderCollectionTranslationOverview).toHaveBeenCalledWith(
			"news",
			storeState.currentCollection,
			overview,
		);
	});

	test("translations with a missing overview: the renderer gets an empty object", async () => {
		const { registrations, ctx, store } = captureHandlers();
		store.loadTranslationOverview = jest.fn(async () => null);
		await findRoute(registrations, "/collections/:name/translations").handler({ name: "news" });
		expect(ctx.renderCollectionTranslationOverview).toHaveBeenCalledWith(
			"news",
			expect.objectContaining({ name: "news" }),
			{},
		);
	});
});
