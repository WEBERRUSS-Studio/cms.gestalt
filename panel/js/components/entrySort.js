/**
 * GODFILE-22 stage 1 — Entry Sort (issue #130).
 *
 * The region moved verbatim out of app.js (issue #111's remaining-mass map
 * named it clean: "the window.sortEntries row exists"). The assignment IS
 * the seam — the consumer (app.js's sort select) is unchanged.
 *
 * Free variables, all window globals resolved at call time: store,
 * document, escapeHtml, i18n, formatPanelDateTime (PANELUI-16 — the badge
 * formats the next-fire value through the utilities.js publication).
 */
(() => {
	window.sortEntries = (collectionName, sortValue) => {
		const entries = store.get("entries") || [];
		const [field, dir] = sortValue.split("-");
		const reverse = dir === "desc" ? -1 : 1;

		const sorted = [...entries].sort((a, b) => {
			let valA, valB;

			switch (field) {
				case "date":
					valA = a.date || "";
					valB = b.date || "";
					break;
				case "title":
					valA = (a.title || a.slug || "").toLowerCase();
					valB = (b.title || b.slug || "").toLowerCase();
					break;
				case "status":
					valA = a.status || "draft";
					valB = b.status || "draft";
					break;
				default:
					return 0;
			}

			if (valA < valB) return -1 * reverse;
			if (valA > valB) return 1 * reverse;
			return 0;
		});

		// Re-render table with sorted entries using the same permission gates as
		// the collection route's initial table.
		const tbody = document.getElementById("entries-tbody");
		if (tbody) {
			const canEdit = store.can("entry.edit");
			const canDelete = store.can("entry.delete");
			const canSelect = canEdit || canDelete;
			let html = "";
			if (sorted.length === 0) {
				html =
					'<tr><td colspan="4" class="text-center">No entries yet. Create your first entry!</td></tr>';
			} else {
				sorted.forEach((entry) => {
					const title = entry.title || entry.slug || "Untitled";
					const date = entry.date || "";
					const status = entry.status || "draft";
					const entryId = entry.base_id || entry.slug || entry.id || "";
					const titleHtml = canEdit
						? `<a href="#/collections/${escapeHtml(collectionName)}/entries/${escapeHtml(entryId)}" class="page-title-link">${escapeHtml(title)}</a>`
						: `<span class="page-title-text">${escapeHtml(title)}</span>`;
					const selectionHtml = canSelect
						? `<td><input type="checkbox" class="entry-checkbox" data-entry-id="${escapeHtml(entryId)}" data-action-change="entryCheckboxChanged" data-params='{"raw":"${escapeHtml(entryId)}"}' aria-label="${escapeHtml(i18n.t("bulk.select_entry", { id: entryId }))}"></td>`
						: "";
					html += `
                        <tr>
                            ${selectionHtml}
                            <td>${titleHtml}</td>
                            <td>${escapeHtml(date)}</td>
                            <td><span class="entry-status ${escapeHtml(status)}">${escapeHtml(status)}</span>${
								status === "scheduled" && entry.fields?.publish_at
									? ` <span class="entry-next-fire">${escapeHtml(
											i18n.t("entry.scheduled_for", { time: formatPanelDateTime(entry.fields.publish_at) }),
										)}</span>`
									: ""
							}</td>
                            <td>
                                <div class="page-actions">
                                    ${canEdit ? `<a href="#/collections/${escapeHtml(collectionName)}/entries/${escapeHtml(entryId)}" class="btn btn-sm btn-outline">${escapeHtml(i18n.t("action.edit"))}</a>` : ""}
                                    ${canDelete ? `<button class="btn btn-sm btn-danger" data-action="deleteEntry" data-params='{"collectionName":"${escapeHtml(collectionName)}","entryId":"${escapeHtml(entryId)}"}'>${escapeHtml(i18n.t("action.delete"))}</button>` : ""}
                                </div>
                            </td>
                        </tr>`;
				});
			}
			tbody.innerHTML = html;
		}
	};
})();
