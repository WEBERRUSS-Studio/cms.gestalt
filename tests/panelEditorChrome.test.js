/**
 * Tests for PANELUI-03 + PANELUI-04: the panel chrome follows the theme and
 * the editor is borderless.
 *
 * PANELUI-03 (measured before): the gestalt logo was an <img src="gestalt.svg">
 * whose paths carry no fill, so it rendered #000 in both themes — on the
 * dark sidebar (#2a2a2a) that is ~1.5:1. The fix paints a CSS mask with
 * var(--color-text), so the mark follows --color-text and cannot drift from
 * the surrounding text in either theme.
 *
 * PANELUI-04: the designer removed the editor-container border and the inner
 * divider lines. The container frame was put back the same day, and
 * 2026-11-26 also restored the editor-header and locale-tabs dividers to the
 * shipped value ("so wie zuvor"). Only the editor-fields divider is still out
 * — see the test below, which names it as an open decision rather than a fact.
 */

const fs = require('fs');
const path = require('path');

const PANEL_DIR = path.join(__dirname, '..', 'panel');
const { readPanelCss } = require('./panelCssSupport');
const css = readPanelCss();
const index = fs.readFileSync(path.join(PANEL_DIR, 'index.php'), 'utf8');

/** Parse top-level rules: { selector, selectors[], body, decls[] }. */
function parseRules(source) {
  const stripped = source.replace(/\/\*[\s\S]*?\*\//g, (m) => m.replace(/[^\n]/g, ' '));
  const rules = [];
  let i = 0;
  while (i < stripped.length) {
    const open = stripped.indexOf('{', i);
    if (open === -1) break;
    const selector = stripped.slice(i, open).trim().replace(/\s+/g, ' ');
    let depth = 1;
    let close = open + 1;
    while (close < stripped.length && depth > 0) {
      if (stripped[close] === '{') depth++;
      else if (stripped[close] === '}') depth--;
      close++;
    }
    const body = stripped.slice(open + 1, close - 1);
    rules.push({
      selector,
      selectors: selector.split(',').map((s) => s.trim()).filter(Boolean),
      body,
      decls: body.split(';').map((d) => d.trim()).filter(Boolean),
    });
    i = close;
  }
  return rules;
}

const rules = parseRules(css);
const lastRuleFor = (selector) => {
  const matching = rules.filter((r) => r.selectors.includes(selector));
  return matching[matching.length - 1];
};
/**
 * Effective value of a property for a plain selector, the way the cascade works:
 * the LAST rule that declares the property wins — which is not the same as the
 * last rule that mentions the selector. `.editor-header` is defined twice at
 * top level (1204 and 7397); only the first declares the divider, and the later
 * one does not reset it, so the divider holds. A test that read only the last
 * rule would call that a regression.
 * Media-query blocks count as later rules here; for the properties asserted
 * below none of them declares anything (checked 2026-11-26).
 */
const cascadeValue = (selector, prop) => {
  const declared = rules
    .filter((r) => r.selectors.includes(selector))
    .flatMap((r) => r.decls.filter((d) => d.startsWith(prop + ':')))
    .map((d) => d.slice(prop.length + 1).trim());
  return declared.length ? declared[declared.length - 1] : undefined;
};

describe('PANELUI-03: the logo follows the theme', () => {
  test('no <img> gestalt.svg remains in the panel markup', () => {
    expect(index).not.toContain('assets/gestalt.svg');
  });

  test('the sidebar and login logo are mask elements with accessible names', () => {
    expect(index).toContain('<span class="logo-mark" aria-hidden="true"></span>');
    expect(index).toMatch(/<a href="#\/dashboard" class="logo" aria-label="gestalt">/);
    expect(index).toContain('<span class="login-logo-mark" role="img" aria-label="gestalt"></span>');
  });

  test('the mark paints var(--color-text) through a mask of the SVG', () => {
    const masked = rules.filter((r) => r.decls.some((d) => d.startsWith('mask: url(')));
    expect(masked.length).toBe(1);
    const decls = masked[0].decls.join('; ');
    expect(decls).toContain('background: var(--color-text)');
    expect(decls).toContain('mask: url("../assets/gestalt.svg") no-repeat center / contain');
    expect(masked[0].selectors).toContain('.login-logo-mark');
    expect(masked[0].selectors).toContain('.sidebar-header .logo-mark');
  });

  test('the old <img>-based logo sizing rule is gone', () => {
    expect(lastRuleFor('.sidebar-header .logo img')).toBeUndefined();
    expect(css).not.toContain('.sidebar-header .logo img');
  });
});

describe('PANELUI-04: the editor renders without its divider lines', () => {
  test('.editor-container keeps its 1px frame (designer amendment 2026-11-26)', () => {
    // The original request removed the frame; the designer then amended it:
    // the container gets its border back. Only the INNER dividers stay gone.
    const rule = lastRuleFor('.editor-container');
    expect(rule).toBeDefined();
    expect(rule.decls).toContain('border: 1px solid var(--color-border)');
  });

  test('the panel chrome lines are gone (sidebar, top-bar, breadcrumbs)', () => {
    const sidebar = lastRuleFor('.sidebar');
    expect(sidebar.decls.join(' ')).not.toMatch(/border-right/);
    const topBar = lastRuleFor('.top-bar');
    expect(topBar.decls.join(' ')).not.toMatch(/border/);
    const crumbs = lastRuleFor('.breadcrumbs');
    expect(crumbs.decls.join(' ')).not.toMatch(/border/);
  });

  test('.content-area padding is 16px', () => {
    const rule = lastRuleFor('.content-area');
    expect(rule).toBeDefined();
    expect(rule.decls).toContain('padding: var(--space-16px)');
  });

  test('.editor-header divider is back at the shipped value', () => {
    expect(lastRuleFor('.editor-header')).toBeDefined();
    expect(cascadeValue('.editor-header', 'border-bottom')).toBe('1px solid var(--color-border)');
  });

  test('.editor-fields still has no divider (OPEN — not asked for, not asserted as design)', () => {
    // Restoring locale-tabs and editor-header left this one asymmetric: the
    // fields block ends without a line under it. Either restore it for full
    // parity with the shipped panel, or keep it out on purpose. Until then this
    // test records the asymmetry instead of hiding it.
    expect(lastRuleFor('.editor-fields')).toBeDefined();
    expect(cascadeValue('.editor-fields', 'border-bottom')).toBeUndefined();
  });

  test('.locale-tabs divider is back at the shipped value (the tab chip border stays too)', () => {
    expect(cascadeValue('.locale-tabs', 'border-bottom')).toBe('1px solid var(--color-border)');
    const chip = lastRuleFor('.locale-tab');
    expect(chip).toBeDefined();
    expect(chip.decls).toContain('border: 1px solid var(--color-border)');
  });

  test('the tab state colour rules stay (they reference border-color)', () => {
    ['.locale-tab:hover', '.locale-tab.active', '.locale-tab.outdated'].forEach((selector) => {
      const rule = lastRuleFor(selector);
      expect(rule).toBeDefined();
      expect(rule.decls.join(' ')).toContain('border-color');
    });
  });
});

describe('the top-bar edge fades (designer, 2026-11-26)', () => {
  test('content scrolling under the top bar fades out below it', () => {
    const fade = lastRuleFor('.top-bar::after');
    expect(fade).toBeDefined();
    const decls = fade.decls.join('; ');
    expect(decls).toContain('position: absolute');
    expect(decls).toContain('top: 100%');
    // The fade must hang off the bar (sticky) — no scroll listener involved.
    expect(decls).toContain('left: 0');
    expect(decls).toContain('right: 0');
    expect(decls).toContain('pointer-events: none');
    expect(decls).toMatch(/background: linear-gradient\(to bottom, var\(--color-white\), transparent\)/);
  });

  test('the fade starts at the theme surface token, not literal white', () => {
    // A literal #fff would leave a light smear over the dark panel (#2a2a2a).
    const fade = lastRuleFor('.top-bar::after');
    expect(fade.decls.join(' ')).not.toMatch(/linear-gradient\([^)]*#fff/i);
    expect(fade.decls.join(' ')).toContain('var(--color-white)');
  });

  test('the fade does not intercept the UI below it', () => {
    const fade = lastRuleFor('.top-bar::after');
    expect(fade.decls).toContain('pointer-events: none');
  });
});

describe('locale tabs share the form measure (designer, 2026-11-26)', () => {
  test('.locale-tabs padding is 24px left/right, 16px vertical', () => {
    const rule = lastRuleFor('.locale-tabs');
    expect(rule).toBeDefined();
    expect(rule.decls).toContain('padding: var(--space-16px) var(--space-24px)');
  });
});

describe('the breadcrumb lives under the page title (designer, 2026-11-26)', () => {
  // Redundancy the designer named: the top bar said "Seiten" and the strip
  // below it said "Seiten / home". The strip is gone; the trail sits under the
  // title inside the top bar.
  test('the trail is inside the title block, after the title', () => {
    const titleBlock = index.match(/<div class="top-bar-title">[\s\S]*?<\/div>/);
    expect(titleBlock).not.toBeNull();
    expect(titleBlock[0]).toContain('<h2 id="page-title">');
    expect(titleBlock[0]).toContain('<nav class="breadcrumbs" id="breadcrumbs"');
    expect(titleBlock[0].indexOf('id="page-title"')).toBeLessThan(
      titleBlock[0].indexOf('id="breadcrumbs"')
    );
  });

  test('the standalone strip above the content area is gone', () => {
    // Exactly one breadcrumb element exists in the shell markup.
    expect((index.match(/id="breadcrumbs"/g) || []).length).toBe(1);
  });

  test('the trail keeps the hidden attribute so empty routes show nothing', () => {
    expect(index).toMatch(/<nav class="breadcrumbs" id="breadcrumbs"[^>]*hidden>/);
    // No display declaration may override [hidden] (UA display:none must win).
    const rule = lastRuleFor('.breadcrumbs');
    expect(rule.decls.join(' ')).not.toMatch(/(^|;)\s*display\s*:/);
  });

  test('the trail is a subtitle line, not a band', () => {
    const rule = lastRuleFor('.breadcrumbs');
    const decls = rule.decls.join(' ');
    expect(decls).not.toMatch(/padding/);
    expect(decls).not.toMatch(/background/);
    expect(decls).not.toMatch(/border/);
  });

  test('the title block stacks title over trail and may shrink', () => {
    const rule = lastRuleFor('.top-bar-title');
    expect(rule).toBeDefined();
    const decls = rule.decls.join('; ');
    expect(decls).toContain('display: flex');
    expect(decls).toContain('flex-direction: column');
    // min-width 0 lets the trail ellipsis instead of squeezing out the search.
    expect(decls).toContain('min-width: 0');
  });
});

describe('breadcrumb links stay inside the panel', () => {
  // GODFILE-22 stage 1 (issue #130) moved the Utilities region — panelHref
  // and setBreadcrumbs among it — to components/utilities.js; the needles
  // follow the code, the gate keeps its meaning.
  const utilities = fs.readFileSync(
    path.join(PANEL_DIR, 'js', 'components', 'utilities.js'),
    'utf8',
  );

  test('a root-absolute panel route is rewritten to the hash route', () => {
    // /gestalt-dev/panel/ + "/pages" would hit the site root (404).
    const fn = utilities.match(/function panelHref\(href\)\s*\{[\s\S]*?\n\t\}/);
    expect(fn).not.toBeNull();
    // A leading "/" is re-read as "#/…" so the panel's hash router picks it up.
    expect(fn[0]).toMatch(/startsWith\("\/"\)/);
    expect(fn[0]).toMatch(/`#\$\{raw\}`/);
    expect(utilities).toContain('link.href = panelHref(crumb.href);');
  });

  test('the trail is built with the DOM API, not an HTML string', () => {
    const fn = utilities.match(
      /window\.setBreadcrumbs = function setBreadcrumbs[\s\S]*?\n\t\};/,
    );
    expect(fn).not.toBeNull();
    expect(fn[0]).not.toContain('innerHTML');
    expect(fn[0]).toContain('document.createElement("a")');
    expect(fn[0]).toContain('textContent = crumb.label');
  });
});
