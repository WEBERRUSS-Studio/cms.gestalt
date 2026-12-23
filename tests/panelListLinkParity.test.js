/**
 * Tests for PANELUI-01: the pages-list title link uses the same link class
 * as the other list views.
 *
 * Measured before: the pages-table title anchor in the /pages route carried
 * no class, so it rendered as the browser default link (blue, underlined)
 * while collections, entries, globals and the blueprint list all used
 * `.page-title-link` (black in light mode, no underline).
 *
 * The fix: the pages-title anchor gets class="page-title-link", and the
 * `.page-title-link:hover { text-decoration: underline }` rule is removed —
 * the other list views never underline on hover, and the pages list must
 * not start underlining now that it shares the class. The keyboard focus
 * ring stays: it is the only way a tabbed-in link stays visible.
 */

const fs = require('fs');
const path = require('path');

const PANEL_DIR = path.join(__dirname, '..', 'panel');
const app = fs.readFileSync(path.join(PANEL_DIR, 'js', 'app.js'), 'utf8');
// QUALITY-02 moved the collection routes to panel/js/routes/collections.js;
// the parity scan below covers both sources (entry rows live in the module).
const collectionsRoute = fs.readFileSync(
  path.join(PANEL_DIR, 'js', 'routes', 'collections.js'),
  'utf8',
);
// QUALITY-02 moved the pages route group to panel/js/routes/pages.js; the
// pages-table anchor and the parity count cover both sources.
const pagesRoute = fs.readFileSync(
  path.join(PANEL_DIR, 'js', 'routes', 'pages.js'),
  'utf8',
);
const entryListPermissions = fs.readFileSync(
  path.join(PANEL_DIR, 'js', 'routes', 'entryListPermissions.js'),
  'utf8',
);
// GODFILE-22 stage 1 (issue #130) moved the entry-sort re-render to
// panel/js/components/entrySort.js; the sorted rows carry the same class, so
// the parity scan covers that source too (the count keeps its meaning — the
// moved renderer is a list-view renderer like the others).
const entrySort = fs.readFileSync(
  path.join(PANEL_DIR, 'js', 'components', 'entrySort.js'),
  'utf8',
);
// GODFILE-22 stage 1 (issue #130) moved the collection/blueprint cards to
// panel/js/components/dashboardViews.js; both card kinds carry the class, so
// the parity scan covers that source too (the count keeps its meaning — the
// moved renderer is a list-view renderer like the others).
const dashboardViews = fs.readFileSync(
  path.join(PANEL_DIR, 'js', 'components', 'dashboardViews.js'),
  'utf8',
);
const { readPanelCss } = require('./panelCssSupport');
const css = readPanelCss();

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

describe('PANELUI-01: pages-list title link parity', () => {
  test('the pages-table title anchor carries .page-title-link', () => {
    // The /pages route builds the row: <td><a href="#/pages/...">title</a></td>
    // the pages-table row moved to routes/pages.js with the pages group
    expect(app + "\n" + pagesRoute).toContain('<td><a href="#${href}" class="page-title-link">');
  });

  test('every list view title anchor uses the same class (parity, not one-off)', () => {
    // collections card, blueprint card, entry rows, pages table — one class,
    // no view keeps its own inline colour/underline.
    // entry rows moved to routes/collections.js, the pages-table row to
    // routes/pages.js (QUALITY-02)
    const sites =
      (app + "\n" + collectionsRoute + "\n" + entryListPermissions + "\n" + pagesRoute + "\n" + entrySort + "\n" + dashboardViews).match(/class="page-title-link"/g) || [];
    expect(sites.length).toBeGreaterThanOrEqual(5);
    // No anchor in the list views falls back to a raw <a> without the class:
    // the pages-table row is the one that used to be bare.
    expect(app + "\n" + pagesRoute).not.toContain('<td><a href="#${href}">');
  });

  test('no hover-underline rule for .page-title-link remains', () => {
    const rules = parseRules(css);
    const hover = rules.find(
      (r) => r.selectors.includes('.page-title-link:hover') && r.decls.some((d) => /^text-decoration/.test(d))
    );
    expect(hover).toBeUndefined();
  });

  test('no other .page-title-link state rules remain (the hover underline was the only one)', () => {
    const rules = parseRules(css);
    const stateRules = rules.filter((r) =>
      r.selectors.some((s) => s.startsWith('.page-title-link:'))
    );
    expect(stateRules).toEqual([]);
  });

  test('the .page-title-link base rule (colour, no underline) is intact', () => {
    const rules = parseRules(css);
    const base = rules.find((r) => r.selectors.length === 1 && r.selectors[0] === '.page-title-link');
    expect(base).toBeDefined();
    expect(base.decls).toContain('color: var(--color-primary)');
    expect(base.decls).toContain('text-decoration: none');
  });
});
