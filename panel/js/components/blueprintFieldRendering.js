/**
 * GODFILE-22 stage 3 — Blueprint Field Rendering (issue #177).
 *
 * The Blueprint Editor Functions region moved out in three modules (the
 * cut's measured split — the region is ~1 100 lines, over the file limit):
 * this one carries the rendering surface — the field-type catalogue, the
 * sidebar field list, the config panel, the empty state and the Escape
 * wiring. The field operations (select, type selector, the CRUD actions,
 * drag and drop) live in blueprintFieldCrud.js; the option rows, the save
 * and the preview live in blueprintSavePreview.js.
 *
 * The state object (blueprintState) stays in app.js — renderBlueprintEditor
 * reassigns it per editor render, and app.js publishes it through
 * window.blueprintState (initially, and at the reassignment site). The
 * region body reads it bare, resolved through the publication at call
 * time. The one app.js-local reference, actionRegistry (the Esc guard's
 * handler lookup), rides initBlueprintFieldRendering — the host-seam idiom.
 *
 * Publications: the region's own window.wireEscClose moves with it (the
 * late-binding idiom — pageBlueprintEditor and fileUsage read it bare);
 * four new ones — BLUEPRINT_FIELD_TYPES, renderFieldList,
 * renderFieldConfigPanel, renderBlueprintEmptyState (app.js's
 * renderBlueprintEditor and the presets init read them bare at call /
 * ctx-construction time).
 */
(() => {
	// The Esc guard's handler lookup — assigned through
	// initBlueprintFieldRendering (below). The region body reads it bare.
	let actionRegistry;

	// ── Blueprint Editor Functions ───────────────────────────

	/**
	 * Field type definitions for the editor.
	 */
	const BLUEPRINT_FIELD_TYPES = [
		{
			type: "text",
			label: "Text",
			desc: "single-line text input",
			category: "basic",
			icon: "type",
		},
		{
			type: "textarea",
			label: "Textarea",
			desc: "multi-line text input",
			category: "basic",
			icon: "align-left",
		},
		{
			type: "number",
			label: "Number",
			desc: "numeric input",
			category: "basic",
			icon: "hash",
		},
		{
			type: "email",
			label: "Email",
			desc: "email address input",
			category: "basic",
			icon: "mail",
		},
		{ type: "url", label: "URL", desc: "web address input", category: "basic", icon: "link" },
		{ type: "date", label: "Date", desc: "date picker", category: "basic", icon: "calendar" },
		{ type: "time", label: "Time", desc: "time picker", category: "basic", icon: "clock" },
		{
			type: "checkbox",
			label: "Checkbox",
			desc: "yes/no toggle",
			category: "choice",
			icon: "square-check",
		},
		{
			type: "select",
			label: "Select",
			desc: "dropdown with options",
			category: "choice",
			icon: "list",
		},
		{
			type: "multiselect",
			label: "Multi-Select",
			desc: "multiple choices",
			category: "choice",
			icon: "list-checks",
		},
		{
			type: "tags",
			label: "Tags",
			desc: "comma-separated tags",
			category: "choice",
			icon: "tags",
		},
		{
			type: "file",
			label: "File",
			desc: "file upload field",
			category: "media",
			icon: "upload",
		},
		{
			type: "image",
			label: "Image",
			desc: "image upload field",
			category: "media",
			icon: "image",
		},
		{
			type: "markdown",
			label: "Markdown",
			desc: "markdown editor",
			category: "advanced",
			icon: "pen-line",
		},
		{
			type: "structure",
			label: "Structure",
			desc: "repeatable blocks",
			category: "advanced",
			icon: "rows-3",
		},
		{
			type: "section",
			label: "Section",
			desc: "field grouping header",
			category: "advanced",
			icon: "layout-template",
		},
	];

	/**
	 * Render the list of field cards in the sidebar.
	 */
	function renderFieldList() {
		if (blueprintState.fields.length === 0) {
			return '<p style="font-size:0.82rem;color:var(--color-text-light);padding:var(--space-8px);">No fields yet. Click "Add Field" to start.</p>';
		}

		let currentSection = null;
		const lastIndex = blueprintState.fields.length - 1;
		return blueprintState.fields
			.map((field, index) => {
				const isSection = field.type === "section";
				if (isSection) {
					currentSection = index;
				}
				const isInSection = !isSection && currentSection !== null;
				return `
            <div class="blueprint-field-card ${index === blueprintState.activeFieldIndex ? "active" : ""} ${isSection ? "is-section" : ""} ${isInSection ? "in-section" : ""}"
                 data-index="${index}"
                 draggable="true"
                 data-action="selectField" data-params='{"raw":"${index}"}'>
                ${icon("grip-vertical", 18, { class: "drag-handle" })}
                ${isSection ? icon("panel-top", 14, { class: "section-icon" }) : ""}
        				<span class="field-label-wrap">
                    <span class="field-label-text">${escapeHtml(field.label || field.name)}${field.required ? '<span class="field-required" title="Required">*</span>' : ""}</span>
                    ${field.name && field.label && field.name !== field.label ? `<span class="field-name-text">${escapeHtml(field.name)}</span>` : ""}
                </span>
                <span class="field-type-badge">${escapeHtml(field.type)}</span>
                <div class="field-reorder-controls">
                    <button type="button" class="field-move-up" data-action="moveField" data-params='{"index":${index},"direction":-1}' title="Move up" aria-label="Move ${escapeHtml(field.label || field.name)} up" ${index === 0 ? "disabled" : ""}>
                        ${icon("chevron-up", 16)}
                    </button>
                    <button type="button" class="field-move-down" data-action="moveField" data-params='{"index":${index},"direction":1}' title="Move down" aria-label="Move ${escapeHtml(field.label || field.name)} down" ${index === lastIndex ? "disabled" : ""}>
                        ${icon("chevron-down", 16)}
                    </button>
                </div>
                <button class="remove-field-btn" data-action="removeField" data-params='{"index":${index}}' title="Remove field">
                    ${icon("x", 18)}
                </button>
            </div>`;
			})
			.join("");
	}

	/**
	 * Render the field configuration panel for editing a field.
	 */
	function renderFieldConfigPanel(field, index) {
		// Section fields have a simplified config panel
		if (field.type === "section") {
			return `
            <div class="field-config-panel">
                <h3>Edit Section: ${escapeHtml(field.label || field.name)}</h3>
                <div class="config-section">
                    <h4>Section Settings</h4>
                    <div class="config-row">
                        <div class="config-field">
                            <label for="config-name">Section Name</label>
                            <input type="text" id="config-name" value="${escapeHtml(field.name)}" placeholder="section-name">
                        </div>
                        <div class="config-field">
                            <label for="config-label">Section Label</label>
                            <input type="text" id="config-label" value="${escapeHtml(field.label || "")}" placeholder="section header text">
                        </div>
                    </div>
                    <div class="config-field">
                        <label for="config-help">${escapeHtml(i18n.t("settings.description"))}</label>
                        <textarea id="config-help" rows="2" placeholder="${escapeHtml(i18n.t("field.help_placeholder"))}">${escapeHtml(field.help || "")}</textarea>
                    </div>
                </div>
                <div style="display:flex;gap:var(--space-8px);justify-content:flex-end;margin-top:var(--space-24px);">
                    <button class="btn btn-primary" data-action="updateField" data-params='{"raw":"${index}"}'>Update Section</button>
                </div>
            </div>`;
		}

		// Build type-specific options html
		let typeSpecificHtml = "";

		if (["select", "multiselect"].includes(field.type)) {
			const options = fieldOptionRows(field.options);
			typeSpecificHtml = `
                <div class="config-section">
                    <h4>Options</h4>
                    <div class="options-editor" id="options-editor">
                        ${options
																									.map(
																										(opt, i) => `
                            <div class="option-row">
                                <label class="sr-only" for="option-value-${i}">Option ${i + 1} value</label>
                                <input type="text" id="option-value-${i}" class="option-value" value="${escapeHtml(opt.value || "")}" placeholder="value" data-index="${i}">
                                <label class="sr-only" for="option-label-${i}">Option ${i + 1} label</label>
                                <input type="text" id="option-label-${i}" class="option-label" value="${escapeHtml(opt.label || "")}" placeholder="label" data-index="${i}">
                                <button class="remove-option-btn" data-action="removeOption" data-params='{"index":${index}, "i":${i}}' aria-label="${escapeHtml(i18n.t("blueprint.remove_option", { number: i + 1 }))}">
                                    ${icon("x", 14)}
                                </button>
                            </div>
                        `,
																									)
																									.join("")}
                    </div>
                    <button class="add-option-btn" data-action="addOption" data-params='{"raw":"${index}"}'>+ Add Option</button>
                </div>`;
		}

		// validation fields are now in the general validation section above

		return `
            <div class="field-config-panel">
                <h3>Edit: ${escapeHtml(field.label || field.name)}</h3>

                <div class="config-section">
                    <h4>Basic</h4>
                    <div class="config-row">
                        <div class="config-field">
                            <label for="config-name">Field Name</label>
                            <input type="text" id="config-name" value="${escapeHtml(field.name)}" placeholder="field-name">
                        </div>
                        <div class="config-field">
                            <label for="config-label">Label</label>
                            <input type="text" id="config-label" value="${escapeHtml(field.label || "")}" placeholder="display label">
                        </div>
                    </div>
                    <div class="config-row">
                        <div class="config-field">
                            <label for="config-type">Type</label>
                            <select id="config-type">
                                ${BLUEPRINT_FIELD_TYPES.map(
																																	(t) =>
																																		`<option value="${t.type}" ${field.type === t.type ? "selected" : ""}>${t.label}</option>`,
																																).join("")}
                            </select>
                        </div>
                        <div class="config-field">
                            <label for="config-default">Default Value</label>
                            <input type="text" id="config-default" value="${escapeHtml(String(field.default ?? ""))}" placeholder="default value">
                        </div>
                    </div>
                </div>

                <div class="config-section">
                    <h4>Appearance</h4>
                    <div class="config-row">
                        <div class="config-field">
                            <label for="config-placeholder">Placeholder</label>
                            <input type="text" id="config-placeholder" value="${escapeHtml(field.placeholder || "")}" placeholder="hint text">
                        </div>
                        <div class="config-field">
                            <label for="config-width">Width</label>
                            <select id="config-width">
                                <option value="100%" ${(field.width || "100%") === "100%" ? "selected" : ""}>Full (100%)</option>
                                <option value="50%" ${(field.width || "100%") === "50%" ? "selected" : ""}>Half (50%)</option>
                                <option value="33%" ${(field.width || "100%") === "33%" ? "selected" : ""}>Third (33%)</option>
                            </select>
                        </div>
                    </div>
                    <div class="config-field">
                        <label for="config-help">Help Text</label>
                        <textarea id="config-help" rows="2" placeholder="helper text shown below the field">${escapeHtml(field.help || "")}</textarea>
                    </div>
                </div>

                <div class="config-section">
                    <h4>Behavior</h4>
                    <div class="config-checkbox">
                        <input type="checkbox" id="config-required" ${field.required ? "checked" : ""}>
                        <label for="config-required">Required field</label>
                    </div>
                    <div class="config-checkbox">
                        <input type="checkbox" id="config-readonly" ${field.readonly || false ? "checked" : ""}>
                        <label for="config-readonly">Read-only</label>
                    </div>
                    <div class="config-checkbox">
                        <input type="checkbox" id="config-hidden" ${field.hidden || false ? "checked" : ""}>
                        <label for="config-hidden">Hidden from form</label>
                    </div>
                </div>

                <div class="config-section">
                    <h4>Validation</h4>
                    <div class="config-row">
                        <div class="config-field">
                            <label for="config-minlength">Min Length</label>
                            <input type="number" id="config-minlength" min="0" value="${field.minLength || ""}" placeholder="none">
                        </div>
                        <div class="config-field">
                            <label for="config-maxlength">Max Length</label>
                            <input type="number" id="config-maxlength" min="0" value="${field.maxLength || ""}" placeholder="none">
                        </div>
                    </div>
                    <div class="config-row">
                        <div class="config-field">
                            <label for="config-min">Min Value</label>
                            <input type="text" id="config-min" value="${field.min === undefined ? "" : field.min}" placeholder="none">
                        </div>
                        <div class="config-field">
                            <label for="config-max">Max Value</label>
                            <input type="text" id="config-max" value="${field.max === undefined ? "" : field.max}" placeholder="none">
                        </div>
                    </div>
                    <div class="config-field">
                        <label for="config-pattern">Pattern (Regex)</label>
                        <input type="text" id="config-pattern" value="${escapeHtml(field.pattern || "")}" placeholder="e.g. ^[A-Z]{3}$">
                    </div>
                    <div class="config-field">
                        <label for="config-pattern-error">Pattern Error Message</label>
                        <input type="text" id="config-pattern-error" value="${escapeHtml(field.patternError || "")}" placeholder="custom error message">
                    </div>
                </div>

                ${typeSpecificHtml}

                <div style="display:flex;gap:var(--space-8px);justify-content:flex-end;margin-top:var(--space-24px);">
                    <button class="btn btn-primary" data-action="updateField" data-params='{"raw":"${index}"}'>Update Field</button>
                </div>
            </div>`;
	}

	/**
	 * Render empty state when no fields exist.
	 */
	function renderBlueprintEmptyState() {
		return `
            <div class="blueprint-empty-state">
                ${icon("align-justify", 48)}
                <h3>No fields defined</h3>
                <p>Click "Add Field" to start building your blueprint.</p>
            </div>`;
	}
	/**
	 * Esc closes the topmost injected modal — the gesture every dialog user
	 * expects. The persistent #confirm-dialog/#prompt-dialog from index.php
	 * hide themselves and are left alone. Wired once, ever.
	 */
	let escCloseWired = false;
	function wireEscClose() {
		if (escCloseWired) return;
		escCloseWired = true;

		document.addEventListener("keydown", (e) => {
			if (e.key !== "Escape") return;
			// A confirm/prompt on top owns the interaction; leave the modal
			// underneath it untouched (prevents re-triggering its Esc guard).
			if (document.querySelector("#confirm-dialog:not(.is-hidden), #prompt-dialog:not(.is-hidden)")) return;
			const open = [...document.querySelectorAll(".modal-overlay")].filter(
				(m) => !m.classList.contains("is-hidden") && m.id !== "confirm-dialog" && m.id !== "prompt-dialog",
			);
			if (open.length === 0) return;
			const top = open[open.length - 1];
			// Guarded modals run their close action so they can confirm first.
			const guardAction = top.dataset.escGuard;
			if (guardAction) {
				const handler = actionRegistry.get(guardAction);
				if (typeof handler === "function") {
			handler();
			return;
				}
			}
			top.remove();
		});
	}

	// GODFILE-22 stage 1 (issue #130): the host seam — the page blueprint
	// editor component calls the app's Escape wiring; the bare name inside
	// the component resolves to this property at call time (the late-binding
	// idiom). Serves the three remaining app.js call sites too.
	window.wireEscClose = wireEscClose;
	// The publications — app.js reads them bare at call time (its
	// renderBlueprintEditor, the presets init).
	window.BLUEPRINT_FIELD_TYPES = BLUEPRINT_FIELD_TYPES;
	window.renderFieldList = renderFieldList;
	window.renderFieldConfigPanel = renderFieldConfigPanel;
	window.renderBlueprintEmptyState = renderBlueprintEmptyState;

	// The init — app.js calls it in initRoutes() (the cut-1 host-seam
	// idiom): same object, same assignment point.
	window.initBlueprintFieldRendering = ({ actionRegistry: registry }) => {
		actionRegistry = registry;
	};
})();
