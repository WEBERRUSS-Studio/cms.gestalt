/**
 * GODFILE-22 stage 3 — Entry Actions + Client-Side Validation (issue #173).
 *
 * The region moved verbatim out of app.js (549 lines @ 3 765): the form
 * validation pass, the field-error display, saveEntry, deleteEntry and
 * duplicateEntry. The two registry registrations ride with the region —
 * components load after app.js, so registerAction resolves at module load
 * time (the collectionActions.js load contract).
 *
 * Publications: saveEntry (the region's own — the assignment IS the
 * declaration; routes/collections.js reads it bare at call time). Three
 * new ones: validateForm, showFieldError, clearAllFieldErrors — the app.js
 * globals code reads them bare at call time.
 *
 * The six references the region reads (_blockEditors, _collectFromDom,
 * blocksToMarkdown, assembleFormDataPayload, markClean, setSaveInProgress)
 * are assigned through initEntryActions — the host-seam idiom (cuts 1 + 6):
 * app.js calls it in initRoutes() after the block-editor aliases are
 * assigned, with the same objects it assigns to its own aliases. The
 * declarations sit in the IIFE preamble; the region body stays verbatim.
 * Free variables, all window globals resolved at call time: CSS (browser),
 * i18n, showConfirm, showPrompt, showToast, showLoading, hideLoading,
 * router, store, registerAction.
 */
(() => {
	// The six references — assigned through initEntryActions (below). The
	// region body reads them bare, as it always did.
	let _blockEditors;
	let _collectFromDom;
	let blocksToMarkdown;
	let assembleFormDataPayload;
	let markClean;
	let setSaveInProgress;

	// ── Entry Actions ────────────────────────────────────────

	// ── Client-Side Validation ─────────────────────────────────

	/**
	 * Validate form fields based on schema before submission.
	 * @param {HTMLFormElement} form - The form element to validate
	 * @param {Object} formSchema - The schema defining field types and validation rules
	 * @returns {Object} - Object with field names as keys and error messages as values
	 */
	function validateForm(form, formSchema) {
		const errors = {};

		if (!form || !formSchema) return errors;

		// Iterate through schema fields
		for (const [fieldName, fieldSchema] of Object.entries(formSchema)) {
			// Skip section fields (they're not actual input fields)
			if (fieldSchema.type === "section") continue;

			const field = form.querySelector(
				`[name="${CSS.escape(fieldName)}"], [name="${CSS.escape(fieldName)}[]"]`,
			);
			if (!field) continue;

			const value = getFieldValue(field, fieldSchema);
			const fieldLabel = fieldSchema.label || fieldName;

			// Check required fields
			if (fieldSchema.required) {
				if (isFieldEmpty(value, fieldSchema.type)) {
					errors[fieldName] = i18n.t("validation.required", { field: fieldLabel });
					continue; // Don't run other validations on empty required fields
				}
			}

			// Skip further validation if field is empty and not required
			if (isFieldEmpty(value, fieldSchema.type)) continue;

			// Type-specific validation
			switch (fieldSchema.type) {
				case "email":
					if (!isValidEmail(value)) {
						errors[fieldName] = i18n.t("validation.email", { field: fieldLabel });
					}
					break;

				case "url":
					if (!isValidUrl(value)) {
						errors[fieldName] = i18n.t("validation.url", { field: fieldLabel });
					}
					break;

				case "number": {
					const numValue = parseFloat(value);
					if (isNaN(numValue)) {
						errors[fieldName] = i18n.t("validation.number", { field: fieldLabel });
					} else {
						if (
							fieldSchema.min !== null &&
							fieldSchema.min !== undefined &&
							numValue < fieldSchema.min
						) {
							errors[fieldName] = i18n.t("validation.min", { field: fieldLabel, min: fieldSchema.min });
						}
						if (
							fieldSchema.max !== null &&
							fieldSchema.max !== undefined &&
							numValue > fieldSchema.max
						) {
							errors[fieldName] = i18n.t("validation.max", { field: fieldLabel, max: fieldSchema.max });
						}
					}
					break;
				}

				case "select":
					if (fieldSchema.required && !value) {
						errors[fieldName] = i18n.t("validation.select", { field: fieldLabel });
					}
					break;

				case "multiselect":
					if (
						fieldSchema.required &&
						(!Array.isArray(value) || value.length === 0)
					) {
						errors[fieldName] =
							i18n.t("validation.multiselect", { field: fieldLabel });
					}
					break;

				case "date":
					if (!isValidDate(value)) {
						errors[fieldName] = i18n.t("validation.date", { field: fieldLabel });
					}
					break;

				case "time":
					if (!isValidTime(value)) {
						errors[fieldName] = i18n.t("validation.time", { field: fieldLabel });
					}
					break;

				case "blocks":
					// Blocks fields store JSON in a hidden input — check if required blocks are empty
					if (fieldSchema.required) {
						let blocksValue;
						// Try to find the hidden blocks JSON input
						const hiddenInput = form.querySelector(
							`#entry-blocks-json-${CSS.escape(fieldName)}`,
						);
						if (hiddenInput) {
							try {
								blocksValue = JSON.parse(hiddenInput.value);
							} catch {
								blocksValue = [];
							}
						} else {
							blocksValue = value;
						}
						if (
							(Array.isArray(blocksValue) && blocksValue.length === 0) ||
							blocksValue === "" ||
							blocksValue === null ||
							blocksValue === undefined
						) {
							errors[fieldName] = i18n.t("validation.required", { field: fieldLabel });
						}
					}
					break;

				case "tags":
					if (
						fieldSchema.required &&
						(isFieldEmpty(value, "tags") ||
							(Array.isArray(value) && value.length === 0))
					) {
						errors[fieldName] = i18n.t("validation.required", { field: fieldLabel });
					}
					break;

				case "image":
					if (fieldSchema.required && isFieldEmpty(value, "image")) {
						errors[fieldName] = i18n.t("validation.required", { field: fieldLabel });
					}
					break;

				case "file":
					if (fieldSchema.required && isFieldEmpty(value, "file")) {
						errors[fieldName] = i18n.t("validation.required", { field: fieldLabel });
					}
					break;

				case "markdown":
					if (fieldSchema.required && isFieldEmpty(value, "markdown")) {
						errors[fieldName] = i18n.t("validation.required", { field: fieldLabel });
					}
					break;
			}
		}

		return errors;
	}

	/**
	 * Get the value of a field based on its type and schema.
	 * @param {HTMLElement} field - The field element
	 * @param {Object} fieldSchema - The field schema
	 * @returns {*} - The field value
	 */
	function getFieldValue(field, fieldSchema) {
		if (fieldSchema.type === "multiselect") {
			return Array.from(field.selectedOptions || []).map((opt) => opt.value);
		}
		if (fieldSchema.type === "checkbox") {
			return field.checked;
		}
		if (fieldSchema.type === "tags") {
			return field.value;
		}
		return field.value;
	}

	/**
	 * Check if a field value is empty based on its type.
	 * @param {*} value - The field value
	 * @param {string} fieldType - The field type
	 * @returns {boolean} - True if the field is empty
	 */
	function isFieldEmpty(value, fieldType) {
		if (fieldType === "checkbox") {
			return !value; // For checkboxes, empty means unchecked
		}
		if (fieldType === "multiselect") {
			return !Array.isArray(value) || value.length === 0;
		}
		if (typeof value === "string") {
			return value.trim() === "";
		}
		return value === null || value === undefined || value === "";
	}

	/**
	 * Validate email format.
	 * @param {string} email - The email to validate
	 * @returns {boolean} - True if valid
	 */
	function isValidEmail(email) {
		const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
		return emailRegex.test(email);
	}

	/**
	 * Validate URL format.
	 * @param {string} url - The URL to validate
	 * @returns {boolean} - True if valid
	 */
	function isValidUrl(url) {
		try {
			new URL(url);
			return true;
		} catch {
			return false;
		}
	}

	/**
	 * Validate date format (YYYY-MM-DD).
	 * @param {string} date - The date to validate
	 * @returns {boolean} - True if valid
	 */
	function isValidDate(date) {
		const dateRegex = /^\d{4}-\d{2}-\d{2}$/;
		if (!dateRegex.test(date)) return false;
		const d = new Date(date);
		return (
			d instanceof Date && !isNaN(d) && d.toISOString().slice(0, 10) === date
		);
	}

	/**
	 * Validate time format (HH:MM or HH:MM:SS).
	 * @param {string} time - The time to validate
	 * @returns {boolean} - True if valid
	 */
	function isValidTime(time) {
		const timeRegex = /^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/;
		return timeRegex.test(time);
	}

	/**
	 * Display a field-level error message.
	 * @param {string} fieldName - The name of the field
	 * @param {string} errorMessage - The error message to display
	 */
	function showFieldError(fieldName, errorMessage) {
		const field = document.querySelector(
			`[name="${CSS.escape(fieldName)}"], [name="${CSS.escape(fieldName)}[]"]`,
		);
		if (!field) return;

		const fieldId = field.id;
		const formField = field.closest(".form-field");
		if (!formField) return;

		// Add error class to form-field container
		formField.classList.add("field-error");

		// Set aria-invalid on the input
		field.setAttribute("aria-invalid", "true");

		// Create or update error message element
		let errorEl = formField.querySelector(".field-error-message");
		if (!errorEl) {
			errorEl = document.createElement("div");
			errorEl.className = "field-error-message";
			errorEl.setAttribute("role", "alert");
			errorEl.setAttribute("aria-live", "polite");
			field.parentNode.appendChild(errorEl);
		}
		errorEl.textContent = errorMessage;
		errorEl.id = `${fieldId}-error`;

		// Update aria-describedby to include error message
		const describedBy = field.getAttribute("aria-describedby");
		if (describedBy) {
			if (!describedBy.includes(errorEl.id)) {
				field.setAttribute("aria-describedby", `${describedBy} ${errorEl.id}`);
			}
		} else {
			field.setAttribute("aria-describedby", errorEl.id);
		}
	}

	/**
	 * Clear a field-level error message.
	 * @param {string} fieldName - The name of the field
	 */
	function clearFieldError(fieldName) {
		const field = document.querySelector(
			`[name="${CSS.escape(fieldName)}"], [name="${CSS.escape(fieldName)}[]"]`,
		);
		if (!field) return;

		const formField = field.closest(".form-field");
		if (!formField) return;

		// Remove error class
		formField.classList.remove("field-error");

		// Remove aria-invalid
		field.removeAttribute("aria-invalid");

		// Remove error message element
		const errorEl = formField.querySelector(".field-error-message");
		if (errorEl) {
			errorEl.remove();
		}

		// Remove error ID from aria-describedby
		const describedBy = field.getAttribute("aria-describedby");
		if (describedBy) {
			const errorId = `${field.id}-error`;
			const ids = describedBy.split(" ").filter((id) => id !== errorId);
			if (ids.length > 0) {
				field.setAttribute("aria-describedby", ids.join(" "));
			} else {
				field.removeAttribute("aria-describedby");
			}
		}
	}

	/**
	 * Clear all field errors in a form.
	 * @param {HTMLFormElement} form - The form element
	 */
	function clearAllFieldErrors(form) {
		if (!form) return;
		const errorFields = form.querySelectorAll(".form-field.field-error");
		errorFields.forEach((formField) => {
			const field = formField.querySelector("input, textarea, select");
			if (field) {
				clearFieldError(field.name);
			}
		});
		// E34: structure errors are marked on the group container (there is no control
		// named after the field), so they need clearing on the same place.
		form.querySelectorAll(".structure-field.field-error").forEach((group) => {
			group.classList.remove("field-error");
			group.removeAttribute("aria-invalid");
			group.querySelectorAll(":scope > .field-error-message").forEach((el) => el.remove());
		});
	}

	/**
	 * Restore only the focus that the save button itself lost. If the user
	 * moved to another control while the request ran, or navigated away, the
	 * current focus and route win.
	 */
	function restoreEntrySaveFocus(form, saveButton, shouldRestore, succeeded) {
		if (!shouldRestore || !succeeded || !form.isConnected) return;
		const currentButton = document.getElementById("save-entry-btn");
		if (!currentButton) return;
		if (
			document.activeElement === document.body ||
			document.activeElement === saveButton
		) {
			currentButton.focus();
		}
	}

	window.saveEntry = async (collectionName, entryId) => {
		// Debounce: prevent double-submission. Reads the store, not the underscore
		// global this slice removed: the bare read used to work only because the
		// assignment created an implicit global, and the E2E console-error probe
		// caught the ReferenceError before it could ship.
		if (store.get("saveInProgress")) return;

		// Collect all expanded entry block data before reading FormData
		Object.entries(_blockEditors).forEach(([key, state]) => {
			if (key !== "__page__") _collectFromDom(state);
		});

		const form = document.getElementById("entry-form");
		if (!form) return;

		// Get the form schema from the store for validation
		const formSchema = store.get("collectionFormSchema");

		// Clear previous field errors
		clearAllFieldErrors(form);

		// Run client-side validation if schema is available
		if (formSchema != null && typeof formSchema === "object") {
			const validationErrors = validateForm(form, formSchema);

			// If there are validation errors, display them and stop
			if (Object.keys(validationErrors).length > 0) {
				// Display each field error
				for (const [fieldName, errorMessage] of Object.entries(validationErrors)) {
					showFieldError(fieldName, errorMessage);
				}

				// Show a summary toast
				const errorCount = Object.keys(validationErrors).length;
				showToast(
					i18n.t("page.validation_error").replace("{count}", errorCount),
					"error",
					5000,
				);

				// Focus the first field with an error
				const firstErrorField = form.querySelector(
					".form-field.field-error input, .form-field.field-error textarea, .form-field.field-error select",
				);
				if (firstErrorField) {
					firstErrorField.focus();
				}

				return; // Stop here, don't submit to API
			}
		}

		const formData = new FormData(form);
		// Same assembly as the page editor: structure inputs nest into real
		// arrays, duplicate keys and name[] keys keep their FormData handling.
		const data = assembleFormDataPayload(formData);

		// For blocks fields: also auto-generate content markdown
		for (const [key, state] of Object.entries(_blockEditors)) {
			if (key === "__page__") continue;
			data[key] = JSON.stringify(state.blocks);
			if (key === "blocks" && state.blocks.length > 0) {
				const generated = blocksToMarkdown(state.blocks);
				// The blocks editor and a markdown `content` field describe the
				// same body, and the site renders blocks when they exist. That
				// makes blocks the source — but regenerating `content` used to
				// discard whatever the Markdown field held, with no notice. In
				// the shipped news collection every entry carries 800+ characters
				// of Markdown while its blocks editor is empty, so adding one
				// block and pressing Save deleted an article. Blocks still win,
				// just never silently: the editor confirms when the two differ.
				const markdownField = form.querySelector('[name="content"]');
				const existing = String(markdownField?.value ?? "").trim();
				if (existing !== "" && existing !== generated.trim()) {
					const ok = await showConfirm(
						i18n.t("confirm.blocks_overwrite_content"),
					);
					if (!ok) return;
				}
				data.content = generated;
			}
		}

		// Decision 0063 § 2: a conflict is captured here and resolved AFTER
		// the save-in-progress window closes — the overwrite retry re-enters
		// saveEntry, and its debounce guard reads exactly this flag.
		let conflictResult = null;
		const saveButton = document.getElementById("save-entry-btn");
		const shouldRestoreFocus = Boolean(
			entryId && saveButton && document.activeElement === saveButton,
		);
		let updateSucceeded = false;

		setSaveInProgress(true);
		showLoading();
		try {
			let result;
			if (entryId) {
				result = await store.updateEntry(collectionName, entryId, data);
			} else {
				result = await store.createEntry(collectionName, data);
			}

			if (result?.success) {
				updateSucceeded = Boolean(entryId);
				markClean();
				const currentLocale = store.get("currentLocale") || "en";
				const defaultLocale = store.get("defaultLocale") || "en";
				const availableLocales = store.get("availableLocales") || [];
				if (entryId && currentLocale !== defaultLocale) {
					// Translation save — show locale-specific toast
					const localeObj = availableLocales.find((l) => l.code === currentLocale);
					const localeName = localeObj?.name || currentLocale;
					// PANELUI-14 (issue #514): the toasts come from the catalog.
					showToast(i18n.t("toast.translation_saved", { locale: localeName }), "success");
				} else {
					showToast(
						entryId
							? i18n.t("toast.entry_updated")
							: i18n.t("toast.entry_created"),
						"success",
					);
				}
				// Stay in the editor after saving. Only a freshly created entry
				// navigates — to its own editor URL, so subsequent saves are updates.
				if (!entryId) {
					// PANELUI-11 (issue #510): the create wire double-wraps
					// (jsonApiSuccess wraps its argument again), so the entry sits at
					// result.data.data — reading one level up yielded undefined and
					// the creator landed on the list. No wire change (QUALITY-41).
					const envelope = result.data || {};
					const created = envelope.data || envelope;
					const newId = created.base_id || created.id;
					router.navigate(
						newId
							? `/collections/${collectionName}/entries/${newId}`
							: "/collections/" + collectionName,
					);
				}
			} else if (result?.conflict) {
				conflictResult = result.conflict;
			} else {
				// Display validation errors
				const message = result?.message || "Operation failed.";
				if (result?.errors) {
					const errorDetails = Object.entries(result.errors)
						.map(
							([field, msgs]) =>
								`${field}: ${Array.isArray(msgs) ? msgs.join("; ") : msgs}`,
						)
						.join("\n");
					showToast(message + "\n" + errorDetails, "error", 8000);
				} else {
					showToast(message, "error");
				}
			}
		} finally {
			setSaveInProgress(false);
			hideLoading();
			restoreEntrySaveFocus(
				form,
				saveButton,
				shouldRestoreFocus,
				updateSucceeded,
			);
		}

		if (conflictResult) {
			await resolveEntryConflict(conflictResult, collectionName, entryId, form);
		}
	};

	/**
	 * Decision 0063 § 2 — the entry side of the decided conflict flow. Entries
	 * carry no autosave timer, so there is nothing to pause; "load their
	 * version" drops the PB-1 cache and reloads through the router (the cache
	 * would serve the state this session last saw), "overwrite" refreshes the
	 * claim from the 409's fresh pair and re-sends the form.
	 */
	const resolveEntryConflict = async (conflict, collectionName, entryId, form) => {
		await window.SaveConflict.handle(conflict, {
			kind: "entry",
			formEl: form,
			refreshClaim: (fresh) => {
				const current = store.get("currentEntry");
				if (current) {
					store.update({
						currentEntry: {
							...current,
							version: fresh.version,
							field_versions: fresh.field_versions,
						},
					});
				}
			},
			reload: () => {
				store.invalidateEntryCache(collectionName, entryId);
				return router.refresh();
			},
			retry: () => window.saveEntry(collectionName, entryId),
		});
	};

	// PANELUI-14 (issue #514): the confirm named a reversibility the API does
	// not perform — soft-delete collections' entries move to the trash. The
	// client cannot know softDeletes before the action (not in the
	// collections list wire), so the confirm names the trash and both
	// outcomes; the outcome message names what the API actually did — the
	// trashed flag the client used to ignore.
	const confirmEntryDelete = (entryId) =>
		showConfirm(i18n.t("confirm.delete_entry", { id: entryId }));

	const entryDeleteOutcome = (result, entryId) =>
		result.trashed
			? i18n.t("toast.entry_trashed", { id: entryId })
			: i18n.t("toast.entry_deleted", { id: entryId });

	const deleteEntry = async (collectionName, entryId) => {
		if (!(await confirmEntryDelete(entryId))) return;

		showLoading();
		try {
			const result = await store.deleteEntry(collectionName, entryId);
			if (result?.success) {
				showToast(entryDeleteOutcome(result, entryId), "success");
				const targetHash = "/collections/" + collectionName;
				if (window.location.pathname === targetHash) {
					// Already on the list — navigate won't fire hashchange, force refresh
					await router.refresh();
				} else {
					router.navigate(targetHash);
				}
			} else {
				showToast(result?.message || i18n.t("toast.failed_delete_entry"), "error");
			}
		} finally {
			hideLoading();
		}
	};
	registerAction("deleteEntry", deleteEntry);

	const duplicateEntry = async (collectionName, entryId) => {
		const newTitle = await showPrompt(
			`Enter a title for the duplicate of "${entryId}":`,
			`${entryId}-copy`,
			"Duplicate entry",
		);
		if (!newTitle || newTitle.trim() === "") return;

		showLoading();
		try {
			const result = await store.duplicateEntry(
				collectionName,
				entryId,
				newTitle.trim(),
			);
			if (result?.success) {
				showToast(
					`Entry duplicated as "${result.data?.title || newTitle}".`,
					"success",
				);
				router.navigate("/collections/" + collectionName);
			} else {
				showToast(result?.message || "Failed to duplicate entry.", "error");
			}
		} finally {
			hideLoading();
		}
	};
	registerAction("duplicateEntry", duplicateEntry);
	// The init — app.js calls it in initRoutes() after the block-editor
	// aliases are assigned (the cut-6 initRevisionHistory precedent).
	window.initEntryActions = (deps) => {
		_blockEditors = deps.blockEditorApi.state;
		_collectFromDom = deps.blockEditorApi.collectFromDom;
		blocksToMarkdown = deps.blockEditorApi.blocksToMarkdown;
		assembleFormDataPayload = deps.assembleFormDataPayload;
		markClean = deps.markClean;
		setSaveInProgress = deps.setSaveInProgress;
	};

	// The three new publications — the app.js globals code reads them bare
	// at call time (the globals save path + the plain-control display).
	window.validateForm = validateForm;
	window.showFieldError = showFieldError;
	window.clearAllFieldErrors = clearAllFieldErrors;
})();
