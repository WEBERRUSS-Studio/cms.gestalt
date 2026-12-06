/**
 * /globals — the globals (singleton collections) view (QUALITY-02, route wave).
 *
 * Moved verbatim out of the app.js IIFE (region at the old lines 1564-1624)
 * on 2026-12-06. The handler body is the moved code.
 *
 * Seam decisions:
 * - loadGlobalsCard and loadGlobalComponents stay in app.js — the card
 *   loader is shared with the toggleGlobalsCard/saveGlobalsCard window
 *   actions, and chasing the components loader's dependency tree would drag
 *   more app.js code along — and arrive injected via ctx.
 * - lucide stays a bare global (window.lucide, loaded by the panel shell),
 *   exactly as the handler referenced it in app.js.
 *
 * register(router, ctx) — same pattern as the other route modules: no build
 * step, dynamic import() awaited inside initRoutes(), panel CSP script-src
 * 'self' covers the same-origin module fetch.
 *
 * Characterized by tests/panelGlobalsRoute.test.js, written against this
 * seam before the move.
 */

export function register(router, ctx) {
	const {
		store,
		i18n,
		escapeHtml,
		pageTitle,
		contentArea,
		setActiveNav,
		setBreadcrumbs,
		loadGlobalsCard,
		loadGlobalComponents,
	} = ctx;

	router.register("/globals", async () => {
		if (!store.can("collection.view")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to access globals.</p>';
			return;
		}
		setActiveNav("globals");
		pageTitle.textContent = i18n.t("page.globals");
		setBreadcrumbs([]);
		await store.loadCollections();

		// Roles (E23): all authenticated roles reach this page (collection.view);
		// only roles with entry.edit get the save flow, the rest read-only.
		const editable = store.can("entry.edit");
		const globalsCollections = (store.get("collections") || []).filter(
			(c) => c.isGlobals,
		);
		const cardsHtml = globalsCollections.length
			? globalsCollections
					.map(
						(col, index) => `
						<section class="globals-card${index === 0 ? " is-open" : ""}" data-globals="${escapeHtml(col.name)}">
							<header class="globals-card-header">
								<button type="button" class="globals-card-toggle" data-action="toggleGlobalsCard" data-params='{"raw":"${escapeHtml(col.name)}"}' aria-expanded="${index === 0}" aria-controls="globals-slot-${escapeHtml(col.name)}">
									<span class="globals-card-id">
										<h3 class="globals-card-name">${escapeHtml(col.displayName || col.name)}</h3>
										<span class="globals-badge">${escapeHtml(i18n.t("globals.singleton"))}</span>
									</span>
									<i data-lucide="chevron-down" class="globals-chevron" width="16" height="16" aria-hidden="true"></i>
								</button>
							</header>
							<div class="globals-card-body" id="globals-slot-${escapeHtml(col.name)}"${index === 0 ? "" : " hidden"}>
								<div class="pf-loading">${escapeHtml(i18n.t("globals.loading"))}</div>
							</div>
						</section>`
						)
					.join("")
			: `<div class="empty-state"><p>${escapeHtml(i18n.t("globals.none"))}</p></div>`;

		const componentsHtml = store.can("admin")
			? `
			<section class="globals-components">
				<h3 class="globals-components-title">${escapeHtml(i18n.t("globals.components"))}</h3>
				<p class="globals-components-desc">${escapeHtml(i18n.t("globals.components_desc"))}</p>
				<div id="globals-components-slot">
					<div class="pf-loading">${escapeHtml(i18n.t("globals.loading"))}</div>
				</div>
			</section>`
			: "";

		contentArea.innerHTML = cardsHtml + componentsHtml;
		lucide.createIcons();

		for (const col of globalsCollections) {
			loadGlobalsCard(col.name, editable);
		}
		if (store.can("admin")) {
			loadGlobalComponents();
		}
	});
}
