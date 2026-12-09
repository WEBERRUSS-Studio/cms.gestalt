/**
 * The block editor module (QUALITY-05 wave 3) — the zone's Jest spec that
 * reads the MODULE, not app.js (the row's DoD).
 *
 * The cut moved the block editor subsystem (app.js regions 1587-2304 +
 * 2784-3476) into panel/js/blockEditor.js, wrapped in initBlockEditor(ctx).
 * The riskiest part of a cut like this is the wiring, so this spec pins the
 * contract on both sides of the seam:
 *
 *  1. the module side — the init seam, the returned core API (the state map
 *     and helpers the remaining app.js zones alias), the ten action
 *     registrations, and the four internal handlers that left the window
 *     namespace (measured: their only callers sat inside the zone);
 *  2. the app.js side — the ctx factory, the init inside initRoutes, and
 *     the alias assignments that keep the remaining call sites' bare names
 *     working (same object reference, same semantics).
 *
 * The pure functions' behaviour is pinned by panelBlockHelpers (retargeted
 * to read the module), the picker by panelBlockPickerModal +
 * panelBlockPickerStyles, the bubble menu by panelBlockMenu — all four read
 * the module now. This spec adds the wiring contract + the two model
 * helpers extracted from the module for real (the genBlockId/makeBlock
 * shape the whole subsystem is built on).
 */

const fs = require('fs');
const path = require('path');

const MODULE_PATH = path.join(__dirname, '..', 'panel', 'js', 'blockEditor.js');
const APP_JS = path.join(__dirname, '..', 'panel', 'js', 'app.js');
const source = fs.readFileSync(MODULE_PATH, 'utf8');
const appJs = fs.readFileSync(APP_JS, 'utf8');

function extractFunction(name, deps) {
  const at = source.indexOf(`function ${name}(`);
  if (at === -1) throw new Error(`${name} not found in blockEditor.js`);
  const open = source.indexOf('{', at);
  let depth = 0;
  let end = -1;
  for (let i = open; i < source.length; i++) {
    if (source[i] === '{') depth++;
    else if (source[i] === '}' && --depth === 0) {
      end = i;
      break;
    }
  }
  if (end === -1) throw new Error(`unbalanced braces for ${name}`);
  const paramNames = Object.keys(deps || {});
  return new Function(...paramNames, `return ${source.slice(at, end + 1)}`)(
    ...paramNames.map((k) => deps[k]),
  );
}

describe('the block editor module — the init seam', () => {
  test('exports initBlockEditor(ctx) and returns the core API', () => {
    expect(source).toContain('export function initBlockEditor(ctx)');
    // The core the remaining app.js zones alias at init (state map + helpers,
    // shared with the page editor, live preview, autosave, validation and
    // revision history), and the five functions the page editor, the
    // blueprint form generation, the live preview and the validation call.
    const api = [
      'state: _blockEditors',
      'makeBlockState: _makeBlockState',
      'renderBlockList: _renderBlockList',
      'collectFromDom: _collectFromDom',
      'syncBlocks: _syncBlocks',
      'initAllEntryBlockFields',
      'genBlockId',
      'safeMarkdown',
      'blocksToMarkdown',
      'blocksToHtml',
    ];
    for (const key of api) {
      expect(source).toContain(key);
    }
  });

  test('registers the ten block actions under their names', () => {
    const actions = [
      'removeBlock', 'showBlockPickerAt', 'closeBlockPicker', 'addBlockAt',
      'showBlockMenu', 'duplicateBlock', 'moveBlock', 'openBlockImagePicker',
      'setHeadingLevel', 'setCalloutVariant',
    ];
    for (const action of actions) {
      expect(source).toContain(`registerAction("${action}", ${action});`);
    }
  });

  test('the four internal handlers left the window namespace', () => {
    // QUALITY-18 subtask 4 / wave 3: measured before the cut, their only
    // callers sat inside the zone — they are module-local consts now, the
    // bare calls resolve lexically, and the tripwire entries left with them.
    for (const name of ['initEntryBlockField', 'insertMarkdownBlock', 'autoGrow', 'handleSlashCommand']) {
      expect(source).not.toContain(`window.${name} =`);
      expect(source).toContain(`const ${name} = `);
    }
  });

  test('the borrowed dependencies arrive via ctx', () => {
    // store, i18n, icon, escapeHtml, showConfirm + the three that
    // live in app.js zones that stayed. api and registerAction stay bare
    // window globals (resolved at call time, as in app.js).
    // (The first draft carried `toast` — a scan false positive: the panel's
    // toast helper is showToast(); the shorthand killed initRoutes at the
    // first panel load. The zone never called a bare toast.)
    for (const dep of ['store', 'i18n', 'icon', 'escapeHtml', 'showConfirm', 'scheduleAutosave', 'schedulePreviewUpdate', 'openFilePickerModal']) {
      expect(source).toContain(dep);
    }
    expect(source).not.toMatch(/function _scheduleAutosave\(/);
    expect(source).not.toMatch(/function _schedulePreviewUpdate\(/);
  });
});

describe('the block editor module — the model helpers, for real', () => {
  const genBlockId = extractFunction('genBlockId');
  const makeBlock = extractFunction('makeBlock', { genBlockId });

  test('genBlockId mints unique b-prefixed ids', () => {
    const ids = new Set();
    for (let i = 0; i < 200; i++) {
      const id = genBlockId();
      expect(id).toMatch(/^b[a-z0-9]{1,7}$/);
      ids.add(id);
    }
    expect(ids.size).toBeGreaterThan(190);
  });

  test('makeBlock shapes every block type', () => {
    const text = makeBlock('text');
    expect(text).toMatchObject({ type: 'text', content: '' });
    expect(text.id).toMatch(/^b/);

    const heading = makeBlock('heading');
    expect(heading).toMatchObject({ type: 'heading', level: 2, text: '' });

    const image = makeBlock('image');
    expect(image).toMatchObject({ type: 'image', src: '', alt: '', caption: '' });

    const divider = makeBlock('divider');
    expect(divider).toMatchObject({ type: 'divider' });

    const callout = makeBlock('callout');
    expect(callout).toMatchObject({ type: 'callout', variant: 'info', text: '' });

    // The unknown type falls through to the text shape (pinned as-is).
    expect(makeBlock('mystery')).toMatchObject({ type: 'mystery', content: '' });
  });
});

describe('the app.js side — the wiring contract', () => {
  test('initRoutes initialises the module before the first route', () => {
    expect(appJs).toContain('initBlockEditor(blockEditorCtx())');
    // The aliases the remaining call sites keep by bare name.
    for (const alias of [
      '_blockEditors = blockEditorApi.state',
      '_makeBlockState = blockEditorApi.makeBlockState',
      '_renderBlockList = blockEditorApi.renderBlockList',
      '_collectFromDom = blockEditorApi.collectFromDom',
      '_syncBlocks = blockEditorApi.syncBlocks',
    ]) {
      expect(appJs).toContain(alias);
    }
  });

  test('the ctx factory carries the borrowed dependencies', () => {
    expect(appJs).toContain('const blockEditorCtx = () => ({');
    expect(appJs).toContain('scheduleAutosave: _scheduleAutosave');
    expect(appJs).toContain('schedulePreviewUpdate: _schedulePreviewUpdate');
    expect(appJs).toContain('openFilePickerModal');
  });

  test('the subsystem code is gone from app.js', () => {
    // The zone moved — app.js no longer defines the subsystem's functions.
    for (const gone of [
      'function _renderBlockCard(',
      'function _makeBlockState(',
      'const removeBlock = async',
      'const showBlockMenu = (',
      'const BLOCK_TYPES = [',
    ]) {
      expect(appJs).not.toContain(gone);
    }
  });
});
