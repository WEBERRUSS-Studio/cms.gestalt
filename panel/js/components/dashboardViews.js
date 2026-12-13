/**
 * GODFILE-22 stage 1 — Dashboard + Collection Card Helper (issue #130).
 *
 * The two adjacent regions of issue #111's remaining-mass map moved
 * verbatim out of app.js: renderDashboard (with getActivityIcon and the
 * DASHBOARD_ACTIVITY_LIMIT const) and renderCollectionCard.
 * loadDashboardPage registers itself through the registry at load time —
 * the registry needs no seam. The ctx factories (collections/admin/
 * dashboard routes) read the two renderers and the limit through the seam
 * object below; initRoutes() runs after the components glob, so the seam
 * reads are call-time-safe.
 *
 * Free variables, all window globals resolved at call time: icon,
 * escapeHtml, i18n, store, api, showLoading, hideLoading, registerAction,
 * console, safeRender — app.js publishes window.safeRender (the host seam,
 * the one sanitizer a component must not duplicate). The two declared
 * resolutions: contentArea and pageTitle — stable DOM elements, resolved
 * here the way components/extensionCards.js resolves contentArea; the body
 * lines that read them stay verbatim.
 */
(() => {
	const contentArea = document.getElementById("content-area");
	const pageTitle = document.getElementById("page-title");

	// ── Dashboard ─────────────────────────────────────────────

	function renderDashboard(data) {
		const activities = data?.activities || [];
		const pagination = data?.pagination || {};
		const stats = data?.stats || {};
		const totalPages = pagination.total_pages || 1;
		const currentPage = pagination.current_page || 1;

		let html = `
            <div class="dashboard">
                <div class="dashboard-stats">
                    <a href="#/pages" class="stat-card stat-card-link">
                        <div class="stat-icon" style="color: var(--color-primary);">
                            ${icon("file-text", 24)}
                        </div>
                        <div class="stat-value">${stats.pages ?? "—"}</div>
                        <div class="stat-label">${escapeHtml(i18n.t("page.pages"))}</div>
                    </a>
                    <a href="#/collections" class="stat-card stat-card-link">
                        <div class="stat-icon" style="color: var(--color-info, #0ea5e9);">
                            ${icon("align-justify", 24)}
                        </div>
                        <div class="stat-value">${stats.entries ?? "—"}</div>
                        <div class="stat-label">${escapeHtml(i18n.t("collection.entries_link"))}</div>
                    </a>
                    <a href="#/files" class="stat-card stat-card-link">
                        <div class="stat-icon" style="color: var(--color-success);">
                            ${icon("monitor", 24)}
                        </div>
                        <div class="stat-value">${stats.files ?? "—"}</div>
                        <div class="stat-label">${escapeHtml(i18n.t("page.files"))}</div>
                    </a>
                    <a href="#/trash" class="stat-card stat-card-link">
                        <div class="stat-icon" style="color: var(--color-warning);">
                            ${icon("trash-2", 24)}
                        </div>
                        <div class="stat-value">${stats.trash ?? "—"}</div>
                        <div class="stat-label">${escapeHtml(i18n.t("stat.in_trash"))}</div>
                    </a>
                </div>

                <div class="dashboard-activity">
                    <div class="dashboard-activity-header">
                        <h3 data-i18n="heading.recent_activity">Recent Activity</h3>
                        ${totalPages > 1 ? `<span class="activity-page-info">${escapeHtml(i18n.t("dashboard.page_info", { current: currentPage, total: totalPages }))}</span>` : ""}
                    </div>`;

		if (activities.length === 0) {
			html += `
                    <div class="empty-state">
                        ${icon("clock", 48)}
                        <h3 data-i18n="heading.no_activity">No activity yet</h3>
                        <p data-i18n="heading.no_activity_desc">Activity will appear here as you make changes.</p>
                    </div>`;
		} else {
			html += '<div class="activity-list">';
			activities.forEach((a) => {
				const icon = getActivityIcon(a.type);
				html += `
                    <div class="activity-item">
                        <div class="activity-icon ${escapeHtml(a.type)}">${icon}</div>
                        <div class="activity-content">
                            <div class="activity-title">${escapeHtml(a.title)}</div>
                            <div class="activity-meta">
                                <span>${escapeHtml(a.description)}</span>
                                ${a.collection ? `<span class="activity-collection">${escapeHtml(a.collection)}</span>` : ""}
                            </div>
                        </div>
                        <div class="activity-time">
                            <span>${escapeHtml(a.timestampFormatted)}</span>
                            <span class="activity-user">${escapeHtml(a.user)}</span>
                        </div>
                    </div>`;
			});
			html += "</div>";

			if (totalPages > 1) {
				html += `<div class="dashboard-pagination">`;
				if (currentPage > 1) {
					html += `<button class="btn btn-sm btn-outline" data-action="loadDashboardPage" data-params='{"raw":"${currentPage - 1}"}'>← Previous</button>`;
				}
				html += `<span class="pagination-pages">`;
				for (let p = 1; p <= totalPages; p++) {
					html += `<button class="btn btn-sm ${p === currentPage ? "btn-primary" : "btn-outline"}" data-action="loadDashboardPage" data-params='{"raw":"${p}"}'>${p}</button>`;
				}
				html += `</span>`;
				if (currentPage < totalPages) {
					html += `<button class="btn btn-sm btn-outline" data-action="loadDashboardPage" data-params='{"raw":"${currentPage + 1}"}'>Next →</button>`;
				}
				html += `</div>`;
			}
		}

		html += `
                </div>
            </div>`;

		pageTitle.textContent = i18n.t("panel.dashboard");
		safeRender(contentArea, html);
	}

	// The dashboard shows a compact "recent activity" window (not the full log);
	// older entries stay reachable via the pagination below. Capping the page
	// size keeps the activity list from dominating the quick-action cards above.
	const DASHBOARD_ACTIVITY_LIMIT = 12;

	const loadDashboardPage = async (page) => {
		showLoading();
		try {
			const res = await api.getActivityLog(page, DASHBOARD_ACTIVITY_LIMIT);
			if (res.success) renderDashboard(res.data);
		} catch (err) {
			console.error("Dashboard error:", err);
		} finally {
			hideLoading();
		}
	};
	registerAction("loadDashboardPage", loadDashboardPage);

	function getActivityIcon(type) {
		switch (type) {
			case "revision":
				return icon("rotate-ccw", 18);
			case "trash":
				return icon("trash-2", 18);
			case "page":
				return icon("file-text", 18);
			default:
				return icon("circle", 18);
		}
	}

	// ── Collection Card Helper ───────────────────────────────

	function renderCollectionCard(col, options) {
		options = options || {};
		const name = col.name || col;
		const blueprint = col.blueprint || {};
		const entryCount = col.entryCount ?? null;
		const mode = options.mode || "collection";
		const coverage = options.coverage || null;
		const fieldCount = mode === "blueprint" ? Object.keys(blueprint).length || 0 : (blueprint.fieldCount || 0);
		const fieldCountKey = fieldCount === 1 ? "field.count_one" : "field.count_many";

		let metaHtml = "";
		if (entryCount !== null) {
			metaHtml += `
                        <div class="meta-item">
                            ${icon("file-text", 16)}
                            <span class="badge">${entryCount}</span>
                            <span data-i18n="${entryCount === 1 ? "collection.entry_singular" : "collection.entry_plural"}">${escapeHtml(i18n.t(entryCount === 1 ? "collection.entry_singular" : "collection.entry_plural"))}</span>
                        </div>`;
		}

		if (fieldCount > 0) {
			metaHtml += `
                        <div class="meta-item">
                            ${icon("table-2", 16)}
                            <span data-i18n="${fieldCountKey}" data-i18n-params='{"count":${fieldCount}}'>${escapeHtml(i18n.t(fieldCountKey, { count: fieldCount }))}</span>
                        </div>`;
		}

		if (mode === "blueprint") {
			return `
                    <div class="collection-card">
                        <div class="card-header">
                            <h3><a href="#/collections/${escapeHtml(name)}/blueprint" class="page-title-link">${escapeHtml(name)}</a></h3>
                            <div class="card-mgmt-actions">
                                ${
										store.can("collection.delete") && !store.isManaged()
										? `<button class="btn btn-danger btn-icon-action" data-action="deleteCollection" data-params='{"raw":"${escapeHtml(name)}"}' title="${escapeHtml(i18n.t("action.delete"))}" data-i18n-attr="title:action.delete">
                                    ${icon("trash-2", 14)}
                                </button>`
										: ""
									}
                            </div>
                        </div>
                        <div class="meta">${metaHtml}</div>
                        <div class="actions">
                            <a href="#/collections/${escapeHtml(name)}/blueprint" class="btn btn-sm btn-primary" data-i18n="blueprint.edit">${escapeHtml(i18n.t("blueprint.edit"))}</a>
                            <a href="#/collections/${escapeHtml(name)}" class="btn btn-sm btn-outline" data-i18n="collection.view_entries">${escapeHtml(i18n.t("collection.view_entries"))}</a>
                        </div>
                    </div>`;
		}

		const lastModified = col.lastModified ?? null;
		const template = col.template ?? null;

		// The directory exists but its _config.yml does not (C45). The card would
		// otherwise show the fallback schema (4 fields, no trash, never globals)
		// as if the collection had declared it. Repairing it is a save in the
		// collection settings or a create under the same name.
		if (col.configMissing) {
			metaHtml += `
                        <div class="meta-item">
                            <span class="badge badge-config-missing">${escapeHtml(i18n.t("collection.config_missing"))}</span>
                        </div>`;
		}

		if (lastModified) {
			const dateStr = new Date(lastModified * 1000).toLocaleDateString("en-US", {
				day: "numeric",
				month: "short",
				year: "numeric",
			});
			metaHtml += `
                        <div class="meta-item">
                            ${icon("clock", 16)}
                            <span>Updated ${dateStr}</span>
                        </div>`;
		}
		if (template) {
			metaHtml += `
                        <div class="meta-item">
                            ${icon("code-2", 16)}
                            <span class="template-badge">${escapeHtml(template)}</span>
                        </div>`;
		}
		return `
                    <div class="collection-card">
                        <div class="card-header">
                            <h3><a href="#/collections/${escapeHtml(name)}" class="page-title-link">${escapeHtml(name)}</a></h3>
                            <div class="card-mgmt-actions">
                                ${
																																	store.can("collection.edit") && !store.isManaged()
																																		? `
                                <button class="btn btn-outline btn-icon-action" data-action="showCollectionSettings" data-params='{"raw":"${escapeHtml(name)}"}' title="${escapeHtml(i18n.t("panel.settings"))}" data-i18n-attr="title:panel.settings">
                                    ${icon("settings", 14)}
                                </button>
                                <button class="btn btn-outline btn-icon-action" data-action="duplicateCollection" data-params='{"raw":"${escapeHtml(name)}"}' title="${escapeHtml(i18n.t("action.duplicate"))}" data-i18n-attr="title:action.duplicate">
                                    ${icon("copy", 14)}
                                </button>`
																																		: ""
																																}
                                ${
										store.can("collection.delete") && !store.isManaged()
										? `<button class="btn btn-danger btn-icon-action" data-action="deleteCollection" data-params='{"raw":"${escapeHtml(name)}"}' title="${escapeHtml(i18n.t("action.delete"))}" data-i18n-attr="title:action.delete">
                                    ${icon("trash-2", 14)}
                                </button>`
										: ""
									}
                            </div>
                        </div>
                    		<div class="meta">${metaHtml}</div>
                    		${
																							coverage
																								? `
                            <div class="translation-coverage-badge ${coverage.coverage_percent === 100 ? "level-complete" : coverage.coverage_percent >= 30 ? "level-warning" : "level-danger"}">
                                <span class="translation-coverage-icon">🌐</span>
                                <span class="translation-coverage-text" data-i18n="translation.percent_translated" data-i18n-params='{"pct":${coverage.coverage_percent}}'>${escapeHtml(i18n.t("translation.percent_translated", { pct: coverage.coverage_percent }))}</span>
                            </div>`
																								: ""
																						}
                        <div class="actions">
                            <a href="#/collections/${escapeHtml(name)}" class="btn btn-sm btn-outline" data-i18n="collection.entries_link">${escapeHtml(i18n.t("collection.entries_link"))}</a>
                            ${store.can("entry.create") && !col.isGlobals ? `<a href="#/collections/${escapeHtml(name)}/entries/new" class="btn btn-sm btn-primary" data-i18n="collection.new_entry">${escapeHtml(i18n.t("collection.new_entry"))}</a>` : ""}
                        </div>
                    </div>`;
	}

	// The seam object for the ctx factories (app.js reads it at
	// initRoutes() time — after this component loads). The action needs no
	// row: registerAction is the registry.
	window.DashboardViews = {
		renderDashboard,
		renderCollectionCard,
		DASHBOARD_ACTIVITY_LIMIT,
	};
})();
