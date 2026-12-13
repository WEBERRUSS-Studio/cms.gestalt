/**
 * Decision 0063 § 2 — the save-conflict flow.
 *
 * The contract PR made the conflict visible to the machine (409 + conflict
 * fields + fresh claim); this is the decided surface: the dialog with its
 * three answers (Keep editing / Load their version / Overwrite their
 * changes), the field marking that survives the dialog closing and clears
 * when the field is edited, and the claim refresh that makes "overwrite"
 * mean "my version, with their state as the new base".
 *
 * The callers (entryActions.saveEntry, pageActions.savePage) collect the
 * store's result and hand the conflict here with a ctx of callbacks — the
 * component owns the dialog sequencing, not the save plumbing:
 *
 *   ctx.kind          "entry" | "page" (dialog body wording)
 *   ctx.conflict      the store's conflict payload {fields, current, version, field_versions}
 *   ctx.formEl        the form to mark (defaults to the standard editor form query)
 *   ctx.pause?        stop autosave before the dialog (page flow; entries have none)
 *   ctx.resume?       restart autosave (only after a successful save or a reload)
 *   ctx.refreshClaim  install the 409's fresh pair as the store's claim
 *   ctx.reload        reload the record (router.refresh — re-render from the server)
 *   ctx.retry         re-send the current form (overwrite path)
 *
 * Publish: window.SaveConflict (the panel-globals ratchet carries the row).
 */
(() => {
	/** Forms that already carry the clear-on-edit listener (once each). */
	const _clearWired = new WeakSet();

	/** The name root of an input: "blocks[0][heading]" → "blocks". */
	function nameRoot(name) {
		return String(name || "").split(/[\[.]/)[0];
	}

	/**
	 * Mark the conflicting fields: the visible warning marker (0063 § 2) that
	 * persists after the dialog closes and clears when the field is edited.
	 * The delegated input listener removes each mark on the field's first edit.
	 */
	function markFields(conflict, formEl) {
		const form =
			formEl || document.querySelector("#entry-form, .editor-fields, .entry-form");
		if (!form || !conflict || !Array.isArray(conflict.fields)) return;

		const wanted = new Set(conflict.fields);
		form.querySelectorAll("[name]").forEach((el) => {
			if (!wanted.has(nameRoot(el.getAttribute("name")))) return;
			const group = el.closest(".form-field") || el.closest(".structure-field") || el;
			group.classList.add("field-conflict");
		});

		if (!_clearWired.has(form)) {
			_clearWired.add(form);
			form.addEventListener("input", (e) => {
				const field = e.target?.closest?.(".form-field.field-conflict");
				if (field) field.classList.remove("field-conflict");
				const structure = e.target?.closest?.(".structure-field.field-conflict");
				if (structure) structure.classList.remove("field-conflict");
			});
		}
	}

	/**
	 * Run the decided conflict flow. Resolves with the answer that was carried
	 * out ("keep" | "load" | "overwrite") — callers use it for status text;
	 * the saving itself already happened through ctx.retry or ctx.reload.
	 */
	/**
	 * "Load their version": confirm the discard, then reload the record (a
	 * fresh render also recaptures the dirty snapshot). A cancelled confirm
	 * lands on "keep" — the local edits were never discarded.
	 */
	async function resolveLoad(conflict, ctx) {
		const ok = await window.showConfirm(i18n.t("conflict.load_confirm"));
		if (!ok) {
			markFields(conflict, ctx.formEl);
			return "keep";
		}
		await ctx.reload?.();
		// A reloaded record is the server's state: autosave may run again.
		ctx.resume?.();
		return "load";
	}

	async function handle(conflict, ctx) {
		if (!conflict) return "keep";

		// Autosave stops FIRST (0063 § 2), then the dialog opens.
		ctx.pause?.();

		const answer = await window.showSaveConflict({
			kind: ctx.kind,
			fields: conflict.fields,
		});

		if (answer === "load") return resolveLoad(conflict, ctx);

		if (answer === "overwrite") {
			// The 409's fresh pair becomes the claim, then the form is re-sent:
			// local values win over the server's, and a third party writing in
			// between makes the retry 409 again (the dialog reopens).
			ctx.refreshClaim?.(conflict);
			await ctx.retry?.();
			return "overwrite";
		}

		// "keep": stay on the local edits, mark what conflicted, leave the
		// autosave paused (a successful save or a reload resumes it).
		markFields(conflict, ctx.formEl);
		return "keep";
	}

	window.SaveConflict = { handle, markFields };
})();
