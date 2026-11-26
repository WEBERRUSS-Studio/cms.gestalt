/**
 * Tests for the focus ring token (designer request, 2026-11-26).
 *
 * Ask: "focus-visible auf outline-offset 0, outline 3px und ein grau wie
 * cccccc als variable" — one focus ring, defined once as a token.
 *
 * Measured before: 13 focus rules drew 13 different rings — widths 1px, 2px
 * and 4px, all in var(--color-primary) (= #000000), at outline-offset -2px,
 * 0, 1px and 2px. Nothing shared a value, so nothing could be retuned in
 * one place.
 *
 * Now: --color-focus (#cccccc) + --focus-ring (3px solid) + --focus-ring-offset
 * (0), and every focus rule references the tokens instead of literals.
 * The two rules that intentionally suppress the outline (they signal focus
 * through border-color / box-shadow) keep doing that — the rewrite must not
 * have painted a ring onto them.
 */

const fs = require('fs');
const path = require('path');

const rawCss = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'css', 'admin.css'),
  'utf8'
);
// Comments carry the explanatory prose; blank them (keeping line structure) so
// a comment above a rule never becomes part of that rule's selector.
const css = rawCss.replace(/\/\*[\s\S]*?\*\//g, (m) => m.replace(/[^\n]/g, ' '));

/** Innermost blocks: { selector, body }. Media wrappers are skipped (their
 *  body carries braces), so rules nested in a media query are still seen. */
function* ruleBlocks(source) {
  const re = /([^{}]+)\{([^{}]*)\}/g;
  let m;
  while ((m = re.exec(source)) !== null) {
    const selector = m[1].replace(/[\s\S]*[{}]\s*/, '').replace(/\s+/g, ' ').trim();
    if (selector) yield { selector, body: m[2] };
  }
}

const rules = [...ruleBlocks(css)];
const focusRules = rules.filter((r) => /:focus/.test(r.selector));
const declsOf = (body) => body.split(';').map((d) => d.trim()).filter(Boolean);

describe('the focus ring is one token', () => {
  test('the gray is defined once, as a token', () => {
    const defs = css.match(/--color-focus:\s*[^;]+;/g) || [];
    expect(defs).toHaveLength(1);
    expect(defs[0].replace(/\s+/g, '')).toBe('--color-focus:#cccccc;');
  });

  test('the ring shorthand is 3px solid and offset 0, defined once', () => {
    const ring = css.match(/--focus-ring:\s*[^;]+;/g) || [];
    expect(ring).toHaveLength(1);
    expect(ring[0].replace(/\s+/g, '')).toBe('--focus-ring:3pxsolidvar(--color-focus);');
    const offset = css.match(/--focus-ring-offset:\s*[^;]+;/g) || [];
    expect(offset).toHaveLength(1);
    expect(offset[0].replace(/\s+/g, '')).toBe('--focus-ring-offset:0;');
  });

  test('the ring token is what focus rules actually use', () => {
    expect((css.match(/outline:\s*var\(--focus-ring\);/g) || []).length).toBeGreaterThanOrEqual(13);
    expect((css.match(/outline-offset:\s*var\(--focus-ring-offset\);/g) || []).length)
      .toBeGreaterThanOrEqual(13);
  });
});

describe('no focus rule keeps a hand-tuned ring', () => {
  test('every focus rule either uses the ring token or suppresses it on purpose', () => {
    const offenders = [];
    for (const rule of focusRules) {
      // Only the ring itself is under test — border/box-shadow focus signals
      // are a separate concern and stay as they are.
      const ringDecls = declsOf(rule.body).filter((d) => /^outline(-offset)?\s*:/.test(d));
      for (const decl of ringDecls) {
        // outline: none is the deliberate suppression (border/box-shadow signal).
        if (/^outline\s*:\s*var\(--focus-ring\)$/.test(decl)) continue;
        if (/^outline\s*:\s*none$/.test(decl)) continue;
        if (/^outline-offset\s*:\s*var\(--focus-ring-offset\)$/.test(decl)) continue;
        offenders.push(`${rule.selector} { ${decl} }`);
      }
    }
    expect(offenders).toEqual([]);
  });

  test('no focus ring is drawn in var(--color-primary) any more', () => {
    const primaryRings = focusRules.filter((rule) =>
      declsOf(rule.body).some((d) => /^outline\s*:/.test(d) && d.includes('--color-primary')));
    expect(primaryRings.map((r) => r.selector)).toEqual([]);
  });

  test('the global :focus-visible default carries the token', () => {
    const global = focusRules.filter((r) => r.selector === ':focus-visible');
    expect(global).toHaveLength(1);
    expect(global[0].body).toContain('outline: var(--focus-ring)');
    expect(global[0].body).toContain('outline-offset: var(--focus-ring-offset)');
  });
});

describe('the deliberate suppressions survived the rewrite', () => {
  test('controls that signal focus by border/box-shadow still suppress the outline', () => {
    // These two are :focus (not :focus-visible) rules with their own focus
    // treatment; a blanket rewrite must not have given them a ring.
    expect(css).toMatch(/\.block-textarea:focus\s*{[^}]*outline:\s*none;/);
    expect(css).toMatch(/\.field-editable \.field-input:focus\s*{[^}]*outline:\s*none;/);
  });

  test('the non-focus outline (drop-zone active state) was not touched', () => {
    expect(css).toMatch(/\.drop-zone--active\s*{[^}]*outline:\s*var\(--space-4px\)\s+solid\s+var\(--color-primary\);/);
  });
});
