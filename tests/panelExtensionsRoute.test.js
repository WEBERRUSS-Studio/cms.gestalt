/**
 * QUALITY-02 — characterization test for the extensions route module (route
 * wave, task #10).
 *
 * The /extensions registration (old app.js region 10897-11036) moves to
 * panel/js/routes/extensions.js. This spec pins the behaviour read off the
 * handler before the move: nav/title/breadcrumbs, the API payload unwrap
 * (body.data || body), the alphabetical locale-aware sort, the filter chips
 * carrying catalog counts (the E40 needle), the card rendering with status
 * spans, the post-render lucide/bind wiring, and the error branch.
 *
 * EXTUX-04 (Decision 0059) reduced the page: the upload button, the
 * generator form and the activate/deactivate/delete buttons are gone — the
 * lifecycle is the operator channel's. The pins below hold the reduced
 * state: the list, the settings entry, the operator notice, no doors.
 *
 * bindExtensionCardToggles and extensionDescriptionParts moved to
 * components/extensionCards.js (GODFILE-17 PR C, issue #109) and arrive injected
 * through the seam; api, lucide and window.BASE_URL stay bare globals — the
 * spec provides them.
 */

const fs = require("fs");
const path = require("path");

const MODULE_PATH = path.join(__dirname, "..", "panel", "js", "routes", "extensions.js");
const source = fs.readFileSync(MODULE_PATH, "utf8");

function extractFunction(name) {
	const at = source.indexOf(`function ${name}(`);
	if (at === -1) throw new Error(`${name}() is missing from routes/extensions.js`);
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

const EXTENSIONS = [
	{
		slug: "zebra",
		name: "Zebra Pack",
		version: "1.2.0",
		active: true,
		description: "First sentence. Second sentence.",
		panel_url: "zebra/panel.php",
	},
	{
		slug: "alpha",
		name: "alpha tools",
		version: "0.9.0",
		active: false,
		description: "",
		panel_url: "alpha/panel.php",
	},
];

function buildCtx(overrides = {}) {
	const ctx = {
		i18n: {
			t: jest.fn((key, params) => (params ? `${key}::${JSON.stringify(params)}` : key)),
		},
		escapeHtml: jest.fn((s) => String(s)),
		icon: jest.fn(() => "<svg></svg>"),
		safeRender: jest.fn(),
		pageTitle: { textContent: "" },
		contentArea: { innerHTML: "" },
		setActiveNav: jest.fn(),
		setBreadcrumbs: jest.fn(),
		showLoading: jest.fn(),
		hideLoading: jest.fn(),
		bindExtensionCardToggles: jest.fn(),
		extensionDescriptionParts: jest.fn((d) => {
			const text = String(d || "");
			const cut = text.indexOf(". ");
			return cut === -1
				? { teaser: text, rest: "" }
				: { teaser: text.slice(0, cut + 1), rest: text.slice(cut + 2) };
		}),
		...(overrides.ctx || {}),
	};
	return { ctx };
}

function captureHandlers(payload) {
	const { ctx } = buildCtx();
	const registrations = [];
	register(
		{ register: (routePath, handler) => registrations.push({ routePath, handler }) },
		ctx,
	);
	global.api = {
		get: jest.fn(async () => payload),
		path: jest.fn((p) => p),
	};
	global.lucide = { createIcons: jest.fn() };
	global.window = global.window || {};
	global.window.BASE_URL = "http://test";
	return { registrations, ctx };
}

function payloadOf(list, extra = {}) {
	return { success: true, data: { extensions: list, cms_version: "0.1.0", ...extra } };
}

function findRoute(registrations) {
	const reg = registrations.find((r) => r.routePath === "/extensions");
	if (!reg) throw new Error("route /extensions is not registered");
	return reg;
}

describe("extensions route module", () => {
	test("registers /extensions", () => {
		const { registrations } = captureHandlers(payloadOf([]));
		expect(registrations.map((r) => r.routePath)).toEqual(["/extensions"]);
	});

	test("the E40 chip needle survives the move verbatim", () => {
		expect(source).toContain("const filterChip = (filter, key, count) =>");
	});

	test("happy: nav, title, breadcrumbs and the API fetch through api.path", async () => {
		const { registrations, ctx } = captureHandlers(payloadOf(EXTENSIONS));
		await findRoute(registrations).handler();
		expect(ctx.setActiveNav).toHaveBeenCalledWith("extensions");
		expect(ctx.pageTitle.textContent).toBe("page.extensions");
		expect(ctx.setBreadcrumbs).toHaveBeenCalledWith([]);
		expect(ctx.showLoading).toHaveBeenCalled();
		expect(global.api.path).toHaveBeenCalledWith("/api/extensions/index.php");
		expect(global.api.get).toHaveBeenCalled();
		expect(ctx.hideLoading).toHaveBeenCalled();
	});

	test("the payload is unwrapped from body.data and sorted alphabetically", async () => {
		const { registrations, ctx } = captureHandlers(payloadOf(EXTENSIONS));
		await findRoute(registrations).handler();
		const html = ctx.safeRender.mock.calls[0][1];
		// Zebra Pack sorts after alpha tools (case-insensitive, locale-aware)
		const zebra = html.indexOf('data-extension="zebra"');
		const alpha = html.indexOf('data-extension="alpha"');
		expect(zebra).toBeGreaterThan(-1);
		expect(alpha).toBeGreaterThan(-1);
		expect(alpha).toBeLessThan(zebra);
		expect(html).toContain("data-state=\"active\"");
		expect(html).toContain("data-state=\"inactive\"");
	});

	test("a payload without the data wrapper still renders", async () => {
		const { registrations, ctx } = captureHandlers({
			success: true,
			extensions: EXTENSIONS,
			cms_version: "0.1.0",
		});
		await findRoute(registrations).handler();
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain('data-extension="zebra"');
	});

	test("the filter chips carry catalog keys with counts", async () => {
		const { registrations, ctx } = captureHandlers(payloadOf(EXTENSIONS));
		await findRoute(registrations).handler();
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain('data-filter="all"');
		expect(html).toContain('data-filter="active"');
		expect(html).toContain('data-filter="inactive"');
		expect(ctx.i18n.t).toHaveBeenCalledWith("extension.filter_all_count", { count: 2 });
		expect(ctx.i18n.t).toHaveBeenCalledWith("extension.filter_active_count", { count: 1 });
	});

	test("cards carry the description split and the status spans", async () => {
		const { registrations, ctx } = captureHandlers(payloadOf(EXTENSIONS));
		await findRoute(registrations).handler();
		expect(ctx.extensionDescriptionParts).toHaveBeenCalledWith("First sentence. Second sentence.");
		const html = ctx.safeRender.mock.calls[0][1];
		expect(html).toContain("First sentence.");
		expect(html).toContain("extension-status-active");
		expect(html).toContain("extension-status-inactive");
		// EXTUX-04: the settings entry stays, the lifecycle buttons are gone.
		expect(html).toContain('data-action="toggleExtensionSettings"');
		expect(html).toContain('data-settings-url="http://test/zebra/panel.php?fragment=1"');
		expect(html).not.toContain('data-action="deleteExtension"');
		expect(html).not.toContain('data-action="activateExtension"');
		expect(html).not.toContain('data-action="deactivateExtension"');
	});

	test("post-render wiring: lucide icons and card toggles", async () => {
		const { registrations, ctx } = captureHandlers(payloadOf(EXTENSIONS));
		await findRoute(registrations).handler();
		expect(global.lucide.createIcons).toHaveBeenCalled();
		expect(ctx.bindExtensionCardToggles).toHaveBeenCalled();
	});

	test("a failing fetch renders the error alert and still hides the loading state", async () => {
		const { registrations, ctx } = captureHandlers(payloadOf(EXTENSIONS));
		global.api.get = jest.fn(async () => {
			throw new Error("boom");
		});
		await findRoute(registrations).handler();
		expect(ctx.contentArea.innerHTML).toContain("error.failed_load_extensions");
		expect(ctx.safeRender).not.toHaveBeenCalled();
		expect(ctx.hideLoading).toHaveBeenCalled();
	});

	// EXTUX-04 (Decision 0059) — the page carries no create/upload/toggle
	// doors: the lifecycle is the operator channel's, and the page explains
	// that with the managed_by_operator notice instead.
	describe("the reduction — no doors, a notice", () => {
		test("the rendered page carries the operator notice and no acts", async () => {
			const { registrations, ctx } = captureHandlers(payloadOf(EXTENSIONS));
			await findRoute(registrations).handler();
			const html = ctx.safeRender.mock.calls[0][1];
			expect(html).toContain("extension.managed_by_operator");
			expect(html).not.toContain("extension-upload-input");
			expect(html).not.toContain("manual:triggerExtensionUpload");
			expect(html).not.toContain('data-action="generateExtension"');
			expect(html).not.toContain("extension-generator");
			expect(html).not.toContain("extension.upload_btn");
		});

		test("the empty state points at the operator channel", async () => {
			const { registrations, ctx } = captureHandlers(payloadOf([]));
			await findRoute(registrations).handler();
			const html = ctx.safeRender.mock.calls[0][1];
			expect(html).toContain("cli/gestalt ext:install");
		});
	});
});
