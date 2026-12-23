/**
 * PANELUI-25 — the bulk delete confirmation and outcome copy is catalog-bound.
 */

const fs = require("fs");
const path = require("path");

const panelDir = path.join(__dirname, "..", "panel");
const read = (relativePath) =>
	fs.readFileSync(path.join(panelDir, relativePath), "utf8");
const en = JSON.parse(read("translations/en.json"));
const de = JSON.parse(read("translations/de.json"));

describe("PANELUI-25 bulk delete catalog", () => {
	test("carries the approved confirmation and outcome wording in both locales", () => {
		expect(en["confirm.delete_entries"]).toBe(
			"Delete {count} selected entry(ies)? Depending on the collection, they move to the trash or are permanently deleted.",
		);
		expect(de["confirm.delete_entries"]).toBe(
			"{count} ausgewählte Eintrag(e) löschen? Je nach Sammlung werden sie in den Papierkorb verschoben oder endgültig gelöscht.",
		);
		expect(en["toast.entries_trashed"]).toBe(
			"{count} entry(ies) moved to the trash.",
		);
		expect(de["toast.entries_trashed"]).toBe(
			"{count} Eintrag(e) in den Papierkorb verschoben.",
		);
		expect(en["toast.entries_permanently_deleted"]).toBe(
			"{count} entry(ies) permanently deleted.",
		);
		expect(de["toast.entries_permanently_deleted"]).toBe(
			"{count} Eintrag(e) endgültig gelöscht.",
		);
	});

	test("uses the API's nested trashed result instead of a hardcoded claim", () => {
		const source = read("js/components/bulkOperations.js");
		expect(source).toContain('i18n.t("confirm.delete_entries"');
		expect(source).toContain("result.data?.trashed");
		expect(source).not.toContain("This cannot be undone.");
	});
});
