/**
 * GODFILE-22 stage 4 — the wiring skeleton (issue #193).
 *
 * The orchestrator moved out of app.js: the fourteen ctx factories, the
 * block-editor + page-editor aliases, init() and initRoutes() and the boot
 * guard — the four spans verbatim (A: 139-461, B: 638-679, C: 706-849,
 * D: 899-910). The region bodies are byte-identical; the dynamic import
 * paths stay verbatim because this is a classic script in panel/js/ (the
 * $panelScripts entry after 'app').
 *
 * The two DOM references the factories read (contentArea, pageTitle)
 * resolve here at load time — the utilities.js precedent. safeText resolves
 * through app.js's publication (pre-declared in issue #193); safeRender,
 * the eleven module publications, store, i18n, router and the rest resolve
 * bare at call time — initRoutes runs at DOMContentLoaded, after app.js and
 * every component have loaded.
 *
 * The boot guard rides verbatim: at script-parse time the readyState is
 * "loading" (the scripts run at the end of the body), so the
 * DOMContentLoaded branch runs — the same lifecycle point app.js's guard
 * used. The tail registrations (the data-action adapters + the error
 * capture) stay in app.js — they are delegation adapters, not wiring.
 */
(() => {

	// The two DOM references the ctx factories read — resolved against the
	// same static DOM query (the utilities.js precedent; the fixtures are
	// static markup in panel/index.php).
	const contentArea = document.getElementById("content-area");
	const pageTitle = document.getElementById("page-title");

	// ── Extracted route modules (QUALITY-02) ─────────────────────────
	// The /files route moved verbatim to panel/js/routes/files.js; its
	// dependency closure is injected here, where the registration used to
	// live. The lightbox image list goes through a setter because the
	// lightbox subsystem keeps that state in its own module
	// (components/imageLightbox.js, GODFILE-22 stage 3 issue #169) — the
	// entry below late-binds to the module's publication. initRoutes()
	// awaits the module's import() before init() resolves the first route —
	// CSP script-src 'self' covers the same-origin fetch, no build step.

	const filesRouteCtx = () => ({
		store,
		i18n,
		icon,
		escapeHtml,
		safeRender,
		pageTitle,
		contentArea,
		setActiveNav,
		// late-bound like the bare call the handler used to make
		setBreadcrumbs: (crumbs) => window.setBreadcrumbs(crumbs),
		getFileTypeCategory,
		// GODFILE-22 stage 2 (issue #156): fileDisplaySrc moved to
		// components/utilities.js — the bare entry resolves through the
		// publication at ctx-construction time (the escapeHtml precedent).
		fileDisplaySrc,
		getFileIcon,
		fileTypeLabel,
		// GODFILE-22 stage 3 (issue #167): applyFileFilters and
		// decorateFileUsage moved to components/fileUsage.js with the File
		// usage section — the bare entries resolve through the module's
		// window publications at ctx-construction time (the fileDisplaySrc
		// precedent above).
		applyFileFilters,
		// GODFILE-22 stage 3 (issue #164): initFileDragAndDrop moved to
		// components/fileArea.js with the FileArea core — the bare entry
		// resolves through the module's window publication at
		// ctx-construction time (the fileDisplaySrc precedent above).
		initFileDragAndDrop,
		decorateFileUsage,
		// GODFILE-22 stage 3 (issue #169): the lightbox state moved to
		// components/imageLightbox.js — the setter late-binds to the
		// module's publication instead of closing over the region's let.
		setLightboxImages: (images) => window.setLightboxImages(images),
	});

	const siteRouteCtx = () => ({
		store,
		i18n,
		escapeHtml,
		pageTitle,
		contentArea,
		setActiveNav,
		// late-bound like the bare call the handler used to make
		setBreadcrumbs: (crumbs) => window.setBreadcrumbs(crumbs),
		// GODFILE-17 PR C (issue #109): the seam read resolves at call time.
		bindExtensionCardToggles: ExtensionCards.bindExtensionCardToggles,
		// GODFILE-17 PR B (issue #107): the renderers live in
		// components/settings.js — the seam read resolves at call time.
		renderGeneralSettingsTab: SettingsTabs.renderGeneralSettingsTab,
		renderLanguagesSettingsTab: SettingsTabs.renderLanguagesSettingsTab,
		renderSystemSettingsTab: SettingsTabs.renderSystemSettingsTab,
	});

	const trashRouteCtx = () => ({
		store,
		i18n,
		icon,
		escapeHtml,
		safeText,
		safeRender,
		pageTitle,
		contentArea,
		setActiveNav,
		// late-bound like the bare call the handler used to make
		setBreadcrumbs: (crumbs) => window.setBreadcrumbs(crumbs),
	});

	// ── Block editor module (QUALITY-05 wave 3) ─────────────────────────
	// The subsystem moved to panel/js/blockEditor.js. The state map and the
	// core helpers are shared with the zones that stayed (page editor, live
	// preview, autosave, validation, revision history) — these aliases are
	// assigned at init from the module's return; the call sites below keep
	// their bare names (same object reference, same semantics).
	let _blockEditors;
	let _makeBlockState;
	let _renderBlockList;
	let _collectFromDom;
	let _syncBlocks;
	let initAllEntryBlockFields;
	let genBlockId;
	let safeMarkdown;
	let blocksToMarkdown;
	let blocksToHtml;
	// GODFILE-22 stage 1 (issue #154): the page editor subsystem — the same
	// alias pattern; assigned at init from the modules' returns (initRoutes).
	let _renderPageEditor;
	let _schedulePreviewUpdate;
	let _scheduleAutosave;
	// GODFILE-22 stage 2 (issue #158): the keyboard shortcuts subsystem —
	// the shortcuts modal's active cleanup. GODFILE-22 stage 4 (issue #183):
	// the host let became the window publication — the ctx setter writes it,
	// the Page Actions module (closeModal — the only reader) reads it bare
	// through the publication at call time.
	window.shortcutsCleanup = null;

	const blockEditorCtx = () => ({
		store,
		i18n,
		// Issue #395: a bare shorthand reads the global at CONSTRUCTION time —
		// initRoutes() builds this ctx on its first line, and when a component
		// script's fetch failed under a starved host (measured: 34 of 47 panel
		// component scripts status -1 on one document), window.escapeHtml was
		// not yet published and the boot guard died with a cryptic ReferenceError
		// before init() ever ran. The two schedulers below already resolve at call
		// time for the same reason; escapeHtml joins them.
		escapeHtml: (...args) => window.escapeHtml(...args),
		// Same construction-time fragility, same call-time resolution: both are
		// published by component scripts (dialogs.js, icons.js is a panel
		// script but the guard must not depend on load order surviving a starved
		// host).
		showConfirm: (...args) => window.showConfirm(...args),
		icon: (...args) => window.icon(...args),
		// GODFILE-22 stage 1 (issue #154): the schedulers moved to
		// pageEditor.js. This ctx object is constructed before that module's
		// init assigns the aliases — the wrappers resolve them at call time
		// (blockEditor.js captures them into module lets at init and calls
		// at run time, always after init).
		scheduleAutosave: (...args) => _scheduleAutosave(...args),
		schedulePreviewUpdate: (...args) => _schedulePreviewUpdate(...args),
		// GODFILE-22 stage 3 (issue #171): openFilePickerModal moved to
		// components/revisionHistory.js — the bare entry resolves through
		// the module's window publication at ctx-construction time (the
		// fileDisplaySrc precedent).
		openFilePickerModal,
	});

	// GODFILE-22 stage 1 (issue #154): the page editor subsystem's ctx —
	// called in initRoutes() after the block editor aliases are assigned, so
	// the block-core references below read the assigned aliases (same object
	// references, same semantics as the aliases themselves).
	const pageEditorCtx = () => ({
		_blockEditors,
		_makeBlockState,
		_renderBlockList,
		_collectFromDom,
		blocksToHtml,
		genBlockId,
		initAllEntryBlockFields,
		// stays in app.js
		generateFieldsHtml,
		contentArea,
		store,
		i18n,
		icon,
		escapeHtml,
		showConfirm,
	});

	const pageLocaleCtx = () => ({
		store,
		i18n,
		showConfirm,
		router,
	});

	// GODFILE-22 stage 2 (issue #158): the keyboard shortcuts subsystem's
	// ctx — the entangled host functions (the lightbox viewer; the bulk bar
	// is a window global) + the contentArea the modal inserts into; the
	// cleanup setter writes the window publication (GODFILE-22 stage 4,
	// issue #183: the Page Actions module's closeModal — the only reader —
	// reads it bare at call time).
	const keyboardShortcutsCtx = () => ({
		// GODFILE-22 stage 3 (issue #169): navigateLightbox and
		// closeLightbox moved to components/imageLightbox.js — the bare
		// entries resolve through the module's window publications at
		// ctx-construction time (initRoutes runs after the components load).
		navigateLightbox,
		closeLightbox,
		contentArea,
		setShortcutsCleanup: (fn) => {
			window.shortcutsCleanup = fn;
		},
	});

	const collectionsRouteCtx = () => ({
		store,
		i18n,
		icon,
		escapeHtml,
		safeRender,
		pageTitle,
		contentArea,
		setActiveNav,
		// late-bound like the bare call the handler used to make
		setBreadcrumbs: (crumbs) => window.setBreadcrumbs(crumbs),
		// GODFILE-22 stage 1 (issue #130): the card renderer moved to
		// components/dashboardViews.js — the seam read resolves at
		// ctx-construction time (initRoutes runs after the components load).
		renderCollectionCard: DashboardViews.renderCollectionCard,
		// app.js module-scope functions the handlers call — injected, not moved:
		// they are shared with the rest of app.js (window actions, other routes)
		// GODFILE-22 stage 2 (issue #156): imagePreviewSrc is the exception —
		// it moved to components/utilities.js; the bare entry resolves
		// through the publication at ctx-construction time.
		// GODFILE-22 stage 3 (issue #164): updateBulkActionBar is the second —
		// it moved to components/bulkOperations.js with the FileArea mass; the
		// bare entry resolves through the publication the same way.
		// GODFILE-22 stage 4 (issue #183): generateSlug is the third — it
		// moved to components/pageActions.js with the Page Actions region;
		// the bare entry resolves through the publication the same way.
		imagePreviewSrc,
		updateBulkActionBar,
		initAllEntryBlockFields,
		generateSlug,
		captureFormSnapshot,
		showLoading,
		hideLoading,
		renderBlueprintEditor,
		renderCollectionTranslationOverview,
	});

	const globalsRouteCtx = () => ({
		store,
		i18n,
		escapeHtml,
		pageTitle,
		contentArea,
		setActiveNav,
		setBreadcrumbs,
		// GODFILE-22 stage 4 (issue #179): the two loaders moved to
		// components/globalsArea.js with the Globals area — the bare entries
		// resolve through the module's window publications at
		// ctx-construction time (initRoutes runs after the components load).
		loadGlobalsCard,
		loadGlobalComponents,
	});

	const pagesRouteCtx = () => ({
		store,
		i18n,
		escapeHtml,
		icon,
		safeText,
		safeRender,
		pageTitle,
		contentArea,
		setActiveNav,
		setBreadcrumbs,
		// GODFILE-22 stage 1 (issue #154): renderPageEditor moved to
		// panel/js/pageEditor.js and arrives as the init-assigned alias;
		// renderPageTranslationOverview has callers outside the pages routes
		renderPageEditor: _renderPageEditor,
		renderPageTranslationOverview,
	});

	const dashboardRouteCtx = () => ({
		setBreadcrumbs,
		setActiveNav,
		showLoading,
		hideLoading,
		// GODFILE-22 stage 1 (issue #130): both moved to
		// components/dashboardViews.js together with the refresh path
		// (loadDashboardPage) that calls them — the seam reads resolve at
		// ctx-construction time.
		DASHBOARD_ACTIVITY_LIMIT: DashboardViews.DASHBOARD_ACTIVITY_LIMIT,
		renderDashboard: DashboardViews.renderDashboard,
	});

	const adminRouteCtx = () => ({
		store,
		i18n,
		escapeHtml,
		icon,
		safeText,
		safeRender,
		pageTitle,
		contentArea,
		setActiveNav,
		setBreadcrumbs,
		showLoading,
		hideLoading,
		// GODFILE-22 stage 1 (issue #130): the card renderer moved to
		// components/dashboardViews.js — the seam read resolves at
		// ctx-construction time.
		renderCollectionCard: DashboardViews.renderCollectionCard,
	});

	const extensionsRouteCtx = () => ({
		i18n,
		escapeHtml,
		icon,
		safeRender,
		pageTitle,
		contentArea,
		setActiveNav,
		setBreadcrumbs,
		showLoading,
		hideLoading,
		// GODFILE-17 PR C (issue #109): the card wiring lives in
		// components/extensionCards.js — the seam reads resolve at call time.
		bindExtensionCardToggles: ExtensionCards.bindExtensionCardToggles,
		extensionDescriptionParts: ExtensionCards.extensionDescriptionParts,
	});

	const updatesRouteCtx = () => ({
		store,
		i18n,
		pageTitle,
		contentArea,
		setActiveNav,
		setBreadcrumbs,
	});
	// GODFILE-22 stage 3 (issue #167): the File usage section moved to
	// panel/js/components/fileUsage.js — badges, the orphan filter, "used by",
	// the cached usage index and the four registry registrations (showFileUsage,
	// restoreTrashItem, deleteTrashItem, emptyTrashAll) ride with it.


	// The /site route moved verbatim to panel/js/routes/site.js (QUALITY-02
	// route wave); its dependency closure is injected via siteRouteCtx() above,
	// and initRoutes() awaits the module's import() like /files. The three tab
	// renderers moved to components/settings.js (GODFILE-17 PR B, issue #107) —
	// siteRouteCtx() and switchSettingsTab reach them through the seam.

	// GODFILE-22 stage 4 (issue #179): the Globals area moved to
	// components/globalsArea.js — the singleton data cards, the components
	// overview, the validation schema, the field-error marking and the form-data
	// collection, plus the settings-tab switcher the region carried. The three
	// registry registrations ride; loadGlobalsCard + loadGlobalComponents publish
	// (the /globals route ctx reads them bare at call time). The two pure payload
	// helpers the region carried (nestStructureInput, assembleFormDataPayload)
	// moved to components/formDataPayload.js — their own home; savePage and
	// initEntryActions read assembleFormDataPayload bare through its publication.

	// GODFILE-17 PR D (issue #111): the panel chrome (global search, locale
	// switcher, mobile sidebar, update notification) lives in
	// components/panelChrome.js — init() reads the seam below.

	async function init() {
		// Auth state is injected by panel/index.php before this script loads
		const isLoggedIn = window.cms_is_logged_in === true;
		const username = window.cms_username || "";

		try {
			if (isLoggedIn && username) {
				// Load locales and translations (requires authentication)
				await store.loadLocales();
				if (window.api?.sessionExpired) {
					showLogin();
					return;
				}
				await store.loadTranslations(store.get("uiLocale"));
				if (window.api?.sessionExpired) {
					showLogin();
					return;
				}
				showApp(username);
				PanelChrome.initGlobalSearch();
				PanelChrome.initLocaleSwitcher();
				PanelChrome.checkForUpdateNotification();
				// Window-level drop guard: dropping a file OUTSIDE the Files
				// dropzone must never make the browser navigate away from the
				// panel (the default drop action opens the file, replacing the
				// whole SPA). The dropzone's own handlers stopPropagation().
				window.addEventListener("dragover", (e) => e.preventDefault());
				window.addEventListener("drop", (e) => e.preventDefault());
				// Handle initial route AFTER translations load so i18n.t() works
				router.handleRoute();
			} else {
				// PANELUI-12 (issue #512): the pre-auth catalog subset
				// bootstraps inline (panel/index.php) — the auth-gated ui.php
				// never reached this screen, so every i18n.t() fell through to
				// the raw key. Seed the catalog and translate the login screen's
				// own elements; the apply is scoped to the screen because the
				// subset carries its keys only — a whole-document apply would
				// mark every key outside the subset missing (console noise on
				// the panel's front door). After login the page reloads and the
				// full catalog loads through the authenticated route.
				if (window.cms_preauth_i18n && window.i18n) {
					window.i18n.init(window.cms_preauth_i18n, {
						applyRoot: document.getElementById("login-screen"),
					});
				}
				showLogin();
			}
		} catch (err) {
			// Critical: always show a screen, even on error.
			// Without this, both screens stay hidden → white page.
			console.error("[app] init() failed:", err);

			if (isLoggedIn && username && !window.api?.sessionExpired) {
				// Show the app anyway — locales/translations are non-fatal
				showApp(username);
			} else {
				showLogin();
			}
		}
	}

	// ── Register Routes ─────────────────────────────────────

	const initRoutes = async () => {
		// The block editor module (QUALITY-05 wave 3): init before the first
		// route resolves — the five exported functions and the core API arrive
		// as the IIFE-scope aliases above; the subsystem's own wiring
		// (registerAction, addEventListener) fires inside initBlockEditor.
		const blockEditorApi = (await import("./blockEditor.js")).initBlockEditor(blockEditorCtx());
		({
			initAllEntryBlockFields,
			genBlockId,
			safeMarkdown,
			blocksToMarkdown,
			blocksToHtml,
		} = blockEditorApi);
		_blockEditors = blockEditorApi.state;
		_makeBlockState = blockEditorApi.makeBlockState;
		_renderBlockList = blockEditorApi.renderBlockList;
		_collectFromDom = blockEditorApi.collectFromDom;
		_syncBlocks = blockEditorApi.syncBlocks;
		// GODFILE-22 stage 4 (issue #183): the Page Actions module reads the
		// three block-editor aliases bare at call time (the save's two
		// branches) — window publications, synced at the assignment site
		// (the blueprintState precedent). The shortcuts cleanup publishes at
		// its declaration + the ctx setter above.
		window._blockEditors = _blockEditors;
		window._collectFromDom = _collectFromDom;
		window.blocksToMarkdown = blocksToMarkdown;
		// GODFILE-22 stage 1 (issue #154): the page editor subsystem — the
		// classic-script modules publish their init on window; the ctx reads
		// the block aliases assigned above, and the three names app.js still
		// calls arrive as aliases.
		const pageEditorApi = window.initPageEditor(pageEditorCtx());
		window.initPageLocale(pageLocaleCtx());
		_renderPageEditor = pageEditorApi.renderPageEditor;
		_schedulePreviewUpdate = pageEditorApi.schedulePreviewUpdate;
		_scheduleAutosave = pageEditorApi.scheduleAutosave;
		// GODFILE-22 stage 3 (issue #171): the Revision History module takes
		// the same six references through its init (the cut-1 host-seam
		// idiom) — same objects, same assignment point, same semantics as
		// the aliases above.
		window.initRevisionHistory({ blockEditorApi, pageEditorApi });
		// GODFILE-22 stage 3 (issue #173): the Entry Actions module takes
		// the block-editor references from the same API object plus the
		// three app.js functions the region reads (payload assembly, the
		// dirty-state pair) — same objects, same assignment point.
		window.initEntryActions({
			blockEditorApi,
			assembleFormDataPayload,
			markClean,
			setSaveInProgress,
		});
		// GODFILE-22 stage 3 (issue #175): the Blueprint Presets module takes
		// the six references through its init (the host-seam idiom). The
		// state object syncs through syncBlueprintState at the reassignment
		// site in renderBlueprintEditor. GODFILE-22 stage 4 (issue #191): the
		// cluster moved to components/blueprintEditor.js — the bare
		// blueprintState entry resolves through the module's publication at
		// init time (the same object; the reassignment site keeps it current).
		window.initBlueprintPresets({
			blueprintState,
			BLUEPRINT_FIELD_TYPES,
			renderFieldList,
			renderFieldConfigPanel,
			initDragAndDrop,
			wireEscClose,
		});
		// GODFILE-22 stage 3 (issue #177): the blueprint-editor modules —
		// the rendering module takes the action registry (the Esc guard's
		// handler lookup), the CRUD module takes the modal closer. The state
		// object and the cross-module references resolve through their
		// window publications at call time. GODFILE-22 stage 4 (issue #183):
		// the modal closer moved to components/pageActions.js — the bare
		// entry resolves through the module's window publication at init
		// time (initRoutes runs after the components load).
		window.initBlueprintFieldRendering({ actionRegistry });
		window.initBlueprintFieldCrud({ closeModal });
		// GODFILE-22 stage 2 (issue #158): the keyboard shortcuts subsystem —
		// the dispatcher registers here (the load-time section is gone — the
		// cut-12 duplicate finding, deduped with union semantics).
		window.initKeyboardShortcuts(keyboardShortcutsCtx());
		// GODFILE-22 stage 3 (issue #160): the blueprint form generation —
		// the one app.js-top-level dependency (fieldOptionRows, still used by
		// the blueprint editor region that stays) rides the ctx setter.
		window.initBlueprintForm({ fieldOptionRows });
		// Extracted route modules (QUALITY-02). Awaited here — init() awaits
		// initRoutes() before its router.handleRoute() — so an extracted route
		// is registered before the first resolution, like every route below.
		await import("./routes/files.js").then((m) =>
			m.register(router, filesRouteCtx()),
		);
		await import("./routes/site.js").then((m) =>
			m.register(router, siteRouteCtx()),
		);
		await import("./routes/trash.js").then((m) =>
			m.register(router, trashRouteCtx()),
		);
		await import("./routes/collections.js").then((m) =>
			m.register(router, collectionsRouteCtx()),
		);
		await import("./routes/globals.js").then((m) =>
			m.register(router, globalsRouteCtx()),
		);
		await import("./routes/pages.js").then((m) =>
			m.register(router, pagesRouteCtx()),
		);
		await import("./routes/dashboard.js").then((m) =>
			m.register(router, dashboardRouteCtx()),
		);
		await import("./routes/admin.js").then((m) =>
			m.register(router, adminRouteCtx()),
		);
		await import("./routes/extensions.js").then((m) =>
			m.register(router, extensionsRouteCtx()),
		);
		await import("./routes/updates.js").then((m) =>
			m.register(router, updatesRouteCtx()),
		);

		setActiveNav("dashboard");

		// Redirect users who need to change their password
		if (window.cms_is_logged_in && !window.api?.sessionExpired && window.cms_needs_password_change) {
			setTimeout(() => {
				router.navigate("/change-password");
			}, 100);
		}

		// The "/" redirect moved to panel/js/routes/dashboard.js (task #10) —
		// the dashboard module owns the default route.


		// The /change-password registration moved to panel/js/routes/admin.js
		// (task #10) — the module maps it straight to window.renderChangePasswordPage.

		// The /pages list route moved verbatim to panel/js/routes/pages.js
		// (QUALITY-02 route wave, task #9) — one module owns the whole group.
		// Its dependency closure is injected via pagesRouteCtx() above; the
		// registration order relative to the other patterns is unchanged (the
		// pages module registers /pages after /pages/:slug).

		// Initial route is handled after translations load (in init())
		// so that i18n.t() calls in route handlers have translations available.
	};

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", async () => {
			await initRoutes();
			init();
		});
	} else {
		// DOM already ready — run initRoutes first (awaited!), then init
		(async () => {
			await initRoutes();
			init();
		})();
	}
})();
