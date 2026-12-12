/**
 * GODFILE-22 stage 1 — the Collection Actions module (issue #130).
 *
 * The region issue #111's remaining-mass map measured (112 lines) moved
 * verbatim out of app.js into components/collectionActions.js: the
 * type-to-confirm destructive, the collection settings modal and its save.
 * The 4 actions reach the module through the registry (the handlers are
 * captured at require time, the panelSettingsTabs shape). This spec is the
 * cut's net: the registration pins and the behaviour evaluated for real.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "collectionActions.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");

// tests/setup.js mocks document.getElementById to null; the component
// resolves contentArea at load time and the modal lives in the real DOM —
// the house restoration (the panelChrome spec carries the same shape).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);

document.body.innerHTML = '<div id="content-area"></div>';

const registered = new Map();
global.registerAction = (name, handler) => registered.set(name, handler);
global.window.registerAction = global.registerAction;

const i18n = { t: (key) => `t:${key}` };
const store = {
	deleteCollection: jest.fn(),
	loadCollection: jest.fn(),
	get: jest.fn(),
	updateCollection: jest.fn(),
};
const router = { navigate: jest.fn() };
const showToast = jest.fn();
const showLoading = jest.fn();
const hideLoading = jest.fn();
const showTypeConfirm = jest.fn();

global.i18n = i18n;
global.store = store;
global.router = router;
global.showToast = showToast;
global.showLoading = showLoading;
global.hideLoading = hideLoading;
global.showTypeConfirm = showTypeConfirm;
global.escapeHtml = (s) => String(s ?? "");

require("../panel/js/components/collectionActions.js");

beforeEach(() => {
	for (const fn of Object.values(store)) fn.mockReset();
	router.navigate.mockReset();
	showToast.mockReset();
	showLoading.mockReset();
	hideLoading.mockReset();
	showTypeConfirm.mockReset();
	document.querySelectorAll(".modal-overlay").forEach((el) => el.remove());
	store.get.mockReturnValue({ config: {} });
	window.location.hash = "";
});

const act = (name, ...args) => registered.get(name)(...args);

describe("collectionActions.js — the module seam (GODFILE-22 stage 1)", () => {
	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("const deleteCollection");
		expect(appSource).not.toContain('registerAction("deleteCollection"');
		expect(appSource).not.toContain("const showCollectionSettings");
		expect(appSource).not.toContain("const saveCollectionSettings");
	});

	test("the 4 actions register through the registry", () => {
		for (const name of [
			"deleteCollection",
			"showCollectionSettings",
			"closeCollectionSettings",
			"saveCollectionSettings",
		]) {
			expect(typeof registered.get(name)).toBe("function");
		}
	});

	test("the components glob wires it", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("deleteCollection — evaluated for real", () => {
	test("the type-to-confirm gate holds the store", async () => {
		showTypeConfirm.mockResolvedValue(false);
		await act("deleteCollection", "news");
		expect(showTypeConfirm).toHaveBeenCalledWith(
			"news",
			'Delete collection "news" and all its entries? This cannot be undone.',
		);
		expect(store.deleteCollection).not.toHaveBeenCalled();
	});

	test("a success toasts and falls back to the collections list", async () => {
		showTypeConfirm.mockResolvedValue(true);
		store.deleteCollection.mockResolvedValue({ success: true });
		await act("deleteCollection", "news");
		expect(store.deleteCollection).toHaveBeenCalledWith("news");
		expect(showToast).toHaveBeenCalledWith('Collection "news" deleted.', "success");
		expect(router.navigate).toHaveBeenCalledWith("/collections");
		expect(showLoading).toHaveBeenCalled();
		expect(hideLoading).toHaveBeenCalled();
	});

	test("deleting from the blueprints page stays there", async () => {
		window.location.hash = "#/blueprints";
		showTypeConfirm.mockResolvedValue(true);
		store.deleteCollection.mockResolvedValue({ success: true });
		await act("deleteCollection", "news");
		expect(router.navigate).toHaveBeenCalledWith("/blueprints");
	});

	test("a failure surfaces the store's message", async () => {
		showTypeConfirm.mockResolvedValue(true);
		store.deleteCollection.mockResolvedValue({
			success: false,
			message: "In use by entries.",
		});
		await act("deleteCollection", "news");
		expect(showToast).toHaveBeenCalledWith("In use by entries.", "error");
		expect(router.navigate).not.toHaveBeenCalled();
	});
});

describe("the collection settings modal — evaluated for real", () => {
	test("showCollectionSettings renders the config into the modal", async () => {
		store.get.mockReturnValue({
			config: { name: "News", template: "news", entryTemplate: "news-item" },
		});
		await act("showCollectionSettings", "news");
		const modal = document.getElementById("collection-settings-modal");
		expect(modal).not.toBeNull();
		expect(document.getElementById("settings-col-name").value).toBe("news");
		expect(document.getElementById("settings-col-name").disabled).toBe(true);
		expect(document.getElementById("settings-col-title").value).toBe("News");
		expect(document.getElementById("settings-col-template").value).toBe("news");
		expect(
			document.getElementById("settings-col-entry-template").value,
		).toBe("news-item");
	});

	test("the title falls back to the collection name", async () => {
		store.get.mockReturnValue({ config: {} });
		await act("showCollectionSettings", "events");
		expect(document.getElementById("settings-col-title").value).toBe("events");
	});

	test("closeCollectionSettings removes it", async () => {
		await act("showCollectionSettings", "news");
		act("closeCollectionSettings");
		expect(
			document.getElementById("collection-settings-modal"),
		).toBeNull();
	});
});

describe("saveCollectionSettings — evaluated for real", () => {
	const openAndFill = async () => {
		store.get.mockReturnValue({ config: {} });
		await act("showCollectionSettings", "news");
		document.getElementById("settings-col-title").value = "  News!  ";
		document.getElementById("settings-col-template").value = "news";
		document.getElementById("settings-col-entry-template").value = "";
	};

	test("the fields are trimmed and the missing one stays empty", async () => {
		await openAndFill();
		store.updateCollection.mockResolvedValue({ success: true });
		await act("saveCollectionSettings", "news");
		expect(store.updateCollection).toHaveBeenCalledWith("news", {
			title: "News!",
			template: "news",
			entryTemplate: "",
		});
		expect(showToast).toHaveBeenCalledWith(
			"t:toast.collection_settings_saved",
			"success",
		);
		expect(router.navigate).toHaveBeenCalledWith("/collections");
		expect(
			document.getElementById("collection-settings-modal"),
		).toBeNull();
	});

	test("a failure surfaces the store's message and keeps the modal closed", async () => {
		await openAndFill();
		store.updateCollection.mockResolvedValue({
			success: false,
			message: "Template not found.",
		});
		await act("saveCollectionSettings", "news");
		expect(showToast).toHaveBeenCalledWith("Template not found.", "error");
		expect(router.navigate).not.toHaveBeenCalled();
	});
});