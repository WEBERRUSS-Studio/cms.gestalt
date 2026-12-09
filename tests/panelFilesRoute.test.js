/**
 * QUALITY-02 — characterization test for the /files route (first cut).
 *
 * The handler lived in the app.js IIFE (registration at the old line 850,
 * ~250 lines) before its extraction to panel/js/routes/files.js. This spec
 * pins the behaviour read off that handler before the move: permission
 * denial before any load, one breadcrumb count covering files AND folders,
 * permission-gated upload affordances, the usage toolbar and the
 * filter-empty marker, the images-only lightbox list, the search wiring to
 * applyFileFilters, and the lifecycle hooks at the handler's end.
 *
 * The module is exercised through its real seam — register(router, ctx)
 * with a fake router and a fake dependency closure — the same
 * "dependency injection without bundling" the other panel specs practise
 * (extract + new Function; see panelBlockHelpers.test.js).
 */

const fs = require("fs");
const path = require("path");

const MODULE_PATH = path.join(__dirname, "..", "panel", "js", "routes", "files.js");
const source = fs.readFileSync(MODULE_PATH, "utf8");

function extractFunction(name) {
	const at = source.indexOf(`function ${name}(`);
	if (at === -1) throw new Error(`${name}() is missing from routes/files.js`);
	let depth = 0;
	let started = false;
	for (let i = at; i < source.length; i++) {
		const ch = source[i];
		if (ch === "{") {
			depth++;
			started = true;
		} else if (ch === "}") {
			depth--;
			if (started && depth === 0) return source.slice(at, i + 1);
		}
	}
	throw new Error(`${name}() braces never balanced`);
}

const register = new Function("return " + extractFunction("register"))();

const FILES = [
	{
		filename: "photo.jpg",
		extension: "jpg",
		url: "/uploads/photo.jpg",
		thumbnailUrl: null,
		hasThumbnail: false,
		sizeHuman: "1.2 MB",
		type: "image/jpeg",
		date: "2026-12-01",
	},
	{
		filename: "notes.pdf",
		extension: "pdf",
		url: "/uploads/notes.pdf",
		thumbnailUrl: null,
		hasThumbnail: false,
		sizeHuman: "40 KB",
		type: "application/pdf",
		date: "2026-12-02",
	},
];
const FOLDERS = [{ name: "work", modifiedHuman: "2026-12-03" }];

const IMAGE_EXT = ["jpg", "jpeg", "png", "gif", "webp", "svg", "avif"];

function makeHarness(overrides = {}) {
	const perms = {
		"file.view": true,
		"file.create": true,
		"file.edit": true,
		"file.delete": true,
		...(overrides.perms || {}),
	};
	const state = {
		files: overrides.files || FILES,
		folders: overrides.folders || FOLDERS,
		currentSubdir: "/",
	};
	const calls = {
		loadFiles: [],
		setActiveNav: [],
		setBreadcrumbs: [],
		lightbox: [],
		applyFileFilters: 0,
		initFileDragAndDrop: 0,
		decorateFileUsage: 0,
		rendered: "",
	};
	const ctx = {
		store: {
			can: (perm) => perms[perm] === true,
			loadFiles: async (subdir) => {
				calls.loadFiles.push(subdir);
				state.currentSubdir = subdir === "" ? "/" : subdir;
			},
			get: (key) => state[key],
			// QUALITY-18 slice 2: the route resets the bulk selection through
			// the store — the fake writes so a later get sees the reset.
			set: (key, value) => {
				state[key] = value;
			},
		},
		i18n: {
			t: (key, params) =>
				params && params.count !== undefined ? `${key}|${params.count}` : key,
		},
		icon: (name) => `ICON(${name})`,
		escapeHtml: (s) =>
			String(s)
				.replace(/&/g, "&amp;")
				.replace(/</g, "&lt;")
				.replace(/>/g, "&gt;")
				.replace(/"/g, "&quot;"),
		safeRender: (el, html) => {
			calls.rendered = html;
			el.innerHTML = html;
		},
		pageTitle: {},
		contentArea: {},
		setActiveNav: (route) => calls.setActiveNav.push(route),
		setBreadcrumbs: (crumbs) => calls.setBreadcrumbs.push(crumbs),
		getFileTypeCategory: (ext) =>
			IMAGE_EXT.includes(ext.replace(/^\./, "")) ? "image" : "file",
		fileDisplaySrc: (url) => `SRC(${url})`,
		getFileIcon: () => "FILEICON",
		fileTypeLabel: (category) => `LABEL(${category})`,
		applyFileFilters: () => {
			calls.applyFileFilters++;
		},
		initFileDragAndDrop: () => {
			calls.initFileDragAndDrop++;
		},
		decorateFileUsage: () => {
			calls.decorateFileUsage++;
		},
		setLightboxImages: (list) => calls.lightbox.push(list),
	};
	const router = {
		calls: [],
		register: (pattern, handler) => router.calls.push({ pattern, handler }),
	};
	register(router, ctx);
	return { router, calls, ctx };
}

afterEach(() => {
	document.body.innerHTML = "";
	// hand the suite-wide mock back (tests/setup.js mocks getElementById -> null)
	global.document.getElementById = jest.fn(() => null);
});

describe("QUALITY-02: the /files route module", () => {
	test("registers exactly the /files pattern", () => {
		const { router } = makeHarness();
		expect(router.calls.map((c) => c.pattern)).toEqual(["/files"]);
	});

	test("denies before loading anything without file.view", async () => {
		const { router, calls, ctx } = makeHarness({ perms: { "file.view": false } });
		await router.calls[0].handler({});
		expect(ctx.pageTitle.textContent).toBe("page.access_denied");
		expect(ctx.contentArea.innerHTML).toContain(
			"You do not have permission to view files.",
		);
		expect(calls.loadFiles).toEqual([]);
		expect(calls.setActiveNav).toEqual([]);
	});

	test("sets nav, title and empty breadcrumbs on the happy path", async () => {
		const { router, calls, ctx } = makeHarness();
		await router.calls[0].handler({});
		expect(calls.setActiveNav).toEqual(["files"]);
		expect(ctx.pageTitle.textContent).toBe("page.files");
		expect(calls.setBreadcrumbs).toEqual([[]]);
	});

	test("a plain /files loads from the root, a subdir param loads that folder", async () => {
		const { router, calls } = makeHarness();
		await router.calls[0].handler({});
		await router.calls[0].handler({ subdir: "work" });
		expect(calls.loadFiles).toEqual(["", "work"]);
	});

	test("the breadcrumb count covers files and folders together", async () => {
		const { router, calls } = makeHarness();
		await router.calls[0].handler({ subdir: "work" });
		expect(calls.rendered).toContain(
			'<span class="breadcrumb-count">(3)</span>',
		);
		expect(calls.rendered).toContain('data-i18n="heading.uploads"');
		expect(calls.rendered).toContain("heading.uploads|3");
		// root link back plus one segment for the current folder
		expect(calls.rendered).toContain('data-action="navigateToFolder"');
		expect(calls.rendered).toContain("breadcrumb-current");
		expect(calls.rendered).toContain("work");
	});

	test("the root listing labels the root and carries the count", async () => {
		const { router, calls } = makeHarness();
		await router.calls[0].handler({});
		expect(calls.rendered).toContain(
			'<span class="breadcrumb-item">files.root_label<span class="breadcrumb-count">(3)</span></span>',
		);
	});

	test("an empty library renders the empty state and no grid", async () => {
		const { router, calls } = makeHarness({ files: [], folders: [] });
		await router.calls[0].handler({});
		expect(calls.rendered).toContain("heading.no_files");
		expect(calls.rendered).toContain("heading.no_files_desc");
		expect(calls.rendered).not.toContain('class="file-grid"');
	});

	test("the usage toolbar and the filter-empty marker are always rendered", async () => {
		const { router, calls } = makeHarness();
		await router.calls[0].handler({});
		expect(calls.rendered).toContain("usage-toolbar");
		expect(calls.rendered).toContain('id="orphans-only"');
		expect(calls.rendered).toContain('id="files-filter-empty"');
		expect(calls.rendered).toContain("files.no_results");
	});

	test("upload affordances disappear without file.create", async () => {
		const { router, calls } = makeHarness({ perms: { "file.create": false } });
		await router.calls[0].handler({});
		expect(calls.rendered).not.toContain("showCreateFolderModal");
		expect(calls.rendered).not.toContain("file-upload-input");
		expect(calls.rendered).not.toContain("drop-zone");
		expect(calls.rendered).not.toContain("manual:triggerFileUpload");
	});

	test("the dropzone adapts to an empty vs. a filled directory", async () => {
		const empty = makeHarness({ files: [], folders: [] });
		await empty.router.calls[0].handler({});
		expect(empty.calls.rendered).toContain('class="drop-zone" id="file-drop-zone"');
		expect(empty.calls.rendered).not.toContain("drop-zone--compact");
		const filled = makeHarness();
		await filled.router.calls[0].handler({});
		expect(filled.calls.rendered).toContain("drop-zone--compact");
	});

	test("selection controls follow file.edit and the presence of files", async () => {
		const { router, calls } = makeHarness({ perms: { "file.edit": false } });
		await router.calls[0].handler({});
		expect(calls.rendered).not.toContain("select-all-files");
		expect(calls.rendered).not.toContain("file-checkbox");
		expect(calls.rendered).not.toContain("startFolderRename");
		expect(calls.rendered).not.toContain("startRename");
		const { router: r2, calls: c2 } = makeHarness({ perms: { "file.delete": false } });
		await r2.calls[0].handler({});
		expect(c2.rendered).not.toContain('data-action="deleteFile"');
		// folder delete rides file.edit, not file.delete
		expect(c2.rendered).toContain('data-action="deleteFolder"');
	});

	test("the lightbox list carries images only, in file order", async () => {
		const { router, calls } = makeHarness();
		await router.calls[0].handler({});
		expect(calls.lightbox).toHaveLength(1);
		expect(calls.lightbox[0]).toEqual([
			{
				url: "/uploads/photo.jpg",
				filename: "photo.jpg",
				size: "1.2 MB",
				type: "image/jpeg",
				date: "2026-12-01",
			},
		]);
	});

	test("file cards expose the action contract the registry dispatches", async () => {
		const { router, calls } = makeHarness();
		await router.calls[0].handler({});
		const html = calls.rendered;
		expect(html).toContain('data-filename="photo.jpg"');
		expect(html).toContain('data-action="openImageLightbox"');
		expect(html).toContain('data-action="showFileUsage"');
		expect(html).toContain('data-action="copyUrl"');
		// display URLs resolve through fileDisplaySrc, the portable url rides copyUrl
		expect(html).toContain("SRC(/uploads/photo.jpg)");
		expect(html).toContain('data-usage-badge="photo.jpg"');
		expect(html).toContain("LABEL(image)");
		expect(html).toContain("LABEL(file)");
		expect(html).toContain("FILEICON");
		expect(html).toContain('data-action-change="fileCheckboxChanged"');
		// the image opens at its lightbox index; a non-image card carries no
		// lightbox action at all — the ternary renders a plain thumbnail
		expect(html).toContain('data-params=\'{"raw":0}\'');
		expect(html.match(/openImageLightbox/g)).toHaveLength(1);
		// folder cards navigate through the same action with a composed path
		expect(html).toContain('data-params=\'{"raw":"work"}\'');
	});

	test("the search input is wired to applyFileFilters", async () => {
		const { router, calls } = makeHarness();
		// tests/setup.js mocks document.getElementById -> null suite-wide; this
		// test drives real markup, so it takes the genuine method back off
		// Document.prototype — the pattern panelDataI18nAfterRender.test.js
		// documents. The lookup is the environment's job; the wiring is the
		// handler's: addEventListener and dispatch stay real.
		const proto = Object.getPrototypeOf(document);
		global.document.getElementById = (id) => proto.getElementById.call(document, id);
		const input = document.createElement("input");
		input.id = "file-search-input";
		document.body.appendChild(input);
		await router.calls[0].handler({});
		input.dispatchEvent(new Event("input"));
		expect(calls.applyFileFilters).toBe(1);
	});

	test("the handler ends with the usage and drag-drop hooks", async () => {
		const { router, calls } = makeHarness();
		await router.calls[0].handler({});
		expect(calls.initFileDragAndDrop).toBe(1);
		expect(calls.decorateFileUsage).toBe(1);
	});
});