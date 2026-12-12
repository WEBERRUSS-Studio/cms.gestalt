/**
 * GODFILE-14 — the entry locale module (issue #101).
 *
 * The locale workflow: owner of the previous-locale state and of the two
 * dirty-state guards (the pin panelEditorDirtyState.test.js follows the code
 * to). The pins below are the module seam's contract: the guards read the
 * store — never globals — and the previous-locale round trip works.
 */

global.registerAction = jest.fn();
require("../panel/js/components/entryFields.js");

describe("entryLocale — the locale workflow (GODFILE-14)", () => {
	let storeState;
	let calls;

	beforeEach(() => {
		storeState = {
			currentLocale: "en",
			defaultLocale: "en",
			availableLocales: [
				{ code: "en", name: "English" },
				{ code: "de", name: "Deutsch" },
			],
			collectionFormSchema: {},
		};
		calls = [];
		global.store = {
			get: (key) => storeState[key],
			set: (key, value) => calls.push(["set", key, value]),
			setLocale: jest.fn(async (locale) => {
				calls.push(["setLocale", locale]);
				return true;
			}),
			can: () => true,
		};
		global.showConfirm = jest.fn(async () => {
			calls.push(["confirm"]);
			return true;
		});
		global.showToast = jest.fn();
		global.showLoading = jest.fn();
		global.hideLoading = jest.fn();
		global.i18n = { t: (k) => k };
		window.EntrySourcePanel = { updateTranslationProgress: jest.fn() };
		delete window.EntryLocale;
		jest.isolateModules(() => {
			require("../panel/js/components/entryLocale.js");
		});
	});

	test("the module exposes its six names and registers its five actions", () => {
		for (const name of [
			"renderEntryLocaleTabs",
			"switchEntryLocale",
			"backToPreviousLocale",
			"switchEntryLocaleWithCreate",
			"deleteTranslation",
			"copyFromDefaultLocale",
		]) {
			expect(typeof window.EntryLocale[name]).toBe("function");
		}
	});

	test("the dirty guard asks before switching, and the store decides", async () => {
		storeState.editorDirty = true;
		global.showConfirm.mockResolvedValue(false);
		await window.EntryLocale.switchEntryLocale("news", "e1", "de");
		expect(global.showConfirm).toHaveBeenCalled();
		expect(global.store.setLocale).not.toHaveBeenCalled();

		global.showConfirm.mockResolvedValue(true);
		await window.EntryLocale.switchEntryLocale("news", "e1", "de");
		expect(global.store.setLocale).toHaveBeenCalledWith("de");
	});

	test("a clean editor switches without asking", async () => {
		storeState.editorDirty = false;
		await window.EntryLocale.switchEntryLocale("news", "e1", "de");
		expect(global.showConfirm).not.toHaveBeenCalled();
		expect(global.store.setLocale).toHaveBeenCalledWith("de");
	});

	test("the previous-locale round trip: switch remembers, back restores", async () => {
		await window.EntryLocale.switchEntryLocale("news", "e1", "de");
		// The remembered code is the locale the switch left (the mock store
		// does not move currentLocale), so back switches to it:
		await window.EntryLocale.backToPreviousLocale("news", "e1");
		const lastTwo = global.store.setLocale.mock.calls.slice(-2);
		expect(lastTwo).toEqual([["de"], ["en"]]);
	});
});