/**
 * GODFILE-22 stage 4 — Dirty State Tracking (issue #181).
 *
 * The Dirty State region moved out of app.js (QUALITY-18 slice 1): the state
 * lives in the store (`editorDirty`, `saveInProgress`), writes are silent,
 * and checkDirty() fires from every input/change event. The region carries
 * the snapshot capture, the dirty check, the clean marker, the save-in-progress
 * toggle, and the beforeunload / input / change wiring — all self-contained
 * (zero ctx deps; store, document and window are the only globals it reads).
 *
 * The three surfaces the rest of the panel reads publish — captureFormSnapshot
 * and markClean (the page-editor + entry save paths), setSaveInProgress (the
 * save flow) — resolved bare at call / init time. checkDirty + the snapshot
 * stay module-internal (the listeners are their only callers). The listeners
 * wire at module load time (the components glob runs before any interaction).
 */
(() => {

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
	// The publications — app.js + the components read them bare at call /
	// init time (initRoutes hands markClean + setSaveInProgress to
	// initEntryActions; the save paths capture + mark).
	window.captureFormSnapshot = captureFormSnapshot;
	window.markClean = markClean;
	window.setSaveInProgress = setSaveInProgress;
})();
