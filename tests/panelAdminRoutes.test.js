/**
 * QUALITY-02 — characterization test for the admin route module (route wave,
 * task #10).
 *
 * The three contiguous management views — /blueprints (old region 623-661),
 * /users (662-715) and /api-tokens (716-768) — plus the /change-password
 * registration (old initRoutes() tail) move to panel/js/routes/admin.js.
 * This spec pins the behaviour read off those handlers before the move: the
 * per-route permission gates (collection.edit vs user.manage), the nav and
 * title sets, the blueprints grid with its permission-gated create button
 * and empty state, the users table rows with role badges and the
 * deleteUserConfirm action, the api-tokens skeleton with its load failure
 * branch, and the direct window.renderChangePasswordPage mapping.
 *
 * renderCollectionCard ships in components/dashboardViews.js (GODFILE-22
 * stage 1, issue #130 — the collections grid reaches it through its ctx)
 * and arrives injected; window.renderTokenTable and
 * window.renderChangePasswordPage stay bare window globals — the spec
 * provides them.
 */

const fs = require("fs");
const path = require("path");

const MODULE_PATH = path.join(__dirname, "..", "panel", "js", "routes", "admin.js");
const source = fs.readFileSync(MODULE_PATH, "utf8");

function extractFunction(name) {
	const at = source.indexOf(`function ${name}(`);
	if (at === -1) throw new Error(`${name}() is missing from routes/admin.js`);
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

const COLLECTIONS = [
	{ slug: "news", name: "News", entries: 3 },
	{ slug: "events", name: "Events", entries: 0 },
];
const USERS = [
	{ username: "alice", role: "admin" },
	"bob",
];

function buildCtx(overrides = {}) {
	const perms = new Set(overrides.perms || [
		"collection.edit",
		"collection.create",
		"user.manage",
	]);
	const storeState = {
		collections: COLLECTIONS,
		users: USERS,
		...(overrides.storeState || {}),
	};
	const store = {
		can: jest.fn((perm) => (overrides.denied ? false : perms.has(perm))),
		isManaged: jest.fn(() => overrides.managed === true),
		get: jest.fn((key) => storeState[key]),
		loadCollections: jest.fn(async () => COLLECTIONS),
		loadUsers: jest.fn(async () => USERS),
		loadApiTokens: jest.fn(async () => []),
		loadMcpActivity: jest.fn(async () => null),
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
		showLoading: jest.fn(),
		hideLoading: jest.fn(),
		renderCollectionCard: jest.fn((col) => `<article>${col.slug}</article>`),
		...(overrides.ctx || {}),
	};
	return { ctx, store, storeState };
}

function captureHandlers(overrides = {}) {
	const { ctx, store, storeState } = buildCtx(overrides);
	const registrations = [];
	// set BEFORE register(): the /change-password registration evaluates
	// window.renderChangePasswordPage at registration time (verbatim move)
	global.window = global.window || {};
	global.window.renderTokenTable = jest.fn();
	global.window.renderMcpActivityTable = jest.fn();
	global.window.renderChangePasswordPage = jest.fn();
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

describe("admin route module", () => {
	test("registers the views and the change-password mapping in order", () => {
		const { registrations } = captureHandlers();
		expect(registrations.map((r) => r.routePath)).toEqual([
			"/blueprints",
			"/users",
			"/api-tokens",
			"/mcp-activity",
			"/change-password",
		]);
	});

	test("/blueprints denies without collection.edit", async () => {
		const { registrations, ctx, store } = captureHandlers({ denied: true });
		await findRoute(registrations, "/blueprints").handler();
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(ctx.safeText).toHaveBeenCalledWith(ctx.contentArea, "page.access_denied.", "text-center");
		expect(store.loadCollections).not.toHaveBeenCalled();
	});

	test("/blueprints happy: grid of collection cards with mode blueprint", async () => {
		const { registrations, ctx, store } = captureHandlers();
		await findRoute(registrations, "/blueprints").handler();
		expect(ctx.setActiveNav).toHaveBeenCalledWith("blueprints");
		expect(ctx.pageTitle.textContent).toBe("page.blueprints");
		expect(store.loadCollections).toHaveBeenCalled();
		expect(ctx.renderCollectionCard).toHaveBeenCalledTimes(2);
		expect(ctx.renderCollectionCard).toHaveBeenCalledWith(COLLECTIONS[0], { mode: "blueprint" });
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("heading.all_blueprints");
		expect(html).toContain("data-action=\"showCreateCollectionModal\"");
	});

	test("/blueprints empty state: catalog needles and the create gate", async () => {
		const { registrations, ctx } = captureHandlers({
			storeState: { collections: [] },
			perms: ["collection.edit"],
		});
		await findRoute(registrations, "/blueprints").handler();
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("heading.no_blueprints");
		expect(html).toContain("heading.no_blueprints_desc");
		expect(ctx.icon).toHaveBeenCalledWith("align-justify", 48);
		expect(html).not.toContain("showCreateCollectionModal");
	});

	test("/users denies without user.manage", async () => {
		const { registrations, ctx, store } = captureHandlers({ denied: true });
		await findRoute(registrations, "/users").handler();
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(store.loadUsers).not.toHaveBeenCalled();
	});

	test("/users happy: rows with role badge and gated actions", async () => {
		const { registrations, ctx, store } = captureHandlers();
		await findRoute(registrations, "/users").handler();
		expect(ctx.setActiveNav).toHaveBeenCalledWith("users");
		expect(store.loadUsers).toHaveBeenCalled();
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("heading.all_users");
		expect(html).toContain("role-badge role-admin");
		expect(html).toContain('data-action="deleteUserConfirm"');
		expect(html).toContain('data-action="showEditUserModal"');
		expect(html).toContain('data-params=\'{"username":"alice","role":"admin"}\'');
	});

	test("/users empty: the users.none row", async () => {
		const { registrations, ctx } = captureHandlers({ storeState: { users: [] } });
		await findRoute(registrations, "/users").handler();
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("users.none");
		expect(html).toContain('colspan="3"');
	});

	test("/api-tokens denies without user.manage", async () => {
		const { registrations, ctx, store } = captureHandlers({ denied: true });
		await findRoute(registrations, "/api-tokens").handler();
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(store.loadApiTokens).not.toHaveBeenCalled();
	});

	test("/api-tokens happy: skeleton, load, then the window renderer", async () => {
		const { registrations, ctx, store } = captureHandlers();
		await findRoute(registrations, "/api-tokens").handler();
		expect(ctx.setActiveNav).toHaveBeenCalledWith("api-tokens");
		expect(ctx.contentArea.innerHTML).toContain('id="token-list-header"');
		expect(ctx.contentArea.innerHTML).toContain('id="api-token-list"');
		expect(store.loadApiTokens).toHaveBeenCalled();
		expect(ctx.showLoading).toHaveBeenCalled();
		expect(ctx.hideLoading).toHaveBeenCalled();
		expect(global.window.renderTokenTable).toHaveBeenCalled();
	});

	test("/api-tokens load failure: the error text, no renderer call", async () => {
		const { registrations, ctx, store } = captureHandlers();
		store.loadApiTokens = jest.fn(async () => {
			throw new Error("nope");
		});
		await findRoute(registrations, "/api-tokens").handler();
		expect(ctx.safeText).toHaveBeenCalledWith(
			ctx.contentArea,
			expect.stringContaining("token.failed_load"),
			"text-center",
		);
		expect(global.window.renderTokenTable).not.toHaveBeenCalled();
	});

	test("/api-tokens header links the MCP activity view (MCP-06)", async () => {
		const { registrations, ctx } = captureHandlers();
		await findRoute(registrations, "/api-tokens").handler();
		expect(ctx.contentArea.innerHTML).toContain("/mcp-activity");
	});

	test("/mcp-activity denies without user.manage", async () => {
		const { registrations, ctx, store } = captureHandlers({ denied: true });
		await findRoute(registrations, "/mcp-activity").handler();
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(store.loadMcpActivity).not.toHaveBeenCalled();
	});

	test("/mcp-activity happy: filters, skeleton, load, then the window renderer", async () => {
		const { registrations, ctx, store } = captureHandlers();
		await findRoute(registrations, "/mcp-activity").handler();
		expect(ctx.setActiveNav).toHaveBeenCalledWith("mcp-activity");
		expect(ctx.pageTitle.textContent).toBe("page.mcp_activity");
		expect(ctx.contentArea.innerHTML).toContain('id="mcp-activity-actor"');
		expect(ctx.contentArea.innerHTML).toContain('id="mcp-activity-tool"');
		expect(ctx.contentArea.innerHTML).toContain('id="mcp-activity-tbody"');
		expect(ctx.contentArea.innerHTML).toContain("applyMcpActivityFilter");
		expect(store.loadMcpActivity).toHaveBeenCalledWith({});
		expect(ctx.showLoading).toHaveBeenCalled();
		expect(ctx.hideLoading).toHaveBeenCalled();
		expect(global.window.renderMcpActivityTable).toHaveBeenCalled();
	});

	test("/mcp-activity load failure: the error text, no renderer call", async () => {
		const { registrations, ctx, store } = captureHandlers();
		store.loadMcpActivity = jest.fn(async () => {
			throw new Error("nope");
		});
		await findRoute(registrations, "/mcp-activity").handler();
		expect(ctx.safeText).toHaveBeenCalledWith(
			ctx.contentArea,
			expect.stringContaining("mcp_activity.failed_load"),
			"text-center",
		);
		expect(global.window.renderMcpActivityTable).not.toHaveBeenCalled();
	});

	test("/change-password maps directly to the window renderer", () => {
		const { registrations } = captureHandlers();
		const reg = findRoute(registrations, "/change-password");
		expect(typeof reg.handler).toBe("function");
		reg.handler();
		expect(global.window.renderChangePasswordPage).toHaveBeenCalled();
	});
});
