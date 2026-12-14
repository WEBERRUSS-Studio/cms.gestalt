/**
 * EDT-04 — the real render in the panel: a docked frame on the signed link.
 *
 * The only in-panel preview used to be blocksToHtml, a client-side
 * approximation; the real template render lives behind the signed draft
 * link — api/entries/show.php signs `previewUrl` for drafts, the frontend
 * router verifies it at the one door that reads the token (core/security/
 * preview.php, 15-minute TTL). This component docks that same URL in a
 * frame under the editor header, so the editor sees the real template
 * without leaving the panel.
 *
 * The frame never widens the door: same signed URL, same TTL, no new
 * endpoint — the only call is the show endpoint the editor already reads
 * (api.getEntry). Refresh re-signs: it re-fetches show, the API reissues
 * `previewUrl`, and the frame never holds a token past its TTL.
 *
 * The approximation stays for the block editor's live feel; the user guide
 * says which preview is which.
 *
 * Free variables, all window globals resolved at call time: i18n,
 * escapeHtml, icon, api, registerAction.
 */
(() => {
	let dockState = null;

	const dockHtml = () => `
		<div class="entry-preview-dock" id="entry-preview-dock" role="region" aria-label="${escapeHtml(i18n.t("entry.preview_dock_label"))}">
			<div class="entry-preview-dock-bar">
				<button type="button" class="btn btn-sm btn-outline" data-action="entryPreviewRefresh">${icon("refresh-cw", 14)} ${escapeHtml(i18n.t("entry.preview_refresh"))}</button>
				<button type="button" class="btn btn-sm btn-outline" data-action="entryPreviewClose">${icon("x", 14)} ${escapeHtml(i18n.t("entry.preview_close"))}</button>
			</div>
			<iframe id="entry-preview-frame" class="entry-preview-dock-frame" title="${escapeHtml(i18n.t("entry.preview_dock_label"))}" src="${escapeHtml(dockState.url)}"></iframe>
		</div>`;

	function onKeydown(event) {
		if (event.key === "Escape") {
			close();
		}
	}

	function toggle(params) {
		if (document.getElementById("entry-preview-dock")) {
			close();
			return;
		}
		dockState = params;
		const header = document.querySelector(".editor-header");
		const anchor = header || document.getElementById("content-area");
		anchor.insertAdjacentHTML("afterend", dockHtml());
		document.addEventListener("keydown", onKeydown);
	}

	function close() {
		const dock = document.getElementById("entry-preview-dock");
		if (dock) {
			dock.remove();
		}
		document.removeEventListener("keydown", onKeydown);
		dockState = null;
	}

	// Re-sign per refresh: the show endpoint reissues previewUrl, so the
	// frame never holds a stale token past its TTL (Decision 0067's posture).
	async function refresh() {
		if (!dockState) {
			return;
		}
		const response = await api.getEntry(dockState.collectionName, dockState.entryId);
		const entry = response && response.data ? response.data.entry : null;
		const url = entry && (entry.previewUrl || entry.url);
		const frame = document.getElementById("entry-preview-frame");
		if (frame && url) {
			frame.src = url;
			dockState = { ...dockState, url };
		}
	}

	registerAction("toggleEntryPreview", toggle);
	registerAction("entryPreviewRefresh", refresh);
	registerAction("entryPreviewClose", close);
})();
