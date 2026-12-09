/**
 * The block drag & drop subsystem (QUALITY-05 block sub-split, 2026-12-09).
 *
 * Moved verbatim out of blockEditor.js (region 1082-1185): _initDragDrop —
 * the armed-drag-handle listeners (mousedown arms, dragstart/dragend,
 * dragover/dragleave, drop reorders the state map and re-renders).
 * initBlockDragDrop hands back initDragDrop: the core's block-list render
 * wires it per editor (the only core->dnd reference).
 *
 * Deps: blockEditors (the core's state map), blockContainerOf,
 * collectFromDom, renderBlockList, syncBlocks (the core helpers the drop
 * handler calls) + scheduleAutosave.
 */

export function initBlockDragDrop(deps) {
	const {
		blockEditors,
		blockContainerOf,
		collectFromDom,
		renderBlockList,
		syncBlocks,
		scheduleAutosave,
	} = deps;

	// ── Drag & Drop ───────────────────────────────────────────────────────────

	function _initDragDrop(editorKey) {
		const initState = blockEditors[editorKey];
		if (!initState) return;
		const container = blockContainerOf(initState);
		// Guard: only attach once per container element lifetime
		if (!container || container._dndAttached) return;
		container._dndAttached = true;

		// Listeners survive re-inits of the editor (initEntryBlockField replaces
		// blockEditors[editorKey] with a fresh object, the container element
		// stays). Never close over the state object — resolve it per event, and
		// keep transient drag bookkeeping local to this attachment.
		const drag = { id: null, target: null };

		// Cards are NOT draggable by default: a draggable ancestor suppresses
		// native mouse text selection inside its textareas/inputs (Chromium),
		// which broke selecting text to format it. Instead, draggable is armed
		// only while the pointer is down on the drag handle.
		container.addEventListener("mousedown", (e) => {
			const handle = e.target.closest(".block-drag-handle");
			if (!handle) return;
			const card = handle.closest(".block-card");
			if (card) card.draggable = true;
		});
		const disarmDrag = () => {
			container
				.querySelectorAll('.block-card[draggable="true"]')
				.forEach((c) => (c.draggable = false));
		};
		container.addEventListener("mouseup", disarmDrag);

		container.addEventListener("dragstart", (e) => {
			// Block drag initiation from text inputs
			if (e.target.closest("textarea, input, select")) {
				e.preventDefault();
				return;
			}
			const card = e.target.closest(".block-card[draggable]");
			if (!card || card.dataset.editorKey !== editorKey) return;
			drag.id = card.dataset.blockId;
			e.dataTransfer.effectAllowed = "move";
			e.dataTransfer.setData("text/plain", drag.id);
			card.classList.add("block-dragging");
		});

		container.addEventListener("dragend", () => {
			container
				.querySelectorAll(".block-dragging")
				.forEach((el) => el.classList.remove("block-dragging"));
			container
				.querySelectorAll(".drop-before,.drop-after")
				.forEach((el) => el.classList.remove("drop-before", "drop-after"));
			drag.id = null;
			drag.target = null;
			disarmDrag();
		});

		container.addEventListener("dragover", (e) => {
			e.preventDefault();
			e.dataTransfer.dropEffect = "move";
			const wrapper = e.target.closest(".block-wrapper");
			if (!wrapper || wrapper.dataset.blockId === drag.id) return;
			if (drag.target && drag.target !== wrapper) {
				drag.target.classList.remove("drop-before", "drop-after");
			}
			drag.target = wrapper;
			const rect = wrapper.getBoundingClientRect();
			const isTop = e.clientY < rect.top + rect.height / 2;
			wrapper.classList.toggle("drop-before", isTop);
			wrapper.classList.toggle("drop-after", !isTop);
		});

		container.addEventListener("dragleave", (e) => {
			if (!container.contains(e.relatedTarget)) {
				drag.target?.classList.remove("drop-before", "drop-after");
				drag.target = null;
			}
		});

		container.addEventListener("drop", (e) => {
			e.preventDefault();
			const state = blockEditors[editorKey];
			if (!state) return;
			const fromId = drag.id || e.dataTransfer.getData("text/plain");
			const wrapper = e.target.closest(".block-wrapper");
			if (!wrapper || !fromId) return;
			const toId = wrapper.dataset.blockId;
			if (!toId || fromId === toId) return;
			const before = wrapper.classList.contains("drop-before");
			wrapper.classList.remove("drop-before", "drop-after");
			collectFromDom(state);
			const fromIdx = state.blocks.findIndex((b) => b.id === fromId);
			let toIdx = state.blocks.findIndex((b) => b.id === toId);
			if (fromIdx < 0 || toIdx < 0) return;
			const [moved] = state.blocks.splice(fromIdx, 1);
			toIdx = state.blocks.findIndex((b) => b.id === toId);
			state.blocks.splice(before ? toIdx : toIdx + 1, 0, moved);
			renderBlockList(editorKey, state);
			syncBlocks(state);
			scheduleAutosave(editorKey);
		});
	}

	return { initDragDrop: _initDragDrop };
}
