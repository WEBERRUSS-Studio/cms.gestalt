const fs = require('fs');
const path = require('path');

const source = fs.readFileSync(
  path.join(__dirname, '..', 'panel', 'js', 'app.js'),
  'utf8',
);

function blockPickerSource() {
  const start = source.indexOf('window.showBlockPickerAt =');
  const end = source.indexOf('window.addBlockAt =', start);
  if (start < 0 || end < 0) throw new Error('Block picker handlers not found');
  return source.slice(start, end);
}

describe('block picker modal accessibility', () => {
  const handlers = blockPickerSource();

  test('declares a modal dialog and an accessible close control', () => {
    expect(handlers).toContain('role="dialog" aria-modal="true"');
    expect(handlers).toContain('aria-label="${escapeHtml(i18n.t("modal.close"))}"');
  });

  test('keeps keyboard focus in the modal and returns it to the opener', () => {
    expect(handlers).toContain('if (e.key !== "Tab") return;');
    expect(handlers).toContain(':not([hidden])');
    expect(handlers).toContain('e.shiftKey && document.activeElement === first');
    expect(handlers).toContain('!e.shiftKey && document.activeElement === last');
    expect(handlers).toContain('window._blockPickerOpener.focus()');
  });
});
