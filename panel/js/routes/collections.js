/**
 * The collection route group (QUALITY-02, route wave, task #7).
 *
 * Moved verbatim out of the app.js IIFE (region 6001-6510, six registrations)
 * on 2026-12-06. register(router, ctx) — same pattern as routes/files.js,
 * routes/site.js and routes/trash.js: no build step, the module is loaded
 * with a dynamic import() awaited inside initRoutes(), and the panel CSP
 * (script-src 'self' 'nonce-…') covers the same-origin module fetch.
 *
 * QUALITY-64 (2026-12-14, assessment F32): the 568-line register() body
 * became the registration seam it was meant to be — six registrations in
 * source order — and the six handler bodies became named module functions,
 * with the entry-table/badge/slug/form wiring split into named renderers so
 * every body sits under the js-code-length limit (three ratchet rows gone).
 * The bodies moved verbatim — the old destructured closure names now
 * resolve through ctx at the top of each body; the template literals carry
 * their original whitespace, byte for byte.
 *
 * Seam decisions:
 * - The renderers the handlers delegate to (renderCollectionCard,
 *   renderBlueprintEditor, renderCollectionTranslationOverview) and the
 *   app.js module-scope functions they call (generateSlug,
 *   updateBulkActionBar, …) stay in app.js — they are shared with window
 *   actions and other routes — and arrive injected via ctx.
 *   GODFILE-22 stage 3 (issue #164): updateBulkActionBar moved to
 *   components/bulkOperations.js with the FileArea mass — the ctx entry
 *   stays bare and resolves through the module's window publication at
 *   ctx-construction time (the stage-2 imagePreviewSrc precedent).
 * - api, TranslationUX and saveEntry are window globals (api.js sets
 *   window.api; app.js assigns window.saveEntry) — bare references, resolved
 *   at call time exactly as in app.js.
 * - _slugManuallyEdited (old app.js:3712) moved into register() with the two
 *   entry handlers that own it, and out to module scope with QUALITY-64: the
 *   module is a singleton per page load and register() runs once per
 *   initRoutes, so both handlers keep sharing one flag — the same semantics
 *   the IIFE scope gave them.
 *
 * Characterized by tests/panelCollectionsRoutes.test.js, written against this
 * seam before the move; the spec compiles the whole module and still drives
 * the real seam, register(router, ctx).
 */

// Moved with the two entry handlers that own it (old app.js:3712).
let _slugManuallyEdited = false;

export function register(router, ctx) {
	router.register("/collections", () => renderCollectionsIndex(ctx));
	router.register("/collections/:name", ({ name }) => renderCollectionDetail(ctx, name));
	router.register("/collections/:name/entries/new", ({ name }) => renderNewEntryForm(ctx, name));
	router.register("/collections/:name/entries/:entryId", ({ name, entryId }) => renderEntryFormRoute(ctx, name, entryId));
	router.register("/collections/:name/blueprint", ({ name }) => renderBlueprintRoute(ctx, name));
	router.register("/collections/:name/translations", ({ name }) => renderCollectionTranslationsRoute(ctx, name));
}

// ── Collection Routes ────────────────────────────────────

// The denial face the five guarded handlers each carried inline.
function denyAccess(ctx, message) {
	ctx.pageTitle.textContent = ctx.i18n.t("page.access_denied");
	ctx.contentArea.innerHTML = `<p class="text-center">${message}</p>`;
}

// The two load-failure faces of the index handler: the load throwing, or the
// store carrying an error after it. hideLoading keeps its old call position.
function collectionsLoadFailureHtml(ctx, errorText) {
	return `<div class="alert alert-error">${ctx.escapeHtml(ctx.i18n.t("error.failed_load_collections", { error: errorText }))}</div>`;
}

async function loadCollectionsOrShowError(ctx) {
	try {
		await ctx.store.loadCollections();
	} catch (err) {
		ctx.hideLoading();
		ctx.contentArea.innerHTML = collectionsLoadFailureHtml(ctx, err.message);
		return false;
	}
	const error = ctx.store.get("error");
	if (error) {
		ctx.hideLoading();
		ctx.contentArea.innerHTML = collectionsLoadFailureHtml(ctx, error);
		return false;
	}
	return true;
}

// T4-3: Load collection translation coverage data
async function loadCollectionCoverageMap() {
	const collectionCoverageMap = {};
	try {
		const coverageRes = await api.getCollectionCoverage();
		if (coverageRes?.success && coverageRes.data?.items) {
			for (const item of coverageRes.data.items) {
				collectionCoverageMap[item.name] = item;
			}
		}
	} catch {
		// Non-critical — badge will just not show
	}
	return collectionCoverageMap;
}

function collectionsIndexHeaderHtml(ctx, count) {
	const { store, i18n, escapeHtml } = ctx;
	return `
            <div class="page-list-header">
                <h3 data-i18n="heading.all_collections" data-i18n-params='{"count":${count}}'>${escapeHtml(i18n.t("heading.all_collections", { count }))}</h3>
                ${store.can("collection.create") && !store.isManaged() ? `<button class="btn btn-primary" data-action="showCreateCollectionModal">${escapeHtml(i18n.t("collection.new_collection"))}</button>` : ""}
            </div>
            <div class="collection-grid">`;
}

function collectionsEmptyStateHtml(ctx) {
	const { i18n, escapeHtml, icon } = ctx;
	return `
                <div class="empty-state">
                    ${icon("align-justify", 48)}
                    <h3 data-i18n="heading.no_collections">${escapeHtml(i18n.t("heading.no_collections"))}</h3>
                    <p data-i18n="heading.no_collections_desc">${escapeHtml(i18n.t("heading.no_collections_desc"))}</p>
                </div>`;
}

function collectionCardsHtml(ctx, collections, coverageMap) {
	let html = "";
	collections.forEach((col) => {
		const coverage = coverageMap[col.name] || null;
		html += ctx.renderCollectionCard(col, { mode: "collection", coverage });
	});
	return html;
}

async function renderCollectionsIndex(ctx) {
	if (!ctx.store.can("collection.view")) {
		denyAccess(ctx, "You do not have permission to view collections.");
		return;
	}
	ctx.setActiveNav("collections");
	ctx.pageTitle.textContent = ctx.i18n.t("panel.collections");
	ctx.setBreadcrumbs([]);
	ctx.showLoading();
	if (!(await loadCollectionsOrShowError(ctx))) {
		return;
	}
	const collections = ctx.store.get("collections") || [];
	const collectionCoverageMap = await loadCollectionCoverageMap();
	let html = collectionsIndexHeaderHtml(ctx, collections.length);
	if (collections.length === 0) {
		html += collectionsEmptyStateHtml(ctx);
	} else {
		html += collectionCardsHtml(ctx, collections, collectionCoverageMap);
	}
	html += "</div>";
	ctx.safeRender(ctx.contentArea, html);
	ctx.hideLoading();
}

// The old renderTranslationsColumnHeader arrow of the collection handler.
function translationsColumnHeaderHtml(ctx, locales) {
	if (locales.length <= 1) return "";
	return `<th>${ctx.escapeHtml(ctx.i18n.t("translations"))}</th>`;
}

// The old renderTranslationsBadges arrow (QUALITY-64 split: one badge each).
function translationBadgesHtml(ctx, name, locales, entry) {
	if (locales.length <= 1) return "";
	return (
		'<div class="translation-badges">' +
		locales
			.map((locale) => translationBadgeHtml(ctx, name, entry, locale))
			.join("") +
		"</div>"
	);
}

function translationBadgeHtml(ctx, name, entry, locale) {
	const { escapeHtml, i18n } = ctx;
	const translations = entry.translations || {};
	const trans = translations[locale.code] || {};
	const exists = trans.exists === true;
	const isOutdated = trans.is_outdated === true;
	const pct = trans.completion_percent ?? 0;
	const label = `${locale.name} (${locale.code})`;
	let indicator, badgeClass, statusText;
	if (isOutdated) {
		indicator = "⚠";
		badgeClass = "outdated";
		statusText = `${label} — ${i18n.t("locale.status_outdated")}`;
	} else if (exists && pct === 100) {
		indicator = "●";
		badgeClass = "translated";
		statusText = `${label} — ${i18n.t("locale.status_translated")}`;
	} else if (exists && pct > 0) {
		indicator = "◆";
		badgeClass = "in-progress";
		statusText = `${label} — ${i18n.t("translation.percent_complete", { pct })}`;
	} else {
		indicator = "○";
		badgeClass = "missing";
		statusText = `${label} — ${i18n.t("locale.status_missing")}`;
	}
	return `<span class="translation-badge ${badgeClass}" title="${escapeHtml(statusText)}" data-action="switchEntryLocale" data-params='{"collectionName":"${escapeHtml(name)}","entryId":"${escapeHtml(entry.base_id || entry.slug || entry.id || "")}","targetLocale":"${locale.code}"}'>${indicator}</span>`;
}

// The old renderEntriesTable arrow (QUALITY-64 split: one row each, the
// actions cell carried by its own renderer).
function entryRowActionsHtml(ctx, name, entryId) {
	const { store, i18n, escapeHtml, icon } = ctx;
	return `
                        <td>
                            <div class="page-actions">
                                ${store.can("entry.edit") ? `<a href="#/collections/${escapeHtml(name)}/entries/${escapeHtml(entryId)}" class="btn btn-sm btn-outline">${escapeHtml(i18n.t("action.edit"))}</a>` : ""}
                                ${
																																	store.can("entry.create")
																																		? `<button class="btn btn-sm btn-outline btn-duplicate" data-action="duplicateEntry" data-params='{"collectionName":"${escapeHtml(name)}","entryId":"${escapeHtml(entryId)}"}' title="${escapeHtml(i18n.t("action.duplicate"))}">
                                    ${icon("copy", 14)}
                                </button>`
																																		: ""
																																}
                                ${store.can("entry.delete") ? `<button class="btn btn-sm btn-danger" data-action="deleteEntry" data-params='{"collectionName":"${escapeHtml(name)}","entryId":"${escapeHtml(entryId)}"}'>${escapeHtml(i18n.t("action.delete"))}</button>` : ""}
                            </div>
                        </td>`;
}

function entryRowHtml(ctx, name, locales, entry) {
	const { store, i18n, escapeHtml, icon, imagePreviewSrc } = ctx;
	const title = entry.title || entry.slug || "Untitled";
	const date = entry.date || "";
	const status = entry.status || "draft";
	const entryId = entry.base_id || entry.slug || entry.id || "";
	const thumbSrc = imagePreviewSrc(entry.image || "");
	const thumbHtml = thumbSrc
		? `<img class="entry-thumb" src="${escapeHtml(thumbSrc)}" alt="" loading="lazy">`
		: "";
	return `
                    <tr>
                        <td><input type="checkbox" class="entry-checkbox" data-entry-id="${escapeHtml(entryId)}" data-action-change="entryCheckboxChanged" data-params='{"raw":"${escapeHtml(entryId)}"}' aria-label="${escapeHtml(i18n.t("bulk.select_entry", { id: entryId }))}"></td>
                        <td>
                            ${thumbHtml}<a href="#/collections/${escapeHtml(name)}/entries/${escapeHtml(entryId)}" class="page-title-link">${escapeHtml(title)}</a>
                        </td>
                        <td>${escapeHtml(date)}</td>
                        <td><span class="entry-status ${escapeHtml(status)}">${escapeHtml(status)}</span>${
							status === "scheduled" && entry.fields?.publish_at
								? ` <span class="entry-next-fire">${escapeHtml(
										i18n.t("entry.scheduled_for", { time: entry.fields.publish_at }),
									)}</span>`
								: ""
						}</td>
                        ${locales.length > 1 ? `<td>${translationBadgesHtml(ctx, name, locales, entry)}</td>` : ""}
                        ${entryRowActionsHtml(ctx, name, entryId)}
                    </tr>`;
}

function entryTableBodyHtml(ctx, name, locales) {
	const { store, i18n, escapeHtml } = ctx;
	const entriesList = store.get("entries") || [];
	const colspan = 5 + (locales.length > 1 ? 1 : 0);
	if (entriesList.length === 0) {
		return `<tr><td colspan="${colspan}" class="text-center">${escapeHtml(i18n.t("collection.no_entries"))}</td></tr>`;
	}
	let tableHtml = "";
	entriesList.forEach((entry) => {
		tableHtml += entryRowHtml(ctx, name, locales, entry);
	});
	return tableHtml;
}

function collectionDetailHeaderHtml(ctx, name, collection, locales) {
	const { store, i18n, escapeHtml, icon } = ctx;
	return `
            <div class="page-list-header">
                <div>
                    <button class="btn btn-outline" data-action="router.navigate" data-params='{"url":"/collections"}'>${escapeHtml(i18n.t("collection.back_to_collections"))}</button>
                    <h3 style="display:inline;margin-left:var(--space-16px);">${escapeHtml(collection.name || name)}</h3>
                </div>
                <div style="display:flex;gap:var(--space-8px);align-items:center;">
                    ${
																					store.can("collection.edit")
																						? `<a href="#/collections/${escapeHtml(name)}/blueprint" class="btn btn-outline">
                        ${icon("align-justify", 14)}
                        ${escapeHtml(i18n.t("collection.blueprint_link"))}
                    </a>`
																						: ""
																				}
                    ${locales.length > 1 && store.can("collection.view") ? `<a href="#/collections/${escapeHtml(name)}/translations" class="btn btn-outline">${escapeHtml(i18n.t("translations"))}</a>` : ""}
                    ${store.can("entry.create") && !collection.isGlobals ? `<a href="#/collections/${escapeHtml(name)}/entries/new" class="btn btn-primary">${escapeHtml(i18n.t("collection.new_entry"))}</a>` : ""}
                    <select class="sort-select" id="entry-sort-select" data-action-change="entrySortChanged" data-params='{"raw":"${escapeHtml(name)}"}'>
                        <option value="date-desc">${escapeHtml(i18n.t("entry.sort.date_desc"))}</option>
                        <option value="date-asc">${escapeHtml(i18n.t("entry.sort.date_asc"))}</option>
                        <option value="title-asc">${escapeHtml(i18n.t("entry.sort.title_asc"))}</option>
                        <option value="title-desc">${escapeHtml(i18n.t("entry.sort.title_desc"))}</option>
                        <option value="status-asc">${escapeHtml(i18n.t("entry.sort.status_asc"))}</option>
                        <option value="status-desc">${escapeHtml(i18n.t("entry.sort.status_desc"))}</option>
                    </select>
                </div>
            </div>`;
}

function entryTableHtml(ctx, name, locales) {
	const { i18n, escapeHtml } = ctx;
	return `
            <div class="table-scroll-wrapper">
            <table class="entry-table">
                <thead>
                    <tr>
                        <th style="width:36px;"><input type="checkbox" id="select-all-entries" data-action-change="selectAllEntriesChanged" aria-label="${escapeHtml(i18n.t("bulk.select_all"))}"></th>
                        <th>${escapeHtml(i18n.t("table.title"))}</th>
                        <th>${escapeHtml(i18n.t("table.date"))}</th>
                        <th>${escapeHtml(i18n.t("table.status"))}</th>
                        ${translationsColumnHeaderHtml(ctx, locales)}
                        <th>${escapeHtml(i18n.t("table.actions"))}</th>
                    </tr>
                </thead>
                <tbody id="entries-tbody">
                    ${entryTableBodyHtml(ctx, name, locales)}
                </tbody>
            </table>
            </div>`;
}

async function renderCollectionDetail(ctx, name) {
	if (!ctx.store.can("collection.view")) {
		denyAccess(ctx, "You do not have permission to view collections.");
		return;
	}
	ctx.setActiveNav("collections");
	ctx.pageTitle.textContent = ctx.i18n.t("panel.collections");
	ctx.setBreadcrumbs([
		{ label: "Collections", href: "/collections" },
		{ label: name },
	]);
	// Load collection data and available locales in parallel
	await Promise.all([ctx.store.loadCollection(name), ctx.store.loadLocales()]);
	const collection = ctx.store.get("currentCollection") || {};
	// eslint-disable-next-line @typescript-eslint/no-unused-vars
	const _entries = ctx.store.get("entries") || [];
	// eslint-disable-next-line @typescript-eslint/no-unused-vars
	const _blueprint = ctx.store.get("collectionBlueprint") || {};
	// reset bulk selection state
	ctx.store.set("selectedEntries", [], { silent: true });
	const locales = ctx.store.get("availableLocales") || [];
	let html = collectionDetailHeaderHtml(ctx, name, collection, locales);
	html += entryTableHtml(ctx, name, locales);
	// bulk action bar placeholder
	html += '<div class="bulk-entry-actions" id="bulk-entry-actions"></div>';
	ctx.safeRender(ctx.contentArea, html);
	ctx.hideLoading();
	ctx.updateBulkActionBar();
}

// The three-level trail the four below-list routes each built inline.
function collectionTrail(ctx, name, lastLabel) {
	ctx.setBreadcrumbs([
		{ label: "Collections", href: "/collections" },
		{ label: name, href: `/collections/${name}` },
		{ label: lastLabel },
	]);
}

function showGlobalsSingletonNotice(ctx) {
	const { i18n, escapeHtml } = ctx;
	ctx.contentArea.innerHTML = `
				<div class="empty-state">
					<p>${escapeHtml(i18n.t("globals.singleton_notice"))}</p>
					<a href="#/globals" class="btn btn-primary">${escapeHtml(i18n.t("globals.edit_in_globals"))}</a>
				</div>`;
}

// initAllEntryBlockFields + the two enhance passes both entry editors run.
function enhanceEntryForm(ctx, formSchema, sectionKey) {
	ctx.initAllEntryBlockFields();
	window.FormSections?.enhance(
		document.getElementById("entry-form"),
		sectionKey,
	);
	// Conditional fields (v1.3 TASK-06): hide/disable what the save path
	// would strip — same conditions, same semantics, evaluated live.
	window.FieldConditions?.enhance(
		document.getElementById("entry-form"),
		formSchema,
	);
}

// Slug auto-generation from title field (both entry editors).
// For an EXISTING entry the slug is already established and drives the
// filename (and the entry's URL/ID). Auto-regenerating it from the title
// on every keystroke would silently rename the file on save — orphaning
// locale translation files and breaking permalinks. So the edit editor
// starts with the slug treated as manually set (initialManual), and only a
// still-empty slug reopens auto-generation (allowEmptyRegenerate).
function wireSlugAutoGeneration(ctx, initialManual, allowEmptyRegenerate) {
	_slugManuallyEdited = initialManual;
	const titleField = document.getElementById("field-title");
	const slugField = document.getElementById("field-slug");
	if (titleField && slugField) {
		// If the entry somehow has no slug yet, allow auto-generation until
		// the user touches the slug field.
		if (allowEmptyRegenerate && slugField.value.trim() === "") {
			_slugManuallyEdited = false;
		}
		// Track manual edits to slug field
		slugField.addEventListener("focus", () => {
			_slugManuallyEdited = true;
		});
		slugField.addEventListener("input", () => {
			_slugManuallyEdited = true;
		});
		// Auto-generate slug from title
		titleField.addEventListener("input", () => {
			if (!_slugManuallyEdited) {
				slugField.value = ctx.generateSlug(titleField.value);
			}
		});
	}
}

// Save-button wiring + the CSP submit guard + the form snapshot, shared by
// both entry editors.
function wireEntryFormSave(ctx, name, saveId) {
	document
		.getElementById("save-entry-btn")
		?.addEventListener("click", () => saveEntry(name, saveId));
	// Replaces the old inline onsubmit="return false" (CSP blocks inline
	// handlers) — without this, pressing Enter in a field would submit the
	// form natively and reload the page.
	document
		.getElementById("entry-form")
		?.addEventListener("submit", (e) => e.preventDefault());
	ctx.captureFormSnapshot();
}

async function renderNewEntryForm(ctx, name) {
	if (!ctx.store.can("entry.create")) {
		denyAccess(ctx, "You do not have permission to create entries.");
		return;
	}
	ctx.setActiveNav("collections");
	ctx.pageTitle.textContent = ctx.i18n.t("panel.collections");
	collectionTrail(ctx, name, "New Entry");
	await ctx.store.loadCollection(name);
	// A globals collection is a singleton: it cannot be created from the
	// list. Its single entry is edited under Globals.
	const _newEntryCol = ctx.store.get("currentCollection");
	if (_newEntryCol && _newEntryCol.isGlobals) {
		showGlobalsSingletonNotice(ctx);
		return;
	}
	const formSchema = ctx.store.get("collectionFormSchema") || {};
	ctx.contentArea.innerHTML = TranslationUX.renderEntryForm(
		formSchema,
		null,
		name,
		"",
	);
	enhanceEntryForm(ctx, formSchema, `entry:${name}:new`);
	wireSlugAutoGeneration(ctx, false, false);
	wireEntryFormSave(ctx, name, "");
}

function showEntryLocaleNotice(ctx, name, entryId) {
	const { store, i18n, escapeHtml } = ctx;
	const currentLocale = store.get("currentLocale") || "en";
	ctx.contentArea.innerHTML = `
                <div class="empty-state">
                    <p>${escapeHtml(i18n.t("translation.none_for_locale", { locale: currentLocale }))}</p>
                    ${store.can("entry.create") ? `<button class="btn btn-primary" data-action="createEntryTranslationFromEditor" data-params='{"collectionName":"${escapeHtml(name)}","entryId":"${escapeHtml(entryId)}","targetLocale":"${escapeHtml(currentLocale)}"}'>${escapeHtml(i18n.t("translation.create"))}</button>` : ""}
                </div>`;
}

function showCopyDefaultButton(ctx) {
	// Show "Copy from Default" button when editing a non-default locale translation
	const currentLocale = ctx.store.get("currentLocale");
	const defaultLocale = ctx.store.get("defaultLocale") || "en";
	const copyBtn = document.getElementById("copy-default-btn");
	if (copyBtn && currentLocale && currentLocale !== defaultLocale) {
		copyBtn.style.display = "inline-block";
	}
}

// Show/hide source reference panel for translations
function showTranslationSourcePanel(ctx) {
	const currentLocale = ctx.store.get("currentLocale");
	const defaultLocale = ctx.store.get("defaultLocale") || "en";
	const sourcePanel = document.getElementById("translation-source-panel");
	if (sourcePanel) {
		const hasDefaultEntry =
			ctx.store.get("defaultEntry") !== null &&
			ctx.store.get("defaultEntry") !== undefined;
		if (currentLocale && currentLocale !== defaultLocale && hasDefaultEntry) {
			sourcePanel.style.display = "";
			// Auto-expand on first load
			sourcePanel.classList.remove("collapsed");
			const toggle = sourcePanel.querySelector(".translation-source-toggle");
			const fields = sourcePanel.querySelector(".translation-source-fields");
			if (toggle) toggle.textContent = "▼";
			if (fields) fields.style.display = "";
		} else {
			sourcePanel.style.display = "none";
		}
	}
}

// The entry editor face of /collections/:name/entries/:entryId — everything
// that runs once the entry itself is loaded.
function renderEntryEditor(ctx, name, entryId, formSchema, entry) {
	ctx.contentArea.innerHTML = TranslationUX.renderEntryForm(
		formSchema,
		entry,
		name,
		entryId,
	);
	enhanceEntryForm(ctx, formSchema, `entry:${name}:${entryId}`);
	// EDT-01 (Decision 0074): the editor claims what it opens.
	// Presence only — the save path does not know this call exists.
	window.EditPresence?.open(
		"entry",
		entryId,
		{ collection: name },
		`#/collections/${encodeURIComponent(name)}/entries/${encodeURIComponent(entryId)}`,
	);
	// The slug of an EXISTING entry is established — see
	// wireSlugAutoGeneration for why it must not auto-regenerate.
	wireSlugAutoGeneration(ctx, true, true);
	// Use base_id (without locale suffix) for save — ensures correct file is updated
	const saveId = ctx.store.get("currentEntry")?.base_id || entryId;
	wireEntryFormSave(ctx, name, saveId);
	showCopyDefaultButton(ctx);
	showTranslationSourcePanel(ctx);
	// Initial progress update after render
	TranslationUX.updateTranslationProgress();
}

async function renderEntryFormRoute(ctx, name, entryId) {
	if (!ctx.store.can("entry.edit")) {
		denyAccess(ctx, "You do not have permission to edit entries.");
		return;
	}
	ctx.setActiveNav("collections");
	ctx.pageTitle.textContent = ctx.i18n.t("panel.collections");
	collectionTrail(ctx, name, entryId);
	// Only reload locales when not yet populated — avoids resetting currentLocale
	// after store.setLocale has already set the desired locale via router.refresh()
	if (!ctx.store.get("availableLocales")?.length) {
		await ctx.store.loadLocales();
	}
	await Promise.all([
		ctx.store.loadCollection(name),
		ctx.store.loadEntry(name, entryId),
	]);
	const formSchema = ctx.store.get("collectionFormSchema") || {};
	const entry = ctx.store.get("currentEntry");
	if (entry) {
		renderEntryEditor(ctx, name, entryId, formSchema, entry);
	} else {
		showEntryLocaleNotice(ctx, name, entryId);
	}
}

// ── Blueprint Editor Route ───────────────────────────────

function showBlueprintLoadError(ctx, name) {
	const { store, escapeHtml } = ctx;
	ctx.contentArea.innerHTML = `
                <div class="blueprint-load-error">
                    <h3>Collection \u201c${escapeHtml(name)}\u201d could not be loaded</h3>
                    <p>${escapeHtml(String(store.get("error") || "It may have been renamed or deleted."))}</p>
                    <a href="#/collections" class="btn btn-outline">\u2190 Back to collections</a>
                </div>`;
}

async function renderBlueprintRoute(ctx, name) {
	if (!ctx.store.can("collection.edit")) {
		denyAccess(ctx, "You do not have permission to edit blueprints.");
		return;
	}
	if (ctx.store.isManaged()) {
		await renderManagedBlueprintReadonly(name);
		return;
	}
	ctx.setActiveNav("collections");
	ctx.pageTitle.textContent = ctx.i18n.t("page.blueprints");
	collectionTrail(ctx, name, "Blueprint");
	// loadCollection reports failure by returning null (it keeps the error
	// in the store) — not by throwing; a missing collection used to render
	// as a confident "0 fields" editor. It now says what happened.
	const loaded = await ctx.store.loadCollection(name);
	if (!loaded) {
		showBlueprintLoadError(ctx, name);
		return;
	}
	// export() returns a flat field object { fieldName: { type, label, ... }, ... }
	// not wrapped in a 'fields' key — and the editor wants an ordered array.
	const blueprint = ctx.store.get("collectionBlueprint") || {};
	const fieldsArray = Object.entries(blueprint).map(([name, config]) => ({ name, ...config }));
	ctx.renderBlueprintEditor(name, fieldsArray);
}

// ── Translation Overview Route: Collection Entries ─────────

async function renderCollectionTranslationsRoute(ctx, name) {
	if (!ctx.store.can("collection.view")) {
		denyAccess(ctx, "You do not have permission to view collections.");
		return;
	}
	ctx.setActiveNav("collections");
	ctx.pageTitle.textContent = ctx.i18n.t("panel.collections");
	collectionTrail(ctx, name, "Translations");
	await Promise.all([ctx.store.loadCollection(name), ctx.store.loadLocales()]);
	const collection = ctx.store.get("currentCollection") || {};
	const overview = await ctx.store.loadTranslationOverview("entries", name);
	ctx.renderCollectionTranslationOverview(name, collection, overview || {});
}
