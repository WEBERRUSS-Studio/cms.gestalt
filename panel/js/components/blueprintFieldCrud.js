/**
 * GODFILE-22 stage 3 — Blueprint Field Operations (issue #177).
 *
 * The second of the Blueprint Editor Functions region's three modules:
 * the field operations — selection, the field-type selector, add /
 * update / remove field, the option rows' add / remove, drag and drop and
 * the keyboard move. The rendering surface lives in
 * blueprintFieldRendering.js; the option-row normalization, the save and
 * the preview in blueprintSavePreview.js.
 *
 * The seven registry registrations ride with the region — components load
 * after app.js, so registerAction resolves at module load time. The state
 * object and the rendering functions resolve through their window
 * publications at call time (the state stays in app.js — see the
 * rendering module's header). The one app.js-local reference, closeModal
 * (addField closes the type-selector modal first), rides
 * initBlueprintFieldCrud — the host-seam idiom. contentArea resolves the
 * way the sibling components do.
 *
 * Publications: showFieldTypeSelector and initDragAndDrop — app.js's
 * renderBlueprintEditor reads both bare at render time.
 */
(() => {
	// The type selector's modal host — resolved at load time (the
	// fileArea.js pattern).
	const contentArea = document.getElementById("content-area");

	// The modal closer — assigned through initBlueprintFieldCrud (below).
	let closeModal;

	/**
	 * Select a field to edit in the config panel.
	 */
	const selectField = (rawIndex) => {
		// Same delegation shape as updateField: the index arrives as a string,
		// and the sidebar's active-class check (i === index) plus the stored
		// activeFieldIndex both compare strictly — a string index silently
		// dropped the active state and poisoned later === comparisons.
		const index = Number(rawIndex);
		if (!Number.isInteger(index)) return;
		blueprintState.activeFieldIndex = index;
		const field = blueprintState.fields[index];
		if (!field) return;

		// Update active state in sidebar
		document.querySelectorAll(".blueprint-field-card").forEach((card, i) => {
			card.classList.toggle("active", i === index);
		});

		// Render config panel
		document.getElementById("blueprint-editor-main").innerHTML =
			renderFieldConfigPanel(field, index);
	};
	registerAction("selectField", selectField);

	/**
	 * Show the field type selector modal — searchable, icon-led, Esc-closeable.
	 */
	function showFieldTypeSelector() {
		const categories = {
			basic: "basic input fields",
			choice: "selection fields",
			media: "file and image",
			advanced: "advanced fields",
		};

		let gridHtml = "";
		for (const [cat, catLabel] of Object.entries(categories)) {
			const types = BLUEPRINT_FIELD_TYPES.filter((t) => t.category === cat);
			if (types.length === 0) continue;
			const cards = types
				.map(
					(t) => `
                            <div class="field-type-option" data-search="${escapeHtml((t.label + " " + t.desc + " " + t.type).toLowerCase())}" data-action="addField" data-params='{"raw":"${t.type}"}'>
                                <div class="type-icon">${icon(t.icon || "type", 18)}</div>
                                <div class="type-name">${escapeHtml(t.label)}</div>
                                <div class="type-desc">${escapeHtml(t.desc)}</div>
                            </div>`,
				)
				.join("");
			gridHtml += `
                <div class="field-type-category">
                    <div class="field-type-category-label">${escapeHtml(catLabel)}</div>
                    <div class="field-type-grid">${cards}</div>
                </div>`;
		}

		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="field-type-modal">
                <div class="modal" style="max-width:640px;">
                    <div class="modal-header">
                        <h3>Add Field</h3>
                        <button class="modal-close" data-action="closeModal" aria-label="Close">&times;</button>
                    </div>
                    <div class="modal-body">
                        <input type="search" id="field-type-search" class="field-type-search" placeholder="Filter field types\u2026" autocomplete="off">
                        ${gridHtml}
                        <p class="field-type-no-match" hidden>No field type matches that filter.</p>
                    </div>
                </div>
            </div>`,
		);

		initFieldTypeSearch();
		wireEscClose();
	}

	/**
	 * Filter the type grid as the user types; a category hides when empty,
	 * and the modal tells the truth when nothing matches at all.
	 */
	function initFieldTypeSearch() {
		const input = document.getElementById("field-type-search");
		const modal = document.getElementById("field-type-modal");
		if (!input || !modal) return;

		input.addEventListener("input", () => {
			const q = input.value.trim().toLowerCase();
			let hits = 0;
			modal.querySelectorAll(".field-type-option").forEach((opt) => {
				const on = q === "" || (opt.dataset.search || "").includes(q);
				opt.hidden = !on;
				if (on) hits++;
			});
			modal.querySelectorAll(".field-type-category").forEach((cat) => {
				cat.hidden = cat.querySelectorAll(".field-type-option:not([hidden])").length === 0;
			});
			const none = modal.querySelector(".field-type-no-match");
			if (none) none.hidden = hits !== 0;
		});
		input.focus();
	}


	/**
	 * Add a new field to the blueprint.
	 */
	const addField = (type) => {
		closeModal();

		// Generate unique field name
		const baseName = type.toLowerCase();
		let fieldName = baseName;
		let counter = 1;
		while (blueprintState.fields.some((f) => f.name === fieldName)) {
			fieldName = `${baseName}_${counter}`;
			counter++;
		}

		const newField = {
			name: fieldName,
			type: type,
			label: fieldName
				.replace(/[-_]/g, " ")
				.replace(/\b\w/g, (c) => c.toUpperCase()),
			required: false,
			default:
				type === "checkbox"
					? false
					: type === "tags" || type === "multiselect"
						? []
						: "",
			placeholder: "",
			help: "",
			width: "100%",
			readonly: false,
			hidden: false,
			options: [],
			min: null,
			max: null,
			maxlength: null,
			pattern: "",
		};

		blueprintState.fields.push(newField);
		blueprintState.activeFieldIndex = blueprintState.fields.length - 1;

		// Re-render
		document.getElementById("blueprint-field-list").innerHTML = renderFieldList();
		document.getElementById("blueprint-editor-main").innerHTML =
			renderFieldConfigPanel(newField, blueprintState.activeFieldIndex);
		initDragAndDrop();

		// Update field count in sidebar
		const sidebarH4 = document.querySelector(".blueprint-editor-sidebar h4");
		if (sidebarH4)
			sidebarH4.textContent = i18n.t("blueprint.fields_heading", { count: blueprintState.fields.length });
	};
	registerAction("addField", addField);

	/**
	 * Update a field after editing in the config panel.
	 */
	const updateField = (rawIndex) => {
		// The delegated index arrives as a string (data-params '{"raw":"0"}').
		// The duplicate check below compares with !== — a string index never
		// equals the loop's number, so the field was compared against itself
		// and every update was rejected as a duplicate (measured: the
		// QUALITY-52 wave A job's relabel died on `Field name "title" is
		// already in use.` for a field named title). Normalize once, here.
		const index = Number(rawIndex);
		if (!Number.isInteger(index)) return;
		const field = blueprintState.fields[index];
		if (!field) return;

		// Read values from config panel
		const nameEl = document.getElementById("config-name");
		const labelEl = document.getElementById("config-label");
		const typeEl = document.getElementById("config-type");
		const defaultEl = document.getElementById("config-default");
		const placeholderEl = document.getElementById("config-placeholder");
		const widthEl = document.getElementById("config-width");
		const helpEl = document.getElementById("config-help");
		const requiredEl = document.getElementById("config-required");
		const readonlyEl = document.getElementById("config-readonly");
		const hiddenEl = document.getElementById("config-hidden");

		const newName = nameEl?.value.trim() || field.name;
		const newLabel = labelEl?.value.trim() || newName;
		const newType = typeEl?.value || field.type;

		// Validate field name
		if (!newName || !/^[a-zA-Z_][a-zA-Z0-9_]*$/.test(newName)) {
			showToast(
				"Field name must be alphanumeric with underscores (e.g. my_field).",
				"error",
			);
			return;
		}

		// Check for duplicate names
		const duplicate = blueprintState.fields.some(
			(f, i) => i !== index && f.name === newName,
		);
		if (duplicate) {
			showToast(`Field name "${newName}" is already in use.`, "error");
			return;
		}

		// Update field
		field.name = newName;
		field.label = newLabel;
		field.type = newType;
		field.placeholder = placeholderEl?.value || "";
		field.width = widthEl?.value || "100%";
		field.help = helpEl?.value || "";
		field.required = requiredEl?.checked || false;
		field.readonly = readonlyEl?.checked || false;
		field.hidden = hiddenEl?.checked || false;

		// Handle default value based on type
		const defaultVal = defaultEl?.value || "";
		if (newType === "number") {
			field.default = defaultVal ? Number(defaultVal) : 0;
		} else if (newType === "checkbox") {
			field.default = requiredEl?.checked || false;
		} else if (newType === "tags" || newType === "multiselect") {
			field.default = [];
		} else {
			field.default = defaultVal;
		}

		// Read validation values
		const minlengthEl = document.getElementById("config-minlength");
		const maxlengthEl = document.getElementById("config-maxlength");
		const minEl = document.getElementById("config-min");
		const maxEl = document.getElementById("config-max");
		const patternEl = document.getElementById("config-pattern");
		const patternErrorEl = document.getElementById("config-pattern-error");

		if (minlengthEl)
			field.minLength = minlengthEl.value ? Number(minlengthEl.value) : null;
		if (maxlengthEl)
			field.maxLength = maxlengthEl.value ? Number(maxlengthEl.value) : null;
		if (minEl)
			field.min = minEl.value
				? isNaN(Number(minEl.value))
					? minEl.value
					: Number(minEl.value)
				: null;
		if (maxEl)
			field.max = maxEl.value
				? isNaN(Number(maxEl.value))
					? maxEl.value
					: Number(maxEl.value)
				: null;
		if (patternEl) field.pattern = patternEl.value || "";
		if (patternErrorEl) field.patternError = patternErrorEl.value || "";

		// Read options for select/multiselect
		if (["select", "multiselect"].includes(newType)) {
			const optionValues = document.querySelectorAll(".option-value");
			const optionLabels = document.querySelectorAll(".option-label");
			field.options = [];
			optionValues.forEach((optVal, i) => {
				const val = optVal.value.trim();
				const lbl = optionLabels[i]?.value.trim() || val;
				if (val) field.options.push({ value: val, label: lbl });
			});
		}

		// Re-render sidebar and config panel. Restore only the same Update
		// button that owned focus; another surface keeps its focus.
		const updateButtonParams = document.activeElement?.closest?.(
			'#blueprint-editor-main [data-action="updateField"]',
		)?.dataset.params;
		document.getElementById("blueprint-field-list").innerHTML = renderFieldList();
		document.getElementById("blueprint-editor-main").innerHTML =
			renderFieldConfigPanel(field, index);
		initDragAndDrop();
		if (updateButtonParams) {
			const restoredButton = Array.from(
				document.querySelectorAll(
					'#blueprint-editor-main [data-action="updateField"]',
				),
			).find((button) => button.dataset.params === updateButtonParams);
			restoredButton?.focus();
		}

		showToast(i18n.t("toast.field_updated"), "success", 2000);
	};
	registerAction("updateField", updateField);

	/**
	 * Remove a field from the blueprint.
	 */
	const removeField = async (index) => {
		const field = blueprintState.fields[index];
		if (!field) return;

		if (
			!(await showConfirm(
				i18n.t("confirm.remove_field").replace("{name}", field.label || field.name),
			))
		)
			return;

		blueprintState.fields.splice(index, 1);

		// Adjust active index
		if (blueprintState.activeFieldIndex >= blueprintState.fields.length) {
			blueprintState.activeFieldIndex = blueprintState.fields.length - 1;
		}

		// Re-render
		document.getElementById("blueprint-field-list").innerHTML = renderFieldList();

		if (blueprintState.fields.length > 0) {
			document.getElementById("blueprint-editor-main").innerHTML =
				renderFieldConfigPanel(
					blueprintState.fields[blueprintState.activeFieldIndex],
					blueprintState.activeFieldIndex,
				);
		} else {
			document.getElementById("blueprint-editor-main").innerHTML =
				renderBlueprintEmptyState();
		}

		initDragAndDrop();

		// Update field count
		const sidebarH4 = document.querySelector(".blueprint-editor-sidebar h4");
		if (sidebarH4)
			sidebarH4.textContent = i18n.t("blueprint.fields_heading", { count: blueprintState.fields.length });

		showToast(`Field "${field.label || field.name}" removed.`, "success", 2000);
	};
	registerAction("removeField", removeField);

	/**
	 * Add an option to a select/multiselect field.
	 */
	const addOption = (fieldIndex) => {
		const field = blueprintState.fields[fieldIndex];
		if (!field || !["select", "multiselect"].includes(field.type)) return;

		if (!Array.isArray(field.options)) field.options = [];
		field.options.push({ value: "", label: "" });

		// Re-render config panel
		document.getElementById("blueprint-editor-main").innerHTML =
			renderFieldConfigPanel(field, fieldIndex);
	};
	registerAction("addOption", addOption);

	/**
	 * Remove an option from a select/multiselect field.
	 */
	const removeOption = (fieldIndex, optionIndex) => {
		const field = blueprintState.fields[fieldIndex];
		if (!field || !Array.isArray(field.options)) return;

		field.options.splice(optionIndex, 1);

		// Re-render config panel
		document.getElementById("blueprint-editor-main").innerHTML =
			renderFieldConfigPanel(field, fieldIndex);
	};
	registerAction("removeOption", removeOption);

	/**
	 * Initialize drag and drop for field reordering.
	 */
	function initDragAndDrop() {
		const cards = document.querySelectorAll(".blueprint-field-card");
		cards.forEach((card) => {
			card.addEventListener("dragstart", handleDragStart);
			card.addEventListener("dragover", handleDragOver);
			card.addEventListener("dragenter", handleDragEnter);
			card.addEventListener("dragleave", handleDragLeave);
			card.addEventListener("drop", handleDrop);
			card.addEventListener("dragend", handleDragEnd);
		});
	}

	function handleDragStart(e) {
		blueprintState.dragIndex = parseInt(this.dataset.index);
		this.classList.add("dragging");
		e.dataTransfer.effectAllowed = "move";
		e.dataTransfer.setData("text/plain", this.dataset.index);
	}

	function handleDragOver(e) {
		e.preventDefault();
		e.dataTransfer.dropEffect = "move";
	}

	function handleDragEnter(e) {
		e.preventDefault();
		this.classList.add("dragging");
	}

	function handleDragLeave() {
		this.classList.remove("dragging");
	}

	function handleDrop(e) {
		e.preventDefault();
		this.classList.remove("dragging");

		const targetIndex = parseInt(this.dataset.index);
		const dragIndex = blueprintState.dragIndex;

		if (dragIndex === -1 || dragIndex === targetIndex) return;

		// Reorder fields
		const [movedField] = blueprintState.fields.splice(dragIndex, 1);
		blueprintState.fields.splice(targetIndex, 0, movedField);

		// Adjust active index
		if (blueprintState.activeFieldIndex === dragIndex) {
			blueprintState.activeFieldIndex = targetIndex;
		}

		// Re-render
		document.getElementById("blueprint-field-list").innerHTML = renderFieldList();
		if (blueprintState.fields.length > 0) {
			document.getElementById("blueprint-editor-main").innerHTML =
				renderFieldConfigPanel(
					blueprintState.fields[blueprintState.activeFieldIndex],
					blueprintState.activeFieldIndex,
				);
		}

		initDragAndDrop();
	}

	function handleDragEnd() {
		this.classList.remove("dragging");
		document
			.querySelectorAll(".blueprint-field-card")
			.forEach((c) => c.classList.remove("dragging"));
		blueprintState.dragIndex = -1;
	}

	/**
	 * Keyboard-accessible alternative to drag-and-drop reordering.
	 * Moves the field at `index` one slot up (direction -1) or down (direction 1).
	 */
	const moveField = (index, direction) => {
		const newIndex = index + direction;
		if (newIndex < 0 || newIndex >= blueprintState.fields.length) return;

		const [movedField] = blueprintState.fields.splice(index, 1);
		blueprintState.fields.splice(newIndex, 0, movedField);

		if (blueprintState.activeFieldIndex === index) {
			blueprintState.activeFieldIndex = newIndex;
		}

		document.getElementById("blueprint-field-list").innerHTML = renderFieldList();
		if (blueprintState.fields.length > 0) {
			document.getElementById("blueprint-editor-main").innerHTML =
				renderFieldConfigPanel(
					blueprintState.fields[blueprintState.activeFieldIndex],
					blueprintState.activeFieldIndex,
				);
		}
		initDragAndDrop();

		// Keep keyboard focus on the moved card so repeated moves stay usable.
		const focusSelector = direction < 0 ? ".field-move-up" : ".field-move-down";
		document
			.querySelector(
				`.blueprint-field-card[data-index="${newIndex}"] ${focusSelector}`,
			)
			?.focus();
	};
	registerAction("moveField", moveField);
	// The publications — app.js's renderBlueprintEditor reads them bare at
	// render time.
	window.showFieldTypeSelector = showFieldTypeSelector;
	window.initDragAndDrop = initDragAndDrop;

	// The init — app.js calls it in initRoutes() (the cut-1 host-seam
	// idiom): same object, same assignment point.
	window.initBlueprintFieldCrud = ({ closeModal: closer }) => {
		closeModal = closer;
	};
})();
