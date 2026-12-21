/**
 * GODFILE-22 stage 3 — the File usage section (issue #167).
 *
 * The File usage region moved verbatim out of the app.js IIFE (197 lines):
 * badges, the orphan filter, "used by" — to panel/js/components/fileUsage.js.
 * The four registry registrations ride with the region; the
 * invalidateFileUsage publication moves with it (fileArea.js /
 * bulkOperations.js read it at call time); applyFileFilters and
 * decorateFileUsage become publications — the /files route ctx holds them
 * as bare entries, resolved at ctx-construction time.
 *
 * This spec is the cut's net: the seam pins, the filter pass against a real
 * DOM (the AND-composition of search and the orphan filter — the review
 * finding the section was written for), the cached index's TTL and its
 * invalidation, the usage modal's path routing, and the three trash actions.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const fileUsageSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "fileUsage.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

// tests/setup.js mocks the document DOM methods; the filter pass reads real
// elements and the module registers a document-level listener at load time —
// the house restoration (the panelFileArea spec carries it).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.addEventListener = (event, cb, opts) =>
	proto.addEventListener.call(document, event, cb, opts);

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
window.showConfirm = jest.fn(async () => true);
window.showToast = jest.fn();
window.wireEscClose = jest.fn();

// api: the usage index and the per-file detail are two endpoints.
global.api.path = (p) => p;
global.api.get = jest.fn(async (url) => {
	if (url.includes("usage-index")) {
		return { success: true, counts: { "a.txt": 3, "b.txt": 0 } };
	}
	if (url.includes("usage.php")) {
		return {
			success: true,
			usages: [
				{ path: "collections/news/hello.md", title: "Hello" },
				{ path: "collections/news/post.de.md" },
				{ path: "pages/about.md" },
				{ path: "uploads/loose.txt" },
			],
		};
	}
	return { success: false };
});

// The store: the trash actions need their three methods + set.
global.store.restoreTrash = jest.fn(async () => ({ success: true }));
global.store.deleteTrash = jest.fn(async () => ({ success: true }));
global.store.loadTrash = jest.fn(async () => [
	{ collectionName: "news", slug: "old-1" },
	{ collectionName: "news", slug: "old-2" },
	{ collectionName: "", slug: "page-x" },
]);
global.store.set = jest.fn();

// The module registers its #orphans-only listener at LOAD time — it must
// exist in the real document before require, and the fixture elements it
// queries must exist per test.
beforeAll(() => {
	require(path.join(PANEL_JS, "components", "fileUsage.js"));
});

beforeEach(() => {
	document.body.innerHTML = "";
	jest.clearAllMocks();
	// The module's usage-index cache lives in the IIFE closure (require is
	// cached) — reset it so every test starts from an empty index.
	window.invalidateFileUsage();
	window.showConfirm = jest.fn(async () => true);
	global.api.get = jest.fn(async (url) => {
		if (url.includes("usage-index")) {
			return { success: true, counts: { "a.txt": 3, "b.txt": 0 } };
		}
		if (url.includes("usage.php")) {
			return {
				success: true,
				usages: [
					{ path: "collections/news/hello.md", title: "Hello" },
					{ path: "collections/news/post.de.md" },
					{ path: "pages/about.md" },
					{ path: "uploads/loose.txt" },
				],
			};
		}
		return { success: false };
	});
	global.store.restoreTrash = jest.fn(async () => ({ success: true }));
	global.store.deleteTrash = jest.fn(async () => ({ success: true }));
	global.store.loadTrash = jest.fn(async () => [
		{ collectionName: "news", slug: "old-1" },
		{ collectionName: "news", slug: "old-2" },
		{ collectionName: "", slug: "page-x" },
	]);
	global.store.set = jest.fn();
	global.store.get = jest.fn(() => null);
});

/** A grid fixture: file items with usage badges + the filter controls. */
function makeGrid() {
	const input = document.createElement("input");
	input.id = "file-search-input";
	document.body.appendChild(input);
	const orphans = document.createElement("input");
	orphans.type = "checkbox";
	orphans.id = "orphans-only";
	document.body.appendChild(orphans);
	const empty = document.createElement("p");
	empty.id = "files-filter-empty";
	empty.hidden = true;
	document.body.appendChild(empty);
	const count = document.createElement("span");
	count.id = "orphans-count";
	document.body.appendChild(count);
	for (const [name, orphan] of [
		["a.txt", false],
		["b.txt", true],
		["c.txt", false],
	]) {
		const item = document.createElement("div");
		item.className = "file-item";
		item.dataset.filename = name;
		const badge = document.createElement("span");
		badge.dataset.usageBadge = name;
		if (orphan) badge.classList.add("is-orphan");
		item.appendChild(badge);
		document.body.appendChild(item);
	}
	return { input, orphans, empty, count };
}

describe("the seam — registrations, publications, the region gone", () => {
	test("fileUsage registers its 4 actions and publishes its 3 names", () => {
		for (const name of [
			"showFileUsage",
			"restoreTrashItem",
			"deleteTrashItem",
			"emptyTrashAll",
		]) {
			expect(registered[name]).toBeInstanceOf(Function);
		}
		for (const name of [
			"invalidateFileUsage",
			"applyFileFilters",
			"decorateFileUsage",
		]) {
			expect(typeof window[name]).toBe("function");
		}
		expect(
			(fileUsageSource.match(/registerAction\("/g) || []).length,
		).toBe(4);
	});

	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("function applyFileFilters");
		expect(appSource).not.toContain("function decorateFileUsage");
		expect(appSource).not.toContain("function fetchUsageIndex");
		expect(appSource).not.toContain("const emptyTrashAll =");
		// The tombstone names the module.
		expect(wiringSource).toContain("panel/js/components/fileUsage.js");
		// The module carries the code.
		expect(fileUsageSource).toContain("function applyFileFilters()");
		expect(fileUsageSource).toContain("window.invalidateFileUsage =");
	});

	test("the ctx factories keep their bare entries (resolved via the publications)", () => {
		expect(wiringSource).toContain("applyFileFilters,");
		expect(wiringSource).toContain("decorateFileUsage,");
		expect(indexPhp).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("applyFileFilters — the filter pass against a real DOM", () => {
	test("search text filters by filename (case-insensitive, trimmed)", () => {
		const { input } = makeGrid();
		input.value = "  A.TXT ";
		window.applyFileFilters();
		const visible = [...document.querySelectorAll(".file-item")].filter(
			(el) => el.style.display !== "none",
		);
		expect(visible.map((el) => el.dataset.filename)).toEqual(["a.txt"]);
		expect(document.getElementById("files-filter-empty").hidden).toBe(true);
	});

	test("the orphan filter COMPOSES with the search, not overwrites it", () => {
		const { input, orphans } = makeGrid();
		orphans.checked = true;
		window.applyFileFilters();
		// Only b.txt is an orphan — the search still applies.
		let visible = [...document.querySelectorAll(".file-item")].filter(
			(el) => el.style.display !== "none",
		);
		expect(visible.map((el) => el.dataset.filename)).toEqual(["b.txt"]);
		// Search for something non-orphan: AND means nothing shows.
		input.value = "a.txt";
		window.applyFileFilters();
		visible = [...document.querySelectorAll(".file-item")].filter(
			(el) => el.style.display !== "none",
		);
		expect(visible).toEqual([]);
		expect(document.getElementById("files-filter-empty").hidden).toBe(false);
	});

	test("the empty state appears only when the grid is empty, not when it has no items", () => {
		makeGrid();
		window.applyFileFilters();
		expect(document.getElementById("files-filter-empty").hidden).toBe(true);
		document
			.querySelectorAll(".file-item")
			.forEach((el) => el.remove());
		window.applyFileFilters();
		// items.length === 0 — no empty row for an absent grid.
		expect(document.getElementById("files-filter-empty").hidden).toBe(true);
	});

	test("the #orphans-only change listener re-filters the grid", () => {
		const { orphans } = makeGrid();
		orphans.checked = true;
		orphans.dispatchEvent(new Event("change", { bubbles: true }));
		const visible = [...document.querySelectorAll(".file-item")].filter(
			(el) => el.style.display !== "none",
		);
		expect(visible.map((el) => el.dataset.filename)).toEqual(["b.txt"]);
	});
});

describe("decorateFileUsage — the cached index and the badges", () => {
	test("without an index the usage toolbar is removed, not silently broken", async () => {
		makeGrid();
		const toolbar = document.createElement("div");
		toolbar.className = "usage-toolbar";
		document.body.appendChild(toolbar);
		global.api.get = jest.fn(async () => ({ success: false }));
		await window.decorateFileUsage();
		expect(document.querySelector(".usage-toolbar")).toBeNull();
	});

	test("badges carry the count or the orphan badge; the orphan count renders", async () => {
		makeGrid();
		await window.decorateFileUsage();
		const badges = [...document.querySelectorAll("[data-usage-badge]")];
		expect(badges[0].textContent).toBe("3×");
		expect(badges[0].classList.contains("is-used")).toBe(true);
		expect(badges[1].classList.contains("is-orphan")).toBe(true);
		expect(badges[2].textContent).toBe(""); // no count entry — untouched
		expect(document.getElementById("orphans-count").textContent).toBe(
			"(1)",
		);
	});

	test("the index is cached per TTL; invalidateFileUsage forces a re-fetch", async () => {
		makeGrid();
		await window.decorateFileUsage();
		await window.decorateFileUsage();
		const indexCalls = global.api.get.mock.calls.filter((c) =>
			c[0].includes("usage-index"),
		);
		expect(indexCalls.length).toBe(1);
		window.invalidateFileUsage();
		await window.decorateFileUsage();
		const afterInvalidate = global.api.get.mock.calls.filter((c) =>
			c[0].includes("usage-index"),
		);
		expect(afterInvalidate.length).toBe(2);
	});
});

describe("showFileUsage — the modal and the path routing", () => {
	test("a non-string or empty file is guarded (no request, no modal)", async () => {
		await registered.showFileUsage("");
		await registered.showFileUsage(null);
		await registered.showFileUsage({ file: "a.txt" });
		expect(
			global.api.get.mock.calls.filter((c) => c[0].includes("usage.php")),
		).toEqual([]);
		expect(document.getElementById("file-usage-modal")).toBeNull();
	});

	test("the modal lists usages; usageHref routes collections, pages and stray paths", async () => {
		await registered.showFileUsage("a.txt");
		const modal = document.getElementById("file-usage-modal");
		expect(modal).not.toBeNull();
		expect(modal.innerHTML).toContain('href="#/collections/news/entries/hello"');
		expect(modal.innerHTML).toContain("Hello");
		// The locale suffix is stripped from the entry id.
		expect(modal.innerHTML).toContain("#/collections/news/entries/post");
		expect(modal.innerHTML).not.toContain("entries/post.de");
		expect(modal.innerHTML).toContain('href="#/pages"');
		// A stray path keeps no link — the label stays.
		expect(modal.innerHTML).toContain("loose.txt");
		expect(window.wireEscClose).toHaveBeenCalled();
	});

	test("no usages renders the usage-none row", async () => {
		global.api.get = jest.fn(async (url) =>
			url.includes("usage.php")
				? { success: true, usages: [] }
				: { success: true, counts: {} },
		);
		await registered.showFileUsage("a.txt");
		expect(
			document.getElementById("file-usage-modal").innerHTML,
		).toContain("usage-none");
	});
});

describe("the trash actions — confirm, act, navigate", () => {
	test("restoreTrashItem: the confirm refusal aborts; success restores and navigates", async () => {
		await registered.restoreTrashItem("news", "old-1");
		expect(global.store.restoreTrash).toHaveBeenCalledWith("news", "old-1");
		expect(global.router.navigate).toHaveBeenCalledWith("/trash");
		window.showConfirm = jest.fn(async () => false);
		await registered.restoreTrashItem("news", "old-2");
		expect(global.store.restoreTrash).toHaveBeenCalledTimes(1);
	});

	test("deleteTrashItem deletes permanently after the confirm", async () => {
		await registered.deleteTrashItem("news", "old-1");
		expect(global.i18n.t).toHaveBeenCalledWith("confirm.delete_permanent", {
			slug: "old-1",
		});
		expect(window.showConfirm).toHaveBeenCalledWith("confirm.delete_permanent");
		expect(global.store.deleteTrash).toHaveBeenCalledWith("news", "old-1");
		expect(global.router.navigate).toHaveBeenCalledWith("/trash");
	});

	test("emptyTrashAll loads the trash, deletes each item, reports the count", async () => {
		await registered.emptyTrashAll();
		expect(global.store.loadTrash).toHaveBeenCalledWith("");
		expect(global.store.deleteTrash).toHaveBeenCalledTimes(3);
		expect(global.i18n.t).toHaveBeenCalledWith("toast.empty_trash_success", {
			deleted: 3,
		});
		expect(window.showToast).toHaveBeenCalledWith(
			"toast.empty_trash_success",
			"success",
		);
		expect(global.router.navigate).toHaveBeenCalledWith("/trash");
	});

	test("emptyTrashAll does not report success after a failed load", async () => {
		global.store.loadTrash = jest.fn(async () => []);
		global.store.get = jest.fn((key) => (key === "error" ? "boom" : null));

		await registered.emptyTrashAll();

		expect(global.store.deleteTrash).not.toHaveBeenCalled();
		expect(window.showToast).toHaveBeenCalledWith(
			"toast.failed_empty_trash",
			"error",
		);
		expect(window.showToast).not.toHaveBeenCalledWith(
			"toast.empty_trash_success",
			"success",
		);
		expect(global.router.navigate).not.toHaveBeenCalledWith("/trash");
	});

	// QUALITY-106: the UI lied about a destructive act — every delete 400ed on
	// the wire and "Empty Trash" still reported "Deleted 0 item(s) permanently."
	// as a success toast while the items remained. The success toast belongs to
	// the state where the items are actually gone.
	test("emptyTrashAll never reports success while items remain", async () => {
		global.store.deleteTrash = jest.fn(async () => ({
			success: false,
			message: "collection name is required.",
		}));
		await registered.emptyTrashAll();

		const [message, type] = window.showToast.mock.calls[0];
		// A failed sweep is not a success toast.
		expect(type).not.toBe("success");
		expect(message).not.toMatch(/^Deleted 0 item\(s\) permanently\.$/);
	});

	test("emptyTrashAll names what remain when some deletes fail", async () => {
		global.store.deleteTrash = jest.fn(async (_collection, slug) =>
			slug === "old-1" ? { success: true } : { success: false },
		);
		await registered.emptyTrashAll();

		const [message, type] = window.showToast.mock.calls[0];
		expect(type).not.toBe("success");
		// The honest sentence carries both counts through the catalog params.
		expect(global.i18n.t).toHaveBeenCalledWith("toast.empty_trash_partial", {
			deleted: 1,
			total: 3,
			failed: 2,
		});
		expect(message).toBe("toast.empty_trash_partial");
		expect(global.router.navigate).toHaveBeenCalledWith("/trash");
	});
});
