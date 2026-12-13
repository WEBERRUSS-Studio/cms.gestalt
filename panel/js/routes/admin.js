/**
 * The admin route module (QUALITY-02, route wave, task #10).
 *
 * Moved verbatim out of the app.js IIFE on 2026-12-06: the three
 * contiguous management views — /blueprints (old 623-661), /users
 * (662-715), /api-tokens (716-768) — plus the /change-password
 * registration from the initRoutes() tail (re-indented by one tab —
 * whitespace only). It maps straight to window.renderChangePasswordPage,
 * evaluated at registration time exactly as before.
 * 
 * Seam: renderCollectionCard stays in app.js — the collections grid uses
 * it too — and arrives injected; window.renderTokenTable and
 * window.renderChangePasswordPage stay bare window globals.
 * 
 * Characterized by tests/panelAdminRoutes.test.js, written against this
 * seam before the move.
 */

export function register(router, ctx) {
	const {
		store,
		i18n,
		escapeHtml,
		icon,
		safeText,
		safeRender,
		pageTitle,
		contentArea,
		setActiveNav,
		setBreadcrumbs,
		showLoading,
		hideLoading,
		renderCollectionCard,
	} = ctx;

	// ── Blueprints Overview Route ──────────────────────────────

	router.register("/blueprints", async () => {
		if (!store.can("collection.edit")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			safeText(contentArea, i18n.t("page.access_denied") + ".", "text-center");
			return;
		}

		setActiveNav("blueprints");
		pageTitle.textContent = i18n.t("page.blueprints");
		setBreadcrumbs([]);
		await store.loadCollections();

		const collections = store.get("collections") || [];

		let html = `
            <div class="page-list-header">
                <h3 data-i18n="heading.all_blueprints" data-i18n-params='{"count":${collections.length}}'>${escapeHtml(i18n.t("heading.all_blueprints", { count: collections.length }))}</h3>
                ${store.can("collection.create") && !store.isManaged() ? `<button class="btn btn-primary" data-action="showCreateCollectionModal">${escapeHtml(i18n.t("blueprint.new_blueprint"))}</button>` : ""}
            </div>
            <div class="collection-grid">`;

		if (collections.length === 0) {
			html += `
                <div class="empty-state">
                    ${icon("align-justify", 48)}
                    <h3 data-i18n="heading.no_blueprints">No blueprints found</h3>
                    <p data-i18n="heading.no_blueprints_desc">Create a collection to get a blueprint editor.</p>
                    ${store.can("collection.create") && !store.isManaged() ? `<button class="btn btn-primary" data-action="showCreateCollectionModal">${escapeHtml(i18n.t("blueprint.new_blueprint"))}</button>` : ""}
                </div>`;
		} else {
			collections.forEach((col) => {
				html += renderCollectionCard(col, { mode: "blueprint" });
			});
		}

		html += "</div>";
		safeRender(contentArea, html);
	});

	router.register("/users", async () => {
		if (!store.can("user.manage")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			safeText(contentArea, i18n.t("page.access_denied") + ".", "text-center");
			return;
		}
		setActiveNav("users");
		pageTitle.textContent = i18n.t("page.users");
		setBreadcrumbs([]);
		await store.loadUsers();

		const users = store.get("users") || [];

		let html = `
            <div class="page-list-header">
                <h3 data-i18n="heading.all_users" data-i18n-params='{"count":${users.length}}'>${escapeHtml(i18n.t("heading.all_users", { count: users.length }))}</h3>
                <button class="btn btn-primary" data-action="showCreateUserModal">${escapeHtml(i18n.t("users.new"))}</button>
            </div>
            <div class="table-scroll-wrapper">
            <table class="page-table">
                <thead>
                    <tr>
                        <th>${escapeHtml(i18n.t("login.username"))}</th>
                        <th>${escapeHtml(i18n.t("table.role"))}</th>
                        <th>${escapeHtml(i18n.t("table.actions"))}</th>
                    </tr>
                </thead>
                <tbody>`;

		if (users.length === 0) {
			html += `<tr><td colspan="3" class="text-center">${escapeHtml(i18n.t("users.none"))}</td></tr>`;
		} else {
			users.forEach((user) => {
				const username = user.username || user;
				const role = user.role || "user";
				const roleBadge = `<span class="role-badge role-${escapeHtml(role)}">${escapeHtml(role)}</span>`;
				html += `
                    <tr>
                        <td>${escapeHtml(username)}</td>
                        <td>${roleBadge}</td>
                        <td>
                            <div class="page-actions">
                                <button class="btn btn-sm btn-outline" data-action="showEditUserModal" data-params='{"username":"${escapeHtml(username)}","role":"${escapeHtml(role)}"}'>${escapeHtml(i18n.t("action.edit"))}</button>
                                <button class="btn btn-sm btn-danger" data-action="deleteUserConfirm" data-params='{"raw":"${escapeHtml(username)}"}'>${escapeHtml(i18n.t("action.delete"))}</button>
                            </div>
                        </td>
                    </tr>`;
			});
		}

		html += `</tbody></table></div>`;
		safeRender(contentArea, html);
	});

	router.register("/api-tokens", async () => {
		if (!store.can("user.manage")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			safeText(contentArea, i18n.t("page.access_denied") + ".", "text-center");
			return;
		}

		setActiveNav("api-tokens");
		pageTitle.textContent = i18n.t("page.api_tokens");
		setBreadcrumbs([]);
		// E4: gleiche Struktur wie uebrige Listen (page-list-header mit Geist-h3
		// + ein Create-Button), dazu Einleitung und ein Leerzustand im selben
		// data-list-Container wie die Tabelle (kein drittes Layout, kein
		// doppelter Primary-Button).
		contentArea.innerHTML = `
		<div class="page-list-header">
			<h3 id="token-list-header">${escapeHtml(i18n.t("heading.all_api_tokens", { count: 0 }))}</h3>
			<button class="btn btn-outline" data-action="router.navigate" data-params='{"url":"/mcp-activity"}'>${escapeHtml(i18n.t("token.mcp_activity_link"))}</button>
			<button class="btn btn-primary" data-action="showCreateTokenModal">${i18n.t("action.create")}</button>
		</div>
		<p class="page-intro">${escapeHtml(i18n.t("token.intro"))}</p>
		<div id="api-token-list" class="data-list" style="display:none">
			<div id="token-empty" class="empty-state" style="display:none">
				<h2>${i18n.t("token.no_tokens")}</h2>
				<p>${i18n.t("token.empty_hint")}</p>
			</div>
			<table class="data-table">
				<thead><tr>
					<th>${i18n.t("token.name")}</th>
					<th>${i18n.t("token.permissions")}</th>
					<th>${i18n.t("token.user")}</th>
					<th>${i18n.t("token.created")}</th>
					<th>${i18n.t("token.expires")}</th>
					<th>${i18n.t("token.last_used")}</th>
					<th>${i18n.t("table.actions")}</th>
				</tr></thead>
				<tbody id="token-tbody"></tbody>
			</table>
		</div>`;

		showLoading();
		try {
			await store.loadApiTokens();
		} catch (err) {
			hideLoading();
			safeText(
				contentArea,
				i18n.t("token.failed_load") + " (" + escapeHtml(err.message) + ")",
				"text-center",
			);
			return;
		}
		hideLoading();
		window.renderTokenTable();
	});

	// MCP-06 — the activity view: the MCP-05 audit records (catalog §8),
	// filterable by actor/tool. The skeleton lives here; the renderer and
	// the filter action ship in components/mcpActivity.js (the route module
	// stays render-and-load, the way the token table's renderer does).
	router.register("/mcp-activity", async () => {
		if (!store.can("user.manage")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			safeText(contentArea, i18n.t("page.access_denied") + ".", "text-center");
			return;
		}

		setActiveNav("mcp-activity");
		pageTitle.textContent = i18n.t("page.mcp_activity");
		setBreadcrumbs([]);
		contentArea.innerHTML = `
		<div class="page-list-header">
			<h3>${escapeHtml(i18n.t("heading.mcp_activity"))}</h3>
			<button class="btn btn-outline" data-action="router.navigate" data-params='{"url":"/api-tokens"}'>${escapeHtml(i18n.t("action.back"))}</button>
		</div>
		<p class="page-intro">${escapeHtml(i18n.t("mcp_activity.intro"))}</p>
		<div class="form-row">
			<div class="form-field">
				<label for="mcp-activity-actor">${i18n.t("mcp_activity.filter_actor")}</label>
				<input type="text" id="mcp-activity-actor" placeholder="${escapeHtml(i18n.t("mcp_activity.filter_actor_placeholder"))}">
			</div>
			<div class="form-field">
				<label for="mcp-activity-tool">${i18n.t("mcp_activity.filter_tool")}</label>
				<input type="text" id="mcp-activity-tool" placeholder="${escapeHtml(i18n.t("mcp_activity.filter_tool_placeholder"))}">
			</div>
			<div class="form-field">
				<label>&nbsp;</label>
				<button class="btn btn-primary" data-action="applyMcpActivityFilter">${i18n.t("action.filter")}</button>
			</div>
		</div>
		<p class="hint" id="mcp-activity-count"></p>
		<div id="mcp-activity-list" class="data-list" style="display:none">
			<div id="mcp-activity-empty" class="empty-state" style="display:none">
				<h2>${i18n.t("mcp_activity.empty")}</h2>
				<p>${i18n.t("mcp_activity.empty_hint")}</p>
			</div>
			<table class="data-table">
				<thead><tr>
					<th>${i18n.t("mcp_activity.col_time")}</th>
					<th>${i18n.t("mcp_activity.col_actor")}</th>
					<th>${i18n.t("mcp_activity.col_tool")}</th>
					<th>${i18n.t("mcp_activity.col_target")}</th>
					<th>${i18n.t("mcp_activity.col_result")}</th>
				</tr></thead>
				<tbody id="mcp-activity-tbody"></tbody>
			</table>
		</div>`;

		showLoading();
		try {
			await store.loadMcpActivity({});
		} catch (err) {
			hideLoading();
			safeText(
				contentArea,
				i18n.t("mcp_activity.failed_load") + " (" + escapeHtml(err.message) + ")",
				"text-center",
			);
			return;
		}
		hideLoading();
		window.renderMcpActivityTable();
	});

	router.register("/change-password", window.renderChangePasswordPage);
}
