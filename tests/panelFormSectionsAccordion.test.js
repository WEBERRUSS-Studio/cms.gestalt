/**
 * Tests for PANELUI-06: form sections are a real accordion.
 *
 * Measured before: .form-section-box rendered at 1098px with a header that
 * had cursor: pointer — promising a click nothing implemented — while the
 * live markup used .form-section-fields (not the CSS'd .form-section-body)
 * and no JS touched the sections at all. All three emitters (app.js
 * generateFieldsHtml, app.js generateFieldsHtmlSplit, entryEditor.js
 * generateFieldsHtmlWithSource) printed a plain <div> header.
 *
 * The fix: one shared renderSectionHtml() prints an <h3> header wrapping a
 * real <button> (aria-expanded/aria-controls, chevron), the new
 * window.FormSections module wires toggle + persistence (localStorage,
 * default expanded, per-form scope) + error auto-expand, and the emitters'
 * duplicated section markup is gone.
 */

const fs = require('fs');
const path = require('path');

const PANEL_DIR = path.join(__dirname, '..', 'panel');
const app = fs.readFileSync(path.join(PANEL_DIR, 'js', 'app.js'), 'utf8');
// GODFILE-22 stage 3 (issue #160): the Blueprint Form Generation region moved
// to panel/js/blueprintForm.js (verbatim) — the renderSectionHtml pins and the
// two app.js emitters' renderer calls follow the code.
const blueprintForm = fs.readFileSync(path.join(PANEL_DIR, 'js', 'blueprintForm.js'), 'utf8');
// QUALITY-02 moved the collection routes to panel/js/routes/collections.js;
// the render-site scan below covers both sources.
const collectionsRoute = fs.readFileSync(
  path.join(PANEL_DIR, 'js', 'routes', 'collections.js'),
  'utf8',
);
const entryEditor = fs.readFileSync(path.join(PANEL_DIR, 'js', 'components', 'entryEditor.js'), 'utf8');
// GODFILE-14 (issue #101): the section emitters live in the field module now —
// the pins follow the code, the rule does not move.
const entryFields = fs.readFileSync(path.join(PANEL_DIR, 'js', 'components', 'entryFields.js'), 'utf8');
const formSections = fs.readFileSync(path.join(PANEL_DIR, 'js', 'components', 'formSections.js'), 'utf8');
const { readPanelCss } = require('./panelCssSupport');
const css = readPanelCss();

describe('PANELUI-06: the section structure is real and shared', () => {
  test('one shared renderSectionHtml builds the collapsible section', () => {
    expect(blueprintForm).toContain('function renderSectionHtml(sectionSchema, fieldsHtml)');
    // Exposed so entryEditor.js uses the same structure instead of a copy.
    expect(blueprintForm).toContain('window.renderSectionHtml = renderSectionHtml');
    // The emitted structure: data-keyed section, heading-wrapped button, chevron.
    expect(blueprintForm).toContain('<div class="form-section" data-section="${escapeHtml(title)}">');
    expect(blueprintForm).toContain('<h3 class="form-section-header">');
    expect(blueprintForm).toContain('<button type="button" class="form-section-toggle" aria-expanded="true">');
    expect(blueprintForm).toContain('<span class="form-section-chevron">${icon("chevron-down", 16)}');
  });

  test('the three emitters no longer print their own section markup', () => {
    // The old shape was a <div class="form-section-header"> with a nested <h3>.
    expect(blueprintForm).not.toContain('<div class="form-section-header">');
    expect(entryEditor).not.toContain('<div class="form-section-header">');
    expect(entryFields).not.toContain('<div class="form-section-header">');
    // The stacked + split emitters (now in blueprintForm.js) both call the
    // shared renderer.
    expect((blueprintForm.match(/renderSectionHtml\(currentSection, /g) || []).length).toBe(2);
    expect(entryFields).toContain('renderSectionHtml(currentSection, sectionFieldsHtml)');
  });

  test('the heading font group rule still matches the new structure', () => {
    // The header is the <h3> itself now, so the Geist heading group must
    // select .form-section-header, not a nested h3 inside it.
    expect(css).toContain('body .form-section-header,');
    expect(css).not.toContain('body .form-section-header h3');
    expect(css).toContain('font-family: var(--font-heading)');
  });
});

describe('PANELUI-06: the FormSections module wires state, not re-renders', () => {
  test('it is exposed globally and only touches classes/attributes', () => {
    expect(formSections).toContain('window.FormSections = { enhance };');
    expect(formSections).not.toContain('innerHTML');
    expect(formSections).not.toContain('textContent =');
    expect(formSections).toContain('section.classList.toggle("is-collapsed"');
  });

  test('state persists per (scope, section) and defaults to expanded', () => {
    expect(formSections).toContain('cms.formSection.');
    expect(formSections).toContain('window.localStorage.getItem(key)');
    // Default expanded: a missing value reads as "1".
    expect(formSections).toMatch(/value === null \? true : value === "1"/);
  });

  test('a section holding a field error expands itself', () => {
    expect(formSections).toContain('fields.querySelector(".field-error")');
  });

  test('it is loaded by the component glob in index.php', () => {
    const index = fs.readFileSync(path.join(PANEL_DIR, 'index.php'), 'utf8');
    expect(index).toContain("glob(__DIR__ . '/js/components/*.js')");
    expect(fs.existsSync(path.join(PANEL_DIR, 'js', 'components', 'formSections.js'))).toBe(true);
  });

  test('every editor render site enhances its form', () => {
    // The entry:new and entry:entryId render sites moved to
    // routes/collections.js with the collection routes; the count (4) and the
    // needles are unchanged — the scan now covers both sources.
    // GODFILE-22 stage 1 (issue #154) moved the page editor subsystem to
    // panel/js/pageEditor.js — renderPageEditor enhances the form there; the
    // scan follows the code.
    // GODFILE-22 stage 3 (issue #177): the preview site moved with the
    // Blueprint Editor Functions region to components/blueprintSavePreview.js
    // — the scan follows the code (the count keeps its meaning).
    const pageEditor = fs.readFileSync(
      path.join(PANEL_DIR, 'js', 'pageEditor.js'),
      'utf8',
    );
    const blueprintSavePreview = fs.readFileSync(
      path.join(PANEL_DIR, 'js', 'components', 'blueprintSavePreview.js'),
      'utf8',
    );
    const combined =
      app + "\n" + collectionsRoute + "\n" + pageEditor + "\n" + blueprintSavePreview;
    const sites = combined.match(/window\.FormSections\?\.enhance\(/g) || [];
    // QUALITY-64 (2026-12-14): the entry:new and entry:entryId enhance
    // sites in routes/collections.js became one shared enhanceEntryForm()
    // both entry renderers call — 4 sites became 3, and the shared function
    // plus its two call sites are the scan's new needle. The section keys
    // below still pin that each editor passes its own key.
    expect(sites.length).toBe(3);
    expect(collectionsRoute.match(/enhanceEntryForm\(/g).length).toBe(3);
    expect(combined).toContain('`page:${page?.slug || "new"}`');
    expect(combined).toContain('`entry:${name}:new`');
    expect(combined).toContain('`entry:${name}:${entryId}`');
    expect(combined).toContain('`preview:${collectionName}`');
  });
});

describe('PANELUI-06: the CSS drives the collapse', () => {
  test('collapsed hides the fields, rotates the chevron, and drops the header divider', () => {
    expect(css).toContain('.form-section.is-collapsed .form-section-fields {');
    expect(css).toMatch(/\.form-section\.is-collapsed \.form-section-fields\s*{\s*display:\s*none;\s*}/);
    expect(css).toMatch(/\.form-section\.is-collapsed \.form-section-chevron\s*{\s*transform:\s*rotate\(-90deg\);\s*}/);
    expect(css).toMatch(/\.form-section\.is-collapsed \.form-section-header\s*{\s*border-bottom:\s*0;\s*}/);
  });

  test('the toggle is keyboard-styled and full width', () => {
    expect(css).toMatch(/\.form-section-toggle\s*{\s*display:\s*flex;[\s\S]*?width:\s*100%;/);
    expect(css).toContain('.form-section-toggle:focus-visible {');
  });

  test('the old cursor-pointer header without a handler is gone', () => {
    expect(css).not.toMatch(/\.form-section-header\s*{[^}]*cursor:\s*pointer/);
  });
});
