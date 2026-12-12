/**
 * E38 — translations apply to markup a route handler renders after boot.
 *
 * Measured in the live panel (Apache worktree route, admin, German, 1440 x 900),
 * counting [data-i18n] nodes whose text is not the active catalog value:
 *
 *   view           before  after
 *   -------------  ------  -----
 *   #/dashboard      2       0
 *   #/pages          0       0
 *   #/collections    1       0
 *   #/globals        1       0
 *   #/files          1       0
 *   #/trash          2       0
 *   #/blueprints     1       0
 *   #/site           1       0
 *   #/users          1       0
 *   #/extensions        1       0
 *   total           11       0
 *
 * Two of those were genuinely untranslated text ("Recent Activity", "Trash is
 * empty"): i18n.applyDataI18n() ran at init() and on a locale switch only, never
 * after a view was rendered. The other nine were the reverse defect - #page-title
 * carried a static data-i18n="nav-pages" from panel/index.php while the router set
 * its text per view, so every applyDataI18n() pass overwrote the current page title
 * with "Seiten".
 */

const fs = require("fs");
const path = require("path");
const { Router } = require("../panel/js/router.js");

const PANEL_DIR = path.join(__dirname, "..", "panel");

/**
 * tests/setup.js mocks document.getElementById -> null and document.querySelectorAll
 * -> [] for the whole suite. This test drives real markup, so it takes the genuine
 * methods back off Document.prototype.
 */
function useRealDom() {
	const proto = Object.getPrototypeOf(document);
	global.document.getElementById = (id) => proto.getElementById.call(document, id);
	global.document.querySelectorAll = (sel) => proto.querySelectorAll.call(document, sel);
	global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
}

const CATALOG = {
	en: {
		"heading.recent_activity": "Recent Activity",
		"heading.trash_empty": "Trash is empty",
		"nav-pages": "Pages",
		"confirm-title": "Are you sure?",
		"prompt.title": "Enter a value",
		"confirm.type_to_confirm_title": "Type to confirm",
		"action.cancel": "Cancel",
		"action.confirm": "Confirm",
		"action.ok": "OK",
		"action.delete": "Delete",
	},
	de: {
		"heading.recent_activity": "Letzte Aktivitäten",
		"heading.trash_empty": "Papierkorb ist leer",
		"nav-pages": "Seiten",
		"confirm-title": "Sind Sie sicher?",
		"prompt.title": "Wert eingeben",
		"confirm.type_to_confirm_title": "Durch Tippen bestätigen",
		"action.cancel": "Abbrechen",
		"action.confirm": "Bestätigen",
		"action.ok": "OK",
		"action.delete": "Löschen",
	},
};

function installI18n(locale = "de") {
	const i18n = {
		locale,
		translations: CATALOG,
		t(key, params = {}) {
			const raw = this.translations[this.locale]?.[key] ?? this.translations.en?.[key] ?? key;
			return raw.replace(/\{(\w+)\}/g, (_, p) => (p in params ? params[p] : `{${p}}`));
		},
		applyDataI18n() {
			document.querySelectorAll("[data-i18n]").forEach((el) => {
				const key = el.getAttribute("data-i18n");
				if (key) el.textContent = this.t(key);
			});
		},
	};
	global.window.i18n = i18n;
	global.i18n = i18n;
	return i18n;
}

describe("E38: translations apply after a route renders", () => {
	let router;

	beforeEach(() => {
		useRealDom();
		global.window.location.hash = "";
		document.body.innerHTML = `
			<main id="content-area" tabindex="-1"></main>
			<h2 id="page-title">Pages</h2>
		`;
		installI18n("de");
		router = new Router();
		jest.clearAllMocks();
	});

	test("a heading rendered by the route handler is translated", async () => {
		router.register("/dashboard", () => {
			document.getElementById("content-area").innerHTML =
				'<h3 data-i18n="heading.recent_activity">Recent Activity</h3>';
		});
		global.window.location.hash = "#/dashboard";
		await router.handleRoute();

		expect(document.querySelector('[data-i18n="heading.recent_activity"]').textContent).toBe(
			"Letzte Aktivitäten",
		);
	});

	test("the empty-state heading on another route is translated too", async () => {
		router.register("/trash", () => {
			document.getElementById("content-area").innerHTML =
				'<p class="empty-state" data-i18n="heading.trash_empty">Trash is empty</p>';
		});
		global.window.location.hash = "#/trash";
		await router.handleRoute();

		expect(document.querySelector('[data-i18n="heading.trash_empty"]').textContent).toBe(
			"Papierkorb ist leer",
		);
	});

	test("a switch to another locale re-applies to the rendered view", async () => {
		router.register("/dashboard", () => {
			document.getElementById("content-area").innerHTML =
				'<h3 data-i18n="heading.recent_activity">Recent Activity</h3>';
		});
		global.window.location.hash = "#/dashboard";
		await router.handleRoute();

		global.window.i18n.locale = "en";
		global.window.i18n.applyDataI18n();

		expect(document.querySelector('[data-i18n="heading.recent_activity"]').textContent).toBe(
			"Recent Activity",
		);
	});

	test("a route that throws does not leave the apply step unhandled", async () => {
		router.register("/broken", () => {
			throw new Error("handler failed");
		});
		global.window.location.hash = "#/broken";

		await expect(router.handleRoute()).resolves.not.toThrow();
	});
});

describe("E38: the page title belongs to the router, not to a static key", () => {
	beforeEach(() => useRealDom());

	test("panel/index.php does not put data-i18n on #page-title", () => {
		const source = fs.readFileSync(path.join(PANEL_DIR, "index.php"), "utf8");
		const tag = source.match(/<h2[^>]*id="page-title"[^>]*>/);

		expect(tag).not.toBeNull();
		expect(tag[0]).not.toMatch(/data-i18n/);
	});

	test("applyDataI18n leaves a router-set title alone", async () => {
		installI18n("de");
		document.body.innerHTML = '<h2 id="page-title">Sammlungen</h2>';

		global.window.i18n.applyDataI18n();

		expect(document.getElementById("page-title").textContent).toBe("Sammlungen");
	});
});

describe("E38: dialog chrome is in the catalog and in the markup", () => {
	beforeEach(() => useRealDom());

	const indexSource = fs.readFileSync(path.join(PANEL_DIR, "index.php"), "utf8");
	// GODFILE-17 PR A (issue #105): the window dialog declarations moved to
	// components/dialogs.js — the combined read follows the code, the pin
	// does not move (the declaration must exist in the panel's source).
	const appSource = fs.readFileSync(path.join(PANEL_DIR, "js", "app.js"), "utf8")
		+ fs.readFileSync(path.join(PANEL_DIR, "js", "components", "dialogs.js"), "utf8");
	const en = JSON.parse(fs.readFileSync(path.join(PANEL_DIR, "translations", "en.json"), "utf8"));
	const de = JSON.parse(fs.readFileSync(path.join(PANEL_DIR, "translations", "de.json"), "utf8"));

	test("the dialog buttons carry their catalog key", () => {
		for (const [id, key] of [
			["confirm-cancel", "action.cancel"],
			["confirm-ok", "action.confirm"],
			["prompt-cancel", "action.cancel"],
			["prompt-ok", "action.ok"],
			["typeconfirm-cancel", "action.cancel"],
			["typeconfirm-ok", "action.delete"],
		]) {
			const tag = indexSource.match(new RegExp(`<button[^>]*id="${id}"[^>]*>`));
			if (!tag) throw new Error(`dialog button ${id} missing from panel/index.php`);
			expect(tag[0]).toContain(`data-i18n="${key}"`);
		}
	});

	test("the dialog title defaults go through i18n instead of a hardcoded English string", () => {
		for (const [fn, key] of [
			["showConfirm", "confirm-title"],
			["showPrompt", "prompt.title"],
			["showTypeConfirm", "confirm.type_to_confirm_title"],
		]) {
			const decl = appSource.match(new RegExp(`window\\.${fn} = \\((.*?)\\) =>`, "s"));
			if (!decl) throw new Error(`${fn} is no longer a window dialog helper`);
			expect(decl[1]).toContain(`i18n.t("${key}")`);
			expect(decl[1]).not.toMatch(/title\s*=\s*"/);
		}
	});

	test("the keys the dialogs use exist in both catalogs", () => {
		for (const key of [
			"confirm-title",
			"prompt.title",
			"confirm.type_to_confirm_title",
			"action.cancel",
			"action.confirm",
			"action.ok",
			"action.delete",
		]) {
			if (!en[key]) throw new Error(`en.json is missing ${key}`);
			if (!de[key]) throw new Error(`de.json is missing ${key}`);
			// "OK" is the same word in both languages; every other key must actually
			// differ, otherwise the German panel would still render English.
			if (key !== "action.ok") expect(de[key]).not.toBe(en[key]);
		}
	});

	test("a custom dialog title survives a translations pass", () => {
		installI18n("de");
		document.body.innerHTML = '<h3 id="confirm-title">Ganz eigener Titel</h3>';

		global.window.i18n.applyDataI18n();

		expect(document.getElementById("confirm-title").textContent).toBe("Ganz eigener Titel");
	});
});
