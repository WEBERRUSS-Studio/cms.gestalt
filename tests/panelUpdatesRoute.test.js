/**
 * QUALITY-02 — characterization test for the updates route module (route
 * wave, task #10).
 *
 * The /updates registration and its single-caller helper
 * loadUpdateChannelInfo (old app.js region 11038-11066) move to
 * panel/js/routes/updates.js. This spec pins the behaviour read off those
 * before the move: the skeleton render, the admin gate on the channel facts,
 * the load-before-check order (the panelUpdateChannel invariant: the card
 * reads window.updateChannelInfo, so the facts must land first), and the
 * null-on-refusal branches.
 *
 * window.updateChannelInfo and window.checkForUpdates stay bare window
 * globals; api stays a bare window global — the spec provides them.
 */

const fs = require("fs");
const path = require("path");

const MODULE_PATH = path.join(__dirname, "..", "panel", "js", "routes", "updates.js");
const source = fs.readFileSync(MODULE_PATH, "utf8");

function extractFunction(name) {
	const at = source.indexOf(`function ${name}(`);
	if (at === -1) throw new Error(`${name}() is missing from routes/updates.js`);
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

function buildCtx(overrides = {}) {
	const ctx = {
		store: {
			can: jest.fn((perm) => (overrides.isAdmin === false ? false : perm === "admin")),
			isManaged: jest.fn(() => overrides.managed === true),
			...(overrides.store || {}),
		},
		i18n: { t: jest.fn((key) => key) },
		pageTitle: { textContent: "" },
		contentArea: { innerHTML: "" },
		setActiveNav: jest.fn(),
		setBreadcrumbs: jest.fn(),
		...(overrides.ctx || {}),
	};
	return { ctx };
}

function captureHandlers(overrides = {}) {
	const { ctx } = buildCtx(overrides);
	const registrations = [];
	const order = [];
	register(
		{ register: (routePath, handler) => registrations.push({ routePath, handler }) },
		ctx,
	);
	global.api = {
		get: jest.fn(async () => overrides.apiResult || { success: true, data: { channel: "stable" } }),
		path: jest.fn((p) => p),
	};
	// The panel's window global — the managed branch escapes its i18n output.
	global.escapeHtml = global.escapeHtml || ((s) => String(s));
	global.window = global.window || {};
	global.window.checkForUpdates = jest.fn(async () => {
		order.push("check");
	});
	order.push("init");
	return { registrations, ctx, order };
}

function findRoute(registrations) {
	const reg = registrations.find((r) => r.routePath === "/updates");
	if (!reg) throw new Error("route /updates is not registered");
	return reg;
}

describe("updates route module", () => {
	test("registers /updates", () => {
		const { registrations } = captureHandlers();
		expect(registrations.map((r) => r.routePath)).toEqual(["/updates"]);
	});

	test("happy: nav, title, breadcrumbs and the skeleton", async () => {
		const { registrations, ctx } = captureHandlers();
		await findRoute(registrations).handler();
		expect(ctx.setActiveNav).toHaveBeenCalledWith("updates");
		expect(ctx.pageTitle.textContent).toBe("page.updates");
		expect(ctx.setBreadcrumbs).toHaveBeenCalledWith([{ label: "Updates" }]);
		expect(ctx.contentArea.innerHTML).toContain('id="update-status"');
		expect(ctx.contentArea.innerHTML).toContain("alert-info");
	});

	// MGD-05: the update mutations are refused at the server in managed mode
	// and the nav item is hidden — the route is a deep link now, and a deep
	// link gets the managed state with a way back, not a dead end.
	test("managed: the managed state renders and no update check runs", async () => {
		const { registrations, ctx } = captureHandlers({ managed: true });
		await findRoute(registrations).handler();
		expect(ctx.contentArea.innerHTML).toContain("managed.updates_title");
		expect(ctx.contentArea.innerHTML).toContain("managed.updates_body");
		expect(ctx.contentArea.innerHTML).toContain("managed.back_to_dashboard");
		expect(ctx.contentArea.innerHTML).not.toContain('id="update-status"');
		expect(global.window.checkForUpdates).not.toHaveBeenCalled();
	});

	test("not managed: the dashboard skeleton renders and the check runs", async () => {
		const { registrations, ctx } = captureHandlers();
		await findRoute(registrations).handler();
		expect(ctx.contentArea.innerHTML).toContain('id="update-status"');
		expect(global.window.checkForUpdates).toHaveBeenCalled();
	});

	test("the channel facts land before the card renders (loadUpdateChannelInfo first)", async () => {
		const { registrations, order } = captureHandlers();
		global.window.checkForUpdates = async () => {
			order.push("check");
		};
		await findRoute(registrations).handler();
		expect(order.indexOf("check")).toBeGreaterThan(-1);
		// the invariant itself, as a source needle (panelUpdateChannel pins it too)
		expect(source).toContain("window.updateChannelInfo = await loadUpdateChannelInfo()");
		expect(source.indexOf("loadUpdateChannelInfo()")).toBeLessThan(
			source.indexOf("await window.checkForUpdates()"),
		);
	});

	test("the facts are fetched through api.path and assigned to the window", async () => {
		const { registrations } = captureHandlers();
		await findRoute(registrations).handler();
		expect(global.api.path).toHaveBeenCalledWith("/api/update/info.php");
		expect(global.window.updateChannelInfo).toEqual({ channel: "stable" });
	});

	test("a non-admin gets null facts and no fetch", async () => {
		const { registrations } = captureHandlers({ isAdmin: false });
		await findRoute(registrations).handler();
		expect(global.api.get).not.toHaveBeenCalled();
		expect(global.window.updateChannelInfo).toBeNull();
	});

	test("a refused response yields null facts", async () => {
		const { registrations } = captureHandlers({ apiResult: { success: false } });
		await findRoute(registrations).handler();
		expect(global.window.updateChannelInfo).toBeNull();
	});

	test("a throwing fetch yields null facts instead of breaking the page", async () => {
		const { registrations } = captureHandlers();
		global.api.get = jest.fn(async () => {
			throw new Error("boom");
		});
		await findRoute(registrations).handler();
		expect(global.window.updateChannelInfo).toBeNull();
	});
});
