/**
 * GODFILE-22 stage 3 — Blueprint Save + Preview (issue #177).
 *
 * The third of the Blueprint Editor Functions region's three modules: the
 * option-row normalization, the save (payload assembly + the store call)
 * and the form preview. The rendering surface lives in
 * blueprintFieldRendering.js; the field operations in
 * blueprintFieldCrud.js.
 *
 * The state object resolves through app.js's window.blueprintState
 * publication; fieldOptionRows publishes (app.js's initRoutes hands it to
 * initBlueprintForm, the rendering module's config panel reads it bare at
 * call time). contentArea resolves the way the sibling components do (the
 * preview appends its parsed nodes there). No app.js-local reference —
 * no init function.
 *
 * Publications: fieldOptionRows, saveBlueprint, previewBlueprintForm.
 */
(() => {
	const contentArea = document.getElementById("content-area");


	/**
	 * Save the blueprint to the server.
	 */

	/**
	 * The option rows a select-like field renders, whatever shape the blueprint
	 * stored. A hand-authored _config.yml keeps {value: label} maps while the
	 * blueprint editor works with {value, label} rows — and every renderer here
	 * assumed the row form, so previewing a blueprint with select options threw
	 * "(schema.options || []).map is not a function".
	 */
	function fieldOptionRows(options) {
		if (!options) {
			return [];
		}
		if (Array.isArray(options)) {
			return options.map((opt) => {
				const isRow = opt !== null && typeof opt === "object";
				const value = isRow ? (opt.value ?? "") : String(opt);
				const label = isRow ? (opt.label ?? opt.value ?? "") : String(opt);
				return { value, label };
			});
		}
		return Object.entries(options).map(([value, label]) => ({
			value,
			label: label ?? value,
		}));
	}
	/**
	 * Normalize a field's options into the {value: label} map the blueprint
	 * stores. Accepts the stored map as well as the editor's list of rows;
	 * returns null when there is nothing to store.
	 */
	function normalizeFieldOptions(options) {
		if (!options) {
			return null;
		}

		const map = {};
		if (Array.isArray(options)) {
			for (const opt of options) {
				const isRow = opt !== null && typeof opt === "object";
				const value = isRow ? opt.value : opt;
				if (value === undefined || value === null || value === "") {
					continue;
				}
				map[value] = (isRow && opt.label) || value;
			}
		} else {
			Object.assign(map, options);
		}

		return Object.keys(map).length > 0 ? map : null;
	}
	async function saveBlueprint(collectionName) {
		// Build blueprint payload from fields array
		const fields = {};
		for (const field of blueprintState.fields) {
			// let, not const: the value is rebuilt below (strip empty keys), and a
			// const declaration made that line throw "Assignment to constant
			// variable" — saving a blueprint silently did nothing.
			let fieldData = {
				type: field.type,
				label: field.label,
				required: field.required || null,
				default: field.default,
				placeholder: field.placeholder || null,
				help: field.help || null,
				width: field.width === "100%" ? null : field.width,
				readonly: field.readonly || null,
				hidden: field.hidden || null,
				pattern: field.pattern || null,
				min: field.min,
				max: field.max,
				maxlength: field.maxlength,
			};

			// Options for select/multiselect. They arrive in two shapes: the
			// {value: label} map from the stored blueprint and the editor's own
			// list of rows. The check used to be field.options.length > 0, which is
			// undefined for a map — so every loaded select field lost its options
			// (and their labels) the moment the blueprint was saved.
			if (["select", "multiselect"].includes(field.type)) {
				const options = normalizeFieldOptions(field.options);
				if (options) {
					fieldData.options = options;
				}
			}

			// Remove null values for cleaner output
			fieldData = Object.fromEntries(
				Object.entries(fieldData).filter(([, v]) => v !== null),
			);

			fields[field.name] = fieldData;
		}

		const blueprintPayload = { fields };

		showLoading();
		try {
			const result = await store.updateCollectionBlueprint(
				collectionName,
				blueprintPayload,
			);

			if (result?.success) {
				showToast(i18n.t("toast.blueprint_saved"), "success");
				// Reload collection to get fresh data
				await store.loadCollection(collectionName);
			} else {
				showToast(result?.message || "Failed to save blueprint.", "error");
			}
		} finally {
			hideLoading();
		}
	}

	/**
	 * Preview the entry form based on current blueprint.
	 */
	function previewBlueprintForm(collectionName) {
		// Build a temporary formSchema from the editor fields
		const formSchema = {};
		for (const field of blueprintState.fields) {
			formSchema[field.name] = {
				type: field.type,
				label: field.label,
				name: field.name,
				required: field.required || false,
				placeholder: field.placeholder || "",
				help: field.help || "",
				width: field.width || "100%",
				readonly: false,
				default: field.default,
				options: fieldOptionRows(field.options),
			};
		}

		// Render preview in a modal
		const formHtml = TranslationUX.renderEntryForm(
			formSchema,
			null,
			collectionName,
			"",
		);

		// Parsed through DOMParser (the safeRender pattern) and appended node
		// by node instead of insertAdjacentHTML — every dynamic value has
		// already passed escapeHtml in renderEntryForm.
		const modalDoc = new DOMParser().parseFromString(
			`
            <div class="modal-overlay" id="blueprint-preview-modal">
                <div class="modal" style="max-width:700px;">
                    <div class="modal-header">
                        <h3>Form Preview</h3>
                        <button class="modal-close" data-action="closeModal">&times;</button>
                    </div>
						<div class="modal-body" style="max-height:70vh;overflow-y:auto;">
                        ${formHtml}
                    </div>
                </div>
            </div>`,
			"text/html",
		);
		// Snapshot the list first: `body.childNodes` is LIVE, and appending a node
		// moves it out of the source, so iterating it directly steps over every
		// second node (measured: 5 top-level nodes -> 2 silently left behind). Today
		// this template parses to a single node, so the bug is latent, not visible —
		// it would start eating markup the moment a second top-level node is added.
		[...modalDoc.body.childNodes].forEach((node) => contentArea.appendChild(node));
		// The preview form is a separate DOM node from any editor — enhance it
		// under its own scope so the modal sections default to expanded and do
		// not share state with a real editor form.
		window.FormSections?.enhance(
			document.getElementById("blueprint-preview-modal"),
			`preview:${collectionName}`,
		);
		window.FieldConditions?.enhance(
			document.getElementById("blueprint-preview-modal")?.querySelector("form")
				|| document.getElementById("blueprint-preview-modal"),
			formSchema,
		);
	}
	// The publications — app.js reads them bare (the initBlueprintForm
	// hand-off at initRoutes time; renderBlueprintEditor's buttons at
	// render time); the rendering module reads fieldOptionRows at call time.
	window.fieldOptionRows = fieldOptionRows;
	window.saveBlueprint = saveBlueprint;
	window.previewBlueprintForm = previewBlueprintForm;
})();
