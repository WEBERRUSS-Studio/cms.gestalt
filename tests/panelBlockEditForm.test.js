/**
 * GODFILE-15 — the block edit-form module (issue #103).
 *
 * renderBlockEditForm moved verbatim out of blockEditor.js (region 596-787):
 * the per-type inline form with the state-mirror inputs the core collects
 * from. Jest cannot import ESM here (no babel), so the established net shape
 * carries: source-scan + extractFunction evaluation. The pins below are the
 * module seam's contract: the eight type branches and the input/aria
 * contract _collectFromDom and the a11y tree read.
 */

const fs = require('fs');
const path = require('path');

const FORM_PATH = path.join(__dirname, '..', 'panel', 'js', 'blockEditForm.js');
const formSource = fs.readFileSync(FORM_PATH, 'utf8');

function extractFunction(name, src) {
	const at = src.indexOf(`function ${name}(`);
	if (at === -1) throw new Error(`${name} not found in blockEditForm.js`);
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
const icon = () => '<svg></svg>';

const renderBlockEditForm = new Function(
	'escapeHtml',
	'i18n',
	'icon',
	`return ${extractFunction('renderBlockEditForm', formSource)}`,
)(escapeHtml, i18n, icon);

describe('blockEditForm — the module seam (GODFILE-15)', () => {
	test('the init assigns the three borrowed deps and nothing else', () => {
		expect(formSource).toContain('export function initBlockEditForm(deps)');
		expect(formSource).toContain('let escapeHtml, i18n, icon;');
		expect(formSource).toContain('({ escapeHtml, i18n, icon } = deps);');
		// The form renders markup only — no state, no scheduling, no store.
		for (const gone of [
			'store',
			'scheduleAutosave',
			'schedulePreviewUpdate',
			'_blockEditors',
			'registerAction',
		]) {
			expect(formSource).not.toContain(gone);
		}
	});

	test('the form function is exported under its name', () => {
		expect(formSource).toContain('export function renderBlockEditForm(');
	});
});

describe('blockEditForm — the eight type branches, evaluated for real', () => {
	test('text: the content textarea carries the state-mirror ids', () => {
		const out = renderBlockEditForm(
			{ type: 'text', id: 'b1', content: 'Hi' },
			'__page__',
		);
		expect(out).toContain('id="block-content-b1"');
		expect(out).toContain('data-block-id="b1"');
		expect(out).toContain('>Hi</textarea>');
	});

	test('heading: the level bar drives the button group, the select mirrors', () => {
		const out = renderBlockEditForm(
			{ type: 'heading', id: 'b2', level: 3, text: 'T' },
			'__page__',
		);
		// The author-operated control is the button group...
		expect(out).toContain('data-action="setHeadingLevel"');
		expect(out).toContain('aria-pressed="true"');
		// ...the select is the state mirror _collectFromDom reads, out of the
		// a11y tree (the measured a11y decision, pinned as-is).
		expect(out).toContain('<select id="block-level-b2" class="sr-only"');
		expect(out).toContain('tabindex="-1" aria-hidden="true"');
	});

	test('image: the empty state offers the picker, the filled one the change overlay', () => {
		const empty = renderBlockEditForm(
			{ type: 'image', id: 'b3', src: '' },
			'__page__',
		);
		expect(empty).toContain('data-action="openBlockImagePicker"');
		expect(empty).toContain('id="block-src-b3"');

		const filled = renderBlockEditForm(
			{ type: 'image', id: 'b4', src: 'a.png', alt: 'A', caption: 'C' },
			'__page__',
		);
		expect(filled).toContain('<img src="a.png"');
		expect(filled).toContain('id="block-alt-b4"');
		expect(filled).toContain('id="block-caption-b4"');
		expect(filled).toContain('value="a.png"'); // the hidden state mirror
	});

	test('quote, divider, code: the remaining branches keep their ids', () => {
		expect(
			renderBlockEditForm({ type: 'quote', id: 'b5', text: 'Q', cite: 'C' }, '__page__'),
		).toContain('id="block-text-b5"');
		expect(
			renderBlockEditForm({ type: 'quote', id: 'b5', text: 'Q', cite: 'C' }, '__page__'),
		).toContain('id="block-cite-b5"');
		expect(renderBlockEditForm({ type: 'divider', id: 'b6' }, '__page__')).toBe(
			'<hr class="block-inline-divider">',
		);
		const code = renderBlockEditForm(
			{ type: 'code', id: 'b7', language: 'php', content: '<?php' },
			'__page__',
		);
		expect(code).toContain('id="block-lang-b7"');
		expect(code).toContain('id="block-content-b7"');
		// The selected language option reflects the block's language.
		expect(code).toContain('<option value="php" selected>');
	});

	test('callout: the variant buttons mirror the block state', () => {
		const out = renderBlockEditForm(
			{ type: 'callout', id: 'b8', variant: 'warning', text: 'W' },
			'__page__',
		);
		expect(out).toContain('id="block-callout-b8"');
		expect(out).toContain('data-variant="warning"');
		expect(out).toContain('data-action="setCalloutVariant"');
		expect(out).toContain('block-callout--warning');
	});

	test('video: the url + caption inputs, and an unknown type renders nothing', () => {
		const out = renderBlockEditForm(
			{ type: 'video', id: 'b9', url: 'u', caption: 'c' },
			'__page__',
		);
		expect(out).toContain('id="block-url-b9"');
		expect(out).toContain('id="block-caption-b9"');
		expect(renderBlockEditForm({ type: 'mystery', id: 'b10' }, '__page__')).toBe(
			'',
		);
	});
});