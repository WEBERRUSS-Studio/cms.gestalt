/**
 * The page locale workflow (GODFILE-22 stage 1, issue #154).
 *
 * The locale zone of the R6 region (124 lines @ d1da1cfe, 1 537–1 660) —
 * switchPageToLocale, switchPageToLocaleWithCreate, switchEntryLocale,
 * createEntryTranslationFromEditor and deletePageTranslation, five registered
 * actions — moved verbatim (the last one carried from pageEditor.js at
 * QUALITY-64, the file-size rule)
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

	// The page translation delete, carried from pageEditor.js at QUALITY-64
	// (the file-size rule, and this is the locale zone's fifth action — the
	// data-action seam from the editor header is unchanged). Split at the
	// move: the guard + confirm here, the act in performPageTranslationDelete.
	const deletePageTranslation = async (slug) => {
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
		)
			return;
		await performPageTranslationDelete(slug, currentLocale, defaultLocale);
	};
	registerAction("deletePageTranslation", deletePageTranslation);

	const performPageTranslationDelete = async (slug, currentLocale, defaultLocale) => {
		showLoading();
		try {
			const result = await store.deletePage(slug, currentLocale);
			if (result?.success) {
				showToast(i18n.t("translation.deleted"), "success");
				// Clear the dirty flag so the locale switch below doesn't prompt
				// about unsaved changes on a translation that no longer exists.
				store.set("editorDirty", false, { silent: true });
				// setLocale triggers router.refresh(), re-rendering the editor
				// in the default locale.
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
	};
	};
})();
