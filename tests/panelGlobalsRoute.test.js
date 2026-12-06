/**
 * QUALITY-02 — characterization test for the /globals route (route wave).
 *
 * The handler lived in the app.js IIFE (registration at the old line 1564)
 * before its extraction to panel/js/routes/globals.js. This spec pins the
 * behaviour read off that handler before the move: permission denial
 * (collection.view), the card markup per globals collection (first card open,
 * the rest hidden), the read-only/editable split via entry.edit, the empty
 * state, the admin-only components section, and the lucide re-scan.
 *
 * The module is exercised through its real seam — register(router, ctx)
 * with a fake router and a fake dependency closure. loadGlobalsCard and
 * loadGlobalComponents stay in app.js (shared with the window actions and
 * the card's own dependency tree) and arrive injected; lucide stays a bare
 * global exactly as in app.js — the spec provides global.lucide.
 */

const fs = require("fs");
const path = require("path");

const MODULE_PATH = path.join(__dirname, "..", "panel", "js", "routes", "globals.js");
const source = fs.readFileSync(MODULE_PATH, "utf8");

function extractFunction(name) {
	const at = source.indexOf(`function ${name}(`);
	if (at === -1) throw new Error(`${name}() is missing from routes/globals.js`);
	let depth = 0;
	let started = false;
	for (let i = at; i < source.length; i++) {
		const ch = source[i];
		if (ch === "{") {
			depth++;
			started = true;
		} else if (ch === "}") {
			depth--;
			if (started && depth === 0) return source.slice(at, i + 1);
		}
	}
	throw new Error(`${name}() braces never balanced`);
}

const register = new Function("return " + extractFunction("register"))();

const GLOBALS = [
	{ name: "alpha", displayName: "Alpha", isGlobals: true },
	{ name: "beta", isGlobals: true },
];

function buildCtx(overrides = {}) {
	const perms = new Set(overrides.perms || ["collection.view", "entry.edit"]);
	const store = {
		can: jest.fn((perm) => perms.has(perm)),
		get: jest.fn((key) => (key === "collections" ? (overrides.collections || GLOBALS) : undefined)),
		loadCollections: jest.fn(async () => overrides.collections || GLOBALS),
		...(overrides.store || {}),
	};
	const ctx = {
		store,
		i18n: {
			t: jest.fn((key, params) => (params ? `${key}::${JSON.stringify(params)}` : key)),
		},
		escapeHtml: jest.fn((s) => String(s)),
		pageTitle: { textContent: "" },
		contentArea: { innerHTML: "" },
		setActiveNav: jest.fn(),
		setBreadcrumbs: jest.fn(),
		loadGlobalsCard: jest.fn(async () => {}),
		loadGlobalComponents: jest.fn(async () => {}),
		...(overrides.ctx || {}),
	};
	return { ctx, store };
}

function captureHandler(overrides = {}) {
	const { ctx, store } = buildCtx(overrides);
	const registrations = [];
	register(
		{ register: (routePath, handler) => registrations.push({ routePath, handler }) },
		ctx,
	);
	global.lucide = { createIcons: jest.fn() };
	return { registrations, ctx, store };
}

describe("/globals route module", () => {
	test("registers the /globals route", () => {
		const { registrations } = captureHandler();
		expect(registrations).toHaveLength(1);
		expect(registrations[0].routePath).toBe("/globals");
	});

	test("denies access before any load or navigation", async () => {
		const { registrations, ctx, store } = captureHandler({ perms: [] });
		await registrations[0].handler();
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(ctx.contentArea.innerHTML).toContain("You do not have permission to access globals.");
		expect(store.loadCollections).not.toHaveBeenCalled();
		expect(ctx.setActiveNav).not.toHaveBeenCalled();
	});

	test("one card per globals collection: first open, the rest hidden", async () => {
		const { registrations, ctx } = captureHandler();
		await registrations[0].handler();
		expect(ctx.setActiveNav).toHaveBeenCalledWith("globals");
		expect(ctx.pageTitle.textContent).toBe("page.globals");
		expect(ctx.setBreadcrumbs).toHaveBeenCalledWith([]);
		const html = ctx.contentArea.innerHTML;
		expect(html).toContain('data-globals="alpha"');
		expect(html).toContain('data-globals="beta"');
		expect(html).toContain('data-action="toggleGlobalsCard"');
		expect(html).toContain('data-params=\'{"raw":"alpha"}\'');
		// displayName wins over name; the bare name is the fallback
		expect(html).toContain("Alpha");
		expect(html).toContain('class="globals-badge"');
		// first card open, second collapsed
		const firstOpen = html.indexOf('globals-card is-open');
		const secondHidden = html.indexOf('id="globals-slot-beta" hidden');
		expect(firstOpen).toBeGreaterThan(-1);
		expect(secondHidden).toBeGreaterThan(-1);
		expect(html).toContain('aria-expanded="true"');
		expect(html).toContain('aria-expanded="false"');
		expect(global.lucide.createIcons).toHaveBeenCalled();
	});

	test("cards load per collection with the entry.edit-derived editable flag", async () => {
		const { registrations, ctx } = captureHandler();
		await registrations[0].handler();
		expect(ctx.loadGlobalsCard).toHaveBeenCalledTimes(2);
		expect(ctx.loadGlobalsCard).toHaveBeenNthCalledWith(1, "alpha", true);
		expect(ctx.loadGlobalsCard).toHaveBeenNthCalledWith(2, "beta", true);
	});

	test("without entry.edit the cards load read-only", async () => {
		const { registrations, ctx } = captureHandler({ perms: ["collection.view"] });
		await registrations[0].handler();
		expect(ctx.loadGlobalsCard).toHaveBeenNthCalledWith(1, "alpha", false);
	});

	test("no globals collection: empty state, no card loads", async () => {
		const { registrations, ctx } = captureHandler({
			collections: [{ name: "news", isGlobals: false }],
		});
		await registrations[0].handler();
		expect(ctx.contentArea.innerHTML).toContain("globals.none");
		expect(ctx.loadGlobalsCard).not.toHaveBeenCalled();
	});

	test("admin reaches the components section and its loader", async () => {
		const { registrations, ctx } = captureHandler({
			perms: ["collection.view", "entry.edit", "admin"],
		});
		await registrations[0].handler();
		expect(ctx.contentArea.innerHTML).toContain("globals-components");
		expect(ctx.contentArea.innerHTML).toContain('id="globals-components-slot"');
		expect(ctx.loadGlobalComponents).toHaveBeenCalledTimes(1);
	});

	test("without admin: no components section, loader never called", async () => {
		const { registrations, ctx } = captureHandler();
		await registrations[0].handler();
		expect(ctx.contentArea.innerHTML).not.toContain("globals-components");
		expect(ctx.loadGlobalComponents).not.toHaveBeenCalled();
	});
});
