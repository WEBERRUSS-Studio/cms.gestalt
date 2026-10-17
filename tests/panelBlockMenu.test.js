const fs = require('fs');
const path = require('path');

const source = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'js', 'app.js'),
  'utf8',
);
const styles = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'css', 'admin.css'),
  'utf8',
);

function blockMenuHandler(state) {
  const start = source.indexOf('window.showBlockMenu =');
  const open = source.indexOf('{', start);
  let depth = 0;
  for (let end = open; end < source.length; end++) {
    if (source[end] === '{') depth++;
    if (source[end] === '}' && --depth === 0) {
      return new Function(
        'window', 'document', '_blockEditors', 'escapeHtml', 'icon', 'i18n',
        `return (${source.slice(start, end + 1)})`,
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

  test('floating actions keep an 8px inset and 4px gap', () => {
    const rule = styles.match(/\.block-inline-actions\s*\{([^}]*)\}/)?.[1];
    expect(rule).toMatch(/top:\s*var\(--space-8px\)/);
    expect(rule).toMatch(/right:\s*var\(--space-8px\)/);
    expect(rule).toMatch(/gap:\s*var\(--space-4px\)/);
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
