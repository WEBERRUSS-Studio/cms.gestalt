/**
 * GODFILE-17 PR B — the settings module (issue #107).
 *
 * Four regions moved verbatim out of app.js: the three settings-tab
 * renderers, the locale drag & drop, the system tab's cache action and the
 * site/locale form actions. The module is a classic-script IIFE (no ESM
 * syntax), so require() executes it exactly as the components glob does —
 * the strongest net shape the house carries. This spec is the row's AC-3
 * net: the seam pins (the move, the seam reads, the glob wiring) and the
 * behaviour — the renderers and the actions evaluated for real, with the
 * window deps (store/api/i18n/escapeHtml/toast/loading/confirm) mocked in
 * the shape the module resolves them.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const settingsSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "settings.js"),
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

// tests/setup.js mocks document.getElementById to null (the API-mock
// harness); the slot fixtures need the real DOM — the house restoration,
// the shape the dialogs spec carries.
function useRealDom() {
	const proto = Object.getPrototypeOf(document);
	global.document.getElementById = (id) =>
		proto.getElementById.call(document, id);
	global.document.querySelectorAll = (sel) =>
		proto.querySelectorAll.call(document, sel);
	global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
}

// The module self-registers its actions at load time (registerAction is the
// registry — window.registerAction from app.js in the browser). Capture the
// handlers before the require.
const registered = new Map();
global.window.registerAction = (name, handler) => registered.set(name, handler);
require("../panel/js/components/settings.js");

const i18n = {
	t: (key, params) => (params ? `${key}${JSON.stringify(params)}` : `t:${key}`),
};

const store = {
	get: jest.fn(),
	can: jest.fn(),
	updateSiteConfig: jest.fn(),
	loadLocales: jest.fn(),
};
const api = { request: jest.fn(), path: (p) => p };
const showToast = jest.fn();
const showLoading = jest.fn();
const hideLoading = jest.fn();
const showConfirm = jest.fn();

beforeEach(() => {
	useRealDom();
	// The handlers were captured at require time (the module self-registers
	// once); the per-test mocks below are what they resolve at call time.
	global.store = store;
	global.api = api;
	global.i18n = i18n;
	global.escapeHtml = (s) => String(s ?? "");
	global.showToast = showToast;
	global.showLoading = showLoading;
	global.hideLoading = hideLoading;
	global.showConfirm = showConfirm;
	store.get.mockReset();
	store.can.mockReset();
	store.updateSiteConfig.mockReset();
	store.loadLocales.mockReset();
	api.request.mockReset();
	showToast.mockReset();
	showLoading.mockReset();
	hideLoading.mockReset();
	showConfirm.mockReset();
	document.body.innerHTML = "";
});

describe("settings.js — the module seam (GODFILE-17 PR B)", () => {
	test("the four regions left app.js without a trace", () => {
		for (const gone of [
			"function renderGeneralSettingsTab",
			"function renderSystemSettingsTab",
			"function renderLanguagesSettingsTab",
			"function initLocaleDragDrop",
			"function getDragAfterElement",
			"const clearPageCache",
			"const saveSiteSettings",
			"const quickAddLocale",
			"const removeLocale",
			"const addCustomLocale",
		]) {
			expect(appSource).not.toContain(gone);
		}
	});

	test("app.js reaches the renderers through the seam", () => {
		// siteRouteCtx injects them into routes/site.js; switchSettingsTab
		// (now in components/globalsArea.js, GODFILE-22 stage 4 issue #179)
		// calls them — both resolve window.SettingsTabs at interaction time.
		expect(wiringSource).toContain("renderGeneralSettingsTab: SettingsTabs.renderGeneralSettingsTab,");
		expect(globalsAreaSource).toContain("SettingsTabs.renderGeneralSettingsTab();");
		expect(globalsAreaSource).toContain("SettingsTabs.renderLanguagesSettingsTab();");
		expect(globalsAreaSource).toContain("SettingsTabs.renderSystemSettingsTab();");
	});

	test("the module exports the seam object and registers its actions", () => {
		expect(settingsSource).toContain("window.SettingsTabs = {");
		for (const name of [
			"clearPageCache",
			"saveSiteSettings",
			"quickAddLocale",
			"removeLocale",
			"addCustomLocale",
		]) {
			expect(registered.has(name)).toBe(true);
		}
		// The renderers cross the boundary; the drag helpers and the
		// confirm-gated cache action stay module-internal (the registry or
		// the renderers reach them).
		expect(settingsSource).not.toContain("window.initLocaleDragDrop");
		expect(settingsSource).not.toContain("window.getDragAfterElement");
	});

	test("the components glob wires it (index.php AC 3)", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("the tab renderers, evaluated for real", () => {
	test("the general tab renders the site form from the store config", () => {
		document.body.innerHTML = '<div id="settings-slot-general"></div>';
		store.get.mockImplementation((key) =>
			key === "siteConfig" ? { site: { title: "My Site", description: "Desc" } } : undefined,
		);

		window.SettingsTabs.renderGeneralSettingsTab();

		const html = document.getElementById("settings-slot-general").innerHTML;
		expect(html).toContain('id="site-title"');
		expect(html).toContain('value="My Site"');
		expect(html).toContain(">Desc</textarea>");
		expect(html).toContain('data-action="saveSiteSettings"');
		expect(html).toContain("t:settings.site_title");
		expect(html).toContain("t:settings.description");
	});

	test("the general tab's missing-slot guard returns quietly", () => {
		expect(() => window.SettingsTabs.renderGeneralSettingsTab()).not.toThrow();
	});

	test("the system tab gates the cache action on the permission", () => {
		document.body.innerHTML = '<div id="settings-slot-system"></div>';
		const slot = document.getElementById("settings-slot-system");

		store.can.mockReturnValue(false);
		window.SettingsTabs.renderSystemSettingsTab();
		expect(slot.innerHTML).toContain("t:cache.no_permission");

		store.can.mockReturnValue(true);
		window.SettingsTabs.renderSystemSettingsTab();
		expect(slot.innerHTML).toContain('data-action="clearPageCache"');
		expect(slot.innerHTML).toContain('id="cache-status"');
	});

	test("the languages tab lists the locales, badges the default, filters the quick-add", () => {
		document.body.innerHTML = '<div id="settings-slot-languages"></div>';
		store.get.mockImplementation((key) =>
			key === "availableLocales"
				? [
						{ code: "de", name: "Deutsch" },
						{ code: "en", name: "English" },
					]
				: undefined,
		);

		window.SettingsTabs.renderLanguagesSettingsTab();

		const html = document.getElementById("settings-slot-languages").innerHTML;
		expect(html).toContain('data-locale="de"');
		expect(html).toContain('data-locale="en"');
		// The first locale is the default; only the others carry Remove.
		expect(html).toContain("locale-badge default");
		expect(
			html.match(/data-action="removeLocale"/g)?.length,
		).toBe(1);
		// The quick-add grid filters the configured locales out. The needles
		// pin the serialized form: innerHTML re-quotes the single-quoted
		// data-params attribute (the &quot; shape the browser reads back).
		expect(html).toContain('data-action="quickAddLocale"');
		expect(html).not.toContain('{&quot;code&quot;:&quot;de&quot;');
		expect(html).not.toContain('{&quot;code&quot;:&quot;en&quot;');
		expect(html).toContain('{&quot;code&quot;:&quot;fr&quot;');
		expect(html).toContain('data-action="addCustomLocale"');
	});
});

describe("the site + locale actions, evaluated for real", () => {
	test("saveSiteSettings reads the form, saves through the store, toasts", async () => {
		document.body.innerHTML =
			'<input id="site-title" value=" New "><textarea id="site-description"> D </textarea>';
		store.updateSiteConfig.mockResolvedValue({ success: true });

		await registered.get("saveSiteSettings")();

		expect(store.updateSiteConfig).toHaveBeenCalledWith({
			title: "New",
			description: "D",
		});
		expect(showToast).toHaveBeenCalledWith("t:toast.site_settings_saved", "success");
		expect(showLoading).toHaveBeenCalled();
		expect(hideLoading).toHaveBeenCalled();
	});

	test("quickAddLocale posts the add, reloads, re-renders, toasts", async () => {
		api.request.mockResolvedValue({ success: true });
		store.loadLocales.mockResolvedValue(undefined);

		await registered.get("quickAddLocale")("fr", "Français");

		expect(api.request).toHaveBeenCalledTimes(1);
		const [url, opts] = api.request.mock.calls[0];
		expect(url).toBe("/api/locales/index.php");
		expect(opts.method).toBe("POST");
		expect(opts.body.get("action")).toBe("add");
		expect(opts.body.get("locale")).toBe("fr");
		expect(store.loadLocales).toHaveBeenCalled();
		expect(showToast).toHaveBeenCalledWith('Language "Français" added.', "success");
	});

	test("removeLocale honours the confirm gate — declined: no request", async () => {
		showConfirm.mockResolvedValue(false);
		await registered.get("removeLocale")("en");
		expect(api.request).not.toHaveBeenCalled();

		showConfirm.mockResolvedValue(true);
		api.request.mockResolvedValue({ success: true });
		await registered.get("removeLocale")("en");
		expect(api.request).toHaveBeenCalledTimes(1);
		expect(api.request.mock.calls[0][1].body.get("action")).toBe("remove");
	});

	test("addCustomLocale validates both fields, then clears the form on success", async () => {
		// The validation gate: empty fields toast the error, no request.
		document.body.innerHTML =
			'<input id="custom-locale-code" value=""><input id="custom-locale-name" value="">';
		await registered.get("addCustomLocale")();
		expect(showToast).toHaveBeenCalledWith("t:toast.locale_name_required", "error");
		expect(api.request).not.toHaveBeenCalled();

		// The happy path: the request goes, the inputs clear.
		document.getElementById("custom-locale-code").value = "it";
		document.getElementById("custom-locale-name").value = "Italiano";
		api.request.mockResolvedValue({ success: true });
		await registered.get("addCustomLocale")();
		expect(api.request).toHaveBeenCalledTimes(1);
		expect(api.request.mock.calls[0][1].body.get("locale")).toBe("it");
		expect(document.getElementById("custom-locale-code").value).toBe("");
		expect(document.getElementById("custom-locale-name").value).toBe("");
	});

	test("clearPageCache keeps the confirm + the inline status", async () => {
		document.body.innerHTML = '<span id="cache-status"></span>';
		const status = document.getElementById("cache-status");
		store.can.mockReturnValue(false);
		await registered.get("clearPageCache")();
		expect(api.request).not.toHaveBeenCalled();

		store.can.mockReturnValue(true);
		showConfirm.mockResolvedValue(false);
		await registered.get("clearPageCache")();
		expect(api.request).not.toHaveBeenCalled();

		showConfirm.mockResolvedValue(true);
		api.request.mockResolvedValue({ success: true });
		await registered.get("clearPageCache")();
		expect(status.textContent).toBe("t:cache.cleared");
		expect(status.className).toBe("cache-status ok");
	});
});