/**
 * PANELUI-24 — permission-aware fragments for the collection entry list.
 *
 * The entry editor route requires `entry.edit`; bulk selection is useful only
 * when at least one bulk operation (`entry.edit` or `entry.delete`) is allowed.
 * Keeping these fragments beside the route prevents the initial table and its
 * permission gates from drifting apart.
 */

export function canSelectEntries(store) {
	return store.can("entry.edit") || store.can("entry.delete");
}

export function entryTitleHtml(ctx, name, entryId, title) {
	const { store, escapeHtml } = ctx;
	if (!store.can("entry.edit")) {
		return `<span class="page-title-text">${escapeHtml(title)}</span>`;
	}
	return `<a href="#/collections/${escapeHtml(name)}/entries/${escapeHtml(entryId)}" class="page-title-link">${escapeHtml(title)}</a>`;
}

export function entrySelectionCellHtml(ctx, entryId) {
	if (!canSelectEntries(ctx.store)) return "";
	const { escapeHtml, i18n } = ctx;
	return `<td><input type="checkbox" class="entry-checkbox" data-entry-id="${escapeHtml(entryId)}" data-action-change="entryCheckboxChanged" data-params='{"raw":"${escapeHtml(entryId)}"}' aria-label="${escapeHtml(i18n.t("bulk.select_entry", { id: entryId }))}"></td>`;
}

export function entrySelectionHeaderHtml(ctx) {
	if (!canSelectEntries(ctx.store)) return "";
	const { escapeHtml, i18n } = ctx;
	return `<th style="width:36px;"><input type="checkbox" id="select-all-entries" data-action-change="selectAllEntriesChanged" aria-label="${escapeHtml(i18n.t("bulk.select_all"))}"></th>`;
}
