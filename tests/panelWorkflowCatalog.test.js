/**
 * PANELUI-26 — the measured bulk controls and entry validation messages use
 * the active en/de catalogs, with the approved wording and interpolation.
 */

const fs = require("fs");
const path = require("path");

const panelDir = path.join(__dirname, "..", "panel");
const read = (relativePath) =>
	fs.readFileSync(path.join(panelDir, relativePath), "utf8");
const en = JSON.parse(read("translations/en.json"));
const de = JSON.parse(read("translations/de.json"));
const { I18n } = require("../panel/js/i18n.js");

const validationKeys = [
	"required",
	"email",
	"url",
	"number",
	"min",
	"max",
	"select",
	"multiselect",
	"date",
	"time",
];

const approved = {
	required: [
		"{field} is required.",
		"{field} ist erforderlich.",
	],
	email: [
		"{field} must be a valid email address.",
		"{field} muss eine gültige E-Mail-Adresse sein.",
	],
	url: [
		"{field} must be a valid URL.",
		"{field} muss eine gültige URL sein.",
	],
	number: [
		"{field} must be a valid number.",
		"{field} muss eine gültige Zahl sein.",
	],
	min: [
		"{field} must be at least {min}.",
		"{field} muss mindestens {min} sein.",
	],
	max: [
		"{field} must be at most {max}.",
		"{field} muss höchstens {max} sein.",
	],
	select: [
		"Please select a valid option for {field}.",
		"Bitte wählen Sie eine gültige Option für {field} aus.",
	],
	multiselect: [
		"Please select at least one option for {field}.",
		"Bitte wählen Sie mindestens eine Option für {field} aus.",
	],
	date: [
		"{field} must be a valid date.",
		"{field} muss ein gültiges Datum sein.",
	],
	time: [
		"{field} must be a valid time.",
		"{field} muss eine gültige Uhrzeit sein.",
	],
};

function translator(locale) {
	const instance = new I18n();
	instance.locale = locale;
	instance.defaultLocale = "en";
	instance.fallbackLocale = "en";
	instance.translations = { en, de };
	return instance;
}

function placeholders(value) {
	return (value.match(/\{\w+\}/g) || []).sort();
}

function interpolated(key, locale) {
	const template = approved[key][locale === "en" ? 0 : 1];
	return template
		.replace("{field}", "Titel")
		.replace("{min}", "3")
		.replace("{max}", "9");
}

describe("PANELUI-26 catalog wording and parity", () => {
	test.each(validationKeys)("validation.%s has the approved en/de wording", (key) => {
		const catalogKey = `validation.${key}`;
		expect(en[catalogKey]).toBe(approved[key][0]);
		expect(de[catalogKey]).toBe(approved[key][1]);
		expect(placeholders(en[catalogKey])).toEqual(placeholders(de[catalogKey]));
	});

	test("the active catalogs have identical keys and placeholder sets", () => {
		expect(Object.keys(de).sort()).toEqual(Object.keys(en).sort());
		const mismatches = Object.keys(en).filter(
			(key) =>
				placeholders(en[key]).join(",") !== placeholders(de[key]).join(","),
		);
		expect(mismatches).toEqual([]);
	});

	test.each(validationKeys)("validation.%s interpolates in both locales", (key) => {
		for (const locale of ["en", "de"]) {
			expect(
				translator(locale).t(`validation.${key}`, {
					field: "Titel",
					min: 3,
					max: 9,
				}),
			).toBe(interpolated(key, locale));
		}
	});

	test("the selected bulk labels preserve English and localize German", () => {
		expect(en["bulk.selected"]).toBe("{count} selected");
		expect(de["bulk.selected"]).toBe("{count} ausgewählt");
		expect(en["bulk.delete_selected"]).toBe("Delete Selected");
		expect(de["bulk.delete_selected"]).toBe("Ausgewählte löschen");
		expect(en["bulk.publish"]).toBe("Publish Selected");
		expect(de["bulk.publish"]).toBe("Ausgewählte veröffentlichen");
		expect(en["bulk.unpublish"]).toBe("Unpublish Selected");
		expect(de["bulk.unpublish"]).toBe("Ausgewählte entöffentlichen");
		expect(translator("de").t("bulk.selected", { count: 2 })).toBe(
			"2 ausgewählt",
		);
	});
});

describe("PANELUI-26 source wiring", () => {
	test("the entry bulk bar reads every measured label and count from the catalog", () => {
		const source = read("js/components/bulkOperations.js");
		expect(source).toContain(
			'i18n.t("bulk.selected", { count: selectedEntries.length })',
		);
		expect(source).toContain('i18n.t("bulk.publish")');
		expect(source).toContain('i18n.t("bulk.unpublish")');
		expect(source).toContain('i18n.t("bulk.delete_selected")');
		expect(source).not.toContain("Publish Selected</button>");
		expect(source).not.toContain("Unpublish Selected</button>");
		expect(source).not.toContain("Delete Selected</button>");
		expect(source).not.toContain("${selectedEntries.length} selected");
	});

	test("every validation message is a catalog read with field interpolation", () => {
		const source = read("js/components/entryActions.js");
		for (const key of validationKeys) {
			expect(source).toContain(`i18n.t("validation.${key}"`);
		}
		expect(source).not.toContain("is required.");
		expect(source).not.toContain("must be a valid email address.");
		expect(source).not.toContain("must be a valid URL.");
		expect(source).not.toContain("must be a valid number.");
		expect(source).not.toContain("must be at least");
		expect(source).not.toContain("must be at most");
		expect(source).not.toContain("Please select a valid option");
		expect(source).not.toContain("Please select at least one option");
		expect(source).not.toContain("must be a valid date.");
		expect(source).not.toContain("must be a valid time.");
	});
});

describe("PANELUI-26 rendered locale behavior", () => {
	const proto = Object.getPrototypeOf(document);
	const state = { selectedEntries: [], selectedFiles: [] };
	const storeMock = {
		get: jest.fn((key) => state[key]),
		set: jest.fn((key, value) => {
			state[key] = value;
		}),
		can: jest.fn(() => true),
	};
	const escapeHtml = (value) =>
		String(value ?? "").replace(
			/[&<>"']/g,
			(char) =>
				({
					"&": "&amp;",
					"<": "&lt;",
					">": "&gt;",
					'"': "&quot;",
					"'": "&#39;",
				})[char],
		);

	function useLocale(locale) {
		const instance = translator(locale);
		global.i18n = instance;
		window.i18n = instance;
	}

	function validationForm(type, value, schema = {}) {
		document.body.innerHTML = "";
		const form = document.createElement("form");
		const field = document.createElement("input");
		field.name = "field";
		field.value = value;
		form.appendChild(field);
		document.body.appendChild(form);
		return {
			form,
			schema: { field: { type, label: "Titel", ...schema } },
		};
	}

	beforeAll(() => {
		global.document.getElementById = (id) =>
			proto.getElementById.call(document, id);
		global.document.querySelectorAll = (selector) =>
			proto.querySelectorAll.call(document, selector);
		global.document.querySelector = (selector) =>
			proto.querySelector.call(document, selector);
		global.CSS = { escape: (value) => String(value) };
		window.CSS = global.CSS;
		global.registerAction = jest.fn();
		window.registerAction = global.registerAction;
		global.store = storeMock;
		window.store = storeMock;
		global.escapeHtml = escapeHtml;
		window.escapeHtml = escapeHtml;
		useLocale("en");
		require("../panel/js/components/entryActions.js");
		require("../panel/js/components/bulkOperations.js");
	});

	beforeEach(() => {
		document.body.innerHTML = "";
		state.selectedEntries = [];
		state.selectedFiles = [];
		storeMock.get.mockImplementation((key) => state[key]);
		storeMock.set.mockImplementation((key, value) => {
			state[key] = value;
		});
		storeMock.can.mockImplementation(() => true);
		useLocale("en");
	});

	test.each([
		["en", "2 selected", "Publish Selected", "Unpublish Selected", "Delete Selected"],
		[
			"de",
			"2 ausgewählt",
			"Ausgewählte veröffentlichen",
			"Ausgewählte entöffentlichen",
			"Ausgewählte löschen",
		],
	])(
		"the %s bulk bar renders the catalog count and all three controls",
		(locale, count, publish, unpublish, remove) => {
			useLocale(locale);
			document.body.innerHTML = '<div class="bulk-entry-actions"></div>';
			state.selectedEntries = ["e1", "e2"];
			window.updateBulkActionBar();
			const bar = document.querySelector(".bulk-entry-actions");
			expect(bar.textContent).toContain(count);
			expect(bar.textContent).toContain(publish);
			expect(bar.textContent).toContain(unpublish);
			expect(bar.textContent).toContain(remove);
		},
	);

	test.each([
		["required", "text", "", { required: true }],
		["email", "email", "not-an-email", {}],
		["url", "url", "not a url", {}],
		["number", "number", "not-a-number", {}],
		["min", "number", "2", { min: 3 }],
		["max", "number", "10", { max: 9 }],
		["date", "date", "not-a-date", {}],
		["time", "time", "25:99", {}],
	])("validateForm renders the %s error in both locales", (key, type, value, schema) => {
		for (const locale of ["en", "de"]) {
			useLocale(locale);
			const { form, schema: formSchema } = validationForm(type, value, schema);
			expect(window.validateForm(form, formSchema)).toEqual({
				field: interpolated(key, locale),
			});
		}
	});
});
