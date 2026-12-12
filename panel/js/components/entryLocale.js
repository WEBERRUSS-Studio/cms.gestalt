/**
 * Entry locale — locale tabs and the locale workflow, owner of the previous-locale state and the two dirty-state guards (GODFILE-14).
 * *
 * GODFILE-14 (issue #101): entryEditor.js split by its form sections — the
 * component's clusters became named modules under panel/js/components/, each
 * an IIFE exposing its functions on a window namespace (the formSections.js
 * shape). panel/index.php's components glob loads every file in the directory
 * as a classic <script>; cross-module names resolve through the namespaces at
 * call time, so load order between the modules does not matter. The façade
 * (entryEditor.js) keeps the load contract, the DOMContentLoaded bootstrap and
 * window.TranslationUX as a getter façade — the 17-key surface verbatim.
 * Bodies verbatim: every function moved as it stood; the only mechanical
 * exception is a cross-module call name resolving through its namespace.
 * State stays in store.js (QUALITY-18); the module owns only what it always
 * owned. Actions keep their exact names and timing class: each module
 * registers its own via window.registerAction (app.js loads before the
 * components glob).
 */

(() => {
let _previousLocaleCode = null;

	/**
	 * Render locale tabs for entry editor.
	 * Shows available locales with translation status indicators.
	 */
	function renderEntryLocaleTabs(entryData, collectionName, entryId) {
		const locales = store.get("availableLocales") || [];
		if (locales.length <= 1) return "";

		const translations = (entryData && entryData.translations) || {};
		const currentLocale =
			store.get("currentLocale") || (entryData && entryData.locale) || "en";
		const formSchema = store.get("collectionFormSchema") || {};
		const currentProgress = window.EntryFields.calculateTranslationProgress(entryData, formSchema);

		let tabsHtml = '<div class="locale-tabs">';
		tabsHtml += `<span class="locale-tabs-label">${escapeHtml(i18n.t("locale.tabs_label"))}</span>`;
		tabsHtml += '<div class="locale-tabs-list">';

		locales.forEach((locale) => {
			const trans = translations[locale.code] || {};
			const exists = trans.exists === true;
			const isActive = locale.code === currentLocale;
			const isOutdated = trans.is_outdated === true;

			// Four-state status: outdated, translated (100%), in-progress (partial), missing
			let statusClass,
				indicator,
				statusText,
				tabProgress = "";
			if (isOutdated && !isActive) {
				statusClass = "outdated";
				indicator = "⚠";
				statusText = i18n.t("locale.outdated_source_changed");
				// Visible label — don't make the user hover to learn a translation is stale.
				tabProgress = `<span class="locale-tab-progress">${escapeHtml(i18n.t("locale.status_outdated"))}</span>`;
			} else if (exists) {
				// T4-1: Show progress on all locale tabs using completion_percent from API
				const pct = isActive
					? currentProgress.percent
					: (trans.completion_percent ?? 0);
				const pctText = i18n.t("translation.percent_complete", { pct });
				if (isActive || pct === 100) {
					statusClass = "translated";
					indicator = "●";
					statusText = isActive ? i18n.t("locale.status_translated") : pctText;
					tabProgress = `<span class="locale-tab-progress" title="${escapeHtml(pctText)}">(${pct}%)</span>`;
				} else if (pct > 0) {
					statusClass = "in-progress";
					indicator = "◆";
					statusText = pctText;
					tabProgress = `<span class="locale-tab-progress" title="${escapeHtml(pctText)}">(${pct}%)</span>`;
				} else {
					statusClass = "translated";
					indicator = "●";
					statusText = i18n.t("locale.status_translated");
				}
			} else {
				statusClass = "missing";
				indicator = "○";
				statusText = i18n.t("locale.status_missing");
				// Visible label — the hollow dot alone reads as decorative, not a state.
				tabProgress = `<span class="locale-tab-progress">${escapeHtml(i18n.t("locale.status_missing"))}</span>`;
			}

			// Choose handler based on translation status
			const localeAction = exists ? "txSwitchEntryLocale" : "txSwitchEntryLocaleWithCreate";
			const localeParams = `{"collectionName":"${escapeHtml(collectionName)}","entryId":"${escapeHtml(entryId)}","targetLocale":"${locale.code}"}`;

			tabsHtml += `<button class="locale-tab ${statusClass} ${isActive ? "active" : ""}"
                data-action="${localeAction}" data-params='${localeParams}'
                title="${escapeHtml(locale.name)} (${locale.code}) - ${statusText}">
                <span class="locale-tab-indicator">${indicator}</span>
                <span class="locale-tab-name">${escapeHtml(locale.name)}</span>
                ${tabProgress}
            </button>`;
		});

		tabsHtml += "</div></div>";

		// Back to previous locale link (T0-5)
		if (_previousLocaleCode && _previousLocaleCode !== currentLocale) {
			const locales = store.get("availableLocales") || [];
			const prevLocaleObj = locales.find((l) => l.code === _previousLocaleCode);
			const prevName = prevLocaleObj?.name || _previousLocaleCode;
			tabsHtml += `<div class="locale-back-link">
				<button type="button" data-action="txBackToPreviousLocale" data-params='{"collectionName":"${escapeHtml(collectionName)}","entryId":"${escapeHtml(entryId)}"}'>← ${escapeHtml(i18n.t("locale.back_to_previous", { name: prevName }))}</button>
			</div>`;
		}

		// Add progress bar for current locale
		if (
			currentLocale &&
			currentProgress.percent > 0 &&
			currentProgress.percent < 100
		) {
			tabsHtml += `<div class="translation-progress-bar">
                <div class="translation-progress-label">${escapeHtml(i18n.t("translation.progress_fields", { filled: currentProgress.filled, total: currentProgress.total, percent: currentProgress.percent }))}</div>
                <div class="translation-progress-track">
                    <div class="translation-progress-fill${window.EntryFields.getProgressLevelClass(currentProgress.percent) ? " " + window.EntryFields.getProgressLevelClass(currentProgress.percent) : ""}" style="width:${currentProgress.percent}%"></div>
                </div>
            </div>`;
		} else if (currentLocale && currentProgress.percent === 100) {
			tabsHtml += `<div class="translation-progress-bar translation-progress-complete">
                <div class="translation-progress-label">${escapeHtml(i18n.t("translation.complete_fields", { filled: currentProgress.filled, total: currentProgress.total }))}</div>
            </div>`;
		}

		return tabsHtml;
	}

	/**
	 * Switch entry locale - reloads the entry in the selected locale.
	 */
	async function switchEntryLocale(_collectionName, _entryId, targetLocale) {
		if (store.get("editorDirty") && !store.get("saveInProgress")) {
			if (!(await showConfirm(i18n.t("confirm.unsaved_changes_locale")))) {
				return;
			}
		}

		// Store previous locale for back-navigation (T0-5)
		_previousLocaleCode = store.get("currentLocale") || "en";

		showLoading();
		let timedOut = false;
		const timeout = setTimeout(() => {
			timedOut = true;
			hideLoading();
			showToast(i18n.t("loading.long_wait"), "warning", 5000);
		}, 5000);

		try {
			const ok = await store.setLocale(targetLocale);
			if (ok === false) {
				showToast(
					i18n
						.t("toast.locale_switch_failed")
						.replace("{locale}", targetLocale),
					"warning",
					4000,
				);
			}
		} catch (err) {
			// ER-1: Reset UI state on error
			_previousLocaleCode = null;
			showToast(
				`Failed to switch locale: ${err.message}. Check your connection and try again.`,
				"error",
				5000,
			);
		} finally {
			clearTimeout(timeout);
			if (!timedOut) hideLoading();
		}
	}

	/**
	 * Navigate back to the previous locale (T0-5).
	 */
	async function backToPreviousLocale(collectionName, entryId) {
		if (!_previousLocaleCode) return;
		const target = _previousLocaleCode;
		_previousLocaleCode = null;
		// Re-use switch logic
		await switchEntryLocale(collectionName, entryId, target);
	}

	/**
	 * Switch entry locale with create - creates a translation if missing, then switches.
	 */
	async function switchEntryLocaleWithCreate(
		collectionName,
		entryId,
		targetLocale,
	) {
		if (store.get("editorDirty") && !store.get("saveInProgress")) {
			if (!(await showConfirm(i18n.t("confirm.unsaved_changes_locale")))) {
				return;
			}
		}

		// Creating a translation isn't obvious from a bare locale-tab click, so
		// confirm first — it copies every field as a starting point and switches
		// straight into editing it, which is easy to trigger by accident otherwise.
		const localeName =
			(store.get("availableLocales") || []).find((l) => l.code === targetLocale)
				?.name || targetLocale;
		if (
			!(await showConfirm(
				i18n.t("translation.confirm_create", { name: localeName }),
				i18n.t("translation.create"),
			))
		) {
			return;
		}

		// Store previous locale for back-navigation (T0-5)
		_previousLocaleCode = store.get("currentLocale") || "en";

		showLoading();
		let timedOut = false;
		const timeout = setTimeout(() => {
			timedOut = true;
			hideLoading();
			showToast(i18n.t("loading.long_wait"), "warning", 5000);
		}, 5000);

		try {
			const result = await store.translateEntry(
				collectionName,
				entryId,
				targetLocale,
			);
			if (result?.success) {
				showToast(
					i18n.t("toast.translation_created").replace("{locale}", targetLocale),
					"success",
					2000,
				);
				await store.setLocale(targetLocale);
			} else if (result?.message?.includes?.("already exists")) {
				showToast(i18n.t("toast.translation_exists_opening"), "info");
				await store.setLocale(targetLocale);
			} else {
				// ER-1: Actionable error message for failed translation
				_previousLocaleCode = null;
				const errorMsg =
					result?.message || i18n.t("translation.create_failed");
				showToast(errorMsg, "error", 5000);
			}
		} catch (err) {
			// ER-1: Reset UI state on error
			_previousLocaleCode = null;
			showToast(
				`Failed to create translation: ${err.message}. Check your connection and try again.`,
				"error",
				5000,
			);
		} finally {
			clearTimeout(timeout);
			if (!timedOut) hideLoading();
		}
	}

	/**
	 * Delete the translation currently open in the editor (non-default locale
	 * file only — the default language content is never touched) and switch
	 * back to the default locale.
	 */
	async function deleteTranslation(collectionName, entryId) {
		const currentLocale = store.get("currentLocale");
		const defaultLocale = store.get("defaultLocale") || "en";
		if (!currentLocale || currentLocale === defaultLocale) return;

		const localeObj = (store.get("availableLocales") || []).find(
			(l) => l.code === currentLocale,
		);
		if (
			!(await showConfirm(
				i18n.t("translation.confirm_delete", {
					name: localeObj?.name || currentLocale,
					code: currentLocale,
				}),
				i18n.t("translation.delete"),
			))
		) {
			return;
		}

		showLoading();
		try {
			// translationOnly: remove just the {slug}.{locale}.md file of the
			// current locale — a plain delete removes ALL locale variants.
			const result = await store.deleteEntry(collectionName, entryId, true);
			if (result?.success) {
				showToast(i18n.t("translation.deleted"), "success");
				_previousLocaleCode = null;
				// Clear the dirty flag so the locale switch below doesn't prompt
				// about unsaved changes on a translation that no longer exists.
				store.set("editorDirty", false, { silent: true });
				await store.setLocale(defaultLocale);
			} else {
				showToast(
					result?.message || i18n.t("translation.delete_failed"),
					"error",
					5000,
				);
			}
		} catch (err) {
			showToast(err.message || i18n.t("translation.delete_failed"), "error", 5000);
		} finally {
			hideLoading();
		}
	}

	/**
	 * Copy fields from default locale to current translation.
	 */
	async function copyFromDefaultLocale() {
		const defaultEntry = store.get("defaultEntry");
		if (!defaultEntry) {
			showToast(i18n.t("translation.no_default_entry"), "error");
			return;
		}

		const formSchema = store.get("collectionFormSchema") || {};
		let copied = 0;

		for (const fieldName of Object.keys(formSchema)) {
			const sourceValue = window.EntryFields.getFieldValue(defaultEntry, fieldName);
			const input = document.getElementById("field-" + fieldName);
			if (
				input &&
				sourceValue !== undefined &&
				sourceValue !== null &&
				sourceValue !== ""
			) {
				input.value = sourceValue;
				input.dispatchEvent(new Event("input", { bubbles: true }));
				input.dispatchEvent(new Event("change", { bubbles: true }));
				copied++;
			}
		}

		if (copied > 0) {
			showToast(
				`Copied ${copied} field(s) from default locale`,
				"success",
				2000,
			);
			window.EntrySourcePanel.updateTranslationProgress();
		} else {
			showToast(i18n.t("translation.no_fields_to_copy"), "info");
		}
	}

	window.registerAction("txSwitchEntryLocale", switchEntryLocale);
	window.registerAction("txSwitchEntryLocaleWithCreate", switchEntryLocaleWithCreate);
	window.registerAction("txBackToPreviousLocale", backToPreviousLocale);
	window.registerAction("txCopyFromDefaultLocale", copyFromDefaultLocale);
	window.registerAction("txDeleteTranslation", deleteTranslation);
	window.EntryLocale = {
	renderEntryLocaleTabs,
	switchEntryLocale,
	backToPreviousLocale,
	switchEntryLocaleWithCreate,
	deleteTranslation,
	copyFromDefaultLocale,
	};
})();
