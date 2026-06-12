/**
 * Entry Editor Component
 * Handles entry form rendering, source reference panel, locale tabs,
 * and translation workflow for the admin panel.
 *
 * This component is loaded after store.js and router.js.
 * It exposes functions to the global scope for use in event handlers.
 */
(function EntryEditorModule() {
	// ── Private Helpers ──────────────────────────────────────

	/**
	 * Get the source value for a field from the default locale entry.
	 * Mirrors the logic in generateFieldHtml for value extraction.
	 */
	function getFieldValue(entryData, name) {
		if (!entryData) return "";
		if (entryData.fields?.[name] !== undefined) {
			return entryData.fields[name];
		}
		return entryData[name] ?? "";
	}

	/**
	 * Generate field HTML wrapped with source reference for translation editing.
	 * Wraps the output of generateFieldHtml in a field-row with source value.
	 */
	function generateFieldHtmlWithSource(name, schema, data, sourceData) {
		const originalHtml = generateFieldHtml(name, schema, data);
		const sourceValue = escapeHtml(getFieldValue(sourceData, name));

		return `
			<div class="field-row" data-field-name="${escapeHtml(name)}">
				<div class="field-source">
					<span class="field-source-label">Source:</span>
					<span class="field-source-value">${sourceValue}</span>
					<button type="button" class="btn-copy-source" title="Copy from source">📋</button>
				</div>
				<div class="field-editable">
					${originalHtml}
				</div>
			</div>`;
	}

	/**
	 * Generate grouped field HTML with source reference for translations.
	 * Mirrors generateFieldsHtml but wraps each field in a field-row with source.
	 */
	function generateFieldsHtmlWithSource(formSchema, data, sourceData) {
		if (!formSchema || Object.keys(formSchema).length === 0) {
			return "";
		}

		const fields = Object.entries(formSchema);
		let formFieldsHtml = "";
		let currentSection = null;
		let sectionFieldsHtml = "";

		const closeSection = () => {
			if (currentSection) {
				formFieldsHtml += `
                <div class="form-section">
                    <div class="form-section-header">
                        <h3>${escapeHtml(currentSection.label || currentSection.name)}</h3>
                        ${currentSection.help ? `<p class="form-section-description">${escapeHtml(currentSection.help)}</p>` : ""}
                    </div>
                    <div class="form-section-fields form-grid">
                        ${sectionFieldsHtml}
                    </div>
                </div>`;
				sectionFieldsHtml = "";
				currentSection = null;
			}
		};

		fields.forEach(([name, schema]) => {
			if (schema.type === "section") {
				closeSection();
				currentSection = schema;
			} else if (currentSection) {
				sectionFieldsHtml += generateFieldHtmlWithSource(
					name,
					schema,
					data,
					sourceData,
				);
			} else {
				formFieldsHtml += generateFieldHtmlWithSource(
					name,
					schema,
					data,
					sourceData,
				);
			}
		});

		closeSection();

		return formFieldsHtml;
	}

	/**
	 * Calculate translation completion percentage for an entry.
	 * Compares filled fields against the form schema.
	 */
	function calculateTranslationProgress(entryData, formSchema) {
		if (!entryData || !formSchema || Object.keys(formSchema).length === 0) {
			return { percent: 0, filled: 0, total: 0, missingFields: [] };
		}

		const formFields = Object.keys(formSchema);
		let filled = 0;
		const missingFields = [];

		for (const fieldName of formFields) {
			const value = entryData.fields?.[fieldName] ?? entryData[fieldName];
			if (
				value !== undefined &&
				value !== null &&
				value !== "" &&
				value !== false
			) {
				filled++;
			} else {
				missingFields.push(fieldName);
			}
		}

		return {
			percent:
				formFields.length > 0
					? Math.round((filled / formFields.length) * 100)
					: 0,
			filled: filled,
			total: formFields.length,
			missingFields: missingFields,
		};
	}

	// ── Public API ───────────────────────────────────────────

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

		// Use source-aware field generation for translations
		const fieldsHtml = isTranslation
			? generateFieldsHtmlWithSource(formSchema, entryData, defaultEntry)
			: generateFieldsHtml(formSchema, entryData);

		// Build source reference panel for translations
		let sourcePanelHtml = "";
		if (isTranslation) {
			sourcePanelHtml = `
                <div class="translation-source-panel" id="translation-source-panel" style="display:none;">
                    <div class="translation-source-header" onclick="TranslationUX.toggleSourcePanel()">
                        <h4>Source (${escapeHtml(defaultLocale.toUpperCase())})</h4>
                        <span class="translation-source-toggle">▼</span>
                        <button type="button" class="btn btn-sm btn-outline" onclick="event.stopPropagation(); TranslationUX.copyAllFromSource()" id="copy-all-btn">📋 Copy all from source</button>
                    </div>
                    <div class="translation-source-fields" id="translation-source-fields">
                        ${generateFieldsHtml(formSchema, defaultEntry)}
                    </div>
                </div>`;
		}

		return `
            <div class="editor-container">
                <div class="editor-header">
                    <div>
                        <button class="btn btn-outline" onclick="router.navigate('#/collections/${escapeHtml(collectionName)}')">← Back to ${escapeHtml(collectionName)}</button>
                    </div>
                    <div style="display:flex;gap:.5rem;">
                        ${
													entryId
														? `<a href="index.php#/collections/${escapeHtml(collectionName)}/${escapeHtml(entryId)}" target="_blank" class="btn btn-outline" title="Preview on frontend">
                            ${icon("external-link", 14)}
                            Preview
                        </a>`
														: ""
												}
                        ${
													entryId
														? `<button class="btn btn-outline" onclick="openRevisionHistory('${escapeHtml(collectionName)}','${escapeHtml(entryId)}')" title="Revision History">
                            ${icon("rotate-ccw", 14)}
                            History
                        </button>`
														: ""
												}
                        <button class="btn btn-outline" id="copy-default-btn" onclick="TranslationUX.copyFromDefaultLocale()" title="Copy fields from default locale" style="display:none">Copy from Default</button>
                        <button class="btn btn-success" id="save-entry-btn">Save Entry</button>
                    </div>
                </div>
                ${entryId ? renderEntryLocaleTabs(entryData, collectionName, entryId) : ""}
                ${entryId && entryData ? renderMissingFieldsIndicator(entryData, formSchema || store.get("collectionFormSchema") || {}) : ""}
                ${sourcePanelHtml}
                <form id="entry-form" class="form-grid" method="post" action="javascript:void(0)" onsubmit="return false">
                    ${fieldsHtml}
                </form>
            </div>`;
	}

	/**
	 * Render locale tabs for entry editor.
	 * Shows available locales with translation status indicators.
	 */
	function renderEntryLocaleTabs(entryData, collectionName, entryId) {
		const locales = store.get("availableLocales") || [];
		if (locales.length <= 1) return "";

		const translations = (entryData && entryData.translations) || {};
		const currentLocale =
			store.get("currentLocale") || (entryData && entryData.locale) || "en";
		const formSchema = store.get("collectionFormSchema") || {};
		const currentProgress = calculateTranslationProgress(entryData, formSchema);

		let tabsHtml = '<div class="locale-tabs">';
		tabsHtml += '<span class="locale-tabs-label">Languages:</span>';
		tabsHtml += '<div class="locale-tabs-list">';

		locales.forEach((locale) => {
			const trans = translations[locale.code] || {};
			const exists = trans.exists === true;
			const isActive = locale.code === currentLocale;

			// Three-state status: translated (100%), in-progress (partial), missing
			let statusClass,
				indicator,
				statusText,
				tabProgress = "";
			if (exists) {
				// For the current locale, use actual progress; for others, just show ●
				if (isActive) {
					if (currentProgress.percent === 100) {
						statusClass = "translated";
						indicator = "●";
						statusText = "Translated";
						tabProgress = `<span class="locale-tab-progress" title="${currentProgress.percent}% complete">(${currentProgress.percent}%)</span>`;
					} else {
						statusClass = "in-progress";
						indicator = "◆";
						statusText = `${currentProgress.percent}% complete`;
						tabProgress = `<span class="locale-tab-progress" title="${currentProgress.percent}% complete">(${currentProgress.percent}%)</span>`;
					}
				} else {
					// For non-active locales, just show status without progress
					statusClass = "translated";
					indicator = "●";
					statusText = "Translated";
				}
			} else {
				statusClass = "missing";
				indicator = "○";
				statusText = "Not translated";
			}

			// Choose handler based on translation status
			const onClick = exists
				? `TranslationUX.switchEntryLocale('${escapeHtml(collectionName)}','${escapeHtml(entryId)}','${locale.code}')`
				: `TranslationUX.switchEntryLocaleWithCreate('${escapeHtml(collectionName)}','${escapeHtml(entryId)}','${locale.code}')`;

			tabsHtml += `<button class="locale-tab ${statusClass} ${isActive ? "active" : ""}"
                onclick="${onClick}"
                title="${escapeHtml(locale.name)} (${locale.code}) - ${statusText}">
                <span class="locale-tab-indicator">${indicator}</span>
                <span class="locale-tab-name">${escapeHtml(locale.name)}</span>
                ${tabProgress}
            </button>`;
		});

		tabsHtml += "</div></div>";

		// Add progress bar for current locale
		if (
			currentLocale &&
			currentProgress.percent > 0 &&
			currentProgress.percent < 100
		) {
			tabsHtml += `<div class="translation-progress-bar">
                <div class="translation-progress-label">Translation progress: ${currentProgress.filled}/${currentProgress.total} fields (${currentProgress.percent}%)</div>
                <div class="translation-progress-track">
                    <div class="translation-progress-fill" style="width:${currentProgress.percent}%"></div>
                </div>
            </div>`;
		} else if (currentLocale && currentProgress.percent === 100) {
			tabsHtml += `<div class="translation-progress-bar translation-progress-complete">
                <div class="translation-progress-label">✓ Translation complete (${currentProgress.filled}/${currentProgress.total} fields)</div>
            </div>`;
		}

		return tabsHtml;
	}

	/**
	 * Toggle the source reference panel (collapse/expand).
	 */
	function toggleSourcePanel() {
		const panel = document.getElementById("translation-source-panel");
		const toggle = panel?.querySelector(".translation-source-toggle");
		const fields = panel?.querySelector(".translation-source-fields");
		if (!panel || !fields) return;

		const isCollapsed = panel.classList.toggle("collapsed");
		fields.style.display = isCollapsed ? "none" : "";
		if (toggle) toggle.textContent = isCollapsed ? "▶" : "▼";
	}

	/**
	 * Copy a single field value from the source locale to the editable field.
	 */
	function copyFieldSource(fieldName, btn) {
		const fieldRow = btn.closest(".field-row");
		if (!fieldRow) return;

		const sourceValue =
			fieldRow.querySelector(".field-source-value")?.textContent || "";
		// Find input by ID (field-${name}) or by name attribute
		const inputId = "field-" + fieldName;
		const input =
			fieldRow.querySelector("#" + inputId) ||
			fieldRow.querySelector('[name="' + fieldName + '"]') ||
			fieldRow.querySelector("textarea") ||
			fieldRow.querySelector("select");

		if (input) {
			input.value = sourceValue;
			input.classList.add("modified");
			setTimeout(() => input.classList.remove("modified"), 1000);
			input.dispatchEvent(new Event("input", { bubbles: true }));
			input.dispatchEvent(new Event("change", { bubbles: true }));
			showToast("Copied from source", "success", 1500);
			updateTranslationProgress();
		}
	}

	/**
	 * Copy ALL source field values to their corresponding editable fields.
	 */
	function copyAllFromSource() {
		const fieldRows = document.querySelectorAll(".field-row");
		let copied = 0;

		fieldRows.forEach((row) => {
			const fieldName = row.dataset.fieldName;
			const sourceValue =
				row.querySelector(".field-source-value")?.textContent || "";
			const inputId = "field-" + fieldName;
			const input =
				row.querySelector("#" + inputId) ||
				row.querySelector('[name="' + fieldName + '"]') ||
				row.querySelector("textarea") ||
				row.querySelector("select");

			if (input) {
				input.value = sourceValue;
				input.classList.add("modified");
				setTimeout(() => input.classList.remove("modified"), 1000);
				input.dispatchEvent(new Event("input", { bubbles: true }));
				input.dispatchEvent(new Event("change", { bubbles: true }));
				copied++;
			}
		});

		if (copied > 0) {
			showToast(`Copied ${copied} field(s) from source`, "success", 2000);
			updateTranslationProgress();
		}
	}

	/**
	 * Update the translation progress bar in the DOM.
	 * Reads from DOM (not store) to reflect live changes after copy/input.
	 */
	function updateTranslationProgress() {
		const formSchema = store.get("collectionFormSchema") || {};
		const formEl = document.getElementById("entry-form");
		if (!formEl || !formSchema || Object.keys(formSchema).length === 0) return;

		const fieldNames = Object.keys(formSchema);
		let filled = 0;
		const total = fieldNames.length;

		for (const fieldName of fieldNames) {
			const input = formEl.querySelector("#field-" + fieldName);
			if (input) {
				const value = input.value;
				if (value !== undefined && value !== null && value !== "") {
					filled++;
				}
			}
		}

		const percent = total > 0 ? Math.round((filled / total) * 100) : 0;

		const progressBar = document.querySelector(".translation-progress-bar");
		const progressLabel = document.querySelector(".translation-progress-label");

		if (progressBar && progressLabel) {
			progressLabel.textContent = `Translation progress: ${filled}/${total} fields (${percent}%)`;
			const fill = progressBar.querySelector(".translation-progress-fill");
			if (fill) {
				fill.style.width = percent + "%";
			}
		}
	}

	/**
	 * Switch entry locale - reloads the entry in the selected locale.
	 */
	async function switchEntryLocale(_collectionName, _entryId, targetLocale) {
		if (_isDirty && !_saveInProgress) {
			if (
				!(await showConfirm("You have unsaved changes. Switch locale anyway?"))
			) {
				return;
			}
		}

		showLoading();
		let timedOut = false;
		const timeout = setTimeout(() => {
			timedOut = true;
			hideLoading();
			showToast(
				"Locale switch is taking longer than expected. Please wait...",
				"warning",
				5000,
			);
		}, 5000);

		try {
			const ok = await store.setLocale(targetLocale);
			if (ok === false) {
				showToast(
					`Cannot switch to "${targetLocale}" — please reload the page.`,
					"warning",
					4000,
				);
			}
		} catch (err) {
			showToast(`Error switching locale: ${err.message}`, "error");
		} finally {
			clearTimeout(timeout);
			if (!timedOut) hideLoading();
		}
	}

	/**
	 * Switch entry locale with create - creates a translation if missing, then switches.
	 */
	async function switchEntryLocaleWithCreate(
		collectionName,
		entryId,
		targetLocale,
	) {
		if (_isDirty && !_saveInProgress) {
			if (
				!(await showConfirm("You have unsaved changes. Switch locale anyway?"))
			) {
				return;
			}
		}

		showLoading();
		let timedOut = false;
		const timeout = setTimeout(() => {
			timedOut = true;
			hideLoading();
			showToast(
				"Creating translation is taking longer than expected. Please wait...",
				"warning",
				5000,
			);
		}, 5000);

		try {
			const result = await store.translateEntry(
				collectionName,
				entryId,
				targetLocale,
			);
			if (result?.success) {
				showToast(`Translation for ${targetLocale} created.`, "success", 2000);
				await store.setLocale(targetLocale);
			} else if (result?.message?.includes?.("already exists")) {
				showToast("Translation exists — opening for editing.", "info");
				await store.setLocale(targetLocale);
			} else {
				showToast(result?.message || "Failed to create translation.", "error");
			}
		} catch (err) {
			showToast(`Error: ${err.message}`, "error");
		} finally {
			clearTimeout(timeout);
			if (!timedOut) hideLoading();
		}
	}

	/**
	 * Copy fields from default locale to current translation.
	 */
	async function copyFromDefaultLocale() {
		const defaultEntry = store.get("defaultEntry");
		if (!defaultEntry) {
			showToast("No default locale entry found.", "error");
			return;
		}

		const formSchema = store.get("collectionFormSchema") || {};
		let copied = 0;

		for (const fieldName of Object.keys(formSchema)) {
			const sourceValue = getFieldValue(defaultEntry, fieldName);
			const input = document.getElementById("field-" + fieldName);
			if (
				input &&
				sourceValue !== undefined &&
				sourceValue !== null &&
				sourceValue !== ""
			) {
				input.value = sourceValue;
				input.dispatchEvent(new Event("input", { bubbles: true }));
				input.dispatchEvent(new Event("change", { bubbles: true }));
				copied++;
			}
		}

		if (copied > 0) {
			showToast(
				`Copied ${copied} field(s) from default locale`,
				"success",
				2000,
			);
			updateTranslationProgress();
		} else {
			showToast("No fields to copy.", "info");
		}
	}

	/**
	 * Render a missing fields indicator below the locale tabs.
	 */
	function renderMissingFieldsIndicator(entryData, formSchema) {
		const currentLocale = store.get("currentLocale");
		const defaultLocale = store.get("defaultLocale") || "en";

		// Only show for non-default locales
		if (currentLocale === defaultLocale) return "";

		const progress = calculateTranslationProgress(entryData, formSchema);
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

	// ── Event Delegation ─────────────────────────────────────
	// Attach once after DOM is ready - handles all copy buttons
	function initEventDelegation() {
		document.addEventListener("click", (e) => {
			// Handle copy field source buttons
			const copyBtn = e.target.closest(".btn-copy-source");
			if (copyBtn) {
				e.preventDefault();
				e.stopPropagation();
				const fieldRow = copyBtn.closest(".field-row");
				if (fieldRow) {
					const fieldName = fieldRow.dataset.fieldName;
					copyFieldSource(fieldName, copyBtn);
				}
				return;
			}

			// Handle copy all from source button
			const copyAllBtn = e.target.closest("#copy-all-btn");
			if (copyAllBtn) {
				e.preventDefault();
				e.stopPropagation();
				copyAllFromSource();
				return;
			}

			// Handle source panel toggle
			const sourceHeader = e.target.closest(".translation-source-header");
			if (sourceHeader && !e.target.closest("button")) {
				toggleSourcePanel();
				return;
			}
		});
	}

	// Initialize event delegation when DOM is ready
	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", initEventDelegation);
	} else {
		initEventDelegation();
	}

	// ── Expose Public API ────────────────────────────────────

	window.TranslationUX = {
		renderEntryForm,
		renderEntryLocaleTabs,
		toggleSourcePanel,
		copyFieldSource,
		copyAllFromSource,
		updateTranslationProgress,
		switchEntryLocale,
		switchEntryLocaleWithCreate,
		copyFromDefaultLocale,
		renderMissingFieldsIndicator,
	};
})();
