/**
 * GODFILE-22 stage 4 — Event Delegation System (issue #187).
 *
 * The delegation behavior moved out of app.js to components/eventDelegation.js
 * — dispatchAction, the click delegation, the form-event delegation, the
 * Ctrl+K keyboard delegation. The registry + registerAction stay in app.js
 * (the load-time seam); the spec stands in for them exactly as app.js does:
 * a Map on window.actionRegistry + a registerAction that fills it. The
 * module's bare reads resolve through them at dispatch time. This spec is
 * the cut's net: the seam pins and the delegation matrix — the param
 * spreading, the manual: actions, router.navigate, the unknown-action warn,
 * the form events and the keyboard delegation — through real DOM events.
 */

const fs = require("fs");
const path = require("path");

// tests/setup.js mocks the document DOM methods; the module wires its four
// listeners at load time — restore from the prototype (the house shape).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.addEventListener = proto.addEventListener.bind(document);
global.document.removeEventListener = proto.removeEventListener.bind(document);
// setup.js mocks window.addEventListener (a no-op jest.fn); the
// stopPropagation probe below registers a real window listener — restore it
// from the prototype chain (the panelDirtyState shape).
global.window.addEventListener = Object.getPrototypeOf(window).addEventListener.bind(
	window,
);

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const delegationSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "eventDelegation.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

// The app.js side of the seam — the registry + the registration function.
const actionRegistry = new Map();
window.actionRegistry = actionRegistry;
window.registerAction = (name, handler) => {
	if (typeof handler !== "function") return;
	actionRegistry.set(name, handler);
};
window.router = { navigate: jest.fn() };

beforeAll(() => {
	require(path.join(PANEL_JS, "components", "eventDelegation.js"));
});

beforeEach(() => {
	jest.clearAllMocks();
	actionRegistry.clear();
	// Clean every probe — the click tests use [data-action], the form-event
	// tests [data-action-change] / [data-action-input]; a stale #probe would
	// shadow the next test's getElementById (duplicate IDs).
	for (const el of document.body.querySelectorAll(
		"[data-action], [data-action-change], [data-action-input], #probe",
	)) {
		el.remove();
	}
});

/** Render a control with a data-action into the body and click/dispatch it. */
function makeButton(action, params) {
	const paramsAttr = params ? ` data-params='${params}'` : "";
	document.body.insertAdjacentHTML(
		"beforeend",
		`<button id="probe" data-action="${action}"${paramsAttr}>go</button>`,
	);
	return document.getElementById("probe");
}

function click(el) {
	el.dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true }));
}

describe("the seam — the behavior moved, the seam stayed", () => {
	test("the behavior left app.js; the module carries it", () => {
		expect(appSource).not.toContain("function dispatchAction");
		expect(appSource).not.toContain("const delegateFormEvent");
		expect(appSource).not.toContain('document.addEventListener("click"');
		expect(appSource).toContain("components/eventDelegation.js");
		expect(indexPhp).toContain("glob(__DIR__ . '/js/components/*.js')");
		expect(delegationSource).toContain(
			"function dispatchAction(action, params = {}, el = null, event = null) {",
		);
		expect(delegationSource).toContain('delegateFormEvent("change", "data-action-change");');
		expect(delegationSource).toContain('delegateFormEvent("input", "data-action-input");');
	});

	test("the registry + registerAction stay in app.js (the load-time seam)", () => {
		expect(appSource).toContain("const actionRegistry = new Map();");
		expect(appSource).toContain("window.registerAction = (name, handler) => {");
		expect(appSource).toContain("window.actionRegistry = actionRegistry;");
	});
});

describe("dispatchAction — the param spreading", () => {
	test("a single raw key passes the value through", () => {
		const seen = [];
		window.registerAction("greet", (name) => seen.push(name));
		click(makeButton("greet", '{"raw":"hi"}'));
		expect(seen).toEqual(["hi"]);
	});

	test("multi-key params spread in insertion order", () => {
		const seen = [];
		window.registerAction("combo", (a, b) => seen.push([a, b]));
		click(makeButton("combo", '{"x":"1","y":"2"}'));
		expect(seen).toEqual([["1", "2"]]);
	});

	test("no params → the element alone", () => {
		const seen = [];
		window.registerAction("touch", (el) => seen.push(el?.id));
		const btn = makeButton("touch");
		click(btn);
		expect(seen).toEqual(["probe"]);
	});

	test("the clicked element is always the trailing argument", () => {
		const seen = [];
		window.registerAction("withEl", (a, el) => seen.push([a, el?.id]));
		click(makeButton("withEl", '{"raw":"v"}'));
		expect(seen).toEqual([["v", "probe"]]);
	});

	test("an unknown action warns and never throws", () => {
		const warn = jest.spyOn(console, "warn").mockImplementation(() => {});
		expect(() => click(makeButton("nope"))).not.toThrow();
		expect(warn).toHaveBeenCalledWith(
			expect.stringContaining("Unknown or unregistered action"),
		);
		warn.mockRestore();
	});

	test("malformed params JSON falls back to the empty object", () => {
		const seen = [];
		window.registerAction("broken", (el) => seen.push(el?.id));
		click(makeButton("broken", "{not json"));
		expect(seen).toEqual(["probe"]);
	});

	test("a handler that throws is caught, the page lives on", () => {
		const err = jest.spyOn(console, "error").mockImplementation(() => {});
		window.registerAction("boom", () => {
			throw new Error("kaboom");
		});
		expect(() => click(makeButton("boom"))).not.toThrow();
		expect(err).toHaveBeenCalledWith(
			expect.stringContaining("Error dispatching action 'boom'"),
			expect.any(Error),
		);
		err.mockRestore();
	});
});

describe("the manual: actions", () => {
	test("manual:removeToast removes the toast", () => {
		document.body.insertAdjacentHTML("beforeend", '<div class="toast">x</div>');
		click(makeButton("manual:removeToast"));
		expect(document.querySelector(".toast")).toBeNull();
	});

	test("an unknown manual action warns", () => {
		const warn = jest.spyOn(console, "warn").mockImplementation(() => {});
		click(makeButton("manual:nope"));
		expect(warn).toHaveBeenCalledWith(
			expect.stringContaining("Unknown manual action: nope"),
		);
		warn.mockRestore();
	});
});

describe("router.navigate — the bare global", () => {
	test("the action navigates to the params url", () => {
		click(makeButton("router.navigate", '{"url":"/pages"}'));
		expect(window.router.navigate).toHaveBeenCalledWith("/pages");
	});

	test("no url → no navigation", () => {
		click(makeButton("router.navigate"));
		expect(window.router.navigate).not.toHaveBeenCalled();
	});
});

describe("the click delegation", () => {
	test("a click on a child of the control dispatches (closest)", () => {
		const seen = [];
		window.registerAction("child", (el) => seen.push(el?.id));
		document.body.insertAdjacentHTML(
			"beforeend",
			'<button id="probe" data-action="child"><span id="inner">x</span></button>',
		);
		document.getElementById("inner").dispatchEvent(
			new MouseEvent("click", { bubbles: true, cancelable: true }),
		);
		expect(seen).toEqual(["probe"]);
	});

	test("the click is prevented and stopped", () => {
		window.registerAction("noop", () => {});
		const el = makeButton("noop");
		// The delegation listener sits on document; stopPropagation stops the
		// event from reaching window-level listeners above it.
		const atWindow = jest.fn();
		window.addEventListener("click", atWindow);
		const event = new MouseEvent("click", { bubbles: true, cancelable: true });
		el.dispatchEvent(event);
		expect(event.defaultPrevented).toBe(true);
		expect(atWindow).not.toHaveBeenCalled();
	});

	test("a click without data-action dispatches nothing", () => {
		const seen = [];
		window.registerAction("x", () => seen.push(1));
		document.body.insertAdjacentHTML("beforeend", "<button id='plain'>x</button>");
		click(document.getElementById("plain"));
		expect(seen).toEqual([]);
	});
});

describe("the form-event delegation", () => {
	test("change with data-action-change dispatches", () => {
		const seen = [];
		window.registerAction("changed", (val) => seen.push(val));
		document.body.insertAdjacentHTML(
			"beforeend",
			`<input id="probe" data-action-change="changed" data-params='{"raw":"v"}'>`,
		);
		const el = document.getElementById("probe");
		el.value = "v";
		el.dispatchEvent(new Event("change", { bubbles: true }));
		expect(seen).toEqual(["v"]);
	});

	test("input with data-action-input dispatches", () => {
		const seen = [];
		window.registerAction("typed", (val) => seen.push(val));
		document.body.insertAdjacentHTML(
			"beforeend",
			`<input id="probe" data-action-input="typed" data-params='{"raw":"t"}'>`,
		);
		const el = document.getElementById("probe");
		el.dispatchEvent(new Event("input", { bubbles: true }));
		expect(seen).toEqual(["t"]);
	});

	test("the form events are NOT prevented (native behavior passes through)", () => {
		window.registerAction("native", () => {});
		document.body.insertAdjacentHTML(
			"beforeend",
			'<input id="probe" data-action-change="native">',
		);
		const el = document.getElementById("probe");
		const event = new Event("change", { bubbles: true, cancelable: true });
		el.dispatchEvent(event);
		expect(event.defaultPrevented).toBe(false);
	});
});

describe("the Ctrl+K keyboard delegation", () => {
	test("Ctrl+K focuses the global search and prevents the default", () => {
		document.body.insertAdjacentHTML(
			"beforeend",
			'<input id="global-search">',
		);
		const input = document.getElementById("global-search");
		const focus = jest.spyOn(input, "focus");
		const event = new KeyboardEvent("keydown", {
			key: "k",
			ctrlKey: true,
			bubbles: true,
			cancelable: true,
		});
		document.dispatchEvent(event);
		expect(focus).toHaveBeenCalled();
		expect(event.defaultPrevented).toBe(true);
		input.remove();
	});

	test("a plain k does not focus", () => {
		document.body.insertAdjacentHTML("beforeend", '<input id="global-search">');
		const input = document.getElementById("global-search");
		const focus = jest.spyOn(input, "focus");
		document.dispatchEvent(new KeyboardEvent("keydown", { key: "k", bubbles: true }));
		expect(focus).not.toHaveBeenCalled();
		input.remove();
	});
});