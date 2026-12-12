/**
 * GODFILE-22 stage 1 — Collection Duplication (issue #130).
 *
 * The region moved verbatim out of app.js (issue #111's remaining-mass map
 * named it clean: showPrompt seam + store + toast). The action reaches the
 * function through the registry (registerAction — the registry needs no
 * seam); the seam object carries the function for the specs and any future
 * consumer (the GODFILE-14/PR-B/C shape).
 *
 * Free variables, all window globals resolved at call time: showPrompt
 * (components/dialogs.js), i18n, store, router, showToast, registerAction.
 */
(() => {
	const duplicateCollection = async (name) => {
		const newName = await showPrompt(
			`Enter a name for the duplicate of "${name}":`,
			`${name}-copy`,
			"Duplicate collection",
		);
		if (!newName || newName.trim() === "") return;
		const trimmed = newName
			.trim()
			.toLowerCase()
			.replace(/[^a-z0-9-]/g, "-");
		if (trimmed === name) {
			showToast(i18n.t("toast.new_name_different"), "error");
			return;
		}
		try {
			const result = await store.duplicateCollection(name, trimmed);
			if (result?.success) {
				showToast(`Collection "${trimmed}" created.`, "success");
				router.navigate("/collections");
			} else {
				showToast(result?.error || "Failed to duplicate collection.", "error");
			}
		} catch {
			showToast(i18n.t("toast.failed_duplicate_collection"), "error");
		}
	};
	registerAction("duplicateCollection", duplicateCollection);

	window.CollectionDuplication = { duplicateCollection };
})();
