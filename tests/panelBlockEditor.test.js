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
const WIRING_JS = path.join(__dirname, '..', 'panel', 'js', 'wiring.js');
const wiringJs = fs.readFileSync(WIRING_JS, 'utf8');
// QUALITY-05 block sub-split: the picker and the popovers moved to their own
// modules — the registration + retired-handler pins read all three.
// GODFILE-15 (issue #103): the model, the edit form and the list rendering
// moved to their own modules of the ESM graph — the combined read follows
// the code (blockRender.js carries the moved call sites and autoGrow).
const blockRenderJs = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'js', 'blockRender.js'), 'utf8');
const blockModelJs = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'js', 'blockModel.js'), 'utf8');
const combinedSource = source
  + fs.readFileSync(path.join(__dirname, '..', 'panel', 'js', 'blockPicker.js'), 'utf8')
  + fs.readFileSync(path.join(__dirname, '..', 'panel', 'js', 'blockMenu.js'), 'utf8')
  + blockRenderJs;

function extractFunction(name, deps, src) {
  const body = src || source;
  const at = body.indexOf(`function ${name}(`);
  if (at === -1) throw new Error(`${name} not found in ${src ? 'the given module' : 'blockEditor.js'}`);
  const open = body.indexOf('{', at);
  let depth = 0;
  let end = -1;
  for (let i = open; i < body.length; i++) {
    if (body[i] === '{') depth++;
    else if (body[i] === '}' && --depth === 0) {
      end = i;
      break;
    }
  }
  if (end === -1) throw new Error(`unbalanced braces for ${name}`);
  const paramNames = Object.keys(deps || {});
  return new Function(...paramNames, `return ${body.slice(at, end + 1)}`)(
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
      expect(combinedSource).toContain(`registerAction("${action}", ${action});`);
    }
  });

  test('the four internal handlers left the window namespace', () => {
    // QUALITY-18 subtask 4 / wave 3: measured before the cut, their only
    // callers sat inside the zone — they are module-local consts now, the
    // bare calls resolve lexically, and the tripwire entries left with them.
    // (handleSlashCommand moved to blockMenu.js in the sub-split — it is a
    // module-local const there, handed back to the core.)
    for (const name of ['initEntryBlockField', 'insertMarkdownBlock', 'autoGrow', 'handleSlashCommand']) {
      expect(combinedSource).not.toContain(`window.${name} =`);
      expect(combinedSource).toContain(`const ${name} = `);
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
  // GODFILE-15 (issue #103): the model moved to blockModel.js — the
  // extraction follows the code, the rule does not move.
  const genBlockId = extractFunction('genBlockId', {}, blockModelJs);
  const makeBlock = extractFunction('makeBlock', { genBlockId }, blockModelJs);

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

describe('the wiring.js side — the wiring contract', () => {
  test('initRoutes initialises the module before the first route', () => {
    expect(wiringJs).toContain('initBlockEditor(blockEditorCtx())');
    // The aliases the remaining call sites keep by bare name.
    for (const alias of [
      '_blockEditors = blockEditorApi.state',
      '_makeBlockState = blockEditorApi.makeBlockState',
      '_renderBlockList = blockEditorApi.renderBlockList',
      '_collectFromDom = blockEditorApi.collectFromDom',
      '_syncBlocks = blockEditorApi.syncBlocks',
    ]) {
      expect(wiringJs).toContain(alias);
    }
  });

  test('the ctx factory carries the borrowed dependencies', () => {
    expect(wiringJs).toContain('const blockEditorCtx = () => ({');
    // GODFILE-22 stage 1 (issue #154): the schedulers moved to pageEditor.js —
    // the ctx carries call-time wrappers (the ctx object is constructed before
    // the init assignment); the needle follows the code, the rule does not move.
    // GODFILE-22 stage 3 (issue #171): openFilePickerModal moved to
    // components/revisionHistory.js — the ctx entry stays bare and resolves
    // through the module's publication at ctx-construction time.
    expect(wiringJs).toContain('scheduleAutosave: (...args) => _scheduleAutosave(...args)');
    expect(wiringJs).toContain('schedulePreviewUpdate: (...args) => _schedulePreviewUpdate(...args)');
    expect(wiringJs).toContain('openFilePickerModal');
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

// tests/setup.js mocks document.getElementById to null — the collector spec
// below drives real DOM lookups. The house restoration (panelPageEditor.js's
// spec carries the same shape).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);

describe('the collector split — the whole chain for real (QUALITY-64 wave 3)', () => {
	// The 42-line _collectFromDom chain became two collectors; this spec
	// runs the whole dispatch for real (extracted functions, jsdom inputs)
	// so a dropped branch or a lost _syncBlocks call goes red.
	const sync = extractFunction('_syncBlocks', {});
	const secondary = extractFunction('collectSecondaryBlockType', {});
	const one = extractFunction('collectBlockFromDom', {
		collectSecondaryBlockType: secondary,
	});
	const collect = extractFunction('_collectFromDom', {
		collectBlockFromDom: one,
		_syncBlocks: sync,
	});

	test('every field-carrying block type collects, and the JSON syncs', () => {
		const mk = (id, value, attrs = {}) => {
			const el = document.createElement('input');
			el.id = id;
			el.value = value;
			for (const [k, v] of Object.entries(attrs)) el.dataset[k] = v;
			document.body.appendChild(el);
		};
		mk('sync-json', '');
		mk('block-content-t1', 'text body');
		mk('block-level-h1', '3');
		mk('block-text-h1', 'Heading text');
		mk('block-src-i1', '/media/a.jpg');
		mk('block-alt-i1', 'alt text');
		mk('block-caption-i1', 'caption');
		mk('block-text-q1', 'quoted');
		mk('block-cite-q1', 'author');
		mk('block-lang-c1', 'php');
		mk('block-content-c1', 'echo 1;');
		mk('block-callout-x1', '', { variant: 'tip' });
		mk('block-text-x1', 'callout text');
		mk('block-url-v1', 'https://example.test/v');
		mk('block-caption-v1', 'video caption');

		const state = {
			syncInputId: 'sync-json',
			syncInputEl: null,
			blocks: [
				{ id: 't1', type: 'text', content: '' },
				{ id: 'h1', type: 'heading', level: 2, text: '' },
				{ id: 'i1', type: 'image', src: '', alt: '', caption: '' },
				{ id: 'q1', type: 'quote', text: '', cite: '' },
				{ id: 'c1', type: 'code', language: '', content: '' },
				{ id: 'x1', type: 'callout', variant: 'info', text: '' },
				{ id: 'v1', type: 'video', url: '', caption: '' },
				{ id: 'd1', type: 'divider' },
			],
		};
		collect(state);

		const [t, h, img, q, c, co, v, d] = state.blocks;
		expect(t.content).toBe('text body');
		expect(h).toMatchObject({ level: 3, text: 'Heading text' });
		expect(img).toMatchObject({ src: '/media/a.jpg', alt: 'alt text', caption: 'caption' });
		expect(q).toMatchObject({ text: 'quoted', cite: 'author' });
		expect(c).toMatchObject({ language: 'php', content: 'echo 1;' });
		expect(co).toMatchObject({ variant: 'tip', text: 'callout text' });
		expect(v).toMatchObject({ url: 'https://example.test/v', caption: 'video caption' });
		expect(d).toEqual({ id: 'd1', type: 'divider' });
		// The old inline chain ended in _syncBlocks — the dispatch must too.
		expect(document.getElementById('sync-json').value).toBe(
			JSON.stringify(state.blocks),
		);
		document.body.innerHTML = '';
	});
});

describe('the block sub-split — picker / menu / drag-drop modules (QUALITY-05)', () => {
  const pickerJs = fs.readFileSync(
    path.join(__dirname, '..', 'panel', 'js', 'blockPicker.js'), 'utf8');
  const menuJs = fs.readFileSync(
    path.join(__dirname, '..', 'panel', 'js', 'blockMenu.js'), 'utf8');
  const dndJs = fs.readFileSync(
    path.join(__dirname, '..', 'panel', 'js', 'blockDragDrop.js'), 'utf8');

  test('each subsystem module exports its init seam', () => {
    expect(pickerJs).toContain('export function initBlockPicker(deps)');
    expect(menuJs).toContain('export function initBlockMenu(deps)');
    expect(dndJs).toContain('export function initBlockDragDrop(deps)');
  });

  test('the core imports and initializes all three, wiring the returned refs', () => {
    // The seam contract: the modules hand back exactly the references the
    // core calls (closeBlockPicker, handleSlashCommand, initDragDrop) and
    // the core assigns them before any of its call sites can run.
    expect(source).toContain('import { initBlockPicker } from "./blockPicker.js";');
    expect(source).toContain('import { initBlockMenu } from "./blockMenu.js";');
    expect(source).toContain('import { initBlockDragDrop } from "./blockDragDrop.js";');
    expect(source).toContain('closeBlockPicker = pickerApi.closeBlockPicker;');
    expect(source).toContain('handleSlashCommand = menuApi.handleSlashCommand;');
    expect(source).toContain('initDragDrop = dndApi.initDragDrop;');
    for (const name of ['closeBlockPicker', 'handleSlashCommand', 'initDragDrop']) {
      expect(source).toContain(`let ${name};`);
    }
  });

  test('the core call sites use the wired refs, not the moved definitions', () => {
    // addBlockAt closes the picker; the input listeners route the slash
    // command; _renderBlockList wires the drag & drop per editor.
    // GODFILE-15: the latter two call sites moved to blockRender.js with
    // their bodies — the combined read carries them; the strings are
    // verbatim (the module lets carry the same names, issue #103).
    expect(source).toContain('closeBlockPicker();');
    expect(combinedSource).toContain('handleSlashCommand(t.dataset.editorKey');
    expect(combinedSource).toContain('initDragDrop(editorKey);');
    // The moved definitions are gone from the core — the pins would break
    // silently if a copy (instead of a move) had been left behind. The
    // _-prefixed form is pinned without the `function` keyword: a call to
    // the dead name is the real regression shape (measured by mutation).
    for (const gone of [
      '_blockSvgIcon(',
      '_initDragDrop(',
      '_showBubbleMenu(',
      '_showSlashPicker(',
    ]) {
      expect(source).not.toContain(gone);
    }
    expect(source).not.toMatch(/[^a-zA-Z]showBlockMenu = /);
  });

  test('the moved modules carry no unresolved core internals', () => {
    // The subsystems reach the core only through their deps — a leaked
    // _blockEditors/BLOCK_TYPES reference is a ReferenceError at run time,
    // invisible to Jest unless pinned here (the toast lesson, wave 3).
    for (const leaked of [
      '_blockEditors', '_collectFromDom', '_renderBlockList', '_syncBlocks',
      '_blockContainerOf', 'BLOCK_TYPES',
    ]) {
      expect(pickerJs).not.toContain(leaked);
      expect(menuJs).not.toContain(leaked);
      expect(dndJs).not.toContain(leaked);
    }
  });
});

describe('the GODFILE-15 split — model / edit-form / render modules (issue #103)', () => {
  const formJs = fs.readFileSync(
    path.join(__dirname, '..', 'panel', 'js', 'blockEditForm.js'), 'utf8');

  test('the core imports and initializes the three new modules', () => {
    expect(source).toContain('from "./blockModel.js";');
    expect(source).toContain('from "./blockEditForm.js";');
    expect(source).toContain('from "./blockRender.js";');
    expect(source).toContain('initBlockModel({ escapeHtml, i18n });');
    expect(source).toContain('initBlockEditForm({ escapeHtml, i18n, icon });');
    expect(source).toContain('initBlockRender({');
  });

  test('the render module initializes after the subsystems hand back their refs', () => {
    // The late-bound refs arrive by value: the core assigns them, then calls
    // initBlockRender — the render calls only ever run after init.
    const renderAt = source.indexOf('initBlockRender({');
    const menuAt = source.indexOf('handleSlashCommand = menuApi.handleSlashCommand;');
    const dndAt = source.indexOf('initDragDrop = dndApi.initDragDrop;');
    expect(renderAt).toBeGreaterThan(menuAt);
    expect(renderAt).toBeGreaterThan(dndAt);
    // QUALITY-64 wave 3: the render init moved to module scope with the
    // split — one tab, not two. The order rule the pin guards is unchanged.
    expect(source).toContain('initDragDrop,\n\thandleSlashCommand,');
  });

  test('the new modules export their functions', () => {
    expect(blockModelJs).toContain('export function genBlockId(');
    expect(blockModelJs).toContain('export function makeBlock(');
    expect(blockModelJs).toContain('export function safeMarkdown(');
    expect(blockModelJs).toContain('export function blocksToMarkdown(');
    expect(blockModelJs).toContain('export function blocksToHtml(');
    expect(formJs).toContain('export function renderBlockEditForm(');
    expect(blockRenderJs).toContain(
      'export { _renderBlockCard, _renderBlockList, _initBlockInputListeners, autoGrow };',
    );
  });

  test('the moved modules carry no unresolved core internals', () => {
    // The six mechanical dep-name rewrites (issue #103): blockRender.js
    // must not carry the core's private names — the deps arrive as clean
    // module lets. Its own _render* functions are the module's own names
    // and stay (the shape blockPicker.js's _blockSvgIcon carries).
    for (const leaked of [
      '_blockEditors', '_blockContainerOf', 'BLOCK_TYPES',
      'SUPPORTS_FIELD_SIZING', '_collectFromDom', '_syncBlocks',
    ]) {
      expect(blockRenderJs).not.toContain(leaked);
      expect(blockModelJs).not.toContain(leaked);
      expect(formJs).not.toContain(leaked);
    }
  });
});
