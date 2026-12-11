/**
 * gestalt - extension generator (create form in the panel)
 *
 * v1.3 TASK-11. The row asks for a package generator in the panel; the
 * generator itself is the PHP class the CLI already rides
 * (core/extensions/ExtensionGenerator — api/extensions/generate.php is the
 * door). This is only the form: slug, title, description, and one button
 * that rides the action delegation (no framework, no form submit — the
 * sketch's Vue template is not this panel).
 *
 * Seam: like the other components, no i18n import — the caller passes the
 * translate function. The help text states the kebab rule because all
 * three doors (panel, CLI, upload scanner) refuse the same violation.
 */
(() => {
	const esc = (value) =>
		String(value ?? "")
			.replace(/&/g, "&amp;")
			.replace(/</g, "&lt;")
			.replace(/>/g, "&gt;")
			.replace(/"/g, "&quot;")
			.replace(/'/g, "&#39;");

	function formHtml(t) {
		return `
			<div class="extension-generator-card" id="extension-generator">
				<h4>${esc(t("extension.generate_title"))}</h4>
				<div class="pf-field">
					<label for="extension-generator-slug">${esc(t("extension.generate_name_label"))}</label>
					<input type="text" id="extension-generator-slug" maxlength="64" autocomplete="off" spellcheck="false">
					<div class="pf-help">${esc(t("extension.generate_name_help"))}</div>
				</div>
				<div class="pf-field">
					<label for="extension-generator-title">${esc(t("extension.generate_title_label"))}</label>
					<input type="text" id="extension-generator-title" maxlength="120" autocomplete="off">
				</div>
				<div class="pf-field">
					<label for="extension-generator-description">${esc(t("extension.generate_description_label"))}</label>
					<textarea id="extension-generator-description" rows="2" maxlength="300"></textarea>
				</div>
				<button type="button" class="btn btn-sm btn-primary" data-action="generateExtension">${esc(t("extension.generate_btn"))}</button>
			</div>
		`;
	}

	function readForm(host) {
		if (!host) return null;
		const value = (id) => (host.querySelector(`#${id}`) || {}).value || "";
		return {
			name: value("extension-generator-slug").trim(),
			title: value("extension-generator-title").trim(),
			description: value("extension-generator-description").trim(),
		};
	}

	window.ExtensionGenerator = { formHtml, readForm };
})();
