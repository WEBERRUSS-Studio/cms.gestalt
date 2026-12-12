/**
 * GODFILE-15 — the block model module (issue #103).
 *
 * The model moved verbatim out of blockEditor.js (region 354-594): genBlockId,
 * makeBlock, decodeHtmlEntities, safeUrl, safeMarkdown, blocksToMarkdown,
 * blocksToHtml. Jest cannot import ESM here (no babel), so the established
 * net shape carries: source-scan + extractFunction evaluation — the same
 * harness panelBlockHelpers uses. The pins below are the module seam's
 * contract: the pure model's behaviour, evaluated for real.
 */

const fs = require('fs');
const path = require('path');

const MODEL_PATH = path.join(__dirname, '..', 'panel', 'js', 'blockModel.js');
const modelSource = fs.readFileSync(MODEL_PATH, 'utf8');

function extractFunction(name, src) {
	const at = src.indexOf(`function ${name}(`);
	if (at === -1) throw new Error(`${name} not found in blockModel.js`);
	const open = src.indexOf('{', at);
	let depth = 0;
	for (let i = open; i < src.length; i++) {
		if (src[i] === '{') depth++;
		else if (src[i] === '}' && --depth === 0) return src.slice(at, i + 1);
	}
	throw new Error(`unbalanced braces for ${name}`);
}

const i18n = { t: (k) => k };
// escapeHtml comes from the real source (jsdom provides document). GODFILE-22
// stage 1 (issue #130) moved the Utilities region — escapeHtml among it — to
// components/utilities.js; the extraction track follows the code.
const utilitiesSource = fs.readFileSync(
	path.join(__dirname, '..', 'panel', 'js', 'components', 'utilities.js'),
	'utf8',
);
const escapeHtml = new Function(
	'window',
	'document',
	'i18n',
	`return ${extractFunction('escapeHtml', utilitiesSource)}`,
)(window, document, i18n);

const genBlockId = new Function(
	`return ${extractFunction('genBlockId', modelSource)}`,
)();
const safeUrl = new Function(
	'escapeHtml',
	`return ${extractFunction('safeUrl', modelSource)}`,
)(escapeHtml);
const decodeHtmlEntities = new Function(
	`return ${extractFunction('decodeHtmlEntities', modelSource)}`,
)();
const safeMarkdown = new Function(
	'escapeHtml',
	'safeUrl',
	'decodeHtmlEntities',
	`return ${extractFunction('safeMarkdown', modelSource)}`,
)(escapeHtml, safeUrl, decodeHtmlEntities);
const makeBlock = new Function(
	'genBlockId',
	`return ${extractFunction('makeBlock', modelSource)}`,
)(genBlockId);
const blocksToMarkdown = new Function(
	`return ${extractFunction('blocksToMarkdown', modelSource)}`,
)();
const blocksToHtml = new Function(
	'i18n',
	'escapeHtml',
	'safeUrl',
	'safeMarkdown',
	`return ${extractFunction('blocksToHtml', modelSource)}`,
)(i18n, escapeHtml, safeUrl, safeMarkdown);

describe('blockModel — the module seam (GODFILE-15)', () => {
	test('the init assigns the two borrowed deps and nothing else', () => {
		// The borrowed-deps pattern is blockEditor.js's own: module-level
		// lets, assigned once at init. Measured free variables: escapeHtml
		// (safeMarkdown, blocksToHtml) and i18n (blocksToHtml's video hint).
		expect(modelSource).toContain('export function initBlockModel(deps)');
		expect(modelSource).toContain('let escapeHtml, i18n;');
		expect(modelSource).toContain('({ escapeHtml, i18n } = deps);');
		// No other dep leaks in — the model is pure but for those two.
		// (The check is the call form: `icon` as a substring also matches
		// the block-callout-icon CSS class the callout markup carries.)
		expect(modelSource).not.toMatch(/\bicon\(/);
		for (const gone of ['store', 'showConfirm', 'scheduleAutosave']) {
			expect(modelSource).not.toContain(gone);
		}
	});

	test('every model function is exported under its name', () => {
		for (const name of [
			'genBlockId',
			'makeBlock',
			'decodeHtmlEntities',
			'safeUrl',
			'safeMarkdown',
			'blocksToMarkdown',
			'blocksToHtml',
		]) {
			expect(modelSource).toContain(`export function ${name}(`);
		}
	});
});

describe('blockModel — the model, evaluated for real', () => {
	test('genBlockId mints b-prefixed ids and makeBlock shapes every type', () => {
		expect(genBlockId()).toMatch(/^b[a-z0-9]{1,7}$/);
		expect(makeBlock('callout')).toMatchObject({
			variant: 'info',
			text: '',
		});
		expect(makeBlock('video')).toMatchObject({ url: '', caption: '' });
		// The unknown type falls through to the text shape (pinned as-is).
		expect(makeBlock('mystery')).toMatchObject({
			type: 'mystery',
			content: '',
		});
	});

	test('the URL policy: http/https/mailto and relative only', () => {
		expect(safeUrl('https://example.com/x')).toBe('https://example.com/x');
		expect(safeUrl('mailto:a@b.c')).toBe('mailto:a@b.c');
		expect(safeUrl('/relative/path')).toBe('/relative/path');
		expect(safeUrl('javascript:alert(1)')).toBe('');
		// The control-char form: URL parsers delete tab/newline before
		// parsing, so "java\tscript:" must not slip through.
		expect(safeUrl('java\tscript:alert(1)')).toBe('');
	});

	test('safeMarkdown renders the safe subset and never raw HTML', () => {
		const out = safeMarkdown('# Head\n\n- one\n- two\n\n**bold**');
		expect(out).toContain('<h1>Head</h1>');
		expect(out).toContain('<ul><li>one</li><li>two</li></ul>');
		expect(out).toContain('<strong>bold</strong>');
		// Raw HTML is escaped, not passed through.
		expect(safeMarkdown('<script>alert(1)</script>')).not.toContain(
			'<script>',
		);
	});

	test('the serialization round trips: markdown and HTML', () => {
		const blocks = [
			{ type: 'text', content: 'Hello **world**' },
			{ type: 'divider' },
			{ type: 'heading', level: 3, text: 'Head' },
		];
		const md = blocksToMarkdown(blocks);
		expect(md).toContain('Hello **world**');
		expect(md).toContain('---');
		expect(md).toContain('### Head');

		const html = blocksToHtml(blocks);
		expect(html).toContain('<div class="block-text">');
		expect(html).toContain('<hr class="block-divider">');
		expect(html).toContain('<h3>Head</h3>');
	});

	test('blocksToHtml drops unsafe image/video URLs instead of emitting them', () => {
		const html = blocksToHtml([
			{ type: 'image', src: 'javascript:alert(1)', alt: 'x' },
			{ type: 'video', url: 'javascript:alert(1)' },
		]);
		expect(html).toBe('');
	});
});