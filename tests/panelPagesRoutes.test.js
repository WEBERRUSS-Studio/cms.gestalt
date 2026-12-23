/**
 * QUALITY-02 — characterization test for the pages route group (route wave,
 * task #9).
 *
 * The four registrations lived in the app.js IIFE before their extraction to
 * panel/js/routes/pages.js: /pages/create and /pages/translations and
 * /pages/:slug (old region 770–848, static-before-dynamic order) and the
 * /pages list (old initRoutes() block). This spec pins the behaviour read
 * off those handlers before the move: permission denial per route (note the
 * two denial styles — innerHTML vs safeText), the breadcrumb sets, the
 * default-locale fetch in /pages/:slug (including its swallowed failure),
 * the not-found branch, and the list rows with the template-drift marker,
 * the locale column and the permission-gated delete button.
 *
 * The module is exercised through its real seam — register(router, ctx)
 * with a fake router and a fake dependency closure. renderPageEditor and
 * renderPageTranslationOverview stay in app.js (the first has a deep
 * dependency tree, the second has callers outside the pages routes) and
 * arrive injected; api stays a bare window global — the spec provides
 * global.api.
 */

const fs = require("fs");
const path = require("path");

const MODULE_PATH = path.join(__dirname, "..", "panel", "js", "routes", "pages.js");
const source = fs.readFileSync(MODULE_PATH, "utf8");

const register = new Function(`${source.replace(/^export\s+/gm, "")}\nreturn register;`)();

const PAGES = [
	{
		slug: "home",
		title: "Home",
		content: { title: "Welcome" },
		template: "home",
		effectiveTemplate: "home",
		locale: "en",
		translations: { en: { exists: true }, de: { exists: true, is_outdated: false } },
	},
	{
		slug: "about",
		title: "About us",
		template: "about-old",
		effectiveTemplate: "about",
		locale: "en",
		translations: {},
	},
];

function buildCtx(overrides = {}) {
	const perms = new Set(overrides.perms || ["page.view", "page.create", "page.edit", "page.delete"]);
	const storeState = {
		pages: PAGES,
		currentPage: null,
		error: null,
		defaultLocale: "en",
		currentLocale: "en",
		...(overrides.storeState || {}),
	};
	const store = {
		can: jest.fn((perm) => (overrides.denied ? false : perms.has(perm))),
		get: jest.fn((key) => storeState[key]),
		loadSiteConfig: jest.fn(async () => {}),
		loadPages: jest.fn(async () => PAGES),
		loadLocales: jest.fn(async () => []),
		loadTranslationOverview: jest.fn(async () => ({ locales: {}, items: [] })),
		loadPage: jest.fn(async () => storeState.currentPage),
		...(overrides.store || {}),
	};
	const ctx = {
		store,
		i18n: {
			t: jest.fn((key, params) => (params ? `${key}::${JSON.stringify(params)}` : key)),
		},
		escapeHtml: jest.fn((s) => String(s)),
		icon: jest.fn(() => "<svg></svg>"),
		safeText: jest.fn(),
		safeRender: jest.fn(),
		pageTitle: { textContent: "" },
		contentArea: { innerHTML: "" },
		setActiveNav: jest.fn(),
		setBreadcrumbs: jest.fn(),
		renderPageEditor: jest.fn(),
		renderPageTranslationOverview: jest.fn(),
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
	global.api = { getPage: jest.fn(async () => ({ success: true, data: { locale: "en" } })) };
	return { registrations, ctx, store, storeState };
}

function findRoute(registrations, routePath) {
	const reg = registrations.find((r) => r.routePath === routePath);
	if (!reg) throw new Error(`route ${routePath} is not registered`);
	return reg;
}

describe("pages route group module", () => {
	test("registers the four pages routes, static before dynamic", () => {
		const { registrations } = captureHandlers();
		expect(registrations.map((r) => r.routePath)).toEqual([
			"/pages/create",
			"/pages/translations",
			"/pages/:slug",
			"/pages",
		]);
	});

	test("/pages/create denies without page.create", async () => {
		const { registrations, ctx, store } = captureHandlers({ denied: true });
		await findRoute(registrations, "/pages/create").handler();
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(ctx.contentArea.innerHTML).toContain("You do not have permission to create pages.");
		expect(store.loadSiteConfig).not.toHaveBeenCalled();
		expect(ctx.renderPageEditor).not.toHaveBeenCalled();
	});

	test("/pages/create happy: site config loaded, blank editor rendered", async () => {
		const { registrations, ctx, store } = captureHandlers();
		await findRoute(registrations, "/pages/create").handler();
		expect(ctx.pageTitle.textContent).toBe("panel.pages");
		expect(ctx.setBreadcrumbs).toHaveBeenCalledWith([
			{ label: "breadcrumb.pages", href: "/pages" },
			{ label: "breadcrumb.new_page" },
		]);
		expect(store.loadSiteConfig).toHaveBeenCalled();
		expect(ctx.renderPageEditor).toHaveBeenCalledWith(null);
	});

	test("/pages/translations denies without page.view (safeText style)", async () => {
		const { registrations, ctx, store } = captureHandlers({ denied: true });
		await findRoute(registrations, "/pages/translations").handler();
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(ctx.safeText).toHaveBeenCalledWith(ctx.contentArea, "page.access_denied.", "text-center");
		expect(store.loadPages).not.toHaveBeenCalled();
	});

	test("/pages/translations happy: overview loaded and delegated", async () => {
		const { registrations, ctx, store } = captureHandlers();
		const overview = { locales: { en: {} }, items: [] };
		store.loadTranslationOverview = jest.fn(async () => overview);
		await findRoute(registrations, "/pages/translations").handler();
		expect(ctx.setActiveNav).toHaveBeenCalledWith("pages");
		expect(ctx.pageTitle.textContent).toBe("page.pages");
		expect(store.loadPages).toHaveBeenCalled();
		expect(store.loadLocales).toHaveBeenCalled();
		expect(store.loadTranslationOverview).toHaveBeenCalledWith("pages");
		expect(ctx.renderPageTranslationOverview).toHaveBeenCalledWith(overview);
	});

	test("a missing overview reaches the renderer as an empty object", async () => {
		const { registrations, ctx, store } = captureHandlers();
		store.loadTranslationOverview = jest.fn(async () => null);
		await findRoute(registrations, "/pages/translations").handler();
		expect(ctx.renderPageTranslationOverview).toHaveBeenCalledWith({});
	});

	test("/pages/:slug denies without page.edit", async () => {
		const { registrations, ctx, store } = captureHandlers({ denied: true });
		await findRoute(registrations, "/pages/:slug").handler({ slug: "home" });
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(ctx.safeText).toHaveBeenCalledWith(
			ctx.contentArea,
			"You do not have permission to edit pages.",
			"text-center",
		);
		expect(store.loadPage).not.toHaveBeenCalled();
	});

	test("/pages/:slug on the default locale: no default-locale fetch", async () => {
		const { registrations, ctx, store, storeState } = captureHandlers();
		storeState.currentPage = { slug: "home", locale: "en" };
		await findRoute(registrations, "/pages/:slug").handler({ slug: "home" });
		expect(store.loadPage).toHaveBeenCalledWith("home");
		expect(global.api.getPage).not.toHaveBeenCalled();
		expect(ctx.renderPageEditor).toHaveBeenCalledWith(storeState.currentPage, null);
	});

	test("/pages/:slug on a translation: the default locale is fetched for source references", async () => {
		const { registrations, ctx, storeState } = captureHandlers({
			storeState: { currentLocale: "de" },
		});
		storeState.currentPage = { slug: "home", locale: "de" };
		await findRoute(registrations, "/pages/:slug").handler({ slug: "home" });
		expect(global.api.getPage).toHaveBeenCalledWith("home", "en");
		expect(ctx.renderPageEditor).toHaveBeenCalledWith(storeState.currentPage, { locale: "en" });
	});

	test("a failing default-locale fetch is swallowed — the editor still renders", async () => {
		const { registrations, ctx, storeState } = captureHandlers({
			storeState: { currentLocale: "de" },
		});
		storeState.currentPage = { slug: "home", locale: "de" };
		global.api.getPage = jest.fn(async () => {
			throw new Error("boom");
		});
		await findRoute(registrations, "/pages/:slug").handler({ slug: "home" });
		expect(ctx.renderPageEditor).toHaveBeenCalledWith(storeState.currentPage, null);
	});

	test("/pages/:slug without a page: not-found notice, no editor", async () => {
		const { registrations, ctx, storeState } = captureHandlers();
		storeState.currentPage = null;
		await findRoute(registrations, "/pages/:slug").handler({ slug: "ghost" });
		expect(ctx.renderPageEditor).not.toHaveBeenCalled();
		const [el, html] = ctx.safeRender.mock.calls[0];
		expect(el).toBe(ctx.contentArea);
		expect(html).toContain("page.not_found");
	});

	test("/pages/:slug load failure: explicit error and retry instead of not-found", async () => {
		const { registrations, ctx } = captureHandlers({
			storeState: {
				currentPage: null,
				error: "Simulated page store outage",
			},
		});
		await findRoute(registrations, "/pages/:slug").handler({ slug: "ghost" });
		expect(ctx.renderPageEditor).not.toHaveBeenCalled();
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("error.failed_load_page");
		expect(html).toContain("action.retry");
		expect(html).toContain('{"url":"/pages/ghost"}');
		expect(html).not.toContain("page.not_found");
	});

	test("/pages list denies without page.view (safeText style)", async () => {
		const { registrations, ctx, store } = captureHandlers({ denied: true });
		await findRoute(registrations, "/pages").handler();
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(ctx.safeText).toHaveBeenCalledWith(ctx.contentArea, "page.access_denied.", "text-center");
		expect(store.loadPages).not.toHaveBeenCalled();
	});

	test("/pages list: rows with title, locales, template drift and gated delete", async () => {
		const { registrations, ctx } = captureHandlers();
		await findRoute(registrations, "/pages").handler();
		expect(ctx.setActiveNav).toHaveBeenCalledWith("pages");
		const [el, html] = ctx.safeRender.mock.calls[0];
		expect(el).toBe(ctx.contentArea);
		expect(html).toContain("heading.all_pages");
		// content.title wins over title over slug; the bare slug is the fallback
		expect(html).toContain("Welcome");
		expect(html).toContain("About us");
		// locale column: existing codes joined, fallback to the page locale
		expect(html).toContain("en, de");
		// template drift: the marker and the tip
		expect(html).toContain("template-drift");
		expect(ctx.i18n.t).toHaveBeenCalledWith("page.effective_template_tip", {
			field: "about-old",
			effective: "about",
		});
		// delete button gated by page.delete, with the icon
		expect(html).toContain('data-action="deletePage"');
		expect(ctx.icon).toHaveBeenCalledWith("trash-2", 14);
		expect(html).toContain('data-params=\'{"url":"/pages/create"}\'');
	});

	test("/pages list without page.delete: no delete button", async () => {
		const { registrations, ctx } = captureHandlers({
			perms: ["page.view", "page.create", "page.edit"],
		});
		await findRoute(registrations, "/pages").handler();
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).not.toContain('data-action="deletePage"');
	});

	test("/pages list without page.edit: titles are text and edit actions are hidden", async () => {
		const { registrations, ctx } = captureHandlers({
			perms: ["page.view", "page.create"],
		});
		await findRoute(registrations, "/pages").handler();
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("Welcome");
		expect(html).toContain('class="page-title-text"');
		expect(html).not.toContain('class="page-title-link"');
		expect(html).not.toContain('data-params=\'{"url":"/pages/home"}\'');
		expect(html).toContain('data-params=\'{"url":"/pages/create"}\'');
	});

	test("/pages list without page.create: create is hidden and edit remains", async () => {
		const { registrations, ctx } = captureHandlers({
			perms: ["page.view", "page.edit"],
		});
		await findRoute(registrations, "/pages").handler();
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).not.toContain('data-params=\'{"url":"/pages/create"}\'');
		expect(html).toContain('data-params=\'{"url":"/pages/home"}\'');
	});

	test("/pages list empty: the info alert instead of the table", async () => {
		const { registrations, ctx, storeState } = captureHandlers();
		storeState.pages = [];
		await findRoute(registrations, "/pages").handler();
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("alert-info");
		expect(html).toContain("page.pages_desc");
		expect(html).not.toContain("page-table");
	});
});
