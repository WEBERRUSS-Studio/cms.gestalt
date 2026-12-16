/**
 * GODFILE-22 stage 1 — the page editor subsystem (issue #154).
 *
 * The R6 region of the stage-1 map (572 lines @ d1da1cfe) moved verbatim out
 * of the app.js IIFE into two classic-script modules: panel/js/pageEditor.js
 * (the render zone + live preview + autosave) and panel/js/pageLocale.js
 * (the locale workflow). The map's "~7 window seams" verdict was refused —
 * the campaign took the QUALITY-05 wave 3 wiring route instead: every
 * borrowed dependency arrives via the ctx at init, the only window
 * publications are the two init entry points, and the three names app.js
 * still calls return from init as init-assigned aliases.
 *
 * This spec is the cut's net: the seam pins (one publication per module),
 * the registration contract, and the behaviour evaluated for real — the
 * renderer's two paths, the preview toggle and width, the debounced preview
 * and autosave lifecycles, the translation delete, and the four locale
 * workflow actions.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const editorSource = fs.readFileSync(
	path.join(PANEL_JS, "pageEditor.js"),
	"utf8",
);
const localeSource = fs.readFileSync(
	path.join(PANEL_JS, "pageLocale.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

// tests/setup.js mocks document.getElementById to null; both modules resolve
// elements by id at run time (the preview pane, the autosave status) — the
// house restoration (the utilities spec carries the same shape).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);

require(path.join(PANEL_JS, "pageEditor.js"));
require(path.join(PANEL_JS, "pageLocale.js"));

// The bare window globals the regions resolve at call time (the
// blockEditor.js load-contract idiom).
const registerAction = jest.fn();
const showToast = jest.fn();
const showLoading = jest.fn();
const hideLoading = jest.fn();
const savePage = jest.fn(async () => ({ success: true }));

beforeEach(() => {
	jest.clearAllMocks();
	jest.useRealTimers();
	document.body.innerHTML = "";
	delete window.TranslationUX;
	window.registerAction = registerAction;
	window.showToast = showToast;
	window.showLoading = showLoading;
	window.hideLoading = hideLoading;
	savePage.mockImplementation(async () => ({ success: true }));
	window.savePage = savePage;
});

const makeI18n = () => ({
	t: (key, params) => (params ? `${key}${JSON.stringify(params)}` : key),
	getLocale: () => "en",
});

const escapeHtml = (s) =>
	String(s).replace(
		/[&<>"']/g,
		(c) =>
			({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[
				c
			],
	);

function makeStore(overrides = {}) {
	const data = {
		currentLocale: "en",
		defaultLocale: "en",
		availableLocales: [
			{ code: "en", name: "English" },
			{ code: "de", name: "Deutsch" },
		],
		siteConfig: { templates: { default: "Default", landing: "Landing" } },
		...overrides,
	};
	// Decision 0063 § 2: the autosave pause is store state — the module
	// subscribes to the flag, so the mock carries subscribe/notify and a
	// non-silent set (the real store's shape).
	const listeners = [];
	return {
		data,
		get: (key) => data[key],
		set: jest.fn((key, value, options = {}) => {
			data[key] = value;
			if (!options.silent) {
				listeners.forEach((cb) => cb(data));
			}
		}),
		subscribe: (cb) => {
			listeners.push(cb);
			return () => {
				const i = listeners.indexOf(cb);
				if (i >= 0) listeners.splice(i, 1);
			};
		},
		can: () => true,
		isManaged: overrides.isManaged || (() => false),
		setLocale: jest.fn(async (locale) => {
			data.currentLocale = locale;
		}),
		deletePage: jest.fn(async () => ({ success: true })),
		translateEntry: jest.fn(async () => ({ success: true })),
	};
}

function makeBlockStubs() {
	return {
		_blockEditors: {},
		_makeBlockState: jest.fn((slot) => ({ slot, blocks: [] })),
		_renderBlockList: jest.fn(),
		_collectFromDom: jest.fn(),
		blocksToHtml: jest.fn(
			(blocks) => `<div class="blocks-content">${blocks.length}</div>`,
		),
		genBlockId: jest.fn(() => "block-id-1"),
		initAllEntryBlockFields: jest.fn(),
	};
}

const generateFieldsHtml = jest.fn(() => '<div class="fields">fields</div>');

function initEditor(overrides = {}) {
	const blocks = makeBlockStubs();
	const store = makeStore(overrides.store);
	const contentArea = document.createElement("div");
	document.body.appendChild(contentArea);
	const ctx = {
		...blocks,
		generateFieldsHtml,
		contentArea,
		store,
		i18n: makeI18n(),
		icon: (name) => `<svg data-icon="${name}"></svg>`,
		escapeHtml,
		showConfirm: jest.fn(async () => true),
		...overrides.ctx,
	};
	registerAction.mockClear();
	const api = window.initPageEditor(ctx);
	return { api, ctx, store, contentArea, blocks };
}

function initLocale(overrides = {}) {
	const store = makeStore(overrides.store);
	const router = { navigate: jest.fn() };
	const ctx = {
		store,
		i18n: makeI18n(),
		showConfirm: jest.fn(async () => true),
		router,
		...overrides.ctx,
	};
	registerAction.mockClear();
	window.initPageLocale(ctx);
	return { store, router, ctx };
}

/** The registered handler behind an action name. */
function handler(name) {
	const call = registerAction.mock.calls.find((c) => c[0] === name);
	if (!call) throw new Error(`action not registered: ${name}`);
	return call[1];
}

function setPreviewDom(key = "__page__") {
	const pane = document.createElement("div");
	pane.id = `block-preview-pane-${key}`;
	pane.style.display = "none";
	const area = document.createElement("div");
	area.id = `editor-area-${key}`;
	const btn = document.createElement("button");
	btn.id = `preview-toggle-btn-${key}`;
	const content = document.createElement("div");
	content.id = `block-preview-content-${key}`;
	pane.appendChild(content);
	document.body.append(pane, area, btn);
	return { pane, area, btn, content };
}

describe("the seam — one publication per module", () => {
	test("pageEditor.js publishes only window.initPageEditor", () => {
		const pubs = [...editorSource.matchAll(/window\.(\w+)\s*=/g)].map(
			(m) => m[1],
		);
		expect(pubs).toEqual(["initPageEditor"]);
	});

	test("pageLocale.js publishes only window.initPageLocale", () => {
		const pubs = [...localeSource.matchAll(/window\.(\w+)\s*=/g)].map(
			(m) => m[1],
		);
		expect(pubs).toEqual(["initPageLocale"]);
	});
});

describe("the registration contract", () => {
	test("initPageEditor registers the two preview actions and returns the API", () => {
		const { api } = initEditor();
		// QUALITY-64 wave 2: deletePageTranslation crossed to the locale
		// zone (pageLocale.js, the file-size rule); the preview pair stays.
		expect(
			registerAction.mock.calls.map((c) => c[0]).sort(),
		).toEqual(["setPreviewWidth", "toggleBlockPreview"]);
		expect(typeof api.renderPageEditor).toBe("function");
		expect(typeof api.schedulePreviewUpdate).toBe("function");
		expect(typeof api.scheduleAutosave).toBe("function");
	});

	test("initPageLocale registers the five locale actions", () => {
		initLocale();
		// +deletePageTranslation: QUALITY-64 wave 2 carried it here.
		expect(
			registerAction.mock.calls.map((c) => c[0]).sort(),
		).toEqual([
			"createEntryTranslationFromEditor",
			"deletePageTranslation",
			"switchEntryLocale",
			"switchPageToLocale",
			"switchPageToLocaleWithCreate",
		]);
	});
});

describe("renderPageEditor — the block-editor path", () => {
	test("legacy plain content migrates to a single text block", () => {
		const { blocks, contentArea, api } = initEditor();
		api.renderPageEditor({
			slug: "about",
			content: { content: "Hello legacy" },
		});
		expect(blocks._makeBlockState).toHaveBeenCalledWith("block-list");
		expect(blocks._blockEditors.__page__.blocks).toEqual([
			{ id: "block-id-1", type: "text", content: "Hello legacy" },
		]);
		expect(contentArea.innerHTML).toContain("block-page-editor");
	});

	test("the header carries the autosave status and the preview toggle", () => {
		const { api, contentArea } = initEditor();
		api.renderPageEditor({ slug: "about", content: {} });
		expect(contentArea.innerHTML).toContain('id="autosave-status"');
		expect(contentArea.innerHTML).toContain('data-action="toggleBlockPreview"');
		expect(contentArea.innerHTML).toContain('data-action="setPreviewWidth"');
	});

	test("existing block JSON is parsed into the editor state", () => {
		const { blocks, api } = initEditor();
		api.renderPageEditor({
			slug: "about",
			content: { blocks: JSON.stringify([{ id: "b1", type: "text" }]) },
		});
		expect(blocks._blockEditors.__page__.blocks).toEqual([
			{ id: "b1", type: "text" },
		]);
	});

	test("the template options come from the site config", () => {
		const { api, contentArea } = initEditor();
		api.renderPageEditor({ slug: "about", template: "landing", content: {} });
		expect(contentArea.innerHTML).toContain(
			'<option value="landing" selected=""',
		);
	});

	// PANELUI-13 (issue #506): the history button's template string never
	// closed its <button tag — the icon's svg attributes leaked into the
	// button tag and no icon rendered. The pin covers the whole header
	// button family: every button the header renders must be well-formed
	// (open tag closed before its content, icon a real child element).
	test("the header buttons' markup is well-formed — no leaked icon attrs", () => {
		const { api, contentArea } = initEditor();
		api.renderPageEditor({ slug: "about", content: {} });

		const buttons = contentArea.querySelectorAll(
			'[data-action^="open"], [data-action^="delete"]',
		);
		expect(buttons.length).toBeGreaterThan(0);

		for (const button of buttons) {
			// The icon must be a real element inside the button — under the
			// unclosed-tag shape the svg's attributes leak into the button
			// tag instead and no svg child exists.
			expect(button.querySelector("svg")).not.toBeNull();
			// And the button's own attributes carry no svg leakage.
			for (const attr of button.attributes) {
				expect(attr.name).not.toMatch(/^</);
				expect(attr.name).not.toBe("xmlns");
				expect(attr.name).not.toBe("viewBox");
				expect(attr.name).not.toBe("stroke");
			}
		}
	});
});

describe("renderPageEditor — the blueprint path", () => {
	// MGD-05: the blueprint modal entry leaves the editor header in managed
	// mode — the page editor itself and field help stay.
	test("managed mode hides the blueprint modal entry", () => {
		const page = { slug: "about", formSchema: { title: { type: "text" } }, content: {} };

		const plain = initEditor();
		plain.api.renderPageEditor(page);
		expect(plain.contentArea.innerHTML).toContain("openPageBlueprintEditor");

		const managed = initEditor({ store: { isManaged: () => true } });
		managed.api.renderPageEditor(page);
		expect(managed.contentArea.innerHTML).not.toContain("openPageBlueprintEditor");
	});

	test("a form schema renders the field editor and primes the schema store", () => {
		const { api, ctx, store, contentArea, blocks } = initEditor();
		const formSchema = { title: { type: "text", label: "Title" } };
		generateFieldsHtml.mockClear();
		api.renderPageEditor({
			slug: "about",
			formSchema,
			content: { title: "Hi" },
		});
		expect(store.set).toHaveBeenCalledWith("collectionFormSchema", formSchema);
		expect(generateFieldsHtml).toHaveBeenCalledWith(formSchema, {
			title: "Hi",
		});
		expect(contentArea.innerHTML).toContain('<div class="fields">fields</div>');
		expect(contentArea.innerHTML).toContain("editor-container");
		expect(blocks.initAllEntryBlockFields).toHaveBeenCalled();
	});

	test("translation mode renders the source-reference fields via TranslationUX", () => {
		window.TranslationUX = {
			generateFieldsHtmlWithSource: jest.fn(() => '<div class="src">src</div>'),
			calculateTranslationProgress: jest.fn(() => ({ percent: 50, filled: 1, total: 2 })),
			getProgressLevelClass: jest.fn(() => ""),
			renderMissingFieldsIndicator: jest.fn(() => ""),
		};
		const { api, contentArea } = initEditor({
			store: { currentLocale: "de", defaultLocale: "en" },
		});
		const formSchema = { title: { type: "text" } };
		api.renderPageEditor(
			{ slug: "about", locale: "de", formSchema, content: {} },
			{ slug: "about", locale: "en", content: { title: "Source" } },
		);
		expect(window.TranslationUX.generateFieldsHtmlWithSource).toHaveBeenCalledWith(
			formSchema,
			{},
			{ title: "Source" },
		);
		expect(contentArea.innerHTML).toContain('<div class="src">src</div>');
	});
});

describe("the live preview", () => {
	test("toggleBlockPreview shows a hidden pane and refreshes the content", () => {
		const { blocks, api } = initEditor();
		const dom = setPreviewDom();
		blocks._blockEditors.__page__ = { blocks: [{ id: "b1" }] };
		handler("toggleBlockPreview")("__page__");
		expect(dom.pane.style.display).toBe("");
		expect(dom.area.classList.contains("preview-active")).toBe(true);
		expect(dom.btn.classList.contains("active")).toBe(true);
		expect(dom.btn.getAttribute("aria-expanded")).toBe("true");
		expect(blocks._collectFromDom).toHaveBeenCalled();
		expect(dom.content.innerHTML).toContain('<div class="blocks-content">1</div>');
	});

	test("toggleBlockPreview hides the pane on the second toggle", () => {
		const { blocks } = initEditor();
		const dom = setPreviewDom();
		dom.pane.style.display = "";
		const toggle = handler("toggleBlockPreview");
		toggle("__page__");
		expect(dom.pane.style.display).toBe("none");
		expect(dom.area.classList.contains("preview-active")).toBe(false);
		expect(dom.btn.getAttribute("aria-expanded")).toBe("false");
	});

	test("toggleBlockPreview without a pane is a no-op", () => {
		const { blocks } = initEditor();
		expect(() => handler("toggleBlockPreview")("__page__")).not.toThrow();
		expect(blocks._collectFromDom).not.toHaveBeenCalled();
	});

	test("schedulePreviewUpdate debounces at 200ms and renders the state", async () => {
		jest.useFakeTimers();
		const { blocks, api } = initEditor();
		setPreviewDom("k1");
		blocks._blockEditors.k1 = { blocks: [] };
		api.schedulePreviewUpdate("k1");
		api.schedulePreviewUpdate("k1");
		expect(blocks._collectFromDom).not.toHaveBeenCalled();
		await jest.advanceTimersByTimeAsync(200);
		expect(blocks._collectFromDom).toHaveBeenCalledTimes(1);
		expect(
			document.getElementById("block-preview-content-k1").innerHTML,
		).toContain("block.preview_no_content");
	});
});

describe("the preview width", () => {
	test("mobile caps the pane, desktop clears the cap, the active button moves", () => {
		initEditor();
		const dom = setPreviewDom();
		const toggles = document.createElement("div");
		toggles.className = "preview-width-toggles";
		const bMobile = document.createElement("button");
		bMobile.className = "preview-width-btn active";
		const bDesktop = document.createElement("button");
		bDesktop.className = "preview-width-btn";
		toggles.append(bMobile, bDesktop);
		document.body.appendChild(toggles);
		const setWidth = handler("setPreviewWidth");
		setWidth("__page__", "mobile", bMobile);
		expect(dom.content.style.maxWidth).toBe("375px");
		setWidth("__page__", "desktop", bDesktop);
		expect(dom.content.style.maxWidth).toBe("");
		expect(bMobile.classList.contains("active")).toBe(false);
		expect(bDesktop.classList.contains("active")).toBe(true);
	});
});

describe("the autosave lifecycle", () => {
	test("a page autosave goes pending → saving → saved after 2000ms", async () => {
		jest.useFakeTimers();
		const { api } = initEditor();
		const status = document.createElement("span");
		status.id = "autosave-status";
		document.body.appendChild(status);
		api.scheduleAutosave("__page__");
		expect(status.className).toBe("autosave-status autosave-pending");
		await jest.advanceTimersByTimeAsync(2000);
		expect(savePage).toHaveBeenCalledWith({ silent: true });
		expect(status.className).toBe("autosave-status autosave-saved");
		expect(status.textContent).toMatch(/^✓ /);
	});

	test("a failing savePage lands on the error status", async () => {
		jest.useFakeTimers();
		const { api } = initEditor();
		const status = document.createElement("span");
		status.id = "autosave-status";
		document.body.appendChild(status);
		savePage.mockImplementation(async () => {
			throw new Error("boom");
		});
		api.scheduleAutosave("__page__");
		await jest.advanceTimersByTimeAsync(2000);
		expect(status.className).toBe("autosave-status autosave-error");
		expect(status.textContent).toBe("✗ autosave.error");
	});

	test("a non-page key never calls savePage (entry autosave is inline)", async () => {
		jest.useFakeTimers();
		const { api } = initEditor();
		const status = document.createElement("span");
		status.id = "autosave-status";
		document.body.appendChild(status);
		api.scheduleAutosave("entry-42");
		await jest.advanceTimersByTimeAsync(2000);
		expect(savePage).not.toHaveBeenCalled();
	});

	test("a conflict pause kills pending timers and holds the status (0063 § 2)", async () => {
		jest.useFakeTimers();
		const { api, store } = initEditor();
		const status = document.createElement("span");
		status.id = "autosave-status";
		document.body.appendChild(status);

		// A pending autosave, then the save flow pauses through the flag:
		// the pending timer dies, the status says "conflict".
		api.scheduleAutosave("__page__");
		expect(status.className).toBe("autosave-status autosave-pending");
		store.set("autosavePaused", true);
		expect(status.className).toBe("autosave-status autosave-conflict");
		await jest.advanceTimersByTimeAsync(2000);
		expect(savePage).not.toHaveBeenCalled();

		// Edits do not restart the timer while the pause stands.
		api.scheduleAutosave("__page__");
		await jest.advanceTimersByTimeAsync(2000);
		expect(savePage).not.toHaveBeenCalled();
		expect(status.className).toBe("autosave-status autosave-conflict");

		// A successful save (or a reload) resumes — and only after a REAL
		// pause: the status goes idle, the next edit schedules again.
		store.set("autosavePaused", false);
		expect(status.className).toBe("autosave-status autosave-idle");
		api.scheduleAutosave("__page__");
		expect(status.className).toBe("autosave-status autosave-pending");
		await jest.advanceTimersByTimeAsync(2000);
		expect(savePage).toHaveBeenCalledWith({ silent: true });
	});

	test("a missing status element is tolerated", async () => {
		jest.useFakeTimers();
		const { api } = initEditor();
		expect(() => api.scheduleAutosave("__page__")).not.toThrow();
		await jest.advanceTimersByTimeAsync(2000);
		expect(savePage).toHaveBeenCalledWith({ silent: true });
	});
});

describe("deletePageTranslation", () => {
	// QUALITY-64 wave 2: the flow crossed to pageLocale.js (the file-size
	// rule), so these pins drive initLocale now — behavior unchanged.
	test("the default locale is a no-op — no confirm, no delete", async () => {
		const { ctx, store } = initLocale();
		await handler("deletePageTranslation")("about");
		expect(ctx.showConfirm).not.toHaveBeenCalled();
		expect(store.deletePage).not.toHaveBeenCalled();
	});

	test("a declined confirm aborts", async () => {
		const { ctx, store } = initLocale({
			store: { currentLocale: "de" },
			ctx: { showConfirm: jest.fn(async () => false) },
		});
		await handler("deletePageTranslation")("about");
		expect(ctx.showConfirm).toHaveBeenCalledWith(
			'translation.confirm_delete{"name":"Deutsch","code":"de"}',
			"translation.delete",
		);
		expect(store.deletePage).not.toHaveBeenCalled();
	});

	test("a confirmed delete clears the dirty flag and returns to the default locale", async () => {
		const { ctx, store } = initLocale({ store: { currentLocale: "de" } });
		await handler("deletePageTranslation")("about");
		expect(store.deletePage).toHaveBeenCalledWith("about", "de");
		expect(showToast).toHaveBeenCalledWith("translation.deleted", "success");
		expect(store.set).toHaveBeenCalledWith("editorDirty", false, {
			silent: true,
		});
		expect(store.setLocale).toHaveBeenCalledWith("en");
	});

	test("a failed delete surfaces the API message", async () => {
		const { store } = initLocale({ store: { currentLocale: "de" } });
		store.deletePage.mockImplementation(async () => ({
			success: false,
			message: "nope",
		}));
		await handler("deletePageTranslation")("about");
		expect(showToast).toHaveBeenCalledWith("nope", "error", 5000);
	});

	test("a thrown delete surfaces the error message", async () => {
		const { store } = initLocale({ store: { currentLocale: "de" } });
		store.deletePage.mockImplementation(async () => {
			throw new Error("kaboom");
		});
		await handler("deletePageTranslation")("about");
		expect(showToast).toHaveBeenCalledWith("kaboom", "error", 5000);
	});
});

describe("the locale workflow — switchPageToLocale", () => {
	test("a clean editor switches without a confirm", async () => {
		const { store } = initLocale();
		await handler("switchPageToLocale")("about", "de");
		expect(store.setLocale).toHaveBeenCalledWith("de");
	});

	test("a dirty editor guards on the confirm and aborts when declined", async () => {
		const { store, ctx } = initLocale({
			store: { editorDirty: true },
			ctx: { showConfirm: jest.fn(async () => false) },
		});
		await handler("switchPageToLocale")("about", "de");
		expect(ctx.showConfirm).toHaveBeenCalled();
		expect(store.setLocale).not.toHaveBeenCalled();
	});

	test("a confirmed dirty switch proceeds", async () => {
		const { store } = initLocale({ store: { editorDirty: true } });
		await handler("switchPageToLocale")("about", "de");
		expect(store.setLocale).toHaveBeenCalledWith("de");
	});

	test("a failing switch surfaces the error", async () => {
		const { store } = initLocale();
		store.setLocale.mockImplementation(async () => {
			throw new Error("net");
		});
		await handler("switchPageToLocale")("about", "de");
		expect(showToast).toHaveBeenCalledWith(
			"Error switching locale: net",
			"error",
		);
	});
});

describe("the locale workflow — switchPageToLocaleWithCreate", () => {
	test("a declined create-confirm aborts before the API", async () => {
		const { store, ctx } = initLocale({
			ctx: { showConfirm: jest.fn(async () => false) },
		});
		await handler("switchPageToLocaleWithCreate")("about", "de");
		expect(ctx.showConfirm).toHaveBeenCalledWith(
			'translation.confirm_create{"name":"Deutsch"}',
			"translation.create",
		);
		expect(store.translateEntry).not.toHaveBeenCalled();
	});

	test("a created translation switches into it", async () => {
		const { store } = initLocale();
		await handler("switchPageToLocaleWithCreate")("about", "de");
		expect(store.translateEntry).toHaveBeenCalledWith("pages", "about", "de");
		expect(showToast).toHaveBeenCalledWith(
			expect.stringContaining("toast.translation_created"),
			"success",
			2000,
		);
		expect(store.setLocale).toHaveBeenCalledWith("de");
	});

	test("an existing translation opens instead of erroring", async () => {
		const { store } = initLocale();
		store.translateEntry.mockImplementation(async () => ({
			success: false,
			message: "Translation already exists",
		}));
		await handler("switchPageToLocaleWithCreate")("about", "de");
		expect(showToast).toHaveBeenCalledWith(
			"toast.translation_exists_opening",
			"info",
		);
		expect(store.setLocale).toHaveBeenCalledWith("de");
	});

	test("a failed create surfaces the error", async () => {
		const { store } = initLocale();
		store.translateEntry.mockImplementation(async () => ({
			success: false,
			message: "no",
		}));
		await handler("switchPageToLocaleWithCreate")("about", "de");
		expect(showToast).toHaveBeenCalledWith("no", "error", 5000);
	});
});

describe("the locale workflow — entry actions", () => {
	test("switchEntryLocale navigates to the entry after the switch", async () => {
		const { store, router } = initLocale();
		await handler("switchEntryLocale")("news", "7", "de");
		expect(store.setLocale).toHaveBeenCalledWith("de");
		expect(router.navigate).toHaveBeenCalledWith("/collections/news/entries/7");
	});

	test("createEntryTranslationFromEditor navigates on success", async () => {
		window.api = { createEntryTranslation: jest.fn(async () => ({ success: true })) };
		const { router } = initLocale();
		await handler("createEntryTranslationFromEditor")("news", "7", "de");
		expect(window.api.createEntryTranslation).toHaveBeenCalledWith(
			"news",
			"7",
			"de",
		);
		expect(showToast).toHaveBeenCalledWith(
			"toast.translation_created",
			"success",
		);
		expect(router.navigate).toHaveBeenCalledWith("/collections/news/entries/7");
	});

	test("a failed create surfaces the API message", async () => {
		window.api = {
			createEntryTranslation: jest.fn(async () => ({
				success: false,
				message: "denied",
			})),
		};
		initLocale();
		await handler("createEntryTranslationFromEditor")("news", "7", "de");
		expect(showToast).toHaveBeenCalledWith("denied", "error");
	});

	test("a thrown create surfaces the error", async () => {
		window.api = {
			createEntryTranslation: jest.fn(async () => {
				throw new Error("boom");
			}),
		};
		initLocale();
		await handler("createEntryTranslationFromEditor")("news", "7", "de");
		expect(showToast).toHaveBeenCalledWith(
			"Error creating translation: boom",
			"error",
		);
	});
});

describe("the wiring in wiring.js and index.php", () => {
	test("wiring.js carries the init-assigned aliases and the init calls", () => {
		expect(wiringSource).toContain("let _renderPageEditor;");
		expect(wiringSource).toContain("let _schedulePreviewUpdate;");
		expect(wiringSource).toContain("let _scheduleAutosave;");
		expect(wiringSource).toContain("const pageEditorApi = window.initPageEditor(pageEditorCtx());");
		expect(wiringSource).toContain("window.initPageLocale(pageLocaleCtx());");
		expect(wiringSource).toContain("renderPageEditor: _renderPageEditor,");
	});

	test("blockEditorCtx wraps the moved schedulers at call time", () => {
		expect(wiringSource).toContain("scheduleAutosave: (...args) => _scheduleAutosave(...args),");
		expect(wiringSource).toContain("schedulePreviewUpdate: (...args) => _schedulePreviewUpdate(...args),");
	});

	test("index.php loads the modules as classic scripts before the orchestrator", () => {
		// The modules borrow nothing at load time; loading them before app.js
		// keeps the wiring's boot guard safe — initRoutes() runs at the parse
		// point of panel/js/wiring.js (the $panelScripts entry after 'app'),
		// after every module above it has loaded.
		const appIdx = indexPhp.indexOf("'app',");
		const editorIdx = indexPhp.indexOf("'pageEditor',");
		const localeIdx = indexPhp.indexOf("'pageLocale',");
		expect(editorIdx).toBeGreaterThan(-1);
		expect(localeIdx).toBeGreaterThan(-1);
		expect(editorIdx).toBeLessThan(appIdx);
		expect(localeIdx).toBeLessThan(appIdx);
	});
});