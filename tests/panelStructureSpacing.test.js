/**
 * Tests for the structure (repeater) editor spacing the designer set on
 * 2026-11-26, applied as an explicit old→new list:
 *
 *   .structure-block          border 1px  ->  none
 *   .form-field label         -           ->  margin-top 12px
 *   .structure-blocks         padding 8   ->  0
 *   .structure-add-btn        padding 8   ->  16, margin 12
 *   .structure-block-header   8/12        ->  8 12 0 12
 *   .structure-block-content  12          ->  12 24 16 12
 *
 * Two of these are easy to undo silently, so they are pinned explicitly:
 * the wrapper's padding must be a literal 0 (there is no --space-0px token, and
 * var(--space-0px) would be invalid at computed-value time — a declaration that
 * disappears instead of an error), and the add-button must not keep a trailing
 * margin-top, which would override the margin shorthand set above it.
 */

const fs = require('fs');
const path = require('path');

const css = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'css', 'admin.css'),
  'utf8'
);

/** Top-level rules, comments blanked so prose never lands in a selector. */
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
const ruleFor = (selector) => {
  const matching = rules.filter((r) => r.selectors.length === 1 && r.selectors[0] === selector);
  expect(matching).toHaveLength(1); // defined exactly once — no override later
  return matching[0];
};
describe('structure editor spacing (designer, 2026-11-26)', () => {
  test('.structure-block has no border', () => {
    const rule = ruleFor('.structure-block');
    const lines = rule.decls.filter((d) => /^border(-top|-bottom|-left|-right)?\s*:/.test(d));
    expect(lines).toEqual([]);
    // radius / spacing survive — only the line was asked to go
    expect(rule.decls).toContain('border-radius: var(--space-4px)');
    expect(rule.decls).toContain('margin-bottom: var(--space-8px)');
  });

  test('.structure-blocks has no wrapper padding, written as a literal 0', () => {
    const rule = ruleFor('.structure-blocks');
    expect(rule.decls).toContain('padding: 0');
    // The trap is the token, not the prose: --space-0px is not defined anywhere
    // in this stylesheet, so var(--space-0px) would be invalid at computed-value
    // time — a declaration that silently disappears instead of an error.
    expect(css).not.toMatch(/^\s*--space-0px\s*:/m);
    expect(rule.decls.join(' ')).not.toContain('var(--space-0px)');
  });

  test('.structure-block-header loses its bottom padding', () => {
    expect(ruleFor('.structure-block-header').decls).toContain(
      'padding: var(--space-8px) var(--space-12px) 0 var(--space-12px)'
    );
  });

  test('.structure-block-content gains the wider right inset', () => {
    expect(ruleFor('.structure-block-content').decls).toContain(
      'padding: var(--space-12px) var(--space-24px) var(--space-16px) var(--space-12px)'
    );
  });

  test('.form-field label gets 12px above it', () => {
    expect(ruleFor('.form-field label').decls).toContain('margin-top: var(--space-12px)');
  });
});

describe('the add-block button keeps the row it was given', () => {
  const rule = ruleFor('.structure-add-btn');

  test('padding 16px and margin 12px', () => {
    expect(rule.decls).toContain('padding: var(--space-16px)');
    expect(rule.decls).toContain('margin: var(--space-12px)');
  });

  test('no second margin declaration after the shorthand', () => {
    // A later `margin-top` silently re-tooks the shorthand's top value — that
    // is exactly how this rule read 8px after the change was made.
    const marginLines = rule.decls.filter((d) => /^margin(-top|-right|-bottom|-left)?\s*:/.test(d));
    expect(marginLines).toEqual(['margin: var(--space-12px)']);
  });

  test('width stays inside the row: 100% minus both side margins', () => {
    // Measured 2026-11-26: width 100% + margin 12px overhangs the row by 12px;
    // width auto collapses the button to its label (196px of a 1064px row).
    expect(rule.decls).toContain('width: calc(100% - (var(--space-12px) * 2))');
  });
});
