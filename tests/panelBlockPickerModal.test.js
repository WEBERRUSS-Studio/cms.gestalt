const fs = require('fs');
const path = require('path');

// The picker handler plus the helper functions it builds its DOM with.
// QUALITY-05 wave 3: the block editor subsystem moved to blockEditor.js —
// the net reads the module, not app.js (the row's DoD).
function blockPickerSource() {
  const source = fs.readFileSync(
    path.join(__dirname, '..', 'panel', 'js', 'blockEditor.js'),
    'utf8',
  );
  const start = source.indexOf('function _blockSvgIcon(');
  const end = source.indexOf('const addBlockAt =', start);
  if (start < 0 || end < 0) throw new Error('Block picker handlers not found');
  return source.slice(start, end);
}

describe('block picker modal accessibility', () => {
  const handlers = blockPickerSource();

  test('declares a modal dialog and an accessible close control', () => {
    expect(handlers).toContain('setAttribute("role", "dialog")');
    expect(handlers).toContain('setAttribute("aria-modal", "true")');
    expect(handlers).toContain(
      'setAttribute("aria-label", i18n.t("modal.close"))',
    );
  });

  test('lets the shared modal padding apply to the picker content', () => {
    // .modal-body carries the panel's one modal padding rule (24px, 16px on
    // small screens). Filter and grid rendered outside it sit flush against
    // the dialog edge — which is what this test pins.
    expect(handlers).toContain('className = "modal-body"');
    expect(handlers).toContain('append(filter, grid)');
    expect(handlers).toContain(
      'dialog.append(_blockPickerHeader(), _blockPickerBody(key, idx))',
    );
  });

  test('builds the dialog with DOM methods, not an HTML string', () => {
    // Translated copy and the editor key reach the dialog. textContent and
    // JSON.stringify keep them out of the HTML parser entirely.
    expect(handlers).not.toMatch(/\.innerHTML\s*=/);
    expect(handlers).toContain(
      'btn.dataset.params = JSON.stringify({ key, type: type.type, insertIndex })',
    );
  });

  test('renders its controls with lucide icons', () => {
    expect(handlers).toContain('_blockSvgIcon("x", 18)');
    expect(handlers).toContain('_blockSvgIcon(type.icon, 28)');
  });

  test('keeps keyboard focus in the modal and returns it to the opener', () => {
    expect(handlers).toContain('if (e.key !== "Tab") return;');
    expect(handlers).toContain(':not([hidden])');
    expect(handlers).toContain('e.shiftKey && document.activeElement === first');
    expect(handlers).toContain('!e.shiftKey && document.activeElement === last');
    expect(handlers).toContain('if (opener?.isConnected) opener.focus();');
  });
});
