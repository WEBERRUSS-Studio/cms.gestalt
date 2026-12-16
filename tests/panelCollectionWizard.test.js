/**
 * GODFILE-22 stage 3 — the Collection Create Wizard subsystem (issue #162).
 *
 * The Collection Create Wizard region of the stage-3 map (385 lines @ 5 607)
 * moved verbatim out of the app.js IIFE into
 * panel/js/components/collectionWizard.js. The component is the cleanest
 * seam of the FileArea mass: zero window publications (the wizard publishes
 * nothing), zero new global rows — the six registry registrations ride with
 * the region (components load after app.js, so registerAction resolves at
 * module load time) and the seventh (wizardColNameChanged) moved from
 * app.js's tail cluster with the wizard, body verbatim.
 *
 * This spec is the cut's net: the seam pins, and the full wizard flow
 * evaluated against a real DOM (open → type → normalize → steps → review →
 * create), including the moved registration's normalization in isolation.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "collectionWizard.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

// tests/setup.js mocks document.getElementById/querySelectorAll to null; the
// module resolves contentArea at load time and the flow reads real elements
// — the house restoration (the panelKeyboardShortcuts spec carries it).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);

// The window globals the module resolves bare at call time (the browser gets
// them from utilities.js / icons.js / store.js / i18n.js / router.js). The
// stubs are predictable so the assertions pin the wiring, not just "it ran".
const registered = {};
window.registerAction = jest.fn((name, fn) => {
	registered[name] = fn;
});
window.escapeHtml = (s) =>
	String(s ?? "").replace(
		/[&<>"']/g,
		(c) =>
			({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[
				c
			],
	);
window.icon = (name, size) => `<svg data-icon="${name}" data-size="${size}"></svg>`;
window.showToast = jest.fn();
window.showLoading = jest.fn();
window.hideLoading = jest.fn();
// setup.js mocks global.store without createCollection — the wizard's one
// store call.
global.store.createCollection = jest.fn(async () => ({ success: true }));
// global.router (setup.js) carries navigate; global.i18n carries t.

// PANELUI-15: the wizard's chrome reads the catalog — the mock resolves keys
// through the real en catalog (with interpolation) so the flow asserts
// user-visible text, the way the lockout spec seeds a real I18n
// (PANELUI-14). The dialog contract's seam: the component resolves the trap
// bare at call time (the browser gets it from dialogs.js via window).
const enCatalog = JSON.parse(
	fs.readFileSync(
		path.join(__dirname, "..", "panel", "translations", "en.json"),
		"utf8",
	),
);
global.i18n.t = jest.fn((key, params = {}) =>
	String(enCatalog[key] ?? key).replace(
		/\{(\w+)\}/g,
		(_, name) => params[name] ?? `{${name}}`,
	),
);
window.trapDialogFocus = jest.fn(() => trapRelease);
const trapRelease = jest.fn();

// The content-area must exist BEFORE the module loads — the IIFE resolves
// it at load time (the collectionActions.js pattern).
const contentArea = document.createElement("div");
contentArea.id = "content-area";
document.body.appendChild(contentArea);

beforeAll(() => {
	require(path.join(PANEL_JS, "components", "collectionWizard.js"));
});

beforeEach(() => {
	// The idempotence guards see stale children — clear the container.
	contentArea.innerHTML = "";
	jest.clearAllMocks();
	global.store.createCollection = jest.fn(async () => ({ success: true }));
});

describe("the seam — registrations, the region gone, the wiring", () => {
	test("the module registers exactly the seven wizard actions", () => {
		expect(Object.keys(registered).sort()).toEqual([
			"closeCollectionWizard",
			"showCreateCollectionModal",
			"wizardAddField",
			"wizardBack",
			"wizardColNameChanged",
			"wizardNext",
			"wizardRemoveField",
		]);
	});

	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("collectionWizardState");
		// The registration is gone (the tombstone's prose may name it).
		expect(appSource).not.toContain('registerAction("wizardColNameChanged"');
		expect(appSource).not.toContain("function renderWizardStep1");
		expect(appSource).not.toContain("createCollectionFromWizard");
		// The tombstone names the module.
		expect(appSource).toContain("panel/js/components/collectionWizard.js");
		// The component carries the code.
		expect(moduleSource).toContain("let collectionWizardState = {");
		expect(moduleSource).toContain("async function createCollectionFromWizard()");
	});

	test("the tail cluster keeps its other registrations", () => {
		// Only wizardColNameChanged moved out — the neighbours stay.
		expect(appSource).toContain('registerAction("fileCheckboxChanged"');
		expect(appSource).toContain('registerAction("entryCheckboxChanged"');
		expect(appSource).toContain('registerAction("selectAllEntriesChanged"');
		expect(appSource).toContain('registerAction("openFilePickerDir"');
	});

	test("the component glob loads the module (no explicit script row)", () => {
		// Components load after app.js via the glob — registerAction resolves
		// at module load time (the collectionActions.js load contract).
		expect(indexPhp).toContain("glob(__DIR__ . '/js/components/*.js')");
		expect(fs.existsSync(path.join(PANEL_JS, "components", "collectionWizard.js"))).toBe(
			true,
		);
	});
});

describe("the modal flow — evaluated against a real DOM", () => {
	test("showCreateCollectionModal opens the wizard at step 1", () => {
		registered.showCreateCollectionModal();
		const modal = document.getElementById("create-collection-modal");
		expect(modal).not.toBeNull();
		expect(contentArea.innerHTML).toContain("Create New Collection");
		const nameInput = document.getElementById("wizard-col-name");
		expect(nameInput).not.toBeNull();
		expect(nameInput.getAttribute("data-action-input")).toBe(
			"wizardColNameChanged",
		);
		// Step 1 is the active indicator.
		expect(
			contentArea.innerHTML,
		).toContain('<div class="wizard-step-indicator active" data-step="1">');
	});

	test("Next on an empty name blocks with the error toast", () => {
		registered.showCreateCollectionModal();
		registered.wizardNext();
		expect(window.showToast).toHaveBeenCalledWith(
			enCatalog["toast.collection_name_required"],
			"error",
		);
		// Still step 1 — the name input is still there.
		expect(document.getElementById("wizard-col-name")).not.toBeNull();
		expect(document.getElementById("wizard-col-template")).toBeNull();
	});

	test("the full walk: name normalizes, steps advance, the review shows it", () => {
		registered.showCreateCollectionModal();
		document.getElementById("wizard-col-name").value = "My Collection";
		document.getElementById("wizard-col-title").value = "My  Collection ";
		registered.wizardNext(); // 1 -> 2 (name normalizes, title trims)
		expect(document.getElementById("wizard-col-template")).not.toBeNull();
		document.getElementById("wizard-col-template").value = "news";
		registered.wizardNext(); // 2 -> 3
		expect(document.getElementById("wizard-col-name")).toBeNull();
		registered.wizardNext(); // 3 -> 4
		const review = contentArea.innerHTML;
		// The heading carries the catalog's ampersand — escapeHtml paints it
		// as &amp; in the innerHTML the assertion reads.
		expect(review).toContain("Step 4: Review &amp; Create");
		expect(review).toContain("<code>my-collection</code>");
		// The title trims at the edges only — the inner double space survives.
		expect(review).toContain("My  Collection");
	});

	test("Back walks a step back", () => {
		registered.showCreateCollectionModal();
		document.getElementById("wizard-col-name").value = "events";
		registered.wizardNext(); // 1 -> 2
		registered.wizardBack(); // 2 -> 1
		expect(document.getElementById("wizard-col-name")).not.toBeNull();
		expect(document.getElementById("wizard-col-template")).toBeNull();
	});

	test("the moved registration normalizes the name in isolation", () => {
		// wizardColNameChanged (moved from app.js's tail cluster, body
		// verbatim) mutates the module-private state. wizardAddField is the
		// observable surface: it re-renders WITHOUT touching state.name —
		// so the step-1 re-render's input value pins the handler's effect.
		registered.showCreateCollectionModal();
		registered.wizardColNameChanged({ value: "  My Collection  " });
		registered.wizardAddField("text");
		const nameInput = document.getElementById("wizard-col-name");
		expect(nameInput.getAttribute("value")).toBe("my-collection");
	});

	test("fields add and remove through the registry", () => {
		registered.showCreateCollectionModal();
		document.getElementById("wizard-col-name").value = "my-collection";
		registered.wizardNext(); // 1 -> 2
		registered.wizardNext(); // 2 -> 3 (the fields step)
		registered.wizardAddField("text");
		registered.wizardAddField("text"); // collision -> text_1
		let html = contentArea.innerHTML;
		expect(html.match(/wizard-field-item/g)).toHaveLength(2);
		expect(html).toContain("text_1");
		registered.wizardRemoveField(0); // removes the first ("text")
		html = contentArea.innerHTML;
		expect(html.match(/wizard-field-item/g)).toHaveLength(1);
		expect(html).toContain("text_1");
	});

	test("close removes the modal, releases the trap and returns focus", () => {
		registered.showCreateCollectionModal();
		// The open armed the trap through the shared seam.
		expect(window.trapDialogFocus).toHaveBeenCalled();
		registered.closeCollectionWizard();
		expect(document.getElementById("create-collection-modal")).toBeNull();
		// The close released it (PANELUI-15).
		expect(trapRelease).toHaveBeenCalled();
	});

	test("step 4's Next creates the collection and navigates", async () => {
		registered.showCreateCollectionModal();
		document.getElementById("wizard-col-name").value = "my-collection";
		registered.wizardNext(); // 1 -> 2
		registered.wizardNext(); // 2 -> 3
		registered.wizardNext(); // 3 -> 4
		registered.wizardNext(); // 4 -> create (fire-and-forget)
		// wizardNext does not await the creation — flush the microtask chain
		// with one macrotask turn before asserting.
		await new Promise((resolve) => setTimeout(resolve, 0));
		expect(global.store.createCollection).toHaveBeenCalledWith({
			name: "my-collection",
			title: "",
			template: "",
			entryTemplate: "",
			fields: "title,date,excerpt,content",
		});
		expect(window.showToast).toHaveBeenCalledWith(
			"Collection created.",
			"success",
		);
		expect(global.router.navigate).toHaveBeenCalledWith("/collections");
		expect(window.hideLoading).toHaveBeenCalled();
		expect(document.getElementById("create-collection-modal")).toBeNull();
	});

	test("a failed creation reports the message and stays closed-safe", async () => {
		global.store.createCollection = jest.fn(async () => ({
			success: false,
			message: "Name taken",
		}));
		registered.showCreateCollectionModal();
		document.getElementById("wizard-col-name").value = "taken";
		registered.wizardNext();
		registered.wizardNext();
		registered.wizardNext();
		registered.wizardNext(); // 4 -> create (fire-and-forget)
		await new Promise((resolve) => setTimeout(resolve, 0));
		expect(window.showToast).toHaveBeenCalledWith("Name taken", "error");
		expect(global.router.navigate).not.toHaveBeenCalled();
		expect(window.hideLoading).toHaveBeenCalled();
	});
});