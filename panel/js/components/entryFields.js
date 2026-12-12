/**
 * Entry fields — the entry editor's pure field generation and translation progress (GODFILE-14).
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
					<span class="field-source-label">${escapeHtml(i18n.t("translation.source"))}:</span>
					<span class="field-source-value">${sourceValue}</span>
					<button type="button" class="btn-copy-source" title="${escapeHtml(i18n.t("translation.copy_from_source"))}">${icon("copy", 14)}</button>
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
				// renderSectionHtml is exposed by app.js (loaded first) — same
				// collapsible section structure as the page editor.
				formFieldsHtml += renderSectionHtml(currentSection, sectionFieldsHtml);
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


	window.EntryFields = {
	getFieldValue,
	generateFieldHtmlWithSource,
	generateFieldsHtmlWithSource,
	getProgressLevelClass,
	calculateTranslationProgress,
	debounce,
	};
})();
