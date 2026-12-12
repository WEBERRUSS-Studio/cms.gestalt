/**
 * GODFILE-15 — the block list-rendering module (issue #103).
 *
 * The list rendering moved verbatim out of blockEditor.js (regions 206-312 +
 * 911-918): _renderBlockCard, _renderBlockList, _initBlockInputListeners and
 * autoGrow. Jest cannot import ESM here (no babel), so the established net
 * shape carries: source-scan + extractFunction evaluation. The pins below are
 * the module seam's contract: the init contract (eleven deps, the late-bound
 * subsystem refs arriving by value) and the six mechanical dep-name rewrites
 * resolving — no core-private name survives in the file.
 */

const fs = require('fs');
const path = require('path');

const RENDER_PATH = path.join(__dirname, '..', 'panel', 'js', 'blockRender.js');
const renderSource = fs.readFileSync(RENDER_PATH, 'utf8');

function extractFunction(name, src) {
	const at = src.indexOf(`function ${name}(`);
	if (at === -1) throw new Error(`${name} not found in blockRender.js`);
	const open = src.indexOf('{', at);
	let depth = 0;
	for (let i = open; i < src.length; i++) {
		if (src[i] === '{') depth++;
		else if (src[i] === '}' && --depth === 0) return src.slice(at, i + 1);
	}
	throw new Error(`unbalanced braces for ${name}`);
}

const i18n = { t: (k) => k };
const escapeHtml = (s) => String(s ?? '');
const icon = (name) => `<svg data-icon="${name}"></svg>`;
const blockTypes = [{ type: 'text', label: 'block.text', icon: 'pilcrow', desc: '' }];

// _renderBlockCard's deps, injected (renderBlockEditForm arrives from
// blockEditForm.js in the real module — a stand-in keeps the harness honest
// about the contract: the card embeds the form's output verbatim).
const renderBlockEditForm = () => '<form-standin/>';
const _renderBlockCard = new Function(
	'blockTypes',
	'escapeHtml',
	'i18n',
	'icon',
	'renderBlockEditForm',
	`return ${extractFunction('_renderBlockCard', renderSource)}`,
)(blockTypes, escapeHtml, i18n, icon, renderBlockEditForm);

describe('blockRender — the module seam (GODFILE-15)', () => {
	test('the init assigns the eleven deps, the late-bound refs among them', () => {
		expect(renderSource).toContain('export function initBlockRender(deps)');
		// The core's private names take clean module lets — the six
		// mechanical rewrites are listed in issue #103 (measured before the
		// cut). The function names keep their prefixes: they are this
		// module's own functions now.
		for (const leaked of [
			'_blockEditors',
			'_blockContainerOf',
			'BLOCK_TYPES',
			'SUPPORTS_FIELD_SIZING',
			'_collectFromDom',
			'_syncBlocks',
		]) {
			expect(renderSource).not.toContain(leaked);
		}
		// The late-bound subsystem refs are module lets, assigned by value at
		// init — the core calls initBlockRender after the subsystems hand
		// them back (the order is pinned in panelBlockEditor.test.js).
		expect(renderSource).toContain('let initDragDrop, handleSlashCommand;');
		for (const dep of [
			'blockTypes',
			'escapeHtml',
			'i18n',
			'icon',
			'supportsFieldSizing',
			'schedulePreviewUpdate',
			'scheduleAutosave',
			'blockEditors',
			'blockContainerOf',
			'initDragDrop',
			'handleSlashCommand',
		]) {
			expect(renderSource).toContain(dep);
		}
	});

	test('the four render functions are exported under their names', () => {
		expect(renderSource).toContain(
			'export { _renderBlockCard, _renderBlockList, _initBlockInputListeners, autoGrow };',
		);
		// renderBlockEditForm arrives from the edit-form module — the import
		// is the seam, not a copy.
		expect(renderSource).toContain(
			'import { renderBlockEditForm } from "./blockEditForm.js";',
		);
		expect(renderSource).not.toMatch(/function renderBlockEditForm\(/);
	});

	test('the moved call sites keep their verbatim strings', () => {
		// The pins panelBlockEditor.test.js retargeted here: the call sites
		// read the module lets — the strings are the ones the core carried
		// before the split (bodies verbatim, issue #103).
		expect(renderSource).toContain('handleSlashCommand(t.dataset.editorKey');
		expect(renderSource).toContain('initDragDrop(editorKey);');
	});
});

describe('blockRender — the card, evaluated for real', () => {
	test('the card wraps the form with the picker/menu/kebab controls', () => {
		const out = _renderBlockCard(
			'__page__',
			null,
			{ type: 'text', id: 'b1' },
			2,
		);
		expect(out).toContain('data-block-id="b1"');
		expect(out).toContain('data-editor-key="__page__"');
		// The between-blocks add control and the kebab menu: the exact
		// markup the panelBlockPickerStyles pins read (lucide icons, not
		// characters). The icon mock renders <svg data-icon="name">.
		expect(out).toContain('data-action="showBlockPickerAt"');
		expect(out).toContain(
			'<span class="block-between-plus"><svg data-icon="plus"></svg></span>',
		);
		expect(out).toContain('data-action="showBlockMenu"');
		expect(out).toContain('class="block-kebab-btn"');
		// The edit form is embedded verbatim.
		expect(out).toContain('<form-standin/>');
		// The type chip reflects the block type.
		expect(out).toContain('block-type-text');
	});

	test('an unknown type falls back to the square chip, pinned as-is', () => {
		const out = _renderBlockCard(
			'__page__',
			null,
			{ type: 'mystery', id: 'b2' },
			0,
		);
		expect(out).toContain('block-type-mystery');
	});
});