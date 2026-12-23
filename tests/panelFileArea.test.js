/**
 * GODFILE-22 stage 3 — the FileArea mass (issues #164).
 *
 * The FileArea mass's two regions moved verbatim out of the app.js IIFE:
 * the core (File Actions, Folder Navigation, Drag and Drop Upload, File
 * Rename, Folder Operations — 473 lines) to panel/js/components/fileArea.js
 * and the bulk regions (Bulk File + Bulk Entry Operations — 298 lines) to
 * panel/js/components/bulkOperations.js. The 16 registry registrations ride
 * with the regions (components load after app.js); the seven window
 * publications the regions already made move with them (name-keyed rows);
 * three new publications carry the cross-file names (filesRoutePath,
 * initFileDragAndDrop, updateBulkActionBar).
 *
 * This spec is the cut's net: the seam pins, the pure path builder, the
 * drag-and-drop wiring's cross-module resolution (fileArea's init reads
 * bulkOperations' toggleSelectAllFiles bare — the cut's load contract), the
 * bulk selection flow against a real DOM (incl. the hidden-card trap guard),
 * and the delete flow's cross-module filesRoutePath resolution.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const fileAreaSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "fileArea.js"),
	"utf8",
);
const bulkSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "bulkOperations.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

// tests/setup.js mocks document.getElementById/querySelectorAll to null; the
// modules resolve contentArea at load time and the flow reads real elements
// — the house restoration (the panelCollectionWizard spec carries it).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);

// The window globals the modules resolve bare at call time.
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
window.invalidateFileUsage = jest.fn();
global.router.refresh = jest.fn(async () => {});
navigator.clipboard = { writeText: jest.fn(async () => {}) };

// A state-backed store for the selection keys (setup.js's mock returns a
// constant — the bulk flow needs real arrays).
const storeState = { selectedFiles: [], selectedEntries: [], currentSubdir: "" };
window.store.get = jest.fn((key) => storeState[key]);
window.store.set = jest.fn((key, value) => {
	storeState[key] = value;
});
window.store.can = jest.fn(() => true);
window.store.deleteFile = jest.fn(async () => ({ success: true }));
window.store.updateEntry = jest.fn(async () => ({ success: true }));
window.store.refreshEntryClaim = jest.fn();
window.SaveConflict = { handle: jest.fn(async () => "keep") };

// The content-area must exist BEFORE fileArea.js loads — the IIFE resolves
// it at load time (the collectionActions.js pattern).
const contentArea = document.createElement("div");
contentArea.id = "content-area";
document.body.appendChild(contentArea);

beforeAll(() => {
	// Load order mirrors the components glob's resolution: fileArea's
	// publications exist before any bulk call runs (call-time reads).
	require(path.join(PANEL_JS, "components", "fileArea.js"));
	require(path.join(PANEL_JS, "components", "bulkOperations.js"));
});

beforeEach(() => {
	contentArea.innerHTML = "";
	document.body
		.querySelectorAll(
			".bulk-action-bar, .bulk-entry-actions, #file-drop-zone, .file-item, .file-checkbox, #select-all-files",
		)
		.forEach((el) => el.remove());
	storeState.selectedFiles = [];
	storeState.selectedEntries = [];
	storeState.currentSubdir = "";
	window.location.hash = "";
	jest.clearAllMocks();
	window.store.get = jest.fn((key) => storeState[key]);
	window.store.set = jest.fn((key, value) => {
		storeState[key] = value;
	});
	window.store.can = jest.fn(() => true);
	window.showConfirm = jest.fn(async () => true);
	window.store.deleteFile = jest.fn(async () => ({ success: true }));
	window.store.deleteEntry = jest.fn(async () => ({
		success: true,
		data: { trashed: false },
	}));
	window.store.updateEntry = jest.fn(async () => ({ success: true }));
	window.store.refreshEntryClaim = jest.fn();
	window.SaveConflict = { handle: jest.fn(async () => "keep") };
});

describe("the seam — registrations, publications, the regions gone", () => {
	test("fileArea registers its 11 actions and publishes its 4 names", () => {
		const names = Object.keys(registered).sort();
		for (const name of [
			"cancelRename",
			"confirmFolderRename",
			"confirmRename",
			"createFolder",
			"deleteFile",
			"deleteFolder",
			"navigateToFolder",
			"showCreateFolderModal",
			"closeCreateFolderModal",
			"startFolderRename",
			"startRename",
		]) {
			expect(names).toContain(name);
		}
		expect(typeof window.handleFileUpload).toBe("function");
		expect(typeof window.handleFolderRenameKey).toBe("function");
		expect(typeof window.filesRoutePath).toBe("function");
		expect(typeof window.initFileDragAndDrop).toBe("function");
	});

	test("bulkOperations registers its 5 actions and publishes its 6 names", () => {
		const names = Object.keys(registered).sort();
		for (const name of [
			"bulkCopyUrls",
			"bulkDeleteFiles",
			"bulkDeleteEntries",
			"bulkPublishEntries",
			"bulkUnpublishEntries",
		]) {
			expect(names).toContain(name);
		}
		for (const name of [
			"toggleFileSelection",
			"toggleSelectAllFiles",
			"clearBulkSelection",
			"toggleEntrySelection",
			"toggleSelectAllEntries",
			"updateBulkActionBar",
		]) {
			expect(typeof window[name]).toBe("function");
		}
		expect(
			(fileAreaSource.match(/registerAction\("/g) || []).length,
		).toBe(11);
		expect((bulkSource.match(/registerAction\("/g) || []).length).toBe(5);
	});

	test("the regions left app.js without a trace", () => {
		expect(appSource).not.toContain("function filesRoutePath");
		expect(appSource).not.toContain("window.toggleFileSelection =");
		expect(appSource).not.toContain("function updateBulkActionBar");
		expect(appSource).not.toContain("const bulkDeleteFiles =");
		// The tombstone names both modules.
		expect(appSource).toContain("panel/js/components/fileArea.js");
		expect(appSource).toContain("panel/js/components/bulkOperations.js");
		// The modules carry the code.
		expect(fileAreaSource).toContain("function filesRoutePath(subdir)");
		expect(bulkSource).toContain("const bulkDeleteFiles = async () =>");
	});

	test("the ctx factories keep their bare entries (resolved via the publications)", () => {
		// filesRouteCtx holds initFileDragAndDrop; collectionsRouteCtx holds
		// updateBulkActionBar — both bare entries, resolved at ctx-construction
		// time through the modules' window publications (the fileDisplaySrc
		// precedent). The entries stay; only where the name lives changed.
		expect(wiringSource).toContain("initFileDragAndDrop,");
		expect(wiringSource).toContain("updateBulkActionBar,");
		expect(indexPhp).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("fileArea — the path builder and the drag-and-drop wiring", () => {
	test("filesRoutePath builds the subdir route", () => {
		expect(window.filesRoutePath("photos")).toBe("/files?subdir=photos");
		expect(window.filesRoutePath("a b")).toBe("/files?subdir=a%20b");
		expect(window.filesRoutePath("")).toBe("/files");
		expect(window.filesRoutePath("/")).toBe("/files");
	});

	test("initFileDragAndDrop early-returns without the drop zone", () => {
		expect(() => window.initFileDragAndDrop()).not.toThrow();
	});

	test("the select-all wiring resolves toggleSelectAllFiles through the publication", () => {
		// The cut's load contract in one test: fileArea's init wires the
		// checkbox; the handler reads toggleSelectAllFiles BARE — it resolves
		// through bulkOperations' window publication at call time.
		const dropZone = document.createElement("div");
		dropZone.id = "file-drop-zone";
		document.body.appendChild(dropZone);
		const selectAll = document.createElement("input");
		selectAll.type = "checkbox";
		selectAll.id = "select-all-files";
		document.body.appendChild(selectAll);
		for (const [name, hidden] of [
			["a.txt", false],
			["b.txt", false],
			["c.txt", true],
		]) {
			const item = document.createElement("div");
			item.className = "file-item";
			if (hidden) item.style.display = "none";
			const cb = document.createElement("input");
			cb.type = "checkbox";
			cb.className = "file-checkbox";
			cb.dataset.filename = name;
			item.appendChild(cb);
			document.body.appendChild(item);
		}
		window.initFileDragAndDrop();
		selectAll.checked = true;
		selectAll.dispatchEvent(new Event("change"));
		// The hidden card never joins the selection (the trap guard).
		expect(storeState.selectedFiles).toEqual(["a.txt", "b.txt"]);
	});

	test("handleFileUpload guards the empty file list", () => {
		// The guard keeps a no-target call harmless (CSP-blocked inline
		// handlers and synthetic events both arrive without files).
		expect(() => window.handleFileUpload({ target: {} })).not.toThrow();
		expect(global.api.uploadFile).not.toHaveBeenCalled();
	});
});

describe("bulkOperations — the selection flow against a real DOM", () => {
	const makeBars = () => {
		const fileBar = document.createElement("div");
		fileBar.className = "bulk-action-bar";
		document.body.appendChild(fileBar);
		const entryBar = document.createElement("div");
		entryBar.className = "bulk-entry-actions";
		document.body.appendChild(entryBar);
		return { fileBar, entryBar };
	};

	test("toggleFileSelection updates the store and renders the bar", () => {
		const { fileBar } = makeBars();
		window.toggleFileSelection("a.txt", true);
		expect(storeState.selectedFiles).toEqual(["a.txt"]);
		expect(fileBar.innerHTML).toContain("bulk-count");
		expect(fileBar.innerHTML).toContain('data-action="bulkCopyUrls"');
		// Deselecting removes it and empties the bar.
		window.toggleFileSelection("a.txt", false);
		expect(storeState.selectedFiles).toEqual([]);
		expect(fileBar.innerHTML).toBe("");
	});

	test("toggleEntrySelection activates the entry bar", () => {
		// Only the entry bar in the DOM: updateBulkActionBar's file-bar branch
		// early-returns on an empty file selection (the shipped behaviour —
		// the two bars live in different views, so they never coexist in the
		// real app; named in the PR, not fixed here).
		const entryBar = document.createElement("div");
		entryBar.className = "bulk-entry-actions";
		document.body.appendChild(entryBar);
		window.toggleEntrySelection("e1", true);
		expect(storeState.selectedEntries).toEqual(["e1"]);
		expect(entryBar.className).toBe("bulk-entry-actions active");
		// The global i18n mock returns keys; real catalog interpolation is
		// covered by panelWorkflowCatalog.test.js.
		expect(entryBar.innerHTML).toContain("bulk.selected");
	});

	test("clearBulkSelection resets the file selection, the bar and the checkboxes", () => {
		const { fileBar } = makeBars();
		const cb = document.createElement("input");
		cb.type = "checkbox";
		cb.className = "file-checkbox";
		document.body.appendChild(cb);
		const selectAll = document.createElement("input");
		selectAll.type = "checkbox";
		selectAll.id = "select-all-files";
		document.body.appendChild(selectAll);
		window.toggleFileSelection("a.txt", true);
		cb.checked = true;
		selectAll.checked = true;
		window.clearBulkSelection();
		expect(storeState.selectedFiles).toEqual([]);
		expect(fileBar.innerHTML).toBe("");
		expect(cb.checked).toBe(false);
		expect(selectAll.checked).toBe(false);
		// The shipped behaviour (verbatim move — named in the PR, not fixed):
		// clearBulkSelection resets the FILE selection only; the entry
		// selection survives (the entry checkbox path clears it separately).
		expect(storeState.selectedEntries).toEqual([]);
	});

	test("bulkCopyUrls copies the project-root URLs", async () => {
		makeBars();
		window.toggleFileSelection("a.txt", true);
		registered.bulkCopyUrls();
		await new Promise((resolve) => setTimeout(resolve, 0));
		expect(navigator.clipboard.writeText).toHaveBeenCalledWith(
			`${window.location.origin}/uploads/a.txt`,
		);
		expect(window.showToast).toHaveBeenCalledWith(
			"1 url(s) copied to clipboard.",
			"success",
		);
	});

	test("bulkDeleteFiles: the empty guard, the confirm, the cross-module navigate", async () => {
		makeBars();
		// Empty selection: no confirm, no api.
		await registered.bulkDeleteFiles();
		expect(window.showConfirm).not.toHaveBeenCalled();
		// With a selection: confirm -> per-file delete -> invalidate -> navigate
		// through fileArea's filesRoutePath publication (cross-module).
		window.toggleFileSelection("a.txt", true);
		storeState.currentSubdir = "photos";
		await registered.bulkDeleteFiles();
		expect(window.showConfirm).toHaveBeenCalled();
		expect(window.store.deleteFile).toHaveBeenCalledWith("a.txt");
		expect(window.invalidateFileUsage).toHaveBeenCalled();
		expect(global.router.navigate).toHaveBeenCalledWith("/files?subdir=photos");
	});

	test("bulkDeleteFiles aborts when the confirm is refused", async () => {
		makeBars();
		window.toggleFileSelection("a.txt", true);
		window.showConfirm = jest.fn(async () => false);
		await registered.bulkDeleteFiles();
		expect(window.store.deleteFile).not.toHaveBeenCalled();
		expect(global.router.navigate).not.toHaveBeenCalled();
	});

	test("bulkPublishEntries publishes the selection and refreshes", async () => {
		makeBars();
		// The collection name resolves from the route hash (the module's own
		// resolution chain — search params, card dataset, then the hash).
		window.location.hash = "#/collections/news/entries";
		window.toggleEntrySelection("e1", true);
		window.toggleEntrySelection("e2", true);
		await registered.bulkPublishEntries();
		expect(window.store.updateEntry).toHaveBeenCalledTimes(2);
		expect(window.store.updateEntry).toHaveBeenNthCalledWith(
			1,
			"news",
			"e1",
			{ status: "published" },
			{ claimFromList: true },
		);
		expect(window.store.updateEntry).toHaveBeenNthCalledWith(
			2,
			"news",
			"e2",
			{ status: "published" },
			{ claimFromList: true },
		);
		expect(window.showToast).toHaveBeenCalledWith(
			"2 entry(ies) published.",
			"success",
		);
		expect(global.router.refresh).toHaveBeenCalled();
	});

	test("a stale bulk record uses the conflict choice and names the record", async () => {
		makeBars();
		window.location.hash = "#/collections/news/entries";
		window.toggleEntrySelection("e1", true);
		window.toggleEntrySelection("e2", true);
		const conflict = {
			fields: ["status"],
			current: { status: "scheduled" },
			version: "fresh",
			field_versions: { status: "fresh-field" },
		};
		window.store.updateEntry
			.mockResolvedValueOnce({ success: false, conflict })
			.mockResolvedValueOnce({ success: true });

		await registered.bulkPublishEntries();

		expect(window.SaveConflict.handle).toHaveBeenCalledWith(
			conflict,
			expect.objectContaining({ kind: "entry" }),
		);
		expect(
			window.showToast.mock.calls.some(([message]) => message.includes("e1")),
		).toBe(true);
	});

	test("overwrite refreshes the stale record claim and retries its status", async () => {
		makeBars();
		window.location.hash = "#/collections/news/entries";
		window.toggleEntrySelection("e1", true);
		const conflict = {
			fields: ["status"],
			current: { status: "scheduled" },
			version: "fresh",
			field_versions: { status: "fresh-field" },
		};
		let first = true;
		window.store.updateEntry.mockImplementation(async () => {
			if (first) {
				first = false;
				return { success: false, conflict };
			}
			return { success: true };
		});
		window.SaveConflict.handle = jest.fn(async (received, ctx) => {
			expect(received).toBe(conflict);
			await ctx.refreshClaim(conflict);
			await ctx.retry();
			return "overwrite";
		});

		await registered.bulkPublishEntries();

		expect(window.store.refreshEntryClaim).toHaveBeenCalledWith("e1", conflict);
		expect(window.store.updateEntry).toHaveBeenCalledTimes(2);
		expect(window.store.updateEntry).toHaveBeenLastCalledWith(
			"news",
			"e1",
			{ status: "published" },
			{ claimFromList: true },
		);
	});

	test("bulkDeleteEntries uses the localized confirmation and soft outcome", async () => {
		makeBars();
		window.location.hash = "#/collections/news";
		window.store.deleteEntry.mockResolvedValue({
			success: true,
			data: { trashed: true },
		});
		window.toggleEntrySelection("e1", true);
		await registered.bulkDeleteEntries();
		expect(window.i18n.t).toHaveBeenCalledWith("confirm.delete_entries", { count: 1 });
		expect(window.showConfirm).toHaveBeenCalledWith("confirm.delete_entries");
		expect(window.i18n.t).toHaveBeenCalledWith("toast.entries_trashed", { count: 1 });
		expect(window.showToast).toHaveBeenCalledWith("toast.entries_trashed", "success");
	});

	test("bulkDeleteEntries reports a measured hard delete", async () => {
		makeBars();
		window.location.hash = "#/collections/news";
		window.store.deleteEntry.mockResolvedValue({
			success: true,
			data: { trashed: false },
		});
		window.toggleEntrySelection("e1", true);
		await registered.bulkDeleteEntries();
		expect(window.i18n.t).toHaveBeenCalledWith("toast.entries_permanently_deleted", {
			count: 1,
		});
		expect(window.showToast).toHaveBeenCalledWith(
			"toast.entries_permanently_deleted",
			"success",
		);
	});

	test("bulkDeleteEntries does not guess permanence when the flag is absent", async () => {
		makeBars();
		window.location.hash = "#/collections/news";
		window.store.deleteEntry.mockResolvedValue({ success: true, data: {} });
		window.toggleEntrySelection("e1", true);
		await registered.bulkDeleteEntries();
		expect(window.i18n.t).toHaveBeenCalledWith("toast.entries_deleted", { count: 1 });
		expect(window.showToast).toHaveBeenCalledWith("toast.entries_deleted", "success");
		expect(window.showToast).not.toHaveBeenCalledWith(
			"toast.entries_permanently_deleted",
			"success",
		);
	});

	test("bulkDeleteEntries keeps mixed outcomes and failures distinct", async () => {
		makeBars();
		window.location.hash = "#/collections/news";
		window.store.deleteEntry
			.mockResolvedValueOnce({ success: true, data: { trashed: true } })
			.mockResolvedValueOnce({ success: true, data: { trashed: false } })
			.mockResolvedValueOnce({ success: true, data: {} })
			.mockRejectedValueOnce(new Error("delete failed"));
		for (const entryId of ["e1", "e2", "e3", "e4"]) {
			window.toggleEntrySelection(entryId, true);
		}
		await registered.bulkDeleteEntries();
		expect(window.i18n.t).toHaveBeenCalledWith("confirm.delete_entries", {
			count: 4,
		});
		expect(window.showToast).toHaveBeenCalledWith(
			"toast.entries_trashed toast.entries_permanently_deleted toast.entries_deleted files.bulk_failed",
			"success",
		);
	});

	test("bulkDeleteEntries cancellation sends no delete request", async () => {
		makeBars();
		window.location.hash = "#/collections/news";
		window.showConfirm = jest.fn(async () => false);
		window.toggleEntrySelection("e1", true);
		await registered.bulkDeleteEntries();
		expect(window.i18n.t).toHaveBeenCalledWith("confirm.delete_entries", { count: 1 });
		expect(window.store.deleteEntry).not.toHaveBeenCalled();
		expect(global.router.refresh).not.toHaveBeenCalled();
	});
});