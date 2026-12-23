/**
 * GODFILE-22 stage 4 — Globals Area (issue #179).
 *
 * The Globals region moved out of app.js (E20, iterated E23): the singleton
 * collections as full-width data cards with inline forms, the read-only
 * components overview, the per-collection validation schema, the field-error
 * marking and the form-data collection — plus the settings-tab switcher the
 * region carried (switchSettingsTab, registered with the region).
 *
 * The three registry registrations ride with the region (components load
 * after app.js, so registerAction resolves at module load time). The two
 * functions the /globals route ctx reads (loadGlobalsCard, loadGlobalComponents)
 * publish — the ctx's bare entries resolve through them at call time. The two
 * pure payload helpers the region carried moved to components/formDataPayload.js
 * (their own home — they belong to the save path, not the globals cards).
 *
 * contentArea resolves at load time (the fileArea.js pattern — switchSettingsTab
 * reads it). Everything else resolves bare at call time through the other
 * modules' window publications (generateFieldHtml, the validation trio,
 * ExtensionCards, SettingsTabs) and the window globals (api, store, i18n,
 * escapeHtml, showToast, lucide).
 */
(() => {
	// The settings-tab switcher's card lookup host — resolved at load time
	// (the fileArea.js pattern).
	const contentArea = document.getElementById("content-area");

	function renderGlobalsFields(formSchema, entryData) {
		if (!formSchema || Object.keys(formSchema).length === 0) return "";
		let html = "";
		let openFields = false;
		let openSection = false;
		const closeFields = () => {
			if (openFields) {
				html += "</div>";
				openFields = false;
			}
		};
		const closeSection = () => {
			closeFields();
			if (openSection) {
				html += "</div>";
				openSection = false;
			}
		};
		for (const [name, schema] of Object.entries(formSchema)) {
			if (schema.type === "section") {
				// Close the previous section (and its fields grid) before
				// opening the next one — sections must stack, never nest.
				closeSection();
				html += `
					<div class="globals-section">
						<h3 class="globals-section-title">${escapeHtml(schema.label || name)}</h3>
						${schema.help ? `<p class="globals-section-help">${escapeHtml(schema.help)}</p>` : ""}
						<div class="globals-fields">
				`;
				openFields = true;
				openSection = true;
			} else {
				if (!openFields) {
					html += `<div class="globals-fields">`;
					openFields = true;
				}
				html += generateFieldHtml(name, schema, entryData);
			}
		}
		closeSection();
		return html;
	}

	async function loadGlobalsCard(name, editable) {
		const slot = document.getElementById(`globals-slot-${name}`);
		if (!slot) return;
		try {
			const res = await api.getCollection(name);
			const data = res?.data || res || {};
			const formSchema = data.formSchema || {};
			// E34: the save handler validates against this schema. Without it the form
			// had no client-side check at all and a rejected save named no field.
			_globalsFormSchemas[name] = formSchema;
			let entry = (data.entries || [])[0] || null;
			if (!entry) {
				// Fresh globals collection: the singleton does not exist yet.
				// The entry show endpoint creates it idempotently (ensureSingleton).
				const entryRes = await api.getEntry(name, "globals");
				entry = entryRes?.data?.entry || null;
			}
			store.setGlobalsEntry(name, entry);
			if (!entry) {
				slot.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("globals.no_entry"))}</div>`;
				return;
			}
			const entryId = entry.id || entry.slug || "globals";
			slot.innerHTML = `
				<form class="globals-form">
					${renderGlobalsFields(formSchema, entry)}
					${
						editable
							? `<div class="globals-form-actions">
								<button type="button" class="btn btn-primary" data-action="saveGlobalsCard" data-params='{"name":"${escapeHtml(name)}","entryId":"${escapeHtml(entryId)}"}'>
									${escapeHtml(i18n.t("action.save"))}
								</button>
								<span class="globals-save-status" role="status"></span>
							</div>`
							: `<p class="globals-readonly-note">${escapeHtml(i18n.t("globals.readonly"))}</p>`
					}
				</form>`;
			// Replaces the dead inline onsubmit="return false" (CSP blocks
			// inline handlers — measured: script-src carries no unsafe-inline,
			// so the attribute never ran), the same pattern the entry form and
			// the password form use. QUALITY-18 subtask 4.
			slot.querySelector(".globals-form")
				?.addEventListener("submit", (e) => e.preventDefault());
			if (!editable) {
				slot.querySelectorAll("input, select, textarea").forEach((el) => {
					el.disabled = true;
				});
			}
			lucide.createIcons();
		} catch (err) {
			slot.innerHTML = `<div class="alert alert-error">${escapeHtml(err.message)}</div>`;
		}
	}

	async function loadGlobalComponents() {
		const slot = document.getElementById("globals-components-slot");
		if (!slot) return;
		try {
			const res = await api.getComponents();
			const components = res?.data?.components || [];
			if (!components.length) {
				slot.innerHTML = `<p class="text-muted">${escapeHtml(i18n.t("globals.components_none"))}</p>`;
				return;
			}
			slot.innerHTML = `
				<table class="components-table">
					<thead>
						<tr>
								<th>${escapeHtml(i18n.t("globals.component_name"))}</th>
								<th>${escapeHtml(i18n.t("globals.component_file"))}</th>
								<th>${escapeHtml(i18n.t("globals.component_used_by"))}</th>
						</tr>
					</thead>
					<tbody>
						${components
							.map(
								(p) => `
								<tr>
									<td class="components-name">${escapeHtml(p.name)}</td>
									<td class="components-file">${escapeHtml(p.file)}</td>
									<td>${
										p.usedBy && p.usedBy.length
											? p.usedBy
													.map((t) => `<code class="components-used">${escapeHtml(t)}</code>`)
													.join(" ")
											: `<span class="text-muted">${escapeHtml(i18n.t("globals.component_unused"))}</span>`
									}</td>
								</tr>`
							)
							.join("")}
					</tbody>
				</table>`;
		} catch (err) {
			slot.innerHTML = `<div class="alert alert-error">${escapeHtml(err.message)}</div>`;
		}
	}

	window.registerAction("toggleGlobalsCard", (_name, el) => {
		const card = el?.closest(".globals-card");
		const slot = card?.querySelector(".globals-card-body");
		const btn = card?.querySelector(".globals-card-toggle");
		if (!card || !slot) return;
		const open = card.classList.toggle("is-open");
		btn?.setAttribute("aria-expanded", String(open));
		slot.hidden = !open;
	});

	/**
	 * Form data of a globals form, with structure fields reassembled.
	 *
	 * A structure control is named `field[index].sub`. Sent as-is it arrives as
	 * one flat key and the entry validation rejects the whole save (measured in
	 * E31: adding a Social block ended in "Validation failed."). The API expects
	 * an array of objects, so the brackets are folded back here. Blocks whose
	 * values are all empty are dropped - an empty row is not data.
	 */

	// E34: the schema the globals form was rendered with, kept per collection so the
	// save can validate against the same rules the controls were built from.
	const _globalsFormSchemas = {};

	/**
	 * Mark the field a validation error belongs to, and jump to the first one.
	 *
	 * Plain controls go through showFieldError (the entry editor's path: .field-error on
	 * the .form-field, aria-invalid on the control, a role=alert message). A structure
	 * field has no control named after it - its errors are keyed by the field name and
	 * the widget is a group container - so those mark the container instead.
	 *
	 * @param {HTMLFormElement|null} form
	 * @param {Object<string, string|Array<string>>} errorsByName
	 * @returns {number} how many fields were marked
	 */
	function markGlobalsFieldErrors(form, errorsByName) {
		if (!form || !errorsByName) return 0;
		let count = 0;
		for (const [fieldName, raw] of Object.entries(errorsByName)) {
			const message = String(Array.isArray(raw) ? raw[0] : raw);
			const control = form.querySelector(
				`[name="${CSS.escape(fieldName)}"], [name="${CSS.escape(fieldName)}[]"]`,
			);
			if (control && control.closest(".form-field")) {
				showFieldError(fieldName, message);
				count++;
				continue;
			}
			const group = form.querySelector(`.structure-field[data-field-name="${CSS.escape(fieldName)}"]`);
			if (group) {
				group.classList.add("field-error");
				group.setAttribute("aria-invalid", "true");
				let errorEl = group.querySelector(":scope > .field-error-message");
				if (!errorEl) {
					errorEl = document.createElement("div");
					errorEl.className = "field-error-message";
					errorEl.setAttribute("role", "alert");
					errorEl.setAttribute("aria-live", "polite");
					group.appendChild(errorEl);
				}
				errorEl.textContent = message;
				count++;
			}
		}
		const firstErrorField = form.querySelector(
			".form-field.field-error input, .form-field.field-error textarea, .form-field.field-error select, .structure-field.field-error",
		);
		if (firstErrorField) firstErrorField.focus();
		return count;
	}

	function collectGlobalsFormData(form) {
		const data = {};
		if (!form) return data;
		for (const control of form.querySelectorAll("input, textarea, select")) {
			if (!control.name) continue;
			if (control.type === "checkbox") {
				data[control.name] = control.checked ? "1" : "0";
				continue;
			}
			const structure = control.name.match(/^([a-z0-9_]+)\[(\d+)\]\.([a-z0-9_]+)$/i);
			if (structure) {
				const [, field, index, sub] = structure;
				const i = Number(index);
				data[field] = data[field] || [];
				data[field][i] = data[field][i] || {};
				data[field][i][sub] = control.value;
				continue;
			}
			data[control.name] = control.value;
		}
		for (const [key, value] of Object.entries(data)) {
			if (!Array.isArray(value)) continue;
			data[key] = value.filter((block) =>
				block && Object.values(block).some((v) => String(v ?? "").trim() !== "")
			);
		}
		return data;
	}

	window.registerAction("saveGlobalsCard", async (name, entryId, el) => {
		if (!name || !entryId) return;
		const card = el?.closest(".globals-card");
		const status = card?.querySelector(".globals-save-status");
		const setStatus = (text, cls) => {
			if (status) {
				status.textContent = text;
				status.className = "globals-save-status " + cls;
			}
		};
		if (!store.can("entry.edit")) {
			setStatus(i18n.t("page.access_denied"), "err");
			return;
		}
		const form = card?.querySelector(".globals-form");

		// E34: the entry editor validates before submitting and marks the field that
		// failed (validateForm -> showFieldError -> focus). The globals form did
		// neither: a rejected save surfaced only "Validation failed." — in a 16-field
		// form across 4 sections that is not an answer.
		// (GODFILE-22 stage 3, issue #173: the validation trio moved to
		// components/entryActions.js — the bare reads resolve through the
		// module's window publications at call time.)
		clearAllFieldErrors(form);
		const localErrors = validateForm(form, _globalsFormSchemas[name] || {});
		if (Object.keys(localErrors).length > 0) {
			const count = markGlobalsFieldErrors(form, localErrors);
			setStatus(i18n.t("page.validation_error", { count }), "err");
			showToast(i18n.t("page.validation_error", { count }), "error", 5000);
			return;
		}

		setStatus(i18n.t("globals.saving"), "busy");
		const data = collectGlobalsFormData(form);
		try {
			const res = await store.updateEntry(name, entryId, data, {
				claimFromGlobals: name,
			});
			if (res?.success) {
				setStatus(i18n.t("globals.saved"), "ok");
				showToast(i18n.t("globals.saved"), "success");
			} else if (res?.conflict) {
				await window.SaveConflict.handle(res.conflict, {
					kind: "entry",
					formEl: form,
					refreshClaim: (fresh) => store.refreshGlobalsEntryClaim(name, fresh),
					reload: () => loadGlobalsCard(name, store.can("entry.edit")),
					retry: () => window.actionRegistry.get("saveGlobalsCard")(name, entryId, el),
				});
			} else if (res?.status === 400 && res?.errors?.version) {
				setStatus(res.message || i18n.t("globals.save_failed"), "err");
				if (await window.showConfirm(i18n.t("globals.reload_required"))) {
					await loadGlobalsCard(name, store.can("entry.edit"));
				}
			} else {
				const serverErrors = res?.fieldErrors;
				if (serverErrors && Object.keys(serverErrors).length > 0) {
					const count = markGlobalsFieldErrors(form, serverErrors);
					setStatus(i18n.t("page.validation_error", { count }), "err");
					showToast(i18n.t("page.validation_error", { count }), "error", 5000);
					return;
				}
				setStatus(res?.message || i18n.t("globals.save_failed"), "err");
			}
		} catch (err) {
			// A server-side rule the client cannot see (blueprint type rules, structure
			// sub-fields) still has to name its field: the API answers with a keyed map.
			const serverErrors = err?.fieldErrors;
			if (serverErrors && Object.keys(serverErrors).length > 0) {
				const count = markGlobalsFieldErrors(form, serverErrors);
				setStatus(i18n.t("page.validation_error", { count }), "err");
				showToast(i18n.t("page.validation_error", { count }), "error", 5000);
				return;
			}
			setStatus(err.message || i18n.t("globals.save_failed"), "err");
		}
	});

	// The /globals route moved verbatim to panel/js/routes/globals.js (QUALITY-02
	// route wave); its dependency closure is injected via globalsRouteCtx() above
	// (loadGlobalsCard and loadGlobalComponents stay in app.js — shared with the
	// window actions), lucide stays a bare global exactly as in app.js, and
	// initRoutes() awaits the module's import().

	const switchSettingsTab = (tabName, el) => {
		// Card layout: "switching a tab" expands (or collapses) its card.
		const card =
			el?.closest(".extension-card") ||
			contentArea.querySelector(`.extension-card[data-extension="settings-${tabName}"]`);
		if (!card) return;
		ExtensionCards.toggleExtensionCard(card);
		if (card.classList.contains("is-open")) {
			if (tabName === "general") {
				SettingsTabs.renderGeneralSettingsTab();
			} else if (tabName === "languages") {
				SettingsTabs.renderLanguagesSettingsTab();
			} else if (tabName === "system") {
				SettingsTabs.renderSystemSettingsTab();
			}
		}
	};
	registerAction("switchSettingsTab", switchSettingsTab);
	// The publications — the /globals route ctx reads them bare at call time.
	window.loadGlobalsCard = loadGlobalsCard;
	window.loadGlobalComponents = loadGlobalComponents;
})();
