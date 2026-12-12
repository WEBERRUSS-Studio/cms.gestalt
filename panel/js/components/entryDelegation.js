/**
 * Entry delegation — the debounced live-update wiring and the split view (GODFILE-14).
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
	function initEventDelegation() {
		// T2-3: Debounced live update of missing fields indicator — resolved
		// at call time: this module parses before the field/render/source
		// modules (alphabetical components glob), so the debounce captures go
		// through their namespaces (GODFILE-14, issue #101).
		const _debouncedMissingFieldsUpdate = window.EntryFields.debounce(
			window.EntryRender.updateMissingFieldsIndicator,
			200,
		);
		const _debouncedProgressUpdate = window.EntryFields.debounce(
			window.EntrySourcePanel.updateTranslationProgress,
			200,
		);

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
					window.EntrySourcePanel.copyFieldSource(fieldName, copyBtn);
				}
				return;
			}
			// Note: "copy all from source" and "toggle source panel" are handled
			// via data-action (txCopyAllFromSource / txToggleSourcePanel) through
			// the global dispatchAction delegation in app.js.
		});
	}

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

	window.registerAction("txToggleSplitView", toggleSplitView);
	window.EntryDelegation = {
	initEventDelegation,
	toggleSplitView,
	};
})();
