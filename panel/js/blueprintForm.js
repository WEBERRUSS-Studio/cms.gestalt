/**
 * The blueprint form generation subsystem (GODFILE-22 stage 3, issue #160).
 *
 * The Blueprint Form Generation region of the stage-3 map (381 lines @ 5978,
 * 2660-3040) moved out of the app.js IIFE: generateFieldHtml, renderSectionHtml,
 * generateFieldsHtml, isMainContentField and generateFieldsHtmlSplit — the
 * functions that turn a blueprint formSchema into entry-form HTML. The four
 * window publications (generateFieldHtml, generateFieldsHtml,
 * generateFieldsHtmlSplit, renderSectionHtml) move with the region; their
 * panel-globals rows are name-keyed and survive (the cut-11 pattern). The
 * component scripts (entryEditor.js, entryFields.js, entryRender.js) resolve
 * them at call time.
 *
 * The seam: the one app.js-top-level dependency is `fieldOptionRows` (the
 * select/multiselect option-row builder, app.js — still used by the blueprint
 * editor region that stays). It rides a ctx setter: initRoutes() calls
 * initBlueprintForm({ fieldOptionRows }) once, and the functions read the
 * captured reference at call time (the host-seam idiom, cuts 4/12). Every
 * other dependency is a window global resolved bare at call time: escapeHtml
 * and imagePreviewSrc (components/utilities.js), icon (icons.js), store
 * (store.js), i18n (i18n.js), renderStructureBlock
 * (components/structureFieldHelpers.js — the seam its header already names).
 *
 * Stage-3 sequencing (named in the issue): the map lists the stage-3 masses by
 * size, not execution order; the AST-measured entanglement puts this the
 * cleanest of them (one ctx dependency), so it opens stage 3 and proves the
 * pattern — the File-area mass (the largest, most entangled) follows.
 *
 * Load contract: classic script before the orchestrator (the pageEditor /
 * keyboardShortcuts pattern — publishes its init on window); the four function
 * publications land at load time, initBlueprintForm is called from initRoutes.
 * The Jest spec requires the module, inits it, and evaluates it for real.
 */
(() => {
	let fieldOptionRows;

	/**
	 * Init the subsystem with app.js's borrowed dependency. Runs once, from
	 * initRoutes() — the form generators read the captured reference at call
	 * time, long after init.
	 */
	window.initBlueprintForm = function initBlueprintForm(ctx) {
		({ fieldOptionRows } = ctx);
	};

	/**
	 * Generate form field HTML from a blueprint formSchema field definition.
	 * @param {string} name - Field name
	 * @param {object} schema - Field schema from blueprint formSchema
	 * @param {object} [entryData] - Current entry values (null for new entries)
	 * @returns {string} HTML for the form field
	 */
	function generateFieldHtml(name, schema, entryData) {
		// Custom fields live in entryData.fields; well-known fields (title, date…) are at top level
		let value = entryData
			? entryData.fields?.[name] === undefined
				? (entryData[name] ?? schema.default ?? "")
				: entryData.fields[name]
			: (schema.default ?? "");
		// Resolve dynamic default keywords for date/time fields. Blueprints use
		// `default: today` (or `now`), but a literal "today" in a <input type="date">
		// value can't be displayed by the browser and is submitted as an empty
		// string — which the create endpoint rejects (date is required), making
		// new entries impossible to save without manually picking a date.
		if (value === "today" || value === "now") {
			const now = new Date();
			const iso = now.toISOString();
			if (schema.type === "date") {
				value = iso.slice(0, 10); // YYYY-MM-DD
			} else if (schema.type === "time") {
				value = iso.slice(11, 16); // HH:MM
			} else if (schema.type === "datetime" || schema.type === "datetime-local") {
				value = iso.slice(0, 16); // YYYY-MM-DDTHH:MM
			}
		}
		const required = schema.required ? "required" : "";
		const requiredMark = schema.required ? '<span class="required">*</span>' : "";
		const placeholder = schema.placeholder
			? `placeholder="${escapeHtml(schema.placeholder)}"`
			: "";
		const fieldId = "field-" + escapeHtml(name);
		const helpId = fieldId + "-help";
		// A markdown/content field without blueprint help still names its
		// boundary (QUALITY-15): the parser is a documented subset, and the
		// limit belongs where the typing happens, not only in the user guide.
		// A select/multiselect without blueprint help names its door (EDT-08,
		// Decision 0083): the option set is structure the admin edits, so the
		// editor is told where a missing option lives, not handed a raw reject.
		const helpSource = schema.help
			|| (schema.type === "markdown" || schema.type === "content"
				? i18n.t("field.markdown_help")
				: schema.type === "select" || schema.type === "multiselect"
					? i18n.t("field.select_options_hint")
					: "");
		const helpText = helpSource
			? `<div class="help-text" id="${helpId}">${escapeHtml(helpSource)}</div>`
			: "";
		const ariaDescribedby = helpSource ? ` aria-describedby="${helpId}"` : "";
		const readonly = schema.readonly ? "readonly" : "";
		const maxlength = schema.maxlength ? `maxlength="${schema.maxlength}"` : "";
		const widthClass = schema.width === "100%" ? " full-width" : "";
		const ariaInvalid = 'aria-invalid="false"';

		let inputHtml = "";

		switch (schema.type) {
			case "section":
				return "";

			case "text":
				inputHtml = `<input type="text" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${maxlength} ${ariaInvalid}${ariaDescribedby}>`;
				break;

			case "textarea":
				inputHtml = `<textarea name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" rows="4" ${required} ${placeholder} ${readonly} ${maxlength} ${ariaInvalid}${ariaDescribedby}>${escapeHtml(value)}</textarea>`;
				break;

			case "number": {
				const min = schema.min == null ? "" : `min="${schema.min}"`;
				const max = schema.max == null ? "" : `max="${schema.max}"`;
				inputHtml = `<input type="number" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${min} ${max} ${ariaInvalid}${ariaDescribedby}>`;
				break;
			}

			case "email":
				inputHtml = `<input type="email" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${ariaInvalid}${ariaDescribedby}>`;
				break;

			case "url":
				inputHtml = `<input type="url" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${ariaInvalid}${ariaDescribedby}>`;
				break;

			case "tel":
				inputHtml = `<input type="tel" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${maxlength} ${ariaInvalid}${ariaDescribedby} inputmode="tel">`;
				break;

			case "date":
				inputHtml = `<input type="date" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${readonly} ${ariaInvalid}${ariaDescribedby}>`;
				break;

			// EDT-02 (Decision 0075): the written wall time — value and input
			// both speak YYYY-MM-DDTHH:MM; no timezone is stored or implied.
			case "datetime":
			case "datetime-local":
				inputHtml = `<input type="datetime-local" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${readonly} ${ariaInvalid}${ariaDescribedby}>`;
				break;

			case "time":
				inputHtml = `<input type="time" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${readonly} ${ariaInvalid}${ariaDescribedby}>`;
				break;

			case "checkbox": {
				const checked = value ? "checked" : "";
				inputHtml = `
                    <div class="checkbox-wrapper">
                        <input type="checkbox" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" ${checked} ${ariaInvalid}${ariaDescribedby}>
                        <label for="field-${escapeHtml(name)}">${escapeHtml(schema.label)}</label>
                    </div>`;
				break;
			}

			case "select": {
				const selectOptions = fieldOptionRows(schema.options)
					.map(
						(opt) =>
							`<option value="${escapeHtml(opt.value)}" ${value === opt.value ? "selected" : ""}>${escapeHtml(opt.label)}</option>`,
					)
					.join("");
				inputHtml = `<select name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" ${required} ${readonly} ${ariaInvalid}${ariaDescribedby}>${selectOptions}</select>`;
				break;
			}

			case "multiselect": {
				const multiValues = Array.isArray(value) ? value : [];
				const multiOptions = fieldOptionRows(schema.options)
					.map(
						(opt) =>
							`<option value="${escapeHtml(opt.value)}" ${multiValues.includes(opt.value) ? "selected" : ""}>${escapeHtml(opt.label)}</option>`,
					)
					.join("");
				inputHtml = `<select name="${escapeHtml(name)}[]" id="field-${escapeHtml(name)}" multiple ${readonly} ${ariaInvalid}${ariaDescribedby}>${multiOptions}</select>`;
				break;
			}

			case "tags": {
				const tagsValue = Array.isArray(value) ? value.join(", ") : value || "";
				inputHtml = `<input type="text" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" class="tags-input" value="${escapeHtml(tagsValue)}" ${placeholder || 'placeholder="tag1, tag2, tag3"'} ${readonly} ${ariaInvalid}${ariaDescribedby}>`;
				break;
			}

			case "file":
			case "image": {
				const acceptAttr = schema.accept
					? `accept="${escapeHtml(schema.accept)}"`
					: "";
				// formSchema maps 'type' to the input widget ("file"); the semantic
				// type lives in fieldType (with accept as fallback for old schemas).
				const isImage =
					schema.fieldType === "image" ||
					schema.type === "image" ||
					(schema.accept || "").startsWith("image/");
				// EDT-03 (Decision 0077): the value may carry a focus point —
				// the preview renders its marker, the click writes it back.
				const imageFieldValue = isImage
					? parseImageFieldValue(value)
					: { path: "", focus: null };
				const previewSrc = isImage && imageFieldValue.path
					? imagePreviewSrc(imageFieldValue.path)
					: "";
				const previewHtml = isImage
					? `<div class="image-field-preview${previewSrc ? "" : " is-hidden"}" id="field-${escapeHtml(name)}-preview" data-action="setImageFieldFocus" data-params='{"raw":"${escapeHtml(name)}"}' title="${escapeHtml(i18n.t("field.image_focus_hint"))}">
                        <img src="${escapeHtml(previewSrc)}" alt="" loading="lazy">
                        <span class="focus-marker${imageFieldValue.focus ? "" : " is-hidden"}" ${imageFieldValue.focus ? `style="left:${(imageFieldValue.focus.x * 100).toFixed(1)}%;top:${(imageFieldValue.focus.y * 100).toFixed(1)}%"` : ""}></span>
                    </div>`
					: "";
				inputHtml = `
                    <div class="file-input-wrapper">
                        <input type="text" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" class="file-input" value="${escapeHtml(value)}" ${placeholder || 'placeholder="URL or filename"'} ${readonly} ${acceptAttr} ${ariaInvalid}${ariaDescribedby}${isImage ? ` data-action-input="updateImageFieldPreview" data-params='{"raw":"${escapeHtml(name)}"}'` : ""}>
                        <button type="button" class="btn btn-sm btn-outline" data-action="browseFiles" data-params='{"raw":"${escapeHtml(name)}"}'>Browse</button>
                    </div>${previewHtml}`;
				break;
			}

			case "markdown":
				inputHtml = `<textarea name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" class="markdown-editor" rows="8" ${required} ${placeholder || 'placeholder="Write content in Markdown..."'} ${readonly} ${ariaInvalid}${ariaDescribedby}>${escapeHtml(value)}</textarea>`;
				break;

			case "blocks": {
				const blocksRaw =
					typeof value === "string" ? value : value ? JSON.stringify(value) : "[]";
				inputHtml = `
                    <div class="entry-block-editor block-editor-area" data-field="${escapeHtml(name)}"${ariaDescribedby}>
                        <input type="hidden" name="${escapeHtml(name)}" id="entry-blocks-json-${escapeHtml(name)}" value="${escapeHtml(blocksRaw)}">
                        <div class="block-list" id="entry-block-list-${escapeHtml(name)}"></div>
                        <button type="button" class="btn btn-sm btn-outline btn-preview-toggle" id="preview-toggle-btn-${escapeHtml(name)}" data-action="toggleBlockPreview" data-params='{"raw":"${escapeHtml(name)}"}' aria-expanded="false" aria-controls="block-preview-pane-${escapeHtml(name)}">
                            ${icon("eye", 14)} ${escapeHtml(i18n.t("block.preview"))}
                        </button>
                        <div class="block-preview-pane block-preview-pane--inline" id="block-preview-pane-${escapeHtml(name)}" style="display:none">
                            <div class="block-preview-toolbar">
                                <span class="block-preview-label">${icon("eye", 14)} ${escapeHtml(i18n.t("block.preview"))}</span>
                            </div>
                            <div class="block-preview-scroll">
                                <div class="block-preview-content" id="block-preview-content-${escapeHtml(name)}">
                                    <p class="preview-empty-state">${escapeHtml(i18n.t("block.preview_empty"))}</p>
                                </div>
                            </div>
                        </div>
                    </div>`;
				break;
			}

			case "structure": {
				// PANELUI-08: the API delivers a structure field's value as a JSON
				// string (data.content.*), not an array. Array.isArray() rejected the
				// string, so a populated field rendered zero blocks and carried no
				// value into the form — every save (including the autosave) then
				// wrote the field back empty. Decode the string; garbage falls back
				// to the empty list instead of throwing inside the render.
				let structureValue = Array.isArray(value) ? value : [];
				if (!Array.isArray(value) && typeof value === "string" && value.trim() !== "") {
					try {
						const parsed = JSON.parse(value);
						if (Array.isArray(parsed)) structureValue = parsed;
					} catch {
						/* not decodable: render no blocks, keep the field usable */
					}
				}
				const structureFields = schema.fields || [];
				const structureId = `structure-${name}`;
				const fieldsJson = escapeHtml(JSON.stringify(structureFields));
				inputHtml = `
                    <div class="structure-field" id="${structureId}" data-field-name="${escapeHtml(name)}"${ariaDescribedby}>
                        <div class="structure-blocks" id="${structureId}-blocks" data-structure-fields="${fieldsJson}">
                            ${structureValue.map((block, i) => renderStructureBlock(name, structureFields, block, i, structureValue.length)).join("")}
                        </div>
                        <button type="button" class="structure-add-btn" data-action="addStructureBlock" data-params='{"fieldName":"${escapeHtml(name)}","structureId":"${structureId}"}'>
                            ${escapeHtml(i18n.t("structure.add_block"))}
                        </button>
                    </div>`;
				break;
			}

			default:
				inputHtml = `<input type="text" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${ariaInvalid}${ariaDescribedby}>`;
		}

		// E33: aria-describedby is part of each control template. It used to be spliced
		// in afterwards with /^<([a-zA-Z0-9_-]+)/ -> "$1" + ariaDescribedby, which drops
		// the leading "<": every field with help text rendered its control as literal
		// text (no input element at all) and could not be filled.
		const enhancedInput = inputHtml;
		// T2-4: Resolve locale-specific label
		const currentLocale = store.get("currentLocale") || "en";
		const localeLabelKey = "label_" + currentLocale;
		const resolvedLabel = schema[localeLabelKey] ?? schema.label ?? name;
		return `<div class="form-field${widthClass}">
            <label for="field-${escapeHtml(name)}">${escapeHtml(resolvedLabel)} ${requiredMark}</label>
            ${enhancedInput}
            ${helpText}
        </div>`;
	}

	/**
	 * Generate grouped field HTML from a formSchema (with section dividers).
	 * Returns only the fields HTML — no container, header, or form tag.
	 * Works for both Entry data shape (data.fields[name]) and Page data shape (data[name]).
	 * The generateFieldHtml() function checks entryData.fields?.[name] first, then falls back to entryData[name], so pages with a flat data object work correctly via the fallback path.
	 */
	/**
	 * Render a collapsible form section (PANELUI-06). The header is an <h3>
	 * wrapping a real <button> — the heading keeps the "group of fields"
	 * semantics, the button is the accessible toggle target. Open/closed state
	 * and aria-controls ids are wired after render by window.FormSections.
	 * Shared with the entry editor (exposed as window.renderSectionHtml).
	 */
	function renderSectionHtml(sectionSchema, fieldsHtml) {
		const title = sectionSchema.label || sectionSchema.name;
		return `
    <div class="form-section" data-section="${escapeHtml(title)}">
        <h3 class="form-section-header">
            <button type="button" class="form-section-toggle" aria-expanded="true">
                <span class="form-section-text">
                    <span class="form-section-title">${escapeHtml(title)}</span>
                    ${sectionSchema.help ? `<span class="form-section-description">${escapeHtml(sectionSchema.help)}</span>` : ""}
                </span>
                <span class="form-section-chevron">${icon("chevron-down", 16)}</span>
            </button>
        </h3>
        <div class="form-section-fields form-grid">
            ${fieldsHtml}
        </div>
    </div>`;
	}

	function generateFieldsHtml(formSchema, data) {
		if (!formSchema || Object.keys(formSchema).length === 0) {
			return "";
		}

		const fields = Object.entries(formSchema);
		let formFieldsHtml = "";
		let currentSection = null;
		let sectionFieldsHtml = "";

		const closeSection = () => {
			if (currentSection) {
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
				sectionFieldsHtml += generateFieldHtml(name, schema, data);
			} else {
				formFieldsHtml += generateFieldHtml(name, schema, data);
			}
		});

		closeSection();

		return formFieldsHtml;
	}

	/**
	 * A field belongs in the main content column if it's one of the long-form
	 * body types; everything else (status, date, tags, image, short text, ...)
	 * is metadata and belongs in the sidebar.
	 */
	function isMainContentField(schema) {
		// Blueprint.php normalizes type:"markdown" into type:"textarea" with
		// editor:"markdown" for the client — check both forms.
		return (
			["blocks", "markdown", "structure"].includes(schema.type) ||
			schema.editor === "markdown"
		);
	}

	/**
	 * Same grouping logic as generateFieldsHtml(), but splits the result into
	 * a main-content column and a metadata sidebar. "title" always stays in
	 * main (the caller renders it first, outside either bucket); everything
	 * else is routed by isMainContentField(). Sections are kept intact and
	 * placed in whichever bucket contains their fields — if a section has
	 * fields in both, the section renders once per bucket with only the
	 * fields that belong there.
	 */
	function generateFieldsHtmlSplit(formSchema, data) {
		if (!formSchema || Object.keys(formSchema).length === 0) {
			return { main: "", sidebar: "" };
		}

		const fields = Object.entries(formSchema);
		let mainHtml = "";
		let sidebarHtml = "";
		let currentSection = null;
		let sectionFields = { main: "", sidebar: "" };

		const closeSection = () => {
			if (currentSection) {
				["main", "sidebar"].forEach((bucket) => {
					if (!sectionFields[bucket]) return;
					const html = renderSectionHtml(currentSection, sectionFields[bucket]);
					if (bucket === "main") mainHtml += html;
					else sidebarHtml += html;
				});
				sectionFields = { main: "", sidebar: "" };
				currentSection = null;
			}
		};

		fields.forEach(([name, schema]) => {
			if (schema.type === "section") {
				closeSection();
				currentSection = schema;
				return;
			}
			if (name === "title") return; // rendered separately, at the top of main

			const bucket = isMainContentField(schema) ? "main" : "sidebar";
			const html = generateFieldHtml(name, schema, data);
			if (currentSection) {
				sectionFields[bucket] += html;
			} else if (bucket === "main") {
				mainHtml += html;
			} else {
				sidebarHtml += html;
			}
		});

		closeSection();

		return { main: mainHtml, sidebar: sidebarHtml };
	}

	// Expose globally for component scripts (entryEditor.js)
	window.generateFieldHtml = generateFieldHtml;
	window.generateFieldsHtml = generateFieldsHtml;
	window.generateFieldsHtmlSplit = generateFieldsHtmlSplit;
	window.renderSectionHtml = renderSectionHtml;
})();
