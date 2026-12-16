/**
 * The keyboard shortcuts subsystem (GODFILE-22 stage 2, issue #158).
 *
 * The Keyboard Shortcuts region of the stage-2 map (172 lines @ 6140,
 * 5 744–5 915) moved out of the app.js IIFE: the KEYBOARD_SHORTCUTS grid,
 * the three handlers (save / escape / back), the shortcuts modal
 * (buildShortcutsModalHtml + openShortcutsModal) and the dispatcher. The
 * map's verdict: "handleSaveShortcut/handleEscapeShortcut/navigateLightbox
 * are module-scoped and tangle with the entry/page action areas — needs a
 * seam concept before the cut." The seam concept is the host-seam idiom:
 *
 * - The entangled host functions arrive via ctx: navigateLightbox and
 *   closeLightbox (the lightbox viewer) + contentArea (the modal inserts
 *   into it). clearBulkSelection, escapeHtml and trapDialogFocus stay bare
 *   window globals resolved at call time (clearBulkSelection is already a
 *   window global; trapDialogFocus publishes from components/dialogs.js).
 * - The shortcutsCleanup host integration rides a ctx setter: the module
 *   writes it through setShortcutsCleanup, and the host publishes it on
 *   window (GODFILE-22 stage 4, issue #183: the Page Actions module's
 *   closeModal — the only reader — reads it bare through the publication).
 * - The openShortcutsModal publication moves with the region — the
 *   panel-globals row is name-keyed and survives (the cut-11 pattern).
 *
 * The Ctrl+S dedup (the cut-12 finding, named not fixed there): app.js
 * carried two divergent registrations — a load-time section that clicked
 * #save-entry-btn on ctrl||meta, and this dispatcher's ctrl-only branch
 * that clicks #save-entry-btn || #save-blueprint-btn. The load-time section
 * is gone; the dispatcher's branch takes the union (ctrl || meta), so
 * every combination that worked before still works — the behavior matrix
 * is recorded in the issue.
 *
 * Load contract: classic script before the orchestrator (the pageEditor
 * pattern — publishes its init on window); initRoutes() calls
 * initKeyboardShortcuts once, and the dispatcher registers there (the
 * load-time registration is gone with the dedup). The Jest specs require
 * the module and evaluate it for real.
 */
(() => {
	let navigateLightbox, closeLightbox, contentArea, setShortcutsCleanup;

	/**
	 * Init the subsystem with app.js's borrowed dependencies. Runs once,
	 * from initRoutes() — the dispatcher registers here, with the ctx in hand.
	 */
	window.initKeyboardShortcuts = function initKeyboardShortcuts(ctx) {
		({ navigateLightbox, closeLightbox, contentArea, setShortcutsCleanup } = ctx);

	// ── Keyboard Shortcuts ───────────────────────────────────

	const KEYBOARD_SHORTCUTS = [
		{
			keys: ["Ctrl", "S"],
			actionKey: "shortcuts.action_save",
			handler: handleSaveShortcut,
		},
		{
			keys: ["Escape"],
			actionKey: "shortcuts.action_close",
			handler: handleEscapeShortcut,
		},
		{
			keys: ["← / →"],
			actionKey: "shortcuts.action_navigate",
			handler: (e) => {
				if (document.getElementById("image-lightbox")) {
					navigateLightbox(e.key === "ArrowLeft" ? -1 : 1);
				}
			},
		},
		{
			keys: ["Ctrl", "Z"],
			actionKey: "shortcuts.action_back",
			handler: handleBackShortcut,
		},
		{
			keys: ["?"],
			actionKey: "shortcuts.action_show",
			handler: window.openShortcutsModal,
		},
	];

	function handleSaveShortcut(e) {
		const saveBtn =
			document.getElementById("save-entry-btn") ||
			document.getElementById("save-blueprint-btn");
		if (saveBtn) {
			e.preventDefault();
			saveBtn.click();
		}
	}

	function handleEscapeShortcut(e) {
		// The persistent dialogs are toggled by is-hidden and own their
		// Escape (the focus trap cancels them). Removing nodes here destroyed
		// them for good (QUALITY-46 F3/F4); #conflict-dialog joined the set
		// with Decision 0063 — a hidden one left in the removal set swallowed
		// the Escape meant for the modal behind it. Only dynamic overlays and
		// the lightbox are removed here.
		const modals = document.querySelectorAll(
			".modal-overlay:not(#confirm-dialog):not(#prompt-dialog):not(#typeconfirm-dialog):not(#conflict-dialog), .lightbox",
		);
		if (modals.length > 0) {
			e.preventDefault();
			const last = modals[modals.length - 1];
			// The lightbox closes through its own action: a bare remove left the
			// overlay behind, leaked the viewer state and dropped focus (the
			// focused close button was removed with the node). closeLightbox
			// removes the overlay, resets the state and returns focus to the
			// trigger (QUALITY-52 wave B).
			if (last.id === "image-lightbox" || last.classList.contains("lightbox")) {
				closeLightbox();
			} else {
				last.remove();
			}
		}
		const bulkBar = document.querySelector(".bulk-action-bar");
		if (bulkBar && bulkBar.classList.contains("active")) {
			e.preventDefault();
			clearBulkSelection();
		}
	}

	function handleBackShortcut(e) {
		if (
			document.activeElement.tagName === "INPUT" ||
			document.activeElement.tagName === "TEXTAREA" ||
			document.activeElement.tagName === "SELECT"
		)
			return;
		e.preventDefault();
		window.history.back();
	}

	// The shortcuts modal's active cleanup, so closeModal()'s generic removal
	// cannot drop the node without releasing the trap and handing focus back
	// (a detached dialog's trap would keep reclaiming Tab for gone nodes).
	let shortcutsCleanup = null;

	function buildShortcutsModalHtml() {
		const gridHtml = KEYBOARD_SHORTCUTS.map(
			(s) => `
            <div class="shortcut-item">
                <span>${escapeHtml(i18n.t(s.actionKey))}</span>
                <span class="shortcut-key">${s.keys.map((k) => `<span class="kbd">${escapeHtml(k)}</span>`).join(" ")}</span>
            </div>
        `,
		).join("");
		return `
            <div class="modal-overlay" id="shortcuts-modal">
                <div class="modal" style="max-width:500px;">
                    <div class="modal-header">
                        <h3>${escapeHtml(i18n.t("shortcuts.title"))}</h3>
                        <button class="modal-close" data-action="closeModal">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="shortcuts-grid">${gridHtml}</div>
                    </div>
                </div>
            </div>`;
	}

	window.openShortcutsModal = () => {
		if (document.getElementById("shortcuts-modal")) return;
		const triggerEl = document.activeElement;
		contentArea.insertAdjacentHTML("beforeend", buildShortcutsModalHtml());
		const modal = document.getElementById("shortcuts-modal");
		if (!modal) return;
		// Focus management (QUALITY-52 wave C — measured: focus stayed outside
		// the modal, Tab walked out of it, and closing dropped focus to the
		// document). The close button is the first stop, the shared trap cycles
		// Tab inside, and Escape closes through cleanup — node removed, trap
		// released, focus handed back to the opener when it is still on screen.
		modal.querySelector(".modal-close")?.focus();
		const cleanup = () => {
			setShortcutsCleanup(null);
			modal.remove();
			releaseTrap();
			if (triggerEl && document.contains(triggerEl)) triggerEl.focus();
		};
		const releaseTrap = trapDialogFocus(modal, cleanup);
		setShortcutsCleanup(cleanup);
	};

	document.addEventListener("keydown", (e) => {
		// Ctrl+S
		if ((e.ctrlKey || e.metaKey) && e.key === "s") {
			handleSaveShortcut(e);
		}
		// Escape
		else if (e.key === "Escape") {
			handleEscapeShortcut(e);
		}
		// Arrow keys — step through images while the lightbox is open
		else if (
			(e.key === "ArrowLeft" || e.key === "ArrowRight") &&
			document.getElementById("image-lightbox")
		) {
			e.preventDefault();
			navigateLightbox(e.key === "ArrowLeft" ? -1 : 1);
		}
		// Ctrl+Z / Cmd+Z (only when not in input)
		else if (
			(e.ctrlKey || e.metaKey) &&
			e.key === "z" &&
			document.activeElement.tagName !== "INPUT" &&
			document.activeElement.tagName !== "TEXTAREA"
		) {
			handleBackShortcut(e);
		}
		// ? for shortcuts (only when not in input)
		else if (
			e.key === "?" &&
			document.activeElement.tagName !== "INPUT" &&
			document.activeElement.tagName !== "TEXTAREA"
		) {
			e.preventDefault();
			window.openShortcutsModal();
		}
	});
	};
})();
