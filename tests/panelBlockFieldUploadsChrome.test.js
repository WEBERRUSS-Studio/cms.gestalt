/**
 * Name note: deliberately NOT tests/panelEditorChrome.test.js — that file is
 * PANELUI-03/04's (logo theming, chrome lines, breadcrumb placement). This check
 * first landed on that occupied name and deleted 24 cases; see
 * the never-overwrite-an-existing-test-file memory record (carried in the ops zone).
 *
 * Panel chrome: one hairline for every dashed surface, the framed blocks field,
 * the hidden block preview, and the file-browser count in the breadcrumb.
 *
 * Designer report (2026-11-27), four asks in one pass:
 *   - `.block-editor-area` should get a border with a radius.
 *   - the block editor's preview toggle should be hidden for now.
 *   - the uploads drop field's dashed line was far too thick — make it like the
 *     block editor's.
 *   - the file-browser header's count belongs in the breadcrumb, after the
 *     folder, so the wording stops repeating itself.
 *
 * The dashed line was measured before the change: `.drop-zone` drew
 * `var(--space-4px)` (4px) and `.drop-zone--compact` `var(--space-2px)` (2px),
 * while the block editor's placeholders had already been thinned to 1px the day
 * before. `--color-border` is black in the light theme, which is why 4px read as
 * a fence. The uploads heading said "Uploads (12)" and the breadcrumb right under
 * it said "Uploads" — the number doubled a word instead of adding information.
 *
 * Operator decisions for the breadcrumb ask: keep the <h3> in the DOM and hide it
 * visually (screen-reader anchor stays), and keep the count as files + folders
 * (the number must still match the visible cards).
 */

const fs = require('fs');
const path = require('path');

const { readPanelCss } = require('./panelCssSupport');
const rawCss = readPanelCss();
// Comments explain; blank them out (keeping line structure) so a comment above a
// rule cannot become part of that rule's selector.
const css = rawCss.replace(/\/\*[\s\S]*?\*\//g, (m) => m.replace(/[^\n]/g, ' '));

const appJs = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'js', 'app.js'),
  'utf8',
);
// GODFILE-22 stage 3 (issue #160): generateFieldHtml (the blocks widget with
// the entry field's toggle) moved to blueprintForm.js; the scan follows it.
const blueprintFormJs = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'js', 'blueprintForm.js'),
  'utf8',
);
// GODFILE-22 stage 1 (issue #154) moved the page editor subsystem to
// panel/js/pageEditor.js; the scans that reach into it follow the code.
const pageEditorJs = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'js', 'pageEditor.js'),
  'utf8',
);
// QUALITY-02 moved the /files route (the file-browser count markup) to
// panel/js/routes/files.js — the needles that live in the moved handler
// scan the module source instead of app.js.
const filesRouteJs = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'js', 'routes', 'files.js'),
  'utf8',
);

/** Innermost blocks: { selector, body }. Media wrappers are skipped (their body
 *  carries braces), so rules inside a media query are still seen. */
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
const normalized = (d) => d.replace(/\s+/g, ' ');

describe('every dashed border in the panel is one hairline', () => {
  // The uploads drop field was the outlier at 4px (2px for the compact variant)
  // against the block editor's 1px. A token width counts as a violation: the
  // spacing ladder's smallest step is 2px, so no --space-*px can mean "hairline".
  test('no dashed border is drawn thicker than 1px, anywhere in the panel stylesheet set', () => {
    const offenders = [];
    for (const r of rules) {
      const decls = declsOf(r.body).map(normalized);
      const dashed = decls.filter((d) => /\bdashed\b/.test(d));
      if (!dashed.length) continue;
      // `border: 4px dashed …` names its own width; a bare `border-style: dashed`
      // does not, and takes the width the same rule or the base rule gives it.
      // A width can only ride a shorthand (`border`, `border-top`, …) — never
      // `border-style` / `border-color`, which is why the sides are listed.
      const thickShorthand = dashed
        .filter((d) => /^border(-top|-right|-bottom|-left)?\s*:/.test(d))
        .filter((d) => !/\b1px\b/.test(d));
      const wideWhere = decls
        .filter((d) => /^border(-[a-z]+)?-width\s*:/.test(d))
        .filter((d) => !/\b1px\b/.test(d));
      const flipsStyleOnly = dashed.every((d) => /^border-[a-z]+(-[a-z]+)?\s*:\s*dashed/.test(d));
      if (thickShorthand.length || (wideWhere.length && flipsStyleOnly)) {
        offenders.push(`${r.selector} { ${[...thickShorthand, ...wideWhere].join('; ')} }`);
      }
    }
    expect(offenders).toEqual([]);
  });

  test.each([
    ['.drop-zone', 'border: 1px dashed var(--color-border)'],
    ['.drop-zone--compact', 'border: 1px dashed var(--color-border-subtle)'],
    ['.block-empty-state', 'border: 1px dashed var(--color-border)'],
  ])('%s draws exactly %s', (selector, expected) => {
    const borders = declsMatching(selector, /^border\s*:/).map(normalized);
    expect(borders).toEqual([expected]);
  });
});

describe('the blocks field is a framed object', () => {
  // Blocks were loose cards on the form. The field now carries the panel's
  // hairline and the --radius-md corner, with padding so the first card and the
  // "add block" button do not touch the frame.
  test('.block-editor-area has a 1px border, the md radius and 16px padding', () => {
    expect(declsMatching('.block-editor-area', /^border\s*:/).map(normalized)).toEqual([
      'border: 1px solid var(--color-border)',
    ]);
    expect(declsMatching('.block-editor-area', /^border-radius\s*:/).map(normalized)).toEqual([
      'border-radius: var(--radius-md)',
    ]);
    expect(declsMatching('.block-editor-area', /^padding\s*:/).map(normalized)).toEqual([
      'padding: var(--space-16px)',
    ]);
  });
});

describe('the block preview toggle is hidden, not removed', () => {
  // Operator: "den preview-toggle erstmal ausblenden". Hiding is a switch, so the
  // markup, the handler and the pane stay — deleting them would make the way back
  // a rewrite. Both block editors (page header, entry field) follow the one rule.
  test('the toggle is display:none', () => {
    expect(declsMatching('.btn-preview-toggle', /^display\s*:/).map(normalized)).toEqual([
      'display: none',
    ]);
  });

  test('both block editors still render the toggle button', () => {
    // GODFILE-22 stage 1 (issue #154) moved the page editor's toggle into
    // panel/js/pageEditor.js; GODFILE-22 stage 3 (issue #160) moved the
    // entry field's toggle with generateFieldHtml into blueprintForm.js.
    // The scan follows the code.
    const rendered =
      (appJs + '\n' + pageEditorJs + '\n' + blueprintFormJs).match(
        /class="btn[^"]*btn-preview-toggle/g,
      ) || [];
    expect(rendered).toHaveLength(2);
  });

  test('the handler and the preview pane are still there to switch back on', () => {
    // QUALITY-05 wave 1: off the global namespace — `const NAME = ` +
    // registerAction, not `window.NAME = `. The handler moved with the page
    // editor (issue #154); the scan follows the code.
    const combined = appJs + '\n' + pageEditorJs;
    expect(combined).toContain('const toggleBlockPreview = ');
    expect(combined).toContain('block-preview-pane');
  });
});

describe('the file-browser count hangs on the current folder', () => {
  // The heading said "Uploads (12)" while the breadcrumb below said "Uploads".
  // The number now sits after the folder you are in — "Uploads › news (12)" — and
  // the heading stays in the DOM as the screen-reader anchor, hidden visually.
  test('the count is rendered as a breadcrumb suffix', () => {
    expect(filesRouteJs).toContain(
      'const countHtml = `<span class="breadcrumb-count">(${headingCount})</span>`;',
    );
  });

  test('both breadcrumb cases append it — at the root and in a subfolder', () => {
    expect(filesRouteJs).toContain('class="breadcrumb-item">${escapeHtml(i18n.t("files.root_label"))}${countHtml}</span>');
    expect(filesRouteJs).toContain('class="breadcrumb-item breadcrumb-current">${escapeHtml(parts[i])}${countHtml}</span>');
    // Both branches end the current item the same way — no third place appends it.
    expect(filesRouteJs.split('${countHtml}</span>').length - 1).toBe(2);
  });

  test('the uploads heading is kept but visually hidden', () => {
    expect(filesRouteJs).toContain('<h3 class="sr-only" data-i18n="heading.uploads"');
    // The panel already ships this utility; a second hiding mechanism would be debt.
    expect(rulesFor('.sr-only').length).toBeGreaterThan(0);
  });

  test('the count stays a number that does not jump between folders', () => {
    expect(declsMatching('.breadcrumb-count', /^font-variant-numeric\s*:/).map(normalized)).toEqual(
      ['font-variant-numeric: tabular-nums'],
    );
  });

  test('the step back is an opacity, because no "muted" text token exists here', () => {
    // --color-text / --color-text-light / --color-text-muted / --color-muted all
    // resolve to one value in this theme, so a token cannot carry the difference.
    expect(declsMatching('.breadcrumb-count', /^opacity\s*:/).map(normalized)).toEqual([
      'opacity: 0.65',
    ]);
    expect(
      declsMatching('.breadcrumb-count', /^color\s*:/).map(normalized),
    ).toEqual([]);
  });
});
