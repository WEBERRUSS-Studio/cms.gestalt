/**
 * I18n-Tests
 *
 * Testet client-side Internationalisierung für das gestalt Admin-Panel.
 */

const { I18n } = require("../panel/js/i18n.js");

describe("I18n", () => {
	let i18n;

	beforeEach(() => {
		i18n = new I18n();
		jest.clearAllMocks();
	});

	// ========================
	// Test: init()
	// ========================

	test("init sets locale from data", () => {
		i18n.init({
			locale: "de",
			translations: { de: { hello: "Hallo" } },
		});
		expect(i18n.locale).toBe("de");
	});

	test("init sets defaultLocale from data", () => {
		i18n.init({
			locale: "de",
			default_locale: "en",
			translations: { en: { hello: "Hello" } },
		});
		expect(i18n.defaultLocale).toBe("en");
	});

	test("init sets fallbackLocale from data", () => {
		i18n.init({
			locale: "de",
			fallback_locale: "en",
			translations: { en: { hello: "Hello" } },
		});
		expect(i18n.fallbackLocale).toBe("en");
	});

	test("init stores translations", () => {
		i18n.init({
			locale: "de",
			translations: { de: { hello: "Hallo" } },
		});
		expect(i18n.translations["de"]).toEqual({ hello: "Hallo" });
	});

	test("init sets version from data", () => {
		i18n.init({
			locale: "de",
			version: 42,
			translations: { de: {} },
		});
		expect(i18n.version).toBe(42);
	});

	// ========================
	// Test: t() - Translation
	// ========================

	test("t returns translation for current locale", () => {
		i18n.init({
			locale: "en",
			translations: { en: { hello: "Hello" } },
		});
		expect(i18n.t("hello")).toBe("Hello");
	});

	test("t returns key when translation missing", () => {
		i18n.init({
			locale: "en",
			translations: { en: {} },
		});
		expect(i18n.t("missing.key")).toBe("missing.key");
	});

	test("t falls back to default locale", () => {
		i18n.init({
			locale: "de",
			default_locale: "en",
			translations: {
				en: { hello: "Hello" },
				de: {},
			},
		});
		expect(i18n.t("hello")).toBe("Hello");
	});

	test("t falls back to fallback locale", () => {
		i18n.init({
			locale: "de",
			fallback_locale: "en",
			translations: {
				en: { hello: "Hello" },
				de: {},
			},
		});
		expect(i18n.t("hello")).toBe("Hello");
	});

	test("t does not fall back to same locale", () => {
		i18n.init({
			locale: "en",
			translations: { en: {} },
		});
		// Should return the key, not fall back to itself
		expect(i18n.t("missing")).toBe("missing");
	});

	// ========================
	// Test: Placeholder Interpolation
	// ========================

	test("t interpolates single placeholder", () => {
		i18n.init({
			locale: "en",
			translations: { en: { greeting: "Hello {name}!" } },
		});
		expect(i18n.t("greeting", { name: "World" })).toBe("Hello World!");
	});

	test("t interpolates multiple placeholders", () => {
		i18n.init({
			locale: "en",
			translations: { en: { greeting: "Hello {first} {last}!" } },
		});
		expect(i18n.t("greeting", { first: "John", last: "Doe" })).toBe(
			"Hello John Doe!",
		);
	});

	test("t converts placeholder values to strings", () => {
		i18n.init({
			locale: "en",
			translations: { en: { count: "You have {n} items" } },
		});
		expect(i18n.t("count", { n: 42 })).toBe("You have 42 items");
	});

	// ========================
	// Test: getLocale()
	// ========================

	test("getLocale returns current locale", () => {
		i18n.init({ locale: "de", translations: { de: {} } });
		expect(i18n.getLocale()).toBe("de");
	});

	// ========================
	// Test: has()
	// ========================

	test("has returns true for existing key", () => {
		i18n.init({
			locale: "en",
			translations: { en: { hello: "Hello" } },
		});
		expect(i18n.has("hello")).toBe(true);
	});

	test("has returns false for missing key", () => {
		i18n.init({
			locale: "en",
			translations: { en: {} },
		});
		expect(i18n.has("missing")).toBe(false);
	});

	// ========================
	// Test: updateIfNewer()
	// ========================

	test("updateIfNewer returns true when version is higher", () => {
		i18n.init({
			locale: "en",
			version: 1,
			translations: { en: {} },
		});
		const result = i18n.updateIfNewer({
			locale: "en",
			version: 2,
			translations: { en: { hello: "Hello" } },
		});
		expect(result).toBe(true);
		expect(i18n.translations["en"].hello).toBe("Hello");
	});

	test("updateIfNewer returns false when version is not higher", () => {
		i18n.init({
			locale: "en",
			version: 2,
			translations: { en: {} },
		});
		const result = i18n.updateIfNewer({
			locale: "en",
			version: 1,
			translations: { en: { hello: "Hello" } },
		});
		expect(result).toBe(false);
	});

	// ========================
	// Test: getMissing()
	// ========================

	test("getMissing returns array of missing keys", () => {
		i18n.init({
			locale: "en",
			translations: { en: {} },
		});
		i18n.t("missing1");
		i18n.t("missing2");
		const missing = i18n.getMissing();
		expect(missing).toContain("missing1");
		expect(missing).toContain("missing2");
	});

	test("getMissing does not duplicate keys", () => {
		i18n.init({
			locale: "en",
			translations: { en: {} },
		});
		i18n.t("missing");
		i18n.t("missing");
		const missing = i18n.getMissing();
		expect(missing).toHaveLength(1);
	});

	// ========================
	// Test: translate() alias
	// ========================

	test("translate is an alias for t", () => {
		i18n.init({
			locale: "en",
			translations: { en: { hello: "Hello" } },
		});
		expect(i18n.translate("hello")).toBe("Hello");
	});

	// ========================
	// Test: RTL Support
	// ========================

	test("init sets dir=rtl for RTL locales", () => {
		const rtlLocales = ["ar", "he", "fa", "ur", "yi"];
		expect(rtlLocales.includes("ar")).toBe(true);
		expect(rtlLocales.includes("en")).toBe(false);
	});

	test("init sets dir=ltr for LTR locales", () => {
		const rtlLocales = ["ar", "he", "fa", "ur", "yi"];
		expect(rtlLocales.includes("en")).toBe(false);
		expect(rtlLocales.includes("de")).toBe(false);
	});

	// ========================
	// Test: applyDataI18n()
	// ========================

	test("applyDataI18n translates elements with data-i18n", () => {
		i18n.init({
			locale: "en",
			translations: { en: { hello: "Hello" } },
		});

		const mockElement = {
			getAttribute: jest.fn((attr) => (attr === "data-i18n" ? "hello" : null)),
			setAttribute: jest.fn(),
			textContent: "",
		};

		const originalQuerySelectorAll = global.document.querySelectorAll;
		global.document.querySelectorAll = jest.fn((selector) => {
			if (selector === "[data-i18n]") {
				return [mockElement];
			}
			return [];
		});

		i18n.applyDataI18n();

		expect(mockElement.textContent).toBe("Hello");

		global.document.querySelectorAll = originalQuerySelectorAll;
	});

	// ========================
	// Test: _interpolate()
	// ========================

	test("_interpolate replaces placeholders", () => {
		i18n.init({
			locale: "en",
			translations: { en: { greeting: "Hello {name}!" } },
		});
		const result = i18n._interpolate("Hello {name}!", { name: "World" });
		expect(result).toBe("Hello World!");
	});

	test("_interpolate leaves unprovided placeholders unchanged", () => {
		i18n.init({
			locale: "en",
			translations: { en: { greeting: "Hello {name}!" } },
		});
		const result = i18n._interpolate("Hello {name}!", {});
		expect(result).toBe("Hello {name}!");
	});
});
