/**
 * Entry render — the entry form, its locale-tab slot and the missing-fields indicator (GODFILE-14).
 * *
 * GODFILE-14 (issue #101): entryEditor.js split by its form sections — the
 * component's clusters became named modules under panel/js/components/, each
 * an IIFE exposing its functions on a window namespace (the formSections.js
 * shape). panel/index.php's components glob loads every file in the directory
 * as a classic <script>; cross-module names resolve through the namespaces at
 * call time, so load order between the modules does not matter. The façade
 * (entryEditor.js) keeps the load contract, the DOMContentLoaded bootstrap and
 * window.TranslationUX as a getter façade — the 17-key surface verbatim.
 * Bodies verbatim: every function moved as it stood; the only mechanical
 * exception is a cross-module call name resolving through its namespace.
 * State stays in store.js (QUALITY-18); the module owns only what it always
 * owned. Actions keep their exact names and timing class: each module
 * registers its own via window.registerAction (app.js loads before the
 * components glob).
 */

(() => {
	/**
	 * Render a complete entry form from blueprint formSchema.
	 */
	function renderEntryForm(formSchema, entryData, collectionName, entryId) {
		if (!formSchema || Object.keys(formSchema).length === 0) {
			return '<div class="text-center">No form fields defined for this collection.</div>';
		}

		const currentLocale = store.get("currentLocale") || "en";
		const defaultLocale = store.get("defaultLocale") || "en";
		const defaultEntry = store.get("defaultEntry");
		const isTranslation =
			entryId &&
			currentLocale !== defaultLocale &&
			defaultEntry !== null &&
			defaultEntry !== undefined;

		// Use source-aware field generation for translations; otherwise split
		// fields into a main content column and a metadata sidebar (status,
		// date, tags, image, and other short fields aren't the content itself).
		let fieldsHtml;
		if (isTranslation) {
			fieldsHtml = window.EntryFields.generateFieldsHtmlWithSource(formSchema, entryData, defaultEntry);
		} else {
			const titleHtml = formSchema.title
				? generateFieldHtml("title", formSchema.title, entryData)
				: "";
			const split = generateFieldsHtmlSplit(formSchema, entryData);
			fieldsHtml = `
                <div class="entry-editor-layout">
                    <div class="entry-editor-main">
                        ${titleHtml}
                        ${split.main}
                    </div>
                    <aside class="entry-editor-sidebar">
                        ${split.sidebar}
                    </aside>
                </div>`;
		}

		// Build source reference panel for translations
		let sourcePanelHtml = "";
		if (isTranslation) {
			const collapsed =
				localStorage.getItem("gestalt.sourcePanelCollapsed") === "true";
			sourcePanelHtml = `
                <div class="translation-source-panel" id="translation-source-panel${collapsed ? '" style="display:none;' : ""}">
                    <div class="translation-source-header" data-action="txToggleSourcePanel">
                        <h4>${escapeHtml(i18n.t("translation.source_locale", { locale: defaultLocale.toUpperCase() }))}</h4>
                        <span class="translation-source-toggle">${collapsed ? "▶" : "▼"}</span>
                        <button type="button" class="btn btn-sm btn-outline" data-action="txCopyAllFromSource" id="copy-all-btn">${icon("copy", 14)} ${escapeHtml(i18n.t("translation.copy_all_from_source"))}</button>
                    </div>
                    <div class="translation-source-fields${collapsed ? '" style="display:none;' : ""}">
                        ${generateFieldsHtml(formSchema, defaultEntry)}
                    </div>
                </div>`;
		} else if (entryId && currentLocale === defaultLocale) {
			// T2-2: Show translations reference panel when editing default locale
			const translations = entryData?.translations || {};
			const availableLocales = store.get("availableLocales") || [];
			const translatedLocales = availableLocales.filter(
				(l) =>
					l.code !== defaultLocale && translations[l.code]?.exists === true,
			);
			if (translatedLocales.length > 0) {
				sourcePanelHtml = `
                <div class="translation-reference-panel" id="translation-reference-panel">
                    <div class="translation-reference-header" data-action="txToggleReferencePanel">
                        <h4>${escapeHtml(i18n.t("translation.translations_count", { count: translatedLocales.length }))}</h4>
                        <span class="translation-source-toggle">▶</span>
                    </div>
                    <div class="translation-reference-list" id="translation-reference-list" style="display:none;">
                        ${translatedLocales
													.map(
														(l) => `
                            <div class="translation-reference-row">
                                <span class="translation-reference-name">${escapeHtml(l.name)} (${l.code})</span>
                                <button type="button" class="btn btn-sm btn-outline" data-action="txSwitchEntryLocale" data-params='{"collectionName":"${escapeHtml(collectionName)}","entryId":"${escapeHtml(entryId)}","targetLocale":"${l.code}"}'>${escapeHtml(i18n.t("translation.edit_locale", { name: l.name }))}</button>
                            </div>
                        `,
													)
													.join("")}
                    </div>
                </div>`;
			}
		}

		const splitViewActive =
			isTranslation && localStorage.getItem("gestalt.splitView") === "true";

		return `
            <div class="editor-container${splitViewActive ? " split-view" : ""}">
                <div class="editor-header">
                    <div>
                        <button class="btn btn-outline" data-action="router.navigate" data-params='{"url":"/collections/${encodeURIComponent(collectionName)}"}'>${escapeHtml(i18n.t("collection.back_to", { name: collectionName }))}</button>
                    </div>
                    <div class="editor-header-actions" style="display:flex;gap:.5rem;align-items:normal;">
                        ${
													// Entry::url() is the frontend URL (/collection/slug,
													// locale-prefixed if applicable). Drafts get a signed,
													// short-lived preview link (entryData.previewUrl) from
													// the API; without one the button stays disabled.
													entryId && entryData?.url
														? entryData.status === "published"
															? `<a href="${escapeHtml(entryData.url)}" target="_blank" class="btn btn-outline" title="Preview on frontend">
                            ${icon("external-link", 14)}
                            ${escapeHtml(i18n.t("action.preview"))}
                        </a>`
															: entryData.previewUrl
																? `<a href="${escapeHtml(entryData.previewUrl)}" target="_blank" class="btn btn-outline" title="Draft preview — link valid for 15 minutes">
                            ${icon("external-link", 14)}
                            ${escapeHtml(i18n.t("action.preview"))}
                        </a>`
																: `<button type="button" class="btn btn-outline" disabled title="Draft entries are not visible on the frontend — publish to preview">
                            ${icon("external-link", 14)}
                            ${escapeHtml(i18n.t("action.preview"))}
                        </button>`
														: ""
												}
                        ${
													// EDT-04: the real render, docked in the panel — the
													// same signed URL the new-tab link carries, in a frame
													// under the header; refresh re-signs via the show door.
													entryId && entryData?.url
														? `<button type="button" class="btn btn-outline" data-action="toggleEntryPreview" data-params='{"collectionName":"${escapeHtml(collectionName)}","entryId":"${escapeHtml(entryId)}","url":"${escapeHtml(entryData.previewUrl || entryData.url)}"}' title="${escapeHtml(i18n.t("entry.preview_in_panel_hint"))}">
                             ${icon("eye", 14)}
                             ${escapeHtml(i18n.t("entry.preview_in_panel"))}
                         </button>`
														: ""
												}
                        ${
													entryId
														? `<button class="btn btn-outline" data-action="openRevisionHistory" data-params='{"collectionName":"${escapeHtml(collectionName)}","entryId":"${escapeHtml(entryId)}"}' title="${escapeHtml(i18n.t("page.history"))}">
                            ${icon("rotate-ccw", 14)}
                            ${escapeHtml(i18n.t("action.history"))}
                        </button>`
														: ""
												}
                        ${isTranslation ? `<button class="btn btn-outline" id="split-view-btn" data-action="txToggleSplitView" title="${escapeHtml(i18n.t("translation.split_view_hint"))}">${icon("columns-2", 14)} ${escapeHtml(i18n.t("translation.split_view"))}</button>` : ""}
                        <button class="btn btn-outline" id="copy-default-btn" data-action="txCopyFromDefaultLocale" title="${escapeHtml(i18n.t("translation.copy_from_default_hint"))}" style="display:none">${escapeHtml(i18n.t("entry.copy_default"))}</button>
                        ${isTranslation && store.can("entry.delete") ? `<button class="btn btn-outline btn-delete-translation" id="delete-translation-btn" data-action="txDeleteTranslation" data-params='{"collectionName":"${escapeHtml(collectionName)}","entryId":"${escapeHtml(entryId)}"}' title="${escapeHtml(i18n.t("translation.delete"))}">${icon("trash-2", 14)} ${escapeHtml(i18n.t("translation.delete"))}</button>` : ""}
                        <button class="btn btn-success" id="save-entry-btn">${escapeHtml(i18n.t("entry.editor.save"))}</button>
                    </div>
                </div>
                ${entryId ? window.EntryLocale.renderEntryLocaleTabs(entryData, collectionName, entryId) : ""}
                ${entryId && entryData ? renderMissingFieldsIndicator(entryData, formSchema || store.get("collectionFormSchema") || {}) : ""}
                ${sourcePanelHtml}
                <form id="entry-form" class="${isTranslation ? "form-grid" : "form-stack"}" method="post" action="javascript:void(0)">
                    ${fieldsHtml}
                </form>
            </div>`;
	}

	/**
	 * Render a missing fields indicator below the locale tabs.
	 */
	function renderMissingFieldsIndicator(entryData, formSchema) {
		const currentLocale = store.get("currentLocale");
		const defaultLocale = store.get("defaultLocale") || "en";

		// Only show for non-default locales
		if (currentLocale === defaultLocale) return "";

		const progress = window.EntryFields.calculateTranslationProgress(entryData, formSchema);
		if (progress.missingFields.length === 0) return "";

		let html = '<div class="missing-fields-indicator">';
		html += `<p><strong>Missing in ${escapeHtml(currentLocale)}:</strong></p>`;
		html += '<div class="missing-fields-list">';

		progress.missingFields.forEach((fieldName) => {
			const schema = formSchema[fieldName] || {};
			const label = schema.label || schema.name || fieldName;
			html += `<span class="missing-field-tag">${escapeHtml(label)}</span>`;
		});

		html += "</div></div>";
		return html;
	}

	/**
	 * Live-update the missing fields indicator from DOM values (T2-3).
	 */
	function updateMissingFieldsIndicator() {
		const currentLocale = store.get("currentLocale");
		const defaultLocale = store.get("defaultLocale") || "en";
		if (currentLocale === defaultLocale) return;

		const formSchema = store.get("collectionFormSchema") || {};
		const formEl = document.getElementById("entry-form");
		const indicator = document.querySelector(".missing-fields-indicator");
		if (!formEl || !indicator || Object.keys(formSchema).length === 0) return;

		// Calculate current filled/missing from DOM inputs
		const fieldNames = Object.keys(formSchema);
		const missingFields = [];
		for (const fieldName of fieldNames) {
			const input = formEl.querySelector("#field-" + fieldName);
			if (!input || !input.value) {
				missingFields.push(fieldName);
			}
		}

		// Auto-hide when all fields filled
		if (missingFields.length === 0) {
			indicator.style.display = "none";
			return;
		}

		// Show if hidden, update list
		indicator.style.display = "";
		const listEl = indicator.querySelector(".missing-fields-list");
		if (!listEl) return;

		// Build new tags using DOM manipulation
		listEl.textContent = "";
		for (const fieldName of missingFields) {
			const schema = formSchema[fieldName] || {};
			const label = schema.label || schema.name || fieldName;
			const tag = document.createElement("span");
			tag.className = "missing-field-tag";
			tag.textContent = label;
			listEl.appendChild(tag);
		}

		// Update header text
		const headerEl = indicator.querySelector("p strong");
		if (headerEl) {
			headerEl.textContent = i18n.t("translation.missing_in", {
				locale: currentLocale,
			});
		}
	}


	window.EntryRender = {
	renderEntryForm,
	renderMissingFieldsIndicator,
	updateMissingFieldsIndicator,
	};
})();
