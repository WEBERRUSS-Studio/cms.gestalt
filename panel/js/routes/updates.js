/**
 * The updates route module (QUALITY-02, route wave, task #10).
 *
 * Moved verbatim out of the app.js IIFE on 2026-12-06: the /updates
 * handler and its single-caller helper loadUpdateChannelInfo (old region
 * 11038-11066). The helper moves with its only caller — the load-before-
 * check order is the panelUpdateChannel invariant and both halves stay
 * adjacent.
 * 
 * Seam: window.updateChannelInfo and window.checkForUpdates stay bare
 * window globals; api stays a bare window global.
 * 
 * Characterized by tests/panelUpdatesRoute.test.js, written against this
 * seam before the move.
 */

export function register(router, ctx) {
	const {
		store,
		i18n,
		pageTitle,
		contentArea,
		setActiveNav,
		setBreadcrumbs,
	} = ctx;

	router.register("/updates", async () => {
		setActiveNav("updates");
		pageTitle.textContent = i18n.t("page.updates");
		setBreadcrumbs([{ label: "Updates" }]);
		contentArea.innerHTML = `
			<div class="page-list-header">
				<h3>System Updates</h3>
			</div>
			<div id="update-status">
				<div class="alert alert-info">Loading update info...</div>
			</div>
		`;
		// info.php carries what the check does not: the channel this installation
		// is configured for, and whether it can trust a package at all. The card
		// reads it from window.updateChannelInfo.
		window.updateChannelInfo = await loadUpdateChannelInfo();
		await window.checkForUpdates();
	});

	/** Update-channel facts for the Updates page; null when the API refuses. */
	async function loadUpdateChannelInfo() {
		if (!store.can("admin")) return null;
		try {
			const res = await api.get(api.path("/api/update/info.php"));
			return res && res.success ? res.data : null;
		} catch {
			return null;
		}
	}
}
