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
const getRevisionsWithType = jest.fn();
const getPageRevisionDiff = jest.fn();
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
global.api = { getRevisionDiff, getRevisionsWithType, getPageRevisionDiff };

require("../panel/js/components/revisionHistory.js");
// EDT-10: the diff region lives in its own component — the page half of
// the seam registers its actions from there (the file ceiling forced the
// move; the region is the region, the registration rides with it).
require("../panel/js/components/revisionDiff.js");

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
		const [message, , enrichment] = showConfirm.mock.calls[0];
		// PANELUI-14: the standing sentence reads the catalog — the spec's
		// i18n mock renders the key. EDT-10: the undo summary is no longer
		// stitched into the first argument — it is the enrichment slot, the
		// dialog's in-place update (the silent-fetch fix).
		expect(message).toContain("t:revision.restore_confirm");
		expect(message).not.toContain("title");
		expect(typeof enrichment).toBe("function");
		const suffix = await enrichment();
		expect(suffix).toContain("title");
		expect(suffix).toContain("t:revision.diff_undone");
	});

	test("the confirm opens before the enrichment fetches resolve (EDT-10)", async () => {
		// The audit's friction: the entry restore confirm fired ≤2 silent
		// fetches BEFORE its dialog — the user waited on two round-trips.
		// The fix: the dialog opens on the standing sentence; the fetches
		// hang here, and the confirm must already be up.
		let resolveDiff;
		getRevisionDiff.mockReturnValue(
			new Promise((resolve) => {
				resolveDiff = resolve;
			}),
		);
		loadRevisions.mockResolvedValue(revisions);

		const pending = act("restoreRevision", "news", "2026-12-14.hello", 1);
		await new Promise((resolve) => setTimeout(resolve, 0));
		expect(showConfirm).toHaveBeenCalledTimes(1);
		expect(showConfirm.mock.calls[0][0]).toContain("t:revision.restore_confirm");

		resolveDiff({ data: { fields: { title: { status: "changed" } } } });
		await pending;
	});

	// ── EDT-10 — the page half: EDT-06's shape on the page revisions ──

	const pageRevisions = [
		{ version: 2, changedBy: "a", changeSummary: "s2", createdAtFormatted: "d2" },
		{ version: 1, changedBy: "a", changeSummary: "s1", createdAtFormatted: "d1" },
	];

	test("the page timeline grows the selection button on every version", async () => {
		getRevisionsWithType.mockResolvedValue({
			data: { revisions: pageRevisions },
		});
		await act("openPageRevisionHistory", "about");
		const buttons = document.querySelectorAll(
			'[data-action="showPageRevisionDiff"]',
		);
		expect(buttons.length).toBe(2);
		// The same leg arithmetic as the entry half: the newest has no
		// newer leg, the oldest no older leg.
		expect(buttons[0].dataset.params).toContain('"newer":null');
		expect(buttons[1].dataset.params).toContain('"older":null');
		expect(buttons[1].dataset.params).toContain('"pageSlug":"about"');
	});

	test("the page selection renders both legs through the page diff endpoint", async () => {
		getRevisionsWithType.mockResolvedValue({
			data: { revisions: pageRevisions },
		});
		getPageRevisionDiff.mockResolvedValue({
			data: {
				fields: {
					title: { status: "changed" },
					teaser: {
						status: "changed",
						lines: [
							{ op: "-", text: "a" },
							{ op: "+", text: "b" },
						],
					},
				},
			},
		});

		await act("openPageRevisionHistory", "about");
		await act("showPageRevisionDiff", "about", 2, 1, null);
		// v2 is the newest: only the older → this leg renders.
		expect(getPageRevisionDiff).toHaveBeenCalledTimes(1);
		expect(getPageRevisionDiff).toHaveBeenCalledWith("about", 1, 2, "");
		const diff = document.getElementById("revision-diff-2");
		expect(diff).not.toBeNull();
		expect(diff.textContent).toContain("title");
		expect(diff.textContent).toContain("teaser");
		expect(diff.textContent).toContain("t:revision.diff_lines");

		// A second click collapses the region — the entry's own rule.
		await act("showPageRevisionDiff", "about", 2, 1, null);
		expect(document.getElementById("revision-diff-2")).toBeNull();
	});

	test("rapid selection cannot insert duplicate regions while fetches are pending", async () => {
		await act("openRevisionHistory", "news", "2026-12-14.hello");
		const resolvers = [];
		getRevisionDiff.mockImplementation(
			() =>
				new Promise((resolve) => {
					resolvers.push(resolve);
				}),
		);

		const first = act("showRevisionDiff", "news", "2026-12-14.hello", 2, 1, null);
		const second = act("showRevisionDiff", "news", "2026-12-14.hello", 2, 1, null);
		resolvers.forEach((resolve) =>
			resolve({ data: { fields: { title: { status: "changed" } } } }),
		);
		await Promise.all([first, second]);

		expect(document.querySelectorAll('[id="revision-diff-2"]')).toHaveLength(1);
	});

	test("a zero-leg selection does not create an empty diff region", async () => {
		await act("openRevisionHistory", "news", "2026-12-14.hello");
		await act("showRevisionDiff", "news", "2026-12-14.hello", 2, null, null);

		expect(getRevisionDiff).not.toHaveBeenCalled();
		expect(document.getElementById("revision-diff-2")).toBeNull();
	});

	test("a one-revision entry history omits only the diff action", async () => {
		loadRevisions.mockResolvedValue([revisions[0]]);
		await act("openRevisionHistory", "news", "2026-12-14.hello");

		expect(document.querySelectorAll('[data-action="showRevisionDiff"]')).toHaveLength(0);
		expect(document.querySelectorAll('[data-action="restoreRevision"]')).toHaveLength(1);
	});

	test("a one-revision page history omits only the diff action", async () => {
		getRevisionsWithType.mockResolvedValue({
			data: { revisions: [pageRevisions[0]] },
		});
		await act("openPageRevisionHistory", "about");

		expect(document.querySelectorAll('[data-action="showPageRevisionDiff"]')).toHaveLength(0);
		expect(document.querySelectorAll('[data-action="restorePageRevision"]')).toHaveLength(1);
	});

	test("the page restore confirm carries the same enrichment", async () => {
		getRevisionsWithType.mockResolvedValue({
			data: { revisions: pageRevisions },
		});
		getPageRevisionDiff.mockResolvedValue({
			data: { fields: { title: { status: "changed" } } },
		});

		await act("restorePageRevision", "about", 1);

		expect(showConfirm).toHaveBeenCalledTimes(1);
		const [message, , enrichment] = showConfirm.mock.calls[0];
		expect(message).toContain("t:revision.restore_confirm");
		expect(typeof enrichment).toBe("function");
		const suffix = await enrichment();
		expect(suffix).toContain("title");
		expect(suffix).toContain("t:revision.diff_undone");
	});
});

// ci: synchronize nudge for the revision-diff PR

// ci: second synchronize nudge
