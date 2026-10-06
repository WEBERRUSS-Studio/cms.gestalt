/**
 * Tests for the panel select radius (task E41).
 *
 * The request (2026-10-05): "make the select form with the border radius 10px
 * (as a variable) rounder." Measured before, in panel/css/admin.css: no select
 * carried 10px and no 10px radius token existed. The select radius came from the
 * SPACING vocabulary — .form-group / .editor-field / .form-field select =
 * var(--space-8px), .config-field select and .sort-select = var(--space-4px),
 * .pf-field select = var(--radius-md) — and .pb-field-row / .pb-add-row select
 * had no radius rule at all.
 *
 * The fix: one token (--radius-field: 10px) and one shared block that maps every
 * select family onto it, in the same house pattern C1 uses for the select
 * surface. Inputs and textareas keep their own radius: the request names the
 * select, and the acceptance forbids unrelated changes.
 *
 * The computed 10px is proven in the live panel (see the audit); jsdom does not
 * resolve var() in getComputedStyle, so this file proves the token, the coverage
 * of every select family, and that no input/textarea rule moved.
 */

const fs = require('fs');
const path = require('path');

const ADMIN_CSS = path.join(__dirname, '..', 'panel', 'css', 'admin.css');
const css = fs.readFileSync(ADMIN_CSS, 'utf8');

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
const isControlSelector = (s) => /\bselect\b|select$/.test(s) && !/user-select|selected/.test(s);
const isInputOrTextarea = (s) => /\binput\b|\btextarea\b/.test(s);

/** Every select family the panel renders. A family missing here is a family left unrounded. */
const SELECT_FAMILIES = [
  'select',
  '.form-group select',
  '.form-field select',
  '.editor-field select',
  '.config-field select',
  '.pf-field select',
  '.pb-field-row select',
  '.pb-add-row select',
  '.sort-select',
];

const radiusRules = rules.filter((r) => r.decls.some((d) => /^border-radius:/.test(d)));
const selectRadiusRules = radiusRules.filter((r) => r.selectors.some(isControlSelector));

describe('E41: the panel select radius is one token', () => {
  test('the radius token exists with the requested value, defined once', () => {
    const defs = css.match(/--radius-field:\s*[^;]+;/g) || [];
    expect(defs).toHaveLength(1);
    expect(defs[0].replace(/\s+/g, '')).toBe('--radius-field:10px;');
  });

  test('the token is defined in the radius vocabulary, not as a spacing value', () => {
    const block = css.slice(css.indexOf('/* Radius Tokens */'), css.indexOf('/* Shadow Tokens */'));
    expect(block).toContain('--radius-field: 10px');
    expect(block).toContain('--radius-md: 8px');
    expect(block).toContain('--radius-lg: 12px');
  });

  test('every select family is covered by a rule that uses the token', () => {
    const covered = SELECT_FAMILIES.filter((family) =>
      selectRadiusRules.some(
        (r) => r.selectors.includes(family) && r.decls.some((d) => d.replace(/\s+/g, '') === 'border-radius:var(--radius-field)')
      )
    );
    expect(covered).toEqual(SELECT_FAMILIES);
  });

  test('the radius that wins for every select family is the token, not a spacing value', () => {
    // The component rules keep their own border-radius (they also carry width,
    // padding and border for inputs and textareas, so `select` cannot simply be
    // removed from those groups). The shared block re-maps the radius later in
    // source order with the same specificity — the house pattern C1 uses for the
    // select surface. What must hold is the EFFECTIVE radius per family.
    const effective = SELECT_FAMILIES.map((family) => {
      const declaring = selectRadiusRules.filter((r) => r.selectors.includes(family));
      const last = declaring[declaring.length - 1];
      return { family, decl: last ? last.decls.find((d) => /^border-radius:/.test(d)) : null };
    });
    const wrong = effective.filter((e) => e.decl !== 'border-radius: var(--radius-field)');
    expect(wrong).toEqual([]);
  });

  test('a select family whose effective radius is a spacing token is reported, not averaged away', () => {
    // Mutation guard: if the shared block is removed or moved before a component
    // rule, the effective radius falls back to --space-8px / --space-4px.
    const offenders = SELECT_FAMILIES.filter((family) => {
      const declaring = selectRadiusRules.filter((r) => r.selectors.includes(family));
      const last = declaring[declaring.length - 1];
      return !last || /var\(--space-/.test(last.decls.find((d) => /^border-radius:/.test(d)) || '');
    });
    expect(offenders).toEqual([]);
  });

  test('the shared radius block is one rule, not one per component', () => {
    const shared = selectRadiusRules.filter((r) =>
      r.decls.some((d) => d.replace(/\s+/g, '') === 'border-radius:var(--radius-field)')
    );
    expect(shared).toHaveLength(1);
    expect(shared[0].selectors.length).toBe(SELECT_FAMILIES.length);
  });

  test('the shared radius block comes after the component rules it re-maps', () => {
    const sharedIndex = css.indexOf('border-radius: var(--radius-field);');
    ['.form-group select', '.form-field select', '.config-field select', '.sort-select', '.pf-field select'].forEach((family) => {
      expect(css.indexOf(family)).toBeGreaterThan(-1);
      expect(css.indexOf(family)).toBeLessThan(sharedIndex);
    });
  });

  test('inputs and textareas keep the radius they had (no unrelated change)', () => {
    const kept = [
      ['.form-group input', 'var(--space-8px)'],
      ['.form-field input[type="text"]', 'var(--space-8px)'],
      ['.editor-field input', 'var(--space-8px)'],
      ['.config-field input', 'var(--space-4px)'],
      ['.pf-field input:not([type="checkbox"]):not([type="radio"])', 'var(--radius-md)'],
    ];
    kept.forEach(([selector, radius]) => {
      const rule = radiusRules.find((r) => r.selectors.includes(selector));
      expect(rule).toBeDefined();
      expect(rule.decls.some((d) => d === `border-radius: ${radius}`)).toBe(true);
    });
  });

  test('the borderless inline language select is not given a visible surface', () => {
    const own = rules.find((r) => r.selectors.length === 1 && r.selectors[0] === '.block-inline-lang-select');
    expect(own).toBeDefined();
    expect(own.decls).toContain('border: none');
    expect(own.decls).toContain('background: transparent');
  });
});
