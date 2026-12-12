/**
 * GODFILE-22 stage 4 — Translation Creation (issue #185).
 *
 * The translation-creation cluster (seven adjacent sections) moved out of
 * app.js to components/translationCreation.js. This spec is the cut's net:
 * the seam pins, the two host-seam renderers evaluated for real (the
 * translationOverviews contract), the quick-create toggle, the bulk-create
 * action (all five states) and the three single translation flows — each
 * through its registered handler or window assignment.
 */

const fs = require("fs");
const path = require("path");

// tests/setup.js mocks the document DOM methods; the handlers read real
// elements (#bulk-translate-locale) — the house restoration.
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.addEventListener = proto.addEventListener.bind(document);
global.document.removeEventListener = proto.removeEventListener.bind(document);

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const creationSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "translationCreation.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

// The window globals the module resolves bare at call / load time.
const registered = {};
window.registerAction = jest.fn((name, fn) => {
	registered[name] = fn;
});
const store = {
	get: jest.fn(),
	bulkCreateEntryTranslations: jest.fn(async () => ({ success: true })),
	bulkCreatePageTranslations: jest.fn(async () => ({ success: true })),
	translateEntry: jest.fn(async () => ({ success: true })),
	loadTranslationOverview: jest.fn(async () => ({ items: [] })),
	setLocale: jest.fn(async () => ({ success: true })),
};
window.store = store;
window.i18n = {
	t: jest.fn((key, params) => (params ? `${key}|${JSON.stringify(params)}` : key)),
};
window.escapeHtml = (s) =>
	String(s ?? "").replace(
		/[&<>"]/g,
		(c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c],
	);
window.showToast = jest.fn();
window.showConfirm = jest.fn(async () => true);
window.renderCollectionTranslationOverview = jest.fn();
window.renderPageTranslationOverview = jest.fn();
window.router = { navigate: jest.fn() };

beforeAll(() => {
	require(path.join(PANEL_JS, "components", "translationCreation.js"));
});

beforeEach(() => {
	jest.clearAllMocks();
	store.get.mockReturnValue([]);
	store.bulkCreateEntryTranslations.mockResolvedValue({ success: true });
	store.bulkCreatePageTranslations.mockResolvedValue({ success: true });
	store.translateEntry.mockResolvedValue({ success: true });
	store.loadTranslationOverview.mockResolvedValue({ items: [] });
	window.showConfirm.mockResolvedValue(true);
	// The hash route the bulk action reads (jsdom: history, not assignment).
	window.history.pushState({}, "", "#/collections/news/translations");
	for (const el of document.body.querySelectorAll("#bulk-translate-locale")) {
		el.remove();
	}
});

describe("the seam — registrations, the two host seams, the region gone", () => {
	test("the module registers the 5 actions and publishes the 2 renderers", () => {
		for (const name of [
			"toggleQuickCreate",
			"bulkCreateTranslations",
			"createEntryTranslation",
			"createPageTranslation",
			"editExistingTranslation",
		]) {
			expect(registered[name]).toBeInstanceOf(Function);
		}
		expect(typeof window.renderBulkCreateDropdown).toBe("function");
		expect(typeof window.renderQuickCreateButtons).toBe("function");
	});

	test("the cluster left app.js without a trace; the module carries the code", () => {
		expect(appSource).not.toContain("function renderBulkCreateDropdown");
		expect(appSource).not.toContain("const bulkCreateTranslations");
		expect(appSource).not.toContain(
			"const editExistingTranslation = async",
		);
		expect(appSource).toContain("components/translationCreation.js");
		expect(indexPhp).toContain("glob(__DIR__ . '/js/components/*.js')");
		expect(creationSource).toContain(
			"function renderBulkCreateDropdown(localeCodes, type) {",
		);
		expect(creationSource).toContain("function renderQuickCreateButtons(");
		expect(creationSource).toContain(
			"window.renderBulkCreateDropdown = renderBulkCreateDropdown;",
		);
		expect(creationSource).toContain(
			"window.renderQuickCreateButtons = renderQuickCreateButtons;",
		);
	});
});

describe("renderBulkCreateDropdown — the host seam", () => {
	test("no locales → the empty string", () => {
		expect(window.renderBulkCreateDropdown([], "entry")).toBe("");
	});

	test("the select carries the locale names + the create button", () => {
		store.get.mockReturnValue([
			{ code: "en", name: "English" },
			{ code: "de", name: "Deutsch" },
		]);
		const html = window.renderBulkCreateDropdown(["en", "de", "fr"], "entry");
		expect(html).toContain('id="bulk-translate-locale"');
		expect(html).toContain(">English</option>");
		expect(html).toContain(">Deutsch</option>");
		// An unknown code falls back to the code itself.
		expect(html).toContain(">fr</option>");
		expect(html).toContain('data-action="bulkCreateTranslations"');
		expect(html).toContain(`data-params='{"raw":"entry"}'`);
	});
});

describe("renderQuickCreateButtons — the host seam", () => {
	test("existing translations get no button; missing ones do", () => {
		store.get.mockReturnValue([{ code: "de", name: "Deutsch" }]);
		const html = window.renderQuickCreateButtons(
			"news",
			{ slug: "hello" },
			["en", "de"],
			{ en: { exists: true }, de: true },
		);
		// en: new object format, exists → no button. de: old boolean, exists
		// → no button either. Both covered; the empty menu confirms it.
		expect(html).toContain("quick-create-menu");
		expect(html).not.toContain("createEntryTranslation");
	});

	test("a missing locale gets the entry action with the insertion-order params", () => {
		store.get.mockReturnValue([{ code: "fr", name: "Français" }]);
		const html = window.renderQuickCreateButtons(
			"news",
			{ slug: "hello" },
			["fr"],
			{},
		);
		expect(html).toContain('data-action="createEntryTranslation"');
		// The params ride escapeHtml(JSON) — the DOM decodes the entities
		// when getAttribute reads them; the key order is the contract
		// (dispatchAction spreads them as positional arguments).
		expect(html).toContain(
			`data-params='{&quot;collectionName&quot;:&quot;news&quot;,&quot;entrySlug&quot;:&quot;hello&quot;,&quot;targetLocale&quot;:&quot;fr&quot;}'`,
		);
	});

	test("pageType page gets the page action", () => {
		store.get.mockReturnValue([{ code: "fr", name: "Français" }]);
		const html = window.renderQuickCreateButtons(
			null,
			{ slug: "about" },
			["fr"],
			{},
			"page",
		);
		expect(html).toContain('data-action="createPageTranslation"');
		expect(html).toContain(
			`data-params='{&quot;pageSlug&quot;:&quot;about&quot;,&quot;targetLocale&quot;:&quot;fr&quot;}'`,
		);
	});
});

describe("toggleQuickCreate — the registered interaction", () => {
	test("the toggle opens and closes the sibling menu", () => {
		document.body.insertAdjacentHTML(
			"beforeend",
			'<div class="quick-create-dropdown"><button id="qc-btn">+</button><div class="quick-create-menu"></div></div>',
		);
		const btn = document.getElementById("qc-btn");
		const menu = btn.nextElementSibling;
		registered.toggleQuickCreate(btn);
		expect(menu.classList.contains("open")).toBe(true);
		registered.toggleQuickCreate(btn);
		expect(menu.classList.contains("open")).toBe(false);
	});

	test("a button without a sibling menu is a no-op", () => {
		document.body.insertAdjacentHTML("beforeend", '<button id="lonely">+</button>');
		expect(() => registered.toggleQuickCreate(document.getElementById("lonely"))).not.toThrow();
		document.getElementById("lonely").remove();
	});
});

describe("bulkCreateTranslations — the registered action", () => {
	test("no locale select → the no-op", async () => {
		await registered.bulkCreateTranslations("entry");
		expect(store.bulkCreateEntryTranslations).not.toHaveBeenCalled();
	});

	test("empty items → the info toast", async () => {
		document.body.insertAdjacentHTML(
			"beforeend",
			'<select id="bulk-translate-locale"><option value="fr">fr</option></select>',
		);
		store.get.mockImplementation((key) =>
			key === "translationOverview" ? { items: [] } : [],
		);
		await registered.bulkCreateTranslations("entry");
		expect(window.showToast).toHaveBeenCalledWith(
			"toast.no_items_to_translate",
			"info",
		);
		expect(store.bulkCreateEntryTranslations).not.toHaveBeenCalled();
	});

	test("a declined confirm blocks the request", async () => {
		document.body.insertAdjacentHTML(
			"beforeend",
			'<select id="bulk-translate-locale"><option value="fr">fr</option></select>',
		);
		store.get.mockImplementation((key) =>
			key === "translationOverview" ? { items: [{ slug: "a" }] } : [],
		);
		window.showConfirm.mockResolvedValue(false);
		await registered.bulkCreateTranslations("entry");
		expect(store.bulkCreateEntryTranslations).not.toHaveBeenCalled();
	});

	test("the entry type filters the missing, creates, re-renders the overview", async () => {
		document.body.insertAdjacentHTML(
			"beforeend",
			'<select id="bulk-translate-locale"><option value="fr">fr</option></select>',
		);
		store.get.mockImplementation((key) => {
			if (key === "translationOverview") {
				return {
					items: [
						{ slug: "a", title: "A", translations: { fr: { exists: true } } },
						{ slug: "b", title: "B" },
					],
				};
			}
			if (key === "currentCollection") return { name: "news" };
			return [];
		});
		store.loadTranslationOverview.mockResolvedValue({ items: [{ slug: "b" }] });
		await registered.bulkCreateTranslations("entry");
		expect(store.bulkCreateEntryTranslations).toHaveBeenCalledWith(
			"news",
			[{ slug: "b", title: "B" }],
			"fr",
		);
		expect(window.renderCollectionTranslationOverview).toHaveBeenCalledWith(
			"news",
			{ name: "news" },
			{ items: [{ slug: "b" }] },
		);
		expect(window.showToast).toHaveBeenCalledWith(
			expect.stringContaining("translation.bulk_created"),
			"success",
		);
	});

	test("the page type creates + re-renders the page overview", async () => {
		document.body.insertAdjacentHTML(
			"beforeend",
			'<select id="bulk-translate-locale"><option value="fr">fr</option></select>',
		);
		store.get.mockImplementation((key) =>
			key === "translationOverview"
				? { items: [{ slug: "about", title: "About" }] }
				: [],
		);
		await registered.bulkCreateTranslations("page");
		expect(store.bulkCreatePageTranslations).toHaveBeenCalledWith(
			[{ slug: "about", title: "About" }],
			"fr",
		);
		expect(window.renderPageTranslationOverview).toHaveBeenCalled();
	});

	test("a failed create surfaces the message", async () => {
		document.body.insertAdjacentHTML(
			"beforeend",
			'<select id="bulk-translate-locale"><option value="fr">fr</option></select>',
		);
		store.get.mockImplementation((key) =>
			key === "translationOverview" ? { items: [{ slug: "a" }] } : [],
		);
		store.bulkCreateEntryTranslations.mockResolvedValue({
			success: false,
			message: "nope",
		});
		await registered.bulkCreateTranslations("entry");
		expect(window.showToast).toHaveBeenCalledWith("nope", "error");
	});
});

describe("createEntryTranslation — the registered action", () => {
	test("success → toast + overview re-render", async () => {
		await registered.createEntryTranslation("news", "hello", "fr");
		expect(store.translateEntry).toHaveBeenCalledWith("news", "hello", "fr");
		expect(window.showToast).toHaveBeenCalledWith(
			expect.stringContaining("translation.created"),
			"success",
		);
		expect(window.renderCollectionTranslationOverview).toHaveBeenCalled();
	});

	test("already exists → info toast + navigate + locale switch", async () => {
		store.translateEntry.mockResolvedValue({
			success: false,
			message: "Translation already exists",
		});
		await registered.createEntryTranslation("news", "hello", "fr");
		expect(window.showToast).toHaveBeenCalledWith(
			"toast.translation_exists_opening",
			"info",
		);
		expect(window.router.navigate).toHaveBeenCalledWith(
			"/collections/news/entries/hello",
		);
		expect(store.setLocale).toHaveBeenCalledWith("fr");
	});

	test("a failure surfaces the message", async () => {
		store.translateEntry.mockResolvedValue({
			success: false,
			message: "boom",
		});
		await registered.createEntryTranslation("news", "hello", "fr");
		expect(window.showToast).toHaveBeenCalledWith("boom", "error");
	});
});

describe("createPageTranslation — the registered action", () => {
	test("success → toast + page overview re-render", async () => {
		await registered.createPageTranslation("about", "fr");
		expect(store.translateEntry).toHaveBeenCalledWith("pages", "about", "fr");
		expect(window.renderPageTranslationOverview).toHaveBeenCalled();
	});

	test("already exists → navigate + locale switch", async () => {
		store.translateEntry.mockResolvedValue({
			success: false,
			message: "already exists",
		});
		await registered.createPageTranslation("about", "fr");
		expect(window.router.navigate).toHaveBeenCalledWith("/pages/about");
		expect(store.setLocale).toHaveBeenCalledWith("fr");
	});
});

describe("editExistingTranslation — the registered action", () => {
	test("navigates to the entry and switches the locale", async () => {
		await registered.editExistingTranslation("news", "hello", "fr");
		expect(window.router.navigate).toHaveBeenCalledWith(
			"/collections/news/entries/hello",
		);
		expect(store.setLocale).toHaveBeenCalledWith("fr");
	});
});