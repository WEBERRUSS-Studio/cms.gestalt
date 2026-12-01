/**
 * Tests for the block-editor helpers (safeUrl, decodeHtmlEntities,
 * safeMarkdown, blocksToMarkdown) extracted from panel/js/app.js.
 *
 * These guard the preview/parity contract: the panel renders user content
 * with the same safe Markdown subset the site renderer supports, and any
 * URL that is not http/https/mailto is dropped — not emitted as-is.
 */

const fs = require('fs');
const path = require('path');

const APP_JS = path.join(__dirname, '..', 'panel', 'js', 'app.js');
const source = fs.readFileSync(APP_JS, 'utf8');

function extractFunction(name) {
  const needle = `function ${name}(`;
  const at = source.indexOf(needle);
  if (at === -1) throw new Error(`${name} not found in app.js`);
  const open = source.indexOf('{', at);
  let depth = 0;
  for (let i = open; i < source.length; i++) {
    if (source[i] === '{') depth++;
    else if (source[i] === '}' && --depth === 0) {
      return source.slice(at, i + 1);
    }
  }
  throw new Error(`unbalanced braces for ${name}`);
}

const i18n = { t: (k) => k };

// escapeHtml is extracted from the real source (it uses `document` for
// textContent — jsdom provides it).
const escapeHtml = new Function(
  'window',
  'document',
  'i18n',
  `return ${extractFunction('escapeHtml')}`,
)(window, document, i18n);

// The extracted helpers close over the `new Function` scope, so the free
// variables (safeUrl, decodeHtmlEntities, escapeHtml) resolve from the
// parameters we pass — dependency injection without bundling.
const safeUrl = new Function(
  'window',
  'document',
  'i18n',
  'escapeHtml',
  `return ${extractFunction('safeUrl')}`,
)(window, document, i18n, escapeHtml);

const decodeHtmlEntities = new Function(
  'window',
  'document',
  'i18n',
  'escapeHtml',
  `return ${extractFunction('decodeHtmlEntities')}`,
)(window, document, i18n, escapeHtml);

const safeMarkdown = new Function(
  'window',
  'document',
  'i18n',
  'escapeHtml',
  'safeUrl',
  'decodeHtmlEntities',
  `return ${extractFunction('safeMarkdown')}`,
)(window, document, i18n, escapeHtml, safeUrl, decodeHtmlEntities);

const blocksToMarkdown = new Function(
  'window',
  'document',
  'i18n',
  'escapeHtml',
  `return ${extractFunction('blocksToMarkdown')}`,
)(window, document, i18n, escapeHtml);

describe('safeUrl', () => {
  test('allows http, https, mailto and relative URLs', () => {
    expect(safeUrl('https://example.com/x')).toBe('https://example.com/x');
    expect(safeUrl('http://example.com')).toBe('http://example.com');
    expect(safeUrl('mailto:a@b.c')).toBe('mailto:a@b.c');
    expect(safeUrl('/uploads/a.png')).toBe('/uploads/a.png');
    expect(safeUrl('#anchor')).toBe('#anchor');
    expect(safeUrl('images/x.png')).toBe('images/x.png');
    expect(safeUrl('//cdn.example.com/x')).toBe('//cdn.example.com/x');
  });

  test('rejects dangerous URL schemes', () => {
    expect(safeUrl('javascript:alert(1)')).toBe('');
    expect(safeUrl('data:text/html,<script>alert(1)</script>')).toBe('');
    expect(safeUrl('vbscript:msgbox(1)')).toBe('');
    expect(safeUrl('file:///etc/passwd')).toBe('');
    expect(safeUrl('ftp://x/y')).toBe('');
  });

  test('rejects schemes hidden behind ASCII control characters', () => {
    // URL parsers delete tab/newline before parsing.
    expect(safeUrl('java\tscript:alert(1)')).toBe('');
    expect(safeUrl('java\nscript:alert(1)')).toBe('');
  });

  test('rejects empty and nullish input', () => {
    expect(safeUrl('')).toBe('');
    expect(safeUrl('   ')).toBe('');
    expect(safeUrl(null)).toBe('');
    expect(safeUrl(undefined)).toBe('');
  });
});

describe('decodeHtmlEntities', () => {
  test('reverses escapeHtml output', () => {
    expect(decodeHtmlEntities(escapeHtml('a<b>&"c\'d'))).toBe('a<b>&"c\'d');
  });
});

describe('safeMarkdown', () => {
  test('escapes raw HTML in text', () => {
    const html = safeMarkdown('<script>alert(1)</script>');
    expect(html).not.toContain('<script>');
    expect(html).toContain('&lt;script&gt;');
  });

  test('renders bold/italic/strike/code', () => {
    const html = safeMarkdown('**bold** and *em* and ~~del~~ and `code`');
    expect(html).toContain('<strong>bold</strong>');
    expect(html).toContain('<em>em</em>');
    expect(html).toContain('<del>del</del>');
    expect(html).toContain('<code>code</code>');
  });

  test('wraps consecutive list items in a <ul>', () => {
    const html = safeMarkdown('- one\n- two');
    expect(html).toContain('<ul>');
    expect(html).toContain('<li>one</li>');
    expect(html).toContain('<li>two</li>');
    expect(html).toContain('</ul>');
  });

  test('drops javascript: links and images', () => {
    const html = safeMarkdown('[click](javascript:alert(1))');
    expect(html).not.toContain('javascript:');
    const img = safeMarkdown('![x](javascript:alert(1))');
    expect(img).not.toContain('javascript:');
    expect(img).not.toContain('<img');
  });

  test('keeps safe http links and images', () => {
    const link = safeMarkdown('[site](https://example.com)');
    expect(link).toContain('<a href="https://example.com">site</a>');
    const img = safeMarkdown('![alt](https://example.com/x.png)');
    expect(img).toContain('<img src="https://example.com/x.png"');
  });

  test('renders headings and horizontal rules', () => {
    expect(safeMarkdown('# Title')).toContain('<h1>Title</h1>');
    expect(safeMarkdown('---')).toContain('<hr>');
  });
});

describe('blocksToMarkdown', () => {
  test('serializes text, heading, and callout blocks', () => {
    const md = blocksToMarkdown([
      { id: 'a', type: 'text', content: 'Hello world' },
      { id: 'b', type: 'heading', level: 3, text: 'Sub' },
      { id: 'c', type: 'callout', variant: 'warning', text: 'Be careful' },
    ]);
    expect(md).toContain('Hello world');
    expect(md).toContain('### Sub');
    expect(md).toContain('> **WARNING**: Be careful');
  });

  test('serializes a video block as a markdown link', () => {
    const md = blocksToMarkdown([
      { id: 'v', type: 'video', url: 'https://youtube.com/watch?v=abc123' },
    ]);
    expect(md).toContain('[Video](https://youtube.com/watch?v=abc123)');
  });

  test('drops empty blocks and filters empties', () => {
    const md = blocksToMarkdown([
      { id: 'a', type: 'text', content: '' },
      { id: 'b', type: 'image', src: '', alt: '', caption: '' },
    ]);
    expect(md).toBe('');
  });
});

/**
 * The preview call sites, not just the helper.
 *
 * `window.insertMarkdown` re-rendered a preview pane with `marked.parse()` — the
 * vendor parser, which passes raw HTML straight through (security audit
 * 2026-11-28, finding 7). Two facts measured on origin/main before touching it:
 * nothing called it, and nothing rendered the elements it looks for
 * (`#page-content`, `#markdown-preview` appear nowhere in the panel but inside
 * that function). So the sink was unreachable, not "the pane the author looks
 * at" — the live block preview goes through blocksToHtml()/safeMarkdown, which an
 * earlier round had already escaped. The finding is therefore dead code carrying a
 * dangerous pattern, and it is deleted rather than hardened: a hardened copy is
 * still a second markdown renderer with no caller, waiting for someone to wire it
 * up without knowing what it used to do.
 *
 * Threat model, for the record, is not "the admin attacks himself": on a
 * multi-user install one author's entry content is opened in another user's pane,
 * and panel requests carry that user's session and CSRF token.
 */
describe('the editor preview path', () => {
  test('app.js contains no raw marked.parse call', () => {
    expect(source).not.toMatch(/marked\.parse\(/);
  });

  test('the dead marked-based preview handler is gone, not merely sanitized', () => {
    // ` = ` on purpose: window.insertMarkdownBlock is a different, live helper,
    // and a bare prefix match lands on it.
    expect(source).not.toMatch(/window\.insertMarkdown = /);
    expect(source).not.toMatch(/markdown-preview/);
    expect(source).not.toMatch(/getElementById\(["']page-content["']\)/);
  });

  test('the live toolbar helper edits the textarea and delegates the render', () => {
    const at = source.indexOf('window.insertMarkdownBlock = ');
    expect(at).toBeGreaterThan(-1);

    const block = source.slice(at, source.indexOf('};', at));
    // It never renders: no raw-HTML assignment, no vendor parser — it dispatches
    // `input`, and the delegated listener refreshes the preview through
    // safeMarkdown. One render path, not two that can drift.
    expect(block).not.toMatch(/\.innerHTML\s*=/);
    expect(block).not.toMatch(/marked/);
    expect(block).toMatch(/dispatchEvent\(new Event\("input"/);
  });

  test('the live block preview renders through safeMarkdown', () => {
    const at = source.indexOf('function blocksToHtml(');
    expect(at).toBeGreaterThan(-1);

    const block = source.slice(at, source.indexOf('\n\t}', at) > at ? source.indexOf('\n\t}', at) : at + 4000);
    expect(block).toMatch(/safeMarkdown\(/);
    expect(block).not.toMatch(/marked/);
  });

  test('safeMarkdown renders markup the preview must not execute as text', () => {
    const html = safeMarkdown('hello <img src=x onerror="alert(1)">');

    expect(html).not.toContain('<img');
    expect(html).toContain('&lt;img');
  });
});
