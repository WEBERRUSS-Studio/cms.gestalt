/**
 * The block edit-form module (GODFILE-15, issue #103).
 *
 * renderBlockEditForm moved verbatim out of blockEditor.js (region
 * 596-787): the per-type inline form — text, heading, image, quote, divider,
 * code, callout, video — with the state-mirror inputs the core collects
 * from and the aria-hidden select/level-bar contract. The row's named
 * follow-up.
 *
 * Free variables measured: escapeHtml, i18n, icon — the only deps, assigned
 * at init. * The borrowed-deps pattern is blockEditor.js's own (its lines 43-44): the
 * deps are module-level lets, assigned once from initBlockEditor's ctx at
 * init; every function resolves them at call time. Bodies verbatim out of
 * blockEditor.js (GODFILE-15, issue #103) — the only mechanical exception is
 * the documented dep-name rewrite inside blockRender.js.
 */

let escapeHtml, i18n, icon;

export function initBlockEditForm(deps) {
	({ escapeHtml, i18n, icon } = deps);
}

export function renderBlockEditForm(block, editorKey) {
	const ek = escapeHtml(editorKey || "__page__");
	const bid = block.id;

	if (block.type === "text") {
		const content = escapeHtml(block.content || "");
		return `<textarea
                id="block-content-${bid}"
                class="block-inline-textarea"
                data-block-id="${bid}"
                data-editor-key="${ek}"
                aria-label="${escapeHtml(i18n.t("block.text"))}"
                placeholder="${i18n.t("block.textarea_placeholder")}"
            >${content}</textarea>`;
	}

	if (block.type === "heading") {
		const lvl = block.level || 2;
		const lvlOptions = [2, 3, 4]
			.map(
				(n) => `<option value="${n}" ${lvl === n ? "selected" : ""}>${n}</option>`,
			)
			.join("");
		// The H2/H3/H4 button group is the control the author operates; the
		// select below is only the state mirror the core collects from. Left
		// as a plain select it reaches the a11y tree as an unnamed dropdown, so
		// it is taken out of the tree and the tab order.
		return `
                <div class="block-inline-heading-wrap">
                    <div class="block-inline-level-bar" id="lvlpick-${bid}" role="group" aria-label="${escapeHtml(i18n.t("block.heading_level"))}">
                        ${[2, 3, 4]
																								.map(
																									(n) =>
																										`<button type="button"
                                     data-action="setHeadingLevel" data-params='{"bid":"${bid}","level":${n}}'
                                     aria-pressed="${lvl === n}"
                                     class="${lvl === n ? "active" : ""}">H${n}</button>`,
																								)
																								.join("")}
                    </div>
                    <select id="block-level-${bid}" class="sr-only" tabindex="-1" aria-hidden="true">${lvlOptions}</select>
                    <input type="text" id="block-text-${bid}"
                           class="block-inline-heading level-${lvl}"
                           value="${escapeHtml(block.text || "")}"
                           aria-label="${escapeHtml(i18n.t("block.heading"))}"
                           placeholder="${i18n.t("block.heading_placeholder")}">
                </div>`;
	}

	if (block.type === "image") {
		if (!block.src) {
			return `
                    <div class="block-inline-image-empty" data-action="openBlockImagePicker" data-params='{"raw":"${bid}"}'>
                        ${icon("image", 32)}
                        <span>${escapeHtml(i18n.t("block.image_placeholder"))}</span>
                        <input type="hidden" id="block-src-${bid}" value="">
                        <input type="hidden" id="block-alt-${bid}" value="">
                        <input type="hidden" id="block-caption-${bid}" value="">
                    </div>`;
		}
		return `
                <figure class="block-inline-image-figure">
                    <div class="block-inline-image-container">
                        <img src="${escapeHtml(block.src)}" alt="${escapeHtml(block.alt || "")}">
                        <div class="block-inline-image-overlay" data-action="openBlockImagePicker" data-params='{"raw":"${bid}"}'>
                            ${icon("image", 16)} ${escapeHtml(i18n.t("block.image_change"))}
                        </div>
                    </div>
                    <label class="block-field-label" for="block-alt-${bid}">${escapeHtml(i18n.t("block.image_alt_placeholder"))}</label>
                    <input id="block-alt-${bid}" type="text"
                           class="block-inline-caption block-inline-alt"
                           aria-label="${escapeHtml(i18n.t("block.image_alt_placeholder"))}"
                           placeholder="${i18n.t("block.image_alt_placeholder")}"
                           value="${escapeHtml(block.alt || "")}">
                    <label class="block-field-label" for="block-caption-${bid}">${escapeHtml(i18n.t("block.image_caption_placeholder"))}</label>
                    <input id="block-caption-${bid}" type="text"
                           class="block-inline-caption"
                           aria-label="${escapeHtml(i18n.t("block.image_caption_placeholder"))}"
                           placeholder="${i18n.t("block.image_caption_placeholder")}"
                           value="${escapeHtml(block.caption || "")}">
                    <input type="hidden" id="block-src-${bid}" value="${escapeHtml(block.src || "")}">
                </figure>`;
	}

	if (block.type === "quote") {
		return `
                <blockquote class="block-inline-quote">
                    <textarea id="block-text-${bid}"
                              class="block-inline-textarea"
                              aria-label="${escapeHtml(i18n.t("block.quote"))}"
                              placeholder="${i18n.t("block.quote_placeholder")}">${escapeHtml(block.text || "")}</textarea>
                    <footer class="block-inline-quote-footer">
                        <span class="quote-dash">—</span>
                        <input id="block-cite-${bid}" type="text"
                               class="block-inline-cite"
                               aria-label="${escapeHtml(i18n.t("block.quote_cite_placeholder"))}"
                               placeholder="${i18n.t("block.quote_cite_placeholder")}"
                               value="${escapeHtml(block.cite || "")}">
                    </footer>
                </blockquote>`;
	}

	if (block.type === "divider") {
		return '<hr class="block-inline-divider">';
	}

	if (block.type === "code") {
		const langs = [
			"",
			"php",
			"javascript",
			"typescript",
			"html",
			"css",
			"json",
			"yaml",
			"bash",
			"python",
			"sql",
			"rust",
			"go",
		];
		const langOptions = langs
			.map(
				(l) =>
					`<option value="${l}" ${block.language === l ? "selected" : ""}>${l || escapeHtml(i18n.t("block.code_lang_placeholder"))}</option>`,
			)
			.join("");
		return `
                <div class="block-inline-code">
                    <div class="block-inline-code-header">
                        <select id="block-lang-${bid}" class="block-inline-lang-select" aria-label="${escapeHtml(i18n.t("block.code_lang_placeholder"))}">${langOptions}</select>
                    </div>
                    <textarea id="block-content-${bid}"
                              class="block-inline-code-textarea"
                              aria-label="${escapeHtml(i18n.t("block.code"))}"
                              placeholder="${i18n.t("block.code_placeholder")}"
                              spellcheck="false" autocorrect="off" autocapitalize="off">${escapeHtml(block.content || "")}</textarea>
                </div>`;
	}

	if (block.type === "callout") {
		const v = block.variant || "info";
		const ICONS = { info: "ℹ", warning: "⚠", tip: "💡" };
		return `
                <div class="block-inline-callout block-callout--${v}"
                     id="block-callout-${bid}" data-variant="${v}">
                    <div class="block-inline-callout-header">
                        <span class="block-callout-icon">${ICONS[v] || "ℹ"}</span>
                        <div class="block-inline-callout-types" role="group" aria-label="${escapeHtml(i18n.t("block.callout_variant"))}">
                            <button type="button" class="${v === "info" ? "active" : ""}"
                                    data-action="setCalloutVariant" data-params='{"bid":"${bid}","variant":"info"}'
                                    aria-pressed="${v === "info"}"
                                    title="Info">ℹ</button>
                            <button type="button" class="${v === "warning" ? "active" : ""}"
                                    data-action="setCalloutVariant" data-params='{"bid":"${bid}","variant":"warning"}'
                                    aria-pressed="${v === "warning"}"
                                    title="Warnung">⚠</button>
                            <button type="button" class="${v === "tip" ? "active" : ""}"
                                    data-action="setCalloutVariant" data-params='{"bid":"${bid}","variant":"tip"}'
                                    aria-pressed="${v === "tip"}"
                                    title="Tipp">💡</button>
                        </div>
                    </div>
                    <textarea id="block-text-${bid}"
                              class="block-inline-textarea block-inline-callout-text-area"
                              aria-label="${escapeHtml(i18n.t("block.callout"))}"
                              placeholder="${i18n.t("block.callout_placeholder")}">${escapeHtml(block.text || "")}</textarea>
                </div>`;
	}

	if (block.type === "video") {
		return `
                <div class="block-inline-video">
                    <div class="block-inline-video-url-row">
                        ${icon("play-circle", 16)}
                        <input id="block-url-${bid}" type="url"
                               class="block-inline-url-input"
                               aria-label="${escapeHtml(i18n.t("block.video"))}"
                               placeholder="${i18n.t("block.video_placeholder")}"
                               value="${escapeHtml(block.url || "")}">
                    </div>
                    <input id="block-caption-${bid}" type="text"
                           class="block-inline-caption"
                           aria-label="${escapeHtml(i18n.t("block.caption_placeholder"))}"
                           placeholder="${i18n.t("block.caption_placeholder")}"
                           value="${escapeHtml(block.caption || "")}">
                </div>`;
	}

	return "";
}
