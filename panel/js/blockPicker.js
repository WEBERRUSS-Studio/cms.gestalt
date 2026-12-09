/**
 * The block picker subsystem (QUALITY-05 block sub-split, 2026-12-09).
 *
 * Moved verbatim out of blockEditor.js (region 806-954): the SVG-icon
 * helper, the picker card/body/header builders, showBlockPickerAt and
 * closeBlockPicker — the "add block" modal. initBlockPicker(deps) registers
 * the two actions and hands back closeBlockPicker: the core's addBlockAt
 * closes the picker when a block lands (the only core->picker reference).
 *
 * Deps: blockTypes (the core's block-type table), store (the picker's
 * target/opener/esc-handler state lives in the store), i18n, icon. api and
 * registerAction stay bare window globals, as everywhere in the panel.
 */

export function initBlockPicker(deps) {
	const { blockTypes, store, i18n, icon } = deps;

	// icons.js returns an SVG string; importing it into the document gives a
	// real node, so a block UI built with DOM methods can still use Lucide.
	function _blockSvgIcon(name, size) {
		const parsed = new DOMParser().parseFromString(icon(name, size), "image/svg+xml")
			.documentElement;
		return parsed && parsed.tagName.toLowerCase() === "svg"
			? document.importNode(parsed, true)
			: null;
	}

	// The picker is built with DOM methods rather than an HTML string: its copy
	// is translated and its data-params carry an editor key, and textContent +
	// JSON.stringify keep both out of the HTML parser entirely.
	function _blockPickerCard(key, insertIndex, type) {
		const btn = document.createElement("button");
		btn.type = "button";
		btn.className = "block-picker-card";
		btn.dataset.action = "addBlockAt";
		btn.dataset.params = JSON.stringify({ key, type: type.type, insertIndex });
		const glyph = document.createElement("span");
		glyph.className = "block-picker-icon";
		const svg = _blockSvgIcon(type.icon, 28);
		if (svg) glyph.appendChild(svg);
		const label = document.createElement("span");
		label.className = "block-picker-label";
		label.textContent = i18n.t(type.label);
		const desc = document.createElement("span");
		desc.className = "block-picker-desc";
		desc.textContent = i18n.t(type.desc);
		btn.append(glyph, label, desc);
		return btn;
	}

	function _blockPickerBody(key, insertIndex) {
		const search = document.createElement("input");
		search.type = "search";
		search.id = "block-picker-search";
		search.className = "field-type-search";
		search.placeholder = i18n.t("block.filter_placeholder");
		search.autocomplete = "off";
		const none = document.createElement("p");
		none.className = "field-type-no-match";
		none.hidden = true;
		none.textContent = i18n.t("block.no_match");
		const filter = document.createElement("div");
		filter.className = "block-picker-filter";
		filter.append(search, none);
		const grid = document.createElement("div");
		grid.className = "block-picker-grid";
		grid.append(...blockTypes.map((t) => _blockPickerCard(key, insertIndex, t)));
		const body = document.createElement("div");
		body.className = "modal-body";
		body.append(filter, grid);
		return body;
	}

	function _blockPickerHeader() {
		const close = document.createElement("button");
		close.type = "button";
		close.className = "modal-close";
		close.dataset.action = "closeBlockPicker";
		close.setAttribute("aria-label", i18n.t("modal.close"));
		const glyph = _blockSvgIcon("x", 18);
		if (glyph) close.appendChild(glyph);
		const title = document.createElement("h3");
		title.textContent = i18n.t("block.add_block");
		const header = document.createElement("div");
		header.className = "modal-header";
		header.append(title, close);
		return header;
	}

	// insertIndex only ever comes from an array length or index, but the value
	// is read back out of a data-params JSON string, so it is normalised here.
	const showBlockPickerAt = (key, insertIndex) => {
		const idx = Number.isFinite(Number(insertIndex)) ? Number(insertIndex) : 0;
		store.set("blockPickerTarget", { key, insertIndex: idx }, { silent: true });
		store.set("blockPickerOpener", document.activeElement, { silent: true });
		document.getElementById("block-picker-modal")?.remove();
		const modal = document.createElement("div");
		modal.id = "block-picker-modal";
		modal.className = "modal-overlay";
		const dialog = document.createElement("div");
		dialog.className = "modal block-picker-dialog";
		dialog.setAttribute("role", "dialog");
		dialog.setAttribute("aria-modal", "true");
		dialog.setAttribute("aria-label", i18n.t("block.add_block"));
		dialog.append(_blockPickerHeader(), _blockPickerBody(key, idx));
		modal.append(dialog);
		document.body.appendChild(modal);
		modal.addEventListener("click", (e) => {
			if (e.target === modal) closeBlockPicker();
		});
		// Escape must work no matter where focus sits (the opener button lives
		// outside the modal), so listen on document, not the modal.
		const escHandler = (e) => {
			if (e.key === "Escape") {
				closeBlockPicker();
				return;
			}
			if (e.key !== "Tab") return;
			const focusable = [...modal.querySelectorAll("button:not([disabled]):not([hidden]), input:not([disabled]):not([hidden])")];
			const first = focusable[0];
			const last = focusable[focusable.length - 1];
			if (e.shiftKey && document.activeElement === first) {
				e.preventDefault();
				last.focus();
			} else if (!e.shiftKey && document.activeElement === last) {
				e.preventDefault();
				first.focus();
			}
		};
		store.set("blockPickerEscHandler", escHandler, { silent: true });
		document.addEventListener("keydown", escHandler);
		// Same filter UX the blueprint type picker got: eight cards scan fine,
		// but typing "cal" beats reading them all.
		const filter = modal.querySelector("#block-picker-search");
		if (filter) {
			filter.addEventListener("input", () => {
				const q = filter.value.trim().toLowerCase();
				let hits = 0;
				modal.querySelectorAll(".block-picker-card").forEach((card) => {
					const on = q === "" || card.textContent.toLowerCase().includes(q);
					card.hidden = !on;
					if (on) hits++;
				});
				const none = modal.querySelector(".field-type-no-match");
				if (none) none.hidden = hits !== 0;
			});
			filter.focus();
		} else {
			modal.querySelector(".block-picker-card")?.focus();
		}
	};
	registerAction("showBlockPickerAt", showBlockPickerAt);

	const closeBlockPicker = () => {
		document.getElementById("block-picker-modal")?.remove();
		store.set("blockPickerTarget", null, { silent: true });
		const escHandler = store.get("blockPickerEscHandler");
		if (escHandler) {
			document.removeEventListener("keydown", escHandler);
			store.set("blockPickerEscHandler", null, { silent: true });
		}
		const opener = store.get("blockPickerOpener");
		if (opener?.isConnected) opener.focus();
		store.set("blockPickerOpener", null, { silent: true });
	};
	registerAction("closeBlockPicker", closeBlockPicker);

	return { closeBlockPicker };
}
