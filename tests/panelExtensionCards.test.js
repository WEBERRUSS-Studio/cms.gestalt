/**
 * GODFILE-17 PR C — the extensions wiring module (issue #109).
 *
 * Two regions moved verbatim out of app.js: the generator action and the
 * "Extensions: expandable settings cards" region (the toggle/schema/filter
 * wiring + the settings-saved reload listener + the C35 description split).
 * The module is a classic-script IIFE (no ESM syntax), so require() executes
 * it exactly as the components glob does — the strongest net shape the house
 * carries. This spec is the row's AC-3 net: the seam pins and the behaviour
 * evaluated for real, with the window deps (api/i18n/escapeHtml/toast/
 * loading/router/lucide/ExtensionGenerator/ExtensionSettings) mocked in the
 * shape the module resolves them.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "extensionCards.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");
// GODFILE-22 stage 4 (issue #179): switchSettingsTab moved with the Globals
// region to components/globalsArea.js — the scan follows the code.
const globalsAreaSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "globalsArea.js"),
	"utf8",
);

// tests/setup.js mocks document.getElementById/querySelectorAll/querySelector
// and stubs document.addEventListener to DOMContentLoaded-only; the card
// fixtures and the module's load-time listener registration need the real
// DOM — the house restoration (the dialogs spec carries the same shape).
function useRealDom() {
	const proto = Object.getPrototypeOf(document);
	global.document.getElementById = (id) =>
		proto.getElementById.call(document, id);
	global.document.querySelectorAll = (sel) =>
		proto.querySelectorAll.call(document, sel);
	global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
	global.document.addEventListener = (...args) =>
		proto.addEventListener.apply(document, args);
	global.document.removeEventListener = (...args) =>
		proto.removeEventListener.apply(document, args);
}

// The module self-registers its actions at load time, captures
// #content-area at load time (the component runs at end of body — the
// element is static markup) and registers its settings-saved listener at
// load time. The real DOM is restored BEFORE the fixture and the require —
// the captured element stays attached, per-test markup goes inside it.
useRealDom();
document.body.innerHTML = '<div id="content-area"></div>';

const registered = new Map();
global.registerAction = (name, handler) => registered.set(name, handler);
global.window.registerAction = global.registerAction;

const i18n = {
	t: (key, params) => (params ? `${key}${JSON.stringify(params)}` : `t:${key}`),
};
const api = { post: jest.fn(), request: jest.fn(), path: (p) => p };
const router = { navigate: jest.fn() };
const showToast = jest.fn();
const showLoading = jest.fn();
const hideLoading = jest.fn();
const lucide = { createIcons: jest.fn() };
const ExtensionSettings = { render: jest.fn() };
const ExtensionGenerator = { readForm: jest.fn() };

global.i18n = i18n;
global.api = api;
global.router = router;
global.escapeHtml = (s) => String(s ?? "");
global.showToast = showToast;
global.showLoading = showLoading;
global.hideLoading = hideLoading;
global.lucide = lucide;
global.window.ExtensionSettings = ExtensionSettings;
global.window.ExtensionGenerator = ExtensionGenerator;
global.fetch = jest.fn();
// jsdom ships no CSS object; the settings-saved listener uses CSS.escape for
// the slug selector. Provide the shape the module resolves — the test slugs
// are simple identifiers.
global.CSS = { escape: (s) => String(s).replace(/[^\w-]/g, (c) => "\\" + c) };

const contentArea = document.getElementById("content-area");

require("../panel/js/components/extensionCards.js");

// The promise chains the toggle starts (loadExtensionSettings -> catch ->
// then) settle within a few macrotasks under the mocked fetch.
const flush = async () => {
	for (let i = 0; i < 6; i++) await new Promise((r) => setTimeout(r, 0));
};

beforeEach(() => {
	useRealDom();
	contentArea.innerHTML = "";
	document.querySelectorAll(".extension-filter-btn").forEach((b) => b.remove());
	document.getElementById("extension-filter-empty")?.remove();
	i18n.t.mockClear?.();
	api.post.mockReset();
	api.request.mockReset();
	router.navigate.mockReset();
	showToast.mockReset();
	showLoading.mockReset();
	hideLoading.mockReset();
	lucide.createIcons.mockReset();
	ExtensionSettings.render.mockReset();
	ExtensionGenerator.readForm.mockReset();
	global.fetch.mockReset();
});

describe("extensionCards.js — the module seam (GODFILE-17 PR C)", () => {
	test("the two regions left app.js without a trace", () => {
		for (const gone of [
			"const generateExtension",
			"function getPanelNonce",
			"async function loadExtensionSettings",
			"function toggleExtensionCard",
			"function bindExtensionCardToggles",
			"function filterExtensionCards",
			"function extensionDescriptionParts",
		]) {
			expect(appSource).not.toContain(gone);
		}
	});

	test("app.js reaches the helpers through the seam", () => {
		// the two route ctxs inject them; switchSettingsTab (now in
		// components/globalsArea.js, GODFILE-22 stage 4 issue #179) calls the
		// toggle — the scan follows the code.
		expect(wiringSource).toContain("bindExtensionCardToggles: ExtensionCards.bindExtensionCardToggles,");
		expect(wiringSource).toContain("extensionDescriptionParts: ExtensionCards.extensionDescriptionParts,");
		expect(globalsAreaSource).toContain("ExtensionCards.toggleExtensionCard(card);");
	});

	test("the module exports the seam object and registers its actions", () => {
		expect(moduleSource).toContain("window.ExtensionCards = {");
		expect(typeof window.ExtensionCards.toggleExtensionCard).toBe("function");
		expect(typeof window.ExtensionCards.bindExtensionCardToggles).toBe("function");
		expect(typeof window.ExtensionCards.extensionDescriptionParts).toBe("function");
		for (const name of [
			"generateExtension",
			"toggleExtensionSettings",
			"filterExtensionCards",
		]) {
			expect(registered.has(name)).toBe(true);
		}
		// The fragment loader and the filter stay module-internal (the toggle
		// and the registry reach them).
		expect(moduleSource).not.toContain("window.loadExtensionSettings");
		expect(moduleSource).not.toContain("window.filterExtensionCards");
	});

	test("the components glob wires it (index.php AC 3)", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("toggleExtensionCard, evaluated for real", () => {
	test("a missing card returns quietly", () => {
		expect(() => window.ExtensionCards.toggleExtensionCard(null)).not.toThrow();
		expect(() => window.ExtensionCards.toggleExtensionCard(undefined)).not.toThrow();
	});

	test("a card without a settings slot toggles the open class and aria state", () => {
		contentArea.innerHTML =
			'<div class="extension-card" data-extension="demo">' +
			'<button class="extension-toggle" aria-expanded="false"></button>' +
			"</div>";
		const card = contentArea.querySelector(".extension-card");
		const btn = card.querySelector(".extension-toggle");

		window.ExtensionCards.toggleExtensionCard(card);
		expect(card.classList.contains("is-open")).toBe(true);
		expect(btn.getAttribute("aria-expanded")).toBe("true");

		window.ExtensionCards.toggleExtensionCard(card);
		expect(card.classList.contains("is-open")).toBe(false);
		expect(btn.getAttribute("aria-expanded")).toBe("false");
	});

	test("a fragment card loads its settings on first open", async () => {
		contentArea.innerHTML =
			'<div class="extension-card" data-extension="demo">' +
			'<div class="extension-settings" data-settings-url="/x/panel.php?fragment=1"></div>' +
			"</div>";
		const slot = contentArea.querySelector(".extension-settings");
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: async () => "<div><p>Fragment form</p></div>",
		});

		window.ExtensionCards.toggleExtensionCard(
			contentArea.querySelector(".extension-card"),
		);
		expect(slot.innerHTML).toContain("pf-loading");
		await flush();
		expect(slot.innerHTML).toContain("Fragment form");
		expect(slot.dataset.loaded).toBe("1");
		expect(lucide.createIcons).toHaveBeenCalled();
		// A second open does not reload (loaded === "1").
		global.fetch.mockClear();
		window.ExtensionCards.toggleExtensionCard(
			contentArea.querySelector(".extension-card"),
		);
		window.ExtensionCards.toggleExtensionCard(
			contentArea.querySelector(".extension-card"),
		);
		await flush();
		expect(global.fetch).not.toHaveBeenCalled();
	});

	test("a failed fragment load renders the error alert", async () => {
		contentArea.innerHTML =
			'<div class="extension-card" data-extension="demo">' +
			'<div class="extension-settings" data-settings-url="/x/panel.php?fragment=1"></div>' +
			"</div>";
		const slot = contentArea.querySelector(".extension-settings");
		global.fetch.mockRejectedValue(new Error("HTTP 500"));

		window.ExtensionCards.toggleExtensionCard(
			contentArea.querySelector(".extension-card"),
		);
		await flush();
		expect(slot.innerHTML).toContain("alert alert-error");
		expect(slot.innerHTML).toContain("HTTP 500");
	});

	test("a schema card renders the generated form (v1.3 TASK-13)", () => {
		contentArea.innerHTML =
			'<div class="extension-card" data-extension="demo">' +
			'<div class="extension-settings" data-settings-schema=\'{"fields":[]}\'></div>' +
			"</div>";
		const slot = contentArea.querySelector(".extension-settings");

		window.ExtensionCards.toggleExtensionCard(
			contentArea.querySelector(".extension-card"),
		);
		expect(slot.dataset.loaded).toBe("1");
		expect(ExtensionSettings.render).toHaveBeenCalledTimes(1);
		expect(ExtensionSettings.render.mock.calls[0][0]).toBe(slot);
		// The translate callback the module passes resolves through i18n.
		const translate = ExtensionSettings.render.mock.calls[0][1];
		expect(translate("extension.settings_save")).toBe(
			"t:extension.settings_save",
		);
	});
});

describe("bindExtensionCardToggles, evaluated for real", () => {
	test("a card click toggles; interactive children and the settings body do not", () => {
		contentArea.innerHTML =
			'<div class="extension-card has-more" data-extension="demo">' +
			'<button class="extension-toggle"></button>' +
			'<div class="extension-settings"><button data-action="x">save</button></div>' +
			"</div>";
		const card = contentArea.querySelector(".extension-card");
		window.ExtensionCards.bindExtensionCardToggles();

		// A plain click (not on an interactive element) toggles.
		card.dispatchEvent(new MouseEvent("click", { bubbles: true }));
		expect(card.classList.contains("is-open")).toBe(true);

		// A click on the toggle button (interactive) does not re-toggle.
		card
			.querySelector(".extension-toggle")
			.dispatchEvent(new MouseEvent("click", { bubbles: true }));
		expect(card.classList.contains("is-open")).toBe(true);

		// A click inside the settings body works on settings, never toggles.
		card
			.querySelector(".extension-settings")
			.dispatchEvent(new MouseEvent("click", { bubbles: true }));
		expect(card.classList.contains("is-open")).toBe(true);
	});
});

describe("filterExtensionCards, evaluated for real", () => {
	test("the filter hides non-matching cards, marks the button, shows the empty state", () => {
		contentArea.innerHTML =
			'<div class="extension-card" data-state="active"></div>' +
			'<div class="extension-card" data-state="inactive"></div>' +
			'<div id="extension-filter-empty" hidden></div>';
		document.body.insertAdjacentHTML(
			"beforeend",
			'<button class="extension-filter-btn" data-filter="active"></button>' +
				'<button class="extension-filter-btn" data-filter="inactive"></button>',
		);
		const cards = contentArea.querySelectorAll(".extension-card");

		registered.get("filterExtensionCards")("inactive");
		expect(cards[0].style.display).toBe("none");
		expect(cards[1].style.display).toBe("");
		expect(
			document.querySelector('.extension-filter-btn[data-filter="inactive"]')
				.classList.contains("active"),
		).toBe(true);
		// One card visible: the empty state stays hidden.
		expect(document.getElementById("extension-filter-empty").hidden).toBe(true);

		// A filter no card matches: everything hides, the empty state shows.
		registered.get("filterExtensionCards")("archived");
		expect(cards[0].style.display).toBe("none");
		expect(cards[1].style.display).toBe("none");
		expect(document.getElementById("extension-filter-empty").hidden).toBe(false);

		registered.get("filterExtensionCards")("all");
		expect(cards[0].style.display).toBe("");
		expect(document.getElementById("extension-filter-empty").hidden).toBe(true);
	});
});

describe("generateExtension, evaluated for real", () => {
	test("a missing name refuses with a toast, no request", async () => {
		ExtensionGenerator.readForm.mockReturnValue(null);
		await registered.get("generateExtension")();
		expect(showToast).toHaveBeenCalledWith(
			"t:extension.generate_name_required",
			"error",
		);
		expect(api.post).not.toHaveBeenCalled();

		ExtensionGenerator.readForm.mockReturnValue({ name: "" });
		await registered.get("generateExtension")();
		expect(api.post).not.toHaveBeenCalled();
	});

	test("success toasts and navigates back to the list", async () => {
		ExtensionGenerator.readForm.mockReturnValue({ name: "My Ext" });
		api.post.mockResolvedValue({ success: true });
		await registered.get("generateExtension")();
		expect(api.post).toHaveBeenCalledWith("/api/extensions/generate.php", {
			name: "My Ext",
		});
		expect(showToast).toHaveBeenCalledWith(
			'extension.generated_ok{"name":"My Ext"}',
			"success",
		);
		expect(router.navigate).toHaveBeenCalledWith("#/extensions");
		expect(hideLoading).toHaveBeenCalled();
	});

	test("a refused generation keeps the view — the typed name survives", async () => {
		ExtensionGenerator.readForm.mockReturnValue({ name: "My Ext" });
		api.post.mockResolvedValue({ success: false, message: "Name taken" });
		await registered.get("generateExtension")();
		expect(showToast).toHaveBeenCalledWith("Name taken", "error");
		expect(router.navigate).not.toHaveBeenCalled();
	});
});

describe("the C35 description split, evaluated for real", () => {
	test("the teaser is the first sentence, the rest follows", () => {
		const parts = window.ExtensionCards.extensionDescriptionParts(
			"First sentence. Second one here.",
		);
		expect(parts.teaser).toBe("First sentence.");
		expect(parts.rest).toBe("Second one here.");
	});

	test("a description without a boundary is one teaser", () => {
		const parts = window.ExtensionCards.extensionDescriptionParts("no boundary");
		expect(parts).toEqual({ teaser: "no boundary", rest: "" });
	});

	test("dots inside a word do not end the sentence (api.php, RSS 2.0)", () => {
		const parts = window.ExtensionCards.extensionDescriptionParts(
			"Loads api.php and RSS 2.0 feeds. Then stops.",
		);
		expect(parts.teaser).toBe("Loads api.php and RSS 2.0 feeds.");
		expect(parts.rest).toBe("Then stops.");
	});
});

describe("the panel:settings-saved listener, evaluated for real", () => {
	test("only an open fragment card reloads; a closed or inline card does not", async () => {
		contentArea.innerHTML =
			'<div class="extension-card" data-extension="demo">' +
			'<div class="extension-settings" data-settings-url="/x/panel.php?fragment=1"></div>' +
			"</div>";
		const slot = contentArea.querySelector(".extension-settings");
		global.fetch.mockResolvedValue({
			ok: true,
			status: 200,
			text: async () => "<div>Reloaded</div>",
		});

		// A closed card: no reload.
		document.dispatchEvent(
			new CustomEvent("panel:settings-saved", {
				detail: { extension: "demo" },
			}),
		);
		await flush();
		expect(global.fetch).not.toHaveBeenCalled();

		// An open fragment card: the slot resets (synchronously) and reloads.
		const card = contentArea.querySelector(".extension-card");
		card.classList.add("is-open");
		document.dispatchEvent(
			new CustomEvent("panel:settings-saved", {
				detail: { extension: "demo" },
			}),
		);
		expect(slot.innerHTML).toContain("Reloading settings…");
		await flush();
		expect(global.fetch).toHaveBeenCalledTimes(1);
		expect(slot.innerHTML).toContain("Reloaded");

		// An inline card (no settingsUrl): no fetch("undefined").
		slot.innerHTML = "";
		delete slot.dataset.settingsUrl;
		global.fetch.mockClear();
		document.dispatchEvent(
			new CustomEvent("panel:settings-saved", {
				detail: { extension: "demo" },
			}),
		);
		await flush();
		expect(global.fetch).not.toHaveBeenCalled();
	});
});