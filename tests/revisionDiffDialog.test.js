/**
 * EDT-06 — the revision dialog's diff seam.
 *
 * The dialog's version list grows the diff on selection: the button pins,
 * both legs (older → this, this → newer) render through the diff endpoint,
 * a second click collapses, and the restore confirm names what the restore
 * would undo. Keyboard standard rides the real <button> the delegation
 * dispatches — the seam test drives the registered handlers directly.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const componentSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "revisionHistory.js"),
	"utf8",
);

const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);

document.body.innerHTML = '<div id="content-area"></div>';

const registered = new Map();
global.registerAction = (name, handler) => registered.set(name, handler);
global.window.registerAction = global.registerAction;

global.i18n = {
	t: (key, params) =>
		params
			? `t:${key}:${JSON.stringify(params)}`
			: `t:${key}`,
};
global.escapeHtml = (s) => String(s ?? "");
global.icon = () => "";
const showToast = jest.fn();
const showLoading = jest.fn();
const hideLoading = jest.fn();
const showConfirm = jest.fn(async () => false);
const loadRevisions = jest.fn();
const restoreRevisionStore = jest.fn();
const getRevisionDiff = jest.fn();
const navigate = jest.fn();

global.showToast = showToast;
global.showLoading = showLoading;
global.hideLoading = hideLoading;
global.showConfirm = showConfirm;
global.store = {
	loadRevisions,
	restoreRevision: restoreRevisionStore,
	get: jest.fn(() => ""),
};
global.router = { navigate };
global.api = { getRevisionDiff };

require("../panel/js/components/revisionHistory.js");

const revisions = [
	{ version: 2, changedBy: "a", changeSummary: "s2", createdAtFormatted: "d2" },
	{ version: 1, changedBy: "a", changeSummary: "s1", createdAtFormatted: "d1" },
];

beforeEach(() => {
	jest.clearAllMocks();
	showConfirm.mockImplementation(async () => false);
	loadRevisions.mockResolvedValue(revisions);
	document.querySelectorAll(".modal-overlay").forEach((el) => el.remove());
});

const act = (name, ...args) => registered.get(name)(...args);

describe("revisionHistory.js — the diff seam (EDT-06)", () => {
	test("the selection button renders on every version", async () => {
		await act("openRevisionHistory", "news", "2026-12-14.hello");
		const buttons = document.querySelectorAll(
			'[data-action="showRevisionDiff"]',
		);
		expect(buttons.length).toBe(2);
		// The newest version has no newer leg; the oldest has no older leg.
		expect(buttons[0].dataset.params).toContain('"newer":null');
		expect(buttons[1].dataset.params).toContain('"older":null');
	});

	test("selection renders both legs through the diff endpoint", async () => {
		getRevisionDiff.mockResolvedValue({
			data: {
				fields: {
					title: { status: "changed" },
					content: {
						status: "changed",
						lines: [
							{ op: "-", text: "a" },
							{ op: "+", text: "b" },
						],
					},
				},
			},
		});

		await act("openRevisionHistory", "news", "2026-12-14.hello");
		await act("showRevisionDiff", "news", "2026-12-14.hello", 2, 1, null);
		// v2 is the newest: only the older → this leg renders.
		expect(getRevisionDiff).toHaveBeenCalledTimes(1);
		expect(getRevisionDiff).toHaveBeenCalledWith(
			"news",
			"2026-12-14.hello",
			1,
			2,
			"",
		);
		const diff = document.getElementById("revision-diff-2");
		expect(diff).not.toBeNull();
		expect(diff.textContent).toContain("title");
		expect(diff.textContent).toContain("content");
		expect(diff.textContent).toContain("t:revision.diff_lines");

		// A second click collapses the region.
		await act("showRevisionDiff", "news", "2026-12-14.hello", 2, 1, null);
		expect(document.getElementById("revision-diff-2")).toBeNull();
	});

	test("the restore confirm names what the restore undoes", async () => {
		getRevisionDiff.mockResolvedValue({
			data: { fields: { title: { status: "changed" } } },
		});

		await act("restoreRevision", "news", "2026-12-14.hello", 1);

		expect(showConfirm).toHaveBeenCalledTimes(1);
		const message = showConfirm.mock.calls[0][0];
		// PANELUI-14: the standing sentence reads the catalog — the spec's
		// i18n mock renders the key (the EDT-06 suffix follows).
		expect(message).toContain("t:revision.restore_confirm");
		expect(message).toContain("title");
	});
});

// ci: synchronize nudge for the revision-diff PR

// ci: second synchronize nudge
