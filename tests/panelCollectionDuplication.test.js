/**
 * GODFILE-22 stage 1 — the Collection Duplication seam (issue #130).
 *
 * The clean region (issue #111's remaining-mass map: "clean — showPrompt
 * seam + store + toast") moved verbatim out of app.js into
 * components/collectionDuplication.js. This spec is the cut's net: the seam
 * pins, the registration pin and the behaviour evaluated for real, with the
 * window deps (showPrompt/i18n/store/router/showToast) mocked in the shape
 * the module resolves them (the panelSettingsTabs/panelChrome shape).
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "collectionDuplication.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
// GODFILE-22 stage 1 (issue #130) moved the card that renders the button to
// components/dashboardViews.js; the markup needle below follows the code.
const dashboardViewsSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "dashboardViews.js"),
	"utf8",
);

const registered = new Map();
global.window.registerAction = (name, handler) => registered.set(name, handler);

const i18n = {
	t: (key) => `t:${key}`,
};
const store = {
	duplicateCollection: jest.fn(),
};
const router = { navigate: jest.fn() };
const showToast = jest.fn();
const showPrompt = jest.fn();

global.i18n = i18n;
global.store = store;
global.router = router;
global.showToast = showToast;
global.showPrompt = showPrompt;

require("../panel/js/components/collectionDuplication.js");

beforeEach(() => {
	store.duplicateCollection.mockReset();
	router.navigate.mockReset();
	showToast.mockReset();
	showPrompt.mockReset();
});

const duplicate = () => window.CollectionDuplication.duplicateCollection("news");

describe("collectionDuplication.js — the module seam (GODFILE-22 stage 1)", () => {
	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("const duplicateCollection");
		expect(appSource).not.toContain('registerAction("duplicateCollection"');
		// The action markup rides with the card, which lives in
		// components/dashboardViews.js since GODFILE-22 stage 1 (issue #130)
		// — the registry resolves the button wherever it is rendered.
		expect(dashboardViewsSource).toContain('data-action="duplicateCollection"');
	});

	test("the module exports the seam and registers the action", () => {
		expect(moduleSource).toContain("window.CollectionDuplication = {");
		expect(typeof window.CollectionDuplication.duplicateCollection).toBe(
			"function",
		);
		expect(registered.has("duplicateCollection")).toBe(true);
		expect(registered.get("duplicateCollection")).toBe(
			window.CollectionDuplication.duplicateCollection,
		);
	});

	test("the components glob wires it", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("duplicateCollection — evaluated for real", () => {
	test("the prompt carries the name, the default and the title", async () => {
		showPrompt.mockResolvedValue(null);
		await duplicate();
		expect(showPrompt).toHaveBeenCalledWith(
			'Enter a name for the duplicate of "news":',
			"news-copy",
			"Duplicate collection",
		);
	});

	test("an empty answer stops before the store", async () => {
		showPrompt.mockResolvedValue("   ");
		await duplicate();
		expect(store.duplicateCollection).not.toHaveBeenCalled();
		expect(showToast).not.toHaveBeenCalled();
	});

	test("a name that normalises to the source stops with the i18n error", async () => {
		showPrompt.mockResolvedValue("NEWS");
		await duplicate();
		expect(store.duplicateCollection).not.toHaveBeenCalled();
		expect(showToast).toHaveBeenCalledWith(
			"t:toast.new_name_different",
			"error",
		);
	});

	test("the name normalises: trim, lowercase, non [a-z0-9-] to dash", async () => {
		showPrompt.mockResolvedValue("  My Cool List!  ");
		store.duplicateCollection.mockResolvedValue({ success: true });
		await duplicate();
		expect(store.duplicateCollection).toHaveBeenCalledWith(
			"news",
			"my-cool-list-",
		);
	});

	test("a success toasts and navigates to the collections route", async () => {
		showPrompt.mockResolvedValue("archive");
		store.duplicateCollection.mockResolvedValue({ success: true });
		await duplicate();
		expect(showToast).toHaveBeenCalledWith('Collection "archive" created.', "success");
		expect(router.navigate).toHaveBeenCalledWith("/collections");
	});

	test("a failure surfaces the store's message", async () => {
		showPrompt.mockResolvedValue("archive");
		store.duplicateCollection.mockResolvedValue({
			success: false,
			error: "Name already taken.",
		});
		await duplicate();
		expect(showToast).toHaveBeenCalledWith("Name already taken.", "error");
		expect(router.navigate).not.toHaveBeenCalled();
	});

	test("a failure without a message falls back to the default text", async () => {
		showPrompt.mockResolvedValue("archive");
		store.duplicateCollection.mockResolvedValue({ success: false });
		await duplicate();
		expect(showToast).toHaveBeenCalledWith("Failed to duplicate collection.", "error");
	});

	test("a thrown error surfaces the i18n failure toast", async () => {
		showPrompt.mockResolvedValue("archive");
		store.duplicateCollection.mockRejectedValue(new Error("boom"));
		await duplicate();
		expect(showToast).toHaveBeenCalledWith(
			"t:toast.failed_duplicate_collection",
			"error",
		);
	});
});