/**
 * The collection route group (QUALITY-02, route wave, task #7).
 *
 * Moved verbatim out of the app.js IIFE (region 6001-6510, six registrations)
 * on 2026-12-06. register(router, ctx) — same pattern as routes/files.js,
 * routes/site.js and routes/trash.js: no build step, the module is loaded
 * with a dynamic import() awaited inside initRoutes(), and the panel CSP
 * (script-src 'self' 'nonce-…') covers the same-origin module fetch.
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
 * - _slugManuallyEdited (old app.js:3712) moved into register(): only the two
 *   entry handlers read or write it (measured by grep on 2026-12-06), and
 *   register() runs once per initRoutes, so both handlers keep sharing one
 *   flag — the same semantics the IIFE scope gave them.
 *
 * Characterized by tests/panelCollectionsRoutes.test.js, written against this
 * seam before the move.
 */

export function register(router, ctx) {
	const {
		store,
		i18n,
		icon,
		escapeHtml,
		safeRender,
		pageTitle,
		contentArea,
		setActiveNav,
		// late-bound like the bare call the handler used to make
		setBreadcrumbs,
		// app.js module-scope functions — injected, not moved
		renderCollectionCard,
		imagePreviewSrc,
		updateBulkActionBar,
		initAllEntryBlockFields,
		generateSlug,
		captureFormSnapshot,
		showLoading,
		hideLoading,
		renderBlueprintEditor,
		renderCollectionTranslationOverview,
	} = ctx;

	// Moved with the two entry handlers that own it (old app.js:3712).
	let _slugManuallyEdited = false;

	// ── Collection Routes ────────────────────────────────────

	router.register("/collections", async () => {
		if (!store.can("collection.view")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to view collections.</p>';
			return;
		}
		setActiveNav("collections");
		pageTitle.textContent = i18n.t("panel.collections");
		setBreadcrumbs([]);
		showLoading();

		try {
			await store.loadCollections();
		} catch (err) {
			hideLoading();
			contentArea.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("error.failed_load_collections", { error: err.message }))}</div>`;
			return;
		}

		const error = store.get("error");
		if (error) {
			hideLoading();
			contentArea.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("error.failed_load_collections", { error: error }))}</div>`;
			return;
		}

		const collections = store.get("collections") || [];

		// T4-3: Load collection translation coverage data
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

		let html = `
            <div class="page-list-header">
                <h3 data-i18n="heading.all_collections" data-i18n-params='{"count":${collections.length}}'>${escapeHtml(i18n.t("heading.all_collections", { count: collections.length }))}</h3>
                ${store.can("collection.create") && !store.isManaged() ? `<button class="btn btn-primary" data-action="showCreateCollectionModal">${escapeHtml(i18n.t("collection.new_collection"))}</button>` : ""}
            </div>
            <div class="collection-grid">`;

		if (collections.length === 0) {
			html += `
                <div class="empty-state">
                    ${icon("align-justify", 48)}
                    <h3 data-i18n="heading.no_collections">${escapeHtml(i18n.t("heading.no_collections"))}</h3>
                    <p data-i18n="heading.no_collections_desc">${escapeHtml(i18n.t("heading.no_collections_desc"))}</p>
                </div>`;
		} else {
			collections.forEach((col) => {
				const coverage = collectionCoverageMap[col.name] || null;
				html += renderCollectionCard(col, { mode: "collection", coverage });
			});
		}

		html += "</div>";
		safeRender(contentArea, html);
		hideLoading();
	});

	router.register("/collections/:name", async ({ name }) => {
		if (!store.can("collection.view")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to view collections.</p>';
			return;
		}
		setActiveNav("collections");
		pageTitle.textContent = i18n.t("panel.collections");
		setBreadcrumbs([
			{ label: "Collections", href: "/collections" },
			{ label: name },
		]);

		// Load collection data and available locales in parallel
		await Promise.all([store.loadCollection(name), store.loadLocales()]);

		const collection = store.get("currentCollection") || {};
		// eslint-disable-next-line @typescript-eslint/no-unused-vars
		const _entries = store.get("entries") || [];
		// eslint-disable-next-line @typescript-eslint/no-unused-vars
		const _blueprint = store.get("collectionBlueprint") || {};

		// reset bulk selection state
		store.set("selectedEntries", [], { silent: true });

		const locales = store.get("availableLocales") || [];

		const renderTranslationsColumnHeader = () => {
			if (locales.length <= 1) return "";
			return `<th>${escapeHtml(i18n.t("translations"))}</th>`;
		};

		const renderTranslationsBadges = (entry) => {
			if (locales.length <= 1) return "";
			const translations = entry.translations || {};

			return (
				'<div class="translation-badges">' +
				locales
					.map((locale) => {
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
					})
					.join("") +
				"</div>"
			);
		};

		const renderEntriesTable = () => {
			const entriesList = store.get("entries") || [];
			const colspan = 5 + (locales.length > 1 ? 1 : 0);
			if (entriesList.length === 0) {
				return `<tr><td colspan="${colspan}" class="text-center">${escapeHtml(i18n.t("collection.no_entries"))}</td></tr>`;
			}
			let tableHtml = "";
			entriesList.forEach((entry) => {
				const title = entry.title || entry.slug || "Untitled";
				const date = entry.date || "";
				const status = entry.status || "draft";
				const entryId = entry.base_id || entry.slug || entry.id || "";
				const thumbSrc = imagePreviewSrc(entry.image || "");
				const thumbHtml = thumbSrc
					? `<img class="entry-thumb" src="${escapeHtml(thumbSrc)}" alt="" loading="lazy">`
					: "";
				tableHtml += `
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
                        ${locales.length > 1 ? `<td>${renderTranslationsBadges(entry)}</td>` : ""}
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
                        </td>
                    </tr>`;
			});
			return tableHtml;
		};

		let html = `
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
            </div>
            <div class="table-scroll-wrapper">
            <table class="entry-table">
                <thead>
                    <tr>
                        <th style="width:36px;"><input type="checkbox" id="select-all-entries" data-action-change="selectAllEntriesChanged" aria-label="${escapeHtml(i18n.t("bulk.select_all"))}"></th>
                        <th>${escapeHtml(i18n.t("table.title"))}</th>
                        <th>${escapeHtml(i18n.t("table.date"))}</th>
                        <th>${escapeHtml(i18n.t("table.status"))}</th>
                        ${renderTranslationsColumnHeader()}
                        <th>${escapeHtml(i18n.t("table.actions"))}</th>
                    </tr>
                </thead>
                <tbody id="entries-tbody">
                    ${renderEntriesTable()}
                </tbody>
            </table>
            </div>`;

		// bulk action bar placeholder
		html += '<div class="bulk-entry-actions" id="bulk-entry-actions"></div>';

		safeRender(contentArea, html);
		hideLoading();
		updateBulkActionBar();
	});

	router.register("/collections/:name/entries/new", async ({ name }) => {
		if (!store.can("entry.create")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to create entries.</p>';
			return;
		}
		setActiveNav("collections");
		pageTitle.textContent = i18n.t("panel.collections");
		setBreadcrumbs([
			{ label: "Collections", href: "/collections" },
			{ label: name, href: `/collections/${name}` },
			{ label: "New Entry" },
		]);
		await store.loadCollection(name);

		// A globals collection is a singleton: it cannot be created from the
		// list. Its single entry is edited under Globals.
		const _newEntryCol = store.get("currentCollection");
		if (_newEntryCol && _newEntryCol.isGlobals) {
			contentArea.innerHTML = `
				<div class="empty-state">
					<p>${escapeHtml(i18n.t("globals.singleton_notice"))}</p>
					<a href="#/globals" class="btn btn-primary">${escapeHtml(i18n.t("globals.edit_in_globals"))}</a>
				</div>`;
			return;
		}

		const formSchema = store.get("collectionFormSchema") || {};
		contentArea.innerHTML = TranslationUX.renderEntryForm(
			formSchema,
			null,
			name,
			"",
		);
		initAllEntryBlockFields();
		window.FormSections?.enhance(
			document.getElementById("entry-form"),
			`entry:${name}:new`,
		);
		// Conditional fields (v1.3 TASK-06): hide/disable what the save path
		// would strip — same conditions, same semantics, evaluated live.
		window.FieldConditions?.enhance(
			document.getElementById("entry-form"),
			formSchema,
		);

		// Slug auto-generation from title field
		_slugManuallyEdited = false;
		const titleField = document.getElementById("field-title");
		const slugField = document.getElementById("field-slug");

		if (titleField && slugField) {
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
					const autoSlug = generateSlug(titleField.value);
					slugField.value = autoSlug;
				}
			});
		}

		document
			.getElementById("save-entry-btn")
			?.addEventListener("click", () => saveEntry(name, ""));
		// Replaces the old inline onsubmit="return false" (CSP blocks inline
		// handlers) — without this, pressing Enter in a field would submit the
		// form natively and reload the page.
		document
			.getElementById("entry-form")
			?.addEventListener("submit", (e) => e.preventDefault());
		captureFormSnapshot();
	});

	router.register(
		"/collections/:name/entries/:entryId",
		async ({ name, entryId }) => {
			if (!store.can("entry.edit")) {
				pageTitle.textContent = i18n.t("page.access_denied");
				contentArea.innerHTML =
					'<p class="text-center">You do not have permission to edit entries.</p>';
				return;
			}
			setActiveNav("collections");
			pageTitle.textContent = i18n.t("panel.collections");
			setBreadcrumbs([
				{ label: "Collections", href: "/collections" },
				{ label: name, href: `/collections/${name}` },
				{ label: entryId },
			]);

			// Only reload locales when not yet populated — avoids resetting currentLocale
			// after store.setLocale has already set the desired locale via router.refresh()
			if (!store.get("availableLocales")?.length) {
				await store.loadLocales();
			}
			await Promise.all([
				store.loadCollection(name),
				store.loadEntry(name, entryId),
			]);

			const formSchema = store.get("collectionFormSchema") || {};
			const entry = store.get("currentEntry");

			if (entry) {
				contentArea.innerHTML = TranslationUX.renderEntryForm(
					formSchema,
					entry,
					name,
					entryId,
				);
				initAllEntryBlockFields();
				window.FormSections?.enhance(
					document.getElementById("entry-form"),
					`entry:${name}:${entryId}`,
				);
				window.FieldConditions?.enhance(
					document.getElementById("entry-form"),
					formSchema,
				);

				// EDT-01 (Decision 0074): the editor claims what it opens.
				// Presence only — the save path does not know this call exists.
				window.EditPresence?.open(
					"entry",
					entryId,
					{ collection: name },
					`#/collections/${encodeURIComponent(name)}/entries/${encodeURIComponent(entryId)}`,
				);

				// Slug auto-generation from title field.
				// For an EXISTING entry the slug is already established and drives the
				// filename (and the entry's URL/ID). Auto-regenerating it from the title
				// on every keystroke would silently rename the file on save — orphaning
				// locale translation files and breaking permalinks. So treat the slug as
				// "manually set" from the start: it only changes if the editor edits the
				// slug field itself.
				_slugManuallyEdited = true;
				const titleField = document.getElementById("field-title");
				const slugField = document.getElementById("field-slug");

				if (titleField && slugField) {
					// If the entry somehow has no slug yet, allow auto-generation until
					// the user touches the slug field.
					if (slugField.value.trim() === "") {
						_slugManuallyEdited = false;
					}

					// Track manual edits to slug field
					slugField.addEventListener("focus", () => {
						_slugManuallyEdited = true;
					});
					slugField.addEventListener("input", () => {
						_slugManuallyEdited = true;
					});

					// Auto-generate slug from title (only when slug was never set)
					titleField.addEventListener("input", () => {
						if (!_slugManuallyEdited) {
							const autoSlug = generateSlug(titleField.value);
							slugField.value = autoSlug;
						}
					});
				}

				// Use base_id (without locale suffix) for save — ensures correct file is updated
				const saveId = store.get("currentEntry")?.base_id || entryId;
				document
					.getElementById("save-entry-btn")
					?.addEventListener("click", () => saveEntry(name, saveId));
				// Replaces the old inline onsubmit="return false" (CSP blocks inline
				// handlers) — without this, pressing Enter in a field would submit
				// the form natively and reload the page.
				document
					.getElementById("entry-form")
					?.addEventListener("submit", (e) => e.preventDefault());
				captureFormSnapshot();

				// Show "Copy from Default" button when editing a non-default locale translation
				const currentLocale = store.get("currentLocale");
				const defaultLocale = store.get("defaultLocale") || "en";
				const copyBtn = document.getElementById("copy-default-btn");
				if (copyBtn && currentLocale && currentLocale !== defaultLocale) {
					copyBtn.style.display = "inline-block";
				}

				// Show/hide source reference panel for translations
				const sourcePanel = document.getElementById("translation-source-panel");
				if (sourcePanel) {
					const hasDefaultEntry =
						store.get("defaultEntry") !== null &&
						store.get("defaultEntry") !== undefined;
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

				// Initial progress update after render
				TranslationUX.updateTranslationProgress();
			} else {
				const currentLocale = store.get("currentLocale") || "en";
				contentArea.innerHTML = `
                <div class="empty-state">
                    <p>${escapeHtml(i18n.t("translation.none_for_locale", { locale: currentLocale }))}</p>
                    ${store.can("entry.create") ? `<button class="btn btn-primary" data-action="createEntryTranslationFromEditor" data-params='{"collectionName":"${escapeHtml(name)}","entryId":"${escapeHtml(entryId)}","targetLocale":"${escapeHtml(currentLocale)}"}'>${escapeHtml(i18n.t("translation.create"))}</button>` : ""}
                </div>`;
			}
		},
	);

	// ── Blueprint Editor Route ───────────────────────────────

	router.register("/collections/:name/blueprint", async ({ name }) => {
		if (!store.can("collection.edit")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to edit blueprints.</p>';
			return;
		}
		if (store.isManaged()) {
			await renderManagedBlueprintReadonly(name);
			return;
		}
		setActiveNav("collections");
		pageTitle.textContent = i18n.t("page.blueprints");
		setBreadcrumbs([
			{ label: "Collections", href: "/collections" },
			{ label: name, href: `/collections/${name}` },
			{ label: "Blueprint" },
		]);
		// loadCollection reports failure by returning null (it keeps the error
		// in the store) — not by throwing; a missing collection used to render
		// as a confident "0 fields" editor. It now says what happened.
		const loaded = await store.loadCollection(name);
		if (!loaded) {
			contentArea.innerHTML = `
                <div class="blueprint-load-error">
                    <h3>Collection \u201c${escapeHtml(name)}\u201d could not be loaded</h3>
                    <p>${escapeHtml(String(store.get("error") || "It may have been renamed or deleted."))}</p>
                    <a href="#/collections" class="btn btn-outline">\u2190 Back to collections</a>
                </div>`;
			return;
		}

		const blueprint = store.get("collectionBlueprint") || {};
		// export() returns a flat field object { fieldName: { type, label, ... }, ... }
		// not wrapped in a 'fields' key, so use blueprint directly
		const fields = blueprint;

		// Convert fields object to ordered array for the editor
		const fieldsArray = Object.entries(fields).map(([name, config]) => ({
			name,
			...config,
		}));

		renderBlueprintEditor(name, fieldsArray);
	});

	// ── Translation Overview Route: Collection Entries ─────────

	router.register("/collections/:name/translations", async ({ name }) => {
		if (!store.can("collection.view")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to view collections.</p>';
			return;
		}
		setActiveNav("collections");
		pageTitle.textContent = i18n.t("panel.collections");
		setBreadcrumbs([
			{ label: "Collections", href: "/collections" },
			{ label: name, href: `/collections/${name}` },
			{ label: "Translations" },
		]);
		await Promise.all([store.loadCollection(name), store.loadLocales()]);

		const collection = store.get("currentCollection") || {};
		const overview = await store.loadTranslationOverview("entries", name);
		renderCollectionTranslationOverview(name, collection, overview || {});
	});
}
