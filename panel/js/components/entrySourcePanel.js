/**
 * Entry source panel — the translation source/reference panels, their copy actions and the progress bar (GODFILE-14).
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
				const levelClass = window.EntryFields.getProgressLevelClass(percent);
				if (levelClass) {
					fill.classList.add(levelClass);
				}
			}
		}
	}

	window.registerAction("txToggleSourcePanel", toggleSourcePanel);
	window.registerAction("txCopyAllFromSource", copyAllFromSource);
	window.registerAction("txToggleReferencePanel", toggleReferencePanel);
	window.EntrySourcePanel = {
	toggleSourcePanel,
	toggleReferencePanel,
	copyFieldSource,
	copyAllFromSource,
	updateTranslationProgress,
	};
})();
