/**
 * QUALITY-02 — characterization test for the /trash route (route wave).
 *
 * The handler lived in the app.js IIFE (registration at the old line 1021)
 * before its extraction to panel/js/routes/trash.js. This spec pins the
 * behaviour read off that handler before the move: permission denial
 * (file.edit) before any load or navigation, the loading flag around the
 * fetch, the empty state's catalog attributes, the toolbar + per-item
 * markup with its action buttons and data-params, and the error path
 * through safeRender.
 *
 * The module is exercised through its real seam — register(router, ctx)
 * with a fake router and a fake dependency closure — the same
 * "dependency injection without bundling" the other panel specs practise.
 * The window.* trash actions (restoreTrashItem, deleteTrashItem,
 * emptyTrashAll) are data-action handlers, not part of this seam — they moved
 * to components/fileUsage.js with the File usage section (GODFILE-22 stage 3,
 * issue #167); the route markup keeps resolving them through the registry.
 */

const fs = require("fs");
const path = require("path");

const MODULE_PATH = path.join(__dirname, "..", "panel", "js", "routes", "trash.js");
const source = fs.readFileSync(MODULE_PATH, "utf8");

const register = new Function(
	`${source.replace("export function register", "function register")}\nreturn register;`,
)();

const TRASH_ITEMS = [
	{
		title: "Old Page",
		slug: "old-page",
		collectionName: "pages",
		deletedAtFormatted: "2026-12-01 10:00",
		deletedBy: "admin",
	},
	{
		// empty title → the slug is the fallback (title || slug || "untitled")
		title: "",
		slug: "news-item",
		collectionName: "news",
		deletedAtFormatted: "2026-12-02 09:30",
		deletedBy: "editor",
	},
	{
		// empty title and slug → the "untitled" rung of the same chain
		title: "",
		slug: "",
		collectionName: "pages",
		deletedAtFormatted: "2026-12-03 08:00",
		deletedBy: "admin",
	},
];

function buildCtx(overrides = {}) {
	return {
		store: {
			can: jest.fn((perm) => perm === "file.edit"),
			get: jest.fn(),
			set: jest.fn(),
			loadTrash: jest.fn(async () => []),
		},
		i18n: {
			t: jest.fn((key, params) => (params ? `${key}::${JSON.stringify(params)}` : key)),
		},
		icon: jest.fn(() => "<svg></svg>"),
		escapeHtml: jest.fn((s) => String(s)),
		safeText: jest.fn(),
		safeRender: jest.fn(),
		pageTitle: { textContent: "" },
		contentArea: { innerHTML: "" },
		setActiveNav: jest.fn(),
		setBreadcrumbs: jest.fn(),
		...overrides,
	};
}

function captureHandler(ctx) {
	const registrations = [];
	const router = {
		register: (routePath, handler) => registrations.push({ routePath, handler }),
	};
	register(router, ctx);
	return registrations;
}

describe("/trash route module", () => {
	test("registers the /trash route", () => {
		const regs = captureHandler(buildCtx());
		expect(regs).toHaveLength(1);
		expect(regs[0].routePath).toBe("/trash");
	});

	test("denies access before any load, navigation or loading flag", async () => {
		const ctx = buildCtx({
			store: {
				can: jest.fn(() => false),
				get: jest.fn(),
				set: jest.fn(),
				loadTrash: jest.fn(async () => []),
			},
		});
		const [reg] = captureHandler(ctx);
		await reg.handler();
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(ctx.safeText).toHaveBeenCalledWith(
			ctx.contentArea,
			"trash.access_denied",
			"text-center",
		);
		expect(ctx.i18n.t).toHaveBeenCalledWith("trash.access_denied");
		expect(ctx.store.loadTrash).not.toHaveBeenCalled();
		expect(ctx.setActiveNav).not.toHaveBeenCalled();
		expect(ctx.store.set).not.toHaveBeenCalled();
	});

	test("empty state: nav, title, breadcrumbs, loading flag, catalog attributes", async () => {
		const ctx = buildCtx();
		const [reg] = captureHandler(ctx);
		await reg.handler();
		expect(ctx.setActiveNav).toHaveBeenCalledWith("trash");
		expect(ctx.pageTitle.textContent).toBe("page.trash");
		expect(ctx.setBreadcrumbs).toHaveBeenCalledWith([]);
		expect(ctx.store.set).toHaveBeenCalledWith("loading", true);
		expect(ctx.store.loadTrash).toHaveBeenCalledWith("");
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain('data-i18n="heading.trash_empty"');
		expect(html).toContain('data-i18n="heading.trash_empty_desc"');
		expect(ctx.icon).toHaveBeenCalledWith("trash-2", 48);
		expect(ctx.store.set).toHaveBeenLastCalledWith("loading", false);
	});

	test("items: toolbar, count, per-item markup and action buttons", async () => {
		const ctx = buildCtx({
			store: {
				can: jest.fn(() => true),
				get: jest.fn(),
				set: jest.fn(),
				loadTrash: jest.fn(async () => TRASH_ITEMS),
			},
		});
		const [reg] = captureHandler(ctx);
		await reg.handler();
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("trash-toolbar");
		// PANELUI-14: the count reads the catalog — the ctx mock renders the
		// key with its params.
		expect(html).toContain('trash.count::{"count":3}');
		expect(html).toContain("trash.empty_button");
		expect(html).toContain('data-action="emptyTrashAll"');
		expect(html).toContain('data-collection="pages"');
		expect(html).toContain('data-slug="old-page"');
		expect(html).toContain('data-action="restoreTrashItem"');
		expect(html).toContain('data-action="deleteTrashItem"');
		// the title fallback chain: slug rung, then the untitled rung
		expect(html).toContain(">news-item<");
		expect(html).toContain(">untitled<");
		expect(ctx.i18n.t).toHaveBeenCalledWith("action.delete");
		expect(ctx.i18n.t).toHaveBeenCalledWith("trash.deleted_at", {
			date: "2026-12-01 10:00",
		});
		expect(ctx.i18n.t).toHaveBeenCalledWith("trash.deleted_by", { user: "admin" });
		expect(ctx.i18n.t).toHaveBeenCalledWith("action.restore");
		expect(html).toContain("action.restore");
		expect(html).not.toContain("deleted 2026-12-01 10:00");
		expect(html).not.toContain(">Restore</button>");
		expect(ctx.icon).toHaveBeenCalledWith("file-text", 18);
		// data-params carry collection + slug for both actions
		expect(html).toContain(
			`data-params='{"collection":"news","slug":"news-item"}'`,
		);
		expect(ctx.store.set).toHaveBeenLastCalledWith("loading", false);
	});

	test("a store-recorded load failure is not rendered as an empty trash", async () => {
		const ctx = buildCtx({
			store: {
				can: jest.fn(() => true),
				get: jest.fn((key) => (key === "error" ? "boom" : null)),
				set: jest.fn(),
				loadTrash: jest.fn(async () => []),
			},
		});
		const [reg] = captureHandler(ctx);
		await reg.handler();
		const [el, html] = ctx.safeRender.mock.calls[0];
		expect(el).toBe(ctx.contentArea);
		expect(html).toContain("alert-error");
		expect(html).not.toContain('data-i18n="heading.trash_empty"');
		expect(ctx.i18n.t).toHaveBeenCalledWith("error.failed_load_trash", {
			error: "boom",
		});
	});

	test("error path: safeRender with the catalog error, loading flag still cleared", async () => {
		const ctx = buildCtx({
			store: {
				can: jest.fn(() => true),
				get: jest.fn(),
				set: jest.fn(),
				loadTrash: jest.fn(async () => {
					throw new Error("boom");
				}),
			},
		});
		const [reg] = captureHandler(ctx);
		await reg.handler();
		const [el, html] = ctx.safeRender.mock.calls[0];
		expect(el).toBe(ctx.contentArea);
		expect(html).toContain("alert-error");
		expect(html).not.toContain('data-i18n="heading.trash_empty"');
		expect(ctx.i18n.t).toHaveBeenCalledWith("error.failed_load_trash", { error: "boom" });
		expect(ctx.store.set).toHaveBeenLastCalledWith("loading", false);
	});
});
