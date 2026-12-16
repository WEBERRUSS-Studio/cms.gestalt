/**
 * GODFILE-22 stage 3 — Revision History + the File Picker (issue #171).
 *
 * The Revision History region moved verbatim out of the app.js IIFE (419
 * lines): to panel/js/components/revisionHistory.js. The eight registry
 * registrations ride with the region; openFilePickerDir moves with it (the
 * region's own publication); openFilePickerModal becomes a publication (the
 * block-editor ctx's bare entry); the six block-editor aliases reach the
 * module through initRevisionHistory — the cut-1 host-seam idiom.
 *
 * This spec is the cut's net: the seam pins, the init wiring observed
 * through the block-image path (the six aliases' only reader), the revision
 * modals (entry + page, restore paths, the confirm refusals), and the file
 * picker (the modal, the directory validation, the accept-filtered
 * selection).
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const revSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "revisionHistory.js"),
	"utf8",
);
// EDT-10: the diff region moved to its own component — the file-ceiling
// mechanics the row's issue records (the region registers its own actions).
const diffSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "revisionDiff.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

// tests/setup.js mocks the document DOM methods; the modals read real
// elements — the house restoration (the panelFileArea spec carries it).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);

// The window globals the module resolves bare at call time.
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
window.showConfirm = jest.fn(async () => true);
window.fileDisplaySrc = (url) => `/display${url}`;
window.getFileTypeCategory = (ext) => (ext === ".png" ? "image" : "document");
window.getFileIcon = (ext) => `icon${ext}`;
window.fileTypeLabel = (t) => t;
window.acceptAllows = jest.fn(() => true);

// api + store: the revision and file-picker endpoints.
global.api.getRevisionsWithType = jest.fn(async () => ({
	success: true,
	data: {
		revisions: [
			{ version: 3, changedBy: "admin", createdAtFormatted: "today", changeSummary: "s" },
		],
	},
}));
global.api.restorePageRevision = jest.fn(async () => ({ success: true }));

const storeState = {
	filePickerDir: "",
	files: [],
	folders: [],
	fileInputAccept: "",
	fileInputTarget: "",
	blockImageTarget: "",
};
global.store.get = jest.fn((key) => storeState[key]);
global.store.set = jest.fn((key, value) => {
	storeState[key] = value;
});
global.store.loadRevisions = jest.fn(async () => [
	{ version: 2, changedBy: "admin", createdAtFormatted: "yesterday", changeSummary: "fix" },
]);
global.store.restoreRevision = jest.fn(async () => ({ success: true }));
global.store.loadFiles = jest.fn(async () => {
	storeState.files = [
		{ filename: "a.png", extension: ".png", url: "/uploads/a.png", sizeHuman: "1 KiB" },
	];
	storeState.folders = [{ name: "studio" }];
});

// The two API objects the init hands the module (the block-editor state is
// mutable per test).
const blockEditorApi = {
	state: {},
	collectFromDom: jest.fn(),
	renderBlockList: jest.fn(),
	syncBlocks: jest.fn(),
};
const pageEditorApi = {
	schedulePreviewUpdate: jest.fn(),
	scheduleAutosave: jest.fn(),
};

// The content-area must exist BEFORE the module loads — the IIFE resolves
// it at load time (the fileArea.js pattern).
const contentArea = document.createElement("div");
contentArea.id = "content-area";
document.body.appendChild(contentArea);

beforeAll(() => {
	require(path.join(PANEL_JS, "components", "revisionHistory.js"));
	window.initRevisionHistory({ blockEditorApi, pageEditorApi });
});

beforeEach(() => {
	contentArea.innerHTML = "";
	document.body.querySelectorAll("#file-picker-modal").forEach((el) => el.remove());
	for (const key of Object.keys(storeState)) storeState[key] = "";
	storeState.files = [];
	storeState.folders = [];
	jest.clearAllMocks();
	window.showConfirm = jest.fn(async () => true);
	window.acceptAllows = jest.fn(() => true);
	global.store.get = jest.fn((key) => storeState[key]);
	global.store.set = jest.fn((key, value) => {
		storeState[key] = value;
	});
	global.store.loadRevisions = jest.fn(async () => [
		{ version: 2, changedBy: "admin", createdAtFormatted: "yesterday", changeSummary: "fix" },
	]);
	global.store.restoreRevision = jest.fn(async () => ({ success: true }));
	global.store.loadFiles = jest.fn(async () => {
		storeState.files = [
			{ filename: "a.png", extension: ".png", url: "/uploads/a.png", sizeHuman: "1 KiB" },
		];
		storeState.folders = [{ name: "studio" }];
	});
	global.api.getRevisionsWithType = jest.fn(async () => ({
		success: true,
		data: {
			revisions: [
				{ version: 3, changedBy: "admin", createdAtFormatted: "today", changeSummary: "s" },
			],
		},
	}));
	global.api.restorePageRevision = jest.fn(async () => ({ success: true }));
});

describe("the seam — registrations, publications, the region gone", () => {
	test("revisionHistory registers its 8 actions and publishes its 3 names", () => {
		for (const name of [
			"openRevisionHistory",
			"closeRevisionHistory",
			"openPageRevisionHistory",
			"restorePageRevision",
			"restoreRevision",
			"browseFiles",
			"closeFilePicker",
			"selectFileForField",
		]) {
			expect(registered[name]).toBeInstanceOf(Function);
		}
		for (const name of [
			"initRevisionHistory",
			"openFilePickerModal",
			"openFilePickerDir",
		]) {
			expect(typeof window[name]).toBe("function");
		}
		// EDT-10: the ninth registration — showRevisionDiff — moved to the
		// diff component, which registers it plus the page half.
		expect((revSource.match(/registerAction\("/g) || []).length).toBe(8);
		expect((diffSource.match(/registerAction\("/g) || []).length).toBe(2);
		expect(diffSource).toContain('registerAction("showRevisionDiff"');
		expect(diffSource).toContain('registerAction("showPageRevisionDiff"');
	});

	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("function renderFilePickerBody");
		expect(appSource).not.toContain("const openRevisionHistory =");
		expect(appSource).not.toContain("const selectFileForField =");
		// The tombstone names the module and the init seam.
		expect(appSource).toContain("panel/js/components/revisionHistory.js");
		expect(wiringSource).toContain("window.initRevisionHistory({ blockEditorApi, pageEditorApi });");
		// The block-editor ctx keeps its bare entry.
		expect(wiringSource).toContain("openFilePickerModal,");
		expect(indexPhp).toContain("glob(__DIR__ . '/js/components/*.js')");
		// The module carries the code.
		expect(revSource).toContain("async function renderFilePickerBody()");
		expect(revSource).toContain("window.openFilePickerDir =");
	});
});

describe("the init wiring — the six aliases observed through the block path", () => {
	test("selectFileForField's block-image path writes the block through the six aliases", () => {
		// The init captured the state OBJECT at beforeAll — mutate it, do not
		// reassign (the reference the module holds is the one that counts,
		// exactly as in the app: initRoutes assigns after the API populated).
		const blockState = { blocks: [{ id: "blk-1", src: "old.png" }] };
		blockEditorApi.state["editor-a"] = blockState;
		storeState.blockImageTarget = "blk-1";
		registered.selectFileForField("/uploads/new.png", "new.png");
		// The block carries the new src…
		expect(blockState.blocks[0].src).toBe("/uploads/new.png");
		// …and the five calls ran against the module's aliases (the same
		// references app.js assigns in initRoutes()).
		expect(blockEditorApi.collectFromDom).toHaveBeenCalledWith(blockState);
		expect(blockEditorApi.renderBlockList).toHaveBeenCalledWith(
			"editor-a",
			blockState,
		);
		expect(blockEditorApi.syncBlocks).toHaveBeenCalledWith(blockState);
		expect(pageEditorApi.schedulePreviewUpdate).toHaveBeenCalledWith("editor-a");
		expect(pageEditorApi.scheduleAutosave).toHaveBeenCalledWith("editor-a");
		// The target is consumed and the picker closed.
		expect(storeState.blockImageTarget).toBeNull();
		delete blockEditorApi.state["editor-a"];
	});

	test("the field path fills the targeted input and dispatches its input event", () => {
		const input = document.createElement("input");
		input.id = "field-hero";
		input.setAttribute("accept", "image/png");
		document.body.appendChild(input);
		storeState.fileInputTarget = "hero";
		let inputFired = false;
		input.addEventListener("input", () => {
			inputFired = true;
		});
		registered.selectFileForField("/uploads/a.png", "a.png");
		expect(input.value).toBe("/uploads/a.png");
		expect(inputFired).toBe(true);
	});

	test("the field path refuses a file the field's accept rejects", () => {
		window.acceptAllows = jest.fn(() => false);
		const input = document.createElement("input");
		input.id = "field-hero";
		input.setAttribute("accept", "image/png");
		document.body.appendChild(input);
		storeState.fileInputTarget = "hero";
		registered.selectFileForField("/uploads/x.pdf", "x.pdf");
		expect(input.value).toBe("");
		expect(window.acceptAllows).toHaveBeenCalledWith("image/png", "x.pdf");
		expect(window.showToast).toHaveBeenCalledWith(
			expect.stringContaining("file.picker_reject"),
			"error",
			3000,
		);
	});
});

describe("the revision modals", () => {
	test("openRevisionHistory renders the timeline; close removes it", async () => {
		await registered.openRevisionHistory("news", "e1");
		const modal = document.getElementById("revision-history-modal");
		expect(modal).not.toBeNull();
		expect(modal.innerHTML).toContain("revision-item");
		expect(modal.innerHTML).toContain('data-action="restoreRevision"');
		registered.closeRevisionHistory();
		expect(document.getElementById("revision-history-modal")).toBeNull();
	});

	test("an empty history renders the empty state, a failed load toasts", async () => {
		global.store.loadRevisions = jest.fn(async () => []);
		await registered.openRevisionHistory("news", "e1");
		expect(document.getElementById("revision-history-modal").innerHTML).toContain(
			"No revisions yet",
		);
		registered.closeRevisionHistory();
		global.store.loadRevisions = jest.fn(async () => {
			throw new Error("boom");
		});
		await registered.openRevisionHistory("news", "e1");
		expect(document.getElementById("revision-history-modal")).toBeNull();
		expect(window.showToast).toHaveBeenCalledWith(
			"toast.failed_load_revisions",
			"error",
		);
	});

	test("openPageRevisionHistory reads the page endpoint", async () => {
		await registered.openPageRevisionHistory("about");
		expect(global.api.getRevisionsWithType).toHaveBeenCalledWith("", "about", "page");
		expect(
			document.getElementById("revision-history-modal").innerHTML,
		).toContain("about");
	});

	test("restoreRevision: the confirm refusal aborts; success restores and navigates", async () => {
		window.showConfirm = jest.fn(async () => false);
		await registered.restoreRevision("news", "e1", 2);
		expect(global.store.restoreRevision).not.toHaveBeenCalled();
		window.showConfirm = jest.fn(async () => true);
		await registered.restoreRevision("news", "e1", 2);
		expect(global.store.restoreRevision).toHaveBeenCalledWith("news", "e1", 2);
		expect(global.router.navigate).toHaveBeenCalledWith(
			"/collections/news/entries/e1",
		);
	});

	test("restorePageRevision: success closes the modal and navigates to the page", async () => {
		await registered.openPageRevisionHistory("about");
		await registered.restorePageRevision("about", 3);
		expect(global.api.restorePageRevision).toHaveBeenCalledWith("about", 3);
		expect(document.getElementById("revision-history-modal")).toBeNull();
		expect(global.router.navigate).toHaveBeenCalledWith("/pages/about");
	});
});

describe("the file picker", () => {
	test("browseFiles targets the field, reads its accept, opens the modal", async () => {
		const input = document.createElement("input");
		input.id = "field-hero";
		input.setAttribute("accept", "image/png");
		document.body.appendChild(input);
		registered.browseFiles("hero");
		// browseFiles fires openFilePickerModal without awaiting it — the
		// macrotask flush lets its render land (the cut-2 lesson).
		await new Promise((resolve) => setTimeout(resolve, 0));
		expect(storeState.fileInputTarget).toBe("hero");
		expect(storeState.fileInputAccept).toBe("image/png");
		expect(document.getElementById("file-picker-modal")).not.toBeNull();
		expect(contentArea.innerHTML).toContain("a.png");
		expect(contentArea.innerHTML).toContain("studio");
	});

	test("openFilePickerDir validates the shape and re-renders the body", async () => {
		await window.openFilePickerModal();
		// The invalid shape is refused before any store write.
		await window.openFilePickerDir("../evil");
		expect(storeState.filePickerDir).toBe("");
		await window.openFilePickerDir("studio");
		expect(storeState.filePickerDir).toBe("studio");
		expect(
			document.getElementById("file-picker-body").innerHTML,
		).toContain("file-picker-path");
	});

	test("closeFilePicker removes the modal", async () => {
		await window.openFilePickerModal();
		expect(document.getElementById("file-picker-modal")).not.toBeNull();
		registered.closeFilePicker();
		expect(document.getElementById("file-picker-modal")).toBeNull();
	});
});
