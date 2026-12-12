/**
 * GODFILE-22 stage 4 — the wiring skeleton (issue #193).
 *
 * The orchestrator moved out of app.js to panel/js/wiring.js: the fourteen
 * ctx factories, the block-editor + page-editor aliases, init() and
 * initRoutes() and the boot guard — four verbatim spans. This spec pins the
 * contract on both sides of the move:
 *
 *   - the module carries the wiring (the factories, the aliases, the init
 *     calls, the boot guard) — and the boot guard's lifecycle is OBSERVED:
 *     readyState forced to "loading", the module required under
 *     jest.isolateModules with a recording-only addEventListener mock (the
 *     setup.js mock FIRES DOMContentLoaded callbacks on a timer — replacing
 *     it keeps the require side-effect-free), the captured callback's source
 *     pinned in order (await initRoutes() before init()).
 *   - app.js keeps the seam (the safeText/safeRender publications, the tail
 *     delegation adapters) and none of the wiring (the region is gone, the
 *     tombstones name the module).
 *   - index.php loads the module after the orchestrator (the classic-script
 *     contract — the dynamic import paths inside initRoutes stay verbatim).
 *
 * The full boot sequence (the module inits, the route registrations, the
 * initial route) runs against the real scripts in the browser — the E2E
 * suite covers it; Jest pins the shape and the lifecycle point.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const wiringSource = fs.readFileSync(
	path.join(PANEL_JS, "wiring.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

describe("the wiring module — the spans moved", () => {
	test("the fourteen ctx factories live in the module", () => {
		for (const name of [
			"filesRouteCtx",
			"siteRouteCtx",
			"trashRouteCtx",
			"blockEditorCtx",
			"pageEditorCtx",
			"pageLocaleCtx",
			"keyboardShortcutsCtx",
			"collectionsRouteCtx",
			"globalsRouteCtx",
			"pagesRouteCtx",
			"dashboardRouteCtx",
			"adminRouteCtx",
			"extensionsRouteCtx",
			"updatesRouteCtx",
		]) {
			expect(wiringSource).toContain(`const ${name} = () => ({`);
		}
	});

	test("init() and initRoutes() ride verbatim", () => {
		expect(wiringSource).toContain("async function init() {");
		expect(wiringSource).toContain("const initRoutes = async () => {");
		// The module inits the orchestrator calls — the load-order contract
		// (app.js publishes; initRoutes runs at DOMContentLoaded).
		expect(wiringSource).toContain("window.initBlueprintForm({ fieldOptionRows });");
		expect(wiringSource).toContain("window.initKeyboardShortcuts(keyboardShortcutsCtx());");
		expect(wiringSource).toContain("initBlockEditor(blockEditorCtx())");
		// The alias assignments + the window publications they feed.
		expect(wiringSource).toContain("_blockEditors = blockEditorApi.state;");
		expect(wiringSource).toContain("window._blockEditors = _blockEditors;");
		expect(wiringSource).toContain("window.shortcutsCleanup = null;");
	});

	test("the bare safeText entries ride the app.js publication", () => {
		// Three factories carry safeText as a bare ctx entry (files, pages,
		// extensions) — the count is the contract (the mutation removes one).
		expect((wiringSource.match(/\t\tsafeText,\n/g) || []).length).toBeGreaterThanOrEqual(3);
		expect(appSource).toContain("window.safeText = safeText;");
	});

	test("the boot guard rides verbatim — both branches", () => {
		expect(wiringSource).toContain('if (document.readyState === "loading") {');
		expect(wiringSource).toContain("document.addEventListener(\"DOMContentLoaded\", async () => {");
		// Both branches await initRoutes() before init() — the count is the
		// contract (the mutation drops one await).
		expect((wiringSource.match(/await initRoutes\(\);\n\t\t\tinit\(\);/g) || []).length).toBe(2);
	});

	test("the two DOM references resolve in the module (utilities precedent)", () => {
		expect(wiringSource).toContain('getElementById("content-area")');
		expect(wiringSource).toContain('getElementById("page-title")');
		// app.js keeps no DOM references of its own.
		expect(appSource).not.toContain('getElementById("content-area")');
		expect(appSource).not.toContain('getElementById("page-title")');
	});
});

describe("the app.js side — the region gone, the seam kept", () => {
	test("the wiring tombstones name the module; the region is gone", () => {
		expect(appSource).toContain("panel/js/wiring.js");
		expect(appSource).not.toContain("const initRoutes");
		expect(appSource).not.toContain("RouteCtx = () => ({");
		expect(appSource).not.toContain("document.readyState");
		expect(appSource).not.toContain("let _blockEditors;");
	});

	test("the publications stay — the bare reads resolve through them", () => {
		expect(appSource).toContain("window.safeRender = safeRender;");
		expect(appSource).toContain("window.safeText = safeText;");
	});

	test("the tail registrations stay — delegation adapters, not wiring", () => {
		expect(appSource).toContain('registerAction("updateImageFieldPreview"');
		expect(appSource).toContain('registerAction("fileCheckboxChanged"');
		expect(appSource).toContain('registerAction("openFilePickerDir"');
	});
});

describe("index.php — the load contract", () => {
	test("wiring loads after the orchestrator, as a classic script", () => {
		const appIdx = indexPhp.indexOf("'app',");
		const wiringIdx = indexPhp.indexOf("'wiring',");
		expect(appIdx).toBeGreaterThan(-1);
		expect(wiringIdx).toBeGreaterThan(appIdx);
	});
});

describe("the boot guard — the lifecycle, observed", () => {
	test("readyState loading → the DOMContentLoaded callback awaits initRoutes() before init()", () => {
		// setup.js mocks readyState "complete" (writable) and FIRES
		// DOMContentLoaded callbacks on a timer — force "loading" and swap in
		// a recording-only mock so the require is side-effect-free.
		document.readyState = "loading";
		const originalAdd = document.addEventListener;
		document.addEventListener = jest.fn();
		let boot;
		try {
			jest.isolateModules(() => {
				require(path.join(PANEL_JS, "wiring.js"));
				boot = document.addEventListener.mock.calls.find(
					([event]) => event === "DOMContentLoaded",
				)?.[1];
			});
		} finally {
			document.addEventListener = originalAdd;
			document.readyState = "complete";
		}
		expect(typeof boot).toBe("function");
		// The captured callback's own source: initRoutes() awaited first.
		const src = boot.toString();
		expect(src).toContain("await initRoutes();");
		expect(src.indexOf("await initRoutes();")).toBeLessThan(
			src.indexOf("init();"),
		);
	});
});
