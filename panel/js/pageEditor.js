/**
 * The page editor subsystem (GODFILE-22 stage 1, issue #154).
 *
 * The R6 region of the stage-1 map (the map measured 575; the span as it
 * stood at d1da1cfe is 572 lines, 1 177–1 748) moved verbatim out of the
 * app.js IIFE. The map's verdict was "hard: block-editor let alias writes
 * need ~7 window seams or keep wiring in app.js" — the campaign took the
 * wiring route, the QUALITY-05 wave 3 pattern, and the 600-line file rule
 * splits the module in two: this file carries the render zone (the page
 * editor renderer + the page locale tabs, 359 lines) and the live preview +
 * autosave system (88 lines); panel/js/pageLocale.js carries the locale
 * workflow (the four switching/creation actions, 124 lines). The zones are
 * registry-decoupled — measured: zero direct calls between them, every
 * cross-zone reference rides a data-action.
 *
 * Load contract (the deviation, documented): blockEditor.js is an ESM module
 * with static imports, loaded by dynamic import inside initRoutes(). These
 * subsystems need no static imports — every borrowed dependency arrives via
 * the ctx — so they ship as classic scripts on the $panelScripts list (the
 * established load path for classic panel scripts) and publish their init on
 * window. initRoutes() calls them once, after the block editor aliases are
 * assigned and before the routes register; the registerAction wiring fires
 * there, with the ctx in hand. The Jest specs require the modules and
 * evaluate them for real (the ESM module cannot be required).
 *
 * Seam decision (AST-measured before the move):
 * - The ctx carries what the zones borrow: the seven block-core aliases
 *   (assigned at init, before the factory is called), generateFieldsHtml +
 *   contentArea (stay in app.js), store, i18n, icon, escapeHtml, showConfirm.
 * - showToast/showLoading/hideLoading/savePage/registerAction stay bare
 *   window globals resolved at call/init time — the blockEditor.js
 *   load-contract idiom.
 * - The three names app.js still calls (renderPageEditor,
 *   _schedulePreviewUpdate, _scheduleAutosave) return from init and arrive
 *   in app.js as init-assigned aliases — the block alias pattern.
 *   blockEditorCtx wraps the two schedulers (the ctx object is constructed
 *   before the assignment; the wrappers resolve at call time).
 */
(() => {
	let _blockEditors, _makeBlockState, _renderBlockList, _collectFromDom;
	let blocksToHtml, genBlockId, initAllEntryBlockFields;
	let generateFieldsHtml, contentArea, store, i18n, icon, escapeHtml, showConfirm;

	/**
	 * Init the subsystem with app.js's borrowed dependencies. Runs once, from
	 * initRoutes() — the ctx is destructured here, the registerAction wiring
	 * (wirePageEditorActions) and the autosave pause subscription fire on it.
	 */
	window.initPageEditor = function initPageEditor(ctx) {
		({
			_blockEditors,
			_makeBlockState,
			_renderBlockList,
			_collectFromDom,
			blocksToHtml,
			genBlockId,
			initAllEntryBlockFields,
			generateFieldsHtml,
			contentArea,
			store,
			i18n,
			icon,
			escapeHtml,
			showConfirm,
		} = ctx);
		wirePageEditorActions();

		// Decision 0063 § 2: the save flow pauses autosave through the store
		// flag (savePage sets autosavePaused); this subscription is the
		// page editor's reaction to it (the module keeps its single window
		// publication — the seam pin).
		store.subscribe?.(autosavePauseReaction);
		return {
			renderPageEditor,
			schedulePreviewUpdate: _schedulePreviewUpdate,
			scheduleAutosave: _scheduleAutosave,
		};
	};

	// The region's two registered preview actions — they fire once at init,
	// with the ctx in hand (the load contract). deletePageTranslation crossed
	// to the locale zone (pageLocale.js); the data-action seam is unchanged.
	function wirePageEditorActions() {
		registerAction("toggleBlockPreview", toggleBlockPreview);
		registerAction("setPreviewWidth", setPreviewWidth);
	}

	// The pause reaction (Decision 0063 § 2): pending timers die, the status
	// says "conflict — autosave paused"; _sawAutosavePause keeps the resume
	// from wiping a real "✓ saved" after a normal save.
	function autosavePauseReaction(state) {
		if (state.autosavePaused) {
			_sawAutosavePause = true;
			Object.keys(_autosaveTimers).forEach((key) => {
				clearTimeout(_autosaveTimers[key]);
				delete _autosaveTimers[key];
			});
			_setAutosaveStatus("conflict");
		} else if (_sawAutosavePause) {
			_sawAutosavePause = false;
			_setAutosaveStatus("idle");
		}
	}

	function renderPageEditor(page, defaultPage = null) {
		const formSchema = page?.formSchema ?? {};
		if (Object.keys(formSchema).length > 0) {
			renderBlueprintPageEditor(page, defaultPage, formSchema);
		} else {
			renderBlockPageEditor(page);
		}

		// EDT-01 (Decision 0074): an existing page is claimed while its editor
		// is open; a create has no document to claim. Presence only — the
		// autosave and the 0063 merge do not know this call exists.
		if (page?.slug) {
			window.EditPresence?.open(
				"page",
				page.slug,
				{},
				`#/pages/${encodeURIComponent(page.slug)}`,
			);
		}
	}

	// Blueprint-driven editor — same field layout as entries, but with a
	// page-specific header and save handler.
	function renderBlueprintPageEditor(page, defaultPage, formSchema) {
		const currentLocale = store.get("currentLocale") || "en";
		const defaultLocale = store.get("defaultLocale") || "en";
		// Translation mode: editing an existing non-default-locale version
		// with the default-locale page available as source reference.
		const isTranslation =
			!!defaultPage &&
			currentLocale !== defaultLocale &&
			page?.locale === currentLocale;

		// The shared translation helpers in entryEditor.js (live progress
		// bar, missing-fields indicator) read the schema from the store.
		store.set("collectionFormSchema", formSchema);

		const fieldsHtml = pageEditorFieldsHtml(page, defaultPage, formSchema, isTranslation);

		// Source reference panel + progress bar — same UX as entry translations.
		const sourcePanelHtml = isTranslation
			? pageSourcePanelHtml(page, formSchema, defaultPage, defaultLocale)
			: "";
		const progressHtml = isTranslation ? pageProgressHtml(page, formSchema) : "";

		contentArea.innerHTML =
			"\n" +
			pageBlueprintHeaderHtml(page) +
			"\n" +
			pageBlueprintBodyHtml(page, fieldsHtml, progressHtml, sourcePanelHtml);

		wireBlueprintPageForm(formSchema, page);
	}

	function pageEditorFieldsHtml(page, defaultPage, formSchema, isTranslation) {
		return isTranslation
			? window.TranslationUX.generateFieldsHtmlWithSource(
					formSchema,
					page?.content ?? {},
					defaultPage.content ?? {},
				)
			: generateFieldsHtml(formSchema, page?.content ?? {});
	}

	function pageSourcePanelHtml(page, formSchema, defaultPage, defaultLocale) {
		const collapsed =
			localStorage.getItem("gestalt.sourcePanelCollapsed") === "true";
		return `
                <div class="translation-source-panel" id="translation-source-panel${collapsed ? '" style="display:none;' : ""}">
                    <div class="translation-source-header" data-action="txToggleSourcePanel">
                        <h4>${escapeHtml(i18n.t("translation.source_locale", { locale: defaultLocale.toUpperCase() }))}</h4>
                        <span class="translation-source-toggle">${collapsed ? "▶" : "▼"}</span>
                        <button type="button" class="btn btn-sm btn-outline" data-action="txCopyAllFromSource" id="copy-all-btn">${icon("copy", 14)} ${escapeHtml(i18n.t("translation.copy_all_from_source"))}</button>
                    </div>
                    <div class="translation-source-fields${collapsed ? '" style="display:none;' : ""}">
                        ${generateFieldsHtml(formSchema, defaultPage.content ?? {})}
                    </div>
                </div>`;
	}

	function pageProgressHtml(page, formSchema) {
		const progress = window.TranslationUX.calculateTranslationProgress(
			page?.content ?? {},
			formSchema,
		);
		let progressHtml = "";
		if (progress.percent > 0 && progress.percent < 100) {
			const levelClass = window.TranslationUX.getProgressLevelClass(
				progress.percent,
			);
			progressHtml = `<div class="translation-progress-bar">
                    <div class="translation-progress-label">${escapeHtml(i18n.t("translation.progress_fields", { filled: progress.filled, total: progress.total, percent: progress.percent }))}</div>
                    <div class="translation-progress-track">
                        <div class="translation-progress-fill${levelClass ? " " + levelClass : ""}" style="width:${progress.percent}%"></div>
                    </div>
                </div>`;
		} else if (progress.percent === 100) {
			progressHtml = `<div class="translation-progress-bar translation-progress-complete">
                    <div class="translation-progress-label">${escapeHtml(i18n.t("translation.complete_fields", { filled: progress.filled, total: progress.total }))}</div>
                </div>`;
		}
		progressHtml += window.TranslationUX.renderMissingFieldsIndicator(
			page?.content ?? {},
			formSchema,
		);
		return progressHtml;
	}

	// The editor header; the gated actions are their own renderers — history
	// and delete are shared with the block editor, byte for byte (QUALITY-64).
	function pageBlueprintHeaderHtml(page) {
		return `
                <div class="editor-container">
                    <div class="editor-header">
                        <button class="btn btn-outline" data-action="router.navigate" data-params='{"url":"/pages"}'>${i18n.t("page.back")}</button>
                        <div class="editor-header-actions">
                            <span class="autosave-status" id="autosave-status" role="status" aria-live="polite"></span>
                            ${pageBlueprintFieldsButtonHtml(page)}
                            ${pageHistoryButtonHtml(page)}
                            ${pageDeleteButtonHtml(page)}
${renderPageDeleteTranslationButton(page)}
                            <button class="btn btn-success" id="save-page-btn">${i18n.t("page.save_now")}</button>
                        </div>
                    </div>`;
	}

	function pageBlueprintFieldsButtonHtml(page) {
		if (!(page && store.can("page.blueprint") && !store.isManaged())) return "";
		return `<button class="btn btn-outline" data-action="openPageBlueprintEditor" data-params='{"raw":"${escapeHtml(page.slug)}"}' title="${i18n.t("page.fields_title")}">
                                ${icon("list-plus", 14)}
                                ${i18n.t("page.fields")}
                            </button>`;
	}

	function pageHistoryButtonHtml(page) {
		if (!page) return "";
		return `<button class="btn btn-outline" data-action="openPageRevisionHistory" data-params='{"raw":"${escapeHtml(page.slug)}"}' title="${i18n.t("page.history")}">
                                ${icon("rotate-ccw", 14)}
                                ${i18n.t("page.history")}
                            </button>`;
	}

	function pageDeleteButtonHtml(page) {
		if (!(page && store.can("page.delete"))) return "";
		return `<button class="btn btn-outline btn-danger" data-action="deletePage" data-params='{"raw":"${escapeHtml(page.slug)}"}' title="${escapeHtml(i18n.t("page.delete"))}">
                                ${icon("trash-2", 14)}
                                ${i18n.t("page.delete")}
                            </button>`;
	}

	function pageBlueprintBodyHtml(page, fieldsHtml, progressHtml, sourcePanelHtml) {
		return `
                    ${page ? renderPageLocaleTabs(page) : ""}
                    ${progressHtml}
                    ${sourcePanelHtml}

                    <form id="entry-form" class="form-stack">
                        <div class="editor-field">
                            <label for="page-slug">Slug</label>
                            <input type="text" id="page-slug" value="${escapeHtml(page?.slug || "")}" readonly>
                        </div>
                        ${fieldsHtml}
                    </form>
                </div>`;
	}

	function wireBlueprintPageForm(formSchema, page) {
		document
			.getElementById("save-page-btn")
			.addEventListener("click", () => savePage());
		// Replaces the old inline onsubmit="return false" (CSP blocks inline
		// handlers) — without this, pressing Enter in a field would submit
		// the form natively and reload the page.
		document
			.getElementById("entry-form")
			?.addEventListener("submit", (e) => e.preventDefault());
		// Blueprint pages can contain blocks fields — without this they
		// render as an empty box (entries do the same call in their routes).
		initAllEntryBlockFields();
		// Collapsible sections (PANELUI-06): scope by page so each page
		// keeps its own open/closed state across visits.
		window.FormSections?.enhance(
			document.getElementById("entry-form"),
			`page:${page?.slug || "new"}`,
		);
		// Conditional fields (v1.3 TASK-06) — page blueprints carry `if:`
		// the same way collections do.
		window.FieldConditions?.enhance(
			document.getElementById("entry-form"),
			formSchema,
		);
	}

	// The existing hardcoded block editor — unchanged.
	function renderBlockPageEditor(page) {
		initPageBlockState(page);
		const slug = page?.slug || "";
		const title = page?.content?.title || page?.title || "";
		const subtitle = page?.content?.subtitle || "";
		const tmpl = page?.template || "default";
		const templateOptions = pageTemplateOptionsHtml(page);

		contentArea.innerHTML =
			"\n" +
			pageBlockHeaderHtml(page) +
			pageBlockBodyHtml(page, slug, title, subtitle, tmpl, templateOptions);

		document
			.getElementById("save-page-btn")
			.addEventListener("click", () => savePage());
		_renderBlockList("__page__", _blockEditors["__page__"]);
	}

	// The block editor's page state: fresh list, stored blocks, legacy
	// plain-content migration into a single text block.
	function initPageBlockState(page) {
		_blockEditors["__page__"] = _makeBlockState("block-list");
		const rawBlocks = page?.content?.blocks;
		if (rawBlocks) {
			try {
				_blockEditors["__page__"].blocks = JSON.parse(rawBlocks);
			} catch {}
		}
		// Migrate legacy plain-content page to a single text block
		if (_blockEditors["__page__"].blocks.length === 0) {
			const legacy = page?.content?.content || "";
			if (legacy.trim())
				_blockEditors["__page__"].blocks = [
					{ id: genBlockId(), type: "text", content: legacy },
				];
		}
	}

	function pageTemplateOptionsHtml(page) {
		const templates = store.get("siteConfig")?.templates || {};
		return Object.entries(templates)
			.map(
				([k, v]) =>
					`<option value="${escapeHtml(k)}" ${page?.template === k ? "selected" : ""}>${escapeHtml(v)}</option>`,
			)
			.join("");
	}

	function pageBlockHeaderHtml(page) {
		return `
                <div class="editor-container block-page-editor">
                    <div class="editor-header">
                        <button class="btn btn-outline" data-action="router.navigate" data-params='{"url":"/pages"}'>${i18n.t("page.back")}</button>
                        <div class="editor-header-actions">
                            <span class="autosave-status autosave-idle" id="autosave-status" role="status" aria-live="polite"></span>
                            <button type="button" class="btn btn-outline btn-preview-toggle" id="preview-toggle-btn-__page__" data-action="toggleBlockPreview" data-params='{"raw":"__page__"}'>
                                ${icon("eye", 15)} ${escapeHtml(i18n.t("block.preview"))}
                            </button>
                            ${pageHistoryButtonHtml(page)}
                            ${pageDeleteButtonHtml(page)}
${renderPageDeleteTranslationButton(page)}
                            <button class="btn btn-success" id="save-page-btn">${i18n.t("page.save_now")}</button>
                        </div>
                    </div>`;
	}

	// The blank line before the preview area is template text — kept exactly.
	function pageBlockBodyHtml(page, slug, title, subtitle, tmpl, templateOptions) {
		return `
                    ${page ? renderPageLocaleTabs(page) : ""}

                    <div class="editor-fields">
                        <div class="editor-field">
                            <label for="page-slug">Slug</label>
                            <input type="text" id="page-slug" value="${escapeHtml(slug)}" ${page ? "readonly" : ""} placeholder="${i18n.t("page.slug_placeholder")}">
                        </div>
                        <div class="editor-field">
                            <label for="field-title">${i18n.t("page.title_field")}</label>
                            <input type="text" id="field-title" value="${escapeHtml(title)}" placeholder="${i18n.t("page.title_placeholder")}">
                        </div>
                        <div class="editor-field">
                            <label for="field-subtitle">${i18n.t("page.subtitle_field")}</label>
                            <input type="text" id="field-subtitle" value="${escapeHtml(subtitle)}" placeholder="${i18n.t("page.subtitle_placeholder")}">
                        </div>
                        <div class="editor-field">
                            <label for="page-template">Template</label>
                            <select id="page-template">
                                <option value="default" ${tmpl === "default" ? "selected" : ""}>Default</option>
                                ${templateOptions}
                            </select>
                        </div>
                    </div>
` + blockPreviewAreaHtml() + `
                </div>`;
	}

	function blockPreviewAreaHtml() {
		return `
                    <div class="block-editor-with-preview" id="editor-area-__page__">
                        <div class="block-editor-pane">
                            <div class="block-list" id="block-list"></div>
                        </div>
                        <div class="block-preview-pane" id="block-preview-pane-__page__" style="display:none">
                            <div class="block-preview-toolbar">
                                <span class="block-preview-label">${icon("eye", 14)} ${escapeHtml(i18n.t("block.preview"))}</span>
                                <div class="preview-width-toggles">
                                    <button type="button" class="preview-width-btn active" data-width="desktop" data-action="setPreviewWidth" data-params='{"editorKey":"__page__","width":"desktop"}' title="${escapeHtml(i18n.t("block.preview_desktop"))}">
                                        ${icon("monitor", 14)}
                                    </button>
                                    <button type="button" class="preview-width-btn" data-width="mobile" data-action="setPreviewWidth" data-params='{"editorKey":"__page__","width":"mobile"}' title="${escapeHtml(i18n.t("block.preview_mobile"))}">
                                        ${icon("smartphone", 14)}
                                    </button>
                                </div>
                            </div>
                            <div class="block-preview-scroll">
                                <div class="block-preview-content" id="block-preview-content-__page__">
                                    <p class="preview-empty-state">${escapeHtml(i18n.t("block.preview_empty"))}</p>
                                </div>
                            </div>
                        </div>
                    </div>`;
	}

	/**
	 * Render locale tabs for page editor.
	 */
	function renderPageDeleteTranslationButton(page) {
		if (!page || !store.can("page.delete")) return "";
		const currentLocale = store.get("currentLocale");
		const defaultLocale = store.get("defaultLocale") || "en";
		if (!currentLocale || currentLocale === defaultLocale) return "";
		const trans = page.translations?.[currentLocale];
		const exists = trans === true || trans?.exists === true;
		if (!exists) return "";
		const label = escapeHtml(i18n.t("translation.delete"));
		return `<button class="btn btn-outline btn-delete-translation" data-action="deletePageTranslation" data-params='{"raw":"${escapeHtml(page.slug)}"}' title="${label}">${icon("trash-2", 14)} ${label}</button>`;
	}

	function renderPageLocaleTabs(page) {
		const locales = store.get("availableLocales") || [];
		if (locales.length <= 1) return "";

		const translations = page.translations || {};
		const currentLocale = store.get("currentLocale") || page.locale || "en";

		let tabsHtml = '<div class="locale-tabs">';
		tabsHtml += `<span class="locale-tabs-label">${escapeHtml(i18n.t("locale.tabs_label"))}</span>`;
		tabsHtml += '<div class="locale-tabs-list">';
		locales.forEach((locale) => {
			tabsHtml += pageLocaleTabHtml(page, translations, currentLocale, locale);
		});
		tabsHtml += "</div></div>";
		return tabsHtml;
	}

	// One locale tab (QUALITY-64 split).
	// Missing translations go through the confirm-and-create flow,
	// same as entry locale tabs — a bare setLocale() would silently
	// re-render the default-locale content and look like a no-op.
	function pageLocaleTabHtml(page, translations, currentLocale, locale) {
		const trans = translations[locale.code] || {};
			const exists = trans.exists === true;
			const isActive = locale.code === currentLocale;
			const statusClass = exists ? "translated" : "missing";
			const indicator = exists ? "●" : "○";
			const statusText = exists
				? i18n.t("locale.status_translated")
				: i18n.t("locale.status_missing");
			// Visible label — the hollow dot alone reads as decorative, not a state.
			const tabProgress = exists
				? ""
				: `<span class="locale-tab-progress">${escapeHtml(i18n.t("locale.status_missing"))}</span>`;

			// Missing translations go through the confirm-and-create flow,
			// same as entry locale tabs — a bare setLocale() would silently
			// re-render the default-locale content and look like a no-op.
			const localeAction = exists
				? "switchPageToLocale"
				: "switchPageToLocaleWithCreate";

			return `<button class="locale-tab ${statusClass} ${isActive ? "active" : ""}"
                data-action="${localeAction}" data-params='{"pageSlug":"${escapeHtml(page.slug)}","code":"${locale.code}"}'
                title="${escapeHtml(locale.name)} (${locale.code}) - ${escapeHtml(statusText)}">
                <span class="locale-tab-indicator">${indicator}</span>
                <span class="locale-tab-name">${escapeHtml(locale.name)}</span>
                ${tabProgress}
            </button>`;
	}

	// ── Live Preview ─────────────────────────────────────────────────────────

	const _previewTimers = {};
	const _autosaveTimers = {};
	// Decision 0063 § 2: the pause flag is store state (autosavePaused) —
	// this local remembers whether a pause was ever seen, so the resume only
	// resets the status after a real pause (a normal save must not wipe the
	// "✓ saved" display).
	let _sawAutosavePause = false;

	function _updatePreview(editorKey) {
		const state = _blockEditors[editorKey];
		const el = document.getElementById(`block-preview-content-${editorKey}`);
		if (!el || !state) return;
		_collectFromDom(state);
		el.innerHTML = state.blocks.length
			? `<div class="blocks-content">${blocksToHtml(state.blocks)}</div>`
			: `<p class="preview-empty-state">${escapeHtml(i18n.t("block.preview_no_content"))}</p>`;
	}

	function _schedulePreviewUpdate(editorKey) {
		clearTimeout(_previewTimers[editorKey]);
		_previewTimers[editorKey] = setTimeout(() => _updatePreview(editorKey), 200);
	}

	const toggleBlockPreview = (editorKey) => {
		const pane = document.getElementById(`block-preview-pane-${editorKey}`);
		const area = document.getElementById(`editor-area-${editorKey}`);
		const btn = document.getElementById(`preview-toggle-btn-${editorKey}`);
		if (!pane) return;
		const willShow = pane.style.display === "none";
		pane.style.display = willShow ? "" : "none";
		area?.classList.toggle("preview-active", willShow);
		btn?.classList.toggle("active", willShow);
		btn?.setAttribute("aria-expanded", willShow ? "true" : "false");
		if (willShow) _updatePreview(editorKey);
	};
	const setPreviewWidth = (editorKey, width, btn) => {
		const content = document.getElementById(`block-preview-content-${editorKey}`);
		if (content) content.style.maxWidth = width === "mobile" ? "375px" : "";
		btn
			?.closest(".preview-width-toggles")
			?.querySelectorAll(".preview-width-btn")
			?.forEach((b) => {
				b.classList.toggle("active", b === btn);
			});
	};

	// ── Autosave ─────────────────────────────────────────────────────────────

	function _setAutosaveStatus(status) {
		const el = document.getElementById("autosave-status");
		if (!el) return;
		const map = {
			idle: { text: i18n.t("autosave.idle"), cls: "idle" },
			pending: { text: i18n.t("autosave.pending"), cls: "pending" },
			saving: { text: i18n.t("autosave.saving"), cls: "saving" },
			saved: {
				text:
					"✓ " +
					new Date().toLocaleTimeString(i18n.getLocale(), {
						hour: "2-digit",
						minute: "2-digit",
					}),
				cls: "saved",
			},
			error: { text: "✗ " + i18n.t("autosave.error"), cls: "error" },
			conflict: {
				text: "⚠ " + i18n.t("autosave.conflict"),
				cls: "conflict",
			},
		};
		const s = map[status] || map.idle;
		el.textContent = s.text;
		el.className = `autosave-status autosave-${s.cls}`;
	}

	function _scheduleAutosave(editorKey) {
		// While a conflict is unresolved, edits do not restart the timer —
		// the status keeps saying "paused" (0063 § 2).
		if (store.get("autosavePaused")) {
			_setAutosaveStatus("conflict");
			return;
		}
		_setAutosaveStatus("pending");
		clearTimeout(_autosaveTimers[editorKey]);
		_autosaveTimers[editorKey] = setTimeout(async () => {
			_setAutosaveStatus("saving");
			try {
				if (editorKey === "__page__") {
					await savePage({ silent: true });
				}
				// Entry autosave is handled inline in the entry form.
				// A save that hit a conflict (0063) resolved through the dialog
				// and paused autosave — the conflict status stands, "saved" must
				// not overwrite it.
				if (!store.get("autosavePaused")) {
					_setAutosaveStatus("saved");
				}
			} catch {
				_setAutosaveStatus("error");
			}
		}, 2000);
	}
	return {
		renderPageEditor,
		schedulePreviewUpdate: _schedulePreviewUpdate,
		scheduleAutosave: _scheduleAutosave,
	};

})();
