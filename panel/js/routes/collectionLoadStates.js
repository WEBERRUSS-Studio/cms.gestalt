/**
 * PANELUI-20 — collection detail load outcomes.
 *
 * A failed request is not an empty collection: render its error and retry,
 * suppress the entry table and its mutation actions, and leave a genuine 404
 * distinct from a successful load with zero entries.
 */

function renderCollectionLoadError(ctx, name, loadError) {
	const retryPath = `/collections/${encodeURIComponent(name)}`;
	ctx.safeRender(
		ctx.contentArea,
		`<div id="collection-load-error" class="alert alert-error" role="alert">
			<p>${ctx.escapeHtml(ctx.i18n.t("error.failed_load_collection", { error: loadError }))}</p>
			<button type="button" class="btn btn-outline" data-action="router.navigate" data-params='{"url":"${ctx.escapeHtml(retryPath)}"}'>${ctx.escapeHtml(ctx.i18n.t("action.retry"))}</button>
		</div>`,
	);
	ctx.hideLoading();
}

function renderCollectionNotFound(ctx) {
	ctx.safeRender(
		ctx.contentArea,
		`<div id="collection-not-found" class="empty-state">
			<p>${ctx.escapeHtml(ctx.i18n.t("error.not_found"))}</p>
			<a href="#/collections" class="btn btn-outline">${ctx.escapeHtml(ctx.i18n.t("collection.back_to_collections"))}</a>
		</div>`,
	);
	ctx.hideLoading();
}

export async function loadCollectionDetail(ctx, name) {
	const [collectionLoaded] = await Promise.all([
		ctx.store.loadCollection(name),
		ctx.store.loadLocales(),
	]);
	const loadError = ctx.store.get("error");
	if (!collectionLoaded && loadError) {
		renderCollectionLoadError(ctx, name, loadError);
		return false;
	}
	if (!collectionLoaded) {
		renderCollectionNotFound(ctx);
		return false;
	}
	return true;
}
