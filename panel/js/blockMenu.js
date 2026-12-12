/**
 * The block menu subsystem (QUALITY-05 block sub-split, 2026-12-09).
 *
 * Moved verbatim out of blockEditor.js: the kebab context menu (974-1012),
 * the bubble menu + its mouseup/keyup wiring (1187-1258) and the slash
 * command (1260-1394) — the three popovers around a block. initBlockMenu
 * registers showBlockMenu, wires the bubble's document listeners, and hands
 * back handleSlashCommand: the core's input listeners route the slash
 * command here (the only core->menu reference).
 *
 * Deps: blockTypes (the slash picker filters the core's block-type table),
 * blockEditors (the core's state map — named `blockEditors`, not `state`,
 * because the moved code declares its own `state` locals), escapeHtml,
 * i18n, icon, and the core helpers the popovers call: insertMarkdownBlock
 * (the bubble), collectFromDom/makeBlock/renderBlockList/syncBlocks +
 * scheduleAutosave (the slash picker inserts a block).
 */

export function initBlockMenu(deps) {
	const {
		blockTypes,
		blockEditors,
		escapeHtml,
		i18n,
		icon,
		insertMarkdownBlock,
		collectFromDom,
		makeBlock,
		renderBlockList,
		syncBlocks,
		scheduleAutosave,
	} = deps;

	const showBlockMenu = (key, id, btn) => {
		document.querySelectorAll(".block-context-menu").forEach((m) => m.remove());
		const state = blockEditors[key];
		if (!state) return;
		const index = state.blocks.findIndex((block) => block.id === id);
		const menu = document.createElement("div");
		menu.className = "block-context-menu";
		menu.setAttribute("role", "menu");
		menu.innerHTML = `
            <button type="button" role="menuitem" data-action="moveBlock" data-params='{"key":"${escapeHtml(key)}","id":"${escapeHtml(id)}","dir":-1}'${index <= 0 ? " disabled" : ""} aria-label="${escapeHtml(i18n.t("block.move_up_block"))}">
                ${icon("arrow-up", 14)} ${escapeHtml(i18n.t("block.move_up"))}
            </button>
            <button type="button" role="menuitem" data-action="moveBlock" data-params='{"key":"${escapeHtml(key)}","id":"${escapeHtml(id)}","dir":1}'${index < 0 || index >= state.blocks.length - 1 ? " disabled" : ""} aria-label="${escapeHtml(i18n.t("block.move_down_block"))}">
                ${icon("arrow-down", 14)} ${escapeHtml(i18n.t("block.move_down"))}
            </button>
            <hr class="block-menu-divider" role="separator">
            <button type="button" role="menuitem" data-action="duplicateBlock" data-params='{"key":"${escapeHtml(key)}","id":"${escapeHtml(id)}"}' aria-label="${escapeHtml(i18n.t("block.duplicate_block"))}">
                ${icon("copy", 14)} ${escapeHtml(i18n.t("block.duplicate"))}
            </button>
            <hr class="block-menu-divider" role="separator">
            <button type="button" class="danger" role="menuitem" data-action="removeBlock" data-params='{"key":"${escapeHtml(key)}","id":"${escapeHtml(id)}"}' aria-label="${escapeHtml(i18n.t("block.remove_block"))}">
                ${icon("trash-2", 14)} ${escapeHtml(i18n.t("block.remove"))}
            </button>`;
		// Append to body and position fixed below the button
		document.body.appendChild(menu);
		const rect = btn.getBoundingClientRect();
		menu.style.position = "fixed";
		menu.style.top = rect.bottom + 4 + "px";
		menu.style.right = window.innerWidth - rect.right + "px";
		menu.style.left = "auto";
		const close = (e) => {
			if (!menu.contains(e.target) && e.target !== btn) {
				// If focus was inside the menu, removing it would drop focus
				// to <body> — hand it back to the kebab (mouse users who
				// never focused the menu are untouched).
				const hadFocus = menu.contains(document.activeElement);
				menu.remove();
				document.removeEventListener("click", close);
				if (hadFocus && document.contains(btn)) btn.focus();
			}
		};
		setTimeout(() => document.addEventListener("click", close), 0);

		// Keyboard mechanics (QUALITY-52 wave B): focus used to stay on the
		// kebab while the menu sat at the document's end — a keyboard user had
		// to Tab through the whole page to reach the items, and Escape did not
		// close the menu (it is not a .modal-overlay). Now: focus enters the
		// menu, ↑/↓/Home/End move between the enabled items, Escape closes and
		// returns focus to the kebab, and Tab closes and returns there too —
		// the next Tab then walks forward from the trigger, so focus never
		// drops to <body>. Activation (Enter/click) is the actions' own
		// business: moveBlock/duplicateBlock/removeBlock each restore focus
		// after their re-render.
		const items = () => [...menu.querySelectorAll("button:not([disabled])")];
		const closeAndRestore = () => {
			menu.remove();
			document.removeEventListener("click", close);
			if (document.contains(btn)) btn.focus();
		};
		menu.addEventListener("keydown", (e) => {
			const list = items();
			const current = list.indexOf(document.activeElement);
			if (e.key === "ArrowDown") {
				e.preventDefault();
				(list[current + 1] || list[0])?.focus();
			} else if (e.key === "ArrowUp") {
				e.preventDefault();
				(list[current - 1] || list[list.length - 1])?.focus();
			} else if (e.key === "Home") {
				e.preventDefault();
				list[0]?.focus();
			} else if (e.key === "End") {
				e.preventDefault();
				list[list.length - 1]?.focus();
			} else if (e.key === "Escape" || e.key === "Tab") {
				e.preventDefault();
				closeAndRestore();
			}
		});
		items()[0]?.focus();
	};
	registerAction("showBlockMenu", showBlockMenu);

	// ── Bubble Menu ───────────────────────────────────────────────────────────

	function _showBubbleMenu(blockId, rect) {
		const existing = document.getElementById("block-bubble-menu");
		if (existing) existing.remove();
		const menu = document.createElement("div");
		menu.id = "block-bubble-menu";
		menu.className = "block-bubble-menu";
		// data-attributes + one delegated listener — inline on*= handlers are
		// silently blocked by the nonce CSP (script-src without 'unsafe-inline').
		menu.innerHTML = `
            <button type="button" data-md-before="**" data-md-after="**" title="${escapeHtml(i18n.t("bubble.bold"))}"><strong>B</strong></button>
            <button type="button" data-md-before="*" data-md-after="*" title="${escapeHtml(i18n.t("bubble.italic"))}"><em>I</em></button>
            <button type="button" data-md-before="~~" data-md-after="~~" title="${escapeHtml(i18n.t("bubble.strikethrough"))}"><s>S</s></button>
            <button type="button" data-md-before="[" data-md-after="](url)" title="${escapeHtml(i18n.t("bubble.link"))}">↗</button>
            <span class="bubble-sep"></span>
            <button type="button" data-md-before="## " data-md-after="" title="H2">H2</button>
            <button type="button" data-md-before="### " data-md-after="" title="H3">H3</button>`;
		menu.addEventListener("mousedown", (e) => {
			const btn = e.target.closest("button[data-md-before]");
			if (!btn) return;
			// Keep focus (and the selection) in the textarea
			e.preventDefault();
			insertMarkdownBlock(blockId, btn.dataset.mdBefore, btn.dataset.mdAfter);
		});
		document.body.appendChild(menu);
		const mRect = menu.getBoundingClientRect();
		const top = Math.max(8, rect.top + window.scrollY - mRect.height - 6);
		const left = Math.max(
			8,
			Math.min(
				rect.left + window.scrollX + (rect.width - mRect.width) / 2,
				window.innerWidth - mRect.width - 8,
			),
		);
		menu.style.top = top + "px";
		menu.style.left = left + "px";
	}

	document.addEventListener("mouseup", (e) => {
		// Only show bubble menu for text blocks (not code blocks)
		const ta = e.target.closest(
			'textarea.block-inline-textarea[id^="block-content-"]',
		);
		if (!ta) {
			if (!e.target.closest("#block-bubble-menu")) {
				document.getElementById("block-bubble-menu")?.remove();
			}
			return;
		}
		setTimeout(() => {
			if (ta.selectionStart === ta.selectionEnd) {
				document.getElementById("block-bubble-menu")?.remove();
				return;
			}
			const blockId = ta.id.replace("block-content-", "");
			const rect = ta.getBoundingClientRect();
			_showBubbleMenu(blockId, {
				top: rect.top,
				left: rect.left,
				width: rect.width,
			});
		}, 10);
	});

	document.addEventListener("keyup", (e) => {
		const ta = e.target.closest('textarea[id^="block-content-"]');
		if (!ta) return;
		if (ta.selectionStart === ta.selectionEnd) {
			document.getElementById("block-bubble-menu")?.remove();
		}
	});

	// ── Slash Command ─────────────────────────────────────────────────────────

	const handleSlashCommand = (editorKey, blockId, event) => {
		const ta = event.target;
		const pos = ta.selectionStart;
		const val = ta.value;
		if (val[pos - 1] !== "/") {
			_hideSlashPicker();
			return;
		}
		const before = val.substring(0, pos - 1);
		if (before !== "" && !/[\n\s]$/.test(before)) {
			_hideSlashPicker();
			return;
		}
		_showSlashPicker(editorKey, blockId, ta, pos);
	};

	function _showSlashPicker(editorKey, blockId, ta, slashPos) {
		_hideSlashPicker();
		const picker = document.createElement("div");
		picker.id = "slash-picker";
		picker.className = "slash-picker";
		picker.innerHTML = blockTypes.filter((t) => t.type !== "text")
			.map(
				(t) => `
            <button type="button" class="slash-picker-item" data-type="${t.type}">
                ${icon(t.icon, 16)}
                <span class="slash-picker-name">${escapeHtml(i18n.t(t.label))}</span>
                <span class="slash-picker-desc">${escapeHtml(i18n.t(t.desc))}</span>
            </button>`,
			)
			.join("");
		const rect = ta.getBoundingClientRect();
		document.body.appendChild(picker);
		picker.style.top = rect.bottom + window.scrollY + 4 + "px";
		picker.style.left = rect.left + window.scrollX + "px";

		const pick = (type) => {
			ta.value =
				ta.value.substring(0, slashPos - 1) + ta.value.substring(slashPos);
			const state = blockEditors[editorKey];
			if (!state) return;
			collectFromDom(state);
			const idx = state.blocks.findIndex((b) => b.id === blockId);
			const insertIdx = idx >= 0 ? idx + 1 : state.blocks.length;
			// If the source text block is left empty (the slash was its only
			// content), the new block replaces it — otherwise it reads as a
			// phantom empty paragraph right above the new block.
			const source = idx >= 0 ? state.blocks[idx] : null;
			if (
				source &&
				source.type === "text" &&
				!String(source.content || "").trim()
			) {
				state.blocks.splice(idx, 1);
				// The inserted block now sits directly after the predecessor.
				const adjusted = idx >= state.blocks.length ? state.blocks.length : idx;
				state.blocks.splice(adjusted, 0, makeBlock(type));
				const newId = state.blocks[adjusted].id;
				renderBlockList(editorKey, state);
				syncBlocks(state);
				scheduleAutosave(editorKey);
				_hideSlashPicker();
				setTimeout(() => {
					const card = document.getElementById(`block-card-${newId}`);
					card?.querySelector("textarea,input:not([type=hidden])")?.focus();
				}, 40);
				return;
			}
			const newBlock = makeBlock(type);
			state.blocks.splice(insertIdx, 0, newBlock);
			renderBlockList(editorKey, state);
			syncBlocks(state);
			scheduleAutosave(editorKey);
			_hideSlashPicker();
			setTimeout(() => {
				const card = document.getElementById(`block-card-${newBlock.id}`);
				card?.querySelector("textarea,input:not([type=hidden])")?.focus();
			}, 40);
		};

		picker.querySelectorAll("button").forEach((btn) => {
			btn.addEventListener("mousedown", (e) => {
				e.preventDefault();
				pick(btn.dataset.type);
			});
		});

		// Keyboard navigation — focus stays in the textarea, so intercept keys
		// there: ↑/↓ move the highlight, Enter picks, Escape closes.
		const items = [...picker.querySelectorAll(".slash-picker-item")];
		let activeIdx = 0;
		const setActive = (i) => {
			activeIdx = (i + items.length) % items.length;
			items.forEach((el, n) => {
				el.classList.toggle("active", n === activeIdx);
			});
			items[activeIdx].scrollIntoView({ block: "nearest" });
		};
		setActive(0);
		const keyHandler = (e) => {
			if (e.key === "ArrowDown") {
				e.preventDefault();
				setActive(activeIdx + 1);
			} else if (e.key === "ArrowUp") {
				e.preventDefault();
				setActive(activeIdx - 1);
			} else if (e.key === "Enter") {
				e.preventDefault();
				pick(items[activeIdx].dataset.type);
			} else if (e.key === "Escape") {
				e.preventDefault();
				_hideSlashPicker();
			}
		};
		ta.addEventListener("keydown", keyHandler);
		picker._cleanup = () => ta.removeEventListener("keydown", keyHandler);

		const close = (e) => {
			if (!picker.contains(e.target)) {
				_hideSlashPicker();
				document.removeEventListener("click", close);
			}
		};
		setTimeout(() => document.addEventListener("click", close), 0);
	}

	function _hideSlashPicker() {
		const picker = document.getElementById("slash-picker");
		if (picker) {
			picker._cleanup?.();
			picker.remove();
		}
	}

	return { handleSlashCommand };
}
