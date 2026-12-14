/**
 * EDT-04 — the docked real-render frame (the signed-link seam in the panel).
 *
 * The component is the cut's net: the three registry registrations pin, the
 * dock opens on the signed URL, refresh re-signs through the show door the
 * editor already reads (api.getEntry — the frame never widens it), Escape
 * and the close button both close. The entry-render pin holds the header
 * button that carries the same signed URL.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const componentSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "entryPreview.js"),
	"utf8",
);
const entryRenderSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "entryRender.js"),
	"utf8",
);

// tests/setup.js mocks document.getElementById/querySelector to null; the
// component resolves the header at call time and the dock lives in the real
// DOM — the house restoration (the panelCollectionActions spec carries it).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
// The setup mocks addEventListener to a DOMContentLoaded-only stub; the
// dock's Escape listener needs the real one.
global.document.addEventListener = (event, cb) =>
	proto.addEventListener.call(document, event, cb);
global.document.removeEventListener = (event, cb) =>
	proto.removeEventListener.call(document, event, cb);

document.body.innerHTML =
	'<div class="editor-header"></div><div id="content-area"></div>';

const registered = new Map();
global.registerAction = (name, handler) => registered.set(name, handler);
global.window.registerAction = global.registerAction;

global.i18n = { t: (key) => `t:${key}` };
global.escapeHtml = (s) => String(s ?? "");
global.icon = () => "";
const getEntry = jest.fn();
global.api = { getEntry };

require("../panel/js/components/entryPreview.js");

beforeEach(() => {
	getEntry.mockReset();
	document.querySelectorAll(".entry-preview-dock").forEach((el) => el.remove());
});

const act = (name, ...args) => registered.get(name)(...args);
const params = {
	collectionName: "news",
	entryId: "2026-12-14.hello",
	url: "/news/hello?preview=tok1",
};

describe("entryPreview.js — the docked real render (EDT-04)", () => {
	test("the three actions register through the registry", () => {
		for (const name of [
			"toggleEntryPreview",
			"entryPreviewRefresh",
			"entryPreviewClose",
		]) {
			expect(typeof registered.get(name)).toBe("function");
		}
	});

	test("toggle docks the frame on the signed URL, a second toggle closes it", () => {
		act("toggleEntryPreview", params);
		const dock = document.getElementById("entry-preview-dock");
		expect(dock).not.toBeNull();
		const frame = document.getElementById("entry-preview-frame");
		expect(frame.getAttribute("src")).toBe(params.url);
		expect(frame.getAttribute("title")).toBe("t:entry.preview_dock_label");
		expect(dock.getAttribute("aria-label")).toBe("t:entry.preview_dock_label");

		act("toggleEntryPreview", params);
		expect(document.getElementById("entry-preview-dock")).toBeNull();
	});

	test("refresh re-signs through the show door and repoints the frame", async () => {
		act("toggleEntryPreview", params);
		getEntry.mockResolvedValue({
			data: { entry: { previewUrl: "/news/hello?preview=tok2" } },
		});

		await act("entryPreviewRefresh");

		expect(getEntry).toHaveBeenCalledWith("news", "2026-12-14.hello");
		expect(
			document.getElementById("entry-preview-frame").getAttribute("src"),
		).toBe("/news/hello?preview=tok2");
	});

	test("Escape closes the dock", () => {
		act("toggleEntryPreview", params);
		document.dispatchEvent(
			new KeyboardEvent("keydown", { key: "Escape", bubbles: true }),
		);
		expect(document.getElementById("entry-preview-dock")).toBeNull();
	});

	test("the frame never widens the door: the show endpoint is the only call", () => {
		// No new endpoint posture (EDT-04 acceptance): the component's only
		// API call is api.getEntry — the show door the editor already reads.
		expect(componentSource).toContain("api.getEntry");
		expect(componentSource).not.toMatch(/fetch\(/);
		expect(componentSource).not.toMatch(/api\.(?!getEntry)\w+\(/);
	});

	test("the entry-render header carries the dock button with the same URL", () => {
		expect(entryRenderSource).toContain('data-action="toggleEntryPreview"');
		expect(entryRenderSource).toContain("entryData.previewUrl || entryData.url");
	});
});
