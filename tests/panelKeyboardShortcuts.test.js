/**
 * GODFILE-22 stage 2 — the keyboard shortcuts subsystem (issue #158).
 *
 * The Keyboard Shortcuts region of the stage-2 map (172 lines @ 6140) moved
 * out of the app.js IIFE into panel/js/keyboardShortcuts.js: the grid, the
 * three handlers, the shortcuts modal and the dispatcher. The map's seam
 * concept (the host-seam idiom): the entangled host functions (navigateLightbox,
 * closeLightbox) + contentArea arrive via ctx; clearBulkSelection/escapeHtml/
 * trapDialogFocus stay bare window globals; the shortcutsCleanup host
 * integration rides a ctx setter (GODFILE-22 stage 4, issue #183: the host
 * publishes it on window — the Page Actions module's closeModal keeps its
 * bare read through the publication). The cut-12 duplicate Ctrl+S finding is deduped here: the
 * load-time section is gone, the dispatcher's branch takes the union
 * (ctrl || meta) — the behaviour matrix is recorded in the issue.
 *
 * This spec is the cut's net: the seam pins, the dispatcher branches
 * evaluated for real (synthetic KeyboardEvents), the modal lifecycle
 * (open/idempotence/trap/cleanup/focus handback) and the grid.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "keyboardShortcuts.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");
// GODFILE-22 stage 4 (issue #183): the Page Actions region — the only reader
// of the shortcuts cleanup — lives in components/pageActions.js now.
const pageActionsSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "pageActions.js"),
	"utf8",
);
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

require(path.join(PANEL_JS, "keyboardShortcuts.js"));

// tests/setup.js mocks document.addEventListener (it fires DOMContentLoaded
// callbacks on a timer and drops everything else) and getElementById/
// querySelectorAll to null — the dispatcher registers a keydown listener and
// the tests resolve nodes by id; the house restoration (the utilities spec
// carries the same shape) puts the real methods back.
const proto = Object.getPrototypeOf(document);
global.document.addEventListener = function (event, cb, opts) {
	proto.addEventListener.call(document, event, cb, opts);
};
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);

// The subsystem inits once per suite — the dispatcher registers a document
// listener, and a second init would stack a second listener (the module
// publishes its init; initRoutes() calls it once).
const navigateLightbox = jest.fn();
const closeLightbox = jest.fn();
const setShortcutsCleanup = jest.fn();
const trapDialogFocus = jest.fn(() => jest.fn());
const clearBulkSelection = jest.fn();
const contentArea = document.createElement("div");

beforeAll(() => {
	window.trapDialogFocus = trapDialogFocus;
	window.clearBulkSelection = clearBulkSelection;
	// The bare globals the module resolves at call time (utilities.js and
	// dialogs.js publish theirs in the browser).
	window.escapeHtml = (s) =>
		String(s ?? "").replace(
			/[&<>"']/g,
			(c) =>
				({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[
					c
				],
		);
	window.initKeyboardShortcuts({
		navigateLightbox,
		closeLightbox,
		contentArea,
		setShortcutsCleanup,
	});
});

beforeEach(() => {
	jest.clearAllMocks();
	trapDialogFocus.mockImplementation(() => jest.fn());
	document.body.innerHTML = "";
	// The modal rides contentArea — detaching the body leaves the area (and
	// its children) intact, so the idempotence guard would see a stale modal.
	contentArea.innerHTML = "";
	document.body.appendChild(contentArea);
});

function press(key, init = {}) {
	const event = new KeyboardEvent("keydown", {
		key,
		bubbles: true,
		cancelable: true,
		...init,
	});
	document.dispatchEvent(event);
	return event;
}

function focusIntoInput() {
	const input = document.createElement("input");
	document.body.appendChild(input);
	input.focus();
	return input;
}

describe("the seam — two publications, the region gone", () => {
	test("keyboardShortcuts.js publishes its init + openShortcutsModal", () => {
		// openShortcutsModal moves with the region — the panel-globals row is
		// name-keyed and survives (the cut-11 pattern).
		const pubs = [...moduleSource.matchAll(/window\.(\w+)\s*=/g)].map(
			(m) => m[1],
		);
		expect(pubs.sort()).toEqual(["initKeyboardShortcuts", "openShortcutsModal"]);
	});

	test("the region and the duplicate section left app.js", () => {
		expect(appSource).not.toContain("KEYBOARD_SHORTCUTS");
		expect(appSource).not.toContain("function handleSaveShortcut");
		expect(appSource).not.toContain("Global Keyboard Shortcuts");
		expect(appSource).not.toContain("function handleEscapeShortcut");
	});

	test("the wiring: the host publication, the ctx factory, the init call", () => {
		// GODFILE-22 stage 4 (issue #183): the host let became the window
		// publication — the declaration + the ctx setter write it, the Page
		// Actions module's closeModal (the only reader) reads it bare.
		expect(wiringSource).toContain("window.shortcutsCleanup = null;");
		expect(wiringSource).toContain("window.shortcutsCleanup = fn;");
		expect(wiringSource).toContain("const keyboardShortcutsCtx = () => ({");
		expect(wiringSource).toContain("window.initKeyboardShortcuts(keyboardShortcutsCtx());");
		expect(pageActionsSource).toContain(
			"if (shortcutsCleanup) shortcutsCleanup();",
		);
	});

	test("index.php loads the module before the orchestrator", () => {
		const appIdx = indexPhp.indexOf("'app',");
		const kbIdx = indexPhp.indexOf("'keyboardShortcuts',");
		expect(kbIdx).toBeGreaterThan(-1);
		expect(kbIdx).toBeLessThan(appIdx);
	});
});

describe("the dispatcher — Ctrl+S (the dedup union)", () => {
	test("Ctrl+S clicks the entry save button and prevents the default", () => {
		const btn = document.createElement("button");
		btn.id = "save-entry-btn";
		const clicks = jest.fn();
		btn.addEventListener("click", clicks);
		document.body.appendChild(btn);
		const event = press("s", { ctrlKey: true });
		expect(clicks).toHaveBeenCalledTimes(1);
		expect(event.defaultPrevented).toBe(true);
	});

	test("Cmd+S takes the same path — the union the dedup introduced", () => {
		const btn = document.createElement("button");
		btn.id = "save-entry-btn";
		const clicks = jest.fn();
		btn.addEventListener("click", clicks);
		document.body.appendChild(btn);
		press("s", { metaKey: true });
		expect(clicks).toHaveBeenCalledTimes(1);
	});

	test("Ctrl+S falls through to the blueprint save button", () => {
		const btn = document.createElement("button");
		btn.id = "save-blueprint-btn";
		const clicks = jest.fn();
		btn.addEventListener("click", clicks);
		document.body.appendChild(btn);
		press("s", { ctrlKey: true });
		expect(clicks).toHaveBeenCalledTimes(1);
	});

	test("with no save button, no default is prevented", () => {
		const event = press("s", { ctrlKey: true });
		expect(event.defaultPrevented).toBe(false);
	});
});

describe("the dispatcher — Escape, arrows, Ctrl+Z, ?", () => {
	test("Escape removes the last dynamic modal", () => {
		const modal = document.createElement("div");
		modal.className = "modal-overlay";
		document.body.appendChild(modal);
		const event = press("Escape");
		expect(modal.parentNode).toBeNull();
		expect(event.defaultPrevented).toBe(true);
	});

	test("Escape routes the lightbox through closeLightbox", () => {
		const lightbox = document.createElement("div");
		lightbox.id = "image-lightbox";
		// The Escape query matches .lightbox — the viewer's container class.
		lightbox.className = "lightbox";
		document.body.appendChild(lightbox);
		press("Escape");
		expect(closeLightbox).toHaveBeenCalledTimes(1);
		expect(lightbox.parentNode).not.toBeNull();
	});

	test("Escape clears an active bulk selection", () => {
		const bar = document.createElement("div");
		bar.className = "bulk-action-bar active";
		document.body.appendChild(bar);
		const event = press("Escape");
		expect(clearBulkSelection).toHaveBeenCalledTimes(1);
		expect(event.defaultPrevented).toBe(true);
	});

	test("the arrows step through the open lightbox", () => {
		const lightbox = document.createElement("div");
		lightbox.id = "image-lightbox";
		document.body.appendChild(lightbox);
		const right = press("ArrowRight");
		expect(navigateLightbox).toHaveBeenLastCalledWith(1);
		expect(right.defaultPrevented).toBe(true);
		press("ArrowLeft");
		expect(navigateLightbox).toHaveBeenLastCalledWith(-1);
	});

	test("the arrows do nothing without the lightbox", () => {
		press("ArrowRight");
		expect(navigateLightbox).not.toHaveBeenCalled();
	});

	test("Ctrl+Z goes back outside inputs", () => {
		const back = jest.fn();
		Object.defineProperty(window.history, "back", {
			value: back,
			configurable: true,
			writable: true,
		});
		const event = press("z", { ctrlKey: true });
		expect(back).toHaveBeenCalledTimes(1);
		expect(event.defaultPrevented).toBe(true);
		Object.defineProperty(window.history, "back", {
			value: jest.fn(),
			configurable: true,
			writable: true,
		});
	});

	test("Cmd+Z goes back outside inputs", () => {
		const back = jest.fn();
		Object.defineProperty(window.history, "back", {
			value: back,
			configurable: true,
			writable: true,
		});
		const event = press("z", { metaKey: true });
		expect(back).toHaveBeenCalledTimes(1);
		expect(event.defaultPrevented).toBe(true);
		Object.defineProperty(window.history, "back", {
			value: jest.fn(),
			configurable: true,
			writable: true,
		});
	});

	test("Cmd+Z stays out of inputs", () => {
		const back = jest.fn();
		Object.defineProperty(window.history, "back", {
			value: back,
			configurable: true,
			writable: true,
		});
		focusIntoInput();
		press("z", { metaKey: true });
		expect(back).not.toHaveBeenCalled();
		Object.defineProperty(window.history, "back", {
			value: jest.fn(),
			configurable: true,
			writable: true,
		});
	});

	test("? opens the shortcuts modal outside inputs", () => {
		const real = window.openShortcutsModal;
		const spy = jest.fn();
		window.openShortcutsModal = spy;
		try {
			const event = press("?");
			expect(spy).toHaveBeenCalledTimes(1);
			expect(event.defaultPrevented).toBe(true);
		} finally {
			window.openShortcutsModal = real;
		}
	});

	test("? stays out of inputs", () => {
		const real = window.openShortcutsModal;
		const spy = jest.fn();
		window.openShortcutsModal = spy;
		try {
			focusIntoInput();
			press("?");
			expect(spy).not.toHaveBeenCalled();
		} finally {
			window.openShortcutsModal = real;
		}
	});
});

describe("the shortcuts modal — evaluated for real", () => {
	test("opening inserts the grid, focuses the close button, arms the trap", () => {
		window.openShortcutsModal();
		const modal = document.getElementById("shortcuts-modal");
		expect(modal).not.toBeNull();
		expect(contentArea.contains(modal)).toBe(true);
		// The five-entry grid.
		expect(modal.querySelectorAll(".shortcut-item")).toHaveLength(5);
		// Focus management (QUALITY-52 wave C): the close button is the first stop.
		expect(document.activeElement).toBe(modal.querySelector(".modal-close"));
		// The trap + the host-side cleanup registration.
		expect(trapDialogFocus).toHaveBeenCalledTimes(1);
		expect(trapDialogFocus.mock.calls[0][0]).toBe(modal);
		expect(typeof trapDialogFocus.mock.calls[0][1]).toBe("function");
		expect(setShortcutsCleanup).toHaveBeenCalledTimes(1);
		expect(typeof setShortcutsCleanup.mock.calls[0][0]).toBe("function");
	});

	test("opening twice is idempotent", () => {
		window.openShortcutsModal();
		window.openShortcutsModal();
		expect(document.querySelectorAll("#shortcuts-modal")).toHaveLength(1);
	});

	test("the cleanup removes the modal, releases the trap, hands focus back", () => {
		const trigger = document.createElement("button");
		document.body.appendChild(trigger);
		trigger.focus();
		const release = jest.fn();
		trapDialogFocus.mockImplementation(() => release);
		window.openShortcutsModal();
		const cleanup = setShortcutsCleanup.mock.calls[0][0];
		cleanup();
		expect(document.getElementById("shortcuts-modal")).toBeNull();
		expect(release).toHaveBeenCalledTimes(1);
		expect(document.activeElement).toBe(trigger);
	});

	test("a detached trigger does not steal focus back", () => {
		const trigger = document.createElement("button");
		document.body.appendChild(trigger);
		trigger.focus();
		window.openShortcutsModal();
		const cleanup = setShortcutsCleanup.mock.calls[0][0];
		trigger.remove();
		expect(() => cleanup()).not.toThrow();
	});
});