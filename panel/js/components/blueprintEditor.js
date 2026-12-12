/**
 * GODFILE-22 stage 4 — Blueprint Editor state + renderer (issue #191).
 *
 * The Blueprint Editor state cluster moved out of app.js: the state object
 * (blueprintState), its initial publication, and renderBlueprintEditor —
 * the renderer that reassigns the state per render, syncs it into the
 * presets module, keeps the window publication current, builds the editor
 * HTML and wires the four buttons. The region body is verbatim (one chunk,
 * 553-632).
 *
 * The one DOM reference the renderer read (contentArea) resolves here at
 * load time — the globalsArea.js precedent. safeRender + the eleven render
 * references resolve bare at call time through their publications (the
 * module renders on user action, after initRoutes — every publication
 * exists by then).
 *
 * renderBlueprintEditor publishes for the collections route ctx + app.js
 * (pre-declared in issue #191); the blueprintState row is name-keyed and
 * survives — both assignment sites (the initial publication + the
 * reassignment site) moved with the cluster, the count stays 2.
 */
(() => {

	// The one DOM reference the renderer read — resolved at load time (the
	// globalsArea.js precedent; the fixture is static markup in index.php).
	const contentArea = document.getElementById("content-area");

	/**
	 * Blueprint editor state — stored on window for access across functions.
	 */
	let blueprintState = {
		collectionName: "",
		fields: [],
		activeFieldIndex: -1,
		dragIndex: -1,
	};
	// GODFILE-22 stage 3 (issue #177): the blueprint-editor modules read
	// the state object bare — resolved through this publication at call
	// time. The reassignment site below keeps it current (the docblock
	// above has said "stored on window" ever since the state outgrew the
	// IIFE — this makes it so).
	window.blueprintState = blueprintState;

	/**
	 * Render the blueprint editor ui.
	 */
	function renderBlueprintEditor(collectionName, fields) {
		blueprintState = {
			collectionName,
			fields,
			activeFieldIndex: fields.length > 0 ? 0 : -1,
			dragIndex: -1,
		};
		// GODFILE-22 stage 3 (issue #175): the presets module holds the state
		// object — sync the fresh assignment (the module's own publication).
		window.syncBlueprintState(blueprintState);
		// GODFILE-22 stage 3 (issue #177): the blueprint-editor modules read
		// the state bare — keep the publication current.
		window.blueprintState = blueprintState;

		const html = `
            <div class="page-list-header">
                <div>
                    <button class="btn btn-outline" data-action="router.navigate" data-params='{"url":"/collections/${encodeURIComponent(collectionName)}"}'>← Back to ${escapeHtml(collectionName)}</button>
                    <h3 style="display:inline;margin-left:var(--space-16px);">Blueprint Editor</h3>
                </div>
                <div style="display:flex;gap:var(--space-8px);">
                    <button class="btn btn-outline" id="load-preset-btn">Load Preset</button>
                    <button class="btn btn-outline" id="preview-blueprint-btn">Preview Form</button>
                    <button class="btn btn-success" id="save-blueprint-btn">Save Blueprint</button>
                </div>
            </div>
            <div class="blueprint-editor">
                <div class="blueprint-editor-sidebar">
                    <h4>${escapeHtml(i18n.t("blueprint.fields_heading", { count: fields.length }))}</h4>
                    <div class="blueprint-field-list" id="blueprint-field-list" aria-live="polite">
                        ${renderFieldList()}
                    </div>
                    <button class="add-field-btn" id="add-field-btn">
                        ${icon("plus", 16)}
                        Add Field
                    </button>
                </div>
                <div class="blueprint-editor-main" id="blueprint-editor-main">
                    ${fields.length > 0 ? renderFieldConfigPanel(fields[0], 0) : renderBlueprintEmptyState()}
                </div>
            </div>`;

		safeRender(contentArea, html);

		// Attach event listeners
		document
			.getElementById("add-field-btn")
			?.addEventListener("click", showFieldTypeSelector);
		document
			.getElementById("save-blueprint-btn")
			?.addEventListener("click", () => saveBlueprint(collectionName));
		document
			.getElementById("preview-blueprint-btn")
			?.addEventListener("click", () => previewBlueprintForm(collectionName));
		document
			.getElementById("load-preset-btn")
			?.addEventListener("click", openPresetModal);

		// Attach drag and drop to field cards
		initDragAndDrop();
	}
	// GODFILE-22 stage 4 (issue #191): the publication the collections route
	// ctx + app.js resolve bare at call time (pre-declared; the
	// translationCreation.js precedent).
	window.renderBlueprintEditor = renderBlueprintEditor;
})();
