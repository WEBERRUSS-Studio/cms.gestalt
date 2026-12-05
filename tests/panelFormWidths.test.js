/**
 * Tests for PANELUI-05 + PANELUI-07: one 1200px measure for every form.
 *
 * Measured before: fields were capped at 720px (textareas/blocks at 960px,
 * the block editor at 1200px) inside a ~1130px .form-stack, so sections and
 * stand-alone fields each had their own measure. The designer's ask: form
 * sections capped at 1200px, fields as wide as the section, and inputs
 * outside a section under the same 1200px cap, as large as possible.
 *
 * The fix: one token (--form-max-width: 1200px) on the form container
 * (.form-stack); sections and fields share that measure at 100%. The
 * per-field 720/960/1200 steps are dead and removed. Prose measures
 * (.page-intro, extension settings) are a different concern and untouched.
 */

const fs = require('fs');
const path = require('path');

const css = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'css', 'admin.css'),
  'utf8'
);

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
const lastRuleFor = (selector) => {
  const matching = rules.filter((r) => r.selectors.includes(selector));
  return matching[matching.length - 1];
};

describe('PANELUI-05+07: one 1200px measure for every form', () => {
  test('the form-max-width token exists with 1200px, defined once', () => {
    const defs = css.match(/--form-max-width:\s*[^;]+;/g) || [];
    expect(defs).toHaveLength(1);
    expect(defs[0].replace(/\s+/g, '')).toBe('--form-max-width:1200px;');
  });

  test('.form-stack is capped by the token', () => {
    const rule = lastRuleFor('.form-stack');
    expect(rule).toBeDefined();
    expect(rule.decls).toContain('max-width: var(--form-max-width)');
  });

  test('.form-stack padding is 24px (designer, 2026-11-26)', () => {
    const rule = lastRuleFor('.form-stack');
    expect(rule.decls).toContain('padding: var(--space-24px)');
  });

  test('fields inside the stack are full width (no own cap)', () => {
    const rule = lastRuleFor('.form-stack .form-field');
    expect(rule).toBeDefined();
    expect(rule.decls).toContain('max-width: 100%');
    const editorRule = lastRuleFor('.form-stack .editor-field');
    expect(editorRule).toBeDefined();
    expect(editorRule.decls).toContain('max-width: 100%');
  });

  test('the old 720px / 960px / 1200px field steps are gone', () => {
    const offenders = rules.filter(
      (r) =>
        r.selectors.some((s) => s.startsWith('.form-stack') && s.includes(':has(')) &&
        r.decls.some((d) => /^max-width:/.test(d))
    );
    expect(offenders).toEqual([]);
    // The 720px that remains in the file belongs to prose, not to form fields.
    const max720 = rules.filter((r) => r.decls.some((d) => d === 'max-width: 720px'));
    max720.forEach((r) => {
      r.selectors.forEach((s) => {
        expect(s.startsWith('.form-stack')).toBe(false);
        expect(s).toMatch(/\.page-intro|\.extension-settings|\.pf-standalone|\.extension-description|pf-wrap|cache-desc|\.pf-wrap/);
      });
    });
  });

  test('.form-section is defined exactly once (the duplicate pair is merged)', () => {
    const defs = rules.filter((r) => r.selectors.length === 1 && r.selectors[0] === '.form-section');
    expect(defs).toHaveLength(1);
  });

  test('the dead .form-section-body rules are gone', () => {
    expect(css).not.toContain('.form-section-body');
  });

  test('section fields keep their padding (the merge lost no content)', () => {
    const rule = lastRuleFor('.form-section-fields');
    expect(rule).toBeDefined();
    expect(rule.decls).toContain('padding: var(--space-20px)');
  });
});
