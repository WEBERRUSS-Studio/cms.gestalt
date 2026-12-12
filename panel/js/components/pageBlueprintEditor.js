/**
 * GODFILE-22 stage 1 — Page Blueprint Editor (issue #130).
 *
 * The region issue #111's remaining-mass map measured (256 lines, verdict
 * "clean-with-declared-resolutions") moved verbatim out of app.js: the
 * structured editor for a page's _fields.yml — add/remove/reorder fields,
 * edit label/type/required, unknown config keys preserved — plus the file
 * picker filter it owns. The 6 actions reach the module through the
 * registry (registerAction — the registry needs no seam); the
 * window.filterFilePicker assignment moves with the region (its baseline
 * row survives: the seam scan covers components/; its consumer — the
 * filePickerSearchChanged adapter — resolves it at call time).
 *
 * Free variables, all window globals resolved at call time: escapeHtml,
 * showToast, showLoading, hideLoading, showConfirm, i18n, api,
 * registerAction, router (global-lexical), wireEscClose (app.js publishes
 * window.wireEscClose — the host seam, the late-binding idiom), document,
 * JSON, Object. The one declared resolution: contentArea — resolved here
 * the way components/extensionCards.js resolves it; the body line that
 * reads it stays verbatim.
 */
(() => {
	const contentArea = document.getElementById("content-area");

	// ── Page Blueprint Editor (admin only) ─────────────────────────────
	// Simple structured editor for a page's _fields.yml: add/remove/reorder
	// fields, edit label/type/required. Unknown config keys (options,
	// defaults, help, ...) are preserved untouched — only the edited
	// properties are written back.
	let _pageBpState = null;

	function pbRender() {
		const list = document.getElementById("pb-field-list");
		if (!list || !_pageBpState) return;
		const types = _pageBpState.allowedTypes;
		list.innerHTML = _pageBpState.order
			.map((name, i) => {
				const cfg = _pageBpState.configs[name] || {};
				const isTitle = name === "title";
				const typeOptions = types
					.map(
						(t) =>
							`<option value="${t}" ${(cfg.type || "text") === t ? "selected" : ""}>${t}</option>`,
					)
					.join("");
				return `
            <div class="pb-field-row${cfg.type === "section" ? " pb-section-row" : ""}" data-pb-name="${escapeHtml(name)}">
                <span class="pb-field-name" title="${escapeHtml(name)}">${escapeHtml(name)}</span>
                <select class="pb-prop-type" ${isTitle ? "disabled" : ""}>${typeOptions}</select>
                <input type="text" class="pb-prop-label" placeholder="Label" value="${escapeHtml(cfg.label || "")}">
                <label class="pb-required-label" title="Pflichtfeld"><input type="checkbox" class="pb-prop-required" ${cfg.required ? "checked" : ""} ${cfg.type === "section" ? "disabled" : ""}> *</label>
                <button type="button" class="btn btn-sm btn-outline" data-action="pbMoveField" data-params='{"index":${i},"dir":-1}' title="Nach oben" ${i === 0 ? "disabled" : ""}>↑</button>
                <button type="button" class="btn btn-sm btn-outline" data-action="pbMoveField" data-params='{"index":${i},"dir":1}' title="Nach unten" ${i === _pageBpState.order.length - 1 ? "disabled" : ""}>↓</button>
                <button type="button" class="btn btn-sm btn-danger" data-action="pbRemoveField" data-params='{"raw":${i}}' title="${isTitle ? "Titel kann nicht entfernt werden" : "Feld entfernen"}" ${isTitle ? "disabled" : ""}>×</button>
            </div>`;
			})
			.join("");
		pbUpdateDirtyIndicator();
	}

	function pbCollectFromDom() {
		if (!_pageBpState) return;
		document.querySelectorAll("#pb-field-list .pb-field-row").forEach((row) => {
			const name = row.dataset.pbName;
			const cfg = _pageBpState.configs[name];
			if (!cfg) return;
			const type = row.querySelector(".pb-prop-type")?.value;
			if (type) cfg.type = type;
			const label = row.querySelector(".pb-prop-label")?.value.trim();
			if (label) {
				cfg.label = label;
			} else {
				delete cfg.label;
			}
			const required = row.querySelector(".pb-prop-required")?.checked;
			if (required) {
				cfg.required = true;
			} else {
				delete cfg.required;
			}
		});
	}

	function pbIsDirty() {
		if (!_pageBpState) return false;
		pbCollectFromDom();
		const current = JSON.stringify({
			order: _pageBpState.order,
			configs: _pageBpState.configs,
		});
		return current !== _pageBpState.initial;
	}

	function pbUpdateDirtyIndicator() {
		const el = document.getElementById("pb-dirty-indicator");
		if (!el) return;
		const dirty = pbIsDirty();
		el.textContent = dirty ? i18n.t("pb.unsaved") : "";
		el.classList.toggle("is-dirty", dirty);
	}

	const openPageBlueprintEditor = async (slug) => {
		showLoading();
		wireEscClose();
		try {
			const res = await api.getPageBlueprint(slug);
			if (!res?.success) {
				showToast(res?.message || "Failed to load page blueprint.", "error");
				return;
			}
			const fields = res.data?.fields || {};
			_pageBpState = {
				slug,
				order: Object.keys(fields),
				configs: fields,
				allowedTypes: res.data?.allowedTypes || ["text", "textarea", "markdown"],
				// Baseline for the unsaved-changes check (compared by pbIsDirty).
				initial: JSON.stringify({ order: Object.keys(fields), configs: fields }),
			};

			contentArea.insertAdjacentHTML(
				"beforeend",
				`
            <div class="modal-overlay" id="page-blueprint-modal" data-esc-guard="closePageBlueprintEditor">
                <div class="modal page-bp-modal" role="dialog" aria-modal="true" aria-label="Inhaltsfelder">
                    <div class="modal-header">
                        <h3>Inhaltsfelder — ${escapeHtml(slug)}</h3>
                        <button type="button" class="modal-close" data-action="closePageBlueprintEditor" title="Schließen">×</button>
                    </div>
                    <div class="modal-body">
                        <p class="help-text">Struktur dieser Seite (nur Admin). Optionen komplexer Felder (z.&nbsp;B. Selects) bleiben erhalten und sind weiterhin über <code>_fields.yml</code> pflegbar.</p>
                        <div id="pb-field-list"></div>
                        <div class="pb-add-row">
                            <input type="text" id="pb-new-name" placeholder="feldname (a–z, 0–9, _)">
                            <select id="pb-new-type"></select>
                            <input type="text" id="pb-new-label" placeholder="Label">
                            <button type="button" class="btn btn-sm btn-primary" data-action="pbAddField">+ Feld</button>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <span id="pb-dirty-indicator" class="pb-dirty-indicator" aria-live="polite"></span>
                        <button type="button" class="btn btn-outline" data-action="closePageBlueprintEditor">Abbrechen</button>
                        <button type="button" class="btn btn-success" data-action="pbSaveBlueprint">Felder speichern</button>
                    </div>
                </div>
            </div>`,
			);
			document.getElementById("pb-new-type").innerHTML = _pageBpState.allowedTypes
				.map((t) => `<option value="${t}">${t}</option>`)
				.join("");
			pbRender();
			// Typing into an existing field marks the blueprint dirty; the
			// indicator re-computes against the loaded snapshot on every change.
			const fieldList = document.getElementById("pb-field-list");
			if (fieldList) {
				const markTouched = () => pbUpdateDirtyIndicator();
				fieldList.addEventListener("input", markTouched);
				fieldList.addEventListener("change", markTouched);
			}
			pbUpdateDirtyIndicator();
		} finally {
			hideLoading();
		}
	};
	registerAction("openPageBlueprintEditor", openPageBlueprintEditor);

	const closePageBlueprintEditor = async () => {
		// Guard unattended escape (X / Esc): confirm before discarding changes.
		// dispatchAction passes the clicked element as first arg; ignore it.
		if (pbIsDirty()) {
			const discard = await showConfirm(
				i18n.t("confirm.discard_unsaved"),
				i18n.t("confirm.discard_title"),
			);
			if (!discard) return; // keep editing
		}
		document.getElementById("page-blueprint-modal")?.remove();
		_pageBpState = null;
	};
	registerAction("closePageBlueprintEditor", closePageBlueprintEditor);

	const pbAddField = () => {
		if (!_pageBpState) return;
		const nameInput = document.getElementById("pb-new-name");
		const name = nameInput.value.trim();
		if (!/^_?[a-zA-Z][a-zA-Z0-9_]*$/.test(name)) {
			showToast(
				"Ungültiger Feldname (Buchstaben, Ziffern, Unterstriche; muss mit Buchstabe beginnen).",
				"error",
			);
			return;
		}
		if (_pageBpState.order.includes(name)) {
			showToast(`Feld "${name}" existiert bereits.`, "error");
			return;
		}
		pbCollectFromDom();
		const cfg = { type: document.getElementById("pb-new-type").value || "text" };
		const label = document.getElementById("pb-new-label").value.trim();
		if (label) cfg.label = label;
		_pageBpState.configs[name] = cfg;
		_pageBpState.order.push(name);
		nameInput.value = "";
		document.getElementById("pb-new-label").value = "";
		pbRender();
	};
	registerAction("pbAddField", pbAddField);

	const pbRemoveField = (index) => {
		if (!_pageBpState) return;
		const name = _pageBpState.order[index];
		if (!name || name === "title") return;
		pbCollectFromDom();
		_pageBpState.order.splice(index, 1);
		delete _pageBpState.configs[name];
		pbRender();
	};
	registerAction("pbRemoveField", pbRemoveField);

	const pbMoveField = (index, dir) => {
		if (!_pageBpState) return;
		const target = index + dir;
		if (target < 0 || target >= _pageBpState.order.length) return;
		pbCollectFromDom();
		const o = _pageBpState.order;
		[o[index], o[target]] = [o[target], o[index]];
		pbRender();
	};
	registerAction("pbMoveField", pbMoveField);

	const pbSaveBlueprint = async () => {
		if (!_pageBpState) return;
		pbCollectFromDom();
		const fields = {};
		_pageBpState.order.forEach((name) => {
			fields[name] = _pageBpState.configs[name];
		});
		showLoading();
		try {
			const res = await api.updatePageBlueprint(_pageBpState.slug, fields);
			if (res?.success) {
				// Saved state becomes the new baseline; closing now is clean.
				_pageBpState.initial = JSON.stringify({
					order: _pageBpState.order,
					configs: _pageBpState.configs,
				});
				showToast("Felder gespeichert.", "success");
				closePageBlueprintEditor();
				await router.refresh();
			} else {
				const details = res?.errors
					? "\n" +
						Object.entries(res.errors)
							.map(([k, v]) => `${k}: ${v}`)
							.join("\n")
					: "";
				showToast(
					(res?.message || "Speichern fehlgeschlagen.") + details,
					"error",
					8000,
				);
			}
		} finally {
			hideLoading();
		}
	};
	registerAction("pbSaveBlueprint", pbSaveBlueprint);

	window.filterFilePicker = (query) => {
		const q = query.toLowerCase().trim();
		const items = document.querySelectorAll("#file-picker-grid .file-item");
		items.forEach((item) => {
			const name =
				item.dataset.filename ||
				item.querySelector(".file-name")?.textContent ||
				"";
			item.style.display = name.toLowerCase().includes(q) ? "" : "none";
		});
	};

})();
