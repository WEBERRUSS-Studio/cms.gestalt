/**
 * MGD-05 — the managed-mode guards (Decision 0060).
 *
 * The server refuses structure acts in managed mode (MGD-03); the panel must
 * not offer what the server refuses, and must explain the read-only state
 * instead of showing an error toast. These specs evaluate the route guards
 * for real — the handlers run against a managed store and an unmanaged one,
 * both states (the board's Jest requirement). The card and page-editor
 * guards are pinned where their harnesses live (panelDashboardViews,
 * panelPageEditor); this file pins the injection and the two one-line
 * inline conditions whose mechanism these guards already prove.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");

function extractRegister(source, label) {
	const at = source.indexOf("function register(");
	if (at === -1) throw new Error(`register() is missing from ${label}`);
	let depth = 0;
	let started = false;
	for (let i = at; i < source.length; i++) {
		const ch = source[i];
		if (ch === "{") {
			depth++;
			started = true;
		} else if (ch === "}") {
			depth--;
			if (started && depth === 0) {
				return new Function("return " + source.slice(at, i + 1))();
			}
		}
	}
	throw new Error(`register() braces never balanced in ${label}`);
}

const adminRegister = extractRegister(
	fs.readFileSync(path.join(PANEL_JS, "routes", "admin.js"), "utf8"),
	"routes/admin.js",
);

// QUALITY-64 (2026-12-14): routes/collections.js carries the handler bodies
// as module-level functions, so its seam compiles the whole module and its
// collection-load-state import, then takes register out of the body.
const collectionsRegister = (() => {
	const source = fs.readFileSync(path.join(PANEL_JS, "routes", "collections.js"), "utf8");
	const detailSource = fs.readFileSync(
		path.join(PANEL_JS, "routes", "collectionLoadStates.js"),
		"utf8",
	);
	const permissionsSource = fs.readFileSync(
		path.join(PANEL_JS, "routes", "entryListPermissions.js"),
		"utf8",
	);
	const moduleSource = [detailSource, permissionsSource, source]
		.join("\n")
		.replace(/^import\s+.*$/gm, "")
		.replace(/^export\s+/gm, "");
	return new Function(`${moduleSource}\nreturn register;`)();
})();

const COLLECTIONS = [{ name: "news", title: "News" }];

function makeStore(overrides = {}) {
	return {
		can: jest.fn(() => true),
		isManaged: jest.fn(() => overrides.managed === true),
		loadCollections: jest.fn(async () => {}),
		loadCollection: jest.fn(async () => overrides.loaded !== false),
		get: jest.fn((key) => {
			if (key === "collections") return COLLECTIONS;
			if (key === "collectionBlueprint") {
				return { title: { type: "text", label: "Title", required: true } };
			}
			return null;
		}),
		...(overrides.store || {}),
	};
}

function makeCtx(store, overrides = {}) {
	let rendered = "";
	const ctx = {
		store,
		i18n: { t: (key) => `t:${key}` },
		escapeHtml: (s) => String(s ?? ""),
		icon: () => "",
		safeText: jest.fn(),
		safeRender: jest.fn((el, html) => {
			rendered = html;
		}),
		pageTitle: { textContent: "" },
		contentArea: { innerHTML: "" },
		setActiveNav: jest.fn(),
		setBreadcrumbs: jest.fn(),
		showLoading: jest.fn(),
		hideLoading: jest.fn(),
		renderCollectionCard: jest.fn(() => "<div>card</div>"),
		renderBlueprintEditor: jest.fn(),
		renderCollectionTranslationOverview: jest.fn(),
		imagePreviewSrc: jest.fn(() => ""),
		updateBulkActionBar: jest.fn(),
		initAllEntryBlockFields: jest.fn(),
		generateSlug: jest.fn(() => ""),
		captureFormSnapshot: jest.fn(),
		...(overrides.ctx || {}),
	};
	return { ctx, rendered: () => rendered };
}

function capture(register, routePath, ctx) {
	const registrations = [];
	register(
		{ register: (p, handler) => registrations.push({ routePath: p, handler }) },
		ctx,
	);
	const reg = registrations.find((r) => r.routePath === routePath);
	if (!reg) throw new Error(`route ${routePath} is not registered`);
	return reg.handler;
}

// ==================================================================
// The injection (panel/index.php) — one line beside cms_role.
// ==================================================================

describe("the managed injection", () => {
	test("index.php injects window.cms_managed from ManagedMode::enabled()", () => {
		const indexPhp = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexPhp).toContain("window.cms_managed");
		expect(indexPhp).toContain("ManagedMode::enabled()");
		// The Updates nav item is hidden in managed mode — the item would
		// point at a page that only explains.
		expect(indexPhp).toContain("if (!ManagedMode::enabled())");
	});
});

// ==================================================================
// #/blueprints — no "new blueprint" button; the cards render.
// ==================================================================

describe("/blueprints overview (routes/admin.js)", () => {
	test("managed: the new-blueprint buttons are gone, the list renders", async () => {
		const store = makeStore({ managed: true });
		const { ctx, rendered } = makeCtx(store);
		const handler = capture(adminRegister, "/blueprints", ctx);

		await handler();

		const html = rendered();
		expect(html).toContain("t:heading.all_blueprints");
		expect(html).not.toContain("showCreateCollectionModal");
		expect(store.isManaged).toHaveBeenCalled();
	});

	test("not managed: the new-blueprint button renders", async () => {
		const store = makeStore();
		const { ctx, rendered } = makeCtx(store);
		const handler = capture(adminRegister, "/blueprints", ctx);

		await handler();

		expect(rendered()).toContain("showCreateCollectionModal");
	});
});

// ==================================================================
// #/collections — the create button follows the same guard.
// ==================================================================

describe("/collections list (routes/collections.js)", () => {
	beforeEach(() => {
		global.api = {
			getCollectionCoverage: jest.fn(async () => ({ success: true, data: { items: [] } })),
			path: jest.fn((p) => p),
		};
	});

	test("managed: the new-collection button is gone", async () => {
		const store = makeStore({ managed: true });
		const { ctx, rendered } = makeCtx(store);
		const handler = capture(collectionsRegister, "/collections", ctx);

		await handler();

		expect(rendered()).not.toContain("showCreateCollectionModal");
	});

	test("not managed: the new-collection button renders", async () => {
		const store = makeStore();
		const { ctx, rendered } = makeCtx(store);
		const handler = capture(collectionsRegister, "/collections", ctx);

		await handler();

		expect(rendered()).toContain("showCreateCollectionModal");
	});
});

// ==================================================================
// #/collections/:name/blueprint — the managed route delegates to the
// read-only view's publication (rendered + asserted in the component
// spec, panelBlueprintEditor.test.js).
// ==================================================================

describe("the blueprint route (routes/collections.js)", () => {
	test("managed: the route delegates to the read-only view", async () => {
		const store = makeStore({ managed: true });
		const { ctx } = makeCtx(store);
		window.renderManagedBlueprintReadonly = jest.fn(async () => {});
		const handler = capture(
			collectionsRegister,
			"/collections/:name/blueprint",
			ctx,
		);

		await handler({ name: "news" });

		expect(window.renderManagedBlueprintReadonly).toHaveBeenCalledWith("news");
		expect(ctx.renderBlueprintEditor).not.toHaveBeenCalled();
	});

	test("not managed: the editor renders as before", async () => {
		const store = makeStore();
		const { ctx } = makeCtx(store);
		window.renderManagedBlueprintReadonly = jest.fn(async () => {});
		const handler = capture(
			collectionsRegister,
			"/collections/:name/blueprint",
			ctx,
		);

		await handler({ name: "news" });

		expect(ctx.renderBlueprintEditor).toHaveBeenCalledWith(
			"news",
			expect.arrayContaining([expect.objectContaining({ name: "title" })]),
		);
		expect(window.renderManagedBlueprintReadonly).not.toHaveBeenCalled();
		expect(ctx.contentArea.innerHTML).toBe("");
	});
});

// ==================================================================
// The two inline conditions whose mechanism the guards above prove.
// ==================================================================

describe("the inline guards (pinned at the source)", () => {
	test("the page editor hides the blueprint modal entry in managed mode", () => {
		const editorSource = fs.readFileSync(
			path.join(PANEL_JS, "pageEditor.js"),
			"utf8",
		);
		expect(editorSource).toContain(
			'page && store.can("page.blueprint") && !store.isManaged()',
		);
	});

	test("the collection cards hide structure acts in managed mode", () => {
		const cardsSource = fs.readFileSync(
			path.join(PANEL_JS, "components", "dashboardViews.js"),
			"utf8",
		);
		expect(cardsSource).toContain('store.can("collection.edit") && !store.isManaged()');
		// Both delete sites (blueprint-mode + collection-mode cards).
		const deleteSites = cardsSource.match(
			/store\.can\("collection\.delete"\) && !store\.isManaged\(\)/g,
		);
		expect(deleteSites).not.toBeNull();
		expect(deleteSites.length).toBe(2);
	});

	test("the update notification does not point at a dead end", () => {
		const chromeSource = fs.readFileSync(
			path.join(PANEL_JS, "components", "panelChrome.js"),
			"utf8",
		);
		const at = chromeSource.indexOf("async function checkForUpdateNotification()");
		expect(at).toBeGreaterThan(-1);
		const body = chromeSource.slice(at, at + 400);
		expect(body).toContain("store.isManaged()");
	});
});