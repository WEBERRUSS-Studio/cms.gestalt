/**
 * PANELUI-15 (issue #516) — the dialog contract wave.
 *
 * The QUALITY-46/52 contract (focus-in, Tab trap, Escape, focus return)
 * extended to the three modal families the wave missed: the revision
 * modals, the create-folder modal and the collection wizard. The shape is
 * the shortcuts modal's (keyboardShortcuts.js): capture the trigger,
 * focus-in on open, trapDialogFocus at the open path, release + focus
 * return at the close path.
 *
 * The Tab trail itself is measured in e2e (96-a11y.spec.js — jsdom has no
 * client rects, so the trap's focusables filter empties here); these pins
 * hold the source contract and the wizard's catalog wiring.
 */

const fs = require("fs");
const path = require("path");

const PANEL_DIR = path.join(__dirname, "..", "panel");
const read = (rel) => fs.readFileSync(path.join(PANEL_DIR, rel), "utf8");
const en = JSON.parse(read("translations/en.json"));
const de = JSON.parse(read("translations/de.json"));

const count = (src, needle) =>
	(src.match(new RegExp(needle.replace(/[.*+?^${}()|[\]\\]/g, "\\$&"), "g")) ||
		[]).length;

describe("the dialog contract wave — the three families inside the contract", () => {
	test("revisionHistory.js: both open paths trap, the close releases and returns", () => {
		const src = read("js/components/revisionHistory.js");
		// Two open paths (entry + page variants) arm the shared trap; the
		// trap is the shared seam (trapDialogFocus), Escape = the close.
		expect(count(src, "armRevisionTrap(triggerEl)")).toBe(2);
		expect(src).toContain("trapDialogFocus(modal, closeRevisionHistory)");
		// The close path releases the trap and hands focus back.
		expect(src).toContain("revisionTrapRelease");
		expect(src).toMatch(/closeRevisionHistory[\s\S]{0,600}revisionTrapRelease\(\)/);
		expect(src).toMatch(/revisionTrapTrigger[\s\S]*\.focus\(\)/);
	});

	test("fileArea.js: the create-folder modal traps and returns", () => {
		const src = read("js/components/fileArea.js");
		expect(src).toContain("armFolderTrap(");
		expect(src).toContain("trapDialogFocus(modal, closeCreateFolderModal)");
		expect(src).toContain("folderTrapRelease");
		expect(src).toMatch(/closeCreateFolderModal[\s\S]{0,400}folderTrapRelease\(\)/);
		expect(src).toMatch(/folderTrapTrigger[\s\S]*\.focus\(\)/);
		// The adjacent wiring, recorded: the modal's one hardcoded string.
		expect(src).toContain('i18n.t("folder.parent")');
		expect(src).not.toContain("<label>Parent Folder</label>");
	});

	test("collectionWizard.js: the wizard traps, returns, and reads the catalog", () => {
		const src = read("js/components/collectionWizard.js");
		expect(src).toContain("armWizardTrap(");
		expect(src).toContain("trapDialogFocus(modal, closeCollectionWizard)");
		expect(src).toContain("wizardTrapRelease");
		expect(src).toMatch(/closeCollectionWizard[\s\S]{0,400}wizardTrapRelease\(\)/);
		expect(src).toMatch(/wizardTrapTrigger[\s\S]*\.focus\(\)/);

		// The wizard's chrome reads the catalog — no hardcoded literals.
		// The failure lists every literal that survived.
		const literals = [
			"<h3>Create New Collection</h3>",
			">Cancel</button>",
			">Next</button>",
			"Step 1: Basic Info",
			"Step 2: Template Settings",
			"Step 3: Add Fields",
			"Step 4: Review and Create",
			"Name (slug) <span",
			"Unique identifier using lowercase",
			"<label>Title</label>",
			"Display name for the collection.",
			"<label>Template</label>",
			"Frontend template used to render",
			"<label>Entry Template</label>",
			"Template for individual entry pages.",
			"Click field types to add them",
			'title="Remove"',
			"<strong>Name:</strong>",
			"(empty)",
			"(uses name)",
			"(default)",
			"None (will use defaults)",
			"Added \"",
			"created successfully.",
			"Failed to create collection.",
		];
		const found = literals.filter((literal) => src.includes(literal));
		expect(found).toEqual([]);
		// The catalog reads are the contract's other half.
		expect(src).toContain('i18n.t("heading.create_collection")');
		expect(src).toContain('i18n.t("heading.wizard_step1")');
		expect(src).toContain('i18n.t("heading.wizard_step4")');
		expect(src).toContain('i18n.t("collection.wizard_name_label")');
		expect(src).toContain('i18n.t("collection.wizard_add_fields_hint")');
		expect(src).toContain('i18n.t("action.remove")');
		expect(src).toContain('i18n.t("toast.wizard_field_added"');
		expect(src).toContain('i18n.t("toast.collection_created")');
		expect(src).toContain('i18n.t("toast.collection_create_failed")');
	});
});

describe("the wave's keys — the catalog carries them in both languages", () => {
	const NEW_KEYS = [
		"collection.wizard_name_label",
		"action.remove",
		"collection.wizard_review_name",
		"collection.wizard_empty",
		"collection.wizard_uses_name",
		"collection.wizard_default",
		"collection.wizard_no_fields",
		"toast.wizard_field_added",
		"toast.collection_create_failed",
	];

	test.each(NEW_KEYS)("the catalog carries %s in en and de", (key) => {
		expect(typeof en[key]).toBe("string");
		expect(en[key].length).toBeGreaterThan(0);
		expect(typeof de[key]).toBe("string");
		expect(de[key].length).toBeGreaterThan(0);
	});
});
