/**
 * MCP-06 — components/mcpActivity.js: the activity view's renderer and
 * filter action, evaluated for real.
 *
 * The module is a classic-script IIFE; the route (routes/admin.js,
 * /mcp-activity) renders the skeleton and calls window.renderMcpActivityTable,
 * the filter button dispatches through the registry. This spec is the net:
 * the records shape (catalog §8 — names and ids only), the count line, the
 * empty state, the filter's reload, and the two safety seams the view
 * carries — the records are server data and render escaped, and a refused
 * load toasts the server's own message instead of dying silently (the
 * store slice is transparent on purpose, storeActions' TRANSPARENT set).
 *
 * The harness is the panelUserTokenActions spec's: tests/setup.js mocks
 * document.getElementById to null, the proto restoration brings the real
 * DOM back, the fixture lives in it, and the module resolves its free
 * variables (store, i18n, escapeHtml, …) as window globals at call time.
 */

const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);

document.body.innerHTML =
	'<input id="mcp-activity-actor">' +
	'<input id="mcp-activity-tool">' +
	'<div id="mcp-activity-count"></div>' +
	'<div id="mcp-activity-list" class="data-list" style="display:none">' +
	'<div id="mcp-activity-empty" class="empty-state" style="display:none"></div>' +
	"<table><thead></thead><tbody id=\"mcp-activity-tbody\"></tbody></table>" +
	"</div>";

const registered = new Map();
global.registerAction = (name, handler) => registered.set(name, handler);
global.window.registerAction = global.registerAction;

const i18n = {
	t: (key, params) => (params ? `${key}${JSON.stringify(params)}` : `t:${key}`),
};
const store = {
	state: { mcpActivity: null },
	loadMcpActivity: jest.fn(),
};
const showToast = jest.fn();
const showLoading = jest.fn();
const hideLoading = jest.fn();

global.i18n = i18n;
global.store = store;
global.showToast = showToast;
global.showLoading = showLoading;
global.hideLoading = hideLoading;
// The real escapeHtml (components/utilities.js) escapes via textContent +
// the quote pass; this mock carries the same semantics so the escaping pin
// below measures the component's call, not a no-op.
global.escapeHtml = (s) =>
	String(s ?? "")
		.replace(/&/g, "&amp;")
		.replace(/</g, "&lt;")
		.replace(/>/g, "&gt;")
		.replace(/"/g, "&quot;")
		.replace(/'/g, "&#39;");

require("../panel/js/components/mcpActivity.js");

const RECORD = {
	ts: "2026-12-12T10:00:00+00:00",
	actor: "anna",
	tool: "create_entry_draft",
	target: { collection: "news", slug: "draft-1" },
	result: "ok",
};

beforeEach(() => {
	store.state.mcpActivity = null;
	store.loadMcpActivity.mockReset();
	store.loadMcpActivity.mockResolvedValue({ success: true });
	showToast.mockReset();
	showLoading.mockReset();
	hideLoading.mockReset();
	document.getElementById("mcp-activity-tbody").innerHTML = "";
	document.getElementById("mcp-activity-count").textContent = "";
	document.getElementById("mcp-activity-actor").value = "";
	document.getElementById("mcp-activity-tool").value = "";
});

const act = (name, ...args) => registered.get(name)(...args);

describe("mcpActivity.js — the module seam (MCP-06)", () => {
	test("the renderer and the filter action reach the registry/window", () => {
		expect(typeof window.renderMcpActivityTable).toBe("function");
		expect(registered.has("applyMcpActivityFilter")).toBe(true);
	});
});

describe("renderMcpActivityTable — evaluated for real", () => {
	test("no records: the empty block shows, the table hides, the count stays empty", () => {
		store.state.mcpActivity = { records: [], pagination: { total: 0 } };
		window.renderMcpActivityTable();
		const list = document.getElementById("mcp-activity-list");
		expect(list.querySelector("table").style.display).toBe("none");
		expect(document.getElementById("mcp-activity-empty").style.display).toBe("");
		expect(document.getElementById("mcp-activity-count").textContent).toBe("");
		expect(document.getElementById("mcp-activity-tbody").innerHTML).toBe("");
	});

	test("a missing state does not throw and reads as the empty state", () => {
		store.state.mcpActivity = null;
		expect(() => window.renderMcpActivityTable()).not.toThrow();
		expect(document.getElementById("mcp-activity-tbody").innerHTML).toBe("");
	});

	test("a missing fixture does not throw", () => {
		const list = document.getElementById("mcp-activity-list");
		list.remove();
		expect(() => window.renderMcpActivityTable()).not.toThrow();
		document.body.appendChild(list);
	});

	test("rows carry the catalog §8 shape: time, actor, tool, target, result", () => {
		store.state.mcpActivity = {
			records: [RECORD],
			pagination: { total: 1, per_page: 50, page: 1, total_pages: 1 },
		};
		window.renderMcpActivityTable();
		const html = document.getElementById("mcp-activity-tbody").innerHTML;
		expect(html).toContain("anna");
		expect(html).toContain("create_entry_draft");
		expect(html).toContain("news / draft-1");
		expect(html).toContain("ok");
		expect(
			document.getElementById("mcp-activity-count").textContent,
		).toBe('mcp_activity.count{"shown":1,"total":1}');
		const list = document.getElementById("mcp-activity-list");
		expect(list.querySelector("table").style.display).toBe("");
		expect(document.getElementById("mcp-activity-empty").style.display).toBe("none");
	});

	test("the target renders the values that are there; a missing one renders empty", () => {
		store.state.mcpActivity = {
			records: [
				{ ...RECORD, target: { file: "media/a.png" } },
				{ ...RECORD, tool: "list_entries", target: {} },
				{ ...RECORD, tool: "get_entry", target: null },
			],
			pagination: { total: 3 },
		};
		window.renderMcpActivityTable();
		const html = document.getElementById("mcp-activity-tbody").innerHTML;
		expect(html).toContain("media/a.png");
		// Three rows, and the two empty targets leave no stray separator.
		expect(html.split("<tr>").length - 1).toBe(3);
		expect(html).not.toContain(" / </td>");
	});

	test("the records render escaped — they are server data", () => {
		store.state.mcpActivity = {
			records: [
				{
					...RECORD,
					actor: '<img src=x onerror=alert(1)>',
					tool: "<script>alert(2)</script>",
					result: '<b>ok</b>',
				},
			],
			pagination: { total: 1 },
		};
		window.renderMcpActivityTable();
		const html = document.getElementById("mcp-activity-tbody").innerHTML;
		expect(html).not.toContain("<script>");
		expect(html).not.toContain("<img");
		expect(html).toContain("&lt;img");
		expect(html).toContain("&lt;b&gt;ok&lt;/b&gt;");
	});
});

describe("applyMcpActivityFilter — evaluated for real", () => {
	test("the inputs become the filters, the store reloads, the table re-renders", async () => {
		document.getElementById("mcp-activity-actor").value = " anna ";
		document.getElementById("mcp-activity-tool").value = "entry";
		store.loadMcpActivity.mockResolvedValue({
			success: true,
			records: [RECORD],
			pagination: { total: 1 },
		});
		store.state.mcpActivity = {
			records: [RECORD],
			pagination: { total: 1 },
		};

		await act("applyMcpActivityFilter");
		expect(store.loadMcpActivity).toHaveBeenCalledWith({
			actor: "anna",
			tool: "entry",
		});
		expect(showLoading).toHaveBeenCalled();
		expect(hideLoading).toHaveBeenCalled();
		expect(
			document.getElementById("mcp-activity-tbody").innerHTML,
		).toContain("create_entry_draft");
	});

	test("empty inputs are empty strings, not nulls", async () => {
		await act("applyMcpActivityFilter");
		expect(store.loadMcpActivity).toHaveBeenCalledWith({
			actor: "",
			tool: "",
		});
	});

	test("a refused load toasts the server's message; loading ends either way", async () => {
		store.loadMcpActivity.mockRejectedValue(new Error("Not found."));
		await act("applyMcpActivityFilter");
		expect(showToast).toHaveBeenCalledWith("Not found.", "error");
		expect(hideLoading).toHaveBeenCalled();
	});
});
