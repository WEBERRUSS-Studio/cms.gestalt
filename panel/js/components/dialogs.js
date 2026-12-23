/**
 * The dialogs module (GODFILE-17 PR A, issue #105).
 *
 * The confirmation-dialog region moved verbatim out of app.js (region
 * 9 013-9 258): trapDialogFocus + trapTab (the QUALITY-46 F2/F3 focus trap)
 * and showConfirm / showPrompt / showTypeConfirm — the window dialog
 * helpers. Free variables measured: exactly {i18n, document, window} — i18n
 * is the global window.i18n (i18n.js, loaded before this script); zero
 * app.js-internal deps, so the region moves as-is, its one-tab indent
 * already the IIFE shape.
 *
 * The export seam: the three show* assignments are the existing globals
 * (panel-globals.txt rows, site counts held). The trap crosses the file
 * boundary — app.js keeps two call sites (the lightbox open, the shortcuts
 * modal open), resolved through window at call time — so it carries the
 * module's one new global row (reason key: seam, pre-declared in issue
 * #105). trapTab has no external caller and stays module-private.
 */

(() => {
	// ── Confirmation Dialog ─────────────────────────────────────

	// Each opening invalidates enrichment belonging to the previous opening.
	let confirmGeneration = 0;

	/**
	 * Focus trap for a modal dialog (QUALITY-46 F2/F3): while `dialog` is
	 * open, Tab cycles inside its focusables and Escape calls `onEscape`.
	 * Returns the release the caller's cleanup() must run.
	 *
	 * Capture phase on document: Escape fires before any element-level
	 * handler, and stopPropagation keeps the cancel path single. The optional
	 * isActive predicate lets nested modal variants leave keyboard handling to
	 * the topmost trap; existing two-argument callers keep the default.
	 */
	function trapDialogFocus(dialog, onEscape, isActive = () => true) {
		const focusables = () =>
			Array.from(
				dialog.querySelectorAll(
					'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])',
				),
			).filter((el) => !el.disabled && el.getClientRects().length > 0);
		const onKeydown = (e) => {
			// Nested modal variants keep only the topmost trap active.
			if (!isActive()) return;
			if (e.key === "Escape") {
				e.preventDefault();
				e.stopPropagation();
				onEscape();
			} else if (e.key === "Tab") {
				trapTab(e, dialog, focusables());
			}
		};
		document.addEventListener("keydown", onKeydown, true);
		return () => document.removeEventListener("keydown", onKeydown, true);
	}

	/** One Tab stop inside the trap: wrap at the edges, reclaim escaped focus. */
	function trapTab(e, dialog, els) {
		if (els.length === 0) return;
		const first = els[0];
		const last = els[els.length - 1];
		const go = (to) => {
			e.preventDefault();
			to.focus();
		};
		if (!dialog.contains(document.activeElement)) go(first);
		else if (e.shiftKey && document.activeElement === first) go(last);
		else if (!e.shiftKey && document.activeElement === last) go(first);
	}

	/**
	 * Show a styled confirmation dialog (replaces native confirm()).
	 * Returns a Promise<boolean>.
	 *
	 * The default title goes through i18n: the static text in panel/index.php is
	 * only the pre-boot fallback, this assignment is what the user actually reads.
	 */
	window.showConfirm = (message, title = i18n.t("confirm-title"), enrichment = null) =>
		new Promise((resolve) => {
			const generation = ++confirmGeneration;
			const dialog = document.getElementById("confirm-dialog");
			const titleEl = document.getElementById("confirm-title");
			const msgEl = document.getElementById("confirm-message");
			const okBtn = document.getElementById("confirm-ok");
			const cancelBtn = document.getElementById("confirm-cancel");
			if (!dialog) {
				resolve(false);
				return;
			}

			const triggerEl = document.activeElement;

			titleEl.textContent = title;
			msgEl.textContent = message;
			dialog.classList.remove("is-hidden");
			cancelBtn.focus();

			// EDT-10 (issue #528): the enrichment slot — an optional function
			// whose suffix lands in the open dialog when it resolves. The
			// dialog does not wait for it (the audit measured the silent
			// fetches before the restore confirm). A failed fetch keeps the
			// standing sentence (EDT-06's rule); a late arrival after the
			// dialog closed or a newer opening superseded it is dropped. The
			// default (null) keeps every existing caller byte-identical.
			if (typeof enrichment === "function") {
				Promise.resolve()
					.then(enrichment)
					.then((suffix) => {
						if (
							generation === confirmGeneration &&
							suffix &&
							!dialog.classList.contains("is-hidden")
						) {
							msgEl.textContent = `${message} ${suffix}`;
						}
					})
					.catch(() => {
						// The standing sentence stays.
					});
			}

			const cleanup = () => {
				dialog.classList.add("is-hidden");
				releaseTrap();
				okBtn.removeEventListener("click", onOk);
				cancelBtn.removeEventListener("click", onCancel);
				triggerEl?.focus();
			};

			const onOk = () => {
				cleanup();
				resolve(true);
			};
			const onCancel = () => {
				cleanup();
				resolve(false);
			};

			okBtn.addEventListener("click", onOk);
			cancelBtn.addEventListener("click", onCancel);
			// QUALITY-46 F2/F3: Tab cycles inside the dialog, Escape cancels —
			// measured before: Tab walked out and Escape did nothing here.
			const releaseTrap = trapDialogFocus(dialog, onCancel);

			// Close on overlay click
			dialog.addEventListener(
				"click",
				(e) => {
					if (e.target === dialog) onCancel();
				},
				{ once: true },
			);
		});

	/**
	 * Show a styled text-input dialog (replaces native prompt()).
	 * Returns a Promise<string|null> — null when cancelled.
	 */
	window.showPrompt = (message, defaultValue = "", title = i18n.t("prompt.title")) =>
		new Promise((resolve) => {
			const dialog = document.getElementById("prompt-dialog");
			const titleEl = document.getElementById("prompt-title");
			const msgEl = document.getElementById("prompt-message");
			const inputEl = document.getElementById("prompt-input");
			const okBtn = document.getElementById("prompt-ok");
			const cancelBtn = document.getElementById("prompt-cancel");
			if (!dialog) {
				resolve(null);
				return;
			}

			const triggerEl = document.activeElement;

			titleEl.textContent = title;
			msgEl.textContent = message;
			inputEl.value = defaultValue;
			dialog.classList.remove("is-hidden");
			inputEl.focus();
			inputEl.select();

			const cleanup = () => {
				dialog.classList.add("is-hidden");
				releaseTrap();
				okBtn.removeEventListener("click", onOk);
				cancelBtn.removeEventListener("click", onCancel);
				inputEl.removeEventListener("keydown", onKeydown);
				triggerEl?.focus();
			};

			const onOk = () => {
				const value = inputEl.value;
				cleanup();
				resolve(value);
			};
			const onCancel = () => {
				cleanup();
				resolve(null);
			};
			// Escape is the trap's (capture phase, stopPropagation) — this
			// handler keeps only Enter; the old Escape branch never fires.
			const onKeydown = (e) => {
				if (e.key === "Enter") {
					e.preventDefault();
					onOk();
				}
			};

			okBtn.addEventListener("click", onOk);
			cancelBtn.addEventListener("click", onCancel);
			inputEl.addEventListener("keydown", onKeydown);
			const releaseTrap = trapDialogFocus(dialog, onCancel);

			// Close on overlay click
			dialog.addEventListener(
				"click",
				(e) => {
					if (e.target === dialog) onCancel();
				},
				{ once: true },
			);
		});

	/**
	 * Destructive "type the name to confirm" dialog. Used for deleting
	 * collections and blueprints: the delete button stays disabled until the
	 * user has typed the exact name, so an accidental click cannot delete.
	 * Returns a Promise<boolean> -- true only when the name matched.
	 */
	window.showTypeConfirm = (name, message, title = i18n.t("confirm.type_to_confirm_title")) =>
		new Promise((resolve) => {
			const dialog = document.getElementById("typeconfirm-dialog");
			if (!dialog) {
				resolve(false);
				return;
			}
			const titleEl = document.getElementById("typeconfirm-title");
			const msgEl = document.getElementById("typeconfirm-message");
			const hintEl = document.getElementById("typeconfirm-hint");
			const inputEl = document.getElementById("typeconfirm-input");
			const okBtn = document.getElementById("typeconfirm-ok");
			const cancelBtn = document.getElementById("typeconfirm-cancel");

			const triggerEl = document.activeElement;

			titleEl.textContent = title;
			msgEl.textContent = message;
			hintEl.textContent = i18n.t("confirm.type_to_confirm", { name });
			inputEl.value = "";
			okBtn.disabled = true;
			dialog.classList.remove("is-hidden");
			inputEl.focus();

			const cleanup = () => {
				dialog.classList.add("is-hidden");
				releaseTrap();
				okBtn.removeEventListener("click", onOk);
				cancelBtn.removeEventListener("click", onCancel);
				inputEl.removeEventListener("input", onInput);
				inputEl.removeEventListener("keydown", onKeydown);
				triggerEl?.focus();
			};

			const onOk = () => {
				if (inputEl.value !== name) return; // guard: button is disabled too
				cleanup();
				resolve(true);
			};
			const onCancel = () => {
				cleanup();
				resolve(false);
			};
			const onInput = () => {
				okBtn.disabled = inputEl.value !== name;
			};
			// Escape is the trap's (capture phase, stopPropagation) — this
			// handler keeps only Enter; the old Escape branch never fires.
			const onKeydown = (e) => {
				if (e.key === "Enter") {
					e.preventDefault();
					onOk(); // no-op while the name has not been typed
				}
			};

			okBtn.addEventListener("click", onOk);
			cancelBtn.addEventListener("click", onCancel);
			inputEl.addEventListener("input", onInput);
			inputEl.addEventListener("keydown", onKeydown);
			const releaseTrap = trapDialogFocus(dialog, onCancel);

			dialog.addEventListener(
				"click",
				(e) => {
					if (e.target === dialog) onCancel();
				},
				{ once: true },
			);
		});
	/**
	 * Decision 0063 § 2 — the save-conflict dialog: the three decided answers,
	 * keyboard-only (Tab cycles, Escape is "Keep editing" — the trap's).
	 *
	 * Resolves with "keep" | "load" | "overwrite". The default focus is
	 * "Keep editing": losing local work must never be the accidental answer.
	 * The body names the record kind and the conflicting fields (i18n keys
	 * conflict.* — both catalogs carry them).
	 */
	window.showSaveConflict = (options = {}) =>
		new Promise((resolve) => {
			const dialog = document.getElementById("conflict-dialog");
			const msgEl = document.getElementById("conflict-message");
			const keepBtn = document.getElementById("conflict-keep");
			const loadBtn = document.getElementById("conflict-load");
			const overwriteBtn = document.getElementById("conflict-overwrite");
			if (!dialog) {
				resolve("keep");
				return;
			}

			const triggerEl = document.activeElement;

			const kind = options.kind === "page" ? "page" : "entry";
			const fields = Array.isArray(options.fields) ? options.fields : [];
			msgEl.textContent = i18n.t("conflict.body", {
				type:
					kind === "page"
						? i18n.t("conflict.type_page")
						: i18n.t("conflict.type_entry"),
				fields: fields.join(", ") || "—",
			});
			dialog.classList.remove("is-hidden");
			keepBtn.focus();

			const cleanup = () => {
				dialog.classList.add("is-hidden");
				releaseTrap();
				keepBtn.removeEventListener("click", onKeep);
				loadBtn.removeEventListener("click", onLoad);
				overwriteBtn.removeEventListener("click", onOverwrite);
				triggerEl?.focus();
			};

			const onKeep = () => {
				cleanup();
				resolve("keep");
			};
			const onLoad = () => {
				cleanup();
				resolve("load");
			};
			const onOverwrite = () => {
				cleanup();
				resolve("overwrite");
			};

			keepBtn.addEventListener("click", onKeep);
			loadBtn.addEventListener("click", onLoad);
			overwriteBtn.addEventListener("click", onOverwrite);
			const releaseTrap = trapDialogFocus(dialog, onKeep);

			// Overlay click is NOT an answer here: the three buttons are the
			// decided surface, a stray click must not pick one.
		});

	// The export seam (issue #105): the trap crosses the file boundary.
	window.trapDialogFocus = trapDialogFocus;
})();
