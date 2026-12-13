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
	/**
	 * The read-only blueprint view (Decision 0060, MGD-05) — the managed
	 * counterpart of renderBlueprintEditor: the fields stay visible, the
	 * write surface is gone. The server refuses the write (MGD-03); the
	 * panel explains the state instead of toasting an error.
	 *
	 * The DOM references resolve at call time (the utilities idiom) — the
	 * collections route calls this through the window publication, and the
	 * component harness drives it with a fixture set per test.
	 */
	async function renderManagedBlueprintReadonly(name) {
		const area = document.getElementById("content-area");
		const title = document.getElementById("page-title");
		setActiveNav("collections");
		if (title) {
			title.textContent = i18n.t("page.blueprints");
		}
		setBreadcrumbs([
			{ label: "Collections", href: "/collections" },
			{ label: name, href: `/collections/${name}` },
			{ label: "Blueprint" },
		]);
		if (!(await store.loadCollection(name))) {
			area.innerHTML =
				'<div class="blueprint-load-error"><p>Collection “' + escapeHtml(name) + '” could not be loaded.</p><a href="#/collections" class="btn btn-outline">← Back to collections</a></div>';
			return;
		}
		const blueprint = store.get("collectionBlueprint") || {};
		const rows = Object.entries(blueprint)
			.map(([field, config]) =>
				"<tr><td>" + escapeHtml(field) + "</td><td>" + escapeHtml(String(config.type ?? "")) + "</td><td>" + escapeHtml(String(config.label ?? "")) + "</td><td>" + (config.required ? "✓" : "") + "</td></tr>")
			.join("");
		area.innerHTML =
			'<div class="alert alert-info"><strong>' + escapeHtml(i18n.t("managed.notice")) + "</strong><br>" + escapeHtml(i18n.t("managed.blueprint_readonly")) + "</div>" +
			'<table class="entry-table"><thead><tr><th>Field</th><th>Type</th><th>Label</th><th>Required</th></tr></thead><tbody>' + rows + "</tbody></table>" +
			'<a href="#/collections" class="btn btn-outline">← Back to collections</a>';
	}

	// GODFILE-22 stage 4 (issue #191): the publication the collections route
	// ctx + app.js resolve bare at call time (pre-declared; the
	// translationCreation.js precedent).
	window.renderBlueprintEditor = renderBlueprintEditor;
	// MGD-05: the managed read-only view — the collections route calls it
	// through this publication (the bare-window idiom above).
	window.renderManagedBlueprintReadonly = renderManagedBlueprintReadonly;
})();
