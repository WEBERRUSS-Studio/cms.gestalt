/**
 * App - Main application controller for the admin panel SPA.
 */

	(() => {
	// DOM references
	// GODFILE-22 stage 4 (issue #193): the wiring skeleton moved to
	// panel/js/wiring.js — contentArea + pageTitle resolved there against
	// the same static DOM query (the utilities.js precedent). app.js keeps
	// no DOM references of its own.

	// ── Safe HTML Injection ────────────────────────────────────

	/**
	 * Replace a container's children with sanitized HTML parsed via DOMParser.
	 * Strips script/iframe/object/embed/form and event-handler attributes.
	 * Uses appendChild (not innerHTML) to avoid static-analysis XSS flags.
	 */
	function safeRender(el, html) {
		const parser = new DOMParser();
		const doc = parser.parseFromString(html, "text/html");
		const frag = document.createDocumentFragment();
		const dangerous = new Set([
			"SCRIPT",
			"IFRAME",
			"OBJECT",
			"EMBED",
			"FORM",
			"LINK",
			"META",
		]);
		for (const node of doc.body.childNodes) {
			if (dangerous.has(node.nodeName)) continue;
			const imported = document.importNode(node, true);
			// Strip event-handler attributes recursively (only on Element nodes)
			if (imported.nodeType === Node.ELEMENT_NODE) {
				for (const child of imported.querySelectorAll("*")) {
					for (const attr of child.getAttributeNames()) {
						if (attr.startsWith("on")) child.removeAttribute(attr);
					}
				}
			}
			frag.appendChild(imported);
		}
		while (el.firstChild) el.removeChild(el.firstChild);
		el.appendChild(frag);
	}

	// GODFILE-22 stage 1 (issue #130): the host seam — components that
	// render call the one sanitizer; the bare safeRender name inside a
	// component resolves to this property at call time (the late-binding
	// idiom).
	window.safeRender = safeRender;

	/** Set text content with an optional CSS class on the container. */
	function safeText(el, text, className) {
		el.textContent = text;
		if (className) el.className = className;
	}
	// GODFILE-22 stage 4 (issue #193): the ctx factories carry safeText as a
	// bare entry — the wiring module resolves it through this publication
	// (pre-declared; the fileArea.js precedent).
	window.safeText = safeText;

	// ── Event Delegation System ──────────────────────────────
	// Replaces all inline onclick handlers with a single delegated listener.
	// HTML: <button data-action="showCollectionSettings" data-params='{"name":"news"}'>
	// JS:   app.dispatchAction('showCollectionSettings', {name: 'news'})

	// Action registry — only explicitly registered actions can be dispatched.
	// This prevents arbitrary global function invocation via data-action attributes.
	// Module-scoped so both dispatchAction() and the bulk-registration block below can share it.
	const actionRegistry = new Map();

	/**
	 * Register a handler for a data-action.
	 * @param {string} name - Action name
	 * @param {Function} handler - The handler function
	 */
	window.registerAction = (name, handler) => {
		if (typeof handler !== "function") {
			console.error(`[app] registerAction: "${name}" handler must be a function`);
			return;
		}
		actionRegistry.set(name, handler);
	};

	// GODFILE-22 stage 4 (issue #187): the delegation behavior moved to
	// components/eventDelegation.js — dispatchAction (manual: actions,
	// router.navigate, the registry lookup), the click delegation, the
	// form-event delegation, the Ctrl+K keyboard delegation. The module
	// reads the registry bare through the publication below at dispatch
	// time. The registry + registerAction above stay: they are the
	// load-time seam every component registers through (components load
	// after app.js).
	window.actionRegistry = actionRegistry;

	// GODFILE-22 stage 4 (issue #181): the Dirty State Tracking region moved to
	// components/dirtyState.js — the snapshot capture, the dirty check, the
	// clean marker, the save-in-progress toggle and the beforeunload / input /
	// change wiring. Zero ctx deps; the three surfaces (captureFormSnapshot,
	// markClean, setSaveInProgress) publish, read bare at call / init time.

	// GODFILE-22 stage 4 (issue #189): the four adjacent sections moved to
	// components/authScreens.js — the Login wiring (submit handler), the Logout
	// button, the Navigation active-state toggle, showApp + showLogin (the two
	// publications init() reads bare at call time). The six DOM references the
	// region read moved with it (the utilities.js precedent).

	// GODFILE-22 stage 1 (issue #130): Dashboard + Collection Card Helper live
	// in components/dashboardViews.js — the regions moved verbatim; the
	// loadDashboardPage action registers itself through the registry at load
	// time; the ctx factories read the renderers through the seam object.
	// ── Routes ───────────────────────────────────────────────

	// The /dashboard route and the "/" redirect moved verbatim to
	// panel/js/routes/dashboard.js (QUALITY-02 route wave, task #10). Their
	// dependency closure is injected via dashboardRouteCtx() (panel/js/
	// wiring.js); api stays
	// a bare window global; renderDashboard ships in
	// components/dashboardViews.js (GODFILE-22 stage 1) and arrives injected.


	// The /blueprints, /users and /api-tokens views moved verbatim to
	// panel/js/routes/admin.js (QUALITY-02 route wave, task #10). Their closure
	// is injected via adminRouteCtx() (panel/js/wiring.js);
	// renderCollectionCard ships in
	// components/dashboardViews.js (GODFILE-22 stage 1) and arrives injected.


	// The pages editor routes moved verbatim to panel/js/routes/pages.js
	// (QUALITY-02 route wave, task #9): /pages/create, /pages/translations and
	// /pages/:slug, in that order (static before dynamic — the router matches
	// first-registration-wins). Their dependency closure is injected via
	// pagesRouteCtx() (panel/js/wiring.js); initRoutes() awaits the
	// module's import().
	// renderPageEditor moved to panel/js/pageEditor.js (GODFILE-22 stage 1,
	// issue #154) and arrives as the init-assigned alias;
	// renderPageTranslationOverview moved to
	// components/translationOverviews.js (GODFILE-22 stage 1, issue #130)
	// and publishes itself — the factory's bare name resolves through the
	// global at init time; api stays a bare window global.

	// GODFILE-22 stage 4 (issue #193): the wiring skeleton moved to
	// panel/js/wiring.js — the fourteen ctx factories, the block-editor +
	// page-editor aliases, the shortcutsCleanup publication. The interleaved
	// tombstones ride with the factories (the sections they name stay the
	// record of where the code went).

	// ── Page Editor ──────────────────────────────────────────

	// GODFILE-22 stage 1 (issue #154): the page editor subsystem lives in
	// panel/js/pageEditor.js (the render zone + live preview + autosave) and
	// panel/js/pageLocale.js (the locale workflow) — the region moved verbatim;
	// the seven block-core aliases and generateFieldsHtml + contentArea arrive
	// via ctx, and the three names app.js still calls return from init as
	// init-assigned aliases.

	// ── Page Actions ─────────────────────────────────────────
	// GODFILE-22 stage 4 (issue #183): the region moved to
	// components/pageActions.js — the create-page modal (with the auto-slug
	// wiring), the generic modal closer, create + delete page, the page save
	// (both branches). The four registry registrations ride; contentArea
	// resolves at load time; generateSlug + closeModal publish (the bare
	// ctx entries resolve through them at ctx-construction / init time). The
	// three reassigned block-editor aliases + the shortcuts cleanup are
	// window publications synced at their assignment sites.


	// GODFILE-22 stage 3 (issue #164): the FileArea mass moved to
	// panel/js/components/fileArea.js (File Actions, Folder Navigation, DnD,
	// File Rename, Folder Operations) and panel/js/components/bulkOperations.js
	// (Bulk File + Bulk Entry Operations) — both regions verbatim; the 16
	// registry registrations ride with them (components load after app.js).

	// GODFILE-22 stage 3 (issue #162): the Collection Create Wizard lives in
	// panel/js/components/collectionWizard.js — the region moved verbatim (385
	// lines; the six registry registrations ride with it — components load
	// after app.js, so registerAction resolves at module load time; the
	// wizardColNameChanged registration moved from the tail cluster with the
	// wizard, body verbatim).

	// GODFILE-22 stage 1 (issue #130): the ad-hoc modal focus trio, User
	// Actions and API Token Actions live in components/userTokenActions.js
	// — the regions moved verbatim; the 15 actions register themselves
	// through the registry at load time; window.renderTokenTable is
	// assigned there unchanged.

	// ── Markdown Toolbar ─────────────────────────────────────

	// There is no window.insertMarkdown here any more. It belonged to the
	// pre-block page editor and was the last raw-HTML sink in the panel: it wrote
	// the vendor parser's output straight into a pane's innerHTML. Measured on
	// origin/main before removing it: nothing called it, and the two elements it
	// looked for existed nowhere in the panel outside that function — so the sink
	// was unreachable. Deleted rather than sanitized, because a sanitized copy is
	// still a second markdown renderer with no caller, waiting for someone to wire
	// it up without knowing what it used to do (security audit 2026-11-28,
	// finding 7).
	//
	// One render path remains: the toolbar helper is insertMarkdownBlock(), which
	// edits the textarea and dispatches `input`; the render is blocksToHtml()
	// through safeMarkdown(), same escaping subset as the site's Str::markdown().

	// GODFILE-22 stage 3 (issue #160): the blueprint form generation lives in
	// panel/js/blueprintForm.js — the region moved verbatim (the five functions
	// + the four window publications; the publications' ratchet rows are
	// name-keyed and survive). The one app.js-top-level dependency,
	// fieldOptionRows, rides a ctx setter — initRoutes() calls
	// initBlueprintForm({ fieldOptionRows }).

	// The six collection routes moved verbatim to
	// panel/js/routes/collections.js (QUALITY-02 route wave, task #7):
	// /collections, /collections/:name, /collections/:name/entries/new,
	// /collections/:name/entries/:entryId, /collections/:name/blueprint and
	// /collections/:name/translations. Their dependency closure is injected
	// via collectionsRouteCtx() (panel/js/wiring.js); initRoutes()
	// awaits the module's
	// import(). The _slugManuallyEdited flag moved with the two entry
	// handlers (nothing outside them reads or writes it). The renderers below
	// stay in app.js — shared with window actions — and arrive injected.

	// GODFILE-22 stage 1 (issue #130): the Translation Overviews live in
	// components/translationOverviews.js — the region moved verbatim; the
	// filterTranslationMatrix action registers through the registry at load
	// time; the two renderers publish themselves for the ctx factories, which
	// resolve them at init time.
	// ── Bulk Create + Translation Creation ────────────────────
	// GODFILE-22 stage 4 (issue #185): the seven adjacent sections moved to
	// components/translationCreation.js — the bulk-create dropdown, the
	// quick-create buttons + toggle, the bulk-create action, the three single
	// translation flows. The two window assignments + five registrations ride;
	// translationOverviews resolves the two renderer names bare at render time.


	// GODFILE-22 stage 3 (issue #177): the field-type catalogue moved to
	// components/blueprintFieldRendering.js. GODFILE-22 stage 4 (issue #191):
	// the state object + the editor renderer moved to
	// components/blueprintEditor.js — the state is still reassigned per
	// render, the module keeps window.blueprintState current.

	// GODFILE-22 stage 4 (issue #191): the Blueprint Editor state cluster
	// moved to components/blueprintEditor.js — the state object, its initial
	// publication and renderBlueprintEditor (the reassignment + the presets
	// sync + the window publication keep each other current inside the
	// module). The collections route ctx + initRoutes resolve the names bare
	// through the module's publications at call time.

	// GODFILE-22 stage 3 (issue #177): the rest of the Blueprint Editor
	// Functions region moved to three modules — the rendering surface (the
	// sidebar list, the config panel, the empty state, the Escape wiring) to
	// components/blueprintFieldRendering.js, the field operations (select,
	// type selector, CRUD, drag and drop) to components/blueprintFieldCrud.js,
	// the option rows + save + preview to components/blueprintSavePreview.js.
	// The seven registry registrations ride with the modules; the state object
	// and the cross-module references resolve through their window
	// publications at call time; the two app.js-local references (the action
	// registry, the modal closer) ride the modules' inits (initRoutes —
	// panel/js/wiring.js).


	// GODFILE-22 stage 3 (issue #173): the Entry Actions + Client-Side
	// Validation region moved to panel/js/components/entryActions.js — the
	// validation pass, the field-error display, saveEntry, deleteEntry and
	// duplicateEntry; the two registry registrations ride with it.
	// The six references reach the module through initEntryActions
	// (initRoutes — panel/js/wiring.js; the host-seam idiom).


	// GODFILE-22 stage 3 (issue #171): the Revision History region moved to
	// panel/js/components/revisionHistory.js — the entry/page revision modals,
	// the restore actions and the file picker; the eight registry
	// registrations ride with it (components load after app.js). The six
	// block-editor aliases reach the module through initRevisionHistory
	// below (the cut-1 host-seam idiom).


	// GODFILE-22 stage 1 (issue #130): the Page Blueprint Editor lives in
	// components/pageBlueprintEditor.js — the region moved verbatim; the 6
	// actions register themselves through the registry at load time; the
	// filterFilePicker window assignment moves unchanged.
	// GODFILE-22 stage 1 (issue #130): the Structure Field Helpers live in
	// components/structureFieldHelpers.js — the region moved verbatim; the
	// 4 actions register themselves through the registry at load time; the
	// one inbound call (generateFieldHtml's block markup) resolves the
	// component's window.renderStructureBlock at render time.
	// GODFILE-22 stage 1 (issue #130): the Utilities region lives in
	// components/utilities.js — the region moved verbatim (escapeHtml, the
	// file-type helpers, setActiveNav, setBreadcrumbs, the toast and loading
	// systems, copyUrl); every window publication it owned moves with it, and
	// the region's only app.js closure reference (navLinks) is resolved by
	// the component against the same static DOM query.

	// GODFILE-22 stage 1 (issue #130): Collection Actions lives in
	// components/collectionActions.js — the region moved verbatim; the
	// 4 actions register themselves through the registry at load time.

	// GODFILE-22 stage 3 (issue #169): the Image Lightbox region moved to
	// panel/js/components/imageLightbox.js — the viewer, the focus trap and
	// the focus return; the three registry registrations ride with it
	// (components load after app.js).


	// GODFILE-22 stage 1 (issue #130): Collection Duplication lives in
	// components/collectionDuplication.js — the region moved verbatim; the
	// action registers itself through the registry at load time.

	// GODFILE-22 stage 3 (issue #175): the Blueprint Presets region moved to
	// panel/js/components/blueprintPresets.js — the preset catalogue, the
	// picker modal and the field-merge loader; the two registry
	// registrations ride with it (components load after app.js). The six
	// references reach the module through initBlueprintPresets (initRoutes —
	// panel/js/wiring.js); the
	// reassignment site in renderBlueprintEditor syncs the state object.


	// GODFILE-22 stage 1 (issue #130): Entry Sort lives in
	// components/entrySort.js — the region moved verbatim; window.sortEntries
	// is assigned there at load time, the consumer below is unchanged.

	// GODFILE-22 stage 2 (issue #158): the keyboard shortcuts subsystem lives
	// in panel/js/keyboardShortcuts.js — the region moved verbatim (three
	// named mechanical adaptations: the shortcutsCleanup writes go through the
	// ctx setter; the Ctrl+S branch takes the union semantics that dedupe the
	// load-time section — the cut-12 finding). The dispatcher registers in
	// initRoutes(); openShortcutsModal publishes with the region (the ratchet
	// row survives).
	// GODFILE-22 stage 4 (issue #193): init() moved to panel/js/wiring.js —
	// the boot sequence (locales, translations, the screen switch, the
	// PanelChrome seam, the drop guards, the initial route) rides verbatim.

	// GODFILE-22 stage 1 (issue #130): the Extension + Update Action
	// Functions live in components/extensionUpdateActions.js — the two
	// clusters moved verbatim; the 5 actions register themselves through
	// the registry at load time; the two window globals move unchanged.

	// =====================
	// Extensions Page
	// =====================
	// The /extensions route moved verbatim to panel/js/routes/extensions.js
	// (QUALITY-02 route wave, task #10). Its closure is injected via
	// extensionsRouteCtx() (panel/js/wiring.js); bindExtensionCardToggles and
	// extensionDescriptionParts moved to components/extensionCards.js
	// (GODFILE-17 PR C, issue #109) — they arrive through the seam.


	// The /updates route and its loadUpdateChannelInfo helper moved verbatim
	// to panel/js/routes/updates.js (QUALITY-02 route wave, task #10). The
	// closure is injected via updatesRouteCtx() (panel/js/wiring.js).


	// GODFILE-22 stage 1 (issue #130): the Password Change page lives in
	// components/passwordChange.js — the region moved verbatim; the two
	// window globals it owned move with it; the /change-password route maps
	// window.renderChangePasswordPage at registration time, after the
	// components glob has run.
	// GODFILE-22 stage 4 (issue #193): initRoutes moved to
	// panel/js/wiring.js — the alias assignments + the window syncs + the
	// module inits + the ten route registrations + the password-change
	// redirect ride verbatim.


	// Adapters for data-action-change / data-action-input (see the form-event
	// delegation near the top): the control element arrives as the trailing
	// argument; these unwrap .checked/.value for the underlying handlers.
	registerAction("updateImageFieldPreview", (fieldName, el) => {
		const preview = document.getElementById(`field-${fieldName}-preview`);
		if (!preview) return;
		const img = preview.querySelector("img");
		const src = imagePreviewSrc(el.value.trim());
		if (src) {
			img.src = src;
			preview.classList.remove("is-hidden");
		} else {
			img.removeAttribute("src");
			preview.classList.add("is-hidden");
		}
		renderImageFieldFocus(preview, parseImageFieldValue(el.value).focus);
	});

	// EDT-03 (Decision 0077): the whole crop UI of phase 1 is one click on
	// the preview. The click point becomes the focus of the value — the
	// path stays, the focus rides the additive JSON shape
	// {"path": …, "focus": [x, y]} with 0..1 coordinates. The input event
	// below re-enters the normal dirty-tracking and preview plumbing.
	registerAction("setImageFieldFocus", (fieldName, preview, event) => {
		const input = document.getElementById(`field-${fieldName}`);
		if (!input || !preview || !event) return;
		const img = preview.querySelector("img");
		const parsed = parseImageFieldValue(input.value);
		if (!img || !parsed.path) return;
		const rect = img.getBoundingClientRect();
		if (rect.width === 0 || rect.height === 0) return;
		const round2 = (n) => Math.round(Math.min(1, Math.max(0, n)) * 100) / 100;
		const x = round2((event.clientX - rect.left) / rect.width);
		const y = round2((event.clientY - rect.top) / rect.height);
		input.value = JSON.stringify({ path: parsed.path, focus: [x, y] });
		input.dispatchEvent(new Event("input", { bubbles: true }));
		renderImageFieldFocus(preview, { x, y });
	});

	function renderImageFieldFocus(preview, focus) {
		const marker = preview.querySelector(".focus-marker");
		if (!marker) return;
		if (!focus) {
			marker.classList.add("is-hidden");
			return;
		}
		marker.style.left = `${focus.x * 100}%`;
		marker.style.top = `${focus.y * 100}%`;
		marker.classList.remove("is-hidden");
	}

	// Hide preview thumbnails whose image fails to load (error events don't
	// bubble, so this needs the capture phase — inline onerror is CSP-blocked).
	document.addEventListener(
		"error",
		(e) => {
			const img = e.target;
			if (img.tagName === "IMG" && img.closest(".image-field-preview")) {
				img.closest(".image-field-preview").classList.add("is-hidden");
			}
			if (img.tagName === "IMG" && img.classList.contains("entry-thumb")) {
				img.classList.add("is-hidden");
			}
		},
		true,
	);

	registerAction("fileCheckboxChanged", (filename, el) =>
		toggleFileSelection(filename, el.checked),
	);
	registerAction("entryCheckboxChanged", (entryId, el) =>
		toggleEntrySelection(entryId, el.checked),
	);
	registerAction("selectAllEntriesChanged", (el) =>
		toggleSelectAllEntries(el.checked),
	);
	registerAction("entrySortChanged", (collectionName, el) =>
		sortEntries(collectionName, el.value),
	);
	registerAction("filePickerSearchChanged", (el) => filterFilePicker(el.value));
	registerAction("openFilePickerDir", (dir) => openFilePickerDir(dir));
	// GODFILE-22 stage 4 (issue #193): the boot guard moved to
	// panel/js/wiring.js — the readyState check + the DOMContentLoaded branch
	// ride verbatim with init()/initRoutes(); the tail registrations above
	// stay (delegation adapters, not wiring).
})();
