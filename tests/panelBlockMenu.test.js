const fs = require('fs');
const path = require('path');

// QUALITY-05 block sub-split: the menu handler moved to blockMenu.js, the
// alt-text markup pin follows renderBlockEditForm — GODFILE-15 (issue #103)
// moved it to blockEditForm.js — the source reads all three.
const source = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'js', 'blockEditor.js'),
  'utf8',
) + fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'js', 'blockMenu.js'),
  'utf8',
) + fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'js', 'blockEditForm.js'),
  'utf8',
);
const styles = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'css', 'admin.css'),
  'utf8',
);

function blockMenuHandler(state) {
  // QUALITY-05 block sub-split: the handler moved to blockMenu.js, where the
  // state map arrives as the `blockEditors` dep (the moved code declares its
  // own `state` locals — a dep named `state` would collide).
  const needle = 'const showBlockMenu =';
  const start = source.indexOf(needle);
  const open = source.indexOf('{', start);
  let depth = 0;
  for (let end = open; end < source.length; end++) {
    if (source[end] === '{') depth++;
    if (source[end] === '}' && --depth === 0) {
      return new Function(
        'window', 'document', 'blockEditors', 'escapeHtml', 'icon', 'i18n',
        `return (${source.slice(start + needle.length, end + 1)})`,
      )(window, document, { editor: state }, (value) => value, () => '', {
        t: (key) => key,
      });
    }
  }
  throw new Error('showBlockMenu handler not found');
}

describe('block reorder menu', () => {
  beforeEach(() => {
    document.body.innerHTML = '';
    document.querySelectorAll = (selector) => document.body.querySelectorAll(selector);
    document.createElement = Document.prototype.createElement.bind(document);
  });

  // The actions used to be an absolutely positioned overlay (top/right 8px).
  // Measured in the live panel, that overlay covered the first line of every
  // text block: the chip + kebab row started at x=958 while the textarea ran
  // to x=1018 — 60px of the field hidden — because the 40px .block-inline-body
  // right padding was narrower than the overlay it reserved room for.
  // The invariant that matters is not the inset, it is that the actions never
  // sit on top of the field: they are a static column that reserves its width.
  test('actions are a static column, never an overlay over the field', () => {
    const rule = styles.match(/\.block-inline-actions\s*\{([^}]*)\}/)?.[1];
    expect(rule).toMatch(/position:\s*static/);
    expect(rule).not.toMatch(/position:\s*absolute/);
    expect(rule).toMatch(/width:\s*var\(--space-28px\)/);
    expect(rule).toMatch(/flex-shrink:\s*0/);
    expect(rule).toMatch(/gap:\s*var\(--space-4px\)/);
  });

  test('the card body no longer reserves overlay-width padding', () => {
    const rule = styles.match(/\.block-inline-body\s*\{([^}]*)\}/)?.[1];
    // 2.5rem (40px) was the overlay reservation; the column now reserves its
    // own width, so the body must not eat 40px of writing space on the right.
    expect(rule).not.toMatch(/padding:[^;]*2\.5rem/);
  });

  // Both cases were measured in the live panel, not inferred: the entry form's
  // generic field styling reached into the block editor and restated fields that
  // carry meaning here. A test on the rendered result would need the whole
  // editor; these assert the two declarations that carry the fix.
  test('alt text keeps the caption layout but not its italic voice', () => {
    // The alt field shared `.block-inline-caption` (designed for image/video
    // captions, italic by design), so a description of the image was rendered
    // as if it were styled content — measured computed font-style: italic.
    const markup = source.match(
      /<input id="block-alt-\$\{bid\}" type="text"\s*\n\s*class="([^"]+)"/,
    );
    expect(markup?.[1]).toContain('block-inline-alt');
    const rule = styles.match(
      /\.block-inline-caption\.block-inline-alt\s*\{([^}]*)\}/,
    )?.[1];
    expect(rule).toMatch(/font-style:\s*normal/);
  });

  test('the code language picker is not typed as an uppercase micro-label', () => {
    // Inherited from the select token block: letter-spacing 0.44px +
    // text-transform uppercase, which rendered "php" as a spaced-out "PH P".
    const rule = styles.match(
      /\.block-card \.block-inline-lang-select\s*\{([^}]*)\}/,
    )?.[1];
    expect(rule).toMatch(/letter-spacing:\s*normal/);
    expect(rule).toMatch(/text-transform:\s*none/);
  });

  test.each([
    ['first', 0, [true, false]],
    ['middle', 1, [false, false]],
    ['last', 2, [false, true]],
  ])('%s block only disables movement beyond the list', (_label, index, disabled) => {
    const blocks = [{ id: 'a' }, { id: 'b' }, { id: 'c' }];
    const showBlockMenu = blockMenuHandler({ blocks });
    const button = document.createElement('button');
    button.getBoundingClientRect = () => ({ bottom: 0, right: 0 });

    showBlockMenu('editor', blocks[index].id, button);

    const actions = [...document.querySelectorAll('.block-context-menu button[data-action="moveBlock"]')];
    expect(actions.map((action) => action.disabled)).toEqual(disabled);
  });
});
