/**
 * E36 — the panel UI language follows the server's detected locale.
 *
 * Measured in the live panel (Apache route, logged in, 2026-10-04):
 *
 *   request                       server answer
 *   ---------------------------   -----------------------------
 *   ui.php                        de   (session, Locale::detect)
 *   ui.php?locale=en              en   (what the panel sent)
 *   ui.php?locale=de              de
 *
 *   localStorage['gestalt.uiLocale']  null
 *   store.state.uiLocale              en     <- from default_locale
 *   i18n.getLocale() after reload     en     <- server said de
 *
 * `Api.setLocale()` wrote the session and nothing ever read it back: the boot
 * derived the UI language from localStorage-or-default and pinned `?locale=` on
 * every translations request. A language switch therefore survived only in the
 * browser that made it.
 *
 * Source of truth (owner decision 2026-10-04): the server's detected locale —
 * URL prefix -> session -> browser header -> config default. An explicit local
 * choice stays a local override.
 */

const { Store } = require("../panel/js/store.js");

const LOCALES = [
	{ code: "en", name: "English", is_default: true },
	{ code: "de", name: "Deutsch", is_default: false },
];

function localePayload(overrides = {}) {
	return {
		success: true,
		data: {
			locales: LOCALES,
			default_locale: "en",
			locale: "de",
			...overrides,
		},
	};
}

function installI18n() {
	const applied = [];
	global.window.i18n = {
		locale: "en",
		init(data) {
			this.locale = data.locale || "en";
			applied.push(this.locale);
		},
		applyDataI18n() {},
		getLocale() {
			return this.locale;
		},
	};
	return applied;
}

/**
 * jsdom exposes localStorage as a getter on Window, so `global.localStorage = mock`
 * silently does nothing (measured: bare `localStorage` inside panel code still saw the
 * real Storage). Only defineProperty replaces it — tests/setup.js assigns and has never
 * taken effect; this helper does it the way that works.
 */
function installLocalStorage(initial = null) {
	const values = new Map(
		initial === null ? [] : [["gestalt.uiLocale", initial]],
	);
	const mock = {
		getItem: jest.fn((key) => (values.has(key) ? values.get(key) : null)),
		setItem: jest.fn((key, value) => values.set(key, String(value))),
		removeItem: jest.fn((key) => values.delete(key)),
		clear: jest.fn(() => values.clear()),
	};
	Object.defineProperty(globalThis, "localStorage", {
		value: mock,
		configurable: true,
		writable: true,
	});
	return mock;
}

describe("Panel UI locale follows the server (E36)", () => {
	let store;

	beforeEach(() => {
		global.cms_permissions = ["page.view"];
		installLocalStorage();
		global.api.getLocales = jest.fn().mockResolvedValue(localePayload());
		global.api.setLocale = jest.fn().mockResolvedValue({ success: true });
		global.api.getUITranslations = jest.fn(async (locale) => ({
			success: true,
			data: {
				locale,
				translations: {
					[locale]: {
						"panel.dashboard": locale === "de" ? "Übersicht" : "Dashboard",
					},
				},
				default_locale: "en",
				fallback_locale: "en",
				version: 3,
			},
		}));
		installI18n();
		store = new Store();
		jest.clearAllMocks();
	});

	test("boot takes the UI language from the server when no local choice exists", async () => {
		await store.loadLocales();

		expect(store.state.uiLocale).toBe("de");
	});

	test("that value is the one the translations are loaded with", async () => {
		await store.loadLocales();
		await store.loadTranslations();

		expect(global.api.getUITranslations).toHaveBeenCalledWith("de");
		expect(global.window.i18n.getLocale()).toBe("de");
	});

	test("an explicit local choice stays an override", async () => {
		installLocalStorage("en");

		await store.loadLocales();

		expect(store.state.uiLocale).toBe("en");
	});

	test("a local choice that is not an available locale is ignored", async () => {
		installLocalStorage("fr");

		await store.loadLocales();

		expect(store.state.uiLocale).toBe("de");
	});

	test("a server without the locale field still boots (older endpoint)", async () => {
		global.api.getLocales = jest.fn().mockResolvedValue(
			localePayload({ locale: undefined }),
		);

		await store.loadLocales();

		expect(store.state.uiLocale).toBe("en");
	});

	test("switching the UI language works without a browser restart", async () => {
		const local = installLocalStorage();
		await store.loadLocales();
		await store.loadTranslations();

		const ok = await store.setUILocale("en");

		expect(ok).toBe(true);
		// persisted on both sides: the server session and the local override
		expect(global.api.setLocale).toHaveBeenCalledWith("en");
		expect(local.setItem).toHaveBeenCalledWith("gestalt.uiLocale", "en");
		// and applied immediately
		expect(global.api.getUITranslations).toHaveBeenLastCalledWith("en");
		expect(global.window.i18n.getLocale()).toBe("en");
	});

	test("a rejected locale is not applied", async () => {
		await store.loadLocales();
		await store.loadTranslations();

		const ok = await store.setUILocale("xx");

		expect(ok).toBe(false);
		expect(global.api.setLocale).not.toHaveBeenCalled();
		expect(global.window.i18n.getLocale()).toBe("de");
	});
});
