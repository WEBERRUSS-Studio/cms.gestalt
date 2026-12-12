/**
 * The page locale workflow (GODFILE-22 stage 1, issue #154).
 *
 * The locale zone of the R6 region (124 lines @ d1da1cfe, 1 537–1 660) —
 * switchPageToLocale, switchPageToLocaleWithCreate, switchEntryLocale and
 * createEntryTranslationFromEditor, four registered actions — moved verbatim
 * out of the app.js IIFE into its own classic-script module (the load
 * contract and the seam decision are documented in panel/js/pageEditor.js's
 * header; the two zones are registry-decoupled, measured).
 *
 * The ctx carries what the zone borrows: store, i18n, showConfirm, router.
 * api, showToast/showLoading/hideLoading and registerAction stay bare window
 * globals resolved at call/init time.
 */
(() => {
	let store, i18n, showConfirm, router;

	/**
	 * Init the workflow with app.js's borrowed dependencies. Runs once, from
	 * initRoutes() — the registerAction wiring below fires here, with the ctx
	 * in hand.
	 */
	window.initPageLocale = function initPageLocale(ctx) {
		({ store, i18n, showConfirm, router } = ctx);

	/**
	 * Switch page to a different locale.
	 */
	const switchPageToLocale = async (_slug, targetLocale) => {
		if (store.get("editorDirty") && !store.get("saveInProgress")) {
			if (!(await showConfirm(i18n.t("confirm.unsaved_changes_locale")))) {
				return;
			}
		}
		showLoading();
		try {
			await store.setLocale(targetLocale);
			// store.setLocale calls router.refresh() which re-runs the route handler
		} catch (err) {
			showToast(`Error switching locale: ${err.message}`, "error");
		} finally {
			hideLoading();
		}
	};
	registerAction("switchPageToLocale", switchPageToLocale);

	/**
	 * Create a missing page translation, then switch to it — mirrors
	 * switchEntryLocaleWithCreate for collection entries.
	 */
	const switchPageToLocaleWithCreate = async (pageSlug, targetLocale) => {
		if (store.get("editorDirty") && !store.get("saveInProgress")) {
			if (!(await showConfirm(i18n.t("confirm.unsaved_changes_locale")))) {
				return;
			}
		}

		// Creating a translation isn't obvious from a bare locale-tab click, so
		// confirm first — it copies every field as a starting point and switches
		// straight into editing it.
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

		showLoading();
		try {
			const result = await store.translateEntry("pages", pageSlug, targetLocale);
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
				showToast(
					result?.message || i18n.t("translation.create_failed"),
					"error",
					5000,
				);
			}
		} catch (err) {
			showToast(
				`Failed to create translation: ${err.message}. Check your connection and try again.`,
				"error",
				5000,
			);
		} finally {
			hideLoading();
		}
	};
	registerAction("switchPageToLocaleWithCreate", switchPageToLocaleWithCreate);

	/**
	 * Switch entry to a different locale.
	 */
	const switchEntryLocale = async (collectionName, entryId, targetLocale) => {
		showLoading();
		try {
			await store.setLocale(targetLocale);
			router.navigate("/collections/" + collectionName + "/entries/" + entryId);
		} catch (err) {
			showToast(`Error switching locale: ${err.message}`, "error");
		} finally {
			hideLoading();
		}
	};
	registerAction("switchEntryLocale", switchEntryLocale);

	/**
	 * Create a translation for an entry from the editor.
	 */
	const createEntryTranslationFromEditor = async (
		collectionName,
		entryId,
		targetLocale,
	) => {
		showLoading();
		try {
			const res = await api.createEntryTranslation(
				collectionName,
				entryId,
				targetLocale,
			);
			if (res.success) {
				hideLoading();
				showToast(i18n.t("toast.translation_created"), "success");
				router.navigate("/collections/" + collectionName + "/entries/" + entryId);
			} else {
				hideLoading();
				showToast(res.message || "Failed to create translation.", "error");
			}
		} catch (err) {
			hideLoading();
			showToast(`Error creating translation: ${err.message}`, "error");
		}
	};
	registerAction("createEntryTranslationFromEditor", createEntryTranslationFromEditor);
	};
})();
