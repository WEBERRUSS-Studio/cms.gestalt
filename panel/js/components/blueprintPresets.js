/**
 * GODFILE-22 stage 3 — Blueprint Presets (issue #175).
 *
 * The Blueprint Presets region moved verbatim out of app.js (243 lines @
 * 3 236): the preset catalogue, the preset picker modal (with its focus
 * trap and scroll lock), and the field-merge loader. The two registry
 * registrations ride with the region — components load after app.js, so
 * registerAction resolves at module load time (the collectionActions.js
 * load contract).
 *
 * The six references the region reads (blueprintState,
 * BLUEPRINT_FIELD_TYPES, renderFieldList, renderFieldConfigPanel,
 * initDragAndDrop, wireEscClose) are assigned through
 * initBlueprintPresets — the host-seam idiom (cuts 1, 6, 7). blueprintState
 * is the one name app.js reassigns (renderBlueprintEditor builds a fresh
 * state object per editor render), so the module also publishes
 * syncBlueprintState — app.js calls it at the reassignment site, right
 * after it assigns the same object to its own alias. The declarations sit
 * in the IIFE preamble; the region body stays byte-identical.
 *
 * Publications: openPresetModal — app.js attaches it as the Load Preset
 * button's click listener at render time, resolved through the module's
 * window publication at that moment (the stage-2 fileDisplaySrc precedent).
 *
 * Free variables, all window globals resolved at call time: i18n, icon,
 * escapeHtml, showConfirm, showToast, registerAction.
 */
(() => {
	// The six references — assigned through initBlueprintPresets (below).
	// The region body reads them bare, as it always did.
	let blueprintState;
	let BLUEPRINT_FIELD_TYPES;
	let renderFieldList;
	let renderFieldConfigPanel;
	let initDragAndDrop;
	let wireEscClose;

	// ── Blueprint Presets ──────────────────────────────────────

	const BLUEPRINT_PRESETS = {
		"blog-post": {
			title: "Blog Post",
			description: "Standard blog article with metadata",
			fields: [
				{ name: "title", type: "text", label: "Title", required: true },
				{ name: "date", type: "date", label: "Date", required: true },
				{ name: "author", type: "text", label: "Author" },
				{ name: "excerpt", type: "textarea", label: "Excerpt" },
				{ name: "content", type: "markdown", label: "Content", required: true },
				{ name: "tags", type: "tags", label: "Tags" },
				{ name: "featured_image", type: "image", label: "Featured Image" },
			],
		},
		"portfolio-item": {
			title: "Portfolio Item",
			description: "Project showcase with client info",
			fields: [
				{ name: "title", type: "text", label: "Title", required: true },
				{ name: "client", type: "text", label: "Client" },
				{
					name: "description",
					type: "textarea",
					label: "Description",
					required: true,
				},
				{ name: "images", type: "image", label: "Images" },
				{ name: "technologies", type: "tags", label: "Technologies" },
				{ name: "live_url", type: "url", label: "Live URL" },
			],
		},
		"team-member": {
			title: "Team Member",
			description: "Staff profile with contact details",
			fields: [
				{ name: "name", type: "text", label: "Name", required: true },
				{ name: "role", type: "text", label: "Role" },
				{ name: "bio", type: "textarea", label: "Bio" },
				{ name: "photo", type: "image", label: "Photo" },
				{ name: "email", type: "email", label: "Email" },
				{ name: "social_links", type: "url", label: "Social Links" },
			],
		},
		product: {
			title: "Product",
			description: "E-commerce product listing",
			fields: [
				{ name: "name", type: "text", label: "Name", required: true },
				{ name: "price", type: "number", label: "Price" },
				{
					name: "description",
					type: "textarea",
					label: "Description",
					required: true,
				},
				{ name: "images", type: "image", label: "Images" },
				{ name: "categories", type: "tags", label: "Categories" },
				{ name: "sku", type: "text", label: "SKU" },
			],
		},
		event: {
			title: "Event",
			description: "Event with date, time and location",
			fields: [
				{ name: "title", type: "text", label: "Title", required: true },
				{ name: "date", type: "date", label: "Date", required: true },
				{ name: "time", type: "time", label: "Time" },
				{ name: "location", type: "text", label: "Location" },
				{
					name: "description",
					type: "textarea",
					label: "Description",
					required: true,
				},
				{ name: "image", type: "image", label: "Image" },
				{ name: "ticket_url", type: "url", label: "Ticket URL" },
			],
		},
	};

	function openPresetModal() {
		const presets = Object.entries(BLUEPRINT_PRESETS);
		// Recognisability: show what a preset actually brings — chips per field
		// with the type icon, existing names marked instead of silently skipped.
		const existingNames = blueprintState.fields.map((f) => f.name);
		const iconFor = (type) => {
			const def = BLUEPRINT_FIELD_TYPES.find((t) => t.type === type);
			return def ? icon(def.icon, 14) : "";
		};
		const cardsHtml = presets
			.map(([key, preset]) => {
				const chips = preset.fields
					.map((f) => {
						const dup = existingNames.includes(f.name);
						return `<span class="preset-chip${dup ? " is-dup" : ""}" title="${escapeHtml(f.name)}">${iconFor(f.type)}${escapeHtml(f.label || f.name)}${dup ? " ✓" : ""}</span>`;
					})
					.join("");
				const dupCount = preset.fields.filter((f) => existingNames.includes(f.name)).length;
				const summary = dupCount > 0
					? `${preset.fields.length - dupCount} new · ${dupCount} already there`
					: `${preset.fields.length} fields`;
				return `
            <div class="preset-card" data-action="loadPreset" data-params='{"raw":"${key}"}'>
                <h4>${escapeHtml(preset.title)}</h4>
                <p>${escapeHtml(preset.description)}</p>
                <div class="preset-chips">${chips}</div>
                <span class="preset-field-count">${summary}</span>
            </div>`;
			})
			.join("");

		document.body.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay preset-modal" id="preset-modal">
                <div class="modal" role="dialog" aria-modal="true" aria-label="Load Blueprint Preset" tabindex="-1">
                    <div class="modal-header">
                        <h3>Load Blueprint Preset</h3>
                        <button class="modal-close" data-action="closePresetModal" aria-label="${i18n.t("action.close")}">×</button>
                    </div>
                    <div class="modal-body">
                        <div class="preset-grid">
                            ${cardsHtml}
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" data-action="closePresetModal">${i18n.t("action.cancel")}</button>
                    </div>
                </div>
            </div>
        `,
		);
		// Parity with the other pickers: Esc and click-outside dismiss it.
		wireEscClose();
		const overlay = document.getElementById("preset-modal");
		overlay?.addEventListener("click", (e) => {
			if (e.target === overlay) closePresetModal();
		});
		// E5: Fokus-Falle + Scroll-Sperre, waehrend der Picker offen ist.
		activatePresetModalA11y();
	}

	const closePresetModal = () => {
		deactivatePresetModalA11y();
		document.getElementById("preset-modal")?.remove();
	};
	registerAction("closePresetModal", closePresetModal);

	// E5: minimale Barrierefreiheit fuer den Preset-Picker — Fokus in der
	// Box halten (Tab-Ring), Scroll am Body sperren, Fokus beim Schliessen
	// zur urspruenglichen Taste zurueckgeben.
	let presetLastFocus = null;
	function presetFocusables() {
		const modal = document.getElementById("preset-modal");
		if (!modal) return [];
		return [...modal.querySelectorAll("button, [href], input, select, textarea, [tabindex]:not([tabindex='-1'])")].filter((el) => !el.disabled);
	}
	function trapPresetFocus(e) {
		if (e.key !== "Tab") return;
		const f = presetFocusables();
		if (!f.length) return;
		const first = f[0];
		const last = f[f.length - 1];
		if (e.shiftKey && document.activeElement === first) {
			e.preventDefault();
			last.focus();
		} else if (!e.shiftKey && document.activeElement === last) {
			e.preventDefault();
			first.focus();
		}
	}
	function activatePresetModalA11y() {
		presetLastFocus = document.activeElement;
		document.body.style.overflow = "hidden";
		document.addEventListener("keydown", trapPresetFocus);
		const first = presetFocusables()[0];
		(first || document.getElementById("preset-modal"))?.focus();
	}
	function deactivatePresetModalA11y() {
		document.removeEventListener("keydown", trapPresetFocus);
		document.body.style.overflow = "";
		if (presetLastFocus && document.contains(presetLastFocus)) presetLastFocus.focus();
		presetLastFocus = null;
	}

	const loadPreset = async (presetKey) => {
		const preset = BLUEPRINT_PRESETS[presetKey];
		if (!preset) return;

		// check for duplicate field names
		const existingNames = blueprintState.fields.map((f) => f.name);
		const duplicates = preset.fields.filter((f) =>
			existingNames.includes(f.name),
		);

		if (duplicates.length > 0) {
			const dupNames = duplicates.map((d) => d.name).join('", "');
			const proceed = await showConfirm(
				`The following fields already exist and will be skipped: "${dupNames}".\n\nContinue loading the preset?`,
			);
			if (!proceed) return;
		}

		// merge fields, skipping duplicates
		const newFields = preset.fields.filter(
			(f) => !existingNames.includes(f.name),
		);
		blueprintState.fields = [...blueprintState.fields, ...newFields];

		// update UI
		const fieldList = document.getElementById("blueprint-field-list");
		if (fieldList) {
			fieldList.innerHTML = renderFieldList();
			// re-attach drag and drop
			initDragAndDrop();
		}

		// switch to first new field
		if (newFields.length > 0) {
			const newIndex = blueprintState.fields.length - newFields.length;
			blueprintState.activeFieldIndex = newIndex;
			const main = document.getElementById("blueprint-editor-main");
			if (main) {
				main.innerHTML = renderFieldConfigPanel(
					blueprintState.fields[newIndex],
					newIndex,
				);
			}
		}

		// update field count in sidebar
		const countEl = document.querySelector(".blueprint-editor-sidebar h4");
		if (countEl) countEl.textContent = i18n.t("blueprint.fields_heading", { count: blueprintState.fields.length });

		closePresetModal();
		showToast(
			`Loaded "${preset.title}" preset (${newFields.length} new fields).`,
			"success",
		);
	};
	registerAction("loadPreset", loadPreset);
	// The init — app.js calls it in initRoutes() (the cut-1 host-seam
	// idiom): same objects, same assignment point, same semantics as the
	// aliases themselves.
	window.initBlueprintPresets = (deps) => {
		blueprintState = deps.blueprintState;
		BLUEPRINT_FIELD_TYPES = deps.BLUEPRINT_FIELD_TYPES;
		renderFieldList = deps.renderFieldList;
		renderFieldConfigPanel = deps.renderFieldConfigPanel;
		initDragAndDrop = deps.initDragAndDrop;
		wireEscClose = deps.wireEscClose;
	};

	// The sync — app.js calls it at the reassignment site in
	// renderBlueprintEditor, right after it assigns the fresh state object.
	window.syncBlueprintState = (state) => {
		blueprintState = state;
	};

	// The one new publication — app.js attaches it as the Load Preset
	// button's click listener at render time.
	window.openPresetModal = openPresetModal;
})();
