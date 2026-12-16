/**
 * GODFILE-22 stage 3 — Collection Create Wizard (issue #162).
 *
 * The region the stage-3 map measured moved verbatim out of app.js: the
 * collection create wizard (4 steps + the field builder). The 6 actions
 * reach the module through the registry (registerAction — the registry
 * needs no seam); the 7th (wizardColNameChanged) registered in app.js's
 * tail cluster moves with the wizard — its body verbatim (the one named
 * adaptation of the cut; app.js loses the registration, not the code).
 *
 * Free variables, all window globals resolved at call time: escapeHtml,
 * i18n, icon, store, router, showToast, showLoading, hideLoading,
 * registerAction. The one declared resolution: contentArea — resolved here
 * the way components/collectionActions.js resolves it (components load
 * after app.js); the body line that reads it stays verbatim.
 */
(() => {
	const contentArea = document.getElementById("content-area");

	// ── Collection Create Wizard ──────────────────────────────

	// Wizard state
	let collectionWizardState = {
		step: 1,
		name: "",
		title: "",
		template: "",
		entryTemplate: "",
		fields: [],
	};

	// PANELUI-15 (issue #516): the wizard joins the dialog contract
	// (QUALITY-46/52) — measured: focus stayed on the opener button, Tab
	// left the modal, and closing dropped focus to the document. The open
	// captures the trigger, focuses the close button and traps; the family's
	// close (the overlay's Escape, the close buttons, and the success path —
	// all ride closeCollectionWizard) releases and returns.
	let wizardTrapRelease = null;
	let wizardTrapTrigger = null;

	const armWizardTrap = () => {
		const modal = document.getElementById("create-collection-modal");
		if (!modal) return;
		// A navigation can remove an open modal without the close path —
		// arming again releases the previous trap so listeners never stack.
		if (wizardTrapRelease) wizardTrapRelease();
		wizardTrapTrigger = document.activeElement;
		modal.querySelector(".modal-close")?.focus();
		wizardTrapRelease = trapDialogFocus(modal, closeCollectionWizard);
	};

	const showCreateCollectionModal = () => {
		collectionWizardState = {
			step: 1,
			name: "",
			title: "",
			template: "",
			entryTemplate: "",
			fields: [],
		};

		const fieldTypes = [
			{ type: "text", label: "field.text", desc: "field.text_desc" },
			{
				type: "textarea",
				label: "field.textarea",
				desc: "field.textarea_desc",
			},
			{ type: "number", label: "field.number", desc: "field.number_desc" },
			{ type: "email", label: "field.email", desc: "field.email_desc" },
			{ type: "tel", label: "field.tel", desc: "field.tel_desc" },
			{ type: "url", label: "field.url", desc: "field.url_desc" },
			{ type: "date", label: "field.date", desc: "field.date_desc" },
			{ type: "time", label: "field.time", desc: "field.time_desc" },
			{
				type: "checkbox",
				label: "field.checkbox",
				desc: "field.checkbox_desc",
			},
			{ type: "select", label: "field.select", desc: "field.select_desc" },
			{
				type: "multiselect",
				label: "field.multiselect",
				desc: "field.multiselect_desc",
			},
			{ type: "tags", label: "field.tags", desc: "field.tags_desc" },
			{ type: "image", label: "field.image", desc: "field.image_desc" },
			{ type: "file", label: "field.file", desc: "field.file_desc" },
			{
				type: "markdown",
				label: "field.markdown",
				desc: "field.markdown_desc",
			},
			{
				type: "structure",
				label: "field.structure",
				desc: "field.structure_desc",
			},
			{ type: "blocks", label: "field.blocks", desc: "field.blocks_desc" },
		];

		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="create-collection-modal">
                <div class="modal" style="max-width:600px;">
                    <div class="modal-header">
                        <h3>${escapeHtml(i18n.t("heading.create_collection"))}</h3>
                        <button class="modal-close" data-action="closeCollectionWizard">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="wizard-steps">
                            <div class="wizard-step-indicator active" data-step="1">1</div>
                            <div class="wizard-step-indicator" data-step="2">2</div>
                            <div class="wizard-step-indicator" data-step="3">3</div>
                            <div class="wizard-step-indicator" data-step="4">4</div>
                        </div>
                        <div class="wizard-content" id="wizard-content">
                            ${renderWizardStep1(fieldTypes)}
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" data-action="closeCollectionWizard">${escapeHtml(i18n.t("collection.wizard_cancel"))}</button>
                        <button class="btn btn-primary" id="wizard-next-btn" data-action="wizardNext">${escapeHtml(i18n.t("collection.wizard_next"))}</button>
                    </div>
                </div>
            </div>`,
		);
		armWizardTrap();
	};
	registerAction("showCreateCollectionModal", showCreateCollectionModal);

	function renderWizardStep1() {
		return `
            <h4>${escapeHtml(i18n.t("heading.wizard_step1"))}</h4>
            <div class="form-field">
                <label for="wizard-col-name">${escapeHtml(i18n.t("collection.wizard_name_label"))} <span class="required">*</span></label>
                <input type="text" id="wizard-col-name" value="${escapeHtml(collectionWizardState.name)}" placeholder="${i18n.t("collection.wizard_name")}" aria-describedby="wizard-col-name-help" data-action-input="wizardColNameChanged">
                <div class="help-text" id="wizard-col-name-help">${escapeHtml(i18n.t("collection.wizard_name_help"))}</div>
            </div>
            <div class="form-field">
                <label for="wizard-col-title">${escapeHtml(i18n.t("collection.wizard_title"))}</label>
                <input type="text" id="wizard-col-title" value="${escapeHtml(collectionWizardState.title)}" placeholder="${i18n.t("collection.wizard_title")}" aria-describedby="wizard-col-title-help">
                <div class="help-text" id="wizard-col-title-help">${escapeHtml(i18n.t("collection.wizard_title_help"))}</div>
            </div>`;
	}

	function renderWizardStep2() {
		return `
            <h4>${escapeHtml(i18n.t("heading.wizard_step2"))}</h4>
            <div class="form-field">
                <label>${escapeHtml(i18n.t("collection.wizard_template"))}</label>
                <input type="text" id="wizard-col-template" value="${escapeHtml(collectionWizardState.template)}" placeholder="news">
                <div class="help-text">${escapeHtml(i18n.t("collection.wizard_template_help"))}</div>
            </div>
            <div class="form-field">
                <label>${escapeHtml(i18n.t("collection.wizard_entry_template"))}</label>
                <input type="text" id="wizard-col-entry-template" value="${escapeHtml(collectionWizardState.entryTemplate)}" placeholder="news-item">
                <div class="help-text">${escapeHtml(i18n.t("collection.wizard_entry_template_help"))}</div>
            </div>`;
	}

	function renderWizardStep3(fieldTypes) {
		let fieldsHtml = "";
		if (collectionWizardState.fields.length > 0) {
			fieldsHtml = '<div class="wizard-fields-list">';
			collectionWizardState.fields.forEach((f, i) => {
				fieldsHtml += `
                    <div class="wizard-field-item">
                        <span class="field-type-badge">${escapeHtml(f.type)}</span>
                        <span>${escapeHtml(f.name)}</span>
                        <button class="btn-icon btn-danger btn-sm" data-action="wizardRemoveField" data-params='{"raw":"${i}"}' title="${escapeHtml(i18n.t("action.remove"))}">
                            ${icon("x", 14)}
                        </button>
                    </div>`;
			});
			fieldsHtml += "</div>";
		}

		const typesGridHtml = fieldTypes
			.map(
				(t) => `
            <div class="field-type-option" data-action="wizardAddField" data-params='{"raw":"${t.type}"}'>
                <div class="type-name">${escapeHtml(i18n.t(t.label))}</div>
                <div class="type-desc">${escapeHtml(i18n.t(t.desc))}</div>
            </div>`,
			)
			.join("");

		return `
            <h4>${escapeHtml(i18n.t("heading.wizard_step3"))}</h4>
            <p style="font-size:0.85rem;color:var(--color-text-light);margin-bottom:var(--space-16px);">${escapeHtml(i18n.t("collection.wizard_add_fields_hint"))}</p>
            ${fieldsHtml}
            <div class="field-type-grid" style="margin-top:var(--space-16px);">
                ${typesGridHtml}
            </div>`;
	}

	function renderWizardStep4() {
		const fieldsList =
			collectionWizardState.fields.length > 0
				? collectionWizardState.fields
						.map((f) => `<li><code>${escapeHtml(f.name)}</code> (${f.type})</li>`)
						.join("")
				: `<li>${escapeHtml(i18n.t("collection.wizard_no_fields"))}</li>`;

		return `
            <h4>${escapeHtml(i18n.t("heading.wizard_step4"))}</h4>
            <div class="wizard-review">
                <div class="review-row">
                    <strong>${escapeHtml(i18n.t("collection.wizard_review_name"))}</strong> <code>${escapeHtml(collectionWizardState.name || i18n.t("collection.wizard_empty"))}</code>
                </div>
                <div class="review-row">
                    <strong>${escapeHtml(i18n.t("collection.wizard_title"))}:</strong> ${escapeHtml(collectionWizardState.title || i18n.t("collection.wizard_uses_name"))}
                </div>
                <div class="review-row">
                    <strong>${escapeHtml(i18n.t("collection.wizard_template"))}:</strong> ${escapeHtml(collectionWizardState.template || i18n.t("collection.wizard_uses_name"))}
                </div>
                <div class="review-row">
                    <strong>${escapeHtml(i18n.t("collection.wizard_entry_template"))}:</strong> ${escapeHtml(collectionWizardState.entryTemplate || i18n.t("collection.wizard_default"))}
                </div>
                <div class="review-row">
                    <strong>${escapeHtml(i18n.t("blueprint.fields_heading", { count: collectionWizardState.fields.length }))}:</strong>
                    <ul style="margin-top:var(--space-4px);padding-left:var(--space-20px);">${fieldsList}</ul>
                </div>
            </div>`;
	}

	const wizardNext = () => {
		const state = collectionWizardState;

		if (state.step === 1) {
			const nameEl = document.getElementById("wizard-col-name");
			const titleEl = document.getElementById("wizard-col-title");
			state.name = nameEl
				? nameEl.value
						.trim()
						.toLowerCase()
						.replace(/[^a-z0-9_-]/g, "-")
				: "";
			state.title = titleEl ? titleEl.value.trim() : "";
			if (!state.name) {
				showToast(i18n.t("toast.collection_name_required"), "error");
				return;
			}
			state.step = 2;
		} else if (state.step === 2) {
			const templateEl = document.getElementById("wizard-col-template");
			const entryTemplateEl = document.getElementById("wizard-col-entry-template");
			state.template = templateEl ? templateEl.value.trim() : "";
			state.entryTemplate = entryTemplateEl ? entryTemplateEl.value.trim() : "";
			state.step = 3;
		} else if (state.step === 3) {
			state.step = 4;
		} else if (state.step === 4) {
			createCollectionFromWizard();
			return;
		}

		// Re-render
		updateWizardUI();
	};
	registerAction("wizardNext", wizardNext);

	const wizardBack = () => {
		if (collectionWizardState.step > 1) {
			collectionWizardState.step--;
			updateWizardUI();
		}
	};
	registerAction("wizardBack", wizardBack);

	function updateWizardUI() {
		const content = document.getElementById("wizard-content");
		const nextBtn = document.getElementById("wizard-next-btn");
		if (!content) return;

		// Update step indicators
		document.querySelectorAll(".wizard-step-indicator").forEach((el) => {
			const step = parseInt(el.dataset.step);
			el.classList.toggle("active", step === collectionWizardState.step);
			el.classList.toggle("completed", step < collectionWizardState.step);
		});

		// Render current step
		const fieldTypes = [
			{ type: "text", label: "field.text", desc: "field.text_desc" },
			{
				type: "textarea",
				label: "field.textarea",
				desc: "field.textarea_desc",
			},
			{ type: "number", label: "field.number", desc: "field.number_desc" },
			{ type: "email", label: "field.email", desc: "field.email_desc" },
			{ type: "tel", label: "field.tel", desc: "field.tel_desc" },
			{ type: "url", label: "field.url", desc: "field.url_desc" },
			{ type: "date", label: "field.date", desc: "field.date_desc" },
			{ type: "time", label: "field.time", desc: "field.time_desc" },
			{
				type: "checkbox",
				label: "field.checkbox",
				desc: "field.checkbox_desc",
			},
			{ type: "select", label: "field.select", desc: "field.select_desc" },
			{
				type: "multiselect",
				label: "field.multiselect",
				desc: "field.multiselect_desc",
			},
			{ type: "tags", label: "field.tags", desc: "field.tags_desc" },
			{ type: "image", label: "field.image", desc: "field.image_desc" },
			{ type: "file", label: "field.file", desc: "field.file_desc" },
			{
				type: "markdown",
				label: "field.markdown",
				desc: "field.markdown_desc",
			},
			{
				type: "structure",
				label: "field.structure",
				desc: "field.structure_desc",
			},
			{ type: "blocks", label: "field.blocks", desc: "field.blocks_desc" },
		];

		switch (collectionWizardState.step) {
			case 1:
				content.innerHTML = renderWizardStep1();
				break;
			case 2:
				content.innerHTML = renderWizardStep2();
				break;
			case 3:
				content.innerHTML = renderWizardStep3(fieldTypes);
				break;
			case 4:
				content.innerHTML = renderWizardStep4();
				break;
		}

		// Update buttons
		if (nextBtn) {
			if (collectionWizardState.step === 4) {
				nextBtn.textContent = i18n.t("collection.wizard_create");
			} else {
				nextBtn.textContent = i18n.t("collection.wizard_next");
			}
		}

		// Add back button if not step 1
		const footer = document.querySelector(
			"#create-collection-modal .modal-footer",
		);
		if (footer && collectionWizardState.step > 1) {
			if (!footer.querySelector("#wizard-back-btn")) {
				const backBtn = document.createElement("button");
				backBtn.className = "btn btn-outline";
				backBtn.id = "wizard-back-btn";
				backBtn.textContent = i18n.t("collection.wizard_back");
				// Delegation, not onclick (QUALITY-18 subtask 4): the action
				// registry dispatches it like every other data-action control.
				backBtn.setAttribute("data-action", "wizardBack");
				footer.insertBefore(backBtn, footer.querySelector("#wizard-next-btn"));
			}
		} else if (footer) {
			const backBtn = footer.querySelector("#wizard-back-btn");
			if (backBtn) backBtn.remove();
		}
	}

	const wizardAddField = (type) => {
		const baseName = type.toLowerCase();
		let fieldName = baseName;
		let counter = 1;
		while (collectionWizardState.fields.some((f) => f.name === fieldName)) {
			fieldName = `${baseName}_${counter}`;
			counter++;
		}
		collectionWizardState.fields.push({ name: fieldName, type });
		updateWizardUI();
		showToast(i18n.t("toast.wizard_field_added", { name: fieldName }), "success", 1500);
	};
	registerAction("wizardAddField", wizardAddField);

	const wizardRemoveField = (index) => {
		collectionWizardState.fields.splice(index, 1);
		updateWizardUI();
	};
	registerAction("wizardRemoveField", wizardRemoveField);

	async function createCollectionFromWizard() {
		const state = collectionWizardState;
		const fieldsArray =
			state.fields.length > 0
				? state.fields.map((f) => f.name)
				: ["title", "date", "excerpt", "content"];

		showLoading();
		try {
			const result = await store.createCollection({
				name: state.name,
				title: state.title,
				template: state.template,
				entryTemplate: state.entryTemplate,
				fields: fieldsArray.join(","),
			});

			closeCollectionWizard();

			if (result?.success) {
				showToast(i18n.t("toast.collection_created"), "success");
				router.navigate("/collections");
			} else {
				showToast(result?.message || i18n.t("toast.collection_create_failed"), "error");
			}
		} finally {
			hideLoading();
		}
	}

	const closeCollectionWizard = () => {
		document.getElementById("create-collection-modal")?.remove();
		// PANELUI-15: the trap releases and the focus returns (the cleanup
		// arrangement of the persistent dialogs — dialogs.js showConfirm).
		if (wizardTrapRelease) {
			wizardTrapRelease();
			wizardTrapRelease = null;
		}
		if (wizardTrapTrigger && document.contains(wizardTrapTrigger)) {
			wizardTrapTrigger.focus();
		}
		wizardTrapTrigger = null;
	};
	registerAction("closeCollectionWizard", closeCollectionWizard);
	// The wizard's name input normalizes through the registry — the
	// registration moved here from app.js's tail cluster (body verbatim):
	// collectionWizardState is module-private now, and it is reassigned
	// every time the modal opens, so a window publication would go stale —
	// the action rides the module instead.
	registerAction("wizardColNameChanged", (el) => {
		collectionWizardState.name = el.value
			.trim()
			.toLowerCase()
			.replace(/[^a-z0-9_-]/g, "-");
	});
})();
