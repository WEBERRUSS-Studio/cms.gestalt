/**
 * Tests for PANELUI-02: blueprint cards grow and their labels follow the
 * panel locale.
 *
 * Measured before (de locale):
 * - The grid pinned cards at 360px (minmax(220px, 360px)) with
 *   flex-wrap: nowrap on .actions, so "Einträge ansehen" + "Blueprint
 *   bearbeiten" + the trash button overflowed the card by 26px.
 * - The card action labels are i18n.t() results baked into innerHTML at
 *   render time. A locale switch only re-applies [data-i18n]/[data-i18n-attr]
 *   (i18n.applyDataI18n), so the labels stayed English until reload while
 *   every heading next to them flipped to German.
 *
 * The fix: the grid columns may grow (1fr), the actions may wrap, the
 * blueprint view gets its own wider/taller measure (.blueprint-grid), and
 * every card label carries the data-i18n attributes the locale switcher
 * already knows.
 */

const fs = require('fs');
const path = require('path');

const PANEL_DIR = path.join(__dirname, '..', 'panel');
const app = fs.readFileSync(path.join(PANEL_DIR, 'js', 'app.js'), 'utf8');
// QUALITY-02 moved the collection routes to panel/js/routes/collections.js;
// the grid scan below covers both sources.
const collectionsRoute = fs.readFileSync(
  path.join(PANEL_DIR, 'js', 'routes', 'collections.js'),
  'utf8',
);
// QUALITY-02 moved the blueprints view to panel/js/routes/admin.js; the
// grid-count test below covers it there.
const adminRoute = fs.readFileSync(
  path.join(PANEL_DIR, 'js', 'routes', 'admin.js'),
  'utf8',
);
// GODFILE-22 stage 1 (issue #130) moved the collection/blueprint card to
// components/dashboardViews.js; the card-label scans below follow the code —
// the same widening mechanism as the route reads.
const dashboardViews = fs.readFileSync(
  path.join(PANEL_DIR, 'js', 'components', 'dashboardViews.js'),
  'utf8',
);
const cardScan = app + '\n' + dashboardViews;
const { readPanelCss } = require('./panelCssSupport');
const css = readPanelCss();
const en = JSON.parse(fs.readFileSync(path.join(PANEL_DIR, 'translations', 'en.json'), 'utf8'));
const de = JSON.parse(fs.readFileSync(path.join(PANEL_DIR, 'translations', 'de.json'), 'utf8'));

/** Parse top-level rules: { selector, selectors[], body, decls[] }. */
function parseRules(source) {
  const stripped = source.replace(/\/\*[\s\S]*?\*\//g, (m) => m.replace(/[^\n]/g, ' '));
  const rules = [];
  let i = 0;
  while (i < stripped.length) {
    const open = stripped.indexOf('{', i);
    if (open === -1) break;
    const selector = stripped.slice(i, open).trim().replace(/\s+/g, ' ');
    let depth = 1;
    let close = open + 1;
    while (close < stripped.length && depth > 0) {
      if (stripped[close] === '{') depth++;
      else if (stripped[close] === '}') depth--;
      close++;
    }
    const body = stripped.slice(open + 1, close - 1);
    rules.push({
      selector,
      selectors: selector.split(',').map((s) => s.trim()).filter(Boolean),
      body,
      decls: body.split(';').map((d) => d.trim()).filter(Boolean),
    });
    i = close;
  }
  return rules;
}

const rules = parseRules(css);

describe('PANELUI-02a: the card grows instead of clipping its actions', () => {
  test('the shared card grid is a fluid column, not a pinned width', () => {
    const grid = rules.find((r) => r.selectors.length === 1 && r.selectors[0] === '.collection-grid');
    expect(grid).toBeDefined();
    expect(grid.decls).toContain('grid-template-columns: repeat(auto-fill, minmax(280px, 1fr))');
    // The gutter stays at the value it always had (designer, 2026-11-26).
    expect(grid.decls).toContain('gap: var(--space-16px)');
    // The old pinned max (360px) is gone from this rule.
    expect(grid.decls.join(' ')).not.toContain('360px');
  });

  test('card actions wrap instead of overflowing', () => {
    const actions = rules.find(
      (r) => r.selectors.length === 1 && r.selectors[0] === '.collection-card .actions'
    );
    expect(actions).toBeDefined();
    expect(actions.decls).toContain('flex-wrap: wrap');
  });

  test('collections and blueprints share one wider, taller measure', () => {
    // Both card kinds come from renderCollectionCard(), so the measure lives on
    // the base rule — two rules would drift and the proportions would differ.
    const card = rules.find((r) => r.selectors.length === 1 && r.selectors[0] === '.collection-card');
    expect(card).toBeDefined();
    expect(card.decls).toContain('display: flex');
    expect(card.decls).toContain('flex-direction: column');
    expect(card.decls).toContain('min-height: 168px');
    // Padding stays the shipped value — the ask was bigger cards, not more inset.
    expect(card.decls).toContain('padding: var(--space-8px) var(--space-12px)');

    const actions = rules.find(
      (r) => r.selectors.length === 1 && r.selectors[0] === '.collection-card .actions'
    );
    expect(actions).toBeDefined();
    expect(actions.decls).toContain('margin-top: auto');

    // No separate blueprint measure survives: one grid, one card, same proportions.
    const blueprintRules = rules.filter((r) => r.selector.includes('.blueprint-grid'));
    expect(blueprintRules).toEqual([]);
  });

  test('both routes render into the same grid', () => {
    // The collections-list grid moved to routes/collections.js; the blueprints
    // grid moved to routes/admin.js with the admin views (QUALITY-02) — both
    // sources, same two grids.
    const combined = app + "\n" + collectionsRoute + "\n" + adminRoute;
    expect(combined).toContain('class="collection-grid"');
    expect(combined).not.toContain('blueprint-grid');
    const grids = combined.match(/class="collection-grid"/g) || [];
    expect(grids.length).toBe(2); // collections-list (module) + blueprints (admin module)
  });
});

describe('PANELUI-02b: card labels carry data-i18n and flip with the panel locale', () => {
  const CARD_KEYS = [
    'blueprint.edit',
    'collection.view_entries',
    'collection.entries_link',
    'collection.new_entry',
    'collection.entry_singular',
    'collection.entry_plural',
    'field.count_one',
    'field.count_many',
    'translation.percent_translated',
  ];
  const CARD_TITLE_KEYS = ['action.delete', 'action.duplicate', 'panel.settings'];

  test('every card label key exists in both catalogs', () => {
    CARD_KEYS.concat(CARD_TITLE_KEYS).forEach((key) => {
      expect(en[key]).toBeDefined();
      expect(de[key]).toBeDefined();
    });
  });

  test('the action labels carry data-i18n in both card variants', () => {
    expect(cardScan).toContain('class="btn btn-sm btn-primary" data-i18n="blueprint.edit"');
    expect(cardScan).toContain('class="btn btn-sm btn-outline" data-i18n="collection.view_entries"');
    expect(cardScan).toContain('class="btn btn-sm btn-outline" data-i18n="collection.entries_link"');
    expect(cardScan).toContain('class="btn btn-sm btn-primary" data-i18n="collection.new_entry"');
  });

  test('the icon button titles carry data-i18n-attr', () => {
    expect(cardScan).toContain('data-i18n-attr="title:action.delete"');
    expect(cardScan).toContain('data-i18n-attr="title:action.duplicate"');
    expect(cardScan).toContain('data-i18n-attr="title:panel.settings"');
  });

  test('the param-driven labels carry data-i18n-params (counts, coverage)', () => {
    expect(cardScan).toContain('data-i18n="${fieldCountKey}" data-i18n-params');
    expect(cardScan).toContain('data-i18n="${entryCount === 1 ? "collection.entry_singular" : "collection.entry_plural"}"');
    expect(cardScan).toContain('data-i18n="translation.percent_translated" data-i18n-params');
  });

  test('applyDataI18n re-applies both data-i18n text and data-i18n-attr titles', () => {
    const i18nSrc = fs.readFileSync(path.join(PANEL_DIR, 'js', 'i18n.js'), 'utf8');
    // PANELUI-12: the apply takes a root (the pre-auth path applies the
    // catalog subset to the login screen alone) — the selectors are the pin.
    expect(i18nSrc).toContain('root.querySelectorAll("[data-i18n]")');
    expect(i18nSrc).toContain('root.querySelectorAll("[data-i18n-attr]")');
    expect(i18nSrc).toContain('getAttribute("data-i18n-params")');
  });
});
