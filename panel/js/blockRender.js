/**
 * The block list-rendering module (GODFILE-15, issue #103).
 *
 * The list rendering moved verbatim out of blockEditor.js (regions 206-312 +
 * 911-918): _renderBlockCard, _renderBlockList, _initBlockInputListeners and
 * autoGrow — the row's named follow-up. renderBlockEditForm arrives from
 * blockEditForm.js (imported); the core passes the rest in.
 *
 * The six mechanical dep-name rewrites are listed in issue #103 (measured
 * before the cut): the core's private dep names take clean module lets here.
 * The function names keep their prefixes — they are this module's own
 * functions now, the shape blockPicker.js's own underscore-prefixed helpers
 * already carry.
 *
 * The late-bound subsystem refs (initDragDrop, handleSlashCommand) arrive by
 * value: the core calls initBlockRender AFTER the subsystems hand their refs
 * back, and the render calls only ever run after init. * The borrowed-deps pattern is blockEditor.js's own (its lines 43-44): the
 * deps are module-level lets, assigned once from initBlockEditor's ctx at
 * init; every function resolves them at call time. Bodies verbatim out of
 * blockEditor.js (GODFILE-15, issue #103) — the only mechanical exception is
 * the documented dep-name rewrite inside blockRender.js.
 */

import { renderBlockEditForm } from "./blockEditForm.js";

let blockTypes, escapeHtml, i18n, icon, supportsFieldSizing;
let schedulePreviewUpdate, scheduleAutosave;
let blockEditors, blockContainerOf;
let initDragDrop, handleSlashCommand;

export function initBlockRender(deps) {
	({
		blockTypes,
		escapeHtml,
		i18n,
		icon,
		supportsFieldSizing,
		schedulePreviewUpdate,
		scheduleAutosave,
		blockEditors,
		blockContainerOf,
		initDragDrop,
		handleSlashCommand,
	} = deps);
}

function _renderBlockCard(editorKey, _state, block, index) {
	const typeInfo = blockTypes.find((t) => t.type === block.type) || {
		label: block.type,
		icon: "square",
		desc: "",
	};
	const k = escapeHtml(editorKey);
	const id = escapeHtml(block.id);
	return `
            <div class="block-wrapper" data-block-id="${id}" data-editor-key="${k}">
                <button type="button" class="block-between-add" data-action="showBlockPickerAt" data-params='{"key":"${k}","insertIndex":${index}}' title="${escapeHtml(i18n.t("block.add_block_btn"))}" aria-label="${escapeHtml(i18n.t("block.add_after"))}">
                    <span class="block-between-line"></span>
                    <span class="block-between-plus">${icon("plus", 14)}</span>
                    <span class="block-between-line"></span>
                </button>
                <div class="block-card block-inline" data-block-id="${id}" data-editor-key="${k}" id="block-card-${id}">
                    <div class="block-card-gutter">
                        <span class="block-drag-handle" title="${escapeHtml(i18n.t("block.drag_sort"))}" aria-hidden="true">${icon("grip-vertical", 14)}</span>
                    </div>
                    <div class="block-card-inner">
                        <div class="block-card-body block-inline-body">
                            ${renderBlockEditForm(block, editorKey)}
                        </div>
                    </div>
                    <div class="block-inline-actions">
                        <span class="block-type-chip block-type-${block.type}" title="${escapeHtml(i18n.t(typeInfo.label))}">${icon(typeInfo.icon, 13)}<span class="sr-only">${escapeHtml(i18n.t(typeInfo.label))}</span></span>
                        <button type="button" class="block-kebab-btn" data-action="showBlockMenu" data-params='{"key":"${k}","id":"${id}"}' title="${escapeHtml(i18n.t("block.options"))}" aria-haspopup="menu" aria-label="${escapeHtml(i18n.t("block.options"))}">${icon("more-horizontal", 16)}</button>
                    </div>
                </div>
            </div>`;
}

function _renderBlockList(editorKey, state) {
	const container = blockContainerOf(state);
	if (!container) return;
	if (state.blocks.length === 0) {
		// Built with DOM methods (no innerHTML): this branch renders user-facing
		// copy and must stay free of HTML-string assembly. The icon is a
		// trusted static SVG from icons.js, imported via DOMParser.
		const btn = document.createElement("button");
		btn.type = "button";
		btn.className = "block-empty-state";
		btn.dataset.action = "showBlockPickerAt";
		btn.dataset.params = JSON.stringify({ key: editorKey, insertIndex: 0 });
		const iconHtml = icon("layout-grid", 40);
		if (iconHtml) {
			const parsed = new DOMParser().parseFromString(iconHtml, "image/svg+xml");
			const svg = parsed.documentElement;
			if (svg && svg.tagName.toLowerCase() === "svg") {
				btn.appendChild(document.importNode(svg, true));
			}
		}
		const emptyP = document.createElement("p");
		emptyP.textContent = i18n.t("block.empty_state");
		btn.appendChild(emptyP);
		container.replaceChildren(btn);
		initDragDrop(editorKey);
		_initBlockInputListeners(editorKey);
		return;
	}
	container.innerHTML = state.blocks
		.map((b, i) => _renderBlockCard(editorKey, state, b, i))
		.join("");
	// Final "add block" button after the last block
	container.insertAdjacentHTML(
		"beforeend",
		`
            <button type="button" class="block-add-bottom" data-action="showBlockPickerAt" data-params='{"key":"${escapeHtml(editorKey)}","insertIndex":${state.blocks.length}}'>
                ${icon("plus", 14)} ${escapeHtml(i18n.t("block.add_block"))}
            </button>`,
	);
	initDragDrop(editorKey);
	_initBlockInputListeners(editorKey);
	schedulePreviewUpdate(editorKey);
	if (!supportsFieldSizing) {
		container.querySelectorAll("textarea").forEach((ta) => {
			// scrollHeight is 0 while the container is hidden (e.g. inactive
			// locale tab) — sizing then would collapse the textarea.
			if (!ta.scrollHeight) return;
			ta.style.height = "auto";
			ta.style.height = ta.scrollHeight + "px";
		});
	}
}

function _initBlockInputListeners(editorKey) {
	const state = blockEditors[editorKey];
	if (!state) return;
	const container = blockContainerOf(state);
	if (!container || container._blockListenersAttached) return;
	container._blockListenersAttached = true;
	// Delegated replacement for the former inline oninput="" handlers —
	// the CSP (script-src without 'unsafe-inline') silently blocks those.
	const handler = (e) => {
		const t = e.target;
		if (e.type === "input" && t instanceof HTMLTextAreaElement) {
			autoGrow(t);
			if (t.dataset.blockId) {
				handleSlashCommand(t.dataset.editorKey || editorKey, t.dataset.blockId, e);
			}
		}
		schedulePreviewUpdate(editorKey);
		scheduleAutosave(editorKey);
	};
	container.addEventListener("input", handler);
	container.addEventListener("change", handler);
}

// ── Inline Block Helpers ──────────────────────────────────────────────────

const autoGrow = (ta) => {
	if (supportsFieldSizing) return;
	ta.style.height = "auto";
	// scrollHeight excludes the border; offsetHeight - clientHeight adds it
	// back so bordered form textareas don't stay 2px short (scrollbar flicker).
	ta.style.height =
		ta.scrollHeight + (ta.offsetHeight - ta.clientHeight) + "px";
};

export { _renderBlockCard, _renderBlockList, _initBlockInputListeners, autoGrow };
