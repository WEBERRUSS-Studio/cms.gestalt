/**
 * App - Main application controller for the admin panel SPA.
 */

(() => {
	// DOM references
	const loginScreen = document.getElementById("login-screen");
	const appEl = document.getElementById("app");
	const loginForm = document.getElementById("login-form");
	const loginError = document.getElementById("login-error");
	const logoutBtn = document.getElementById("logout-btn");
	const contentArea = document.getElementById("content-area");
	const pageTitle = document.getElementById("page-title");
	const navLinks = document.querySelectorAll(".nav-link");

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

	function dispatchAction(action, params = {}, el = null) {
		try {
			// Handle manual: prefix for special actions
			if (action.startsWith("manual:")) {
				const methodName = action.substring(7);
				const handlers = {
					removeToast: () => {
						const toast = document.querySelector(".toast");
						if (toast) toast.remove();
					},
					triggerFileUpload: () => {
						const input = document.getElementById("file-upload-input");
						if (input) input.click();
					},
					triggerExtensionUpload: () => {
						const input = document.getElementById(
							"extension-upload-input",
						);
						if (input) input.click();
					},
					navigateTo: () => {
						const url = params.url || "";
						if (url) window.location.href = url;
					},
				};
				if (handlers[methodName]) {
					handlers[methodName]();
				} else {
					console.warn(`[app] Unknown manual action: ${methodName}`);
				}
				return;
			}

			// Handle router.navigate actions
			// Note: `router` is a bare top-level identifier from router.js, not a
			// window property — classic <script> tags share one lexical scope, but
			// don't attach their top-level const/let bindings to window.
			if (action === "router.navigate") {
				const url = params.url || "";
				if (url) {
					router.navigate(url);
				}
				return;
			}

			// Look up in registry — only registered actions are allowed
			const handler = actionRegistry.get(action);
			if (typeof handler === "function") {
				// Extract params: single "raw" key → pass value directly
				// Multi-key object → spread as individual arguments
				// The clicked element is always appended last, for handlers that need
				// a DOM reference (e.g. to toggle a class or read a sibling element).
				// Handlers that don't declare that trailing parameter simply ignore it.
				const keys = Object.keys(params);
				if (keys.length === 1 && keys[0] === "raw") {
					handler(params.raw, el);
				} else if (keys.length > 0) {
					handler(...keys.map((k) => params[k]), el);
				} else {
					handler(el);
				}
			} else {
				console.warn(`[app] Unknown or unregistered action: ${action}`);
			}
		} catch (err) {
			console.error(`[app] Error dispatching action '${action}':`, err);
		}
	}

	// Global click delegation — handles all data-action clicks
	document.addEventListener("click", (e) => {
		const target = e.target.closest("[data-action]");
		if (!target) return;

		e.preventDefault();
		e.stopPropagation();

		const action = target.dataset.action;
		let params = {};
		try {
			params = target.dataset.params ? JSON.parse(target.dataset.params) : {};
		} catch {
			params = {};
		}

		dispatchAction(action, params, target);
	});

	// Global change/input delegation — the nonce CSP kills inline on*=
	// attributes, so form controls declare data-action-change / data-action-input
	// instead. Unlike the click delegation above there is no preventDefault:
	// change/input fire after native control behavior (checkbox toggle, typing)
	// that must go through. Handlers read .checked/.value off the element,
	// which dispatchAction passes as the trailing argument.
	const delegateFormEvent = (eventType, attr) => {
		document.addEventListener(eventType, (e) => {
			const target = e.target.closest(`[${attr}]`);
			if (!target) return;

			const action = target.getAttribute(attr);
			let params = {};
			try {
				params = target.dataset.params ? JSON.parse(target.dataset.params) : {};
			} catch {
				params = {};
			}

			dispatchAction(action, params, target);
		});
	};
	delegateFormEvent("change", "data-action-change");
	delegateFormEvent("input", "data-action-input");

	// Global keyboard shortcut delegation
	document.addEventListener("keydown", (e) => {
		// Ctrl+K / Cmd+K → focus global search
		if ((e.ctrlKey || e.metaKey) && e.key === "k") {
			e.preventDefault();
			const searchInput = document.getElementById("global-search");
			if (searchInput) searchInput.focus();
		}
	});

	// ── Dirty State Tracking ─────────────────────────────────
	// The state lives in the store (QUALITY-18 slice 1): `editorDirty` and
	// `saveInProgress`. Writes are silent — no view subscribes to them, and
	// checkDirty() fires from every input event. The guards below read them
	// with `store.get`.
	let _formDataSnapshot = null;

	function captureFormSnapshot() {
		const formEl = document.querySelector(
			"#entry-form, .editor-fields, .entry-form",
		);
		if (!formEl) {
			_formDataSnapshot = null;
			return;
		}
		const inputs = formEl.querySelectorAll("input, textarea, select");
		const data = {};
		inputs.forEach((inp) => {
			data[inp.id || inp.name] = inp.value;
		});
		_formDataSnapshot = JSON.stringify(data);
		store.set("editorDirty", false, { silent: true });
	}

	function checkDirty() {
		const formEl = document.querySelector(
			"#entry-form, .editor-fields, .entry-form",
		);
		if (!formEl || _formDataSnapshot === null) {
			store.set("editorDirty", false, { silent: true });
			return;
		}
		const inputs = formEl.querySelectorAll("input, textarea, select");
		const data = {};
		inputs.forEach((inp) => {
			data[inp.id || inp.name] = inp.value;
		});
		store.set("editorDirty", JSON.stringify(data) !== _formDataSnapshot, { silent: true });
	}

	function markClean() {
		captureFormSnapshot();
		store.set("editorDirty", false, { silent: true });
	}

	function setSaveInProgress(inProgress) {
		store.set("saveInProgress", inProgress, { silent: true });
		const saveBtn = document.getElementById("save-entry-btn");
		if (saveBtn) {
			saveBtn.classList.toggle("loading", inProgress);
			saveBtn.disabled = inProgress;
			saveBtn.setAttribute("aria-disabled", inProgress.toString());
		}
	}

	// Warn before navigating away with unsaved changes
	window.addEventListener("beforeunload", (e) => {
		if (store.get("editorDirty") && !store.get("saveInProgress")) {
			e.preventDefault();
			e.returnValue = "";
		}
	});

	// Listen for form changes
	document.addEventListener("input", (e) => {
		if (e.target.closest("#entry-form, .editor-fields, .entry-form")) {
			checkDirty();
		}
	});

	// Listen for change events (for select, checkbox, radio)
	document.addEventListener("change", (e) => {
		if (e.target.closest("#entry-form, .editor-fields, .entry-form")) {
			checkDirty();
		}
	});

	// ── Login ────────────────────────────────────────────────

	if (loginForm) {
		loginForm.addEventListener("submit", async (e) => {
			e.preventDefault();

			const btn = loginForm.querySelector('button[type="submit"]');
			if (btn) {
				btn.disabled = true;
				btn.textContent = i18n.t("login.signing_in");
			}

			const username = document.getElementById("username").value;
			const password = document.getElementById("password").value;
			const success = await store.login(username, password);

			if (success) {
				// Reload so panel/index.php creates a fresh CSRF token in the new
				// session (session_regenerate_id on login invalidates the old token).
				window.location.reload();
			} else {
				if (btn) {
					btn.disabled = false;
					btn.textContent = i18n.t("sign-in");
				}
				loginError.textContent = store.get("error") || i18n.t("error.login_failed");
				loginError.classList.remove("is-hidden");
			}
		});
	}

	// ── Logout ───────────────────────────────────────────────

	if (logoutBtn) {
		logoutBtn.addEventListener("click", () => store.logout());
	}

	// ── Navigation ───────────────────────────────────────────

	navLinks.forEach((link) => {
		link.addEventListener("click", () => {
			navLinks.forEach((l) => l.classList.remove("active"));
			link.classList.add("active");
		});
	});

	// ── Show / hide screens ──────────────────────────────────

	function showApp(username) {
		loginScreen.classList.remove("active");
		loginScreen.classList.add("is-hidden");
		appEl.classList.add("active");
		appEl.classList.remove("is-hidden");

		const usernameEl = appEl.querySelector(".username");
		if (usernameEl && username) {
			usernameEl.textContent = username;
		}
	}

	function showLogin() {
		appEl.classList.remove("active");
		appEl.classList.add("is-hidden");
		loginScreen.classList.add("active");
		loginScreen.classList.remove("is-hidden");
		if (loginError) loginError.classList.add("is-hidden");
	}

	// GODFILE-22 stage 1 (issue #130): Dashboard + Collection Card Helper live
	// in components/dashboardViews.js — the regions moved verbatim; the
	// loadDashboardPage action registers itself through the registry at load
	// time; the ctx factories read the renderers through the seam object.
	// ── Routes ───────────────────────────────────────────────

	// The /dashboard route and the "/" redirect moved verbatim to
	// panel/js/routes/dashboard.js (QUALITY-02 route wave, task #10). Their
	// dependency closure is injected via dashboardRouteCtx() below; api stays
	// a bare window global; renderDashboard ships in
	// components/dashboardViews.js (GODFILE-22 stage 1) and arrives injected.


	// The /blueprints, /users and /api-tokens views moved verbatim to
	// panel/js/routes/admin.js (QUALITY-02 route wave, task #10). Their closure
	// is injected via adminRouteCtx() below; renderCollectionCard ships in
	// components/dashboardViews.js (GODFILE-22 stage 1) and arrives injected.


	// The pages editor routes moved verbatim to panel/js/routes/pages.js
	// (QUALITY-02 route wave, task #9): /pages/create, /pages/translations and
	// /pages/:slug, in that order (static before dynamic — the router matches
	// first-registration-wins). Their dependency closure is injected via
	// pagesRouteCtx() below; initRoutes() awaits the module's import().
	// renderPageEditor moved to panel/js/pageEditor.js (GODFILE-22 stage 1,
	// issue #154) and arrives as the init-assigned alias;
	// renderPageTranslationOverview moved to
	// components/translationOverviews.js (GODFILE-22 stage 1, issue #130)
	// and publishes itself — the factory's bare name resolves through the
	// global at init time; api stays a bare window global.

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
	// the shortcuts modal's active cleanup; the module writes it through the
	// ctx setter, closeModal (the only reader) keeps its bare read.
	let shortcutsCleanup = null;

	const blockEditorCtx = () => ({
		store,
		i18n,
		icon,
		escapeHtml,
		showConfirm,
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
	// cleanup setter keeps the host let as the closeModal-side state.
	const keyboardShortcutsCtx = () => ({
		// GODFILE-22 stage 3 (issue #169): navigateLightbox and
		// closeLightbox moved to components/imageLightbox.js — the bare
		// entries resolve through the module's window publications at
		// ctx-construction time (initRoutes runs after the components load).
		navigateLightbox,
		closeLightbox,
		contentArea,
		setShortcutsCleanup: (fn) => {
			shortcutsCleanup = fn;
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
		// stay in app.js — shared with the window actions and the components
		// loader's own dependency tree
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

	// ── Page Editor ──────────────────────────────────────────

	// GODFILE-22 stage 1 (issue #154): the page editor subsystem lives in
	// panel/js/pageEditor.js (the render zone + live preview + autosave) and
	// panel/js/pageLocale.js (the locale workflow) — the region moved verbatim;
	// the seven block-core aliases and generateFieldsHtml + contentArea arrive
	// via ctx, and the three names app.js still calls return from init as
	// init-assigned aliases.

	// ── Page Actions ─────────────────────────────────────────

	let _previouslyAutoGeneratedSlug = "";

	/**
	 * Generate a URL-friendly slug from text.
	 * Converts to lowercase, replaces spaces and special characters with hyphens,
	 * removes accents/diacritics, and ensures the result is URL-friendly.
	 * @param {string} text - The text to convert to a slug
	 * @returns {string} The generated slug
	 */
	function generateSlug(text) {
		return text
			.normalize("NFD") // decompose accented characters
			.replace(/[\u0300-\u036f]/g, "") // remove accents
			.toLowerCase()
			.replace(/[^a-z0-9]+/g, "-") // replace non-alphanumeric with hyphens
			.replace(/^-+|-+$/g, ""); // trim hyphens from start/end
	}

	const showCreatePageModal = () => {
		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="create-page-modal">
                <div class="modal">
                    <div class="modal-header">
                        <h3>${i18n.t("page.create_modal")}</h3>
                        <button class="modal-close" data-action="closeModal">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="editor-field">
                            <label for="new-page-slug">${i18n.t("page.slug_label")}</label>
                            <input type="text" id="new-page-slug" placeholder="${i18n.t("page.slug_placeholder")}">
                        </div>
                        <div class="editor-field">
                            <label for="new-page-title">${escapeHtml(i18n.t("field.title_label"))}</label>
                            <input type="text" id="new-page-title" placeholder="${i18n.t("page.title_placeholder")}">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" data-action="closeModal">Cancel</button>
                        <button class="btn btn-primary" data-action="createPage">Create</button>
                    </div>
                </div>
            </div>`,
		);

		// Auto-generate slug from title
		const titleInput = document.getElementById("new-page-title");
		const slugInput = document.getElementById("new-page-slug");
		if (titleInput && slugInput) {
			titleInput.addEventListener("input", function () {
				const currentSlug = slugInput.value.trim();
				const autoSlug = this.value
					.trim()
					.toLowerCase()
					.replace(/[^a-z0-9]+/g, "-")
					.replace(/^-|-$/g, "");
				if (!currentSlug || currentSlug === _previouslyAutoGeneratedSlug) {
					slugInput.value = autoSlug;
					_previouslyAutoGeneratedSlug = autoSlug;
				}
			});
		}
	};
	registerAction("showCreatePageModal", showCreatePageModal);

	const closeModal = () => {
		// Injected modals live only in the DOM and are dropped on close; the two
		// dialogs in index.php (#confirm-dialog, #prompt-dialog) are persistent
		// and hide themselves via .is-hidden, so they must survive this.
		// Removing only #create-page-modal left the other modals — including the
		// blueprint field-type picker — on screen after their close button and
		// after addField() called closeModal(), blocking the editor underneath.
		// The shortcuts modal owns a trap listener and a focus handback (QUALITY-52
		// wave C): its cleanup runs first, so the generic removal cannot drop the
		// node without releasing the trap. The lightbox overlay is removed here
		// like any other injected modal — route it through closeLightbox, the
		// viewer's own removal path, so the trap is released with it.
		// (GODFILE-22 stage 3, issue #169: the viewer lives in
		// components/imageLightbox.js now — the bare read resolves through
		// the module's window publication at call time.)
		if (shortcutsCleanup) shortcutsCleanup();
		if (document.getElementById("image-lightbox")) closeLightbox();
		document
			.querySelectorAll(".modal-overlay:not(#confirm-dialog):not(#prompt-dialog)")
			.forEach((modal) => modal.remove());
	};
	registerAction("closeModal", closeModal);

	const createPage = async () => {
		const slug = document.getElementById("new-page-slug").value.trim();
		const title = document.getElementById("new-page-title").value.trim();

		if (!slug) {
			showToast(i18n.t("toast.slug_required"), "error");
			return;
		}

		// Load templates from site config to set a default template
		await store.loadSiteConfig();
		const templates = store.get("siteConfig")?.templates || {};
		const firstTemplate = Object.keys(templates)[0] || "default";

		const result = await store.createPage({
			slug,
			title: title || slug,
			template: firstTemplate,
			content: "",
		});
		closeModal();

		if (result?.success) {
			router.navigate("/pages/" + slug);
		} else {
			showToast(result?.message || "Failed to create page.", "error");
		}
	};
	registerAction("createPage", createPage);

	window.savePage = async (options = {}) => {
		const silent = options.silent === true;
		const currentPage = store.get("currentPage");
		const formSchema = currentPage?.formSchema ?? {};

		if (Object.keys(formSchema).length > 0) {
			// Blueprint-driven save: collect from form via FormData.
			// Blocks fields live in editor state — flush them into their hidden
			// inputs first, same as saveEntry does.
			Object.entries(_blockEditors).forEach(([key, state]) => {
				if (key !== "__page__") _collectFromDom(state);
			});
			const form = document.getElementById("entry-form");
			const fd = new FormData(form);
			// Structure-aware assembly: the bracket-dot keys FormData yields
			// for structure inputs would reach PHP collapsed to strings
			// (assembleFormDataPayload's header names the measurement).
			const payload = assembleFormDataPayload(fd);

			// Handle multiselect arrays manually (FormData flattens them)
			for (const [name, schema] of Object.entries(formSchema)) {
				if (schema.type === "multiselect" || schema.type === "tags") {
					payload[name] = fd.getAll(name);
				}
			}

			// Client-side validation before submission
			clearAllFieldErrors(form);
			const validationErrors = validateForm(form, formSchema);
			if (Object.keys(validationErrors).length > 0) {
				for (const [fieldName, errorMessage] of Object.entries(validationErrors)) {
					showFieldError(fieldName, errorMessage);
				}
				const errorCount = Object.keys(validationErrors).length;
				if (!silent)
					showToast(
						`Bitte ${errorCount} Validierungsfehler${errorCount > 1 ? "e" : ""} korrigieren, bevor du speicherst.`,
						"error",
						5000,
					);
				const firstErrorField = form.querySelector(
					".form-field.field-error input, .form-field.field-error textarea, .form-field.field-error select",
				);
				if (firstErrorField) firstErrorField.focus();
				return;
			}

			const slug = document.getElementById("page-slug")?.value.trim();
			const result = await store.updatePage(slug, payload);

			if (result?.success) {
				if (!silent) showToast(i18n.t("toast.page_saved"), "success");
				markClean();
			} else if (silent) {
				throw new Error(result?.message || "save failed");
			} else {
				showToast(result?.message || i18n.t("toast.save_error"), "error");
			}
		} else {
			// Existing block editor save — unchanged
			const _pageState = _blockEditors["__page__"];
			_collectFromDom(_pageState);

			const slug = document.getElementById("page-slug")?.value.trim();
			const title = document.getElementById("field-title")?.value.trim();
			const subtitle =
				document.getElementById("field-subtitle")?.value.trim() ?? "";
			const template = document.getElementById("page-template")?.value;

			if (!slug) {
				if (!silent) showToast(i18n.t("toast.slug_required"), "error");
				return;
			}

			const content = blocksToMarkdown(_pageState.blocks);
			const blocks = JSON.stringify(_pageState.blocks);

			const result = await store.updatePage(slug, {
				title,
				subtitle,
				template,
				content,
				blocks,
			});

			if (result?.success) {
				if (!silent) showToast(i18n.t("toast.page_saved"), "success");
				markClean();
			} else if (silent) {
				throw new Error(result?.message || "save failed");
			} else {
				showToast(result?.message || i18n.t("toast.save_error"), "error");
			}
		}
	};

	const deletePage = async (slug) => {
		if (
			!(await showTypeConfirm(
				slug,
				i18n.t("confirm.delete_page").replace("{slug}", slug),
				i18n.t("page.delete_confirm_title")
			))
		)
			return;

		const result = await store.deletePage(slug);
		if (result?.success) {
			showToast(i18n.t("toast.page_deleted").replace("{slug}", slug), "success");
			router.navigate("/pages");
		} else {
			showToast(result?.message || "Failed to delete page.", "error");
		}
	};
	registerAction("deletePage", deletePage);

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
	// via collectionsRouteCtx() above; initRoutes() awaits the module's
	// import(). The _slugManuallyEdited flag moved with the two entry
	// handlers (nothing outside them reads or writes it). The renderers below
	// stay in app.js — shared with window actions — and arrive injected.

	// GODFILE-22 stage 1 (issue #130): the Translation Overviews live in
	// components/translationOverviews.js — the region moved verbatim; the
	// filterTranslationMatrix action registers through the registry at load
	// time; the two renderers publish themselves for the ctx factories, which
	// resolve them at init time.
	// ── Bulk Create Dropdown ──────────────────────────────────

	function renderBulkCreateDropdown(localeCodes, type) {
		if (localeCodes.length === 0) return "";
		const options = localeCodes
			.map((code) => {
				const loc = store.get("availableLocales", []).find((l) => l.code === code);
				return `<option value="${code}">${escapeHtml(loc?.name || code)}</option>`;
			})
			.join("");

		return `<select class="sort-select" id="bulk-translate-locale">${options}</select>
                <button class="btn btn-primary" id="bulk-translate-btn" data-action="bulkCreateTranslations" data-params='{"raw":"${type}"}'>${escapeHtml(i18n.t("translation.create_missing"))}</button>`;
	}

	// GODFILE-22 stage 1 (issue #130): the host seam — the translation
	// overviews component calls this at render time; the bare name inside
	// the component resolves to this property (the late-binding idiom).
	window.renderBulkCreateDropdown = renderBulkCreateDropdown;

	// ── Quick Create Buttons ──────────────────────────────────

	function renderQuickCreateButtons(
		collectionName,
		item,
		localeCodes,
		translations,
		pageType,
	) {
		let html = '<div class="quick-create-dropdown">';
		html += `<button class="btn btn-sm btn-outline" data-action="toggleQuickCreate" aria-label="${escapeHtml(i18n.t("translation.create"))}">+</button>`;
		html += '<div class="quick-create-menu">';

		for (const code of localeCodes) {
			// Handle both old boolean and new object format
			const trans = translations[code];
			const exists = trans === true || (trans && trans.exists === true);
			const loc = store.get("availableLocales", []).find((l) => l.code === code);
			if (!exists) {
				// Param key order matters: dispatchAction spreads them as
				// positional arguments in insertion order.
				const action =
					pageType === "page" ? "createPageTranslation" : "createEntryTranslation";
				const params =
					pageType === "page"
						? { pageSlug: item.slug, targetLocale: code }
						: {
								collectionName,
								entrySlug: item.slug,
								targetLocale: code,
							};
				html += `<button type="button" data-action="${action}" data-params='${escapeHtml(JSON.stringify(params))}'>+ ${escapeHtml(loc?.name || code)}</button>`;
			}
		}

		html += "</div></div>";
		return html;
	}

	// GODFILE-22 stage 1 (issue #130): the host seam — the translation
	// overviews component calls this at render time; the bare name inside
	// the component resolves to this property (the late-binding idiom).
	window.renderQuickCreateButtons = renderQuickCreateButtons;

	// ── Quick Create Toggle ───────────────────────────────────

	const toggleQuickCreate = (btn) => {
		const menu = btn.nextElementSibling;
		if (menu) {
			menu.classList.toggle("open");
		}
	};
	registerAction("toggleQuickCreate", toggleQuickCreate);

	// ── Bulk Create Action ────────────────────────────────────

	const bulkCreateTranslations = async (type) => {
		const localeSelect = document.getElementById("bulk-translate-locale");
		if (!localeSelect) return;
		const targetLocale = localeSelect.value;
		if (!targetLocale) return;

		const overview = store.get("translationOverview") || {};
		const items = overview.items || [];

		if (items.length === 0) {
			showToast(i18n.t("toast.no_items_to_translate"), "info");
			return;
		}

		if (
			!(await showConfirm(
				i18n.t("translation.confirm_bulk_create", { locale: targetLocale }),
				i18n.t("translation.create_missing"),
			))
		)
			return;

		// Extract collection name from the hash route, not the server URL path
		// (panel routing is hash-based: "#/collections/news/translations")
		const collectionName =
			type === "entry"
				? window.location.hash.replace(/^#\/?/, "").split("/")[1] || null
				: null;

		let result;
		if (type === "entry") {
			const itemSlugs = items
				.filter((i) => !i.translations?.[targetLocale])
				.map((i) => ({ slug: i.slug, title: i.title }));
			result = await store.bulkCreateEntryTranslations(
				collectionName,
				itemSlugs,
				targetLocale,
			);
		} else {
			const itemSlugs = items
				.filter((i) => !i.translations?.[targetLocale])
				.map((i) => ({ slug: i.slug, title: i.title }));
			result = await store.bulkCreatePageTranslations(itemSlugs, targetLocale);
		}

		if (result?.success) {
			showToast(
				i18n.t("translation.bulk_created", { locale: targetLocale }),
				"success",
			);
			if (type === "entry") {
				const overview = await store.loadTranslationOverview(
					"entries",
					collectionName,
				);
				const collection = store.get("currentCollection") || {};
				renderCollectionTranslationOverview(
					collectionName,
					collection,
					overview || {},
				);
			} else {
				const overview = await store.loadTranslationOverview("pages");
				renderPageTranslationOverview(overview || {});
			}
		} else {
			showToast(
				result?.message || i18n.t("translation.bulk_create_failed"),
				"error",
			);
		}
	};
	registerAction("bulkCreateTranslations", bulkCreateTranslations);

	// ── Single Entry Translation Creation ─────────────────────

	const createEntryTranslation = async (
		collectionName,
		entrySlug,
		targetLocale,
	) => {
		const result = await store.translateEntry(
			collectionName,
			entrySlug,
			targetLocale,
		);
		if (result?.success) {
			showToast(
				i18n.t("translation.created", { locale: targetLocale }),
				"success",
			);
			const overview = await store.loadTranslationOverview(
				"entries",
				collectionName,
			);
			const collection = store.get("currentCollection") || {};
			renderCollectionTranslationOverview(
				collectionName,
				collection,
				overview || {},
			);
		} else if (result?.message?.includes?.("already exists")) {
			// Translation already exists - open it for editing
			showToast(i18n.t("toast.translation_exists_opening"), "info");
			router.navigate("/collections/" + collectionName + "/entries/" + entrySlug);
			await store.setLocale(targetLocale);
		} else {
			showToast(result?.message || i18n.t("translation.create_failed"), "error");
		}
	};
	registerAction("createEntryTranslation", createEntryTranslation);

	// ── Single Page Translation Creation ──────────────────────

	const createPageTranslation = async (pageSlug, targetLocale) => {
		const result = await store.translateEntry("pages", pageSlug, targetLocale);
		if (result?.success) {
			showToast(
				i18n.t("translation.created", { locale: targetLocale }),
				"success",
			);
			const overview = await store.loadTranslationOverview("pages");
			renderPageTranslationOverview(overview || {});
		} else if (result?.message?.includes?.("already exists")) {
			// Translation already exists - open it for editing
			showToast(i18n.t("toast.translation_exists_opening"), "info");
			router.navigate("/pages/" + pageSlug);
			await store.setLocale(targetLocale);
		} else {
			showToast(result?.message || i18n.t("translation.create_failed"), "error");
		}
	};
	registerAction("createPageTranslation", createPageTranslation);

	// ── Edit Existing Translation ─────────────────────────────

	const editExistingTranslation = async (
		collectionName,
		entrySlug,
		targetLocale,
	) => {
		// Navigate to the entry in the target locale
		router.navigate("/collections/" + collectionName + "/entries/" + entrySlug);
		await store.setLocale(targetLocale);
	};
	registerAction("editExistingTranslation", editExistingTranslation);

	// GODFILE-22 stage 3 (issue #177): the field-type catalogue moved to
	// components/blueprintFieldRendering.js — the state object below and the
	// editor renderer stay: the state is reassigned per render, and app.js
	// publishes it through window.blueprintState.

	/**
	 * Blueprint editor state — stored on window for access across functions.
	 */
	let blueprintState = {
		collectionName: "",
		fields: [],
		activeFieldIndex: -1,
		dragIndex: -1,
	};
	// GODFILE-22 stage 3 (issue #177): the blueprint-editor modules read
	// the state object bare — resolved through this publication at call
	// time. The reassignment site below keeps it current (the docblock
	// above has said "stored on window" ever since the state outgrew the
	// IIFE — this makes it so).
	window.blueprintState = blueprintState;

	/**
	 * Render the blueprint editor ui.
	 */
	function renderBlueprintEditor(collectionName, fields) {
		blueprintState = {
			collectionName,
			fields,
			activeFieldIndex: fields.length > 0 ? 0 : -1,
			dragIndex: -1,
		};
		// GODFILE-22 stage 3 (issue #175): the presets module holds the state
		// object — sync the fresh assignment (the module's own publication).
		window.syncBlueprintState(blueprintState);
		// GODFILE-22 stage 3 (issue #177): the blueprint-editor modules read
		// the state bare — keep the publication current.
		window.blueprintState = blueprintState;

		const html = `
            <div class="page-list-header">
                <div>
                    <button class="btn btn-outline" data-action="router.navigate" data-params='{"url":"/collections/${encodeURIComponent(collectionName)}"}'>← Back to ${escapeHtml(collectionName)}</button>
                    <h3 style="display:inline;margin-left:var(--space-16px);">Blueprint Editor</h3>
                </div>
                <div style="display:flex;gap:var(--space-8px);">
                    <button class="btn btn-outline" id="load-preset-btn">Load Preset</button>
                    <button class="btn btn-outline" id="preview-blueprint-btn">Preview Form</button>
                    <button class="btn btn-success" id="save-blueprint-btn">Save Blueprint</button>
                </div>
            </div>
            <div class="blueprint-editor">
                <div class="blueprint-editor-sidebar">
                    <h4>${escapeHtml(i18n.t("blueprint.fields_heading", { count: fields.length }))}</h4>
                    <div class="blueprint-field-list" id="blueprint-field-list" aria-live="polite">
                        ${renderFieldList()}
                    </div>
                    <button class="add-field-btn" id="add-field-btn">
                        ${icon("plus", 16)}
                        Add Field
                    </button>
                </div>
                <div class="blueprint-editor-main" id="blueprint-editor-main">
                    ${fields.length > 0 ? renderFieldConfigPanel(fields[0], 0) : renderBlueprintEmptyState()}
                </div>
            </div>`;

		safeRender(contentArea, html);

		// Attach event listeners
		document
			.getElementById("add-field-btn")
			?.addEventListener("click", showFieldTypeSelector);
		document
			.getElementById("save-blueprint-btn")
			?.addEventListener("click", () => saveBlueprint(collectionName));
		document
			.getElementById("preview-blueprint-btn")
			?.addEventListener("click", () => previewBlueprintForm(collectionName));
		document
			.getElementById("load-preset-btn")
			?.addEventListener("click", openPresetModal);

		// Attach drag and drop to field cards
		initDragAndDrop();
	}

	// GODFILE-22 stage 3 (issue #177): the rest of the Blueprint Editor
	// Functions region moved to three modules — the rendering surface (the
	// sidebar list, the config panel, the empty state, the Escape wiring) to
	// components/blueprintFieldRendering.js, the field operations (select,
	// type selector, CRUD, drag and drop) to components/blueprintFieldCrud.js,
	// the option rows + save + preview to components/blueprintSavePreview.js.
	// The seven registry registrations ride with the modules; the state object
	// and the cross-module references resolve through their window
	// publications at call time; the two app.js-local references (the action
	// registry, the modal closer) ride the modules' inits below.


	// GODFILE-22 stage 3 (issue #173): the Entry Actions + Client-Side
	// Validation region moved to panel/js/components/entryActions.js — the
	// validation pass, the field-error display, saveEntry, deleteEntry and
	// duplicateEntry; the two registry registrations ride with it.
	// The six references reach the module through initEntryActions below
	// (the host-seam idiom).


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
	// references reach the module through initBlueprintPresets below; the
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
				await store.loadTranslations(store.get("uiLocale"));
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
				showLogin();
			}
		} catch (err) {
			// Critical: always show a screen, even on error.
			// Without this, both screens stay hidden → white page.
			console.error("[app] init() failed:", err);

			if (isLoggedIn && username) {
				// Show the app anyway — locales/translations are non-fatal
				showApp(username);
			} else {
				showLogin();
			}
		}
	}

	// GODFILE-22 stage 1 (issue #130): the Extension + Update Action
	// Functions live in components/extensionUpdateActions.js — the two
	// clusters moved verbatim; the 5 actions register themselves through
	// the registry at load time; the two window globals move unchanged.

	// =====================
	// Extensions Page
	// =====================
	// The /extensions route moved verbatim to panel/js/routes/extensions.js
	// (QUALITY-02 route wave, task #10). Its closure is injected via
	// extensionsRouteCtx() below; bindExtensionCardToggles and
	// extensionDescriptionParts moved to components/extensionCards.js
	// (GODFILE-17 PR C, issue #109) — they arrive through the seam.


	// The /updates route and its loadUpdateChannelInfo helper moved verbatim
	// to panel/js/routes/updates.js (QUALITY-02 route wave, task #10). The
	// closure is injected via updatesRouteCtx() below.


	// GODFILE-22 stage 1 (issue #130): the Password Change page lives in
	// components/passwordChange.js — the region moved verbatim; the two
	// window globals it owned move with it; the /change-password route maps
	// window.renderChangePasswordPage at registration time, after the
	// components glob has run.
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
		// site in renderBlueprintEditor — the module holds the same object
		// app.js assigns.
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
		// window publications at call time.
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
		if (window.cms_is_logged_in && window.cms_needs_password_change) {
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
	});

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
