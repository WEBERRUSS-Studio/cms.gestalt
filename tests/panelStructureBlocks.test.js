/**
 * Tests for the structure-block editor (task E35).
 *
 * Three measured defects in the live panel:
 *   1. `.structure-block-header` carried `cursor: grab` while no block was
 *      draggable and no move control existed (measured: draggable null, 0
 *      handlers) — the affordance promised a reorder that did not exist.
 *   2. `removeStructureBlock` renumbered the header but never the input names.
 *      After remove + add, two controls shared a name and the save dropped a
 *      block (measured: 3 blocks -> remove middle -> add -> stored 1 block).
 *   3. The same re-index loop set an inline `onclick` on the remove button while
 *      the document click delegation also fired: one click removed two blocks
 *      (measured 3 -> 2 -> 0).
 *
 * The functions run for real, extracted from the panel sources.
 */

const fs = require('fs');
const path = require('path');
const { readPanelCss } = require('./panelCssSupport');

// GODFILE-22 stage 1 (issue #130) moved the Structure Field Helpers to
// components/structureFieldHelpers.js and the Utilities region (escapeHtml
// among it) to components/utilities.js; the extraction track follows the
// code — the source below is app.js + the components, so every needle
// (the structure helpers in their component, escapeHtml in utilities.js)
// resolves.
const APP_JS = path.join(__dirname, '..', 'panel', 'js', 'app.js');
const COMPONENT_JS = path.join(
  __dirname,
  '..',
  'panel',
  'js',
  'components',
  'structureFieldHelpers.js',
);
const UTILITIES_JS = path.join(
  __dirname,
  '..',
  'panel',
  'js',
  'components',
  'utilities.js',
);
// GODFILE-22 stage 3 (issue #160): generateFieldHtml (the structure branch's
// add/remove chrome) moved to blueprintForm.js; the scan follows the code.
const BLUEPRINT_FORM_JS = path.join(
  __dirname,
  '..',
  'panel',
  'js',
  'blueprintForm.js',
);
const source =
  fs.readFileSync(APP_JS, 'utf8') +
  '\n' +
  fs.readFileSync(COMPONENT_JS, 'utf8') +
  '\n' +
  fs.readFileSync(UTILITIES_JS, 'utf8') +
  '\n' +
  fs.readFileSync(BLUEPRINT_FORM_JS, 'utf8');

/**
 * Extract one function/handler by name from app.js.
 *
 * The method shape moved off the global namespace (QUALITY-05 wave 1):
 * `window.NAME = handler` became `const NAME = handler` +
 * `registerAction("NAME", NAME)`. The needle follows the code it pins; for
 * the const shape the extraction returns the RHS only, because the build
 * wrapper does `return <expr>` (the window shape returns the assignment
 * expression, which is what it always did).
 */
function extract(name, { method = false } = {}) {
  if (!method) {
    const fnNeedle = `function ${name}(`;
    const at = source.indexOf(fnNeedle);
    if (at === -1) throw new Error(`${name} not found in the panel sources`);
    return braceMatch(source, at, at);
  }
  const winNeedle = `window.${name} = `;
  const winAt = source.indexOf(winNeedle);
  if (winAt !== -1) {
    return braceMatch(source, winAt, winAt);
  }
  const constNeedle = `const ${name} = `;
  const constAt = source.indexOf(constNeedle);
  if (constAt === -1) throw new Error(`${name} not found in the panel sources`);
  return braceMatch(source, constAt, constAt + constNeedle.length);
}

/** Brace-match from `open` (the first `{` at/after `at`), slice from `sliceFrom`. */
function braceMatch(source, at, sliceFrom) {
  const open = source.indexOf('{', at);
  if (open === -1) throw new Error(`no body for ${sliceFrom}`);
  let depth = 0;
  for (let i = open; i < source.length; i++) {
    if (source[i] === '{') depth++;
    else if (source[i] === '}' && --depth === 0) {
      return source.slice(sliceFrom, i + 1);
    }
  }
  throw new Error(`unbalanced braces at ${at}`);
}

const CATALOG = {
  'structure.add_block': '+ Add Block',
  'structure.block_label': 'Block',
  'structure.remove_block': 'remove block',
  'structure.move_up': 'move block up',
  'structure.move_down': 'move block down',
};

let renderStructureBlock;
let renderStructureFieldInput;
let refreshStructureChrome;
let structureBlockTitle;
let structureBlockTitleForData;
let firstSubfieldName;
let escapeHtml;
let addStructureBlock;
let removeStructureBlock;
let moveStructureBlock;
let updateStructureBlockTitle;

beforeAll(() => {
  const i18n = { t: (key) => CATALOG[key] ?? key };
  const icon = (name, size) => `<svg data-icon="${name}" width="${size}" height="${size}"></svg>`;
  const build = (code) =>
    new Function(
      'i18n',
      'icon',
      'escapeHtml',
      'refreshStructureChrome',
      'structureBlockTitle',
      'structureBlockTitleForData',
      'firstSubfieldName',
      'renderStructureBlock',
      'renderStructureFieldInput',
      code,
    );

  const noop = () => {};
  escapeHtml = build(`return ${extract('escapeHtml')}`)(i18n);
  structureBlockTitleForData = build(
    `return ${extract('structureBlockTitleForData')}`,
  )(i18n, icon, escapeHtml);
  firstSubfieldName = build(`return ${extract('firstSubfieldName')}`)(
    i18n,
    icon,
    escapeHtml,
    noop,
    noop,
    structureBlockTitleForData,
  );
  structureBlockTitle = build(`return ${extract('structureBlockTitle')}`)(
    i18n,
    icon,
    escapeHtml,
    noop,
    structureBlockTitle,
    structureBlockTitleForData,
    firstSubfieldName,
  );
  refreshStructureChrome = build(`return ${extract('refreshStructureChrome')}`)(
    i18n,
    icon,
    escapeHtml,
    refreshStructureChrome,
    structureBlockTitle,
    structureBlockTitleForData,
    firstSubfieldName,
  );
  renderStructureFieldInput = build(
    `return ${extract('renderStructureFieldInput')}`,
  )(i18n, icon, escapeHtml);
  renderStructureBlock = build(`return ${extract('renderStructureBlock')}`)(
    i18n,
    icon,
    escapeHtml,
    refreshStructureChrome,
    structureBlockTitle,
    structureBlockTitleForData,
    firstSubfieldName,
    renderStructureBlock,
    renderStructureFieldInput,
  );

  const methods = {};
  for (const name of [
    'addStructureBlock',
    'removeStructureBlock',
    'moveStructureBlock',
    'updateStructureBlockTitle',
  ]) {
    methods[name] = build(`return ${extract(name, { method: true })}`)(
      i18n,
      icon,
      escapeHtml,
      // The methods call these by their module-scope names; inside the extracted
      // body they resolve through the arguments below.
      refreshStructureChrome,
      structureBlockTitle,
      structureBlockTitleForData,
      firstSubfieldName,
      renderStructureBlock,
    );
  }
  ({ addStructureBlock, removeStructureBlock, moveStructureBlock, updateStructureBlockTitle } = methods);
});

beforeEach(() => {
  document.body.innerHTML = '';
  // tests/setup.js mocks document.getElementById and document.querySelectorAll to
  // no-ops (they suit the module suites). This suite drives the real lookups that
  // addStructureBlock / refreshStructureChrome perform, so it restores them.
  document.getElementById = (id) => document.body.querySelector(`#${id}`);
  document.querySelectorAll = (selector) => document.body.querySelectorAll(selector);
  document.querySelector = (selector) => document.body.querySelector(selector);
  // jsdom has no scrollIntoView; addStructureBlock scrolls the new block into view.
  if (typeof Element.prototype.scrollIntoView !== 'function') {
    Element.prototype.scrollIntoView = function noopScroll() {};
  }
});

const STRUCTURE_FIELDS = [
  { name: 'label', type: 'text', label: 'Label' },
  { name: 'url', type: 'url', label: 'Link' },
];

/**
 * Render a structure field the way the globals form does, from block data.
 */
function mount(blocks) {
  const html = blocks
    .map((block, i) =>
      renderStructureBlock('social_items', STRUCTURE_FIELDS, block, i, blocks.length),
    )
    .join('');
  document.body.innerHTML = `
    <div class="structure-field" id="structure-social_items" data-field-name="social_items">
      <div class="structure-blocks" id="structure-social_items-blocks"
           data-structure-fields="${JSON.stringify(STRUCTURE_FIELDS).replace(/"/g, '&quot;')}">
        ${html}
      </div>
      <button type="button" class="structure-add-btn">+ Add Block</button>
    </div>`;
  return document.querySelector('.structure-field');
}

const labels = () =>
  [...document.querySelectorAll('.structure-block [name$=".label"]')].map((i) => i.value);
const names = () => [...document.querySelectorAll('.structure-block input')].map((i) => i.name);
const titles = () =>
  [...document.querySelectorAll('.structure-block-title')].map((s) => s.textContent.trim());

describe('structure block chrome', () => {
  test('the header names the block: ordinal plus the first sub-field value', () => {
    mount([{ label: 'Instagram', url: '' }, { label: 'LinkedIn', url: '' }]);
    expect(titles()).toEqual(['1 · Instagram', '2 · LinkedIn']);
  });

  test('an empty block falls back to the translated label plus the ordinal', () => {
    mount([{ label: '', url: '' }]);
    expect(titles()).toEqual(['Block 1']);
  });

  test('every block carries move up and move down controls', () => {
    mount([{ label: 'a', url: '' }, { label: 'b', url: '' }, { label: 'c', url: '' }]);
    expect(document.querySelectorAll('.structure-move-up').length).toBe(3);
    expect(document.querySelectorAll('.structure-move-down').length).toBe(3);
    expect(document.querySelectorAll('.structure-move-btn[data-action="moveStructureBlock"]').length).toBe(6);
  });

  test('the ends are disabled, not silently inert', () => {
    mount([{ label: 'a', url: '' }, { label: 'b', url: '' }, { label: 'c', url: '' }]);
    const up = [...document.querySelectorAll('.structure-move-up')];
    const down = [...document.querySelectorAll('.structure-move-down')];
    expect(up.map((b) => b.disabled)).toEqual([true, false, false]);
    expect(down.map((b) => b.disabled)).toEqual([false, false, true]);
  });

  test('chrome strings come from the catalogue, not from markup', () => {
    mount([{ label: 'a', url: '' }]);
    const up = document.querySelector('.structure-move-up');
    const remove = document.querySelector('.structure-remove-btn');
    expect(up.getAttribute('title')).toBe('move block up');
    expect(up.getAttribute('aria-label')).toBe('move block up');
    expect(remove.getAttribute('title')).toBe('remove block');
    expect(document.body.innerHTML).not.toContain('structure.move_up');
  });

  test('the first sub-field is wired to refresh the title', () => {
    mount([{ label: 'Instagram', url: '' }]);
    const wrapper = document.querySelector('.structure-field-item');
    expect(wrapper.getAttribute('data-action-input')).toBe('updateStructureBlockTitle');
    const input = wrapper.querySelector('input');
    input.value = 'Mastodon';
    updateStructureBlockTitle('social_items', input);
    expect(titles()).toEqual(['1 · Mastodon']);
  });
});

describe('reorder', () => {
  test('move up swaps the content and keeps names in index order', () => {
    mount([{ label: 'Instagram', url: 'i' }, { label: 'LinkedIn', url: 'l' }]);
    moveStructureBlock('social_items', 1, 'up');
    expect(labels()).toEqual(['LinkedIn', 'Instagram']);
    expect(names()).toEqual([
      'social_items[0].label',
      'social_items[0].url',
      'social_items[1].label',
      'social_items[1].url',
    ]);
    expect(titles()).toEqual(['1 · LinkedIn', '2 · Instagram']);
  });

  test('move down swaps the other way', () => {
    mount([{ label: 'a', url: '' }, { label: 'b', url: '' }, { label: 'c', url: '' }]);
    moveStructureBlock('social_items', 0, 'down');
    expect(labels()).toEqual(['b', 'a', 'c']);
    moveStructureBlock('social_items', 2, 'down'); // last block: no-op
    expect(labels()).toEqual(['b', 'a', 'c']);
  });

  test('a move past the end changes nothing', () => {
    mount([{ label: 'a', url: '' }, { label: 'b', url: '' }]);
    moveStructureBlock('social_items', 0, 'up');
    moveStructureBlock('social_items', 1, 'down');
    expect(labels()).toEqual(['a', 'b']);
  });

  test('the disabled state follows the new order', () => {
    mount([{ label: 'a', url: '' }, { label: 'b', url: '' }, { label: 'c', url: '' }]);
    moveStructureBlock('social_items', 2, 'up');
    const down = [...document.querySelectorAll('.structure-move-down')];
    expect(down.map((b) => b.disabled)).toEqual([false, false, true]);
    expect(
      [...document.querySelectorAll('.structure-move-up')].map((b) => b.disabled),
    ).toEqual([true, false, false]);
  });

  test('params are re-indexed, so a button acts on the block it now sits on', () => {
    mount([{ label: 'a', url: '' }, { label: 'b', url: '' }, { label: 'c', url: '' }]);
    moveStructureBlock('social_items', 2, 'up');
    const params = [...document.querySelectorAll('.structure-remove-btn')].map((b) =>
      JSON.parse(b.dataset.params),
    );
    expect(params.map((p) => p.blockIndex)).toEqual([0, 1, 2]);
    expect(params.every((p) => p.fieldName === 'social_items')).toBe(true);
  });
});

describe('add and remove keep the transport consistent', () => {
  test('remove re-indexes the control names, not only the header', () => {
    mount([{ label: 'a', url: '' }, { label: 'b', url: '' }, { label: 'c', url: '' }]);
    removeStructureBlock('social_items', 1);
    expect(names()).toEqual([
      'social_items[0].label',
      'social_items[0].url',
      'social_items[1].label',
      'social_items[1].url',
    ]);
    expect(labels()).toEqual(['a', 'c']);
  });

  test('add after remove produces unique names (the measured data-loss case)', () => {
    mount([{ label: 'Instagram', url: '' }, { label: 'LinkedIn', url: '' }, { label: 'Mastodon', url: '' }]);
    removeStructureBlock('social_items', 1);
    addStructureBlock('social_items', 'structure-social_items');
    const list = names();
    expect(new Set(list).size).toBe(list.length);
    const blockCount = document.querySelectorAll('.structure-block').length;
    expect(blockCount).toBe(3);
    // The fold collectGlobalsFormData performs must see three distinct slots.
    const folded = {};
    document.querySelectorAll('.structure-block input').forEach((input) => {
      const [, field, index, sub] = input.name.match(/^([^\[]+)\[(\d+)\]\.(\w+)$/);
      folded[index] = folded[index] || {};
      folded[index][sub] = input.value;
    });
    expect(Object.keys(folded).sort()).toEqual(['0', '1', '2']);
    expect(folded['0'].label).toBe('Instagram');
    expect(folded['1'].label).toBe('Mastodon');
    expect(folded['2'].label).toBe('');
  });

  test('remove installs no inline handler next to the delegated one', () => {
    mount([{ label: 'a', url: '' }, { label: 'b', url: '' }, { label: 'c', url: '' }]);
    removeStructureBlock('social_items', 1);
    const buttons = [...document.querySelectorAll('.structure-remove-btn')];
    expect(buttons.length).toBe(2);
    buttons.forEach((button) => expect(button.onclick).toBeNull());
  });

  test('one removal takes exactly one block', () => {
    mount([{ label: 'a', url: '' }, { label: 'b', url: '' }, { label: 'c', url: '' }]);
    removeStructureBlock('social_items', 0);
    expect(document.querySelectorAll('.structure-block').length).toBe(2);
    removeStructureBlock('social_items', 0);
    expect(document.querySelectorAll('.structure-block').length).toBe(1);
  });
});

describe('the affordance matches the behaviour', () => {
  test('the header no longer promises a drag', () => {
    const raw = readPanelCss();
    const css = raw.replace(/\/\*[\s\S]*?\*\//g, ''); // comments are prose, not declarations
    const rule = css.match(/\.structure-block-header\s*\{[^}]*\}/);
    expect(rule).not.toBeNull();
    expect(rule[0]).not.toMatch(/cursor:\s*grab/);
  });

  test('the move buttons are styled, including the disabled end', () => {
    const css = readPanelCss();
    expect(css).toMatch(/\.structure-move-btn[^{]*\{/);
    expect(css).toMatch(/\.structure-move-btn:disabled\s*\{[^}]*opacity/);
  });

  test('app.js registers the new actions and declares them in the markup', () => {
    // QUALITY-05 wave 1: the methods moved off the global namespace —
    // `const NAME = ` + registerAction, not `window.NAME = `.
    expect(source).toContain('const moveStructureBlock =');
    expect(source).toContain('const updateStructureBlockTitle =');
    expect(source).toContain('registerAction("moveStructureBlock", moveStructureBlock);');
    expect(source).toContain('data-action="moveStructureBlock"');
    expect(source).not.toContain('removeBtn.onclick');
  });
});

describe('translation catalogues', () => {
  const en = JSON.parse(fs.readFileSync(path.join(__dirname, '..', 'panel', 'translations', 'en.json'), 'utf8'));
  const de = JSON.parse(fs.readFileSync(path.join(__dirname, '..', 'panel', 'translations', 'de.json'), 'utf8'));
  const KEYS = [
    'structure.add_block',
    'structure.block_label',
    'structure.remove_block',
    'structure.move_up',
    'structure.move_down',
  ];

  test.each(KEYS)('both catalogues carry %s', (key) => {
    expect(typeof en[key]).toBe('string');
    expect(typeof de[key]).toBe('string');
    expect(en[key].length).toBeGreaterThan(0);
    expect(de[key].length).toBeGreaterThan(0);
  });

  test('the block chrome is not hardcoded in the markup any more', () => {
    expect(source).toContain('i18n.t("structure.add_block")');
    expect(source).toContain('i18n.t("structure.remove_block")');
    // The only "+ Add Block" left in app.js is the one this test reads.
    const hardcoded = source.split('>\n').filter((line) => line.trim() === '+ Add Block');
    expect(hardcoded).toEqual([]);
  });
});
