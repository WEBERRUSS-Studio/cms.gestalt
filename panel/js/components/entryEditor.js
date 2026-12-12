/**
 * Entry Editor Component — façade
 * Handles entry form rendering, source reference panel, locale tabs,
 * and translation workflow for the admin panel.
 *
 * This component is loaded after store.js and router.js.
 * It exposes functions to the global scope for use in event handlers.
 *
 * GODFILE-14 (issue #101): this file is the façade. The 960-line
 * EntryEditorModule IIFE split by the form sections its own banners declared:
 * the clusters live in entryFields.js, entryRender.js, entryLocale.js,
 * entrySourcePanel.js and entryDelegation.js (each an IIFE exposing a window
 * namespace — the formSections.js shape). What stays is the load contract, the
 * DOMContentLoaded bootstrap and window.TranslationUX — as a getter façade, so
 * the 17-key surface is load-order independent: consumers read the properties
 * at call time, by which every module is loaded.
 *
 * Load order, no build step: panel/index.php's components glob loads every
 * file in js/components/ as a classic <script> after app.js. The modules
 * register their own actions at parse time (window.registerAction exists —
 * app.js loads first); every cross-module name resolves at call time.
 */

// Initialize event delegation when DOM is ready (moved from the module: both
// branches resolve through the namespace — the loading branch at
// DOMContentLoaded, when every module is loaded; the defensive else branch
// after entryDelegation.js itself, which sorts before this file).
if (document.readyState === "loading") {
	document.addEventListener("DOMContentLoaded", () => {
		window.EntryDelegation.initEventDelegation();
	});
} else {
	window.EntryDelegation.initEventDelegation();
}

// Actions are registered by their own modules (GODFILE-14): prefixed "tx" to
// avoid colliding with same-named actions in app.js, e.g. its switchEntryLocale,
// which navigates the whole page rather than switching locale in place.
// openRevisionHistory is NOT registered here: its definition site registers
// it (components/revisionHistory.js as of GODFILE-22 stage 3, issue #171;
// QUALITY-05 wave 2 moved the name off the global
// namespace — this file's old `window.registerAction("openRevisionHistory",
// window.openRevisionHistory)` read the window property back; the comment
// that motivated it ("not in app.js's whitelist") was stale — the name is
// in the list and the registry is populated either way).

// The public surface — verbatim keys, getter façade over the module namespaces.
window.TranslationUX = {
	get renderEntryForm() { return window.EntryRender.renderEntryForm; },
	get renderEntryLocaleTabs() { return window.EntryLocale.renderEntryLocaleTabs; },
	// Shared with the page editor so pages get the same translation UX
	get generateFieldsHtmlWithSource() { return window.EntryFields.generateFieldsHtmlWithSource; },
	get calculateTranslationProgress() { return window.EntryFields.calculateTranslationProgress; },
	get getProgressLevelClass() { return window.EntryFields.getProgressLevelClass; },
	get toggleSourcePanel() { return window.EntrySourcePanel.toggleSourcePanel; },
	get toggleReferencePanel() { return window.EntrySourcePanel.toggleReferencePanel; },
	get toggleSplitView() { return window.EntryDelegation.toggleSplitView; },
	get copyFieldSource() { return window.EntrySourcePanel.copyFieldSource; },
	get copyAllFromSource() { return window.EntrySourcePanel.copyAllFromSource; },
	get updateTranslationProgress() { return window.EntrySourcePanel.updateTranslationProgress; },
	get switchEntryLocale() { return window.EntryLocale.switchEntryLocale; },
	get switchEntryLocaleWithCreate() { return window.EntryLocale.switchEntryLocaleWithCreate; },
	get backToPreviousLocale() { return window.EntryLocale.backToPreviousLocale; },
	get copyFromDefaultLocale() { return window.EntryLocale.copyFromDefaultLocale; },
	get deleteTranslation() { return window.EntryLocale.deleteTranslation; },
	get renderMissingFieldsIndicator() { return window.EntryRender.renderMissingFieldsIndicator; },
};
