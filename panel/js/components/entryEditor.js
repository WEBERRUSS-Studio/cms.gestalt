/**
 * Entry Editor Component
 * Handles entry form rendering, source reference panel, locale tabs,
 * and translation workflow for the admin panel.
 *
 * This component is loaded after store.js and router.js.
 * It exposes functions to the global scope for use in event handlers.
 */
(function EntryEditorModule() {
	// ── Module State ───────────────────────────────────────
	let _previousLocaleCode = null;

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
	 * Simple debounce utility (T2-3).
	 */
	function debounce(fn, delay) {
		let timer;
		return function (...args) {
			clearTimeout(timer);
			timer = setTimeout(() => fn.apply(this, args), delay);
		};
	}

	/**
	 * Get CSS class for progress fill based on completion level.
	 */
	function getProgressLevelClass(percent) {
		if (percent < 30) return "level-danger";
		if (percent < 70) return "level-warning";
		return ""; // 70-100: default green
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
			const collapsed =
				localStorage.getItem("gestalt.sourcePanelCollapsed") === "true";
			sourcePanelHtml = `
                <div class="translation-source-panel" id="translation-source-panel${collapsed ? '" style="display:none;' : ""}">
                    <div class="translation-source-header" data-action="toggle-source-panel">
                        <h4>Source (${escapeHtml(defaultLocale.toUpperCase())})</h4>
                        <span class="translation-source-toggle">${collapsed ? "▶" : "▼"}</span>
                        <button type="button" class="btn btn-sm btn-outline" data-action="copy-all-from-source" id="copy-all-btn">📋 Copy all from source</button>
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
                    <div class="translation-reference-header" data-action="toggle-reference-panel">
                        <h4>Translations (${translatedLocales.length} locale${translatedLocales.length > 1 ? "s" : ""})</h4>
                        <span class="translation-source-toggle">▶</span>
                    </div>
                    <div class="translation-reference-list" id="translation-reference-list" style="display:none;">
                        ${translatedLocales
													.map(
														(l) => `
                            <div class="translation-reference-row">
                                <span class="translation-reference-name">${escapeHtml(l.name)} (${l.code})</span>
                                <button type="button" class="btn btn-sm btn-outline" data-action="switch-entry-locale" data-collection="${escapeHtml(collectionName)}" data-entry-id="${escapeHtml(entryId)}" data-locale="${l.code}">Edit ${escapeHtml(l.name)}</button>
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
                        <button class="btn btn-outline" data-action="navigate-collections" data-collection="${escapeHtml(collectionName)}">← Back to ${escapeHtml(collectionName)}</button>
                    </div>
                    <div style="display:flex;gap:.5rem;">
                        ${
													entryId
														? `<a href="index.php/collections/${escapeHtml(collectionName)}/${escapeHtml(entryId)}" target="_blank" class="btn btn-outline" title="Preview on frontend">
                            ${icon("external-link", 14)}
                            Preview
                        </a>`
														: ""
												}
                        ${
													entryId
														? `<button class="btn btn-outline" data-action="open-revision-history" data-collection="${escapeHtml(collectionName)}" data-entry-id="${escapeHtml(entryId)}" title="Revision History">
                            ${icon("rotate-ccw", 14)}
                            History
                        </button>`
														: ""
												}
                        ${isTranslation ? `<button class="btn btn-outline" id="split-view-btn" data-action="toggle-split-view" title="Source und Übersetzung nebeneinander">⬛ Split</button>` : ""}
                        ${isTranslation && store.get("aiTranslationAvailable") ? `<button class="btn btn-outline" id="ai-translate-btn" data-action="ai-translate" data-collection="${escapeHtml(collectionName)}" data-entry-id="${escapeHtml(entryId)}" title="AI-Übersetzung aller Felder">✨ AI Translate</button>` : ""}
                        <button class="btn btn-outline" id="copy-default-btn" data-action="copy-from-default-locale" title="Copy fields from default locale" style="display:none">Copy from Default</button>
                        <button class="btn btn-success" id="save-entry-btn">Save Entry</button>
                    </div>
                </div>
                ${entryId ? renderEntryLocaleTabs(entryData, collectionName, entryId) : ""}
                ${entryId && entryData ? renderMissingFieldsIndicator(entryData, formSchema || store.get("collectionFormSchema") || {}) : ""}
                ${sourcePanelHtml}
                <form id="entry-form" class="form-grid" method="post" action="javascript:void(0)">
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
			const isOutdated = trans.is_outdated === true;

			// Four-state status: outdated, translated (100%), in-progress (partial), missing
			let statusClass,
				indicator,
				statusText,
				tabProgress = "";
			if (isOutdated && !isActive) {
				statusClass = "outdated";
				indicator = "⚠";
				statusText = "Veraltet — Quelle hat sich geändert";
			} else if (exists) {
				// T4-1: Show progress on all locale tabs using completion_percent from API
				const pct = isActive
					? currentProgress.percent
					: (trans.completion_percent ?? 0);
				if (isActive || pct === 100) {
					statusClass = "translated";
					indicator = "●";
					statusText = isActive ? "Translated" : `${pct}% complete`;
					tabProgress = `<span class="locale-tab-progress" title="${pct}% complete">(${pct}%)</span>`;
				} else if (pct > 0) {
					statusClass = "in-progress";
					indicator = "◆";
					statusText = `${pct}% complete`;
					tabProgress = `<span class="locale-tab-progress" title="${pct}% complete">(${pct}%)</span>`;
				} else {
					statusClass = "translated";
					indicator = "●";
					statusText = "Translated";
				}
			} else {
				statusClass = "missing";
				indicator = "○";
				statusText = "Not translated";
			}

			// Choose handler based on translation status (now via data-action delegation)

			tabsHtml += `<button class="locale-tab ${statusClass} ${isActive ? "active" : ""}"
                data-action="switch-locale" data-collection="${escapeHtml(collectionName)}" data-entry-id="${escapeHtml(entryId)}" data-locale="${locale.code}" data-create="${exists ? "false" : "true"}"
                title="${escapeHtml(locale.name)} (${locale.code}) - ${statusText}">
                <span class="locale-tab-indicator">${indicator}</span>
                <span class="locale-tab-name">${escapeHtml(locale.name)}</span>
                ${tabProgress}
            </button>`;
		});

		tabsHtml += "</div></div>";

		// Back to previous locale link (T0-5)
		if (_previousLocaleCode && _previousLocaleCode !== currentLocale) {
			const locales = store.get("availableLocales") || [];
			const prevLocaleObj = locales.find((l) => l.code === _previousLocaleCode);
			const prevName = prevLocaleObj?.name || _previousLocaleCode;
			tabsHtml += `<div class="locale-back-link">
				<button type="button" data-action="back-to-previous-locale" data-collection="${escapeHtml(collectionName)}" data-entry-id="${escapeHtml(entryId)}">← Back to ${escapeHtml(prevName)}</button>
			</div>`;
		}

		// Add progress bar for current locale
		if (
			currentLocale &&
			currentProgress.percent > 0 &&
			currentProgress.percent < 100
		) {
			tabsHtml += `<div class="translation-progress-bar">
                <div class="translation-progress-label">Translation progress: ${currentProgress.filled}/${currentProgress.total} fields (${currentProgress.percent}%)</div>
                <div class="translation-progress-track">
                    <div class="translation-progress-fill${getProgressLevelClass(currentProgress.percent) ? " " + getProgressLevelClass(currentProgress.percent) : ""}" style="width:${currentProgress.percent}%"></div>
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
		localStorage.setItem("gestalt.sourcePanelCollapsed", String(isCollapsed));
	}

	/**
	 * Toggle the translations reference panel for default locale (T2-2).
	 */
	function toggleReferencePanel() {
		const panel = document.getElementById("translation-reference-panel");
		const toggle = panel?.querySelector(".translation-source-toggle");
		const list = panel?.querySelector(".translation-reference-list");
		if (!panel || !list) return;

		const isCollapsed = list.style.display === "none";
		list.style.display = isCollapsed ? "" : "none";
		if (toggle) toggle.textContent = isCollapsed ? "▼" : "▶";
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
			showToast(i18n.t("translation.copied_from_source"), "success", 1500);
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
			showToast(
				i18n
					.t("translation.copied_fields_from_source")
					.replace("{count}", copied),
				"success",
				2000,
			);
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
				// Update color class based on completion level
				fill.classList.remove("level-danger", "level-warning");
				const levelClass = getProgressLevelClass(percent);
				if (levelClass) {
					fill.classList.add(levelClass);
				}
			}
		}
	}

	/**
	 * Switch entry locale - reloads the entry in the selected locale.
	 */
	async function switchEntryLocale(_collectionName, _entryId, targetLocale) {
		if (window._isDirty && !window._saveInProgress) {
			if (!(await showConfirm(i18n.t("confirm.unsaved_changes_locale")))) {
				return;
			}
		}

		// Store previous locale for back-navigation (T0-5)
		_previousLocaleCode = store.get("currentLocale") || "en";

		showLoading();
		let timedOut = false;
		const timeout = setTimeout(() => {
			timedOut = true;
			hideLoading();
			showToast(i18n.t("loading.long_wait"), "warning", 5000);
		}, 5000);

		try {
			const ok = await store.setLocale(targetLocale);
			if (ok === false) {
				showToast(
					i18n
						.t("toast.locale_switch_failed")
						.replace("{locale}", targetLocale),
					"warning",
					4000,
				);
			}
		} catch (err) {
			// ER-1: Reset UI state on error
			_previousLocaleCode = null;
			showToast(
				`Failed to switch locale: ${err.message}. Check your connection and try again.`,
				"error",
				5000,
			);
		} finally {
			clearTimeout(timeout);
			if (!timedOut) hideLoading();
		}
	}

	/**
	 * Navigate back to the previous locale (T0-5).
	 */
	async function backToPreviousLocale(collectionName, entryId) {
		if (!_previousLocaleCode) return;
		const target = _previousLocaleCode;
		_previousLocaleCode = null;
		// Re-use switch logic
		await switchEntryLocale(collectionName, entryId, target);
	}

	/**
		} finally {
			clearTimeout(timeout);
			if (!timedOut) hideLoading();
		}
	}

	/**
	 * Navigate back to the previous locale (T0-5).
	 */
	async function backToPreviousLocale(collectionName, entryId) {
		if (!_previousLocaleCode) return;
		const target = _previousLocaleCode;
		_previousLocaleCode = null;
		// Re-use switch logic
		await switchEntryLocale(collectionName, entryId, target);
	}

	/**
	 * Switch entry locale with create - creates a translation if missing, then switches.
	 */
	async function switchEntryLocaleWithCreate(
		collectionName,
		entryId,
		targetLocale,
	) {
		if (window._isDirty && !window._saveInProgress) {
			if (!(await showConfirm(i18n.t("confirm.unsaved_changes_locale")))) {
				return;
			}
		}

		// Store previous locale for back-navigation (T0-5)
		_previousLocaleCode = store.get("currentLocale") || "en";

		showLoading();
		let timedOut = false;
		const timeout = setTimeout(() => {
			timedOut = true;
			hideLoading();
			showToast(i18n.t("loading.long_wait"), "warning", 5000);
		}, 5000);

		try {
			const result = await store.translateEntry(
				collectionName,
				entryId,
				targetLocale,
			);
			if (result?.success) {
				showToast(
					i18n.t("toast.translation_created").replace("{locale}", targetLocale),
					"success",
					2000,
				);
				await store.setLocale(targetLocale);
			} else if (result?.message?.includes?.("already exists")) {
				showToast(i18n.t("toast.translation_exists_opening"), "info");
				await store.setLocale(targetLocale);
			} else {
				// ER-1: Actionable error message for failed translation
				_previousLocaleCode = null;
				const errorMsg =
					result?.message ||
					`Failed to create ${targetLocale} translation. Check file permissions and try again.`;
				showToast(errorMsg, "error", 5000);
			}
		} catch (err) {
			// ER-1: Reset UI state on error
			_previousLocaleCode = null;
			showToast(
				`Failed to create translation: ${err.message}. Check your connection and try again.`,
				"error",
				5000,
			);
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
			showToast(i18n.t("translation.no_default_entry"), "error");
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
			showToast(i18n.t("translation.no_fields_to_copy"), "info");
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

	// ── Event Delegation ─────────────────────────────────────
	// T2-3: Debounced live update of missing fields indicator
	const _debouncedMissingFieldsUpdate = debounce(
		updateMissingFieldsIndicator,
		200,
	);
	const _debouncedProgressUpdate = debounce(updateTranslationProgress, 200);

	// Attach once after DOM is ready - handles all copy buttons
	function initEventDelegation() {
		// T2-3: Wire debounced input events for live missing fields update
		document.addEventListener(
			"input",
			(e) => {
				const formEl = document.getElementById("entry-form");
				if (!formEl || !formEl.contains(e.target)) return;
				_debouncedMissingFieldsUpdate();
				_debouncedProgressUpdate();
			},
			{ passive: true },
		);

		// Prevent form submission (replaces inline onsubmit="return false")
		document.addEventListener("submit", (e) => {
			if (e.target.id === "entry-form") {
				e.preventDefault();
				return false;
			}
		});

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
				e.preventDefault();
				e.stopPropagation();
				toggleSourcePanel();
				return;
			}

			// Handle reference panel toggle
			const refHeader = e.target.closest(".translation-reference-header");
			if (refHeader && !e.target.closest("button")) {
				e.preventDefault();
				e.stopPropagation();
				toggleReferencePanel();
				return;
			}

			// Handle data-action dispatch (event delegation for all inline onclick replacements)
			const actionBtn = e.target.closest("[data-action]");
			if (actionBtn) {
				e.preventDefault();
				e.stopPropagation();
				const action = actionBtn.dataset.action;
				switch (action) {
					case "toggle-source-panel":
						toggleSourcePanel();
						break;
					case "copy-all-from-source":
						copyAllFromSource();
						break;
					case "toggle-reference-panel":
						toggleReferencePanel();
						break;
					case "switch-entry-locale":
						switchEntryLocale(
							actionBtn.dataset.collection,
							actionBtn.dataset.entryId,
							actionBtn.dataset.locale,
						);
						break;
					case "switch-locale":
						if (actionBtn.dataset.create === "true") {
							switchEntryLocaleWithCreate(
								actionBtn.dataset.collection,
								actionBtn.dataset.entryId,
								actionBtn.dataset.locale,
							);
						} else {
							switchEntryLocale(
								actionBtn.dataset.collection,
								actionBtn.dataset.entryId,
								actionBtn.dataset.locale,
							);
						}
						break;
					case "back-to-previous-locale":
						backToPreviousLocale(
							actionBtn.dataset.collection,
							actionBtn.dataset.entryId,
						);
						break;
					case "navigate-collections":
						router.navigate("/collections/" + actionBtn.dataset.collection);
						break;
					case "open-revision-history":
						openRevisionHistory(
							actionBtn.dataset.collection,
							actionBtn.dataset.entryId,
						);
						break;
					case "toggle-split-view":
						toggleSplitView();
						break;
					case "ai-translate":
						aiTranslate(
							actionBtn.dataset.collection,
							actionBtn.dataset.entryId,
						);
						break;
					case "copy-from-default-locale":
						copyFromDefaultLocale();
						break;
					default:
						console.warn("[entryEditor] Unknown data-action:", action);
				}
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

	function toggleSplitView() {
		const container = document.querySelector(".editor-container");
		if (!container) return;
		const isActive = container.classList.toggle("split-view");
		localStorage.setItem("gestalt.splitView", isActive ? "true" : "false");
		const btn = document.getElementById("split-view-btn");
		if (btn) btn.classList.toggle("active", isActive);
		// Ensure source panel is visible in split view
		if (isActive) {
			const srcPanel = document.getElementById("translation-source-panel");
			if (srcPanel) srcPanel.style.display = "";
		}
	}

	/**
	 * AI-translate all fields of the current entry into the active locale.
	 * Populates form fields with translated values for user review before saving.
	 */
	async function aiTranslate(collectionName, entryId) {
		const currentLocale = store.get("currentLocale");
		const defaultLocale = store.get("defaultLocale") || "en";
		const btn = document.getElementById("ai-translate-btn");
		if (btn) {
			btn.disabled = true;
			btn.textContent = "✨ Translating…";
		}

		try {
			const res = await store.aiTranslateEntry(
				collectionName,
				entryId,
				currentLocale,
				defaultLocale,
			);

			if (!res.success) {
				showToast(res.message || "AI translation failed.", "error", 5000);
				return;
			}

			const fields = res.data?.fields || {};
			let filled = 0;
			for (const [fieldName, value] of Object.entries(fields)) {
				const input =
					document.getElementById("field-" + fieldName) ||
					document.querySelector(`[name="field-${fieldName}"]`);
				if (input && value !== undefined && value !== null && value !== "") {
					input.value = value;
					input.dispatchEvent(new Event("input", { bubbles: true }));
					input.dispatchEvent(new Event("change", { bubbles: true }));
					filled++;
				}
			}

			if (filled > 0) {
				showToast(
					`✨ ${filled} field(s) translated to ${currentLocale}. Review and save.`,
					"success",
					4000,
				);
				updateTranslationProgress();
			} else {
				showToast("No translatable fields found.", "info");
			}
		} catch (err) {
			showToast(`AI translation error: ${err.message}`, "error", 5000);
		} finally {
			if (btn) {
				btn.disabled = false;
				btn.textContent = "✨ AI Translate";
			}
		}
	}

	window.TranslationUX = {
		renderEntryForm,
		renderEntryLocaleTabs,
		toggleSourcePanel,
		toggleReferencePanel,
		toggleSplitView,
		copyFieldSource,
		copyAllFromSource,
		updateTranslationProgress,
		switchEntryLocale,
		switchEntryLocaleWithCreate,
		backToPreviousLocale,
		copyFromDefaultLocale,
		renderMissingFieldsIndicator,
		aiTranslate,
	};
})();
