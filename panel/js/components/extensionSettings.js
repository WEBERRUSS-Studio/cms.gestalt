/**
 * gestalt - extension settings (schema form in the panel)
 *
 * v1.3 TASK-13. A package may declare `settings` in its manifest instead
 * of shipping a panel.php of its own (extensions/password shows the other
 * half). The API ships the schema and the stored values on every extension
 * card; this renders the form from the schema, collects the typed values
 * and posts them to /api/extensions/settings.php — reachable as a file
 * URL, slug in the body (the endpoint's old /{slug}/ URL answered 404).
 *
 * Seam: like the other components, no i18n import — the caller passes a
 * translate function. `api` stays a bare global, resolved at call time
 * exactly as in routes/extensions.js.
 */
(() => {
	const esc = (value) =>
		String(value ?? "")
			.replace(/&/g, "&amp;")
			.replace(/</g, "&lt;")
			.replace(/>/g, "&gt;")
			.replace(/"/g, "&quot;")
			.replace(/'/g, "&#39;");

	function fieldHtml(key, declaration, value) {
		const label = esc(declaration.label || key);
		const help = declaration.help ? `<div class="pf-help">${esc(declaration.help)}</div>` : "";
		const type = declaration.type || "text";

		if (type === "boolean") {
			return `<div class="pf-field"><label class="pf-toggle-label"><input type="checkbox" data-setting="${esc(key)}" ${value ? "checked" : ""}> ${label}</label>${help}</div>`;
		}
		if (type === "select") {
			const options = Object.entries(declaration.options || {})
				.map(
					([optionValue, optionLabel]) =>
						`<option value="${esc(optionValue)}" ${String(value) === String(optionValue) ? "selected" : ""}>${esc(optionLabel)}</option>`,
				)
				.join("");
			return `<div class="pf-field"><label>${label}</label><select data-setting="${esc(key)}">${options}</select>${help}</div>`;
		}
		const inputType = type === "number" ? "number" : "text";
		return `<div class="pf-field"><label>${label}</label><input type="${inputType}" data-setting="${esc(key)}" value="${esc(value ?? "")}">${help}</div>`;
	}

	function formHtml(schema, values, slug, t) {
		const translate = t || ((key) => key);
		const fields = Object.entries(schema)
			.map(([key, declaration]) => fieldHtml(key, declaration, values[key] ?? declaration.default))
			.join("");
		return `
			<div class="pf-grid">${fields}</div>
			<div class="pf-actions">
				<button type="button" class="btn btn-sm btn-primary" data-es-save="${esc(slug)}">${esc(translate("extension.settings_save"))}</button>
				<span class="pf-status" data-es-status></span>
			</div>
		`;
	}

	/** Read the form back in the save contract's shape (boolean typed, the rest raw strings). */
	function collect(root, schema) {
		const controls = Array.from(root.querySelectorAll("[data-setting]"));
		const out = {};
		Object.entries(schema).forEach(([key, declaration]) => {
			const control = controls.find((el) => el.dataset.setting === key);
			if (!control) return;
			out[key] = declaration.type === "boolean" ? control.checked : control.value;
		});
		return out;
	}

	async function render(slot, t) {
		let schema = {};
		let values = {};
		try {
			schema = JSON.parse(slot.dataset.settingsSchema || "{}");
			values = JSON.parse(slot.dataset.settingsValues || "{}");
		} catch (err) {
			slot.innerHTML = `<div class="alert alert-error">Malformed settings payload.</div>`;
			return;
		}
		slot.innerHTML = formHtml(schema, values, slot.dataset.settingsSlug || "", t);
		wireSave(slot, schema, slot.dataset.settingsSlug || "", t || ((key) => key));
	}

	function wireSave(slot, schema, slug, translate) {
		const button = slot.querySelector("[data-es-save]");
		button?.addEventListener("click", async () => {
			const status = slot.querySelector("[data-es-status]");
			try {
				const response = await api.postJson(api.path("/api/extensions/settings.php"), {
					slug,
					settings: collect(slot, schema),
				});
				if (status) {
					status.textContent = response?.success ? translate("extension.settings_saved") : response?.message || translate("extension.settings_error");
					status.classList.toggle("pf-status-error", !response?.success);
				}
			} catch (err) {
				if (status) status.textContent = translate("extension.settings_error");
			}
		});
	}

	window.ExtensionSettings = { formHtml, collect, render };
})();
