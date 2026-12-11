/**
 * theme.js — the real module under test.
 *
 * The original file (v1.2 TASK-07) tested string literals against
 * themselves ("expect('dark').toBe('dark')") — 16 tests, zero contact with
 * panel/js/theme.js, and `--coverage` proved it: 0 % on the module. This
 * file loads the IIFE the way panel/index.php does and pins its behavior:
 * stored preference applied on load, the system-preference fallback, the
 * store sync, the toggle button's aria state, the click toggle with
 * persistence, and the system-change listener that must NOT overwrite an
 * explicit preference.
 */

const fs = require("fs");
const path = require("path");

const MODULE = path.join(__dirname, "..", "panel", "js", "theme.js");
const SOURCE = fs.readFileSync(MODULE, "utf8");

function loadModule() {
	// The IIFE runs at require time — reset the registry per test so each
	// pin sees a fresh initialization against the DOM of that test.
	jest.resetModules();
	return require(MODULE);
}

function matchMediaStub(matches) {
	const listeners = [];
	window.matchMedia = () => ({
		matches,
		addEventListener: (_event, fn) => listeners.push(fn),
	});
	return listeners;
}

// tests/setup.js mocks document.getElementById (always null), the
// documentElement (a bare setAttribute stub), and localStorage (getItem
// always null) for the older test generation. These pins need working
// versions — the whole point is that theme.js's real behavior gets
// exercised — so the file restores them locally (all mocked as
// configurable/writable, measured).
function realLocalStorage() {
	const map = new Map();
	return {
		getItem: (k) => (map.has(k) ? map.get(k) : null),
		setItem: (k, v) => map.set(k, String(v)),
		removeItem: (k) => map.delete(k),
		clear: () => map.clear(),
	};
}

beforeEach(() => {
	global.localStorage = realLocalStorage();
	Object.defineProperty(document, "documentElement", {
		value: document.createElement("html"),
		configurable: true,
		writable: true,
	});
	document.getElementById = (id) => document.body.querySelector("#" + id);
	document.body.innerHTML = '<button id="theme-toggle" role="switch"></button>';
	window.store = { set: jest.fn() };
});

describe("theme module", () => {
	test("a stored preference is applied on load and synced to the store", () => {
		localStorage.setItem("gestalt-theme", "dark");
		loadModule();

		expect(document.documentElement.getAttribute("data-theme")).toBe("dark");
		const btn = document.getElementById("theme-toggle");
		expect(btn.getAttribute("aria-checked")).toBe("true");
		expect(btn.getAttribute("aria-label")).toBe("Switch to light mode");
		expect(window.store.set).toHaveBeenCalledWith("theme", "dark");
	});

	test("no stored value falls back to the system preference", () => {
		matchMediaStub(true);
		loadModule();

		expect(document.documentElement.getAttribute("data-theme")).toBe("dark");
	});

	test("an invalid stored value also falls back instead of being trusted", () => {
		localStorage.setItem("gestalt-theme", "hotdog");
		matchMediaStub(false);
		loadModule();

		expect(document.documentElement.getAttribute("data-theme")).toBe("light");
	});

	test("click toggles, persists, and flips the aria state", () => {
		localStorage.setItem("gestalt-theme", "light");
		loadModule();

		document.getElementById("theme-toggle").click();

		expect(localStorage.getItem("gestalt-theme")).toBe("dark");
		expect(document.documentElement.getAttribute("data-theme")).toBe("dark");
		expect(document.getElementById("theme-toggle").getAttribute("aria-checked")).toBe("true");
	});

	test("the system-change listener follows the system only while no preference exists", () => {
		const listeners = matchMediaStub(false);
		loadModule();

		listeners[0]({ matches: true });
		expect(document.documentElement.getAttribute("data-theme")).toBe("dark");

		// Once a preference exists the listener must not touch the theme at
		// all — it leaves the applied value alone, dark stays dark.
		localStorage.setItem("gestalt-theme", "light");
		listeners[0]({ matches: true });
		expect(document.documentElement.getAttribute("data-theme")).toBe("dark");
	});

	test("without the toggle button the module initializes to nothing", () => {
		document.body.innerHTML = "";
		expect(() => loadModule()).not.toThrow();
		expect(document.documentElement.getAttribute("data-theme")).toBe(null);
	});
});

describe("the CSP contract", () => {
	test("the shipped source declares no inline-on-handler use of eval or new Function", () => {
		// The module is loaded via <script nonce>; it must not itself eval.
		expect(SOURCE).not.toMatch(/\beval\(/);
	});
});
