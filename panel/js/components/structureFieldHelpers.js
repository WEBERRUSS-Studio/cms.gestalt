/**
 * GODFILE-22 stage 1 — Structure Field Helpers (issue #130).
 *
 * The region issue #111's remaining-mass map measured (247 lines, verdict
 * "inbound-only entanglement") moved verbatim out of app.js: the structure
 * block widget's helpers — render one block (input builder + header +
 * move/remove controls), add/remove/move blocks, keep the chrome (titles,
 * params, control names) re-indexed after every change.
 *
 * The 4 actions reach the module through the registry (registerAction —
 * the registry needs no seam). The one inbound reference — app.js's
 * generateFieldHtml calls renderStructureBlock at render time — resolves
 * through the host seam below: the component publishes its renderer on
 * window next to its scope, the late-binding idiom cut 4 established
 * (this time component → window; the map's "component-side
 * renderStructureBlock seam").
 *
 * Free variables, all window globals resolved at call time: escapeHtml,
 * i18n, icon (icons.js, loaded before every component), registerAction,
 * document, JSON, Number. Measured: the region carries NO closure
 * reference — the map's collectGlobalsFormData mention is a comment hit
 * only; zero declared resolutions.
 */
(() => {

	// ── Structure Field Helpers ──────────────────────────────

	function structureBlockTitle(fieldEl, block, index) {
		// The header describes the block: the first sub-field value carries the
		// meaning ("1 · Instagram"), the ordinal carries the position. An empty
		// block still needs a name, so it falls back to the plain label.
		const first = firstSubfieldName(fieldEl);
		const control = first
			? block.querySelector(`[name$="].${first}"]`)
			: block.querySelector("input, textarea, select");
		const value = control ? String(control.value ?? "").trim() : "";
		if (value) return `${index + 1} \u00b7 ${value}`;
		return `${i18n.t("structure.block_label")} ${index + 1}`;
	}

	function firstSubfieldName(fieldEl) {
		try {
			const fields = JSON.parse(
				(fieldEl.querySelector(".structure-blocks") || {}).dataset
					?.structureFields || "[]",
			);
			return fields[0] ? fields[0].name : "";
		} catch {
			return "";
		}
	}

	// Re-index everything that encodes a block's position: the data-index, the
	// header, the move/remove params, and the control names. The name carries the
	// slot that collectGlobalsFormData folds by, so renumbering the header without
	// the names leaves the transport out of order — and a later add then reuses a
	// name that is already in the DOM.
	function refreshStructureChrome(fieldName) {
		const fieldEl = document.querySelector(
			`[data-field-name="${escapeHtml(fieldName)}"]`,
		);
		if (!fieldEl) return;
		const blocks = [...fieldEl.querySelectorAll(".structure-block")];
		blocks.forEach((block, i) => {
			block.dataset.index = i;
			const title = block.querySelector(".structure-block-title");
			if (title) title.textContent = structureBlockTitle(fieldEl, block, i);
			const moveUp = block.querySelector(".structure-move-up");
			if (moveUp) {
				moveUp.disabled = i === 0;
				moveUp.dataset.params = JSON.stringify({
					fieldName,
					blockIndex: i,
					direction: "up",
				});
			}
			const moveDown = block.querySelector(".structure-move-down");
			if (moveDown) {
				moveDown.disabled = i === blocks.length - 1;
				moveDown.dataset.params = JSON.stringify({
					fieldName,
					blockIndex: i,
					direction: "down",
				});
			}
			const removeBtn = block.querySelector(".structure-remove-btn");
			if (removeBtn) {
				removeBtn.dataset.params = JSON.stringify({
					fieldName,
					blockIndex: i,
				});
			}
			block
				.querySelectorAll("input, textarea, select")
				.forEach((control) => {
					if (!control.name) return;
					control.name = control.name.replace(/\[\d+\]/, `[${i}]`);
				});
		});
	}

	// Title without a DOM lookup — used while the block markup is still a string.
	function structureBlockTitleForData(structureFields, blockData, index) {
		const first = structureFields[0];
		const value = first ? String(blockData[first.name] ?? "").trim() : "";
		if (value) return `${index + 1} \u00b7 ${value}`;
		return `${i18n.t("structure.block_label")} ${index + 1}`;
	}

	/**
	 * One structure sub-field's input element. The <label for> lives in
	 * renderStructureBlock's wrapper — this builder owns only the input, so
	 * the label/input pair is assembled in one place. An unknown type falls
	 * back to text: the shape every consumer saw before the flow-mapping
	 * parser fix (QUALITY-52) delivered declared sub-field types.
	 */
	function renderStructureFieldInput(fieldName, index, field, val, inputId) {
		const name = `${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}`;
		const id = `id="${escapeHtml(inputId)}"`;
		const ph = `placeholder="${escapeHtml(field.label || field.name)}"`;
		switch (field.type) {
			case "textarea":
			case "markdown":
				return `<textarea ${id} name="${name}" rows="3" ${ph}>${escapeHtml(val)}</textarea>`;
			case "number":
				return `<input type="number" ${id} name="${name}" value="${escapeHtml(val)}" ${ph}>`;
			case "date":
				return `<input type="date" ${id} name="${name}" value="${escapeHtml(val)}">`;
			case "time":
				return `<input type="time" ${id} name="${name}" value="${escapeHtml(val)}">`;
			case "url":
				return `<input type="url" ${id} name="${name}" value="${escapeHtml(val)}" ${ph}>`;
			case "email":
				return `<input type="email" ${id} name="${name}" value="${escapeHtml(val)}" ${ph}>`;
			default:
				return `<input type="text" ${id} name="${name}" value="${escapeHtml(val)}" ${ph}>`;
		}
	}

	function renderStructureBlock(
		fieldName,
		structureFields,
		blockData,
		index,
		total,
	) {
		const count = Number.isInteger(total) ? total : index + 1;
		let fieldsHtml = "";
		structureFields.forEach((field, fieldIndex) => {
			const val = blockData[field.name] || "";
			// The label/input association follows the house pattern
			// (generateFieldHtml: <label for> + id="field-…") — without it the
			// sub-field inputs carried placeholder-only accessible names
			// (measured: 52 name findings on the page editor, a11y sweep
			// 2026-12-11, QUALITY-52).
			const inputId = `field-${fieldName}-${index}-${field.name}`;
			// The first sub-field titles the block, so its edits must refresh the
			// header. The attribute sits on the wrapper: input events bubble and the
			// delegation resolves them with closest() — no markup splicing.
			const syncAttr =
				fieldIndex === 0
					? ` data-action-input="updateStructureBlockTitle" data-params='{"raw":"${escapeHtml(fieldName)}"}'`
					: "";
			const inputHtml = renderStructureFieldInput(fieldName, index, field, val, inputId);
			fieldsHtml += `<div class="structure-field-item"${syncAttr}><label for="${escapeHtml(inputId)}">${escapeHtml(field.label || field.name)}</label>${inputHtml}</div>`;
		});
		// Same control pattern the blueprint editor already uses for field reorder
		// (.field-reorder-controls): chevron buttons, disabled at the ends.
		const moveUp = `<button type="button" class="structure-move-btn structure-move-up" data-action="moveStructureBlock" data-params='{"fieldName":"${escapeHtml(fieldName)}","blockIndex":${index},"direction":"up"}' title="${escapeHtml(i18n.t("structure.move_up"))}" aria-label="${escapeHtml(i18n.t("structure.move_up"))}"${index === 0 ? " disabled" : ""}>${icon("chevron-up", 16)}</button>`;
		const moveDown = `<button type="button" class="structure-move-btn structure-move-down" data-action="moveStructureBlock" data-params='{"fieldName":"${escapeHtml(fieldName)}","blockIndex":${index},"direction":"down"}' title="${escapeHtml(i18n.t("structure.move_down"))}" aria-label="${escapeHtml(i18n.t("structure.move_down"))}"${index === count - 1 ? " disabled" : ""}>${icon("chevron-down", 16)}</button>`;
		return `<div class="structure-block" data-index="${index}">
            <div class="structure-block-header">
                <span class="structure-block-title">${escapeHtml(structureBlockTitleForData(structureFields, blockData, index))}</span>
                <div class="block-actions">
                    ${moveUp}
                    ${moveDown}
                    <button type="button" class="structure-remove-btn" data-action="removeStructureBlock" data-params='{"fieldName":"${escapeHtml(fieldName)}","blockIndex":${index}}' title="${escapeHtml(i18n.t("structure.remove_block"))}" aria-label="${escapeHtml(i18n.t("structure.remove_block"))}">\u00d7</button>
                </div>
            </div>
            <div class="structure-block-content">
                ${fieldsHtml}
            </div>
        </div>`;
	}

	const addStructureBlock = (fieldName, structureId) => {
		const container = document.getElementById(`${structureId}-blocks`);
		if (!container) return;
		// The field schema travels on the container itself (dataset below); the
		// element lookup that used to sit here was never read.
		const blocks = container.querySelectorAll(".structure-block");
		const newIndex = blocks.length;
		// get structure fields from the field definition stored in the container
		const structureFields = JSON.parse(container.dataset.structureFields || "[]");
		const blockHtml = renderStructureBlock(
			fieldName,
			structureFields,
			{},
			newIndex,
		);
		container.insertAdjacentHTML("beforeend", blockHtml);
		// The new block changes the count, so the last block's move-down and the
		// titles are re-derived from the DOM instead of patched by hand.
		refreshStructureChrome(fieldName);
		// scroll to new block
		const newBlock = container.lastElementChild;
		newBlock.scrollIntoView({ behavior: "smooth", block: "center" });
	};
	registerAction("addStructureBlock", addStructureBlock);

	const removeStructureBlock = (fieldName, blockIndex) => {
		const container = document.querySelector(
			`[data-field-name="${escapeHtml(fieldName)}"] .structure-blocks`,
		);
		if (!container) return;
		const block = container.querySelector(
			`.structure-block[data-index="${blockIndex}"]`,
		);
		if (!block) return;
		block.remove();
		// One re-index path for everything positional. The previous version set an
		// inline onclick here *and* left data-params on the button: the document
		// click delegation also fires, so one click removed two blocks.
		refreshStructureChrome(fieldName);
	};
	registerAction("removeStructureBlock", removeStructureBlock);

	const moveStructureBlock = (fieldName, blockIndex, direction) => {
		const container = document.querySelector(
			`[data-field-name="${escapeHtml(fieldName)}"] .structure-blocks`,
		);
		if (!container) return;
		const blocks = [...container.querySelectorAll(".structure-block")];
		const target = Number(blockIndex) + (direction === "up" ? -1 : 1);
		if (target < 0 || target >= blocks.length) return;
		// The blocks are identical containers; only their content differs. Swapping
		// the values keeps every control in its name-slot, so the order the user sees
		// is the order the transport folds.
		const a = [...blocks[Number(blockIndex)].querySelectorAll("input, textarea, select")];
		const b = [...blocks[target].querySelectorAll("input, textarea, select")];
		a.forEach((control, i) => {
			const other = b[i];
			if (!other) return;
			if (control.type === "checkbox") {
				const t = control.checked;
				control.checked = other.checked;
				other.checked = t;
			} else {
				const t = control.value;
				control.value = other.value;
				other.value = t;
			}
		});
		refreshStructureChrome(fieldName);
	};
	registerAction("moveStructureBlock", moveStructureBlock);

	const updateStructureBlockTitle = (fieldName, el) => {
		const block = el.closest(".structure-block");
		const fieldEl = el.closest(".structure-field");
		if (!block || !fieldEl) return;
		const title = block.querySelector(".structure-block-title");
		if (title) {
			title.textContent = structureBlockTitle(
				fieldEl,
				block,
				Number(block.dataset.index || 0),
			);
		}
	};
	registerAction("updateStructureBlockTitle", updateStructureBlockTitle);

	// The host seam (pre-declared in the cut's issue): the one inbound
	// caller — app.js generateFieldHtml's block markup — resolves the bare
	// name at render time. Function declarations hoist, so the publication
	// sits next to the region's end inside this scope.
	window.renderStructureBlock = renderStructureBlock;
})();
