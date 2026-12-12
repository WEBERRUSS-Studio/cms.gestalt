/**
 * The block editor's dashed placeholder and the add-block dialog's padding.
 *
 * Designer report (2026-11-26): the picker had no padding, and the dashed
 * line in the block editor was too heavy. Both were measured in the browser
 * before and after; this file pins the values in the source of record so a
 * regression fails a check instead of needing another look.
 *
 * Measured before: the picker rendered its filter and grid outside
 * `.modal-body`, so the panel's modal padding never reached them — cards sat
 * flush left/right/bottom (computed inset 0px) — and `.block-empty-state` and
 * `.block-inline-image-empty` drew a 2px dashed border while the "Add Block"
 * rule under them is 1px.
 *
 * Measured after: `.modal-body` padding 24px on all four sides at 1440px and
 * 16px at 420px, grid inset 24px left / 24px bottom (16px / 16px narrow),
 * both placeholders computed `1px dashed`.
 */

const fs = require('fs');
const path = require('path');

const rawCss = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'css', 'admin.css'),
  'utf8',
);
// Comments explain; blank them out (keeping line structure) so a comment
// above a rule cannot become part of that rule's selector.
const css = rawCss.replace(/\/\*[\s\S]*?\*\//g, (m) => m.replace(/[^\n]/g, ' '));

// QUALITY-05 block sub-split: the picker markup moved to blockPicker.js,
// the block card controls stay in the block modules — GODFILE-15
// (issue #103) moved the card renderer to blockRender.js — the pins read
// all three.
const appJs = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'js', 'blockEditor.js'),
  'utf8',
) + fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'js', 'blockPicker.js'),
  'utf8',
) + fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'js', 'blockRender.js'),
  'utf8',
);

/** Innermost blocks: { selector, body }. Media wrappers are skipped (their
 *  body carries braces), so rules inside a media query are still seen. */
function* ruleBlocks(source) {
  const re = /([^{}]+)\{([^{}]*)\}/g;
  let m;
  while ((m = re.exec(source)) !== null) {
    const selector = m[1].replace(/[\s\S]*[{}]\s*/, '').replace(/\s+/g, ' ').trim();
    if (selector) yield { selector, body: m[2] };
  }
}

const rules = [...ruleBlocks(css)];
const rulesFor = (selector) => rules.filter((r) => r.selector === selector);
const declsOf = (body) => body.split(';').map((d) => d.trim()).filter(Boolean);
const declsMatching = (selector, pattern) =>
  rulesFor(selector).flatMap((r) => declsOf(r.body)).filter((d) => pattern.test(d));

describe('the block editor placeholder border is one hairline', () => {
  // Two placeholder surfaces, one weight: the empty list and the empty image
  // block. Both were 2px, heavier than the .block-add-bottom rule beside them.
  test.each(['.block-empty-state', '.block-inline-image-empty'])(
    '%s draws a 1px dashed border',
    (selector) => {
      const borders = declsMatching(selector, /^border\s*:/);
      expect(borders).toHaveLength(1);
      expect(borders[0].replace(/\s+/g, ' ')).toBe('border: 1px dashed var(--color-border)');
    },
  );

  test('the block editor keeps no 2px dashed border anywhere', () => {
    const heavy = rules
      .filter((r) => r.selector.startsWith('.block'))
      .filter((r) => /border\s*:\s*2px\s+dashed/.test(r.body))
      .map((r) => r.selector);
    expect(heavy).toEqual([]);
  });
});

describe('the block picker takes its padding from the shared modal body', () => {
  test('.modal-body carries the padding, 24px with 16px on small screens', () => {
    const paddings = declsMatching('.modal-body', /^padding\s*:/).map((d) =>
      d.replace(/\s+/g, ' '),
    );
    expect(paddings).toContain('padding: var(--space-24px)');
    expect(paddings).toContain('padding: var(--space-16px)');
  });

  test('the picker body is wrapped in .modal-body in the markup', () => {
    // Without the wrapper the rule above never applies to the picker — the
    // defect this change fixed.
    expect(appJs).toContain('body.className = "modal-body"');
    expect(appJs).toContain('body.append(filter, grid)');
  });

  test('.block-picker-filter and .block-picker-grid add no padding of their own', () => {
    // They used to carry `padding: 0 var(--space-24px)` and
    // `padding: .25rem 0 0` — a second copy of the value, wrong on mobile.
    expect(declsMatching('.block-picker-filter', /^padding/)).toEqual([]);
    expect(declsMatching('.block-picker-grid', /^padding/)).toEqual([]);
  });

  test('the grid keeps its gap on the spacing token', () => {
    const gaps = declsMatching('.block-picker-grid', /^gap\s*:/);
    expect(gaps).toEqual(['gap: var(--space-8px)']);
  });
});

describe('the block card controls are icons, not characters', () => {
  test('the insert-between-blocks control and the card menu use lucide', () => {
    expect(appJs).toContain('<span class="block-between-plus">${icon("plus", 14)}</span>');
    expect(appJs).toMatch(/class="block-kebab-btn"[\s\S]*?\$\{icon\("more-horizontal", 16\)\}<\/button>/);
  });

  test('no font glyph is left standing in as a control', () => {
    expect(appJs).not.toContain('<span class="block-between-plus">+</span>');
    expect(appJs).not.toMatch(/class="block-kebab-btn"[\s\S]*?>⋯<\/button>/);
  });
});
