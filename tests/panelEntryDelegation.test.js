/**
 * GODFILE-14 — the entry delegation module + the façade's public surface
 * (issue #101).
 *
 * Two seams in one file because they are one contract: the delegation module
 * wires the live-update listeners and the split view, and the façade
 * (entryEditor.js) exposes window.TranslationUX — the 17-key surface every
 * consumer reads. The pins below prove both: the module's behaviour, and the
 * façade resolving every key through the module namespaces.
 */

global.registerAction = jest.fn();
require("../panel/js/components/entryFields.js");
require("../panel/js/components/entryRender.js");
require("../panel/js/components/entryLocale.js");
require("../panel/js/components/entrySourcePanel.js");
require("../panel/js/components/entryDelegation.js");
require("../panel/js/components/entryEditor.js");
// The IIFEs registered their actions at require time — snapshot before any
// test clears the mock.
const registeredActions = global.registerAction.mock.calls.map((c) => c[0]);

describe("entryDelegation — the live-update wiring (GODFILE-14)", () => {
	beforeEach(() => {
		global.store = {
			get: (key) => (key === "collectionFormSchema" ? { title: {} } : null),
			can: () => true,
		};
		global.i18n = { t: (k) => k };
		global.escapeHtml = (s) => String(s);
		global.icon = () => "";
		jest.clearAllMocks();
	});

	test("the module exposes its two names and registers its action", () => {
		expect(typeof window.EntryDelegation.initEventDelegation).toBe("function");
		expect(typeof window.EntryDelegation.toggleSplitView).toBe("function");
		expect(registeredActions).toContain("txToggleSplitView");
	});

	test("initEventDelegation wires without the form present (defensive)", () => {
		global.document.getElementById = jest.fn(() => null);
		expect(() => window.EntryDelegation.initEventDelegation()).not.toThrow();
	});

	test("toggleSplitView flips the container class and the button state", () => {
		const container = { classList: { toggle: jest.fn(() => true) } };
		const btn = { classList: { toggle: jest.fn() } };
		global.document.querySelector = jest.fn(() => container);
		global.document.getElementById = jest.fn((id) =>
			id === "split-view-btn" ? btn : null,
		);
		window.localStorage.setItem("gestalt.splitView", "stale");
		window.EntryDelegation.toggleSplitView();
		expect(container.classList.toggle).toHaveBeenCalledWith("split-view");
		expect(btn.classList.toggle).toHaveBeenCalledWith("active", true);
		expect(window.localStorage.getItem("gestalt.splitView")).toBe("true");
	});
});

describe("the façade — window.TranslationUX resolves every key (GODFILE-14)", () => {
	test("all 17 surface keys are functions, through the module namespaces", () => {
		const surface = [
			"renderEntryForm",
			"renderEntryLocaleTabs",
			"generateFieldsHtmlWithSource",
			"calculateTranslationProgress",
			"getProgressLevelClass",
			"toggleSourcePanel",
			"toggleReferencePanel",
			"toggleSplitView",
			"copyFieldSource",
			"copyAllFromSource",
			"updateTranslationProgress",
			"switchEntryLocale",
			"switchEntryLocaleWithCreate",
			"backToPreviousLocale",
			"copyFromDefaultLocale",
			"deleteTranslation",
			"renderMissingFieldsIndicator",
		];
		expect(Object.keys(window.TranslationUX).sort()).toEqual(
			[...surface].sort(),
		);
		for (const key of surface) {
			expect(typeof window.TranslationUX[key]).toBe("function");
		}
	});

	test("the façade resolves to the module functions, not copies", () => {
		expect(window.TranslationUX.renderEntryForm).toBe(
			window.EntryRender.renderEntryForm,
		);
		expect(window.TranslationUX.calculateTranslationProgress).toBe(
			window.EntryFields.calculateTranslationProgress,
		);
		expect(window.TranslationUX.updateTranslationProgress).toBe(
			window.EntrySourcePanel.updateTranslationProgress,
		);
		expect(window.TranslationUX.switchEntryLocale).toBe(
			window.EntryLocale.switchEntryLocale,
		);
	});
});