/**
 * GODFILE-22 stage 1 — Collection Actions (issue #130).
 *
 * The region issue #111's remaining-mass map measured moved verbatim out
 * of app.js: deleteCollection (the type-to-confirm destructive), the
 * collection settings modal and its save. The 4 actions reach the module
 * through the registry (registerAction — the registry needs no seam).
 *
 * Free variables, all window globals resolved at call time: escapeHtml,
 * i18n, store, router, showToast, showLoading, hideLoading, showTypeConfirm
 * (components/dialogs.js), registerAction. The one declared resolution:
 * contentArea — app.js's IIFE closure resolved here the way
 * components/extensionCards.js resolves it; the body line that reads it
 * stays verbatim.
 */
(() => {
	const contentArea = document.getElementById("content-area");

	// ── Collection Actions ─────────────────────────────────────

	const deleteCollection = async (name) => {
		// Destructive: require typing the exact name to confirm. Applies to
		// both collections and blueprints (a blueprint IS a collection) so an
		// accidental click cannot delete a whole collection.
		if (
			!(await showTypeConfirm(
				name,
				`Delete collection "${name}" and all its entries? This cannot be undone.`,
			))
		)
			return;

		showLoading();
		try {
			const result = await store.deleteCollection(name);
			if (result?.success) {
				showToast(`Collection "${name}" deleted.`, "success");
				// Stay on the Blueprints page when deleting from there; otherwise
				// fall back to the Collections list.
				const onBlueprints = (window.location.hash || "").indexOf("/blueprints") !== -1;
				router.navigate(onBlueprints ? "/blueprints" : "/collections");
			} else {
				showToast(result?.message || "Failed to delete collection.", "error");
			}
		} finally {
			hideLoading();
		}
	};
	registerAction("deleteCollection", deleteCollection);

	const showCollectionSettings = async (name) => {
		// Load collection data
		await store.loadCollection(name);
		const collection = store.get("currentCollection") || {};
		const config = collection.config || {};

		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="collection-settings-modal">
                <div class="modal" style="max-width:500px;">
                    <div class="modal-header">
                        <h3>Collection Settings: ${escapeHtml(name)}</h3>
                        <button class="modal-close" data-action="closeCollectionSettings">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-field">
                            <label>Name</label>
                            <input type="text" id="settings-col-name" value="${escapeHtml(name)}" disabled style="background:var(--color-bg);opacity:0.7;">
                            <div class="help-text">Collection name cannot be changed.</div>
                        </div>
                        <div class="form-field">
                            <label>Title</label>
                            <input type="text" id="settings-col-title" value="${escapeHtml(config.name || name)}" placeholder="Collection title">
                        </div>
                        <div class="form-field">
                            <label>Template</label>
                            <input type="text" id="settings-col-template" value="${escapeHtml(config.template || "")}" placeholder="Frontend template name">
                            <div class="help-text">Template used to render collection listing pages.</div>
                        </div>
                        <div class="form-field">
                            <label>Entry Template</label>
                            <input type="text" id="settings-col-entry-template" value="${escapeHtml(config.entryTemplate || "")}" placeholder="Individual entry template">
                            <div class="help-text">Template used to render individual entry pages.</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" data-action="closeCollectionSettings">${escapeHtml(i18n.t("action.cancel"))}</button>
                        <button class="btn btn-primary" data-action="saveCollectionSettings" data-params='{"raw":"${escapeHtml(name)}"}'>${escapeHtml(i18n.t("settings.save"))}</button>
                    </div>
                </div>
            </div>`,
		);
	};
	registerAction("showCollectionSettings", showCollectionSettings);

	const closeCollectionSettings = () => {
		document.getElementById("collection-settings-modal")?.remove();
	};
	registerAction("closeCollectionSettings", closeCollectionSettings);

	const saveCollectionSettings = async (name) => {
		const titleEl = document.getElementById("settings-col-title");
		const templateEl = document.getElementById("settings-col-template");
		const entryTemplateEl = document.getElementById(
			"settings-col-entry-template",
		);

		const data = {
			title: titleEl ? titleEl.value.trim() : "",
			template: templateEl ? templateEl.value.trim() : "",
			entryTemplate: entryTemplateEl ? entryTemplateEl.value.trim() : "",
		};

		showLoading();
		try {
			const result = await store.updateCollection(name, data);
			closeCollectionSettings();
			if (result?.success) {
				showToast(i18n.t("toast.collection_settings_saved"), "success");
				router.navigate("/collections");
			} else {
				showToast(result?.message || "Failed to save settings.", "error");
			}
		} finally {
			hideLoading();
		}
	};
	registerAction("saveCollectionSettings", saveCollectionSettings);
})();
