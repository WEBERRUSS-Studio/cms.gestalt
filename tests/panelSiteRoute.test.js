/**
 * QUALITY-02 — characterization test for the /site route (route wave).
 *
 * The handler lived in the app.js IIFE (registration at the old line 1150)
 * before its extraction to panel/js/routes/site.js. This spec pins the
 * behaviour read off that handler before the move: permission denial before
 * any load or navigation, the three parallel config loads, the card layout
 * with its three settings slots, delegation to the tab renderers (which stay
 * in app.js — the action handlers share them), and the finish order
 * (renderers → icons → card toggles).
 *
 * The module is exercised through its real seam — register(router, ctx)
 * with a fake router and a fake dependency closure — the same
 * "dependency injection without bundling" the other panel specs practise.
 * lucide stays a bare global reference in the moved code (as in app.js),
 * so the spec provides global.lucide.
 */

const fs = require("fs");
const path = require("path");

const MODULE_PATH = path.join(__dirname, "..", "panel", "js", "routes", "site.js");
const source = fs.readFileSync(MODULE_PATH, "utf8");

function extractFunction(name) {
	const at = source.indexOf(`function ${name}(`);
	if (at === -1) throw new Error(`${name}() is missing from routes/site.js`);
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

const SITE_CONFIG = {
	site: { title: "A & B <test>", description: "desc" },
};
const LOCALES = [
	{ code: "de", name: "Deutsch" },
	{ code: "en", name: "English" },
];

function buildCtx(overrides = {}) {
	const ctx = {
		store: {
			can: jest.fn((perm) => perm === "site.settings"),
			get: jest.fn((key) =>
				key === "siteConfig" ? SITE_CONFIG : key === "availableLocales" ? LOCALES : undefined,
			),
			loadSiteConfig: jest.fn(async () => {}),
			loadLocales: jest.fn(async () => {}),
			loadCollections: jest.fn(async () => {}),
		},
		i18n: {
			t: jest.fn((key, params) => (params ? `${key}::${JSON.stringify(params)}` : key)),
		},
		escapeHtml: jest.fn((s) => String(s)),
		pageTitle: { textContent: "" },
		contentArea: { innerHTML: "" },
		setActiveNav: jest.fn(),
		setBreadcrumbs: jest.fn(),
		bindExtensionCardToggles: jest.fn(),
		renderGeneralSettingsTab: jest.fn(),
		renderLanguagesSettingsTab: jest.fn(),
		renderSystemSettingsTab: jest.fn(),
		...overrides,
	};
	return ctx;
}

function captureHandler(ctx) {
	const registrations = [];
	const router = {
		register: (routePath, handler) => registrations.push({ routePath, handler }),
	};
	register(router, ctx);
	return registrations;
}

beforeEach(() => {
	global.lucide = { createIcons: jest.fn() };
});

afterEach(() => {
	delete global.lucide;
});

describe("/site route module", () => {
	test("registers the /site route", () => {
		const regs = captureHandler(buildCtx());
		expect(regs).toHaveLength(1);
		expect(regs[0].routePath).toBe("/site");
	});

	test("denies access before any load, navigation or render", async () => {
		const ctx = buildCtx({
			store: {
				can: jest.fn(() => false),
				get: jest.fn(),
				loadSiteConfig: jest.fn(async () => {}),
				loadLocales: jest.fn(async () => {}),
				loadCollections: jest.fn(async () => {}),
			},
		});
		const [reg] = captureHandler(ctx);
		await reg.handler();
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(ctx.contentArea.innerHTML).toContain(
			"You do not have permission to access site settings.",
		);
		expect(ctx.store.loadSiteConfig).not.toHaveBeenCalled();
		expect(ctx.store.loadLocales).not.toHaveBeenCalled();
		expect(ctx.store.loadCollections).not.toHaveBeenCalled();
		expect(ctx.setActiveNav).not.toHaveBeenCalled();
		expect(ctx.renderGeneralSettingsTab).not.toHaveBeenCalled();
	});

	test("happy path: nav, title, empty breadcrumbs, three parallel loads", async () => {
		const ctx = buildCtx();
		const [reg] = captureHandler(ctx);
		await reg.handler();
		expect(ctx.setActiveNav).toHaveBeenCalledWith("site");
		expect(ctx.pageTitle.textContent).toBe("page.settings");
		expect(ctx.setBreadcrumbs).toHaveBeenCalledWith([]);
		expect(ctx.store.loadSiteConfig).toHaveBeenCalledTimes(1);
		expect(ctx.store.loadLocales).toHaveBeenCalledTimes(1);
		expect(ctx.store.loadCollections).toHaveBeenCalledTimes(1);
	});

	test("renders the three settings cards with their slots", async () => {
		const ctx = buildCtx();
		const [reg] = captureHandler(ctx);
		await reg.handler();
		const html = ctx.contentArea.innerHTML;
		expect(html).toContain('data-extension="settings-general"');
		expect(html).toContain("is-open");
		expect(html).toContain('id="settings-slot-general"');
		expect(html).toContain('data-extension="settings-languages"');
		expect(html).toContain('id="settings-slot-languages"');
		expect(html).toContain('data-extension="settings-system"');
		expect(html).toContain('id="settings-slot-system"');
		// the site title and the locale count flow into the card subtitles
		expect(ctx.escapeHtml).toHaveBeenCalledWith("A & B <test>");
		expect(ctx.i18n.t).toHaveBeenCalledWith("locale.configured", { count: 2 });
	});

	test("delegates card contents to the three tab renderers", async () => {
		const ctx = buildCtx();
		const [reg] = captureHandler(ctx);
		await reg.handler();
		expect(ctx.renderGeneralSettingsTab).toHaveBeenCalledTimes(1);
		expect(ctx.renderLanguagesSettingsTab).toHaveBeenCalledTimes(1);
		expect(ctx.renderSystemSettingsTab).toHaveBeenCalledTimes(1);
	});

	test("finish order: renderers → icons → card toggles", async () => {
		const ctx = buildCtx();
		const [reg] = captureHandler(ctx);
		await reg.handler();
		const order = [
			ctx.renderGeneralSettingsTab.mock.invocationCallOrder[0],
			ctx.renderLanguagesSettingsTab.mock.invocationCallOrder[0],
			ctx.renderSystemSettingsTab.mock.invocationCallOrder[0],
			global.lucide.createIcons.mock.invocationCallOrder[0],
			ctx.bindExtensionCardToggles.mock.invocationCallOrder[0],
		];
		expect(order).toEqual([...order].sort((a, b) => a - b));
		expect(global.lucide.createIcons).toHaveBeenCalledTimes(1);
		expect(ctx.bindExtensionCardToggles).toHaveBeenCalledTimes(1);
	});
});
