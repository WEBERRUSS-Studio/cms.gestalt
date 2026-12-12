/**
 * GODFILE-14 — the entry source panel module (issue #101).
 *
 * The translation source/reference panels, their copy actions and the
 * progress bar. The pins below are the module seam's contract: the surface
 * the façade exposes and the behaviours the panel's buttons read.
 */

require("../panel/js/components/entryFields.js");
global.registerAction = jest.fn();
require("../panel/js/components/entrySourcePanel.js");
// The IIFEs registered their actions at require time — snapshot the list
// before any test clears the mock.
const registeredActions = global.registerAction.mock.calls.map((c) => c[0]);

describe("entrySourcePanel — the source/reference panels (GODFILE-14)", () => {
	beforeEach(() => {
		global.store = {
			get: (key) => (key === "collectionFormSchema" ? { title: {} } : null),
			can: () => true,
		};
		global.i18n = { t: (k) => k };
		global.showToast = jest.fn();
		global.escapeHtml = (s) => String(s);
		global.icon = () => "";
		jest.clearAllMocks();
	});

	test("the module exposes its five names and registers its three actions", () => {
		for (const name of [
			"toggleSourcePanel",
			"toggleReferencePanel",
			"copyFieldSource",
			"copyAllFromSource",
			"updateTranslationProgress",
		]) {
			expect(typeof window.EntrySourcePanel[name]).toBe("function");
		}
		expect(registeredActions).toEqual([
			"txToggleSourcePanel",
			"txCopyAllFromSource",
			"txToggleReferencePanel",
		]);
	});

	test("the source panel toggle collapses its fields and remembers it", () => {
		const fields = { style: { display: "" } };
		const toggle = { textContent: "▼" };
		const panel = {
			classList: { toggle: jest.fn(() => true) }, // isCollapsed
			querySelector: jest.fn((sel) =>
				sel === ".translation-source-fields" ? fields : toggle,
			),
		};
		global.document.getElementById = jest.fn(() => panel);
		window.localStorage.setItem("gestalt.sourcePanelCollapsed", "stale");
		window.EntrySourcePanel.toggleSourcePanel();
		expect(panel.classList.toggle).toHaveBeenCalledWith("collapsed");
		expect(fields.style.display).toBe("none");
		expect(toggle.textContent).toBe("▶");
		expect(window.localStorage.getItem("gestalt.sourcePanelCollapsed")).toBe(
			"true",
		);
	});

	test("copy-all copies each row's source value into its input and reports", () => {
		const input = {
			value: "",
			classList: { add: jest.fn(), remove: jest.fn() },
			dispatchEvent: jest.fn(),
		};
		const row = {
			dataset: { fieldName: "title" },
			querySelector: jest.fn((sel) =>
				sel === ".field-source-value"
					? { textContent: "Quelltext" }
					: sel === "#field-title"
						? input
						: null,
			),
		};
		global.document.querySelectorAll = jest.fn(() => [row]);
		window.EntrySourcePanel.copyAllFromSource();
		expect(input.value).toBe("Quelltext");
		expect(input.dispatchEvent).toHaveBeenCalledTimes(2); // input + change
		expect(global.showToast).toHaveBeenCalled();
	});

	test("updateTranslationProgress is a no-op without the form", () => {
		global.document.getElementById = jest.fn(() => null);
		expect(() =>
			window.EntrySourcePanel.updateTranslationProgress(),
		).not.toThrow();
	});
});