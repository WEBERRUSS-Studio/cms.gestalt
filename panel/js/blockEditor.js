/**
 * The block editor subsystem (QUALITY-05 wave 3).
 *
 * Moved verbatim out of the app.js IIFE (regions 1587-2304 + 2784-3476) on
 * 2026-12-09: the block model and rendering, the unified block actions, the
 * drag & drop, the bubble menu, the slash command and the inline block
 * helpers — the row's "block/structure editing subsystem" megazone.
 *
 * Seam decisions (measured before the move):
 * - The state map (_blockEditors) and the core helpers (_makeBlockState,
 *   _renderBlockList, _collectFromDom, _syncBlocks) are SHARED with five
 *   app.js zones that stay (the page editor, the live preview, the
 *   autosave, the client-side validation, the revision history — ~20 call
 *   sites). The module owns them and exports the core API; app.js keeps
 *   IIFE-scope aliases assigned at init, so those call sites keep working
 *   verbatim — same object reference, same semantics.
 * - ctx carries what the zone borrows from app.js: store, i18n, icon,
 *   escapeHtml, showConfirm + the two schedulers that live in
 *   zones that stay (scheduleAutosave, schedulePreviewUpdate) plus
 *   openFilePickerModal. api and registerAction stay bare window globals
 *   (api.js sets window.api; app.js sets window.registerAction) — resolved
 *   at call time exactly as in app.js. (The first draft of this ctx carried
 *   `toast` — a scan false positive: the panel's toast helper is showToast()
 *   and the zone never called a bare toast; the shorthand read an undefined
 *   identifier and killed initRoutes at the first panel load — measured
 *   2026-12-09.)
 * - The four internal-only window handlers (initEntryBlockField,
 *   insertMarkdownBlock, autoGrow, handleSlashCommand) became module-local
 *   consts: measured, their only callers sit inside the zone, so the bare
 *   calls resolve lexically and the tripwire entries leave with them.
 * - _scheduleAutosave/_schedulePreviewUpdate calls read the ctx names —
 *   the only textual change beyond the four above.
 *
 * Characterized by tests/panelBlockEditor.test.js (reads the module, not
 * app.js — the row's DoD) and by the retargeted panelBlockPickerModal
 * spec. *
 * GODFILE-15 (issue #103): the row's named follow-up landed — the block
 * model (blockModel.js), the edit form (blockEditForm.js) and the list
 * rendering (blockRender.js) moved to their own modules of the ESM graph.
 * What stays is the state core, the entry-field init, the actions, the
 * subsystem init and the return API; the borrowed-deps pattern (the lets
 * below) is the one the new modules carry for their own deps. The init
 * order: model + edit-form at the top of init, render LAST (after the
 * subsystems hand back initDragDrop/handleSlashCommand — the render calls
 * only ever run after init).
 */

import { initBlockPicker } from "./blockPicker.js";
import { initBlockMenu } from "./blockMenu.js";
import { initBlockDragDrop } from "./blockDragDrop.js";
// GODFILE-15: the three new modules of the ESM graph — imported statically,
// resolved at parse time like the three subsystem imports above.
import {
	initBlockModel,
	genBlockId,
	makeBlock,
	safeMarkdown,
	blocksToMarkdown,
	blocksToHtml,
} from "./blockModel.js";
import { initBlockEditForm } from "./blockEditForm.js";
import { initBlockRender, _renderBlockList, autoGrow } from "./blockRender.js";

let store, i18n, icon, escapeHtml, showConfirm;
let scheduleAutosave, schedulePreviewUpdate, openFilePickerModal;

// The subsystem references (QUALITY-05 block sub-split): assigned at the
// end of init (initBlockSubsystems), from the subsystem modules' returns.
// The core calls them at run time (addBlockAt closes the picker, the input
// listeners route the slash command, the block list wires the drag & drop)
// — always after init.
let closeBlockPicker;
let handleSlashCommand;
let initDragDrop;

// Moved to module scope at QUALITY-64 wave 3: the module is a singleton
// per page load and initBlockEditor runs once per initRoutes, so the
// state map keeps exactly the identity the old closure gave it.
// Unified editor state keyed by editorKey.
// Page editor uses '__page__'; entry fields use the field name.
// Shape: { blocks, containerId, syncInputId }
const _blockEditors = {};

// ── Block Editor ─────────────────────────────────────────────

const BLOCK_TYPES = [
	{
		type: "text",
		label: "block.text",
		icon: "pilcrow",
		desc: "block.text_desc",
	},
	{
		type: "heading",
		label: "block.heading",
		icon: "heading-2", // the picker offers H2–H4; the H1 glyph promised more
		desc: "block.heading_desc",
	},
	{
		type: "image",
		label: "block.image",
		icon: "image",
		desc: "block.image_desc",
	},
	{
		type: "quote",
		label: "block.quote",
		icon: "quote",
		desc: "block.quote_desc",
	},
	{
		type: "divider",
		label: "block.divider",
		icon: "minus",
		desc: "block.divider_desc",
	},
	{
		type: "code",
		label: "block.code",
		icon: "code",
		desc: "block.code_desc",
	},
	{
		type: "callout",
		label: "block.callout",
		icon: "info",
		desc: "block.callout_desc",
	},
	{
		type: "video",
		label: "block.video",
		icon: "play-circle",
		desc: "block.video_desc",
	},
];

// With native CSS field-sizing support, textareas grow on their own and
// the JS autoGrow fallback must stay inert — an inline height would
// permanently override the CSS behavior.
const SUPPORTS_FIELD_SIZING =
	typeof CSS !== "undefined" && CSS.supports("field-sizing", "content");

/**
 * Init the subsystem with app.js's borrowed dependencies. Runs once, from
 * initRoutes(), before the first route resolves — the ctx is destructured
 * here, and the named wiring it calls (wireBlockEditorActions,
 * wireFormTextareaAutoGrow, initBlockSubsystems) fires with it.
 * QUALITY-64 wave 3: the 449-line body became named module functions — the
 * nesting was cargo from the verbatim move, nothing depended on it.
 */
export function initBlockEditor(ctx) {
	({ store, i18n, icon, escapeHtml, showConfirm } = ctx);
	({ scheduleAutosave, schedulePreviewUpdate, openFilePickerModal } = ctx);

	// GODFILE-15: model + edit-form take their borrowed deps here (the
	// call-time story: the functions run only after init completes).
	initBlockModel({ escapeHtml, i18n });
	initBlockEditForm({ escapeHtml, i18n, icon });

	wireBlockEditorActions();
	wireFormTextareaAutoGrow();
	initBlockSubsystems();

	return {
		// The core API the remaining app.js zones share (aliases at init).
		state: _blockEditors,
		makeBlockState: _makeBlockState,
		renderBlockList: _renderBlockList,
		collectFromDom: _collectFromDom,
		syncBlocks: _syncBlocks,
		// The five functions the page editor, the blueprint form generation,
		// the live preview and the validation call by bare name.
		initAllEntryBlockFields,
		genBlockId,
		safeMarkdown,
		blocksToMarkdown,
		blocksToHtml,
	};
}

// api and registerAction stay bare window globals — resolved at call time.
// QUALITY-64 wave 3 gathered the core's seven registrations; the picker,
// the menu and the page-locale zone register their actions in their own
// modules. Call order is unchanged: these seven, then the subsystem inits.
function wireBlockEditorActions() {
	registerAction("removeBlock", removeBlock);
	registerAction("addBlockAt", addBlockAt);
	registerAction("duplicateBlock", duplicateBlock);
	registerAction("moveBlock", moveBlock);
	registerAction("openBlockImagePicker", openBlockImagePicker);
	registerAction("setHeadingLevel", setHeadingLevel);
	registerAction("setCalloutVariant", setCalloutVariant);
}

function _makeBlockState(containerId, syncInputId = null) {
	// containerEl/syncInputEl are set for entry-style fields: the page
	// translation source panel duplicates the whole form (same IDs), so
	// getElementById would hit the source panel's copy instead of the
	// editable one. Element refs are re-established on every init.
	return {
		blocks: [],
		containerId,
		syncInputId,
		containerEl: null,
		syncInputEl: null,
	};
}

function _blockContainerOf(state) {
	if (state.containerEl?.isConnected) return state.containerEl;
	return document.getElementById(state.containerId);
}

function _syncBlocks(state) {
	const el = state.syncInputEl?.isConnected
		? state.syncInputEl
		: state.syncInputId
			? document.getElementById(state.syncInputId)
			: null;
	if (el) el.value = JSON.stringify(state.blocks);
}

function _collectFromDom(state) {
	state.blocks.forEach((block) => {
		collectBlockFromDom(block);
	});
	_syncBlocks(state);
}

// QUALITY-64 wave 3 split of the 42-line collector: the four common types
// inline, the three rarer ones dispatch to the second collector. Same
// order, same reads, branch bodies verbatim.
function collectBlockFromDom(block) {
	const id = block.id;
	if (block.type === "text") {
		const ta = document.getElementById(`block-content-${id}`);
		if (ta) block.content = ta.value;
	} else if (block.type === "heading") {
		const lvl = document.getElementById(`block-level-${id}`);
		const txt = document.getElementById(`block-text-${id}`);
		if (lvl) block.level = parseInt(lvl.value, 10);
		if (txt) block.text = txt.value;
	} else if (block.type === "image") {
		const src = document.getElementById(`block-src-${id}`);
		const alt = document.getElementById(`block-alt-${id}`);
		const cap = document.getElementById(`block-caption-${id}`);
		if (src) block.src = src.value;
		if (alt) block.alt = alt.value;
		if (cap) block.caption = cap.value;
	} else if (block.type === "quote") {
		const txt = document.getElementById(`block-text-${id}`);
		const cite = document.getElementById(`block-cite-${id}`);
		if (txt) block.text = txt.value;
		if (cite) block.cite = cite.value;
	} else collectSecondaryBlockType(block, id);
}

function collectSecondaryBlockType(block, id) {
	if (block.type === "code") {
		const lang = document.getElementById(`block-lang-${id}`);
		const code = document.getElementById(`block-content-${id}`);
		if (lang) block.language = lang.value;
		if (code) block.content = code.value;
	} else if (block.type === "callout") {
		const container = document.getElementById(`block-callout-${id}`);
		const text = document.getElementById(`block-text-${id}`);
		if (container?.dataset.variant) block.variant = container.dataset.variant;
		if (text) block.text = text.value;
	} else if (block.type === "video") {
		const url = document.getElementById(`block-url-${id}`);
		const cap = document.getElementById(`block-caption-${id}`);
		if (url) block.url = url.value;
		if (cap) block.caption = cap.value;
	}
}

const initEntryBlockField = (fieldName, rawJson, rootEl = null) => {
	let blocks = [];
	try {
		if (rawJson) blocks = JSON.parse(rawJson);
	} catch {
		blocks = [];
	}
	const root =
		rootEl ||
		document.querySelector(
			`#entry-form .entry-block-editor[data-field="${CSS.escape(fieldName)}"]`,
		) ||
		document.querySelector(
			`.entry-block-editor[data-field="${CSS.escape(fieldName)}"]`,
		);
	const state = _makeBlockState(
		"entry-block-list-" + fieldName,
		"entry-blocks-json-" + fieldName,
	);
	if (root) {
		state.containerEl = root.querySelector(".block-list");
		state.syncInputEl = root.querySelector('input[type="hidden"]');
	}
	state.blocks = blocks;
	_blockEditors[fieldName] = state;
	_renderBlockList(fieldName, state);
	_syncBlocks(state);
};

function initAllEntryBlockFields() {
	// Scope to the editable form: the page translation source panel renders
	// a second copy of every field with identical IDs — it must stay inert.
	const scope = document.getElementById("entry-form") || document;
	scope.querySelectorAll(".entry-block-editor[data-field]").forEach((el) => {
		const fieldName = el.dataset.field;
		const input = el.querySelector('input[type="hidden"]');
		initEntryBlockField(fieldName, input?.value || "", el);
	});
}

const removeBlock = async (key, id) => {
	if (!(await showConfirm(i18n.t("confirm.block_remove")))) return;
	const state = _blockEditors[key];
	if (!state) return;
	_collectFromDom(state);
	const idx = state.blocks.findIndex((b) => b.id === id);
	state.blocks = state.blocks.filter((b) => b.id !== id);
	_renderBlockList(key, state);
	_syncBlocks(state);
	scheduleAutosave(key);
	// Keep focus inside the editor: the removed block's field is gone,
	// so focus its former neighbor (or the empty-state button) instead of
	// dropping focus to <body>.
	setTimeout(() => {
		const neighbor = state.blocks[Math.max(0, idx - 1)];
		if (neighbor) {
			const card = document.getElementById(`block-card-${neighbor.id}`);
			const field = card?.querySelector("textarea,input:not([type=hidden])");
			field?.focus();
			return;
		}
		const emptyState = _blockContainerOf(state)?.querySelector(".block-empty-state");
		emptyState?.focus();
	}, 40);
};

const addBlockAt = (key, type, insertIndex) => {
	closeBlockPicker();
	const state = _blockEditors[key];
	if (!state) return;
	_collectFromDom(state);
	const newBlock = makeBlock(type);
	state.blocks.splice(insertIndex, 0, newBlock);
	_renderBlockList(key, state);
	_syncBlocks(state);
	scheduleAutosave(key);
	setTimeout(() => {
		const card = document.getElementById(`block-card-${newBlock.id}`);
		card?.scrollIntoView({ behavior: "smooth", block: "nearest" });
		card?.querySelector("textarea,input:not([type=hidden])")?.focus();
	}, 40);
};

const duplicateBlock = (key, id) => {
	document.querySelectorAll(".block-context-menu").forEach((m) => m.remove());
	const state = _blockEditors[key];
	if (!state) return;
	_collectFromDom(state);
	const idx = state.blocks.findIndex((b) => b.id === id);
	if (idx < 0) return;
	const copy = JSON.parse(JSON.stringify(state.blocks[idx]));
	copy.id = genBlockId();
	state.blocks.splice(idx + 1, 0, copy);
	_renderBlockList(key, state);
	_syncBlocks(state);
	scheduleAutosave(key);
	// Focus the duplicated block so assistive tech announces the new one.
	setTimeout(() => {
		const card = document.getElementById(`block-card-${copy.id}`);
		card?.querySelector("textarea,input:not([type=hidden])")?.focus();
	}, 40);
};

// Keyboard-accessible alternative to drag & drop reordering.
const moveBlock = (key, id, dir) => {
	document.querySelectorAll(".block-context-menu").forEach((m) => m.remove());
	const state = _blockEditors[key];
	if (!state) return;
	_collectFromDom(state);
	const idx = state.blocks.findIndex((b) => b.id === id);
	const to = idx + (typeof dir === "string" ? parseInt(dir, 10) : dir);
	if (idx < 0 || to < 0 || to >= state.blocks.length) return;
	const [moved] = state.blocks.splice(idx, 1);
	state.blocks.splice(to, 0, moved);
	_renderBlockList(key, state);
	_syncBlocks(state);
	scheduleAutosave(key);
	setTimeout(() => {
		const card = document.getElementById(`block-card-${id}`);
		card?.scrollIntoView({ behavior: "smooth", block: "nearest" });
		// Move by keyboard: keep focus on the moved block's field.
		const field = card?.querySelector("textarea,input:not([type=hidden])");
		field?.focus();
	}, 0);
};

const insertMarkdownBlock = (blockId, before, after) => {
	const ta = document.getElementById(`block-content-${blockId}`);
	if (!ta) return;
	const s = ta.selectionStart,
		e = ta.selectionEnd;
	const sel = ta.value.substring(s, e);
	ta.value =
		ta.value.substring(0, s) + before + sel + after + ta.value.substring(e);
	ta.setSelectionRange(s + before.length, s + before.length + sel.length);
	ta.focus();
	// Programmatic value changes fire no events — dispatch input so the
	// delegated listeners run (auto-grow, preview refresh, autosave).
	ta.dispatchEvent(new Event("input", { bubbles: true }));
};

const openBlockImagePicker = async (blockId) => {
	store.set("blockImageTarget", blockId, { silent: true });
	// A block image is an image: the picker must not offer a pdf.
	store.set("fileInputAccept", "image/*", { silent: true });
	await openFilePickerModal();
};

// Fallback auto-grow for regular form textareas in browsers without CSS
// field-sizing (the primary path lives in the panel stylesheet set). Delegated because
// forms re-render constantly; focusin fixes fields that start out clipped.
function wireFormTextareaAutoGrow() {
	if (SUPPORTS_FIELD_SIZING) return;
	const growFormTextarea = (e) => {
		const t = e.target;
		if (
			t instanceof HTMLTextAreaElement &&
			t.closest(".form-field, .editor-field, .form-group, .config-field")
		) {
			autoGrow(t);
		}
	};
	document.addEventListener("input", growFormTextarea);
	document.addEventListener("focusin", growFormTextarea);
}

const setHeadingLevel = (blockId, level, btn) => {
	const sel = document.getElementById(`block-level-${blockId}`);
	if (sel) sel.value = level;
	const input = document.getElementById(`block-text-${blockId}`);
	if (input)
		input.className = input.className.replace(/level-\d/, `level-${level}`);
	btn
		?.closest(".block-inline-level-bar")
		?.querySelectorAll("button")
		?.forEach((b) => {
			b.classList.toggle("active", b === btn);
		});
	input?.focus();
	// Trigger preview + autosave
	const editorKey =
		input?.closest("[data-editor-key]")?.dataset.editorKey || "__page__";
	schedulePreviewUpdate(editorKey);
	scheduleAutosave(editorKey);
};

const setCalloutVariant = (blockId, variant, btn) => {
	const container = document.getElementById(`block-callout-${blockId}`);
	if (!container) return;
	container.dataset.variant = variant;
	container.className = container.className.replace(
		/block-callout--\S+/,
		`block-callout--${variant}`,
	);
	const ICONS = { info: "ℹ", warning: "⚠", tip: "💡" };
	const iconEl = container.querySelector(".block-callout-icon");
	if (iconEl) iconEl.textContent = ICONS[variant] || "ℹ";
	btn
		?.closest(".block-inline-callout-types")
		?.querySelectorAll("button")
		?.forEach((b) => {
			b.classList.toggle("active", b === btn);
		});
	// Trigger preview update
	const editorKey =
		container.closest("[data-editor-key]")?.dataset.editorKey || "__page__";
	schedulePreviewUpdate(editorKey);
	scheduleAutosave(editorKey);
};
registerAction("setCalloutVariant", setCalloutVariant);

// ── Subsystems (QUALITY-05 block sub-split) ───────────────────────────
// The picker, the popovers (bubble/kebab/slash) and the drag & drop moved
// to their own modules. They are initialized with the core's state and
// borrowed deps, and hand back the references the core calls (QUALITY-64
// split the 43-line init body into the two groups it already was).
function initBlockSubsystems() {
	initBlockPopups();
	initBlockRendering();
}

function initBlockPopups() {
const pickerApi = initBlockPicker({ blockTypes: BLOCK_TYPES, store, i18n, icon });
closeBlockPicker = pickerApi.closeBlockPicker;
const menuApi = initBlockMenu({
	blockTypes: BLOCK_TYPES,
	blockEditors: _blockEditors,
	escapeHtml,
	i18n,
	icon,
	insertMarkdownBlock,
	collectFromDom: _collectFromDom,
	makeBlock,
	renderBlockList: _renderBlockList,
	syncBlocks: _syncBlocks,
	scheduleAutosave,
});
handleSlashCommand = menuApi.handleSlashCommand;
}

function initBlockRendering() {
const dndApi = initBlockDragDrop({
	blockEditors: _blockEditors,
	blockContainerOf: _blockContainerOf,
	collectFromDom: _collectFromDom,
	renderBlockList: _renderBlockList,
	syncBlocks: _syncBlocks,
	scheduleAutosave,
});
initDragDrop = dndApi.initDragDrop;

// GODFILE-15: the render module initializes LAST — it receives the
// subsystem refs by value (issue #103: no getter façade needed, the
// values are assigned two lines above and the render calls only ever
// run after init).
initBlockRender({
	blockTypes: BLOCK_TYPES,
	escapeHtml,
	i18n,
	icon,
	supportsFieldSizing: SUPPORTS_FIELD_SIZING,
	schedulePreviewUpdate,
	scheduleAutosave,
	blockEditors: _blockEditors,
	blockContainerOf: _blockContainerOf,
	initDragDrop,
	handleSlashCommand,
});
}
