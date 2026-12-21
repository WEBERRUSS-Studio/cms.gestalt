/**
 * /trash — the trash view (QUALITY-02, route wave).
 *
 * Moved verbatim out of the app.js IIFE (region at the old lines 1019–1098)
 * on 2026-12-06. The handler body is the moved code. The window.* trash
 * actions (restoreTrashItem, deleteTrashItem, emptyTrashAll) stay in app.js —
 * they are data-action handlers, not part of the route. Characterized by
 * tests/panelTrashRoute.test.js, written against this seam before the move.
 *
 * register(router, ctx) — same pattern as routes/files.js and routes/site.js:
 * no build step, the module is loaded with a dynamic import() awaited inside
 * initRoutes(), and the panel CSP (script-src 'self' 'nonce-…') covers the
 * same-origin module fetch.
 */

// loadTrash keeps its legacy empty-array error result; do not mistake that
// result for a confirmed empty trash in this view.
const loadTrashOrThrow = async (store) => {
	const items = await store.loadTrash("");
	const error = store.get("error");
	if (error) throw new Error(error);
	return items;
};

export function register(router, ctx) {
	const {
		store,
		i18n,
		icon,
		escapeHtml,
		safeText,
		safeRender,
		pageTitle,
		contentArea,
		setActiveNav,
		// late-bound like the bare call the handler used to make
		setBreadcrumbs,
	} = ctx;
	// ── Trash Route ──────────────────────────────────────────

	router.register("/trash", async () => {
		if (!store.can("file.edit")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			safeText(
				contentArea,
				"You do not have permission to access the trash.",
				"text-center",
			);
			return;
		}
		setActiveNav("trash");
		pageTitle.textContent = i18n.t("page.trash");
		setBreadcrumbs([]);
		store.set("loading", true);

		try {
			const trashItems = await loadTrashOrThrow(store);
			let html = "";

			if (trashItems.length === 0) {
				html = `
                    <div class="empty-state">
                        ${icon("trash-2", 48)}
                        <h3 data-i18n="heading.trash_empty">Trash is empty</h3>
                        <p data-i18n="heading.trash_empty_desc">Deleted items will appear here.</p>
                    </div>`;
			} else {
				html = `
                    <div class="trash-toolbar">
                        <div class="trash-toolbar-left">
                            <span class="trash-count">${escapeHtml(i18n.t("trash.count", { count: trashItems.length }))}</span>
                        </div>
                        <div class="trash-toolbar-right">
                            <button class="btn btn-sm btn-danger" data-action="emptyTrashAll">${escapeHtml(i18n.t("trash.empty_button"))}</button>
                        </div>
                    </div>
                    <div class="trash-list">`;

				trashItems.forEach((item) => {
					const title = item.title || item.slug || "untitled";
					const collection = item.collectionName || "unknown";
					const deletedAt = item.deletedAtFormatted || "unknown date";
					const deletedBy = item.deletedBy || "unknown";
					html += `
                        <div class="trash-item" data-collection="${escapeHtml(collection)}" data-slug="${escapeHtml(item.slug || "")}">
                            <div class="trash-item-icon">
                                ${icon("file-text", 18)}
                            </div>
                            <div class="trash-item-info">
                                <div class="trash-item-title">${escapeHtml(title)}</div>
                                <div class="trash-item-meta">
                                    <span class="trash-item-collection">${escapeHtml(collection)}</span>
                                    <span>·</span>
                                    <span>${escapeHtml(i18n.t("trash.deleted_at", { date: deletedAt }))}</span>
                                    <span>·</span>
                                    <span>${escapeHtml(i18n.t("trash.deleted_by", { user: deletedBy }))}</span>
                                </div>
                            </div>
                            <div class="trash-item-actions">
                                <button class="btn btn-sm btn-outline btn-restore" data-action="restoreTrashItem" data-params='{"collection":"${escapeHtml(collection)}","slug":"${escapeHtml(item.slug || "")}"}'>${escapeHtml(i18n.t("action.restore"))}</button>
                                <button class="btn btn-sm btn-danger btn-delete-permanent" data-action="deleteTrashItem" data-params='{"collection":"${escapeHtml(collection)}","slug":"${escapeHtml(item.slug || "")}"}'>${escapeHtml(i18n.t("action.delete"))}</button>
                            </div>
                        </div>`;
				});

				html += "</div>";
			}

			safeRender(contentArea, html);
		} catch (err) {
			safeRender(
				contentArea,
				`<div class="alert alert-error">${escapeHtml(i18n.t("error.failed_load_trash", { error: err.message }))}</div>`,
			);
		} finally {
			store.set("loading", false);
		}
	});
}
