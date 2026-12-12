/**
 * QUALITY-02 — characterization test for the dashboard route module (route
 * wave, task #10).
 *
 * /dashboard (old app.js region 605-621) and the "/" default-route redirect
 * (old initRoutes() tail) move to panel/js/routes/dashboard.js. This spec
 * pins the behaviour read off those handlers before the move: no permission
 * gate on the dashboard, the activity fetch with the injected
 * DASHBOARD_ACTIVITY_LIMIT, the success/failure branches and the finally
 * hideLoading, and the "/" redirect.
 *
 * renderDashboard ships in components/dashboardViews.js (GODFILE-22 stage 1,
 * issue #130 — it moved with the refresh path that calls it, measured) and
 * arrives injected; api stays a bare window global.
 */

const fs = require("fs");
const path = require("path");

const MODULE_PATH = path.join(__dirname, "..", "panel", "js", "routes", "dashboard.js");
const source = fs.readFileSync(MODULE_PATH, "utf8");

function extractFunction(name) {
	const at = source.indexOf(`function ${name}(`);
	if (at === -1) throw new Error(`${name}() is missing from routes/dashboard.js`);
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
		setBreadcrumbs: jest.fn(),
		setActiveNav: jest.fn(),
		showLoading: jest.fn(),
		hideLoading: jest.fn(),
		DASHBOARD_ACTIVITY_LIMIT: 12,
		renderDashboard: jest.fn(),
		...(overrides.ctx || {}),
	};
	return { ctx };
}

function captureHandlers(overrides = {}) {
	const { ctx } = buildCtx(overrides);
	const registrations = [];
	register(
		{ register: (routePath, handler) => registrations.push({ routePath, handler }), navigate: jest.fn() },
		ctx,
	);
	global.api = { getActivityLog: jest.fn(async () => ({ success: true, data: { items: [] } })) };
	return { registrations, ctx };
}

function findRoute(registrations, routePath) {
	const reg = registrations.find((r) => r.routePath === routePath);
	if (!reg) throw new Error(`route ${routePath} is not registered`);
	return reg;
}

describe("dashboard route module", () => {
	test("registers /dashboard and the / redirect", () => {
		const { registrations } = captureHandlers();
		expect(registrations.map((r) => r.routePath)).toEqual(["/dashboard", "/"]);
	});

	test("/dashboard: nav, breadcrumbs, loading and the activity fetch", async () => {
		const { registrations, ctx } = captureHandlers();
		await findRoute(registrations, "/dashboard").handler();
		expect(ctx.setBreadcrumbs).toHaveBeenCalledWith([]);
		expect(ctx.setActiveNav).toHaveBeenCalledWith("dashboard");
		expect(ctx.showLoading).toHaveBeenCalled();
		expect(global.api.getActivityLog).toHaveBeenCalledWith(1, 12);
		expect(ctx.renderDashboard).toHaveBeenCalledWith({ items: [] });
		expect(ctx.hideLoading).toHaveBeenCalled();
	});

	test("the activity limit comes from the closure, not a hardcoded 12", async () => {
		const { registrations, ctx } = captureHandlers({
			ctx: { DASHBOARD_ACTIVITY_LIMIT: 7 },
		});
		await findRoute(registrations, "/dashboard").handler();
		expect(global.api.getActivityLog).toHaveBeenCalledWith(1, 7);
	});

	test("a failing fetch is logged and still hides the loading state", async () => {
		const { registrations, ctx } = captureHandlers();
		global.api.getActivityLog = jest.fn(async () => {
			throw new Error("boom");
		});
		const spy = jest.spyOn(console, "error").mockImplementation(() => {});
		await findRoute(registrations, "/dashboard").handler();
		expect(spy).toHaveBeenCalled();
		spy.mockRestore();
		expect(ctx.renderDashboard).not.toHaveBeenCalled();
		expect(ctx.hideLoading).toHaveBeenCalled();
	});

	test("a failed response renders nothing but hides the loading state", async () => {
		const { registrations, ctx } = captureHandlers();
		global.api.getActivityLog = jest.fn(async () => ({ success: false }));
		await findRoute(registrations, "/dashboard").handler();
		expect(ctx.renderDashboard).not.toHaveBeenCalled();
		expect(ctx.hideLoading).toHaveBeenCalled();
	});

	test('/" redirects to /dashboard', () => {
		const { registrations } = captureHandlers();
		const router = { register: jest.fn(), navigate: jest.fn() };
		register(router, buildCtx().ctx);
		const home = router.register.mock.calls.find((c) => c[0] === "/");
		home[1]();
		expect(router.navigate).toHaveBeenCalledWith("/dashboard");
	});
});
