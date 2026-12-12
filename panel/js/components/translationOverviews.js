/**
 * GODFILE-22 stage 1 — Translation Overviews (issue #130).
 *
 * The region issue #111's remaining-mass map measured (282 lines, verdict
 * "inbound + safeRender + two adjacent-section seams") moved verbatim out
 * of app.js: the collection and page translation overviews — the coverage
 * bars, the status filter bar and the translation matrix — plus the matrix
 * filter they own.
 *
 * The inbound consumers (routes/collections.js, routes/pages.js) arrive
 * injected through the ctx factories; those factories call at init time,
 * after the components glob has run, so the bare names resolve through the
 * two publications below (the host-seam idiom cut 4 established). The one
 * action (filterTranslationMatrix) reaches the module through the registry.
 * The two adjacent sections moved to components/translationCreation.js with
 * the rest of the cluster (GODFILE-22 stage 4, issue #185) — they publish
 * themselves (the window assignments ride) and the moved code resolves their
 * bare names at call time (the map's two seams).
 *
 * Free variables, all window globals resolved at call time: escapeHtml,
 * i18n, router, registerAction, safeRender (app.js publishes it — cut 4),
 * renderBulkCreateDropdown + renderQuickCreateButtons (components/
 * translationCreation.js publishes them — the host seams above). The one
 * declared resolution: contentArea — resolved here the way
 * components/extensionCards.js resolves it; the body lines that read it stay
 * verbatim.
 */
(() => {
	const contentArea = document.getElementById("content-area");

	// ── Collection Translation Overview Renderer ──────────────

	function renderCollectionTranslationOverview(
		collectionName,
		collection,
		overview,
	) {
		const locales = overview.locales || {};
		const localeCodes = Object.keys(locales);
		const items = overview.items || [];
		const coverage = overview.coverage || {};

		// Per-status counts for the filter bar, so editors see at a glance how
		// much work each bucket holds before clicking through the filters.
		const statusCounts = { untranslated: 0, outdated: 0, complete: 0 };
		items.forEach((it) => {
			const s = it.overall_status || "complete";
			if (statusCounts[s] !== undefined) statusCounts[s]++;
		});

		const html = `
            <div class="page-list-header">
                <div>
                    <button class="btn btn-outline" data-action="router.navigate" data-params='{"url":"/collections/${encodeURIComponent(collectionName)}"}'>${escapeHtml(i18n.t("collection.back_to", { name: collection.name || collectionName }))}</button>
                    <h3 style="display:inline;margin-left:var(--space-16px);">${escapeHtml(i18n.t("translation.overview_title", { name: collection.name || collectionName }))}</h3>
                </div>
                <div style="display:flex;gap:var(--space-8px);align-items:center;">
                    ${renderBulkCreateDropdown(localeCodes, "entry")}
                </div>
            </div>

            <!-- Coverage Summary -->
            <div class="translation-coverage-summary">
                <h4>${escapeHtml(i18n.t("translation.coverage_by_language"))}</h4>
                <div class="coverage-bars">
                    ${localeCodes
																					.map((code) => {
																						const loc = locales[code];
																						const pct = coverage[code] || 0;
																						return `
                            <div class="coverage-bar-item">
                                <div class="coverage-bar-label">
                                    <span class="coverage-bar-name">${escapeHtml(loc.name || code)}</span>
                                    <span class="coverage-bar-count">${loc.count || 0} / ${items.length}</span>
                                </div>
                                <div class="coverage-bar-track">
                                    <div class="${pct < 33 ? "coverage-bar-fill low" : pct < 66 ? "coverage-bar-fill medium" : "coverage-bar-fill"}" style="width:${pct}%" role="progressbar" aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100"></div>
                                </div>
                                <div class="coverage-bar-pct">${pct}%</div>
                            </div>`;
																					})
																					.join("")}
                </div>
            </div>

            
            <!-- Filter Bar -->
            <div class="translation-filter-bar" id="trans-filter-bar">
                <span class="translation-filter-label">${escapeHtml(i18n.t("translation.filter_label"))}</span>
                <button class="btn btn-sm translation-filter-btn active" data-filter="all" data-action="filterTranslationMatrix" data-params='{"raw":"all"}'>${escapeHtml(i18n.t("translation.filter_all_count", { count: items.length }))}</button>
                <button class="btn btn-sm translation-filter-btn" data-filter="untranslated" data-action="filterTranslationMatrix" data-params='{"raw":"untranslated"}'>${escapeHtml(i18n.t("translation.filter_untranslated_count", { count: statusCounts.untranslated }))}</button>
                <button class="btn btn-sm translation-filter-btn" data-filter="outdated" data-action="filterTranslationMatrix" data-params='{"raw":"outdated"}'>${escapeHtml(i18n.t("translation.filter_outdated_count", { count: statusCounts.outdated }))}</button>
                <button class="btn btn-sm translation-filter-btn" data-filter="complete" data-action="filterTranslationMatrix" data-params='{"raw":"complete"}'>${escapeHtml(i18n.t("translation.filter_complete_count", { count: statusCounts.complete }))}</button>
                <span class="translation-filter-count" id="trans-filter-count"></span>
            </div>
<!-- Translation Matrix -->
            <div class="table-scroll-wrapper">
                <table class="translation-matrix-table">
                    <thead>
                        <tr>
                            <th style="width:40%">${escapeHtml(i18n.t("table.title"))}</th>
                            ${localeCodes.map((code) => `<th>${escapeHtml(locales[code]?.name || code)}</th>`).join("")}
                            <th style="width:120px">${escapeHtml(i18n.t("table.actions"))}</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${
																									items.length === 0
																										? '<tr><td colspan="' +
																											(localeCodes.length + 2) +
																											'" class="text-center">' +
																											escapeHtml(i18n.t("translation.no_items")) +
																											"</td></tr>"
																										: items
																												.map((item) => {
																													const translations = item.translations || {};
																													const rowStatus =
																														item.overall_status || "complete";
																													return `
                                <tr data-status="${escapeHtml(rowStatus)}">
                                    <td class="translation-item-title">
                                        <a href="#/collections/${escapeHtml(collectionName)}/entries/${escapeHtml(item.slug)}">${escapeHtml(item.title || item.slug || "Untitled")}</a>
                                    </td>
                                    ${localeCodes
																																					.map((code) => {
																																						// T1-2: Handle both old boolean and new object format
																																						const trans = translations[code];
																																						const exists =
																																							trans === true ||
																																							(trans && trans.exists === true);
																																						const pct =
																																							typeof trans === "object"
																																								? (trans.completion_percent ?? 0)
																																								: 100;
																																						const isOutdated =
																																							typeof trans === "object" &&
																																							trans.is_outdated === true;
																																						const loc = locales[code];
																																						let badgeClass, inner;
																																						if (isOutdated) {
																																							badgeClass =
																																								"translation-status-badge outdated";
																																							inner = `<span class="translation-checkmark">⚠</span>
                                                       <button class="btn btn-xs btn-link" data-action="editExistingTranslation" data-params='{"collectionName":"${escapeHtml(collectionName)}","itemSlug":"${escapeHtml(item.slug)}","code":"${code}"}' title="${escapeHtml(i18n.t("translation.edit_locale", { name: loc.name || code }))} — ${escapeHtml(i18n.t("locale.status_outdated"))}">${escapeHtml(i18n.t("translation.edit"))}</button>`;
																																						} else if (exists && pct === 100) {
																																							badgeClass =
																																								"translation-status-badge exists";
																																							inner = `<span class="translation-checkmark">✓</span>
										                                                       <button class="btn btn-xs btn-link" data-action="editExistingTranslation" data-params='{"collectionName":"${escapeHtml(collectionName)}","itemSlug":"${escapeHtml(item.slug)}","code":"${code}"}' title="${escapeHtml(i18n.t("translation.edit_locale", { name: loc.name || code }))}">${escapeHtml(i18n.t("translation.edit"))}</button>`;
																																						} else if (exists && pct > 0) {
																																							badgeClass =
																																								"translation-status-badge in-progress";
																																							inner = `<span class="translation-checkmark">◆</span> ${pct}%
                                                       <button class="btn btn-xs btn-link" data-action="editExistingTranslation" data-params='{"collectionName":"${escapeHtml(collectionName)}","itemSlug":"${escapeHtml(item.slug)}","code":"${code}"}' title="${escapeHtml(i18n.t("translation.edit_locale", { name: loc.name || code }))}">${escapeHtml(i18n.t("translation.edit"))}</button>`;
																																						} else {
																																							badgeClass =
																																								"translation-status-badge missing";
																																							inner = `<span class="translation-dash">—</span>`;
																																						}
																																						const titleAttr = isOutdated
																																							? `${escapeHtml(loc.name || code)} — ${escapeHtml(i18n.t("locale.status_outdated"))}`
																																							: `${escapeHtml(loc.name || code)} — ${exists ? (pct === 100 ? escapeHtml(i18n.t("locale.status_translated")) : escapeHtml(i18n.t("translation.percent_complete", { pct }))) : escapeHtml(i18n.t("locale.status_missing"))}`;
																																						return `<td class="translation-cell">
                                            <span class="${badgeClass}" title="${titleAttr}">${inner}</span>
                                        </td>`;
																																					})
																																					.join("")}
                                    <td class="translation-actions">
                                        ${renderQuickCreateButtons(collectionName, item, localeCodes, translations)}
                                    </td>
                                </tr>`;
																												})
																												.join("")
																								}
                    </tbody>
                </table>
            </div>`;

		safeRender(contentArea, html);

		// Initialise filter count display
		filterTranslationMatrix("all");
	}

	function filterTranslationMatrix(filter) {
		const rows = document.querySelectorAll(
			".translation-matrix-table tbody tr[data-status]",
		);
		let visible = 0;
		rows.forEach((row) => {
			const status = row.dataset.status || "complete";
			const show = filter === "all" || status === filter;
			row.style.display = show ? "" : "none";
			if (show) visible++;
		});
		// Update active button
		document.querySelectorAll(".translation-filter-btn").forEach((btn) => {
			btn.classList.toggle("active", btn.dataset.filter === filter);
		});
		// Update count
		const countEl = document.getElementById("trans-filter-count");
		if (countEl) {
			countEl.textContent =
				filter === "all"
					? i18n.t("translation.filter_count_items", { count: visible })
					: i18n.t("translation.filter_count_found", { count: visible });
		}
	}
	registerAction("filterTranslationMatrix", filterTranslationMatrix);

	// ── Page Translation Overview Renderer ────────────────────

	function renderPageTranslationOverview(overview) {
		const locales = overview.locales || {};
		const localeCodes = Object.keys(locales);
		const items = overview.items || [];
		const coverage = overview.coverage || {};

		const html = `
            <div class="page-list-header">
                <div>
                    <button class="btn btn-outline" data-action="router.navigate" data-params='{"url":"/pages"}'>${escapeHtml(i18n.t("collection.back_to", { name: i18n.t("panel.pages") }))}</button>
                    <h3 style="display:inline;margin-left:var(--space-16px);">${escapeHtml(i18n.t("translation.overview_title", { name: i18n.t("panel.pages") }))}</h3>
                </div>
                <div style="display:flex;gap:var(--space-8px);align-items:center;">
                    ${renderBulkCreateDropdown(localeCodes, "page")}
                </div>
            </div>

            <!-- Coverage Summary -->
            <div class="translation-coverage-summary">
                <h4>${escapeHtml(i18n.t("translation.coverage_by_language"))}</h4>
                <div class="coverage-bars">
                    ${localeCodes
																					.map((code) => {
																						const loc = locales[code];
																						const pct = coverage[code] || 0;
																						return `
                            <div class="coverage-bar-item">
                                <div class="coverage-bar-label">
                                    <span class="coverage-bar-name">${escapeHtml(loc.name || code)}</span>
                                    <span class="coverage-bar-count">${loc.count || 0} / ${items.length}</span>
                                </div>
                                <div class="coverage-bar-track">
                                    <div class="${pct < 33 ? "coverage-bar-fill low" : pct < 66 ? "coverage-bar-fill medium" : "coverage-bar-fill"}" style="width:${pct}%" role="progressbar" aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100"></div>
                                </div>
                                <div class="coverage-bar-pct">${pct}%</div>
                            </div>`;
																					})
																					.join("")}
                </div>
            </div>

            <!-- Translation Matrix -->
            <div class="table-scroll-wrapper">
                <table class="translation-matrix-table">
                    <thead>
                        <tr>
                            <th style="width:40%">${escapeHtml(i18n.t("table.title"))}</th>
                            ${localeCodes.map((code) => `<th>${escapeHtml(locales[code]?.name || code)}</th>`).join("")}
                            <th style="width:120px">${escapeHtml(i18n.t("table.actions"))}</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${
																									items.length === 0
																										? '<tr><td colspan="' +
																											(localeCodes.length + 2) +
																											'" class="text-center">' +
																											escapeHtml(i18n.t("translation.no_pages")) +
																											"</td></tr>"
																										: items
																												.map((page) => {
																													const translations = page.translations || {};
																													return `
                                <tr>
                                    <td class="translation-item-title">
                                        <a href="#/pages/${escapeHtml(page.slug)}">${escapeHtml(page.title || page.slug || "Untitled")}</a>
                                    </td>
                                    ${localeCodes
																																					.map((code) => {
																																						const exists =
																																							translations[code] === true;
																																						const loc = locales[code];
																																						return `<td class="translation-cell">
                                            ${
																																													exists
																																														? `<span class="translation-status-badge exists" title="${escapeHtml(loc.name || code)} — ${escapeHtml(i18n.t("locale.status_translated"))}">
                                                       <span class="translation-checkmark">✓</span>
                                                       <button class="btn btn-xs btn-link" data-action="editExistingTranslation" data-params='{"collectionName":"pages","itemSlug":"${escapeHtml(page.slug)}","code":"${code}"}' title="${escapeHtml(i18n.t("translation.edit_locale", { name: loc.name || code }))}">${escapeHtml(i18n.t("translation.edit"))}</button>
                                                   </span>`
																																														: `<span class="translation-status-badge missing" title="${escapeHtml(loc.name || code)} — ${escapeHtml(i18n.t("locale.status_missing"))}">
                                                       <span class="translation-dash">—</span>
                                                   </span>`
																																												}
                                        </td>`;
																																					})
																																					.join("")}
                                    <td class="translation-actions">
                                        ${renderQuickCreateButtons(null, page, localeCodes, translations, "page")}
                                    </td>
                                </tr>`;
																												})
																												.join("")
																								}
                    </tbody>
                </table>
            </div>`;

		safeRender(contentArea, html);
	}

	// The host seams for the inbound consumers: the ctx factories in app.js
	// call at init time (after this glob runs), so their bare names resolve
	// through these publications (the late-binding idiom).
	window.renderCollectionTranslationOverview = renderCollectionTranslationOverview;
	window.renderPageTranslationOverview = renderPageTranslationOverview;
})();
