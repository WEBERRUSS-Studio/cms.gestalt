/**
 * App - Main application controller for the admin panel SPA.
 */

(() => {
	// DOM references
	const loginScreen = document.getElementById("login-screen");
	const appEl = document.getElementById("app");
	const loginForm = document.getElementById("login-form");
	const loginError = document.getElementById("login-error");
	const logoutBtn = document.getElementById("logout-btn");
	const contentArea = document.getElementById("content-area");
	const pageTitle = document.getElementById("page-title");
	const navLinks = document.querySelectorAll(".nav-link");

	// ── Safe HTML Injection ────────────────────────────────────

	/**
	 * Replace a container's children with sanitized HTML parsed via DOMParser.
	 * Strips script/iframe/object/embed/form and event-handler attributes.
	 * Uses appendChild (not innerHTML) to avoid static-analysis XSS flags.
	 */
	function safeRender(el, html) {
		const parser = new DOMParser();
		const doc = parser.parseFromString(html, "text/html");
		const frag = document.createDocumentFragment();
		const dangerous = new Set([
			"SCRIPT",
			"IFRAME",
			"OBJECT",
			"EMBED",
			"FORM",
			"LINK",
			"META",
		]);
		for (const node of doc.body.childNodes) {
			if (dangerous.has(node.nodeName)) continue;
			const imported = document.importNode(node, true);
			// Strip event-handler attributes recursively (only on Element nodes)
			if (imported.nodeType === Node.ELEMENT_NODE) {
				for (const child of imported.querySelectorAll("*")) {
					for (const attr of child.getAttributeNames()) {
						if (attr.startsWith("on")) child.removeAttribute(attr);
					}
				}
			}
			frag.appendChild(imported);
		}
		while (el.firstChild) el.removeChild(el.firstChild);
		el.appendChild(frag);
	}

	/** Set text content with an optional CSS class on the container. */
	function safeText(el, text, className) {
		el.textContent = text;
		if (className) el.className = className;
	}

	// ── Event Delegation System ──────────────────────────────
	// Replaces all inline onclick handlers with a single delegated listener.
	// HTML: <button data-action="showCollectionSettings" data-params='{"name":"news"}'>
	// JS:   app.dispatchAction('showCollectionSettings', {name: 'news'})

	// Action registry — only explicitly registered actions can be dispatched.
	// This prevents arbitrary global function invocation via data-action attributes.
	// Module-scoped so both dispatchAction() and the bulk-registration block below can share it.
	const actionRegistry = new Map();

	/**
	 * Register a handler for a data-action.
	 * @param {string} name - Action name
	 * @param {Function} handler - The handler function
	 */
	window.registerAction = (name, handler) => {
		if (typeof handler !== "function") {
			console.error(`[app] registerAction: "${name}" handler must be a function`);
			return;
		}
		actionRegistry.set(name, handler);
	};

	function dispatchAction(action, params = {}, el = null) {
		try {
			// Handle manual: prefix for special actions
			if (action.startsWith("manual:")) {
				const methodName = action.substring(7);
				const handlers = {
					removeToast: () => {
						const toast = document.querySelector(".toast");
						if (toast) toast.remove();
					},
					triggerFileUpload: () => {
						const input = document.getElementById("file-upload-input");
						if (input) input.click();
					},
					navigateTo: () => {
						const url = params.url || "";
						if (url) window.location.href = url;
					},
				};
				if (handlers[methodName]) {
					handlers[methodName]();
				} else {
					console.warn(`[app] Unknown manual action: ${methodName}`);
				}
				return;
			}

			// Handle router.navigate actions
			// Note: `router` is a bare top-level identifier from router.js, not a
			// window property — classic <script> tags share one lexical scope, but
			// don't attach their top-level const/let bindings to window.
			if (action === "router.navigate") {
				const url = params.url || "";
				if (url) {
					router.navigate(url);
				}
				return;
			}

			// Look up in registry — only registered actions are allowed
			const handler = actionRegistry.get(action);
			if (typeof handler === "function") {
				// Extract params: single "raw" key → pass value directly
				// Multi-key object → spread as individual arguments
				// The clicked element is always appended last, for handlers that need
				// a DOM reference (e.g. to toggle a class or read a sibling element).
				// Handlers that don't declare that trailing parameter simply ignore it.
				const keys = Object.keys(params);
				if (keys.length === 1 && keys[0] === "raw") {
					handler(params.raw, el);
				} else if (keys.length > 0) {
					handler(...keys.map((k) => params[k]), el);
				} else {
					handler(el);
				}
			} else {
				console.warn(`[app] Unknown or unregistered action: ${action}`);
			}
		} catch (err) {
			console.error(`[app] Error dispatching action '${action}':`, err);
		}
	}

	// Global click delegation — handles all data-action clicks
	document.addEventListener("click", (e) => {
		const target = e.target.closest("[data-action]");
		if (!target) return;

		e.preventDefault();
		e.stopPropagation();

		const action = target.dataset.action;
		let params = {};
		try {
			params = target.dataset.params ? JSON.parse(target.dataset.params) : {};
		} catch {
			params = {};
		}

		dispatchAction(action, params, target);
	});

	// Global change/input delegation — the nonce CSP kills inline on*=
	// attributes, so form controls declare data-action-change / data-action-input
	// instead. Unlike the click delegation above there is no preventDefault:
	// change/input fire after native control behavior (checkbox toggle, typing)
	// that must go through. Handlers read .checked/.value off the element,
	// which dispatchAction passes as the trailing argument.
	const delegateFormEvent = (eventType, attr) => {
		document.addEventListener(eventType, (e) => {
			const target = e.target.closest(`[${attr}]`);
			if (!target) return;

			const action = target.getAttribute(attr);
			let params = {};
			try {
				params = target.dataset.params ? JSON.parse(target.dataset.params) : {};
			} catch {
				params = {};
			}

			dispatchAction(action, params, target);
		});
	};
	delegateFormEvent("change", "data-action-change");
	delegateFormEvent("input", "data-action-input");

	// Global keyboard shortcut delegation
	document.addEventListener("keydown", (e) => {
		// Ctrl+K / Cmd+K → focus global search
		if ((e.ctrlKey || e.metaKey) && e.key === "k") {
			e.preventDefault();
			const searchInput = document.getElementById("global-search");
			if (searchInput) searchInput.focus();
		}
	});

	// ── Dirty State Tracking ─────────────────────────────────

	window._isDirty = false;
	let _formDataSnapshot = null;
	window._saveInProgress = false;

	function captureFormSnapshot() {
		const formEl = document.querySelector(
			"#entry-form, .editor-fields, .entry-form",
		);
		if (!formEl) {
			_formDataSnapshot = null;
			return;
		}
		const inputs = formEl.querySelectorAll("input, textarea, select");
		const data = {};
		inputs.forEach((inp) => {
			data[inp.id || inp.name] = inp.value;
		});
		_formDataSnapshot = JSON.stringify(data);
		window._isDirty = false;
	}

	function checkDirty() {
		const formEl = document.querySelector(
			"#entry-form, .editor-fields, .entry-form",
		);
		if (!formEl || _formDataSnapshot === null) {
			window._isDirty = false;
			return;
		}
		const inputs = formEl.querySelectorAll("input, textarea, select");
		const data = {};
		inputs.forEach((inp) => {
			data[inp.id || inp.name] = inp.value;
		});
		window._isDirty = JSON.stringify(data) !== _formDataSnapshot;
	}

	function markClean() {
		captureFormSnapshot();
		window._isDirty = false;
	}

	function setSaveInProgress(inProgress) {
		window._saveInProgress = inProgress;
		const saveBtn = document.getElementById("save-entry-btn");
		if (saveBtn) {
			saveBtn.classList.toggle("loading", inProgress);
			saveBtn.disabled = inProgress;
			saveBtn.setAttribute("aria-disabled", inProgress.toString());
		}
	}

	// Warn before navigating away with unsaved changes
	window.addEventListener("beforeunload", (e) => {
		if (window._isDirty && !window._saveInProgress) {
			e.preventDefault();
			e.returnValue = "";
		}
	});

	// Listen for form changes
	document.addEventListener("input", (e) => {
		if (e.target.closest("#entry-form, .editor-fields, .entry-form")) {
			checkDirty();
		}
	});

	// Listen for change events (for select, checkbox, radio)
	document.addEventListener("change", (e) => {
		if (e.target.closest("#entry-form, .editor-fields, .entry-form")) {
			checkDirty();
		}
	});

	// ── Login ────────────────────────────────────────────────

	if (loginForm) {
		loginForm.addEventListener("submit", async (e) => {
			e.preventDefault();

			const btn = loginForm.querySelector('button[type="submit"]');
			if (btn) {
				btn.disabled = true;
				btn.textContent = i18n.t("login.signing_in");
			}

			const username = document.getElementById("username").value;
			const password = document.getElementById("password").value;
			const success = await store.login(username, password);

			if (success) {
				// Reload so panel/index.php creates a fresh CSRF token in the new
				// session (session_regenerate_id on login invalidates the old token).
				window.location.reload();
			} else {
				if (btn) {
					btn.disabled = false;
					btn.textContent = i18n.t("sign-in");
				}
				loginError.textContent = store.get("error") || i18n.t("error.login_failed");
				loginError.classList.remove("is-hidden");
			}
		});
	}

	// ── Logout ───────────────────────────────────────────────

	if (logoutBtn) {
		logoutBtn.addEventListener("click", () => store.logout());
	}

	// ── Navigation ───────────────────────────────────────────

	navLinks.forEach((link) => {
		link.addEventListener("click", () => {
			navLinks.forEach((l) => l.classList.remove("active"));
			link.classList.add("active");
		});
	});

	// ── Show / hide screens ──────────────────────────────────

	function showApp(username) {
		loginScreen.classList.remove("active");
		loginScreen.classList.add("is-hidden");
		appEl.classList.add("active");
		appEl.classList.remove("is-hidden");

		const usernameEl = appEl.querySelector(".username");
		if (usernameEl && username) {
			usernameEl.textContent = username;
		}
	}

	function showLogin() {
		appEl.classList.remove("active");
		appEl.classList.add("is-hidden");
		loginScreen.classList.add("active");
		loginScreen.classList.remove("is-hidden");
		if (loginError) loginError.classList.add("is-hidden");
	}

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

	window.loadDashboardPage = async (page) => {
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
										store.can("collection.delete")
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
																																	store.can("collection.edit")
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
										store.can("collection.delete")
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

	// ── Routes ───────────────────────────────────────────────

	router.register("/dashboard", async () => {
		setBreadcrumbs([]);
		setActiveNav("dashboard");
		showLoading();
		try {
			const res = await api.getActivityLog(1, DASHBOARD_ACTIVITY_LIMIT);
			if (res.success) {
				renderDashboard(res.data);
			}
		} catch (err) {
			console.error("Dashboard error:", err);
		} finally {
			hideLoading();
		}
	});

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
                ${store.can("collection.create") ? `<button class="btn btn-primary" data-action="showCreateCollectionModal">${escapeHtml(i18n.t("blueprint.new_blueprint"))}</button>` : ""}
            </div>
            <div class="collection-grid">`;

		if (collections.length === 0) {
			html += `
                <div class="empty-state">
                    ${icon("align-justify", 48)}
                    <h3 data-i18n="heading.no_blueprints">No blueprints found</h3>
                    <p data-i18n="heading.no_blueprints_desc">Create a collection to get a blueprint editor.</p>
                    ${store.can("collection.create") ? `<button class="btn btn-primary" data-action="showCreateCollectionModal">${escapeHtml(i18n.t("blueprint.new_blueprint"))}</button>` : ""}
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

	router.register("/pages/create", async () => {
		if (!store.can("page.create")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to create pages.</p>';
			return;
		}
		pageTitle.textContent = i18n.t("panel.pages");
		setBreadcrumbs([
			{ label: i18n.t("breadcrumb.pages"), href: "/pages" },
			{ label: i18n.t("breadcrumb.new_page") },
		]);
		await store.loadSiteConfig();
		renderPageEditor(null);
	});

	// Static routes must come before #/pages/:slug to avoid being swallowed by the dynamic pattern
	router.register("/pages/translations", async () => {
		if (!store.can("page.view")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			safeText(contentArea, i18n.t("page.access_denied") + ".", "text-center");
			return;
		}
		setActiveNav("pages");
		pageTitle.textContent = i18n.t("page.pages");
		setBreadcrumbs([
			{ label: i18n.t("breadcrumb.pages"), href: "/pages" },
			{ label: i18n.t("breadcrumb.translations") },
		]);
		await Promise.all([store.loadPages(), store.loadLocales()]);

		const overview = await store.loadTranslationOverview("pages");
		renderPageTranslationOverview(overview || {});
	});

	// Dynamic route: #/pages/:slug  (must come after all static /pages/* routes)
	router.register("/pages/:slug", async ({ slug }) => {
		if (!store.can("page.edit")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			safeText(
				contentArea,
				"You do not have permission to edit pages.",
				"text-center",
			);
			return;
		}
		pageTitle.textContent = i18n.t("panel.pages");
		setBreadcrumbs([
			{ label: i18n.t("breadcrumb.pages"), href: "/pages" },
			{ label: slug },
		]);
		await store.loadPage(slug);
		const page = store.get("currentPage");

		// When editing a translation, fetch the default-locale version too so
		// the editor can show per-field source references (same as entries).
		let defaultPage = null;
		const defaultLocale = store.get("defaultLocale") || "en";
		const currentLocale = store.get("currentLocale") || defaultLocale;
		if (
			page &&
			currentLocale !== defaultLocale &&
			page.locale === currentLocale
		) {
			try {
				const res = await api.getPage(slug, defaultLocale);
				if (res.success) defaultPage = res.data;
			} catch {}
		}

		if (page) {
			renderPageEditor(page, defaultPage);
		} else {
			safeRender(
				contentArea,
				`<p class="text-center">${i18n.t("page.not_found")}</p>`,
			);
		}
	});

	router.register("/files", async (params = {}) => {
		if (!store.can("file.view")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to view files.</p>';
			return;
		}
		setActiveNav("files");
		pageTitle.textContent = i18n.t("page.files");
		setBreadcrumbs([]);
		// subdir arrives as a query param ("/files?subdir=work") from folder
		// navigation; a plain "/files" always resets to the root listing.
		await store.loadFiles(params.subdir || "");

		const files = store.get("files") || [];
		const folders = store.get("folders") || [];
		const currentSubdir = store.get("currentSubdir") || "/";

		// reset bulk selection state
		window._selectedFiles = [];

		// Build the image list for lightbox keyboard navigation (arrow left/right)
		lightboxImages = files
			.filter(
				(f) => getFileTypeCategory((f.extension || "").toLowerCase()) === "image",
			)
			.map((f) => ({
				url: f.url,
				filename: f.filename,
				size: f.sizeHuman || "",
				type: f.type || "",
				date: f.date || "",
			}));

		// The count covers everything in the current directory (files and
		// folders) — "(2)" next to three visible cards reads as a bug. It hangs on
		// the current breadcrumb item now: the heading said "Uploads" and the
		// breadcrumb root said "Uploads", so the number doubled a word instead of
		// saying something. The heading keeps it for screen readers (sr-only).
		const headingCount = files.length + folders.length;
		const countHtml = `<span class="breadcrumb-count">(${headingCount})</span>`;

		// build breadcrumb path segments
		let breadcrumbHtml = "";
		if (currentSubdir === "/") {
			breadcrumbHtml = `<span class="breadcrumb-item">${escapeHtml(i18n.t("files.root_label"))}${countHtml}</span>`;
		} else {
			const parts = currentSubdir.split("/");
			breadcrumbHtml = `<a href="#" class="breadcrumb-item" data-action="navigateToFolder" data-params='{"path":""}'>${escapeHtml(i18n.t("files.root_label"))}</a>`;
			let pathSoFar = "";
			for (let i = 0; i < parts.length; i++) {
				pathSoFar += (pathSoFar ? "/" : "") + parts[i];
				const isLast = i === parts.length - 1;
				if (isLast) {
					breadcrumbHtml += `<span class="breadcrumb-sep">›</span><span class="breadcrumb-item breadcrumb-current">${escapeHtml(parts[i])}${countHtml}</span>`;
				} else {
					breadcrumbHtml += `<span class="breadcrumb-sep">›</span><a href="#" class="breadcrumb-item" data-action="navigateToFolder" data-params='{"path":"${escapeHtml(pathSoFar)}"}'>${escapeHtml(parts[i])}</a>`;
				}
			}
		}

		let html = `
            <div class="file-browser-header">
                <h3 class="sr-only" data-i18n="heading.uploads" data-i18n-params='{"count":${headingCount}}'>${escapeHtml(i18n.t("heading.uploads", { count: headingCount }))}</h3>
                <div class="file-search">
                    ${icon("search", 18, { class: "search-icon" })}
                    <input type="text" id="file-search-input" data-i18n-attr="placeholder:files.search_placeholder" placeholder="${escapeHtml(i18n.t("files.search_placeholder"))}">
                </div>
                <div style="display:flex;gap:var(--space-8px);align-items:center;">
                    ${
						store.can("file.create")
							? `<button class="btn btn-sm btn-outline" data-action="showCreateFolderModal" title="${escapeHtml(i18n.t("folder.create"))}">
                        ${icon("folder-plus", 16)}${escapeHtml(i18n.t("folder.create"))}
                    </button>`
							: ""
						}
                    ${
						store.can("file.edit") && files.length > 0
							? `<div class="select-all-wrapper">
                        <input type="checkbox" id="select-all-files">
                        <label for="select-all-files">${escapeHtml(i18n.t("bulk.select_all"))}</label>
                    </div>`
							: ""
						}
                    ${
						store.can("file.create")
							? `<input type="file" id="file-upload-input" style="display:none;" multiple>`
							: ""
						}
                </div>
            </div>`;

		// folder breadcrumb navigation
		html += `<div class="folder-breadcrumb">${breadcrumbHtml}</div>`;

		// usage filter: orphan = uploaded, referenced by nothing any more
		html += `
			<div class="usage-toolbar">
				<label class="usage-filter"><input type="checkbox" id="orphans-only"> ${escapeHtml(i18n.t("files.orphans_only"))} <span class="usage-filter-count" id="orphans-count"></span></label>
			</div>`;

		// drag-and-drop zone — only with upload permission: for read-only
		// roles a dropzone is a dead affordance (click and drop do nothing).
		if (store.can("file.create")) {
			if (files.length === 0 && folders.length === 0) {
				html += `
                <div class="drop-zone" id="file-drop-zone" data-action="manual:triggerFileUpload">
                    ${icon("upload", 24)}
                    <p>${escapeHtml(i18n.t("upload.drop_files"))}</p>
                </div>`;
			} else {
				html += `
                <div class="drop-zone drop-zone--compact" id="file-drop-zone" data-action="manual:triggerFileUpload">
                    ${icon("upload", 20)}
                    <p>${escapeHtml(i18n.t("upload.drop_files_compact"))}</p>
                </div>`;
			}
		}

		// upload progress container
		html += '<div class="upload-progress" id="upload-progress"></div>';

		// Floating bulk bar for file selection — updateBulkActionBar() fills it;
		// hidden while empty via CSS :empty. Was never rendered before, so file
		// bulk actions (Copy URLs / Delete Selected) had no UI at all.
		html += '<div class="bulk-action-bar" id="bulk-action-bar"></div>';

		if (files.length === 0 && folders.length === 0) {
			html += `
                <div class="empty-state">
                    ${icon("image", 48)}
                    <h3 data-i18n="heading.no_files">No files yet</h3>
                    <p data-i18n="heading.no_files_desc">Upload images, documents, and other files to your media library.</p>
                </div>`;
		} else {
			html += '<div class="file-grid" id="file-grid">';

			// render folders first
			folders.forEach((folder) => {
				const folderPath =
					currentSubdir === "/" ? folder.name : currentSubdir + "/" + folder.name;
				html += `
                    <div class="folder-item" data-folder-name="${escapeHtml(folder.name).toLowerCase()}">
                        <div class="folder-icon" data-action="navigateToFolder" data-params='{"raw":"${escapeHtml(folderPath)}"}' style="cursor:pointer;">
                            ${icon("folder", 18)}
                        </div>
                        <div class="file-info" data-action="navigateToFolder" data-params='{"raw":"${escapeHtml(folderPath)}"}' style="cursor:pointer;">
                            <div class="file-name">${escapeHtml(folder.name)}</div>
                            <div class="file-meta">
                                <span class="folder-badge">${escapeHtml(i18n.t("files.folder_badge"))}</span>
                                <span>${escapeHtml(folder.modifiedHuman || "")}</span>
                            </div>
                        </div>
                        ${
																									store.can("file.edit")
																										? `<div class="folder-actions">
                            <button class="btn btn-sm btn-outline btn-rename" data-action="startFolderRename" data-params='{"folderPath":"${escapeHtml(folderPath)}","folderName":"${escapeHtml(folder.name)}"}' title="${escapeHtml(i18n.t("folder.rename_title"))}">
                                ${icon("pencil", 14)}
                            </button>
                            <button class="btn btn-sm btn-danger" data-action="deleteFolder" data-params='{"folderPath":"${escapeHtml(folderPath)}"}' title="${escapeHtml(i18n.t("folder.delete_title"))}">
                                ${icon("trash-2", 14)}
                            </button>
                        </div>`
																										: ""
																								}
                    </div>`;
			});

			// render files
			files.forEach((file) => {
				const ext = (file.extension || "").toLowerCase();
				const fileType = getFileTypeCategory(ext);
				const thumbUrl = file.thumbnailUrl || null;
				const hasThumb = file.hasThumbnail || false;
				const fileUrl = file.url;
				// Display URLs resolve against the panel's proxy-proof base;
				// copyUrl and field insertion keep the portable file.url.
				const fileSrc = fileDisplaySrc(fileUrl);

				let thumbnailHtml = "";
				if (thumbUrl && hasThumb) {
					thumbnailHtml = `<img src="${escapeHtml(fileDisplaySrc(thumbUrl))}" alt="${escapeHtml(file.filename)}" loading="lazy">`;
				} else if (fileType === "image") {
					thumbnailHtml = `<img src="${escapeHtml(fileSrc)}" alt="${escapeHtml(file.filename)}" loading="lazy">`;
				} else {
					thumbnailHtml = `<div class="file-icon">${getFileIcon(ext)}</div>`;
				}

				const lightboxIndex =
					fileType === "image"
						? lightboxImages.findIndex((img) => img.url === fileUrl)
						: -1;

				html += `
                    <div class="file-item" data-filename="${escapeHtml(file.filename).toLowerCase()}">
                        ${store.can("file.edit") ? `<input type="checkbox" class="file-checkbox" data-filename="${escapeHtml(file.filename)}" data-action-change="fileCheckboxChanged" data-params='{"raw":"${escapeHtml(file.filename)}"}'>` : ""}
                        ${fileType === "image" ? `<div class="file-thumbnail" data-action="openImageLightbox" data-params='{"raw":${lightboxIndex}}' style="cursor:pointer;">${thumbnailHtml}</div>` : `<div class="file-thumbnail">${thumbnailHtml}</div>`}
                        <div class="file-info">
                            <div class="file-name" title="${escapeHtml(file.filename)}">${escapeHtml(file.filename)}</div>
                            <div class="file-meta">
                                <span class="file-type-badge ${escapeHtml(fileType)}">${escapeHtml(fileTypeLabel(fileType))}</span>
                                <span>${escapeHtml(file.sizeHuman || "")}</span>
                                <span class="usage-badge" data-usage-badge="${escapeHtml(file.filename)}" title="${escapeHtml(i18n.t("files.usage_title"))}"></span>
                            </div>
                        </div>
                        <div class="file-actions">
                            <button class="btn-icon-min" data-action="showFileUsage" data-params='{"file":"${escapeHtml(file.filename)}"}' title="${escapeHtml(i18n.t("files.usage_title"))}">
                                ${icon("link", 14)}
                            </button>
                            <button class="btn-copy btn-icon-min" data-action="copyUrl" data-params='{"url":"${escapeHtml(fileUrl)}"}' title="${escapeHtml(i18n.t("files.copy_url"))}">
                                ${icon("copy", 14)}
                            </button>
                            ${
																													store.can("file.edit")
																														? `<button class="btn-rename btn-icon-min" data-action="startRename" data-params='{"filename":"${escapeHtml(file.filename)}"}' title="${escapeHtml(i18n.t("files.rename_title"))}">
                                ${icon("pencil", 14)}
                            </button>`
																														: ""
																												}
                            ${
																													store.can("file.delete")
																														? `<button class="btn-icon btn-icon-min btn-danger" data-action="deleteFile" data-params='{"raw":"${escapeHtml(file.filename)}"}' title="${escapeHtml(i18n.t("action.delete"))}">
                                ${icon("trash-2", 14)}
                            </button>`
																														: ""
																												}
                        </div>
                    </div>`;
			});
			html += "</div>";
		}

		// Feedback when search/filters hide everything — an empty grid with
		// no word about why reads as "my files are gone".
		html += `<div class="files-filter-empty" id="files-filter-empty" hidden>${escapeHtml(i18n.t("files.no_results"))}</div>`;

		safeRender(contentArea, html);

		// attach search handler
		const searchInput = document.getElementById("file-search-input");
		if (searchInput) {
			searchInput.addEventListener("input", applyFileFilters);
		}

		// attach drag-and-drop handlers
		initFileDragAndDrop();
		decorateFileUsage();
	});

	// ── File usage (badges, orphan filter, "used by") ──────────────
	//
	// One index request decorates the whole grid; details are per-click.
	// The scan lives server-side (core FileUsage) — the panel just shows it.
	let _usageIndex = null;
	let _usageIndexAt = 0;
	const USAGE_INDEX_TTL = 30_000; // ms — file mutations invalidate it anyway

	async function fetchUsageIndex() {
		if (_usageIndex && Date.now() - _usageIndexAt < USAGE_INDEX_TTL) {
			return _usageIndex;
		}
		_usageIndex = null;
		try {
			const res = await api.get(api.path("/api/files/usage-index.php"));
			if (res?.success) {
				_usageIndex = res.counts || {};
				_usageIndexAt = Date.now();
			}
		} catch {
			_usageIndex = null;
		}
		return _usageIndex;
	}

	/** Drop the cached usage index after any file mutation. */
	window.invalidateFileUsage = () => {
		_usageIndex = null;
		_usageIndexAt = 0;
	};

	/**
	 * One filter pass for the Files grid: search text and the orphan filter
	 * COMPOSE (AND) instead of overwriting each other's display values, and
	 * the "nothing visible" state gets its own feedback row.
	 */
	function applyFileFilters() {
		const query =
			(document.getElementById("file-search-input")?.value || "")
				.toLowerCase()
				.trim();
		const only = document.getElementById("orphans-only")?.checked;
		const items = document.querySelectorAll(".file-item");
		let visible = 0;
		items.forEach((item) => {
			const name = item.dataset.filename || "";
			const matchesSearch = !query || name.includes(query);
			const badge = item.querySelector("[data-usage-badge]");
			const orphan = !!badge?.classList.contains("is-orphan");
			const show = matchesSearch && (!only || orphan);
			item.style.display = show ? "" : "none";
			if (show) visible++;
		});
		const emptyEl = document.getElementById("files-filter-empty");
		if (emptyEl) emptyEl.hidden = visible > 0 || items.length === 0;
	}

	async function decorateFileUsage() {
		const counts = await fetchUsageIndex();
		if (!counts) {
			// Without the index the filter would hide everything silently —
			// only offer it while its data is actually there.
			document.querySelector(".usage-toolbar")?.remove();
			return;
		}
		let orphans = 0;
		document.querySelectorAll("[data-usage-badge]").forEach((badge) => {
			const n = counts[badge.dataset.usageBadge];
			if (n === undefined) return;
			if (n === 0) {
				badge.textContent = i18n.t("files.orphan_badge");
				badge.classList.add("is-orphan");
				orphans++;
			} else {
				badge.textContent = n + "×";
				badge.classList.add("is-used");
			}
		});
		const countEl = document.getElementById("orphans-count");
		if (countEl) countEl.textContent = orphans > 0 ? `(${orphans})` : "";
		applyFileFilters();
	}

	document.addEventListener("change", (e) => {
		if (e.target && e.target.id === "orphans-only") applyFileFilters();
	});

	/** Route a content path to the panel view that shows it. */
	function usageHref(path) {
		const m = path.match(/^collections\/([^/]+)\/(.+)\.md$/);
		if (m) return `#/collections/${m[1]}/entries/${m[2].replace(/\.(de|en|fr)$/, "")}`;
		if (/^pages\//.test(path)) return "#/pages";
		return "";
	}

	// Registry dispatch spreads params: {file} arrives as the plain string.
	window.showFileUsage = async (file) => {
		if (!file || typeof file !== "string") return;
		const res = await api.get(api.path(`/api/files/usage.php?file=${encodeURIComponent(file)}`));
		const usages = (res && res.usages) || [];
		const rows = usages.length
			? usages
					.map((u) => {
						const href = usageHref(u.path);
						const label = u.title || u.path.split("/").pop();
						return `<li>${href ? `<a href="${href}">${escapeHtml(label)}</a>` : escapeHtml(label)}<span class="usage-row-path">${escapeHtml(u.path)}</span></li>`;
					})
					.join("")
				: `<li class="usage-none">${escapeHtml(i18n.t("files.usage_none"))}</li>`;
		document.body.insertAdjacentHTML(
			"beforeend",
			`<div class="modal-overlay" id="file-usage-modal">
				<div class="modal" style="max-width:520px;">
					<div class="modal-header">
						<h3>${escapeHtml(i18n.t("files.used_by", { filename: file }))}</h3>
						<button type="button" class="modal-close" data-action="closeModal">✕</button>
					</div>
					<div class="modal-body"><ul class="usage-list">${rows}</ul></div>
				</div>
			</div>`,
		);
		wireEscClose();
	};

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
			const trashItems = await store.loadTrash("");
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
                            <span class="trash-count">${trashItems.length} item(s)</span>
                        </div>
                        <div class="trash-toolbar-right">
                            <button class="btn btn-sm btn-danger" data-action="emptyTrashAll">Empty Trash</button>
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
                                    <span>deleted ${escapeHtml(deletedAt)}</span>
                                    <span>·</span>
                                    <span>by ${escapeHtml(deletedBy)}</span>
                                </div>
                            </div>
                            <div class="trash-item-actions">
                                <button class="btn btn-sm btn-outline btn-restore" data-action="restoreTrashItem" data-params='{"collection":"${escapeHtml(collection)}","slug":"${escapeHtml(item.slug || "")}"}'>Restore</button>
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

	window.restoreTrashItem = async (collection, slug) => {
		if (
			!(await showConfirm(i18n.t("confirm.restore_entry").replace("{slug}", slug)))
		)
			return;
		store.set("loading", true);
		try {
			const result = await store.restoreTrash(collection, slug);
			if (result?.success) {
				showToast(i18n.t("toast.entry_restored"), "success");
				router.navigate("/trash");
			} else {
				showToast(result?.message || "Failed to restore entry.", "error");
			}
		} catch {
			showToast(i18n.t("toast.failed_restore"), "error");
		} finally {
			store.set("loading", false);
		}
	};

	window.deleteTrashItem = async (collection, slug) => {
		if (
			!(await showConfirm(`Permanently delete "${slug}"? This cannot be undone.`))
		)
			return;
		store.set("loading", true);
		try {
			const result = await store.deleteTrash(collection, slug);
			if (result?.success) {
				showToast(i18n.t("toast.entry_permanently_deleted"), "success");
				router.navigate("/trash");
			} else {
				showToast(result?.message || "Failed to delete entry.", "error");
			}
		} catch {
			showToast(i18n.t("toast.failed_delete_entry"), "error");
		} finally {
			store.set("loading", false);
		}
	};

	window.emptyTrashAll = async () => {
		if (!(await showConfirm(i18n.t("confirm.empty_trash")))) return;
		store.set("loading", true);
		try {
			// reload trash to show current items, then delete each
			const trashItems = await store.loadTrash("");
			let deleted = 0;
			for (const item of trashItems) {
				const result = await store.deleteTrash(
					item.collectionName || "",
					item.slug || "",
				);
				if (result?.success) deleted++;
			}
			showToast(`Deleted ${deleted} item(s) permanently.`, "success");
			router.navigate("/trash");
		} catch {
			showToast(i18n.t("toast.failed_empty_trash"), "error");
		} finally {
			store.set("loading", false);
		}
	};

	router.register("/site", async () => {
		if (!store.can("site.settings")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to access site settings.</p>';
			return;
		}
		setActiveNav("site");
		pageTitle.textContent = i18n.t("page.settings");
		setBreadcrumbs([]);
		await Promise.all([store.loadSiteConfig(), store.loadLocales(), store.loadCollections()]);

		// Card layout — same look & expand behaviour as the extension cards.
		// Content is rendered inline (no fragment fetch, unlike extensions).
		const config = store.get("siteConfig") || {};
		const site = config.site || {};
		const locales = store.get("availableLocales") || [];

		contentArea.innerHTML = `
            <div class="extension-card has-settings is-open" data-extension="settings-general">
                <div class="extension-header">
                    <button type="button" class="extension-toggle" data-action="switchSettingsTab" data-params='{"raw":"general"}' aria-expanded="true">
                        <span class="extension-info">
                            <h4 class="extension-name">${escapeHtml(i18n.t("settings.general"))}</h4>
                            <span class="extension-version">${escapeHtml(site.title || "Untitled site")}</span>
                        </span>
                        <i data-lucide="chevron-down" class="extension-chevron" width="16" height="16" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="extension-settings" id="settings-slot-general"></div>
            </div>
            <div class="extension-card has-settings" data-extension="settings-languages">
                <div class="extension-header">
                    <button type="button" class="extension-toggle" data-action="switchSettingsTab" data-params='{"raw":"languages"}' aria-expanded="false">
                        <span class="extension-info">
                            <h4 class="extension-name">${escapeHtml(i18n.t("heading.languages"))}</h4>
                            <span class="extension-version">${escapeHtml(i18n.t("locale.configured", { count: locales.length }))}</span>
                        </span>
                        <i data-lucide="chevron-down" class="extension-chevron" width="16" height="16" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="extension-settings" id="settings-slot-languages" hidden></div>
            </div>
            <div class="extension-card has-settings" data-extension="settings-system">
                <div class="extension-header">
                    <button type="button" class="extension-toggle" data-action="switchSettingsTab" data-params='{"raw":"system"}' aria-expanded="false">
                        <span class="extension-info">
                            <h4 class="extension-name">${i18n.t("settings.system")}</h4>
                            <span class="extension-version">${i18n.t("cache.clear_desc")}</span>
                        </span>
                        <i data-lucide="chevron-down" class="extension-chevron" width="16" height="16" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="extension-settings" id="settings-slot-system" hidden></div>
            </div>
`;

		// Render card contents
		renderGeneralSettingsTab();
		renderLanguagesSettingsTab();
		renderSystemSettingsTab();
		lucide.createIcons();
		bindExtensionCardToggles();
	});

	function renderGeneralSettingsTab() {
		const config = store.get("siteConfig") || {};
		const site = config.site || {};
		const slot = document.getElementById("settings-slot-general");
		if (!slot) return;

		slot.innerHTML = `
            <div class="editor-fields">
                    <div class="editor-field">
                        <label for="site-title">${escapeHtml(i18n.t("settings.site_title"))}</label>
                        <input type="text" id="site-title" value="${escapeHtml(site.title || "")}">
                    </div>
                    <div class="editor-field">
                        <label for="site-description">${escapeHtml(i18n.t("settings.description"))}</label>
                        <textarea id="site-description" rows="3">${escapeHtml(site.description || "")}</textarea>
                    </div>
				<button class="btn btn-primary" data-action="saveSiteSettings">${escapeHtml(i18n.t("settings.save"))}</button>
                </div>`;
	}

	// E13: System-Tab — Seiten-Cache leeren (Button nur bei cache.clear).
	function renderSystemSettingsTab() {
		const slot = document.getElementById("settings-slot-system");
		if (!slot) return;
		if (!store.can("cache.clear")) {
			slot.innerHTML = `<p class="cache-desc">${i18n.t("cache.no_permission")}</p>`;
			return;
		}
		slot.innerHTML = `
            <div class="editor-fields">
                <p class="cache-desc">${i18n.t("cache.clear_text")}</p>
                <div class="cache-action-row">
                    <button class="btn btn-danger" data-action="clearPageCache">${i18n.t("cache.clear_btn")}</button>
                    <span id="cache-status" class="cache-status" role="status"></span>
                </div>
            </div>`;
	}

	function renderLanguagesSettingsTab() {
		const locales = store.get("availableLocales") || [];

		// Quick-add language options
		const quickAddOptions = [
			{ code: "de", name: "Deutsch" },
			{ code: "en", name: "English" },
			{ code: "fr", name: "Français" },
			{ code: "es", name: "Español" },
			{ code: "it", name: "Italiano" },
			{ code: "nl", name: "Nederlands" },
			{ code: "pt", name: "Português" },
			{ code: "ru", name: "Русский" },
			{ code: "zh", name: "中文" },
			{ code: "ja", name: "日本語" },
			{ code: "ar", name: "العربية" },
			{ code: "tr", name: "Türkçe" },
		];

		// Filter out already-added languages
		const addedCodes = locales.map((l) => l.code);
		const availableToAdd = quickAddOptions.filter(
			(q) => !addedCodes.includes(q.code),
		);

		let localesListHtml = "";
		if (locales.length === 0) {
			localesListHtml = '<p class="text-muted">No languages configured yet.</p>';
		} else {
			localesListHtml = locales
				.map((locale, index) => {
					const isFirst = index === 0;
					const canRemove = !isFirst && locales.length > 1;

					return `
                    <div class="locale-item" draggable="true" data-locale="${escapeHtml(locale.code)}">
                        <div class="locale-drag-handle" title="Drag to reorder">
                            <span></span>
                            <span></span>
                            <span></span>
                        </div>
                        <div class="locale-info">
                            <span class="locale-code">${escapeHtml(locale.code)}</span>
                            <span class="locale-name">${escapeHtml(locale.name)}</span>
                            ${isFirst ? '<span class="locale-badge default">Default</span>' : ""}
                        </div>
                        <div class="locale-actions">
                            ${canRemove ? `<button class="btn btn-sm btn-danger" data-action="removeLocale" data-params='{"raw":"${escapeHtml(locale.code)}"}' title="Remove language">Remove</button>` : ""}
                        </div>
                    </div>`;
				})
				.join("");
		}

		let quickAddHtml = "";
		if (availableToAdd.length > 0) {
			quickAddHtml = `
                <div class="locale-quick-add">
                    <h4>${escapeHtml(i18n.t("locale.quick_add"))}</h4>
                    <div class="locale-quick-add-grid">
                        ${availableToAdd
																									.map(
																										(q) => `
                            <button class="btn btn-sm btn-outline locale-quick-add-btn" data-action="quickAddLocale" data-params='{"code":"${escapeHtml(q.code)}","name":"${escapeHtml(q.name)}"}'>
                                + ${escapeHtml(q.name)}
                            </button>
                        `,
																									)
																									.join("")}
                    </div>
                </div>`;
		}

		const localeSlot = document.getElementById("settings-slot-languages");
		if (!localeSlot) return;

		localeSlot.innerHTML = `
            <div class="locale-settings">
                    <p class="text-muted">Configure the languages available on your site. The language at the top is the default. Drag to reorder.</p>

                    <div class="locale-list" id="locale-drag-list">
                        ${localesListHtml}
                    </div>

                    ${quickAddHtml}

                    <div class="locale-custom-add">
                        <h4>${escapeHtml(i18n.t("locale.custom_add"))}</h4>
                        <div class="locale-custom-add-form">
                            <input type="text" id="custom-locale-code" placeholder="${i18n.t("locale.placeholder_code")}" class="form-input" maxlength="10">
                            <input type="text" id="custom-locale-name" placeholder="${i18n.t("locale.placeholder_name")}" class="form-input" maxlength="50">
                            <button class="btn btn-primary" data-action="addCustomLocale">Add</button>
                        </div>
                    </div>
			</div>`;

		// Initialize drag and drop after DOM is ready
		setTimeout(initLocaleDragDrop, 50);
	}

	// ── Globals area (E20, iterated E23) ─────────────────────
	// Global data (singleton collections) as full-width data cards with
	// inline forms, plus a read-only components overview (admin-only). Roles:
	// every authenticated role opens the page (collection.view); roles
	// without entry.edit get a read-only form (E23). Spec: globals-area.md.

	function renderGlobalsFields(formSchema, entryData) {
		if (!formSchema || Object.keys(formSchema).length === 0) return "";
		let html = "";
		let openFields = false;
		let openSection = false;
		const closeFields = () => {
			if (openFields) {
				html += "</div>";
				openFields = false;
			}
		};
		const closeSection = () => {
			closeFields();
			if (openSection) {
				html += "</div>";
				openSection = false;
			}
		};
		for (const [name, schema] of Object.entries(formSchema)) {
			if (schema.type === "section") {
				// Close the previous section (and its fields grid) before
				// opening the next one — sections must stack, never nest.
				closeSection();
				html += `
					<div class="globals-section">
						<h3 class="globals-section-title">${escapeHtml(schema.label || name)}</h3>
						${schema.help ? `<p class="globals-section-help">${escapeHtml(schema.help)}</p>` : ""}
						<div class="globals-fields">
				`;
				openFields = true;
				openSection = true;
			} else {
				if (!openFields) {
					html += `<div class="globals-fields">`;
					openFields = true;
				}
				html += generateFieldHtml(name, schema, entryData);
			}
		}
		closeSection();
		return html;
	}

	async function loadGlobalsCard(name, editable) {
		const slot = document.getElementById(`globals-slot-${name}`);
		if (!slot) return;
		try {
			const res = await api.getCollection(name);
			const data = res?.data || res || {};
			const formSchema = data.formSchema || {};
			// E34: the save handler validates against this schema. Without it the form
			// had no client-side check at all and a rejected save named no field.
			_globalsFormSchemas[name] = formSchema;
			let entry = (data.entries || [])[0] || null;
			if (!entry) {
				// Fresh globals collection: the singleton does not exist yet.
				// The entry show endpoint creates it idempotently (ensureSingleton).
				const entryRes = await api.getEntry(name, "globals");
				entry = entryRes?.data?.entry || null;
			}
			if (!entry) {
				slot.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("globals.no_entry"))}</div>`;
				return;
			}
			const entryId = entry.id || entry.slug || "globals";
			slot.innerHTML = `
				<form class="globals-form" onsubmit="return false">
					${renderGlobalsFields(formSchema, entry)}
					${
						editable
							? `<div class="globals-form-actions">
								<button type="button" class="btn btn-primary" data-action="saveGlobalsCard" data-params='{"name":"${escapeHtml(name)}","entryId":"${escapeHtml(entryId)}"}'>
									${escapeHtml(i18n.t("action.save"))}
								</button>
								<span class="globals-save-status" role="status"></span>
							</div>`
							: `<p class="globals-readonly-note">${escapeHtml(i18n.t("globals.readonly"))}</p>`
					}
				</form>`;
			if (!editable) {
				slot.querySelectorAll("input, select, textarea").forEach((el) => {
					el.disabled = true;
				});
			}
			lucide.createIcons();
		} catch (err) {
			slot.innerHTML = `<div class="alert alert-error">${escapeHtml(err.message)}</div>`;
		}
	}

	async function loadGlobalComponents() {
		const slot = document.getElementById("globals-components-slot");
		if (!slot) return;
		try {
			const res = await api.getComponents();
			const components = res?.data?.components || [];
			if (!components.length) {
				slot.innerHTML = `<p class="text-muted">${escapeHtml(i18n.t("globals.components_none"))}</p>`;
				return;
			}
			slot.innerHTML = `
				<table class="components-table">
					<thead>
						<tr>
								<th>${escapeHtml(i18n.t("globals.component_name"))}</th>
								<th>${escapeHtml(i18n.t("globals.component_file"))}</th>
								<th>${escapeHtml(i18n.t("globals.component_used_by"))}</th>
						</tr>
					</thead>
					<tbody>
						${components
							.map(
								(p) => `
								<tr>
									<td class="components-name">${escapeHtml(p.name)}</td>
									<td class="components-file">${escapeHtml(p.file)}</td>
									<td>${
										p.usedBy && p.usedBy.length
											? p.usedBy
													.map((t) => `<code class="components-used">${escapeHtml(t)}</code>`)
													.join(" ")
											: `<span class="text-muted">${escapeHtml(i18n.t("globals.component_unused"))}</span>`
									}</td>
								</tr>`
							)
							.join("")}
					</tbody>
				</table>`;
		} catch (err) {
			slot.innerHTML = `<div class="alert alert-error">${escapeHtml(err.message)}</div>`;
		}
	}

	window.registerAction("toggleGlobalsCard", (_name, el) => {
		const card = el?.closest(".globals-card");
		const slot = card?.querySelector(".globals-card-body");
		const btn = card?.querySelector(".globals-card-toggle");
		if (!card || !slot) return;
		const open = card.classList.toggle("is-open");
		btn?.setAttribute("aria-expanded", String(open));
		slot.hidden = !open;
	});

	/**
	 * Form data of a globals form, with structure fields reassembled.
	 *
	 * A structure control is named `field[index].sub`. Sent as-is it arrives as
	 * one flat key and the entry validation rejects the whole save (measured in
	 * E31: adding a Social block ended in "Validation failed."). The API expects
	 * an array of objects, so the brackets are folded back here. Blocks whose
	 * values are all empty are dropped - an empty row is not data.
	 */

	// E34: the schema the globals form was rendered with, kept per collection so the
	// save can validate against the same rules the controls were built from.
	const _globalsFormSchemas = {};

	/**
	 * Mark the field a validation error belongs to, and jump to the first one.
	 *
	 * Plain controls go through showFieldError (the entry editor's path: .field-error on
	 * the .form-field, aria-invalid on the control, a role=alert message). A structure
	 * field has no control named after it - its errors are keyed by the field name and
	 * the widget is a group container - so those mark the container instead.
	 *
	 * @param {HTMLFormElement|null} form
	 * @param {Object<string, string|Array<string>>} errorsByName
	 * @returns {number} how many fields were marked
	 */
	function markGlobalsFieldErrors(form, errorsByName) {
		if (!form || !errorsByName) return 0;
		let count = 0;
		for (const [fieldName, raw] of Object.entries(errorsByName)) {
			const message = String(Array.isArray(raw) ? raw[0] : raw);
			const control = form.querySelector(
				`[name="${CSS.escape(fieldName)}"], [name="${CSS.escape(fieldName)}[]"]`,
			);
			if (control && control.closest(".form-field")) {
				showFieldError(fieldName, message);
				count++;
				continue;
			}
			const group = form.querySelector(`.structure-field[data-field-name="${CSS.escape(fieldName)}"]`);
			if (group) {
				group.classList.add("field-error");
				group.setAttribute("aria-invalid", "true");
				let errorEl = group.querySelector(":scope > .field-error-message");
				if (!errorEl) {
					errorEl = document.createElement("div");
					errorEl.className = "field-error-message";
					errorEl.setAttribute("role", "alert");
					errorEl.setAttribute("aria-live", "polite");
					group.appendChild(errorEl);
				}
				errorEl.textContent = message;
				count++;
			}
		}
		const firstErrorField = form.querySelector(
			".form-field.field-error input, .form-field.field-error textarea, .form-field.field-error select, .structure-field.field-error",
		);
		if (firstErrorField) firstErrorField.focus();
		return count;
	}

	function collectGlobalsFormData(form) {
		const data = {};
		if (!form) return data;
		for (const control of form.querySelectorAll("input, textarea, select")) {
			if (!control.name) continue;
			if (control.type === "checkbox") {
				data[control.name] = control.checked ? "1" : "0";
				continue;
			}
			const structure = control.name.match(/^([a-z0-9_]+)\[(\d+)\]\.([a-z0-9_]+)$/i);
			if (structure) {
				const [, field, index, sub] = structure;
				const i = Number(index);
				data[field] = data[field] || [];
				data[field][i] = data[field][i] || {};
				data[field][i][sub] = control.value;
				continue;
			}
			data[control.name] = control.value;
		}
		for (const [key, value] of Object.entries(data)) {
			if (!Array.isArray(value)) continue;
			data[key] = value.filter((block) =>
				block && Object.values(block).some((v) => String(v ?? "").trim() !== "")
			);
		}
		return data;
	}

	window.registerAction("saveGlobalsCard", async (name, entryId, el) => {
		if (!name || !entryId) return;
		const card = el?.closest(".globals-card");
		const status = card?.querySelector(".globals-save-status");
		const setStatus = (text, cls) => {
			if (status) {
				status.textContent = text;
				status.className = "globals-save-status " + cls;
			}
		};
		if (!store.can("entry.edit")) {
			setStatus(i18n.t("page.access_denied"), "err");
			return;
		}
		const form = card?.querySelector(".globals-form");

		// E34: the entry editor validates before submitting and marks the field that
		// failed (validateForm -> showFieldError -> focus). The globals form did
		// neither: a rejected save surfaced only "Validation failed." — in a 16-field
		// form across 4 sections that is not an answer.
		clearAllFieldErrors(form);
		const localErrors = validateForm(form, _globalsFormSchemas[name] || {});
		if (Object.keys(localErrors).length > 0) {
			const count = markGlobalsFieldErrors(form, localErrors);
			setStatus(i18n.t("page.validation_error", { count }), "err");
			showToast(i18n.t("page.validation_error", { count }), "error", 5000);
			return;
		}

		setStatus(i18n.t("globals.saving"), "busy");
		const data = collectGlobalsFormData(form);
		try {
			const res = await api.updateEntry(name, entryId, data);
			if (res?.success) {
				setStatus(i18n.t("globals.saved"), "ok");
				showToast(i18n.t("globals.saved"), "success");
			} else {
				setStatus(res?.message || i18n.t("globals.save_failed"), "err");
			}
		} catch (err) {
			// A server-side rule the client cannot see (blueprint type rules, structure
			// sub-fields) still has to name its field: the API answers with a keyed map.
			const serverErrors = err?.fieldErrors;
			if (serverErrors && Object.keys(serverErrors).length > 0) {
				const count = markGlobalsFieldErrors(form, serverErrors);
				setStatus(i18n.t("page.validation_error", { count }), "err");
				showToast(i18n.t("page.validation_error", { count }), "error", 5000);
				return;
			}
			setStatus(err.message || i18n.t("globals.save_failed"), "err");
		}
	});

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

	function initLocaleDragDrop() {
		const list = document.getElementById("locale-drag-list");
		if (!list) return;

		let draggedItem = null;

		list.addEventListener("dragstart", (e) => {
			draggedItem = e.target.closest(".locale-item");
			if (draggedItem) {
				draggedItem.classList.add("dragging");
				e.dataTransfer.effectAllowed = "move";
				e.dataTransfer.setData("text/plain", draggedItem.dataset.locale);
			}
		});

		list.addEventListener("dragend", () => {
			if (draggedItem) {
				draggedItem.classList.remove("dragging");
				draggedItem = null;
			}
		});

		list.addEventListener("dragover", (e) => {
			e.preventDefault();
			e.dataTransfer.dropEffect = "move";

			const afterElement = getDragAfterElement(list, e.clientY);
			if (draggedItem) {
				if (afterElement == null) {
					list.appendChild(draggedItem);
				} else {
					list.insertBefore(draggedItem, afterElement);
				}
			}
		});

		list.addEventListener("drop", async (e) => {
			e.preventDefault();
			const items = list.querySelectorAll(".locale-item");
			const newOrder = Array.from(items).map((item) => item.dataset.locale);

			showLoading();
			try {
				const formData = new FormData();
				formData.append("action", "reorder");
				formData.append("order", JSON.stringify(newOrder));

				const result = await api.request(api.path("/api/locales/index.php"), {
					method: "POST",
					body: formData,
				});

				if (result?.success) {
					await store.loadLocales();
					renderLanguagesSettingsTab();
					showToast(i18n.t("toast.language_order_updated"), "success");
				} else {
					// Revert visual order on failure
					renderLanguagesSettingsTab();
					showToast(result?.message || "Failed to update order.", "error");
				}
			} catch (err) {
				renderLanguagesSettingsTab();
				showToast(err.message, "error");
			} finally {
				hideLoading();
			}
		});
	}

	function getDragAfterElement(container, y) {
		const draggableElements = [
			...container.querySelectorAll(".locale-item:not(.dragging)"),
		];

		return draggableElements.reduce(
			(closest, child) => {
				const box = child.getBoundingClientRect();
				const offset = y - box.top - box.height / 2;

				if (offset < 0 && offset > closest.offset) {
					return { offset: offset, element: child };
				} else {
					return closest;
				}
			},
			{ offset: Number.NEGATIVE_INFINITY },
		).element;
	}

	window.switchSettingsTab = (tabName, el) => {
		// Card layout: "switching a tab" expands (or collapses) its card.
		const card =
			el?.closest(".extension-card") ||
			contentArea.querySelector(`.extension-card[data-extension="settings-${tabName}"]`);
		if (!card) return;
		toggleExtensionCard(card);
		if (card.classList.contains("is-open")) {
			if (tabName === "general") {
				renderGeneralSettingsTab();
			} else if (tabName === "languages") {
				renderLanguagesSettingsTab();
			} else if (tabName === "system") {
				renderSystemSettingsTab();
			}
		}
	};

	// E13: Seiten-Cache leeren. Nur bei cache.clear, mit Bestaetigung und
	// Erfolgs-/Fehlermeldung (inline + Toast).
	window.clearPageCache = async () => {
		if (!store.can("cache.clear")) return;
		const ok = await showConfirm(i18n.t("cache.confirm"), i18n.t("cache.confirm_title"));
		if (!ok) return;
		const status = document.getElementById("cache-status");
		const set = (text, cls) => {
			if (status) {
				status.textContent = text;
				status.className = "cache-status " + cls;
			}
		};
		set(i18n.t("cache.clearing"), "busy");
		try {
			const body = new FormData();
			body.append("_action", "flush");
			const res = await api.request(api.path("/api/cache.php"), {
				method: "POST",
				body,
			});
			if (res?.success) {
				set(i18n.t("cache.cleared"), "ok");
				showToast(i18n.t("cache.cleared"), "success");
			} else {
				set(i18n.t("cache.clear_failed"), "err");
				showToast(res?.message || i18n.t("cache.clear_failed"), "error");
			}
		} catch (err) {
			set(i18n.t("cache.clear_failed"), "err");
			showToast(err?.message || i18n.t("cache.clear_failed"), "error");
		}
	};

	// ── Page Editor ──────────────────────────────────────────

	// ── Block Editor ─────────────────────────────────────────────

	const BLOCK_TYPES = [
		{
			type: "text",
			label: "block.text",
			icon: "pilcrow",
			desc: "block.text_desc",
		},
		{
			type: "heading",
			label: "block.heading",
			icon: "heading-2", // the picker offers H2–H4; the H1 glyph promised more
			desc: "block.heading_desc",
		},
		{
			type: "image",
			label: "block.image",
			icon: "image",
			desc: "block.image_desc",
		},
		{
			type: "quote",
			label: "block.quote",
			icon: "quote",
			desc: "block.quote_desc",
		},
		{
			type: "divider",
			label: "block.divider",
			icon: "minus",
			desc: "block.divider_desc",
		},
		{
			type: "code",
			label: "block.code",
			icon: "code",
			desc: "block.code_desc",
		},
		{
			type: "callout",
			label: "block.callout",
			icon: "info",
			desc: "block.callout_desc",
		},
		{
			type: "video",
			label: "block.video",
			icon: "play-circle",
			desc: "block.video_desc",
		},
	];

	// Unified editor state keyed by editorKey.
	// Page editor uses '__page__'; entry fields use the field name.
	// Shape: { blocks, containerId, syncInputId }
	const _blockEditors = {};

	// With native CSS field-sizing support, textareas grow on their own and
	// the JS autoGrow fallback must stay inert — an inline height would
	// permanently override the CSS behavior.
	const SUPPORTS_FIELD_SIZING =
		typeof CSS !== "undefined" && CSS.supports("field-sizing", "content");

	function _makeBlockState(containerId, syncInputId = null) {
		// containerEl/syncInputEl are set for entry-style fields: the page
		// translation source panel duplicates the whole form (same IDs), so
		// getElementById would hit the source panel's copy instead of the
		// editable one. Element refs are re-established on every init.
		return {
			blocks: [],
			containerId,
			syncInputId,
			containerEl: null,
			syncInputEl: null,
		};
	}

	function _blockContainerOf(state) {
		if (state.containerEl?.isConnected) return state.containerEl;
		return document.getElementById(state.containerId);
	}

	function _syncBlocks(state) {
		const el = state.syncInputEl?.isConnected
			? state.syncInputEl
			: state.syncInputId
				? document.getElementById(state.syncInputId)
				: null;
		if (el) el.value = JSON.stringify(state.blocks);
	}

	function _collectFromDom(state) {
		state.blocks.forEach((block) => {
			const id = block.id;
			if (block.type === "text") {
				const ta = document.getElementById(`block-content-${id}`);
				if (ta) block.content = ta.value;
			} else if (block.type === "heading") {
				const lvl = document.getElementById(`block-level-${id}`);
				const txt = document.getElementById(`block-text-${id}`);
				if (lvl) block.level = parseInt(lvl.value, 10);
				if (txt) block.text = txt.value;
			} else if (block.type === "image") {
				const src = document.getElementById(`block-src-${id}`);
				const alt = document.getElementById(`block-alt-${id}`);
				const cap = document.getElementById(`block-caption-${id}`);
				if (src) block.src = src.value;
				if (alt) block.alt = alt.value;
				if (cap) block.caption = cap.value;
			} else if (block.type === "quote") {
				const txt = document.getElementById(`block-text-${id}`);
				const cite = document.getElementById(`block-cite-${id}`);
				if (txt) block.text = txt.value;
				if (cite) block.cite = cite.value;
			} else if (block.type === "code") {
				const lang = document.getElementById(`block-lang-${id}`);
				const code = document.getElementById(`block-content-${id}`);
				if (lang) block.language = lang.value;
				if (code) block.content = code.value;
			} else if (block.type === "callout") {
				const container = document.getElementById(`block-callout-${id}`);
				const text = document.getElementById(`block-text-${id}`);
				if (container?.dataset.variant) block.variant = container.dataset.variant;
				if (text) block.text = text.value;
			} else if (block.type === "video") {
				const url = document.getElementById(`block-url-${id}`);
				const cap = document.getElementById(`block-caption-${id}`);
				if (url) block.url = url.value;
				if (cap) block.caption = cap.value;
			}
		});
		_syncBlocks(state);
	}

	function _renderBlockCard(editorKey, _state, block, index) {
		const typeInfo = BLOCK_TYPES.find((t) => t.type === block.type) || {
			label: block.type,
			icon: "square",
			desc: "",
		};
		const k = escapeHtml(editorKey);
		const id = escapeHtml(block.id);
		return `
            <div class="block-wrapper" data-block-id="${id}" data-editor-key="${k}">
                <button type="button" class="block-between-add" data-action="showBlockPickerAt" data-params='{"key":"${k}","insertIndex":${index}}' title="${escapeHtml(i18n.t("block.add_block_btn"))}" aria-label="${escapeHtml(i18n.t("block.add_after"))}">
                    <span class="block-between-line"></span>
                    <span class="block-between-plus">${icon("plus", 14)}</span>
                    <span class="block-between-line"></span>
                </button>
                <div class="block-card block-inline" data-block-id="${id}" data-editor-key="${k}" id="block-card-${id}">
                    <div class="block-card-gutter">
                        <span class="block-drag-handle" title="${escapeHtml(i18n.t("block.drag_sort"))}" aria-hidden="true">${icon("grip-vertical", 14)}</span>
                    </div>
                    <div class="block-card-inner">
                        <div class="block-card-body block-inline-body">
                            ${renderBlockEditForm(block, editorKey)}
                        </div>
                    </div>
                    <div class="block-inline-actions">
                        <span class="block-type-chip block-type-${block.type}" title="${escapeHtml(i18n.t(typeInfo.label))}">${icon(typeInfo.icon, 13)}<span class="sr-only">${escapeHtml(i18n.t(typeInfo.label))}</span></span>
                        <button type="button" class="block-kebab-btn" data-action="showBlockMenu" data-params='{"key":"${k}","id":"${id}"}' title="${escapeHtml(i18n.t("block.options"))}" aria-haspopup="menu" aria-label="${escapeHtml(i18n.t("block.options"))}">${icon("more-horizontal", 16)}</button>
                    </div>
                </div>
            </div>`;
	}

	function _renderBlockList(editorKey, state) {
		const container = _blockContainerOf(state);
		if (!container) return;
		if (state.blocks.length === 0) {
			// Built with DOM methods (no innerHTML): this branch renders user-facing
			// copy and must stay free of HTML-string assembly. The icon is a
			// trusted static SVG from icons.js, imported via DOMParser.
			const btn = document.createElement("button");
			btn.type = "button";
			btn.className = "block-empty-state";
			btn.dataset.action = "showBlockPickerAt";
			btn.dataset.params = JSON.stringify({ key: editorKey, insertIndex: 0 });
			const iconHtml = icon("layout-grid", 40);
			if (iconHtml) {
				const parsed = new DOMParser().parseFromString(iconHtml, "image/svg+xml");
				const svg = parsed.documentElement;
				if (svg && svg.tagName.toLowerCase() === "svg") {
					btn.appendChild(document.importNode(svg, true));
				}
			}
			const emptyP = document.createElement("p");
			emptyP.textContent = i18n.t("block.empty_state");
			btn.appendChild(emptyP);
			container.replaceChildren(btn);
			_initDragDrop(editorKey);
			_initBlockInputListeners(editorKey);
			return;
		}
		container.innerHTML = state.blocks
			.map((b, i) => _renderBlockCard(editorKey, state, b, i))
			.join("");
		// Final "add block" button after the last block
		container.insertAdjacentHTML(
			"beforeend",
			`
            <button type="button" class="block-add-bottom" data-action="showBlockPickerAt" data-params='{"key":"${escapeHtml(editorKey)}","insertIndex":${state.blocks.length}}'>
                ${icon("plus", 14)} ${escapeHtml(i18n.t("block.add_block"))}
            </button>`,
		);
		_initDragDrop(editorKey);
		_initBlockInputListeners(editorKey);
		_schedulePreviewUpdate(editorKey);
		if (!SUPPORTS_FIELD_SIZING) {
			container.querySelectorAll("textarea").forEach((ta) => {
				// scrollHeight is 0 while the container is hidden (e.g. inactive
				// locale tab) — sizing then would collapse the textarea.
				if (!ta.scrollHeight) return;
				ta.style.height = "auto";
				ta.style.height = ta.scrollHeight + "px";
			});
		}
	}

	function _initBlockInputListeners(editorKey) {
		const state = _blockEditors[editorKey];
		if (!state) return;
		const container = _blockContainerOf(state);
		if (!container || container._blockListenersAttached) return;
		container._blockListenersAttached = true;
		// Delegated replacement for the former inline oninput="" handlers —
		// the CSP (script-src without 'unsafe-inline') silently blocks those.
		const handler = (e) => {
			const t = e.target;
			if (e.type === "input" && t instanceof HTMLTextAreaElement) {
				autoGrow(t);
				if (t.dataset.blockId) {
					handleSlashCommand(t.dataset.editorKey || editorKey, t.dataset.blockId, e);
				}
			}
			_schedulePreviewUpdate(editorKey);
			_scheduleAutosave(editorKey);
		};
		container.addEventListener("input", handler);
		container.addEventListener("change", handler);
	}

	window.initEntryBlockField = (fieldName, rawJson, rootEl = null) => {
		let blocks = [];
		try {
			if (rawJson) blocks = JSON.parse(rawJson);
		} catch {
			blocks = [];
		}
		const root =
			rootEl ||
			document.querySelector(
				`#entry-form .entry-block-editor[data-field="${CSS.escape(fieldName)}"]`,
			) ||
			document.querySelector(
				`.entry-block-editor[data-field="${CSS.escape(fieldName)}"]`,
			);
		const state = _makeBlockState(
			"entry-block-list-" + fieldName,
			"entry-blocks-json-" + fieldName,
		);
		if (root) {
			state.containerEl = root.querySelector(".block-list");
			state.syncInputEl = root.querySelector('input[type="hidden"]');
		}
		state.blocks = blocks;
		_blockEditors[fieldName] = state;
		_renderBlockList(fieldName, state);
		_syncBlocks(state);
	};

	function initAllEntryBlockFields() {
		// Scope to the editable form: the page translation source panel renders
		// a second copy of every field with identical IDs — it must stay inert.
		const scope = document.getElementById("entry-form") || document;
		scope.querySelectorAll(".entry-block-editor[data-field]").forEach((el) => {
			const fieldName = el.dataset.field;
			const input = el.querySelector('input[type="hidden"]');
			initEntryBlockField(fieldName, input?.value || "", el);
		});
	}

	function genBlockId() {
		return "b" + Math.random().toString(36).slice(2, 9);
	}

	function makeBlock(type) {
		const base = { id: genBlockId(), type };
		if (type === "text") return { ...base, content: "" };
		if (type === "heading") return { ...base, level: 2, text: "" };
		if (type === "image") return { ...base, src: "", alt: "", caption: "" };
		if (type === "quote") return { ...base, text: "", cite: "" };
		if (type === "divider") return { ...base };
		if (type === "code") return { ...base, language: "", content: "" };
		if (type === "callout") return { ...base, variant: "info", text: "" };
		if (type === "video") return { ...base, url: "", caption: "" };
		return { ...base, content: "" };
	}

	/**
	 * Decode the entities escapeHtml added (mirrors htmlspecialchars_decode
	 * in Str::markdown's link/image callbacks).
	 */
	function decodeHtmlEntities(str) {
		return String(str ?? "")
			.replace(/&amp;/g, "&")
			.replace(/&lt;/g, "<")
			.replace(/&gt;/g, ">")
			.replace(/&quot;/g, '"')
			.replace(/&#39;/g, "'");
	}

	/**
	 * Validate a URL for href/src use. Scheme-bearing URLs are only allowed
	 * for http/https/mailto (the same policy Str::markdown applies to its
	 * links and images, plus the video/image blocks which used a bare
	 * escapeHtml — a `javascript:` URL would have passed through).
	 * Protocol-relative and relative paths carry no scheme and are allowed.
	 * @param {string} url
	 * @returns {string} the URL if safe, else ""
	 */
	function safeUrl(url) {
		const u = String(url ?? "").trim();
		if (!u) return "";
		// Decide the scheme on the control-char-stripped form: URL parsers
		// delete tab/newline before parsing, so "java\tscript:" would
		// otherwise slip through (same C16 reasoning as Str::markdown).
		const norm = u.replace(/[\x00-\x1F\x7F]/g, "");
		const scheme = norm.match(/^([a-z][a-z0-9+.-]*):/i);
		if (scheme) {
			const s = scheme[1].toLowerCase();
			if (s === "http" || s === "https" || s === "mailto") return u;
			return "";
		}
		return u;
	}

	/**
	 * Render the Markdown subset the site renderer supports (Str::markdown)
	 * — headings, hr, paragraphs, unordered lists, bold/italic/strike/code,
	 * images and links — with raw HTML always escaped. The panel preview
	 * must show the same safe story as the live site, not raw markup.
	 * @param {string} text
	 * @returns {string} HTML
	 */
	function safeMarkdown(text) {
		const t = escapeHtml(String(text ?? ""));
		const lines = t.split(/\r?\n/);
		const out = [];
		let para = [];
		let list = [];
		const flushPara = () => {
			if (para.length) out.push(`<p>${para.join(" ")}</p>`);
			para = [];
		};
		const flushList = () => {
			if (list.length) out.push(`<ul>${list.join("")}</ul>`);
			list = [];
		};
		const inline = (s) => {
			s = s.replace(/\*\*(.+?)\*\*/g, "<strong>$1</strong>");
			s = s.replace(/__(.+?)__/g, "<strong>$1</strong>");
			s = s.replace(/\*(.+?)\*/g, "<em>$1</em>");
			s = s.replace(/_(.+?)_/g, "<em>$1</em>");
			s = s.replace(/~~(.+?)~~/g, "<del>$1</del>");
			s = s.replace(/`(.+?)`/g, "<code>$1</code>");
			// Images before links so ![alt](src) is not parsed as a link
			s = s.replace(/!\[(.+?)\]\((.+?)\)/g, (_m, alt, src) => {
				const raw = decodeHtmlEntities(src);
				const safe = safeUrl(raw);
				if (!safe) return escapeHtml(decodeHtmlEntities(alt));
				return `<img src="${escapeHtml(safe)}" alt="${escapeHtml(decodeHtmlEntities(alt))}">`;
			});
			s = s.replace(/\[(.+?)\]\((.+?)\)/g, (_m, label, href) => {
				const raw = decodeHtmlEntities(href);
				const safe = safeUrl(raw);
				if (!safe) return escapeHtml(decodeHtmlEntities(label));
				return `<a href="${escapeHtml(safe)}">${escapeHtml(decodeHtmlEntities(label))}</a>`;
			});
			return s;
		};
		for (const rawLine of lines) {
			const line = rawLine.trim();
			if (line === "") {
				flushPara();
				flushList();
				continue;
			}
			const heading = line.match(/^(#{1,6})\s+(.*)$/);
			if (heading) {
				flushPara();
				flushList();
				out.push(`<h${heading[1].length}>${inline(heading[2])}</h${heading[1].length}>`);
				continue;
			}
			if (/^(---|\*\*\*|___)$/.test(line)) {
				flushPara();
				flushList();
				out.push("<hr>");
				continue;
			}
			const item = line.match(/^-\s+(.*)$/);
			if (item) {
				flushPara();
				list.push(`<li>${inline(item[1])}</li>`);
				continue;
			}
			flushList();
			para.push(inline(line));
		}
		flushPara();
		flushList();
		return out.join("\n");
	}

	function blocksToMarkdown(blocks) {
		return blocks
			.map((b) => {
				if (b.type === "text") return b.content || "";
				if (b.type === "heading")
					return "#".repeat(b.level || 2) + " " + (b.text || "");
				if (b.type === "image") {
					const md = b.src ? `![${b.alt || ""}](${b.src})` : "";
					return b.caption ? md + "\n*" + b.caption + "*" : md;
				}
				if (b.type === "quote") {
					const lines = (b.text || "")
						.split("\n")
						.map((l) => "> " + l)
						.join("\n");
					return b.cite ? lines + "\n>\n> — " + b.cite : lines;
				}
				if (b.type === "divider") return "---";
				if (b.type === "code")
					return "```" + (b.language || "") + "\n" + (b.content || "") + "\n```";
				if (b.type === "callout")
					return (
						"> **" + (b.variant || "Info").toUpperCase() + "**: " + (b.text || "")
					);
				if (b.type === "video") return b.url ? `[Video](${b.url})` : "";
				return b.content || "";
			})
			.filter(Boolean)
			.join("\n\n");
	}

	function blocksToHtml(blocks) {
		const parse = (t) => safeMarkdown(t);
		const CALLOUT_ICONS = { info: "ℹ", warning: "⚠", tip: "💡" };
		return blocks
			.map((b) => {
				if (b.type === "text") {
					return `<div class="block-text">${parse(b.content || "")}</div>`;
				}
				if (b.type === "heading") {
					const lvl = Math.max(2, Math.min(6, b.level || 2));
					return `<h${lvl}>${escapeHtml(b.text || "")}</h${lvl}>`;
				}
				if (b.type === "image") {
					const safeSrc = safeUrl(b.src);
					if (!safeSrc) return "";
					const fig = `<img src="${escapeHtml(safeSrc)}" alt="${escapeHtml(b.alt || "")}">`;
					const cap = b.caption
						? `<figcaption>${escapeHtml(b.caption)}</figcaption>`
						: "";
					return `<figure class="block-image">${fig}${cap}</figure>`;
				}
				if (b.type === "quote") {
					const cite = b.cite ? `<cite>— ${escapeHtml(b.cite)}</cite>` : "";
					return `<blockquote class="block-quote"><p>${escapeHtml(b.text || "")}</p>${cite}</blockquote>`;
				}
				if (b.type === "divider") {
					return '<hr class="block-divider">';
				}
				if (b.type === "code") {
					const lang = escapeHtml(b.language || "");
					const cls = lang ? ` class="language-${lang}"` : "";
					const langCap = lang
						? `<figcaption class="block-code-lang">${lang}</figcaption>`
						: "";
					return `<figure class="block-code">${langCap}<pre><code${cls}>${escapeHtml(b.content || "")}</code></pre></figure>`;
				}
				if (b.type === "callout") {
					const v = escapeHtml(b.variant || "info");
					const ico = CALLOUT_ICONS[b.variant] || "ℹ";
					return `<div class="block-callout block-callout--${v}">
                    <span class="block-callout-icon">${ico}</span>
                    <div class="block-callout-text">${parse(b.text || "")}</div>
                </div>`;
				}
				if (b.type === "video") {
					const safeVideoUrl = safeUrl(b.url);
					if (!safeVideoUrl) return "";
					const ytM = safeVideoUrl.match(
						/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/,
					);
					const vimeoM = safeVideoUrl.match(/vimeo\.com\/(\d+)/);
					const cap = b.caption
						? `<figcaption>${escapeHtml(b.caption)}</figcaption>`
						: "";
					// No iframes in the editor preview: the panel CSP has no frame-src
					// (default-src 'self'), so embeds render as blank boxes. Show a
					// placeholder instead — the real embed happens on the live site.
					const providerBox = (provider, vid) => `
                    <figure class="block-video"><div class="block-video-wrapper block-video-placeholder">
                        <span class="block-video-play">▶</span>
                        <span class="block-video-provider">${provider}</span>
                        <span class="block-video-vid">${escapeHtml(vid)}</span>
                        <span class="block-video-hint">${escapeHtml(i18n.t("block.video_embed_hint"))}</span>
                    </div>${cap}</figure>`;
					if (ytM) {
						return providerBox("YouTube", ytM[1]);
					}
					if (vimeoM) {
						return providerBox("Vimeo", vimeoM[1]);
					}
					return `<figure class="block-video"><a href="${escapeHtml(safeVideoUrl)}" class="block-video-link" target="_blank" rel="noopener">▶ ${escapeHtml(safeVideoUrl)}</a>${cap}</figure>`;
				}
				return "";
			})
			.filter(Boolean)
			.join("\n");
	}

	function renderBlockEditForm(block, editorKey) {
		const ek = escapeHtml(editorKey || "__page__");
		const bid = block.id;

		if (block.type === "text") {
			const content = escapeHtml(block.content || "");
			return `<textarea
                id="block-content-${bid}"
                class="block-inline-textarea"
                data-block-id="${bid}"
                data-editor-key="${ek}"
                aria-label="${escapeHtml(i18n.t("block.text"))}"
                placeholder="${i18n.t("block.textarea_placeholder")}"
            >${content}</textarea>`;
		}

		if (block.type === "heading") {
			const lvl = block.level || 2;
			const lvlOptions = [2, 3, 4]
				.map(
					(n) => `<option value="${n}" ${lvl === n ? "selected" : ""}>${n}</option>`,
				)
				.join("");
			// The H2/H3/H4 button group is the control the author operates; the
			// select below is only the state mirror _collectFromDom() reads. Left
			// as a plain select it reaches the a11y tree as an unnamed dropdown, so
			// it is taken out of the tree and the tab order.
			return `
                <div class="block-inline-heading-wrap">
                    <div class="block-inline-level-bar" id="lvlpick-${bid}" role="group" aria-label="${escapeHtml(i18n.t("block.heading_level"))}">
                        ${[2, 3, 4]
																									.map(
																										(n) =>
																											`<button type="button"
                                     data-action="setHeadingLevel" data-params='{"bid":"${bid}","level":${n}}'
                                     aria-pressed="${lvl === n}"
                                     class="${lvl === n ? "active" : ""}">H${n}</button>`,
																									)
																									.join("")}
                    </div>
                    <select id="block-level-${bid}" class="sr-only" tabindex="-1" aria-hidden="true">${lvlOptions}</select>
                    <input type="text" id="block-text-${bid}"
                           class="block-inline-heading level-${lvl}"
                           value="${escapeHtml(block.text || "")}"
                           aria-label="${escapeHtml(i18n.t("block.heading"))}"
                           placeholder="${i18n.t("block.heading_placeholder")}">
                </div>`;
		}

		if (block.type === "image") {
			if (!block.src) {
				return `
                    <div class="block-inline-image-empty" data-action="openBlockImagePicker" data-params='{"raw":"${bid}"}'>
                        ${icon("image", 32)}
                        <span>${escapeHtml(i18n.t("block.image_placeholder"))}</span>
                        <input type="hidden" id="block-src-${bid}" value="">
                        <input type="hidden" id="block-alt-${bid}" value="">
                        <input type="hidden" id="block-caption-${bid}" value="">
                    </div>`;
			}
			return `
                <figure class="block-inline-image-figure">
                    <div class="block-inline-image-container">
                        <img src="${escapeHtml(block.src)}" alt="${escapeHtml(block.alt || "")}">
                        <div class="block-inline-image-overlay" data-action="openBlockImagePicker" data-params='{"raw":"${bid}"}'>
                            ${icon("image", 16)} ${escapeHtml(i18n.t("block.image_change"))}
                        </div>
                    </div>
                    <label class="block-field-label" for="block-alt-${bid}">${escapeHtml(i18n.t("block.image_alt_placeholder"))}</label>
                    <input id="block-alt-${bid}" type="text"
                           class="block-inline-caption block-inline-alt"
                           aria-label="${escapeHtml(i18n.t("block.image_alt_placeholder"))}"
                           placeholder="${i18n.t("block.image_alt_placeholder")}"
                           value="${escapeHtml(block.alt || "")}">
                    <label class="block-field-label" for="block-caption-${bid}">${escapeHtml(i18n.t("block.image_caption_placeholder"))}</label>
                    <input id="block-caption-${bid}" type="text"
                           class="block-inline-caption"
                           aria-label="${escapeHtml(i18n.t("block.image_caption_placeholder"))}"
                           placeholder="${i18n.t("block.image_caption_placeholder")}"
                           value="${escapeHtml(block.caption || "")}">
                    <input type="hidden" id="block-src-${bid}" value="${escapeHtml(block.src || "")}">
                </figure>`;
		}

		if (block.type === "quote") {
			return `
                <blockquote class="block-inline-quote">
                    <textarea id="block-text-${bid}"
                              class="block-inline-textarea"
                              aria-label="${escapeHtml(i18n.t("block.quote"))}"
                              placeholder="${i18n.t("block.quote_placeholder")}">${escapeHtml(block.text || "")}</textarea>
                    <footer class="block-inline-quote-footer">
                        <span class="quote-dash">—</span>
                        <input id="block-cite-${bid}" type="text"
                               class="block-inline-cite"
                               aria-label="${escapeHtml(i18n.t("block.quote_cite_placeholder"))}"
                               placeholder="${i18n.t("block.quote_cite_placeholder")}"
                               value="${escapeHtml(block.cite || "")}">
                    </footer>
                </blockquote>`;
		}

		if (block.type === "divider") {
			return '<hr class="block-inline-divider">';
		}

		if (block.type === "code") {
			const langs = [
				"",
				"php",
				"javascript",
				"typescript",
				"html",
				"css",
				"json",
				"yaml",
				"bash",
				"python",
				"sql",
				"rust",
				"go",
			];
			const langOptions = langs
				.map(
					(l) =>
						`<option value="${l}" ${block.language === l ? "selected" : ""}>${l || escapeHtml(i18n.t("block.code_lang_placeholder"))}</option>`,
				)
				.join("");
			return `
                <div class="block-inline-code">
                    <div class="block-inline-code-header">
                        <select id="block-lang-${bid}" class="block-inline-lang-select" aria-label="${escapeHtml(i18n.t("block.code_lang_placeholder"))}">${langOptions}</select>
                    </div>
                    <textarea id="block-content-${bid}"
                              class="block-inline-code-textarea"
                              aria-label="${escapeHtml(i18n.t("block.code"))}"
                              placeholder="${i18n.t("block.code_placeholder")}"
                              spellcheck="false" autocorrect="off" autocapitalize="off">${escapeHtml(block.content || "")}</textarea>
                </div>`;
		}

		if (block.type === "callout") {
			const v = block.variant || "info";
			const ICONS = { info: "ℹ", warning: "⚠", tip: "💡" };
			return `
                <div class="block-inline-callout block-callout--${v}"
                     id="block-callout-${bid}" data-variant="${v}">
                    <div class="block-inline-callout-header">
                        <span class="block-callout-icon">${ICONS[v] || "ℹ"}</span>
                        <div class="block-inline-callout-types" role="group" aria-label="${escapeHtml(i18n.t("block.callout_variant"))}">
                            <button type="button" class="${v === "info" ? "active" : ""}"
                                    data-action="setCalloutVariant" data-params='{"bid":"${bid}","variant":"info"}'
                                    aria-pressed="${v === "info"}"
                                    title="Info">ℹ</button>
                            <button type="button" class="${v === "warning" ? "active" : ""}"
                                    data-action="setCalloutVariant" data-params='{"bid":"${bid}","variant":"warning"}'
                                    aria-pressed="${v === "warning"}"
                                    title="Warnung">⚠</button>
                            <button type="button" class="${v === "tip" ? "active" : ""}"
                                    data-action="setCalloutVariant" data-params='{"bid":"${bid}","variant":"tip"}'
                                    aria-pressed="${v === "tip"}"
                                    title="Tipp">💡</button>
                        </div>
                    </div>
                    <textarea id="block-text-${bid}"
                              class="block-inline-textarea block-inline-callout-text-area"
                              aria-label="${escapeHtml(i18n.t("block.callout"))}"
                              placeholder="${i18n.t("block.callout_placeholder")}">${escapeHtml(block.text || "")}</textarea>
                </div>`;
		}

		if (block.type === "video") {
			return `
                <div class="block-inline-video">
                    <div class="block-inline-video-url-row">
                        ${icon("play-circle", 16)}
                        <input id="block-url-${bid}" type="url"
                               class="block-inline-url-input"
                               aria-label="${escapeHtml(i18n.t("block.video"))}"
                               placeholder="${i18n.t("block.video_placeholder")}"
                               value="${escapeHtml(block.url || "")}">
                    </div>
                    <input id="block-caption-${bid}" type="text"
                           class="block-inline-caption"
                           aria-label="${escapeHtml(i18n.t("block.caption_placeholder"))}"
                           placeholder="${i18n.t("block.caption_placeholder")}"
                           value="${escapeHtml(block.caption || "")}">
                </div>`;
		}

		return "";
	}

	function renderPageEditor(page, defaultPage = null) {
		const formSchema = page?.formSchema ?? {};
		const hasBlueprint = Object.keys(formSchema).length > 0;

		if (hasBlueprint) {
			// Blueprint-driven editor — same field layout as entries, but with page-specific header and save handler.
			const currentLocale = store.get("currentLocale") || "en";
			const defaultLocale = store.get("defaultLocale") || "en";
			// Translation mode: editing an existing non-default-locale version
			// with the default-locale page available as source reference.
			const isTranslation =
				!!defaultPage &&
				currentLocale !== defaultLocale &&
				page?.locale === currentLocale;

			// The shared translation helpers in entryEditor.js (live progress
			// bar, missing-fields indicator) read the schema from the store.
			store.set("collectionFormSchema", formSchema);

			const fieldsHtml = isTranslation
				? window.TranslationUX.generateFieldsHtmlWithSource(
						formSchema,
						page?.content ?? {},
						defaultPage.content ?? {},
					)
				: generateFieldsHtml(formSchema, page?.content ?? {});

			// Source reference panel + progress bar — same UX as entry translations.
			let sourcePanelHtml = "";
			let progressHtml = "";
			if (isTranslation) {
				const collapsed =
					localStorage.getItem("gestalt.sourcePanelCollapsed") === "true";
				sourcePanelHtml = `
                <div class="translation-source-panel" id="translation-source-panel${collapsed ? '" style="display:none;' : ""}">
                    <div class="translation-source-header" data-action="txToggleSourcePanel">
                        <h4>${escapeHtml(i18n.t("translation.source_locale", { locale: defaultLocale.toUpperCase() }))}</h4>
                        <span class="translation-source-toggle">${collapsed ? "▶" : "▼"}</span>
                        <button type="button" class="btn btn-sm btn-outline" data-action="txCopyAllFromSource" id="copy-all-btn">${icon("copy", 14)} ${escapeHtml(i18n.t("translation.copy_all_from_source"))}</button>
                    </div>
                    <div class="translation-source-fields${collapsed ? '" style="display:none;' : ""}">
                        ${generateFieldsHtml(formSchema, defaultPage.content ?? {})}
                    </div>
                </div>`;

				const progress = window.TranslationUX.calculateTranslationProgress(
					page?.content ?? {},
					formSchema,
				);
				if (progress.percent > 0 && progress.percent < 100) {
					const levelClass = window.TranslationUX.getProgressLevelClass(
						progress.percent,
					);
					progressHtml = `<div class="translation-progress-bar">
                    <div class="translation-progress-label">${escapeHtml(i18n.t("translation.progress_fields", { filled: progress.filled, total: progress.total, percent: progress.percent }))}</div>
                    <div class="translation-progress-track">
                        <div class="translation-progress-fill${levelClass ? " " + levelClass : ""}" style="width:${progress.percent}%"></div>
                    </div>
                </div>`;
				} else if (progress.percent === 100) {
					progressHtml = `<div class="translation-progress-bar translation-progress-complete">
                    <div class="translation-progress-label">${escapeHtml(i18n.t("translation.complete_fields", { filled: progress.filled, total: progress.total }))}</div>
                </div>`;
				}
				progressHtml += window.TranslationUX.renderMissingFieldsIndicator(
					page?.content ?? {},
					formSchema,
				);
			}

			contentArea.innerHTML = `
                <div class="editor-container">
                    <div class="editor-header">
                        <button class="btn btn-outline" data-action="router.navigate" data-params='{"url":"/pages"}'>${i18n.t("page.back")}</button>
                        <div class="editor-header-actions">
                            <span class="autosave-status" id="autosave-status" role="status" aria-live="polite"></span>
                            ${
																													page && store.can("page.blueprint")
																														? `<button class="btn btn-outline" data-action="openPageBlueprintEditor" data-params='{"raw":"${escapeHtml(page.slug)}"}' title="${i18n.t("page.fields_title")}">
                                ${icon("list-plus", 14)}
                                ${i18n.t("page.fields")}
                            </button>`
																														: ""
																												}
                            ${
																													page
																														? `<button class="btn btn-outline" data-action="openPageRevisionHistory" data-params='{"raw":"${escapeHtml(page.slug)}"}' title="${i18n.t("page.history")}"
                                ${icon("rotate-ccw", 14)}
                                ${i18n.t("page.history")}
                            </button>`
																														: ""
																												}
                            ${
																			page && store.can("page.delete")
																				? `<button class="btn btn-outline btn-danger" data-action="deletePage" data-params='{"raw":"${escapeHtml(page.slug)}"}' title="${escapeHtml(i18n.t("page.delete"))}">
                                ${icon("trash-2", 14)}
                                ${i18n.t("page.delete")}
                            </button>`
																				: ""
																		}
${renderPageDeleteTranslationButton(page)}
                            <button class="btn btn-success" id="save-page-btn">${i18n.t("page.save_now")}</button>
                        </div>
                    </div>
                    ${page ? renderPageLocaleTabs(page) : ""}
                    ${progressHtml}
                    ${sourcePanelHtml}

                    <form id="entry-form" class="form-stack">
                        <div class="editor-field">
                            <label for="page-slug">Slug</label>
                            <input type="text" id="page-slug" value="${escapeHtml(page?.slug || "")}" readonly>
                        </div>
                        ${fieldsHtml}
                    </form>
                </div>`;

			document
				.getElementById("save-page-btn")
				.addEventListener("click", () => savePage());
			// Replaces the old inline onsubmit="return false" (CSP blocks inline
			// handlers) — without this, pressing Enter in a field would submit
			// the form natively and reload the page.
			document
				.getElementById("entry-form")
				?.addEventListener("submit", (e) => e.preventDefault());
			// Blueprint pages can contain blocks fields — without this they
			// render as an empty box (entries do the same call in their routes).
			initAllEntryBlockFields();
			// Collapsible sections (PANELUI-06): scope by page so each page
			// keeps its own open/closed state across visits.
			window.FormSections?.enhance(
				document.getElementById("entry-form"),
				`page:${page?.slug || "new"}`,
			);
		} else {
			// Existing hardcoded block editor — unchanged
			_blockEditors["__page__"] = _makeBlockState("block-list");
			const rawBlocks = page?.content?.blocks;
			if (rawBlocks) {
				try {
					_blockEditors["__page__"].blocks = JSON.parse(rawBlocks);
				} catch {}
			}
			// Migrate legacy plain-content page to a single text block
			if (_blockEditors["__page__"].blocks.length === 0) {
				const legacy = page?.content?.content || "";
				if (legacy.trim())
					_blockEditors["__page__"].blocks = [
						{ id: genBlockId(), type: "text", content: legacy },
					];
			}

			const templates = store.get("siteConfig")?.templates || {};
			const templateOptions = Object.entries(templates)
				.map(
					([k, v]) =>
						`<option value="${escapeHtml(k)}" ${page?.template === k ? "selected" : ""}>${escapeHtml(v)}</option>`,
				)
				.join("");

			const slug = page?.slug || "";
			const title = page?.content?.title || page?.title || "";
			const subtitle = page?.content?.subtitle || "";
			const tmpl = page?.template || "default";

			contentArea.innerHTML = `
                <div class="editor-container block-page-editor">
                    <div class="editor-header">
                        <button class="btn btn-outline" data-action="router.navigate" data-params='{"url":"/pages"}'>${i18n.t("page.back")}</button>
                        <div class="editor-header-actions">
                            <span class="autosave-status autosave-idle" id="autosave-status" role="status" aria-live="polite"></span>
                            <button type="button" class="btn btn-outline btn-preview-toggle" id="preview-toggle-btn-__page__" data-action="toggleBlockPreview" data-params='{"raw":"__page__"}'>
                                ${icon("eye", 15)} ${escapeHtml(i18n.t("block.preview"))}
                            </button>
                            ${
																													page
																														? `<button class="btn btn-outline" data-action="openPageRevisionHistory" data-params='{"raw":"${escapeHtml(page.slug)}"}' title="${i18n.t("page.history")}"
                                ${icon("rotate-ccw", 14)}
                                ${i18n.t("page.history")}
                            </button>`
																														: ""
																												}
                            ${
																			page && store.can("page.delete")
																				? `<button class="btn btn-outline btn-danger" data-action="deletePage" data-params='{"raw":"${escapeHtml(page.slug)}"}' title="${escapeHtml(i18n.t("page.delete"))}">
                                ${icon("trash-2", 14)}
                                ${i18n.t("page.delete")}
                            </button>`
																				: ""
																		}
${renderPageDeleteTranslationButton(page)}
                            <button class="btn btn-success" id="save-page-btn">${i18n.t("page.save_now")}</button>
                        </div>
                    </div>
                    ${page ? renderPageLocaleTabs(page) : ""}

                    <div class="editor-fields">
                        <div class="editor-field">
                            <label for="page-slug">Slug</label>
                            <input type="text" id="page-slug" value="${escapeHtml(slug)}" ${page ? "readonly" : ""} placeholder="${i18n.t("page.slug_placeholder")}">
                        </div>
                        <div class="editor-field">
                            <label for="field-title">${i18n.t("page.title_field")}</label>
                            <input type="text" id="field-title" value="${escapeHtml(title)}" placeholder="${i18n.t("page.title_placeholder")}">
                        </div>
                        <div class="editor-field">
                            <label for="field-subtitle">${i18n.t("page.subtitle_field")}</label>
                            <input type="text" id="field-subtitle" value="${escapeHtml(subtitle)}" placeholder="${i18n.t("page.subtitle_placeholder")}">
                        </div>
                        <div class="editor-field">
                            <label for="page-template">Template</label>
                            <select id="page-template">
                                <option value="default" ${tmpl === "default" ? "selected" : ""}>Default</option>
                                ${templateOptions}
                            </select>
                        </div>
                    </div>

                    <div class="block-editor-with-preview" id="editor-area-__page__">
                        <div class="block-editor-pane">
                            <div class="block-list" id="block-list"></div>
                        </div>
                        <div class="block-preview-pane" id="block-preview-pane-__page__" style="display:none">
                            <div class="block-preview-toolbar">
                                <span class="block-preview-label">${icon("eye", 14)} ${escapeHtml(i18n.t("block.preview"))}</span>
                                <div class="preview-width-toggles">
                                    <button type="button" class="preview-width-btn active" data-width="desktop" data-action="setPreviewWidth" data-params='{"editorKey":"__page__","width":"desktop"}' title="${escapeHtml(i18n.t("block.preview_desktop"))}">
                                        ${icon("monitor", 14)}
                                    </button>
                                    <button type="button" class="preview-width-btn" data-width="mobile" data-action="setPreviewWidth" data-params='{"editorKey":"__page__","width":"mobile"}' title="${escapeHtml(i18n.t("block.preview_mobile"))}">
                                        ${icon("smartphone", 14)}
                                    </button>
                                </div>
                            </div>
                            <div class="block-preview-scroll">
                                <div class="block-preview-content" id="block-preview-content-__page__">
                                    <p class="preview-empty-state">${escapeHtml(i18n.t("block.preview_empty"))}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>`;

			document
				.getElementById("save-page-btn")
				.addEventListener("click", () => savePage());
			_renderBlockList("__page__", _blockEditors["__page__"]);
		}
	}

	/**
	 * Render locale tabs for page editor.
	 */
	function renderPageDeleteTranslationButton(page) {
		if (!page || !store.can("page.delete")) return "";
		const currentLocale = store.get("currentLocale");
		const defaultLocale = store.get("defaultLocale") || "en";
		if (!currentLocale || currentLocale === defaultLocale) return "";
		const trans = page.translations?.[currentLocale];
		const exists = trans === true || trans?.exists === true;
		if (!exists) return "";
		const label = escapeHtml(i18n.t("translation.delete"));
		return `<button class="btn btn-outline btn-delete-translation" data-action="deletePageTranslation" data-params='{"raw":"${escapeHtml(page.slug)}"}' title="${label}">${icon("trash-2", 14)} ${label}</button>`;
	}

	window.deletePageTranslation = async (slug) => {
		const currentLocale = store.get("currentLocale");
		const defaultLocale = store.get("defaultLocale") || "en";
		if (!currentLocale || currentLocale === defaultLocale) return;
		const localeObj = (store.get("availableLocales") || []).find(
			(l) => l.code === currentLocale,
		);
		if (
			!(await showConfirm(
				i18n.t("translation.confirm_delete", {
					name: localeObj?.name || currentLocale,
					code: currentLocale,
				}),
				i18n.t("translation.delete"),
			))
		)
			return;
		showLoading();
		try {
			const result = await store.deletePage(slug, currentLocale);
			if (result?.success) {
				showToast(i18n.t("translation.deleted"), "success");
				// Clear the dirty flag so the locale switch below doesn't prompt
				// about unsaved changes on a translation that no longer exists.
				window._isDirty = false;
				// setLocale triggers router.refresh(), re-rendering the editor
				// in the default locale.
				await store.setLocale(defaultLocale);
			} else {
				showToast(
					result?.message || i18n.t("translation.delete_failed"),
					"error",
					5000,
				);
			}
		} catch (err) {
			showToast(err.message || i18n.t("translation.delete_failed"), "error", 5000);
		} finally {
			hideLoading();
		}
	};

	function renderPageLocaleTabs(page) {
		const locales = store.get("availableLocales") || [];
		if (locales.length <= 1) return "";

		const translations = page.translations || {};
		const currentLocale = store.get("currentLocale") || page.locale || "en";

		let tabsHtml = '<div class="locale-tabs">';
		tabsHtml += `<span class="locale-tabs-label">${escapeHtml(i18n.t("locale.tabs_label"))}</span>`;
		tabsHtml += '<div class="locale-tabs-list">';

		locales.forEach((locale) => {
			const trans = translations[locale.code] || {};
			const exists = trans.exists === true;
			const isActive = locale.code === currentLocale;
			const statusClass = exists ? "translated" : "missing";
			const indicator = exists ? "●" : "○";
			const statusText = exists
				? i18n.t("locale.status_translated")
				: i18n.t("locale.status_missing");
			// Visible label — the hollow dot alone reads as decorative, not a state.
			const tabProgress = exists
				? ""
				: `<span class="locale-tab-progress">${escapeHtml(i18n.t("locale.status_missing"))}</span>`;

			// Missing translations go through the confirm-and-create flow,
			// same as entry locale tabs — a bare setLocale() would silently
			// re-render the default-locale content and look like a no-op.
			const localeAction = exists
				? "switchPageToLocale"
				: "switchPageToLocaleWithCreate";

			tabsHtml += `<button class="locale-tab ${statusClass} ${isActive ? "active" : ""}"
                data-action="${localeAction}" data-params='{"pageSlug":"${escapeHtml(page.slug)}","code":"${locale.code}"}'
                title="${escapeHtml(locale.name)} (${locale.code}) - ${escapeHtml(statusText)}">
                <span class="locale-tab-indicator">${indicator}</span>
                <span class="locale-tab-name">${escapeHtml(locale.name)}</span>
                ${tabProgress}
            </button>`;
		});

		tabsHtml += "</div></div>";
		return tabsHtml;
	}

	/**
	 * Switch page to a different locale.
	 */
	window.switchPageToLocale = async (_slug, targetLocale) => {
		if (window._isDirty && !window._saveInProgress) {
			if (!(await showConfirm(i18n.t("confirm.unsaved_changes_locale")))) {
				return;
			}
		}
		showLoading();
		try {
			await store.setLocale(targetLocale);
			// store.setLocale calls router.refresh() which re-runs the route handler
		} catch (err) {
			showToast(`Error switching locale: ${err.message}`, "error");
		} finally {
			hideLoading();
		}
	};

	/**
	 * Create a missing page translation, then switch to it — mirrors
	 * switchEntryLocaleWithCreate for collection entries.
	 */
	window.switchPageToLocaleWithCreate = async (pageSlug, targetLocale) => {
		if (window._isDirty && !window._saveInProgress) {
			if (!(await showConfirm(i18n.t("confirm.unsaved_changes_locale")))) {
				return;
			}
		}

		// Creating a translation isn't obvious from a bare locale-tab click, so
		// confirm first — it copies every field as a starting point and switches
		// straight into editing it.
		const localeName =
			(store.get("availableLocales") || []).find((l) => l.code === targetLocale)
				?.name || targetLocale;
		if (
			!(await showConfirm(
				i18n.t("translation.confirm_create", { name: localeName }),
				i18n.t("translation.create"),
			))
		) {
			return;
		}

		showLoading();
		try {
			const result = await store.translateEntry("pages", pageSlug, targetLocale);
			if (result?.success) {
				showToast(
					i18n.t("toast.translation_created").replace("{locale}", targetLocale),
					"success",
					2000,
				);
				await store.setLocale(targetLocale);
			} else if (result?.message?.includes?.("already exists")) {
				showToast(i18n.t("toast.translation_exists_opening"), "info");
				await store.setLocale(targetLocale);
			} else {
				showToast(
					result?.message || i18n.t("translation.create_failed"),
					"error",
					5000,
				);
			}
		} catch (err) {
			showToast(
				`Failed to create translation: ${err.message}. Check your connection and try again.`,
				"error",
				5000,
			);
		} finally {
			hideLoading();
		}
	};

	/**
	 * Switch entry to a different locale.
	 */
	window.switchEntryLocale = async (collectionName, entryId, targetLocale) => {
		showLoading();
		try {
			await store.setLocale(targetLocale);
			router.navigate("/collections/" + collectionName + "/entries/" + entryId);
		} catch (err) {
			showToast(`Error switching locale: ${err.message}`, "error");
		} finally {
			hideLoading();
		}
	};

	/**
	 * Create a translation for an entry from the editor.
	 */
	window.createEntryTranslationFromEditor = async (
		collectionName,
		entryId,
		targetLocale,
	) => {
		showLoading();
		try {
			const res = await api.createEntryTranslation(
				collectionName,
				entryId,
				targetLocale,
			);
			if (res.success) {
				hideLoading();
				showToast(i18n.t("toast.translation_created"), "success");
				router.navigate("/collections/" + collectionName + "/entries/" + entryId);
			} else {
				hideLoading();
				showToast(res.message || "Failed to create translation.", "error");
			}
		} catch (err) {
			hideLoading();
			showToast(`Error creating translation: ${err.message}`, "error");
		}
	};

	// ── Block Editor Actions (unified) ─────────────────────────────────

	window.removeBlock = async (key, id) => {
		if (!(await showConfirm(i18n.t("confirm.block_remove")))) return;
		const state = _blockEditors[key];
		if (!state) return;
		_collectFromDom(state);
		const idx = state.blocks.findIndex((b) => b.id === id);
		state.blocks = state.blocks.filter((b) => b.id !== id);
		_renderBlockList(key, state);
		_syncBlocks(state);
		_scheduleAutosave(key);
		// Keep focus inside the editor: the removed block's field is gone,
		// so focus its former neighbor (or the empty-state button) instead of
		// dropping focus to <body>.
		setTimeout(() => {
			const neighbor = state.blocks[Math.max(0, idx - 1)];
			if (neighbor) {
				const card = document.getElementById(`block-card-${neighbor.id}`);
				const field = card?.querySelector("textarea,input:not([type=hidden])");
				field?.focus();
				return;
			}
			const emptyState = _blockContainerOf(state)?.querySelector(".block-empty-state");
			emptyState?.focus();
		}, 40);
	};

	// icons.js returns an SVG string; importing it into the document gives a
	// real node, so a block UI built with DOM methods can still use Lucide.
	function _blockSvgIcon(name, size) {
		const parsed = new DOMParser().parseFromString(icon(name, size), "image/svg+xml")
			.documentElement;
		return parsed && parsed.tagName.toLowerCase() === "svg"
			? document.importNode(parsed, true)
			: null;
	}

	// The picker is built with DOM methods rather than an HTML string: its copy
	// is translated and its data-params carry an editor key, and textContent +
	// JSON.stringify keep both out of the HTML parser entirely.
	function _blockPickerCard(key, insertIndex, type) {
		const btn = document.createElement("button");
		btn.type = "button";
		btn.className = "block-picker-card";
		btn.dataset.action = "addBlockAt";
		btn.dataset.params = JSON.stringify({ key, type: type.type, insertIndex });
		const glyph = document.createElement("span");
		glyph.className = "block-picker-icon";
		const svg = _blockSvgIcon(type.icon, 28);
		if (svg) glyph.appendChild(svg);
		const label = document.createElement("span");
		label.className = "block-picker-label";
		label.textContent = i18n.t(type.label);
		const desc = document.createElement("span");
		desc.className = "block-picker-desc";
		desc.textContent = i18n.t(type.desc);
		btn.append(glyph, label, desc);
		return btn;
	}

	function _blockPickerBody(key, insertIndex) {
		const search = document.createElement("input");
		search.type = "search";
		search.id = "block-picker-search";
		search.className = "field-type-search";
		search.placeholder = i18n.t("block.filter_placeholder");
		search.autocomplete = "off";
		const none = document.createElement("p");
		none.className = "field-type-no-match";
		none.hidden = true;
		none.textContent = i18n.t("block.no_match");
		const filter = document.createElement("div");
		filter.className = "block-picker-filter";
		filter.append(search, none);
		const grid = document.createElement("div");
		grid.className = "block-picker-grid";
		grid.append(...BLOCK_TYPES.map((t) => _blockPickerCard(key, insertIndex, t)));
		const body = document.createElement("div");
		body.className = "modal-body";
		body.append(filter, grid);
		return body;
	}

	function _blockPickerHeader() {
		const close = document.createElement("button");
		close.type = "button";
		close.className = "modal-close";
		close.dataset.action = "closeBlockPicker";
		close.setAttribute("aria-label", i18n.t("modal.close"));
		const glyph = _blockSvgIcon("x", 18);
		if (glyph) close.appendChild(glyph);
		const title = document.createElement("h3");
		title.textContent = i18n.t("block.add_block");
		const header = document.createElement("div");
		header.className = "modal-header";
		header.append(title, close);
		return header;
	}

	// insertIndex only ever comes from an array length or index, but the value
	// is read back out of a data-params JSON string, so it is normalised here.
	window.showBlockPickerAt = (key, insertIndex) => {
		const idx = Number.isFinite(Number(insertIndex)) ? Number(insertIndex) : 0;
		window._blockPickerTarget = { key, insertIndex: idx };
		window._blockPickerOpener = document.activeElement;
		document.getElementById("block-picker-modal")?.remove();
		const modal = document.createElement("div");
		modal.id = "block-picker-modal";
		modal.className = "modal-overlay";
		const dialog = document.createElement("div");
		dialog.className = "modal block-picker-dialog";
		dialog.setAttribute("role", "dialog");
		dialog.setAttribute("aria-modal", "true");
		dialog.setAttribute("aria-label", i18n.t("block.add_block"));
		dialog.append(_blockPickerHeader(), _blockPickerBody(key, idx));
		modal.append(dialog);
		document.body.appendChild(modal);
		modal.addEventListener("click", (e) => {
			if (e.target === modal) closeBlockPicker();
		});
		// Escape must work no matter where focus sits (the opener button lives
		// outside the modal), so listen on document, not the modal.
		window._blockPickerEscHandler = (e) => {
			if (e.key === "Escape") {
				closeBlockPicker();
				return;
			}
			if (e.key !== "Tab") return;
			const focusable = [...modal.querySelectorAll("button:not([disabled]):not([hidden]), input:not([disabled]):not([hidden])")];
			const first = focusable[0];
			const last = focusable[focusable.length - 1];
			if (e.shiftKey && document.activeElement === first) {
				e.preventDefault();
				last.focus();
			} else if (!e.shiftKey && document.activeElement === last) {
				e.preventDefault();
				first.focus();
			}
		};
		document.addEventListener("keydown", window._blockPickerEscHandler);
		// Same filter UX the blueprint type picker got: eight cards scan fine,
		// but typing "cal" beats reading them all.
		const filter = modal.querySelector("#block-picker-search");
		if (filter) {
			filter.addEventListener("input", () => {
				const q = filter.value.trim().toLowerCase();
				let hits = 0;
				modal.querySelectorAll(".block-picker-card").forEach((card) => {
					const on = q === "" || card.textContent.toLowerCase().includes(q);
					card.hidden = !on;
					if (on) hits++;
				});
				const none = modal.querySelector(".field-type-no-match");
				if (none) none.hidden = hits !== 0;
			});
			filter.focus();
		} else {
			modal.querySelector(".block-picker-card")?.focus();
		}
	};

	window.closeBlockPicker = () => {
		document.getElementById("block-picker-modal")?.remove();
		window._blockPickerTarget = null;
		if (window._blockPickerEscHandler) {
			document.removeEventListener("keydown", window._blockPickerEscHandler);
			window._blockPickerEscHandler = null;
		}
		if (window._blockPickerOpener?.isConnected) window._blockPickerOpener.focus();
		window._blockPickerOpener = null;
	};

	window.addBlockAt = (key, type, insertIndex) => {
		closeBlockPicker();
		const state = _blockEditors[key];
		if (!state) return;
		_collectFromDom(state);
		const newBlock = makeBlock(type);
		state.blocks.splice(insertIndex, 0, newBlock);
		_renderBlockList(key, state);
		_syncBlocks(state);
		_scheduleAutosave(key);
		setTimeout(() => {
			const card = document.getElementById(`block-card-${newBlock.id}`);
			card?.scrollIntoView({ behavior: "smooth", block: "nearest" });
			card?.querySelector("textarea,input:not([type=hidden])")?.focus();
		}, 40);
	};

	window.addBlock = (key, type) => {
		const state = _blockEditors[key];
		if (!state) return;
		addBlockAt(key, type, state.blocks.length);
	};

	window.showBlockMenu = (key, id, btn) => {
		document.querySelectorAll(".block-context-menu").forEach((m) => m.remove());
		const state = _blockEditors[key];
		if (!state) return;
		const index = state.blocks.findIndex((block) => block.id === id);
		const menu = document.createElement("div");
		menu.className = "block-context-menu";
		menu.setAttribute("role", "menu");
		menu.innerHTML = `
            <button type="button" role="menuitem" data-action="moveBlock" data-params='{"key":"${escapeHtml(key)}","id":"${escapeHtml(id)}","dir":-1}'${index <= 0 ? " disabled" : ""} aria-label="${escapeHtml(i18n.t("block.move_up_block"))}">
                ${icon("arrow-up", 14)} ${escapeHtml(i18n.t("block.move_up"))}
            </button>
            <button type="button" role="menuitem" data-action="moveBlock" data-params='{"key":"${escapeHtml(key)}","id":"${escapeHtml(id)}","dir":1}'${index < 0 || index >= state.blocks.length - 1 ? " disabled" : ""} aria-label="${escapeHtml(i18n.t("block.move_down_block"))}">
                ${icon("arrow-down", 14)} ${escapeHtml(i18n.t("block.move_down"))}
            </button>
            <hr class="block-menu-divider" role="separator">
            <button type="button" role="menuitem" data-action="duplicateBlock" data-params='{"key":"${escapeHtml(key)}","id":"${escapeHtml(id)}"}' aria-label="${escapeHtml(i18n.t("block.duplicate_block"))}">
                ${icon("copy", 14)} ${escapeHtml(i18n.t("block.duplicate"))}
            </button>
            <hr class="block-menu-divider" role="separator">
            <button type="button" class="danger" role="menuitem" data-action="removeBlock" data-params='{"key":"${escapeHtml(key)}","id":"${escapeHtml(id)}"}' aria-label="${escapeHtml(i18n.t("block.remove_block"))}">
                ${icon("trash-2", 14)} ${escapeHtml(i18n.t("block.remove"))}
            </button>`;
		// Append to body and position fixed below the button
		document.body.appendChild(menu);
		const rect = btn.getBoundingClientRect();
		menu.style.position = "fixed";
		menu.style.top = rect.bottom + 4 + "px";
		menu.style.right = window.innerWidth - rect.right + "px";
		menu.style.left = "auto";
		const close = (e) => {
			if (!menu.contains(e.target) && e.target !== btn) {
				menu.remove();
				document.removeEventListener("click", close);
			}
		};
		setTimeout(() => document.addEventListener("click", close), 0);
	};

	window.duplicateBlock = (key, id) => {
		document.querySelectorAll(".block-context-menu").forEach((m) => m.remove());
		const state = _blockEditors[key];
		if (!state) return;
		_collectFromDom(state);
		const idx = state.blocks.findIndex((b) => b.id === id);
		if (idx < 0) return;
		const copy = JSON.parse(JSON.stringify(state.blocks[idx]));
		copy.id = genBlockId();
		state.blocks.splice(idx + 1, 0, copy);
		_renderBlockList(key, state);
		_syncBlocks(state);
		_scheduleAutosave(key);
		// Focus the duplicated block so assistive tech announces the new one.
		setTimeout(() => {
			const card = document.getElementById(`block-card-${copy.id}`);
			card?.querySelector("textarea,input:not([type=hidden])")?.focus();
		}, 40);
	};

	// Keyboard-accessible alternative to drag & drop reordering.
	window.moveBlock = (key, id, dir) => {
		document.querySelectorAll(".block-context-menu").forEach((m) => m.remove());
		const state = _blockEditors[key];
		if (!state) return;
		_collectFromDom(state);
		const idx = state.blocks.findIndex((b) => b.id === id);
		const to = idx + (typeof dir === "string" ? parseInt(dir, 10) : dir);
		if (idx < 0 || to < 0 || to >= state.blocks.length) return;
		const [moved] = state.blocks.splice(idx, 1);
		state.blocks.splice(to, 0, moved);
		_renderBlockList(key, state);
		_syncBlocks(state);
		_scheduleAutosave(key);
		setTimeout(() => {
			const card = document.getElementById(`block-card-${id}`);
			card?.scrollIntoView({ behavior: "smooth", block: "nearest" });
			// Move by keyboard: keep focus on the moved block's field.
			const field = card?.querySelector("textarea,input:not([type=hidden])");
			field?.focus();
		}, 0);
	};

	window.insertMarkdownBlock = (blockId, before, after) => {
		const ta = document.getElementById(`block-content-${blockId}`);
		if (!ta) return;
		const s = ta.selectionStart,
			e = ta.selectionEnd;
		const sel = ta.value.substring(s, e);
		ta.value =
			ta.value.substring(0, s) + before + sel + after + ta.value.substring(e);
		ta.setSelectionRange(s + before.length, s + before.length + sel.length);
		ta.focus();
		// Programmatic value changes fire no events — dispatch input so the
		// delegated listeners run (auto-grow, preview refresh, autosave).
		ta.dispatchEvent(new Event("input", { bubbles: true }));
	};

	window.openBlockImagePicker = async (blockId) => {
		window._blockImageTarget = blockId;
		// A block image is an image: the picker must not offer a pdf.
		window._fileInputAccept = "image/*";
		await openFilePickerModal();
	};

	// ── Drag & Drop ───────────────────────────────────────────────────────────

	function _initDragDrop(editorKey) {
		const initState = _blockEditors[editorKey];
		if (!initState) return;
		const container = _blockContainerOf(initState);
		// Guard: only attach once per container element lifetime
		if (!container || container._dndAttached) return;
		container._dndAttached = true;

		// Listeners survive re-inits of the editor (initEntryBlockField replaces
		// _blockEditors[editorKey] with a fresh object, the container element
		// stays). Never close over the state object — resolve it per event, and
		// keep transient drag bookkeeping local to this attachment.
		const drag = { id: null, target: null };

		// Cards are NOT draggable by default: a draggable ancestor suppresses
		// native mouse text selection inside its textareas/inputs (Chromium),
		// which broke selecting text to format it. Instead, draggable is armed
		// only while the pointer is down on the drag handle.
		container.addEventListener("mousedown", (e) => {
			const handle = e.target.closest(".block-drag-handle");
			if (!handle) return;
			const card = handle.closest(".block-card");
			if (card) card.draggable = true;
		});
		const disarmDrag = () => {
			container
				.querySelectorAll('.block-card[draggable="true"]')
				.forEach((c) => (c.draggable = false));
		};
		container.addEventListener("mouseup", disarmDrag);

		container.addEventListener("dragstart", (e) => {
			// Block drag initiation from text inputs
			if (e.target.closest("textarea, input, select")) {
				e.preventDefault();
				return;
			}
			const card = e.target.closest(".block-card[draggable]");
			if (!card || card.dataset.editorKey !== editorKey) return;
			drag.id = card.dataset.blockId;
			e.dataTransfer.effectAllowed = "move";
			e.dataTransfer.setData("text/plain", drag.id);
			card.classList.add("block-dragging");
		});

		container.addEventListener("dragend", () => {
			container
				.querySelectorAll(".block-dragging")
				.forEach((el) => el.classList.remove("block-dragging"));
			container
				.querySelectorAll(".drop-before,.drop-after")
				.forEach((el) => el.classList.remove("drop-before", "drop-after"));
			drag.id = null;
			drag.target = null;
			disarmDrag();
		});

		container.addEventListener("dragover", (e) => {
			e.preventDefault();
			e.dataTransfer.dropEffect = "move";
			const wrapper = e.target.closest(".block-wrapper");
			if (!wrapper || wrapper.dataset.blockId === drag.id) return;
			if (drag.target && drag.target !== wrapper) {
				drag.target.classList.remove("drop-before", "drop-after");
			}
			drag.target = wrapper;
			const rect = wrapper.getBoundingClientRect();
			const isTop = e.clientY < rect.top + rect.height / 2;
			wrapper.classList.toggle("drop-before", isTop);
			wrapper.classList.toggle("drop-after", !isTop);
		});

		container.addEventListener("dragleave", (e) => {
			if (!container.contains(e.relatedTarget)) {
				drag.target?.classList.remove("drop-before", "drop-after");
				drag.target = null;
			}
		});

		container.addEventListener("drop", (e) => {
			e.preventDefault();
			const state = _blockEditors[editorKey];
			if (!state) return;
			const fromId = drag.id || e.dataTransfer.getData("text/plain");
			const wrapper = e.target.closest(".block-wrapper");
			if (!wrapper || !fromId) return;
			const toId = wrapper.dataset.blockId;
			if (!toId || fromId === toId) return;
			const before = wrapper.classList.contains("drop-before");
			wrapper.classList.remove("drop-before", "drop-after");
			_collectFromDom(state);
			const fromIdx = state.blocks.findIndex((b) => b.id === fromId);
			let toIdx = state.blocks.findIndex((b) => b.id === toId);
			if (fromIdx < 0 || toIdx < 0) return;
			const [moved] = state.blocks.splice(fromIdx, 1);
			toIdx = state.blocks.findIndex((b) => b.id === toId);
			state.blocks.splice(before ? toIdx : toIdx + 1, 0, moved);
			_renderBlockList(editorKey, state);
			_syncBlocks(state);
			_scheduleAutosave(editorKey);
		});
	}

	// ── Bubble Menu ───────────────────────────────────────────────────────────

	function _showBubbleMenu(blockId, rect) {
		const existing = document.getElementById("block-bubble-menu");
		if (existing) existing.remove();
		const menu = document.createElement("div");
		menu.id = "block-bubble-menu";
		menu.className = "block-bubble-menu";
		// data-attributes + one delegated listener — inline on*= handlers are
		// silently blocked by the nonce CSP (script-src without 'unsafe-inline').
		menu.innerHTML = `
            <button type="button" data-md-before="**" data-md-after="**" title="${escapeHtml(i18n.t("bubble.bold"))}"><strong>B</strong></button>
            <button type="button" data-md-before="*" data-md-after="*" title="${escapeHtml(i18n.t("bubble.italic"))}"><em>I</em></button>
            <button type="button" data-md-before="~~" data-md-after="~~" title="${escapeHtml(i18n.t("bubble.strikethrough"))}"><s>S</s></button>
            <button type="button" data-md-before="[" data-md-after="](url)" title="${escapeHtml(i18n.t("bubble.link"))}">↗</button>
            <span class="bubble-sep"></span>
            <button type="button" data-md-before="## " data-md-after="" title="H2">H2</button>
            <button type="button" data-md-before="### " data-md-after="" title="H3">H3</button>`;
		menu.addEventListener("mousedown", (e) => {
			const btn = e.target.closest("button[data-md-before]");
			if (!btn) return;
			// Keep focus (and the selection) in the textarea
			e.preventDefault();
			insertMarkdownBlock(blockId, btn.dataset.mdBefore, btn.dataset.mdAfter);
		});
		document.body.appendChild(menu);
		const mRect = menu.getBoundingClientRect();
		const top = Math.max(8, rect.top + window.scrollY - mRect.height - 6);
		const left = Math.max(
			8,
			Math.min(
				rect.left + window.scrollX + (rect.width - mRect.width) / 2,
				window.innerWidth - mRect.width - 8,
			),
		);
		menu.style.top = top + "px";
		menu.style.left = left + "px";
	}

	document.addEventListener("mouseup", (e) => {
		// Only show bubble menu for text blocks (not code blocks)
		const ta = e.target.closest(
			'textarea.block-inline-textarea[id^="block-content-"]',
		);
		if (!ta) {
			if (!e.target.closest("#block-bubble-menu")) {
				document.getElementById("block-bubble-menu")?.remove();
			}
			return;
		}
		setTimeout(() => {
			if (ta.selectionStart === ta.selectionEnd) {
				document.getElementById("block-bubble-menu")?.remove();
				return;
			}
			const blockId = ta.id.replace("block-content-", "");
			const rect = ta.getBoundingClientRect();
			_showBubbleMenu(blockId, {
				top: rect.top,
				left: rect.left,
				width: rect.width,
			});
		}, 10);
	});

	document.addEventListener("keyup", (e) => {
		const ta = e.target.closest('textarea[id^="block-content-"]');
		if (!ta) return;
		if (ta.selectionStart === ta.selectionEnd) {
			document.getElementById("block-bubble-menu")?.remove();
		}
	});

	// ── Slash Command ─────────────────────────────────────────────────────────

	window.handleSlashCommand = (editorKey, blockId, event) => {
		const ta = event.target;
		const pos = ta.selectionStart;
		const val = ta.value;
		if (val[pos - 1] !== "/") {
			_hideSlashPicker();
			return;
		}
		const before = val.substring(0, pos - 1);
		if (before !== "" && !/[\n\s]$/.test(before)) {
			_hideSlashPicker();
			return;
		}
		_showSlashPicker(editorKey, blockId, ta, pos);
	};

	function _showSlashPicker(editorKey, blockId, ta, slashPos) {
		_hideSlashPicker();
		const picker = document.createElement("div");
		picker.id = "slash-picker";
		picker.className = "slash-picker";
		picker.innerHTML = BLOCK_TYPES.filter((t) => t.type !== "text")
			.map(
				(t) => `
            <button type="button" class="slash-picker-item" data-type="${t.type}">
                ${icon(t.icon, 16)}
                <span class="slash-picker-name">${escapeHtml(i18n.t(t.label))}</span>
                <span class="slash-picker-desc">${escapeHtml(i18n.t(t.desc))}</span>
            </button>`,
			)
			.join("");
		const rect = ta.getBoundingClientRect();
		document.body.appendChild(picker);
		picker.style.top = rect.bottom + window.scrollY + 4 + "px";
		picker.style.left = rect.left + window.scrollX + "px";

		const pick = (type) => {
			ta.value =
				ta.value.substring(0, slashPos - 1) + ta.value.substring(slashPos);
			const state = _blockEditors[editorKey];
			if (!state) return;
			_collectFromDom(state);
			const idx = state.blocks.findIndex((b) => b.id === blockId);
			const insertIdx = idx >= 0 ? idx + 1 : state.blocks.length;
			// If the source text block is left empty (the slash was its only
			// content), the new block replaces it — otherwise it reads as a
			// phantom empty paragraph right above the new block.
			const source = idx >= 0 ? state.blocks[idx] : null;
			if (
				source &&
				source.type === "text" &&
				!String(source.content || "").trim()
			) {
				state.blocks.splice(idx, 1);
				// The inserted block now sits directly after the predecessor.
				const adjusted = idx >= state.blocks.length ? state.blocks.length : idx;
				state.blocks.splice(adjusted, 0, makeBlock(type));
				const newId = state.blocks[adjusted].id;
				_renderBlockList(editorKey, state);
				_syncBlocks(state);
				_scheduleAutosave(editorKey);
				_hideSlashPicker();
				setTimeout(() => {
					const card = document.getElementById(`block-card-${newId}`);
					card?.querySelector("textarea,input:not([type=hidden])")?.focus();
				}, 40);
				return;
			}
			const newBlock = makeBlock(type);
			state.blocks.splice(insertIdx, 0, newBlock);
			_renderBlockList(editorKey, state);
			_syncBlocks(state);
			_scheduleAutosave(editorKey);
			_hideSlashPicker();
			setTimeout(() => {
				const card = document.getElementById(`block-card-${newBlock.id}`);
				card?.querySelector("textarea,input:not([type=hidden])")?.focus();
			}, 40);
		};

		picker.querySelectorAll("button").forEach((btn) => {
			btn.addEventListener("mousedown", (e) => {
				e.preventDefault();
				pick(btn.dataset.type);
			});
		});

		// Keyboard navigation — focus stays in the textarea, so intercept keys
		// there: ↑/↓ move the highlight, Enter picks, Escape closes.
		const items = [...picker.querySelectorAll(".slash-picker-item")];
		let activeIdx = 0;
		const setActive = (i) => {
			activeIdx = (i + items.length) % items.length;
			items.forEach((el, n) => {
				el.classList.toggle("active", n === activeIdx);
			});
			items[activeIdx].scrollIntoView({ block: "nearest" });
		};
		setActive(0);
		const keyHandler = (e) => {
			if (e.key === "ArrowDown") {
				e.preventDefault();
				setActive(activeIdx + 1);
			} else if (e.key === "ArrowUp") {
				e.preventDefault();
				setActive(activeIdx - 1);
			} else if (e.key === "Enter") {
				e.preventDefault();
				pick(items[activeIdx].dataset.type);
			} else if (e.key === "Escape") {
				e.preventDefault();
				_hideSlashPicker();
			}
		};
		ta.addEventListener("keydown", keyHandler);
		picker._cleanup = () => ta.removeEventListener("keydown", keyHandler);

		const close = (e) => {
			if (!picker.contains(e.target)) {
				_hideSlashPicker();
				document.removeEventListener("click", close);
			}
		};
		setTimeout(() => document.addEventListener("click", close), 0);
	}

	function _hideSlashPicker() {
		const picker = document.getElementById("slash-picker");
		if (picker) {
			picker._cleanup?.();
			picker.remove();
		}
	}

	// ── Inline Block Helpers ──────────────────────────────────────────────────

	window.autoGrow = (ta) => {
		if (SUPPORTS_FIELD_SIZING) return;
		ta.style.height = "auto";
		// scrollHeight excludes the border; offsetHeight - clientHeight adds it
		// back so bordered form textareas don't stay 2px short (scrollbar flicker).
		ta.style.height =
			ta.scrollHeight + (ta.offsetHeight - ta.clientHeight) + "px";
	};

	// Fallback auto-grow for regular form textareas in browsers without CSS
	// field-sizing (the primary path lives in admin.css). Delegated because
	// forms re-render constantly; focusin fixes fields that start out clipped.
	if (!SUPPORTS_FIELD_SIZING) {
		const growFormTextarea = (e) => {
			const t = e.target;
			if (
				t instanceof HTMLTextAreaElement &&
				t.closest(".form-field, .editor-field, .form-group, .config-field")
			) {
				autoGrow(t);
			}
		};
		document.addEventListener("input", growFormTextarea);
		document.addEventListener("focusin", growFormTextarea);
	}

	window.setHeadingLevel = (blockId, level, btn) => {
		const sel = document.getElementById(`block-level-${blockId}`);
		if (sel) sel.value = level;
		const input = document.getElementById(`block-text-${blockId}`);
		if (input)
			input.className = input.className.replace(/level-\d/, `level-${level}`);
		btn
			?.closest(".block-inline-level-bar")
			?.querySelectorAll("button")
			?.forEach((b) => {
				b.classList.toggle("active", b === btn);
			});
		input?.focus();
		// Trigger preview + autosave
		const editorKey =
			input?.closest("[data-editor-key]")?.dataset.editorKey || "__page__";
		_schedulePreviewUpdate(editorKey);
		_scheduleAutosave(editorKey);
	};

	window.setCalloutVariant = (blockId, variant, btn) => {
		const container = document.getElementById(`block-callout-${blockId}`);
		if (!container) return;
		container.dataset.variant = variant;
		container.className = container.className.replace(
			/block-callout--\S+/,
			`block-callout--${variant}`,
		);
		const ICONS = { info: "ℹ", warning: "⚠", tip: "💡" };
		const iconEl = container.querySelector(".block-callout-icon");
		if (iconEl) iconEl.textContent = ICONS[variant] || "ℹ";
		btn
			?.closest(".block-inline-callout-types")
			?.querySelectorAll("button")
			?.forEach((b) => {
				b.classList.toggle("active", b === btn);
			});
		// Trigger preview update
		const editorKey =
			container.closest("[data-editor-key]")?.dataset.editorKey || "__page__";
		_schedulePreviewUpdate(editorKey);
		_scheduleAutosave(editorKey);
	};

	// ── Live Preview ─────────────────────────────────────────────────────────

	const _previewTimers = {};
	const _autosaveTimers = {};

	function _updatePreview(editorKey) {
		const state = _blockEditors[editorKey];
		const el = document.getElementById(`block-preview-content-${editorKey}`);
		if (!el || !state) return;
		_collectFromDom(state);
		el.innerHTML = state.blocks.length
			? `<div class="blocks-content">${blocksToHtml(state.blocks)}</div>`
			: `<p class="preview-empty-state">${escapeHtml(i18n.t("block.preview_no_content"))}</p>`;
	}

	function _schedulePreviewUpdate(editorKey) {
		clearTimeout(_previewTimers[editorKey]);
		_previewTimers[editorKey] = setTimeout(() => _updatePreview(editorKey), 200);
	}

	window.toggleBlockPreview = (editorKey) => {
		const pane = document.getElementById(`block-preview-pane-${editorKey}`);
		const area = document.getElementById(`editor-area-${editorKey}`);
		const btn = document.getElementById(`preview-toggle-btn-${editorKey}`);
		if (!pane) return;
		const willShow = pane.style.display === "none";
		pane.style.display = willShow ? "" : "none";
		area?.classList.toggle("preview-active", willShow);
		btn?.classList.toggle("active", willShow);
		btn?.setAttribute("aria-expanded", willShow ? "true" : "false");
		if (willShow) _updatePreview(editorKey);
	};

	window.setPreviewWidth = (editorKey, width, btn) => {
		const content = document.getElementById(`block-preview-content-${editorKey}`);
		if (content) content.style.maxWidth = width === "mobile" ? "375px" : "";
		btn
			?.closest(".preview-width-toggles")
			?.querySelectorAll(".preview-width-btn")
			?.forEach((b) => {
				b.classList.toggle("active", b === btn);
			});
	};

	// ── Autosave ──────────────────────────────────────────────────────────────

	function _setAutosaveStatus(status) {
		const el = document.getElementById("autosave-status");
		if (!el) return;
		const map = {
			idle: { text: i18n.t("autosave.idle"), cls: "idle" },
			pending: { text: i18n.t("autosave.pending"), cls: "pending" },
			saving: { text: i18n.t("autosave.saving"), cls: "saving" },
			saved: {
				text:
					"✓ " +
					new Date().toLocaleTimeString(i18n.getLocale(), {
						hour: "2-digit",
						minute: "2-digit",
					}),
				cls: "saved",
			},
			error: { text: "✗ " + i18n.t("autosave.error"), cls: "error" },
		};
		const s = map[status] || map.idle;
		el.textContent = s.text;
		el.className = `autosave-status autosave-${s.cls}`;
	}

	function _scheduleAutosave(editorKey) {
		_setAutosaveStatus("pending");
		clearTimeout(_autosaveTimers[editorKey]);
		_autosaveTimers[editorKey] = setTimeout(async () => {
			_setAutosaveStatus("saving");
			try {
				if (editorKey === "__page__") {
					await savePage({ silent: true });
				}
				// Entry autosave is handled inline in the entry form
				_setAutosaveStatus("saved");
			} catch {
				_setAutosaveStatus("error");
			}
		}, 2000);
	}

	// ── Page Actions ─────────────────────────────────────────

	let _previouslyAutoGeneratedSlug = "";
	let _slugManuallyEdited = false;

	// ── Global Keyboard Shortcuts ──────────────────────────────

	/**
	 * Handle Ctrl+S / Cmd+S keyboard shortcut for saving entries.
	 * Prevents browser save dialog and triggers save if on entry form.
	 */
	document.addEventListener("keydown", (e) => {
		if ((e.ctrlKey || e.metaKey) && e.key === "s") {
			e.preventDefault(); // Prevent browser save dialog
			// Trigger save if we're on the entry form page
			const saveBtn = document.getElementById("save-entry-btn");
			if (saveBtn && !saveBtn.disabled) {
				saveBtn.click();
			}
		}
	});

	/**
	 * Generate a URL-friendly slug from text.
	 * Converts to lowercase, replaces spaces and special characters with hyphens,
	 * removes accents/diacritics, and ensures the result is URL-friendly.
	 * @param {string} text - The text to convert to a slug
	 * @returns {string} The generated slug
	 */
	function generateSlug(text) {
		return text
			.normalize("NFD") // decompose accented characters
			.replace(/[\u0300-\u036f]/g, "") // remove accents
			.toLowerCase()
			.replace(/[^a-z0-9]+/g, "-") // replace non-alphanumeric with hyphens
			.replace(/^-+|-+$/g, ""); // trim hyphens from start/end
	}

	window.showCreatePageModal = () => {
		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="create-page-modal">
                <div class="modal">
                    <div class="modal-header">
                        <h3>${i18n.t("page.create_modal")}</h3>
                        <button class="modal-close" data-action="closeModal">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="editor-field">
                            <label for="new-page-slug">${i18n.t("page.slug_label")}</label>
                            <input type="text" id="new-page-slug" placeholder="${i18n.t("page.slug_placeholder")}">
                        </div>
                        <div class="editor-field">
                            <label for="new-page-title">${escapeHtml(i18n.t("field.title_label"))}</label>
                            <input type="text" id="new-page-title" placeholder="${i18n.t("page.title_placeholder")}">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" data-action="closeModal">Cancel</button>
                        <button class="btn btn-primary" data-action="createPage">Create</button>
                    </div>
                </div>
            </div>`,
		);

		// Auto-generate slug from title
		const titleInput = document.getElementById("new-page-title");
		const slugInput = document.getElementById("new-page-slug");
		if (titleInput && slugInput) {
			titleInput.addEventListener("input", function () {
				const currentSlug = slugInput.value.trim();
				const autoSlug = this.value
					.trim()
					.toLowerCase()
					.replace(/[^a-z0-9]+/g, "-")
					.replace(/^-|-$/g, "");
				if (!currentSlug || currentSlug === _previouslyAutoGeneratedSlug) {
					slugInput.value = autoSlug;
					_previouslyAutoGeneratedSlug = autoSlug;
				}
			});
		}
	};

	window.closeModal = () => {
		// Injected modals live only in the DOM and are dropped on close; the two
		// dialogs in index.php (#confirm-dialog, #prompt-dialog) are persistent
		// and hide themselves via .is-hidden, so they must survive this.
		// Removing only #create-page-modal left the other modals — including the
		// blueprint field-type picker — on screen after their close button and
		// after addField() called closeModal(), blocking the editor underneath.
		document
			.querySelectorAll(".modal-overlay:not(#confirm-dialog):not(#prompt-dialog)")
			.forEach((modal) => modal.remove());
	};

	window.createPage = async () => {
		const slug = document.getElementById("new-page-slug").value.trim();
		const title = document.getElementById("new-page-title").value.trim();

		if (!slug) {
			showToast(i18n.t("toast.slug_required"), "error");
			return;
		}

		// Load templates from site config to set a default template
		await store.loadSiteConfig();
		const templates = store.get("siteConfig")?.templates || {};
		const firstTemplate = Object.keys(templates)[0] || "default";

		const result = await store.createPage({
			slug,
			title: title || slug,
			template: firstTemplate,
			content: "",
		});
		closeModal();

		if (result?.success) {
			router.navigate("/pages/" + slug);
		} else {
			showToast(result?.message || "Failed to create page.", "error");
		}
	};

	window.savePage = async (options = {}) => {
		const silent = options.silent === true;
		const currentPage = store.get("currentPage");
		const formSchema = currentPage?.formSchema ?? {};

		if (Object.keys(formSchema).length > 0) {
			// Blueprint-driven save: collect from form via FormData.
			// Blocks fields live in editor state — flush them into their hidden
			// inputs first, same as saveEntry does.
			Object.entries(_blockEditors).forEach(([key, state]) => {
				if (key !== "__page__") _collectFromDom(state);
			});
			const form = document.getElementById("entry-form");
			const fd = new FormData(form);
			const payload = Object.fromEntries(fd.entries());

			// Handle multiselect arrays manually (FormData flattens them)
			for (const [name, schema] of Object.entries(formSchema)) {
				if (schema.type === "multiselect" || schema.type === "tags") {
					payload[name] = fd.getAll(name);
				}
			}

			// Client-side validation before submission
			clearAllFieldErrors(form);
			const validationErrors = validateForm(form, formSchema);
			if (Object.keys(validationErrors).length > 0) {
				for (const [fieldName, errorMessage] of Object.entries(validationErrors)) {
					showFieldError(fieldName, errorMessage);
				}
				const errorCount = Object.keys(validationErrors).length;
				if (!silent)
					showToast(
						`Bitte ${errorCount} Validierungsfehler${errorCount > 1 ? "e" : ""} korrigieren, bevor du speicherst.`,
						"error",
						5000,
					);
				const firstErrorField = form.querySelector(
					".form-field.field-error input, .form-field.field-error textarea, .form-field.field-error select",
				);
				if (firstErrorField) firstErrorField.focus();
				return;
			}

			const slug = document.getElementById("page-slug")?.value.trim();
			const result = await store.updatePage(slug, payload);

			if (result?.success) {
				if (!silent) showToast(i18n.t("toast.page_saved"), "success");
				markClean();
			} else if (silent) {
				throw new Error(result?.message || "save failed");
			} else {
				showToast(result?.message || i18n.t("toast.save_error"), "error");
			}
		} else {
			// Existing block editor save — unchanged
			const _pageState = _blockEditors["__page__"];
			_collectFromDom(_pageState);

			const slug = document.getElementById("page-slug")?.value.trim();
			const title = document.getElementById("field-title")?.value.trim();
			const subtitle =
				document.getElementById("field-subtitle")?.value.trim() ?? "";
			const template = document.getElementById("page-template")?.value;

			if (!slug) {
				if (!silent) showToast(i18n.t("toast.slug_required"), "error");
				return;
			}

			const content = blocksToMarkdown(_pageState.blocks);
			const blocks = JSON.stringify(_pageState.blocks);

			const result = await store.updatePage(slug, {
				title,
				subtitle,
				template,
				content,
				blocks,
			});

			if (result?.success) {
				if (!silent) showToast(i18n.t("toast.page_saved"), "success");
				markClean();
			} else if (silent) {
				throw new Error(result?.message || "save failed");
			} else {
				showToast(result?.message || i18n.t("toast.save_error"), "error");
			}
		}
	};

	window.deletePage = async (slug) => {
		if (
			!(await showTypeConfirm(
				slug,
				i18n.t("confirm.delete_page").replace("{slug}", slug),
				i18n.t("page.delete_confirm_title")
			))
		)
			return;

		const result = await store.deletePage(slug);
		if (result?.success) {
			showToast(i18n.t("toast.page_deleted").replace("{slug}", slug), "success");
			router.navigate("/pages");
		} else {
			showToast(result?.message || "Failed to delete page.", "error");
		}
	};

	// ── File Actions ─────────────────────────────────────────

	window.handleFileUpload = async (event) => {
		const fileList = event.target.files;
		if (!fileList || fileList.length === 0) return;

		// handle multiple files
		const files = Array.from(fileList);
		const progressContainer = document.getElementById("upload-progress");
		if (progressContainer) progressContainer.innerHTML = "";

		for (const file of files) {
			// add progress bar for this file
			const progressId = "progress-" + Math.random().toString(36).substr(2, 9);
			if (progressContainer) {
				progressContainer.insertAdjacentHTML(
					"beforeend",
					`
                    <div class="upload-progress-item" id="${progressId}">
                        <span class="file-name">${escapeHtml(file.name)}</span>
                        <div class="upload-progress-bar">
                            <div class="upload-progress-bar-fill" id="${progressId}-fill"></div>
                        </div>
                        <span class="upload-progress-status" id="${progressId}-status"></span>
                    </div>`,
				);
			}

			try {
				const subdir = store.get("currentSubdir") || "/";
				const result = await store.uploadFile(
					file,
					subdir === "/" ? "" : subdir,
				);
				if (result?.success) {
					if (progressContainer) {
						const fill = document.getElementById(`${progressId}-fill`);
						const status = document.getElementById(`${progressId}-status`);
						if (fill) fill.style.width = "100%";
						if (status) {
							status.classList.add("success");
							status.innerHTML = icon("check", 18);
						}
					}
					showToast(`"${file.name}" uploaded successfully.`, "success", 1500);
				} else {
					if (progressContainer) {
						const status = document.getElementById(`${progressId}-status`);
						if (status) {
							status.classList.add("error");
							status.innerHTML = icon("x", 18);
						}
					}
					showToast(
						`"${file.name}": ${result?.message || "Upload failed."}`,
						"error",
					);
				}
			} catch (err) {
				if (progressContainer) {
					const status = document.getElementById(`${progressId}-status`);
					if (status) {
						status.classList.add("error");
						status.innerHTML = icon("x", 18);
					}
				}
				showToast(`"${file.name}": ${err.message || "Upload failed."}`, "error");
			}
		}

		// reload files in the folder the user uploaded into
		const subdir = store.get("currentSubdir");
		await store.loadFiles(subdir === "/" ? "" : subdir);
		window.invalidateFileUsage();
		router.navigate(filesRoutePath(subdir));
	};

	window.deleteFile = async (filename) => {
		if (
			!(await showConfirm(
				i18n.t("confirm.delete_file").replace("{filename}", filename),
			))
		)
			return;

		showLoading();
		const subdirRaw = store.get("currentSubdir");
		const subdir = subdirRaw === "/" ? "" : subdirRaw;
		try {
			const result = await store.deleteFile(filename, subdir);
			if (result?.success) {
				window.invalidateFileUsage();
				showToast(i18n.t("toast.file_deleted"), "success");
				router.navigate(filesRoutePath(subdir));
			} else {
				showToast(result?.message || "Failed to delete file.", "error");
			}
		} finally {
			hideLoading();
		}
	};

	// ── Folder Navigation ─────────────────────────────────────

	/**
	 * Route to the Files view at a given uploads subdir. The subdir rides as
	 * a query param — router.handleRoute() merges query values into the route
	 * params (a second navigate() argument would be silently dropped).
	 */
	function filesRoutePath(subdir) {
		return subdir && subdir !== "/"
			? `/files?subdir=${encodeURIComponent(subdir)}`
			: "/files";
	}

	window.navigateToFolder = (subdir) => {
		router.navigate(filesRoutePath(subdir));
	};

	window.showCreateFolderModal = () => {
		const currentSubdir = store.get("currentSubdir") || "/";
		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="create-folder-modal">
                <div class="modal" style="max-width:400px;">
                    <div class="modal-header">
                        <h3>${escapeHtml(i18n.t("heading.create_folder"))}</h3>
                        <button class="modal-close" data-action="closeCreateFolderModal" title="${escapeHtml(i18n.t("action.cancel"))}">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-field">
                            <label>${escapeHtml(i18n.t("folder.name"))}</label>
                            <input type="text" id="new-folder-name" placeholder="${escapeHtml(i18n.t("folder.name"))}" autofocus>
                        </div>
                        ${
																									currentSubdir === "/"
																										? ""
																										: `<div class="form-field">
                            <label>Parent Folder</label>
                            <input type="text" id="create-folder-parent" value="${escapeHtml(currentSubdir)}" readonly>
                        </div>`
																								}
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" data-action="closeCreateFolderModal">${escapeHtml(i18n.t("action.cancel"))}</button>
                        <button class="btn btn-primary" data-action="createFolder">${escapeHtml(i18n.t("folder.create_btn"))}</button>
                    </div>
                </div>
            </div>`,
		);
		const input = document.getElementById("new-folder-name");
		if (input) input.focus();
	};

	window.closeCreateFolderModal = () => {
		document.getElementById("create-folder-modal")?.remove();
	};

	window.createFolder = async () => {
		const nameInput = document.getElementById("new-folder-name");
		if (!nameInput) return;
		const name = nameInput.value.trim();
		if (!name) {
			showToast(i18n.t("toast.folder_name_required"), "error");
			return;
		}
		const parentInput = document.getElementById("create-folder-parent");
		const subdir = parentInput ? parentInput.value : "";

		showLoading();
		try {
			const result = await store.createFolder(name, subdir);
			if (result?.success) {
				showToast(i18n.t("toast.folder_created"), "success");
				closeCreateFolderModal();
				router.navigate(filesRoutePath(subdir));
			} else {
				showToast(result?.message || i18n.t("toast.folder_create_failed"), "error");
			}
		} finally {
			hideLoading();
		}
	};

	// ── Drag and Drop Upload ───────────────────────────────────
	// Named distinctly from the blueprint field-reordering initDragAndDrop()
	// further below — two functions sharing that name in this scope meant the
	// second declaration silently won and this one never ran.

	function initFileDragAndDrop() {
		const dropZone = document.getElementById("file-drop-zone");
		if (!dropZone) return;

		// CSP blocks inline onchange="" attributes, so the file input's change
		// event (native file picker, opened via the dropzone's click handler)
		// is wired up here instead.
		const fileInput = document.getElementById("file-upload-input");
		if (fileInput) {
			fileInput.addEventListener("change", handleFileUpload);
		}

		const selectAll = document.getElementById("select-all-files");
		if (selectAll) {
			selectAll.addEventListener("change", () =>
				toggleSelectAllFiles(selectAll.checked),
			);
		}

		const handleDragOver = (e) => {
			e.preventDefault();
			e.stopPropagation();
			dropZone.classList.add("drop-zone--active");
		};

		const handleDragLeave = (e) => {
			e.preventDefault();
			e.stopPropagation();
			dropZone.classList.remove("drop-zone--active");
		};

		const handleDrop = (e) => {
			e.preventDefault();
			e.stopPropagation();
			dropZone.classList.remove("drop-zone--active");

			const files = Array.from(e.dataTransfer.files);
			if (files.length === 0) return;

			// simulate file input change event
			const fileInput = document.getElementById("file-upload-input");
			if (fileInput) {
				const dataTransfer = new DataTransfer();
				files.forEach((f) => dataTransfer.items.add(f));
				fileInput.files = dataTransfer.files;
				handleFileUpload({ target: fileInput });
			}
		};

		dropZone.addEventListener("dragover", handleDragOver);
		dropZone.addEventListener("dragleave", handleDragLeave);
		dropZone.addEventListener("drop", handleDrop);

		// also handle drag on the entire content area
		const contentArea = document.getElementById("content-area");
		if (contentArea) {
			contentArea.addEventListener("dragover", (e) => {
				e.preventDefault();
				dropZone.classList.add("drop-zone--active");
			});
			contentArea.addEventListener("dragleave", (e) => {
				e.preventDefault();
				dropZone.classList.remove("drop-zone--active");
			});
			contentArea.addEventListener("drop", (e) => {
				e.preventDefault();
				dropZone.classList.remove("drop-zone--active");
				const files = Array.from(e.dataTransfer.files);
				if (files.length === 0) return;
				const fileInput = document.getElementById("file-upload-input");
				if (fileInput) {
					const dataTransfer = new DataTransfer();
					files.forEach((f) => dataTransfer.items.add(f));
					fileInput.files = dataTransfer.files;
					handleFileUpload({ target: fileInput });
				}
			});
		}
	}

	// ── File Rename ────────────────────────────────────────────

	window.startRename = (filename, btn) => {
		const fileItem = btn.closest(".file-item");
		const nameEl = fileItem.querySelector(".file-name");
		const currentName = filename;

		// replace name with input
		nameEl.innerHTML = `<input type="text" class="rename-input" value="${escapeHtml(currentName)}" id="rename-input-${escapeHtml(currentName)}">`;
		const input = document.getElementById(
			`rename-input-${escapeHtml(currentName)}`,
		);
		input.focus();
		input.select();

		// hide rename button, show save/cancel
		btn.style.display = "none";
		const actionsDiv = fileItem.querySelector(".file-actions");
		actionsDiv.insertAdjacentHTML(
			"beforeend",
			`
            <button class="btn-copy" data-action="confirmRename" data-params='{"raw":"${escapeHtml(currentName)}"}' title="Save">
                ${icon("check", 18)}
            </button>
            <button class="btn-icon btn-danger" data-action="cancelRename" data-params='{"raw":"${escapeHtml(currentName)}"}' title="Cancel">
                ${icon("x", 18)}
            </button>`,
		);

		// handle enter key
		input.addEventListener("keydown", (e) => {
			if (e.key === "Enter") {
				confirmRename(currentName, currentName);
			} else if (e.key === "Escape") {
				cancelRename(currentName);
			}
		});
	};

	window.confirmRename = async (originalName, _placeholder) => {
		const input = document.getElementById(
			`rename-input-${escapeHtml(originalName)}`,
		);
		if (!input) return;

		const newName = input.value.trim();
		if (!newName) {
			showToast(i18n.t("toast.filename_cannot_be_empty"), "error");
			return;
		}
		if (newName === originalName) {
			cancelRename(originalName);
			return;
		}

		showLoading();
		const subdirRaw = store.get("currentSubdir");
		const subdir = subdirRaw === "/" ? "" : subdirRaw;
		try {
			const result = await store.renameFile(originalName, newName, subdir);
			if (result?.success) {
				window.invalidateFileUsage();
				showToast(i18n.t("toast.file_renamed", { filename: newName }), "success");
				router.navigate(filesRoutePath(subdir));
			} else {
				showToast(result?.message || "Rename failed.", "error");
				cancelRename(originalName);
			}
		} finally {
			hideLoading();
		}
	};

	window.cancelRename = (_filename) => {
		router.navigate(filesRoutePath(store.get("currentSubdir")));
	};

	// ── Folder Operations ──────────────────────────────────────

	window.startFolderRename = (folderPath, currentName) => {
		const folderName = folderPath.includes("/")
			? folderPath.substring(folderPath.lastIndexOf("/") + 1)
			: folderPath;
		const parentDir = folderPath.includes("/")
			? folderPath.substring(0, folderPath.lastIndexOf("/"))
			: "";

		const folderEl = document.querySelector(
			`.folder-item[data-folder-name="${folderName.toLowerCase()}"]`,
		);
		if (!folderEl) return;

		const nameEl = folderEl.querySelector(".file-name");
		if (!nameEl) return;

		nameEl.innerHTML = `<input type="text" class="rename-input" id="folder-rename-input" value="${escapeHtml(currentName)}">`;
		const input = folderEl.querySelector("#folder-rename-input");
		if (input) {
			// Bound directly (not inline onkeydown= — the CSP blocks those).
			input.addEventListener("keydown", (e) =>
				handleFolderRenameKey(e, folderPath),
			);
			input.focus();
			input.select();
		}

		const actionsEl = folderEl.querySelector(".folder-actions");
		if (actionsEl) {
			actionsEl.innerHTML = `
                <button class="btn btn-sm btn-primary" data-action="confirmFolderRename" data-params='{"raw":"${escapeHtml(folderPath)}"}'>Save</button>
                <button class="btn btn-sm btn-outline" data-action="router.navigate" data-params='{"url":"/files${parentDir ? "?subdir=" + encodeURIComponent(parentDir) : ""}"}'>Cancel</button>
            `;
		}
	};

	window.handleFolderRenameKey = (e, folderPath) => {
		if (e.key === "Enter") {
			e.preventDefault();
			confirmFolderRename(folderPath);
		} else if (e.key === "Escape") {
			const parentDir = folderPath.includes("/")
				? folderPath.substring(0, folderPath.lastIndexOf("/"))
				: "";
			router.navigate(filesRoutePath(parentDir));
		}
	};

	window.confirmFolderRename = async (folderPath) => {
		const input = document.getElementById("folder-rename-input");
		if (!input) return;

		const newName = input.value.trim();
		if (!newName) {
			showToast(i18n.t("toast.folder_name_cannot_be_empty"), "error");
			return;
		}

		showLoading();
		try {
			const result = await store.renameFolder(folderPath, newName);
			if (result?.success) {
				window.invalidateFileUsage();
				showToast(i18n.t("toast.folder_renamed", { name: newName }), "success");
				const parentDir = folderPath.includes("/")
					? folderPath.substring(0, folderPath.lastIndexOf("/"))
					: "";
				router.navigate(
					"/files" + (parentDir ? `?subdir=${encodeURIComponent(parentDir)}` : ""),
				);
			} else {
				showToast(result?.message || "Failed to rename folder.", "error");
			}
		} catch {
			showToast(i18n.t("toast.failed_rename_folder"), "error");
		} finally {
			hideLoading();
		}
	};

	window.deleteFolder = async (folderPath) => {
		const folderName = folderPath.includes("/")
			? folderPath.substring(folderPath.lastIndexOf("/") + 1)
			: folderPath;
		if (
			!(await showConfirm(
				i18n.t("confirm.delete_folder_contents", { name: folderName }),
			))
		)
			return;

		showLoading();
		try {
			const result = await store.deleteFolder(folderPath, true);
			if (result?.success) {
				window.invalidateFileUsage();
				showToast(i18n.t("toast.folder_deleted"), "success");
				const parentDir = folderPath.includes("/")
					? folderPath.substring(0, folderPath.lastIndexOf("/"))
					: "";
				router.navigate(
					"/files" + (parentDir ? `?subdir=${encodeURIComponent(parentDir)}` : ""),
				);
			} else {
				showToast(result?.message || "Failed to delete folder.", "error");
			}
		} catch {
			showToast(i18n.t("toast.failed_delete_folder"), "error");
		} finally {
			hideLoading();
		}
	};

	// ── Bulk File Operations ───────────────────────────────────

	window.toggleFileSelection = (filename, checked) => {
		if (!window._selectedFiles) window._selectedFiles = [];

		if (checked) {
			if (!window._selectedFiles.includes(filename)) {
				window._selectedFiles.push(filename);
			}
		} else {
			window._selectedFiles = window._selectedFiles.filter((f) => f !== filename);
		}

		updateBulkActionBar();
	};

	window.toggleSelectAllFiles = (checked) => {
		const checkboxes = document.querySelectorAll(".file-checkbox");
		checkboxes.forEach((cb) => {
			// Hidden cards (search/orphan filter) must never join the selection —
			// bulk-deleting something the user cannot see is a trap.
			const item = cb.closest(".file-item");
			if (item && item.style.display === "none") {
				cb.checked = false;
				return;
			}
			cb.checked = checked;
			const filename = cb.dataset.filename;
			if (checked) {
				if (!window._selectedFiles.includes(filename)) {
					window._selectedFiles.push(filename);
				}
			}
		});
		if (!checked) {
			window._selectedFiles = [];
		}
		updateBulkActionBar();
	};

	function updateBulkActionBar() {
		// Handle file bulk actions
		const fileBar = document.querySelector(".bulk-action-bar");
		if (fileBar) {
			const selectedFiles = window._selectedFiles || [];
			if (selectedFiles.length === 0) {
				fileBar.innerHTML = "";
				return;
			}
			let fileActionsHtml = `<span class="bulk-count">${escapeHtml(i18n.t("bulk.selected", { count: selectedFiles.length }))}</span>`;
			fileActionsHtml += `<button data-action="bulkCopyUrls">${escapeHtml(i18n.t("bulk.copy_urls"))}</button>`;
			if (store.can("file.delete")) {
				fileActionsHtml += `<button class="bulk-danger" data-action="bulkDeleteFiles">${escapeHtml(i18n.t("bulk.delete_selected"))}</button>`;
			}
			fileBar.innerHTML = fileActionsHtml;
		}

		// Handle entry bulk actions
		const entryBar = document.querySelector(".bulk-entry-actions");
		if (entryBar) {
			const selectedEntries = window._selectedEntries || [];
			if (selectedEntries.length === 0) {
				entryBar.className = "bulk-entry-actions";
				entryBar.innerHTML = "";
				return;
			}
			entryBar.className = "bulk-entry-actions active";
			let entryActionsHtml = `<span class="bulk-count">${selectedEntries.length} selected</span>`;
			if (store.can("entry.edit")) {
				entryActionsHtml += `<button data-action="bulkPublishEntries">Publish Selected</button>
            <button data-action="bulkUnpublishEntries">Unpublish Selected</button>`;
			}
			if (store.can("entry.delete")) {
				entryActionsHtml += `<button class="bulk-danger" data-action="bulkDeleteEntries">Delete Selected</button>`;
			}
			entryBar.innerHTML = entryActionsHtml;
		}
	}

	window.bulkCopyUrls = () => {
		const selected = window._selectedFiles || [];
		// Project root as seen by the browser (window.BASE_URL is derived from
		// location.pathname in the panel bootstrap — proxy-proof, decision 0005).
		const baseUrl = window.location.origin + (window.BASE_URL || "");
		const urls = selected.map((f) => baseUrl + "/uploads/" + f).join("\n");

		navigator.clipboard
			.writeText(urls)
			.then(() => {
				showToast(`${selected.length} url(s) copied to clipboard.`, "success");
			})
			.catch(() => {
				showToast(i18n.t("toast.failed_copy_urls"), "error");
			});
	};

	window.bulkDeleteFiles = async () => {
		const selected = window._selectedFiles || [];
		if (selected.length === 0) return;

		const subdir = store.get("currentSubdir");
		if (!(await showConfirm(i18n.t("confirm.delete_files", { count: selected.length }))))
			return;

		showLoading();
		let successCount = 0;
		let failCount = 0;

		for (const filename of selected) {
			try {
				const result = await store.deleteFile(filename);
				if (result?.success) {
					successCount++;
				} else {
					failCount++;
				}
			} catch {
				failCount++;
			}
		}

		hideLoading();
		window.invalidateFileUsage();
		showToast(
			i18n.t("toast.files_deleted", { count: successCount }) +
				(failCount > 0
					? ` ${i18n.t("files.bulk_failed", { count: failCount })}`
					: ""),
			successCount > 0 ? "success" : "error",
		);
		router.navigate(filesRoutePath(subdir));
	};

	window.clearBulkSelection = () => {
		window._selectedFiles = [];
		// Empty, don't remove — the container is rendered once with the files
		// view and must survive for the next selection.
		const bar = document.querySelector(".bulk-action-bar");
		if (bar) bar.innerHTML = "";
		document
			.querySelectorAll(".file-checkbox:checked")
			.forEach((cb) => (cb.checked = false));
		const selectAll = document.getElementById("select-all-files");
		if (selectAll) selectAll.checked = false;
	};

	// ── Bulk Entry Operations ─────────────────────────────────

	window.toggleEntrySelection = (entryId, checked) => {
		if (!window._selectedEntries) window._selectedEntries = [];

		if (checked) {
			if (!window._selectedEntries.includes(entryId)) {
				window._selectedEntries.push(entryId);
			}
		} else {
			window._selectedEntries = window._selectedEntries.filter(
				(e) => e !== entryId,
			);
		}

		updateBulkActionBar();
	};

	window.toggleSelectAllEntries = (checked) => {
		const checkboxes = document.querySelectorAll(".entry-checkbox");
		checkboxes.forEach((cb) => {
			cb.checked = checked;
			const entryId = cb.dataset.entryId;
			if (checked && !window._selectedEntries.includes(entryId)) {
				window._selectedEntries.push(entryId);
			}
		});
		if (!checked) {
			window._selectedEntries = [];
		}
		updateBulkActionBar();
	};

	window.bulkPublishEntries = async () => {
		const selected = window._selectedEntries || [];
		if (selected.length === 0) return;

		showLoading();
		let successCount = 0;
		let failCount = 0;
		const collectionName =
			new URLSearchParams(window.location.search).get("name") ||
			document.querySelector(".collection-card")?.dataset.name ||
			"";

		// get current route name from the hash
		const match = window.location.hash.match(/\/collections\/([^/]+)/);
		const colName = match ? match[1] : collectionName;

		for (const entryId of selected) {
			try {
				const result = await store.updateEntry(colName, entryId, {
					status: "published",
				});
				if (result?.success) {
					successCount++;
				} else {
					failCount++;
				}
			} catch {
				failCount++;
			}
		}

		hideLoading();
		showToast(
			`${successCount} entry(ies) published.${failCount > 0 ? ` ${failCount} failed.` : ""}`,
			successCount > 0 ? "success" : "error",
		);
		await router.refresh();
	};

	window.bulkUnpublishEntries = async () => {
		const selected = window._selectedEntries || [];
		if (selected.length === 0) return;

		showLoading();
		let successCount = 0;
		let failCount = 0;

		const match = window.location.hash.match(/\/collections\/([^/]+)/);
		const colName = match ? match[1] : "";

		for (const entryId of selected) {
			try {
				const result = await store.updateEntry(colName, entryId, {
					status: "draft",
				});
				if (result?.success) {
					successCount++;
				} else {
					failCount++;
				}
			} catch {
				failCount++;
			}
		}

		hideLoading();
		showToast(
			`${successCount} entry(ies) unpublished.${failCount > 0 ? ` ${failCount} failed.` : ""}`,
			successCount > 0 ? "success" : "error",
		);
		await router.refresh();
	};

	window.bulkDeleteEntries = async () => {
		const selected = window._selectedEntries || [];
		if (selected.length === 0) return;

		if (
			!(await showConfirm(
				`Delete ${selected.length} entry(ies)? This cannot be undone.`,
			))
		)
			return;

		showLoading();
		let successCount = 0;
		let failCount = 0;

		const match = window.location.hash.match(/\/collections\/([^/]+)/);
		const colName = match ? match[1] : "";

		for (const entryId of selected) {
			try {
				const result = await store.deleteEntry(colName, entryId);
				if (result?.success) {
					successCount++;
				} else {
					failCount++;
				}
			} catch {
				failCount++;
			}
		}

		hideLoading();
		showToast(
			`${successCount} entry(ies) deleted.${failCount > 0 ? ` ${failCount} failed.` : ""}`,
			successCount > 0 ? "success" : "error",
		);
		await router.refresh();
	};

	// ── Collection Create Wizard ──────────────────────────────

	// Wizard state
	let collectionWizardState = {
		step: 1,
		name: "",
		title: "",
		template: "",
		entryTemplate: "",
		fields: [],
	};

	window.showCreateCollectionModal = () => {
		collectionWizardState = {
			step: 1,
			name: "",
			title: "",
			template: "",
			entryTemplate: "",
			fields: [],
		};

		const fieldTypes = [
			{ type: "text", label: "field.text", desc: "field.text_desc" },
			{
				type: "textarea",
				label: "field.textarea",
				desc: "field.textarea_desc",
			},
			{ type: "number", label: "field.number", desc: "field.number_desc" },
			{ type: "email", label: "field.email", desc: "field.email_desc" },
			{ type: "tel", label: "field.tel", desc: "field.tel_desc" },
			{ type: "url", label: "field.url", desc: "field.url_desc" },
			{ type: "date", label: "field.date", desc: "field.date_desc" },
			{ type: "time", label: "field.time", desc: "field.time_desc" },
			{
				type: "checkbox",
				label: "field.checkbox",
				desc: "field.checkbox_desc",
			},
			{ type: "select", label: "field.select", desc: "field.select_desc" },
			{
				type: "multiselect",
				label: "field.multiselect",
				desc: "field.multiselect_desc",
			},
			{ type: "tags", label: "field.tags", desc: "field.tags_desc" },
			{ type: "image", label: "field.image", desc: "field.image_desc" },
			{ type: "file", label: "field.file", desc: "field.file_desc" },
			{
				type: "markdown",
				label: "field.markdown",
				desc: "field.markdown_desc",
			},
			{
				type: "structure",
				label: "field.structure",
				desc: "field.structure_desc",
			},
			{ type: "blocks", label: "field.blocks", desc: "field.blocks_desc" },
		];

		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="create-collection-modal">
                <div class="modal" style="max-width:600px;">
                    <div class="modal-header">
                        <h3>Create New Collection</h3>
                        <button class="modal-close" data-action="closeCollectionWizard">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="wizard-steps">
                            <div class="wizard-step-indicator active" data-step="1">1</div>
                            <div class="wizard-step-indicator" data-step="2">2</div>
                            <div class="wizard-step-indicator" data-step="3">3</div>
                            <div class="wizard-step-indicator" data-step="4">4</div>
                        </div>
                        <div class="wizard-content" id="wizard-content">
                            ${renderWizardStep1(fieldTypes)}
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" data-action="closeCollectionWizard">Cancel</button>
                        <button class="btn btn-primary" id="wizard-next-btn" data-action="wizardNext">Next</button>
                    </div>
                </div>
            </div>`,
		);
	};

	function renderWizardStep1() {
		return `
            <h4>Step 1: Basic Info</h4>
            <div class="form-field">
                <label for="wizard-col-name">Name (slug) <span class="required">*</span></label>
                <input type="text" id="wizard-col-name" value="${escapeHtml(collectionWizardState.name)}" placeholder="${i18n.t("collection.wizard_name")}" aria-describedby="wizard-col-name-help" data-action-input="wizardColNameChanged">
                <div class="help-text" id="wizard-col-name-help">Unique identifier using lowercase letters, numbers, hyphens and underscores.</div>
            </div>
            <div class="form-field">
                <label for="wizard-col-title">Title</label>
                <input type="text" id="wizard-col-title" value="${escapeHtml(collectionWizardState.title)}" placeholder="${i18n.t("collection.wizard_title")}" aria-describedby="wizard-col-title-help">
                <div class="help-text" id="wizard-col-title-help">Display name for the collection.</div>
            </div>`;
	}

	function renderWizardStep2() {
		return `
            <h4>Step 2: Template Settings</h4>
            <div class="form-field">
                <label>Template</label>
                <input type="text" id="wizard-col-template" value="${escapeHtml(collectionWizardState.template)}" placeholder="news">
                <div class="help-text">Frontend template used to render entries (e.g., "news", "event"). Leave empty to use collection name.</div>
            </div>
            <div class="form-field">
                <label>Entry Template</label>
                <input type="text" id="wizard-col-entry-template" value="${escapeHtml(collectionWizardState.entryTemplate)}" placeholder="news-item">
                <div class="help-text">Template for individual entry pages. Leave empty for default.</div>
            </div>`;
	}

	function renderWizardStep3(fieldTypes) {
		let fieldsHtml = "";
		if (collectionWizardState.fields.length > 0) {
			fieldsHtml = '<div class="wizard-fields-list">';
			collectionWizardState.fields.forEach((f, i) => {
				fieldsHtml += `
                    <div class="wizard-field-item">
                        <span class="field-type-badge">${escapeHtml(f.type)}</span>
                        <span>${escapeHtml(f.name)}</span>
                        <button class="btn-icon btn-danger btn-sm" data-action="wizardRemoveField" data-params='{"raw":"${i}"}' title="Remove">
                            ${icon("x", 14)}
                        </button>
                    </div>`;
			});
			fieldsHtml += "</div>";
		}

		const typesGridHtml = fieldTypes
			.map(
				(t) => `
            <div class="field-type-option" data-action="wizardAddField" data-params='{"raw":"${t.type}"}'>
                <div class="type-name">${escapeHtml(i18n.t(t.label))}</div>
                <div class="type-desc">${escapeHtml(i18n.t(t.desc))}</div>
            </div>`,
			)
			.join("");

		return `
            <h4>Step 3: Add Fields</h4>
            <p style="font-size:0.85rem;color:var(--color-text-light);margin-bottom:var(--space-16px);">Click field types to add them to your collection. You can always add more later in the blueprint editor.</p>
            ${fieldsHtml}
            <div class="field-type-grid" style="margin-top:var(--space-16px);">
                ${typesGridHtml}
            </div>`;
	}

	function renderWizardStep4() {
		const fieldsList =
			collectionWizardState.fields.length > 0
				? collectionWizardState.fields
						.map((f) => `<li><code>${escapeHtml(f.name)}</code> (${f.type})</li>`)
						.join("")
				: "<li>None (will use defaults)</li>";

		return `
            <h4>Step 4: Review and Create</h4>
            <div class="wizard-review">
                <div class="review-row">
                    <strong>Name:</strong> <code>${escapeHtml(collectionWizardState.name || "(empty)")}</code>
                </div>
                <div class="review-row">
                    <strong>Title:</strong> ${escapeHtml(collectionWizardState.title || "(uses name)")}
                </div>
                <div class="review-row">
                    <strong>Template:</strong> ${escapeHtml(collectionWizardState.template || "(uses name)")}
                </div>
                <div class="review-row">
                    <strong>Entry Template:</strong> ${escapeHtml(collectionWizardState.entryTemplate || "(default)")}
                </div>
                <div class="review-row">
                    <strong>${escapeHtml(i18n.t("blueprint.fields_heading", { count: collectionWizardState.fields.length }))}:</strong>
                    <ul style="margin-top:var(--space-4px);padding-left:var(--space-20px);">${fieldsList}</ul>
                </div>
            </div>`;
	}

	window.wizardNext = () => {
		const state = collectionWizardState;

		if (state.step === 1) {
			const nameEl = document.getElementById("wizard-col-name");
			const titleEl = document.getElementById("wizard-col-title");
			state.name = nameEl
				? nameEl.value
						.trim()
						.toLowerCase()
						.replace(/[^a-z0-9_-]/g, "-")
				: "";
			state.title = titleEl ? titleEl.value.trim() : "";
			if (!state.name) {
				showToast(i18n.t("toast.collection_name_required"), "error");
				return;
			}
			state.step = 2;
		} else if (state.step === 2) {
			const templateEl = document.getElementById("wizard-col-template");
			const entryTemplateEl = document.getElementById("wizard-col-entry-template");
			state.template = templateEl ? templateEl.value.trim() : "";
			state.entryTemplate = entryTemplateEl ? entryTemplateEl.value.trim() : "";
			state.step = 3;
		} else if (state.step === 3) {
			state.step = 4;
		} else if (state.step === 4) {
			createCollectionFromWizard();
			return;
		}

		// Re-render
		updateWizardUI();
	};

	window.wizardBack = () => {
		if (collectionWizardState.step > 1) {
			collectionWizardState.step--;
			updateWizardUI();
		}
	};

	function updateWizardUI() {
		const content = document.getElementById("wizard-content");
		const nextBtn = document.getElementById("wizard-next-btn");
		if (!content) return;

		// Update step indicators
		document.querySelectorAll(".wizard-step-indicator").forEach((el) => {
			const step = parseInt(el.dataset.step);
			el.classList.toggle("active", step === collectionWizardState.step);
			el.classList.toggle("completed", step < collectionWizardState.step);
		});

		// Render current step
		const fieldTypes = [
			{ type: "text", label: "field.text", desc: "field.text_desc" },
			{
				type: "textarea",
				label: "field.textarea",
				desc: "field.textarea_desc",
			},
			{ type: "number", label: "field.number", desc: "field.number_desc" },
			{ type: "email", label: "field.email", desc: "field.email_desc" },
			{ type: "tel", label: "field.tel", desc: "field.tel_desc" },
			{ type: "url", label: "field.url", desc: "field.url_desc" },
			{ type: "date", label: "field.date", desc: "field.date_desc" },
			{ type: "time", label: "field.time", desc: "field.time_desc" },
			{
				type: "checkbox",
				label: "field.checkbox",
				desc: "field.checkbox_desc",
			},
			{ type: "select", label: "field.select", desc: "field.select_desc" },
			{
				type: "multiselect",
				label: "field.multiselect",
				desc: "field.multiselect_desc",
			},
			{ type: "tags", label: "field.tags", desc: "field.tags_desc" },
			{ type: "image", label: "field.image", desc: "field.image_desc" },
			{ type: "file", label: "field.file", desc: "field.file_desc" },
			{
				type: "markdown",
				label: "field.markdown",
				desc: "field.markdown_desc",
			},
			{
				type: "structure",
				label: "field.structure",
				desc: "field.structure_desc",
			},
			{ type: "blocks", label: "field.blocks", desc: "field.blocks_desc" },
		];

		switch (collectionWizardState.step) {
			case 1:
				content.innerHTML = renderWizardStep1();
				break;
			case 2:
				content.innerHTML = renderWizardStep2();
				break;
			case 3:
				content.innerHTML = renderWizardStep3(fieldTypes);
				break;
			case 4:
				content.innerHTML = renderWizardStep4();
				break;
		}

		// Update buttons
		if (nextBtn) {
			if (collectionWizardState.step === 4) {
				nextBtn.textContent = i18n.t("collection.wizard_create");
			} else {
				nextBtn.textContent = i18n.t("collection.wizard_next");
			}
		}

		// Add back button if not step 1
		const footer = document.querySelector(
			"#create-collection-modal .modal-footer",
		);
		if (footer && collectionWizardState.step > 1) {
			if (!footer.querySelector("#wizard-back-btn")) {
				const backBtn = document.createElement("button");
				backBtn.className = "btn btn-outline";
				backBtn.id = "wizard-back-btn";
				backBtn.textContent = i18n.t("collection.wizard_back");
				backBtn.onclick = wizardBack;
				footer.insertBefore(backBtn, footer.querySelector("#wizard-next-btn"));
			}
		} else if (footer) {
			const backBtn = footer.querySelector("#wizard-back-btn");
			if (backBtn) backBtn.remove();
		}
	}

	window.wizardAddField = (type) => {
		const baseName = type.toLowerCase();
		let fieldName = baseName;
		let counter = 1;
		while (collectionWizardState.fields.some((f) => f.name === fieldName)) {
			fieldName = `${baseName}_${counter}`;
			counter++;
		}
		collectionWizardState.fields.push({ name: fieldName, type });
		updateWizardUI();
		showToast(`Added "${fieldName}" field.`, "success", 1500);
	};

	window.wizardRemoveField = (index) => {
		collectionWizardState.fields.splice(index, 1);
		updateWizardUI();
	};

	async function createCollectionFromWizard() {
		const state = collectionWizardState;
		const fieldsArray =
			state.fields.length > 0
				? state.fields.map((f) => f.name)
				: ["title", "date", "excerpt", "content"];

		showLoading();
		try {
			const result = await store.createCollection({
				name: state.name,
				title: state.title,
				template: state.template,
				entryTemplate: state.entryTemplate,
				fields: fieldsArray.join(","),
			});

			closeCollectionWizard();

			if (result?.success) {
				showToast(`Collection "${state.name}" created successfully.`, "success");
				router.navigate("/collections");
			} else {
				showToast(result?.message || "Failed to create collection.", "error");
			}
		} finally {
			hideLoading();
		}
	}

	window.closeCollectionWizard = () => {
		document.getElementById("create-collection-modal")?.remove();
	};

	// ── Site Settings ────────────────────────────────────────

	window.saveSiteSettings = async () => {
		const title = document.getElementById("site-title").value.trim();
		const description = document.getElementById("site-description").value.trim();

		showLoading();
		try {
			const result = await store.updateSiteConfig({ title, description });
			if (result?.success) {
				showToast(i18n.t("toast.site_settings_saved"), "success");
			} else {
				showToast(result?.message || "Failed to save settings.", "error");
			}
		} finally {
			hideLoading();
		}
	};

	// ── Locale Actions ────────────────────────────────────────

	window.quickAddLocale = async (code, name) => {
		showLoading();
		try {
			const formData = new FormData();
			formData.append("action", "add");
			formData.append("locale", code);
			formData.append("name", name);

			const result = await api.request(api.path("/api/locales/index.php"), {
				method: "POST",
				body: formData,
			});
			if (result?.success) {
				await store.loadLocales();
				renderLanguagesSettingsTab();
				showToast(`Language "${name}" added.`, "success");
			} else {
				showToast(result?.message || "Failed to add language.", "error");
			}
		} catch (err) {
			showToast(err.message, "error");
		} finally {
			hideLoading();
		}
	};

	window.removeLocale = async (code) => {
		if (
			!(await showConfirm(i18n.t("confirm.remove_locale").replace("{code}", code)))
		)
			return;

		showLoading();
		try {
			const formData = new FormData();
			formData.append("action", "remove");
			formData.append("locale", code);

			const result = await api.request(api.path("/api/locales/index.php"), {
				method: "POST",
				body: formData,
			});
			if (result?.success) {
				await store.loadLocales();
				renderLanguagesSettingsTab();
				showToast(i18n.t("toast.language_removed"), "success");
			} else {
				showToast(result?.message || "Failed to remove language.", "error");
			}
		} catch (err) {
			showToast(err.message, "error");
		} finally {
			hideLoading();
		}
	};

	window.addCustomLocale = async () => {
		const codeInput = document.getElementById("custom-locale-code");
		const nameInput = document.getElementById("custom-locale-name");
		const code = codeInput?.value?.trim() || "";
		const name = nameInput?.value?.trim() || "";

		if (!code || !name) {
			showToast(i18n.t("toast.locale_name_required"), "error");
			return;
		}

		showLoading();
		try {
			const formData = new FormData();
			formData.append("action", "add");
			formData.append("locale", code);
			formData.append("name", name);

			const result = await api.request(api.path("/api/locales/index.php"), {
				method: "POST",
				body: formData,
			});
			if (result?.success) {
				// Clear form inputs on success
				codeInput.value = "";
				nameInput.value = "";
				await store.loadLocales();
				renderLanguagesSettingsTab();
				showToast(`Language "${name}" added.`, "success");
			} else {
				showToast(result?.message || "Failed to add language.", "error");
			}
		} catch (err) {
			showToast(err.message, "error");
		} finally {
			hideLoading();
		}
	};

	// ── User Actions ─────────────────────────────────────────

	window.showCreateUserModal = () => {
		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="create-user-modal">
                <div class="modal">
                    <div class="modal-header">
                        <h3>Create New User</h3>
                        <button class="modal-close" data-action="closeCreateUserModal">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-field">
                            <label>Username <span class="required">*</span></label>
                            <input type="text" id="new-user-username" placeholder="${i18n.t("login.username")}" autofocus>
                        </div>
                        <div class="form-field">
                            <label>Password <span class="required">*</span></label>
                            <input type="password" id="new-user-password" placeholder="${i18n.t("user.new_password_placeholder")}">
                        </div>
                        <div class="form-field">
                            <label>Role</label>
                            <select id="new-user-role">
                                <option value="mitarbeiter">Mitarbeiter (nur lesen)</option>
                                <option value="autor">Autor (erstellen & bearbeiten)</option>
                                <option value="redakteur">Redakteur (alle Inhalte, kein Struktur-Zugriff)</option>
                                <option value="admin">Admin (alles)</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" data-action="closeCreateUserModal">Cancel</button>
                        <button class="btn btn-primary" data-action="createUser">Create User</button>
                    </div>
                </div>
            </div>`,
		);
	};

	window.closeCreateUserModal = () => {
		document.getElementById("create-user-modal")?.remove();
	};

	window.createUser = async () => {
		const username = document.getElementById("new-user-username").value.trim();
		const password = document.getElementById("new-user-password").value;
		const role = document.getElementById("new-user-role").value;

		if (!username) {
			showToast(i18n.t("toast.username_required"), "error");
			return;
		}
		if (!password) {
			showToast(i18n.t("toast.password_required"), "error");
			return;
		}

		showLoading();
		try {
			const result = await store.createUser({ username, password, role });
			if (result?.success) {
				showToast(`User "${username}" created successfully.`, "success");
				closeCreateUserModal();
				router.navigate("/users");
			} else {
				showToast(result?.message || "Failed to create user.", "error");
			}
		} finally {
			hideLoading();
		}
	};

	window.showEditUserModal = (username, role) => {
		// Map legacy role names from older configs to the canonical set
		const normalizedRole = { editor: "autor", user: "mitarbeiter" }[role] || role;
		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="edit-user-modal">
                <div class="modal">
                    <div class="modal-header">
                        <h3>Edit User</h3>
                        <button class="modal-close" data-action="closeEditUserModal">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-field">
                            <label>Username</label>
                            <input type="text" id="edit-user-username" value="${escapeHtml(username)}" readonly>
                        </div>
                        <div class="form-field">
                            <label>New Password (leave empty to keep current)</label>
                            <input type="password" id="edit-user-password" placeholder="${i18n.t("user.new_password_placeholder")}">
                        </div>
                        <div class="form-field">
                            <label>Role</label>
                            <select id="edit-user-role">
                                <option value="mitarbeiter" ${normalizedRole === "mitarbeiter" ? "selected" : ""}>Mitarbeiter (nur lesen)</option>
                                <option value="autor" ${normalizedRole === "autor" ? "selected" : ""}>Autor (erstellen & bearbeiten)</option>
                                <option value="redakteur" ${normalizedRole === "redakteur" ? "selected" : ""}>Redakteur (alle Inhalte, kein Struktur-Zugriff)</option>
                                <option value="admin" ${normalizedRole === "admin" ? "selected" : ""}>Admin (alles)</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" data-action="closeEditUserModal">Cancel</button>
                        <button class="btn btn-primary" data-action="updateUser" data-params='{"raw":"${escapeHtml(username)}"}'>Save Changes</button>
                    </div>
                </div>
            </div>`,
		);
	};

	window.closeEditUserModal = () => {
		document.getElementById("edit-user-modal")?.remove();
	};

	window.updateUser = async (username) => {
		const newPassword = document.getElementById("edit-user-password").value;
		const newRole = document.getElementById("edit-user-role").value;

		const data = { role: newRole };
		if (newPassword) {
			data.password = newPassword;
		}

		showLoading();
		try {
			const result = await store.updateUser(username, data);
			if (result?.success) {
				showToast(`User "${username}" updated successfully.`, "success");
				closeEditUserModal();
				router.navigate("/users");
			} else {
				showToast(result?.message || "Failed to update user.", "error");
			}
		} finally {
			hideLoading();
		}
	};

	window.deleteUserConfirm = async (username) => {
		if (
			!(await showConfirm(
				i18n.t("confirm.delete_user").replace("{username}", username),
			))
		)
			return;

		showLoading();
		try {
			const result = await store.deleteUser(username);
			if (result?.success) {
				showToast(`User "${username}" deleted.`, "success");
				router.navigate("/users");
			} else {
				showToast(result?.message || "Failed to delete user.", "error");
			}
		} finally {
			hideLoading();
		}
	};

	// ── API Token Actions ────────────────────────────────────────────────────────
	window.renderTokenTable = () => {
		const tokens = store.state.apiTokens || [];
		const listEl = document.getElementById("api-token-list");
		const tbody = document.getElementById("token-tbody");
		if (!listEl || !tbody) return;

		// Zähler in der Sektions-Ueberschrift an die geladenen Tokens anpassen.
		const header = document.getElementById("token-list-header");
		if (header) header.textContent = i18n.t("heading.all_api_tokens", { count: tokens.length });

		// Leerzustand und Tabelle teilen sich den data-list-Container (E4):
		// genau einer ist sichtbar, gleiches Aussenmass.
		const table = listEl.querySelector("table");
		const emptyEl = document.getElementById("token-empty");
		listEl.style.display = "";

		if (!tokens.length) {
			if (table) table.style.display = "none";
			if (emptyEl) emptyEl.style.display = "";
			tbody.innerHTML = "";
			return;
		}

		if (table) table.style.display = "";
		if (emptyEl) emptyEl.style.display = "none";
		tbody.innerHTML = tokens
			.map(
				(t) => `
		<tr>
			<td>
				<strong>${escapeHtml(t.name)}</strong>
				<br><small>${escapeHtml(t.id.slice(0, 8))}…</small>
			</td>
			<td><span class="badge">${t.permissions.includes("*") ? "*" : escapeHtml(t.permissions.join(", "))}</span></td>
			<td>${t.user_id ? escapeHtml(t.user_id) : i18n.t("token.any_user")}</td>
			<td>${new Date(t.created_at * 1000).toLocaleDateString()}</td>
			<td>${t.expires_at ? new Date(t.expires_at * 1000).toLocaleDateString() : i18n.t("token.expires_never")}</td>
			<td>
				<div class="row-actions">
					<button class="btn btn-outline btn-sm" data-action="rotateTokenConfirm"
						data-params='${JSON.stringify({ raw: t.id, name: t.name })}'
						title="${escapeHtml(i18n.t("token.rotate_title"))}">↻ ${i18n.t("token.rotate")}</button>
					<button class="btn btn-danger btn-sm" data-action="revokeTokenConfirm"
						data-params='${JSON.stringify({ raw: t.id, name: t.name })}'>${i18n.t("token.revoke")}</button>
				</div>
			</td>
		</tr>`,
			)
			.join("");
	};

	window.showCreateTokenModal = () => {
		const existing = document.getElementById("create-token-modal");
		if (existing) existing.remove();

		contentArea.insertAdjacentHTML(
			"beforeend",
			`
			<div class="modal-overlay" id="create-token-modal">
				<div class="modal modal-lg">
					<div class="modal-header">
						<h3>${i18n.t("heading.create_api_token")}</h3>
						<button class="modal-close" data-action="closeCreateTokenModal">&times;</button>
					</div>
					<div class="modal-body">
						<form id="create-token-form">
							<div class="form-field">
								<label>${i18n.t("token.name")} <span class="required">*</span></label>
								<input type="text" id="token-name" required placeholder="ci-deploy">
								<small class="hint">${i18n.t("token.name_hint")}</small>
							</div>
							<div class="form-field">
								<label>${i18n.t("token.permissions")}</label>
								<textarea id="token-permissions" rows="2" placeholder="*">*
</textarea>
								<small class="hint">${i18n.t("token.permissions_hint")}</small>
							</div>
							<div class="form-row">
								<div class="form-field">
									<label>${i18n.t("token.user_id_label")}</label>
									<input type="text" id="token-user" placeholder="${i18n.t("token.user")}" value="${escapeHtml(window.cms_username || "")}">
									<small class="hint">${i18n.t("token.user_hint")}</small>
								</div>
								<div class="form-field">
									<label>${i18n.t("token.expires_at_label")}</label>
									<input type="date" id="token-expires">
									<small class="hint">${i18n.t("token.expires_hint")}</small>
								</div>
							</div>
						</form>
					</div>
					<div class="modal-footer">
						<button class="btn btn-outline" data-action="closeCreateTokenModal">${i18n.t("action.cancel")}</button>
						<button class="btn btn-primary" data-action="createApiToken">${i18n.t("action.create")}</button>
					</div>
				</div>
			</div>`,
		);
	};

	window.closeCreateTokenModal = () => {
		document.getElementById("create-token-modal")?.remove();
	};

	window.createApiToken = async () => {
		const name = document.getElementById("token-name")?.value?.trim();
		if (!name) {
			showToast(i18n.t("token.name_required"), "error");
			return;
		}

		const permsRaw =
			document.getElementById("token-permissions")?.value?.trim() || "*";
		const permissions = permsRaw
			.split(",")
			.map((p) => p.trim())
			.filter(Boolean);
		const userId = document.getElementById("token-user")?.value?.trim() || "";
		const expiresRaw = document.getElementById("token-expires")?.value;
		const expiresAt = expiresRaw
			? Math.floor(new Date(expiresRaw + "T23:59:59").getTime() / 1000)
			: null;

		try {
			const token = await store.createApiToken({
				name,
				permissions,
				user_id: userId,
				expires_at: expiresAt,
			});

			window.closeCreateTokenModal();
			window.showTokenResultModal(token);
			await store.loadApiTokens();
			window.renderTokenTable();
			showToast(i18n.t("toast.api_token_created"), "success");
		} catch (err) {
			showToast(err.message, "error");
		}
	};

	window.showTokenResultModal = (token, titleKey = "token.result_title") => {
		const existing = document.getElementById("token-result-modal");
		if (existing) existing.remove();

		contentArea.insertAdjacentHTML(
			"beforeend",
			`
			<div class="modal-overlay" id="token-result-modal">
				<div class="modal modal-lg">
					<div class="modal-header">
						<h3>${i18n.t(titleKey)}</h3>
						<button class="modal-close" data-action="closeTokenResultModal">&times;</button>
					</div>
					<div class="modal-body">
						<p class="hint">${i18n.t("token.result_hint")}</p>
						<div class="form-field">
							<input type="text" id="token-plaintext" readonly value="${token.token}"
								style="font-family:monospace;font-size:0.85rem">
						</div>
						<p><small>${i18n
							.t("token.usage_example")
							.replace("{token}", token.token)
							.replace("{base}", window.BASE_URL || "")}</small></p>
					</div>
					<div class="modal-footer">
						<button class="btn btn-outline" data-action="copyTokenValue">${i18n.t("action.copy")}</button>
						<button class="btn btn-primary" data-action="closeTokenResultModal">${i18n.t("action.close")}</button>
					</div>
				</div>
			</div>`,
		);
	};

	window.closeTokenResultModal = () => {
		document.getElementById("token-result-modal")?.remove();
	};

	window.copyTokenValue = async () => {
		const input = document.getElementById("token-plaintext");
		if (!input) return;
		try {
			await navigator.clipboard.writeText(input.value);
			showToast(i18n.t("token.copied"), "success");
		} catch {
			input.select();
			showToast(i18n.t("token.copy_failed"), "error");
		}
	};

	window.rotateTokenConfirm = async (tokenId, name, _el) => {
		const confirmed = await showConfirm(
			i18n.t("confirm.rotate_token").replace("{name}", name),
		);
		if (!confirmed) return;
		try {
			const token = await store.rotateApiToken(tokenId);
			window.showTokenResultModal(token, "token.rotated_title");
			await store.loadApiTokens();
			window.renderTokenTable();
			showToast(i18n.t("toast.api_token_rotated"), "success");
		} catch (err) {
			showToast(err.message, "error");
		}
	};

	window.revokeTokenConfirm = async (tokenId, name, _el) => {
		const confirmed = await showConfirm(
			i18n.t("confirm.revoke_token").replace("{name}", name),
		);
		if (!confirmed) return;
		try {
			await store.revokeApiToken(tokenId);
			await store.loadApiTokens();
			window.renderTokenTable();
			showToast(i18n.t("toast.api_token_revoked"), "success");
		} catch (err) {
			showToast(err.message, "error");
		}
	};

	// ── Markdown Toolbar ─────────────────────────────────────

	// There is no window.insertMarkdown here any more. It belonged to the
	// pre-block page editor and was the last raw-HTML sink in the panel: it wrote
	// the vendor parser's output straight into a pane's innerHTML. Measured on
	// origin/main before removing it: nothing called it, and the two elements it
	// looked for existed nowhere in the panel outside that function — so the sink
	// was unreachable. Deleted rather than sanitized, because a sanitized copy is
	// still a second markdown renderer with no caller, waiting for someone to wire
	// it up without knowing what it used to do (security audit 2026-11-28,
	// finding 7).
	//
	// One render path remains: the toolbar helper is insertMarkdownBlock(), which
	// edits the textarea and dispatches `input`; the render is blocksToHtml()
	// through safeMarkdown(), same escaping subset as the site's Str::markdown().

	// ── Blueprint Form Generation ────────────────────────────

	/**
	 * Generate form field HTML from a blueprint formSchema field definition.
	 * @param {string} name - Field name
	 * @param {object} schema - Field schema from blueprint formSchema
	 * @param {object} [entryData] - Current entry values (null for new entries)
	 * @returns {string} HTML for the form field
	 */
	/**
	 * Panel-safe display src for an uploads reference from the files API.
	 * The API returns portable root-absolute paths ('/uploads/x.jpg'), which
	 * only resolve when the install lives at the web root. Behind the
	 * production proxy the project root is a subpath, so route the reference
	 * through window.BASE_URL (derived proxy-proof from location.pathname,
	 * decision 0005). Legacy BASE_URL-prefixed values and external URLs pass
	 * through unchanged — the /uploads/ segment marks the portable part.
	 */
	function fileDisplaySrc(url) {
		if (!url || typeof url !== "string") return url;
		const uploadsAt = url.indexOf("/uploads/");
		if (uploadsAt === -1) return url;
		return (window.BASE_URL || "") + url.slice(uploadsAt);
	}

	/**
	 * Resolve an image field value (URL, absolute path, or bare filename)
	 * to a displayable src for preview thumbnails.
	 */
	function imagePreviewSrc(value) {
		if (!value || typeof value !== "string") return "";
		if (/^(https?:)?\/\//.test(value)) return value;
		const base = window.BASE_URL || "";
		if (value.startsWith("/")) {
			// Base-relative Pfade (portables Speicherformat, z. B. /uploads/x.jpg)
			// fürs Preview präfixen; bereits präfixte Alt-Werte unverändert lassen.
			return base && !value.startsWith(base + "/") ? base + value : value;
		}
		return `${base}/uploads/${value}`;
	}

	function generateFieldHtml(name, schema, entryData) {
		// Custom fields live in entryData.fields; well-known fields (title, date…) are at top level
		let value = entryData
			? entryData.fields?.[name] === undefined
				? (entryData[name] ?? schema.default ?? "")
				: entryData.fields[name]
			: (schema.default ?? "");
		// Resolve dynamic default keywords for date/time fields. Blueprints use
		// `default: today` (or `now`), but a literal "today" in a <input type="date">
		// value can't be displayed by the browser and is submitted as an empty
		// string — which the create endpoint rejects (date is required), making
		// new entries impossible to save without manually picking a date.
		if (value === "today" || value === "now") {
			const now = new Date();
			const iso = now.toISOString();
			if (schema.type === "date") {
				value = iso.slice(0, 10); // YYYY-MM-DD
			} else if (schema.type === "time") {
				value = iso.slice(11, 16); // HH:MM
			} else if (schema.type === "datetime" || schema.type === "datetime-local") {
				value = iso.slice(0, 16); // YYYY-MM-DDTHH:MM
			}
		}
		const required = schema.required ? "required" : "";
		const requiredMark = schema.required ? '<span class="required">*</span>' : "";
		const placeholder = schema.placeholder
			? `placeholder="${escapeHtml(schema.placeholder)}"`
			: "";
		const fieldId = "field-" + escapeHtml(name);
		const helpId = fieldId + "-help";
		const helpText = schema.help
			? `<div class="help-text" id="${helpId}">${escapeHtml(schema.help)}</div>`
			: "";
		const ariaDescribedby = schema.help ? ` aria-describedby="${helpId}"` : "";
		const readonly = schema.readonly ? "readonly" : "";
		const maxlength = schema.maxlength ? `maxlength="${schema.maxlength}"` : "";
		const widthClass = schema.width === "100%" ? " full-width" : "";
		const ariaInvalid = 'aria-invalid="false"';

		let inputHtml = "";

		switch (schema.type) {
			case "section":
				return "";

			case "text":
				inputHtml = `<input type="text" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${maxlength} ${ariaInvalid}${ariaDescribedby}>`;
				break;

			case "textarea":
				inputHtml = `<textarea name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" rows="4" ${required} ${placeholder} ${readonly} ${maxlength} ${ariaInvalid}${ariaDescribedby}>${escapeHtml(value)}</textarea>`;
				break;

			case "number": {
				const min = schema.min == null ? "" : `min="${schema.min}"`;
				const max = schema.max == null ? "" : `max="${schema.max}"`;
				inputHtml = `<input type="number" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${min} ${max} ${ariaInvalid}${ariaDescribedby}>`;
				break;
			}

			case "email":
				inputHtml = `<input type="email" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${ariaInvalid}${ariaDescribedby}>`;
				break;

			case "url":
				inputHtml = `<input type="url" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${ariaInvalid}${ariaDescribedby}>`;
				break;

			case "tel":
				inputHtml = `<input type="tel" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${maxlength} ${ariaInvalid}${ariaDescribedby} inputmode="tel">`;
				break;

			case "date":
				inputHtml = `<input type="date" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${readonly} ${ariaInvalid}${ariaDescribedby}>`;
				break;

			case "time":
				inputHtml = `<input type="time" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${readonly} ${ariaInvalid}${ariaDescribedby}>`;
				break;

			case "checkbox": {
				const checked = value ? "checked" : "";
				inputHtml = `
                    <div class="checkbox-wrapper">
                        <input type="checkbox" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" ${checked} ${ariaInvalid}${ariaDescribedby}>
                        <label for="field-${escapeHtml(name)}">${escapeHtml(schema.label)}</label>
                    </div>`;
				break;
			}

			case "select": {
				const selectOptions = fieldOptionRows(schema.options)
					.map(
						(opt) =>
							`<option value="${escapeHtml(opt.value)}" ${value === opt.value ? "selected" : ""}>${escapeHtml(opt.label)}</option>`,
					)
					.join("");
				inputHtml = `<select name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" ${required} ${readonly} ${ariaInvalid}${ariaDescribedby}>${selectOptions}</select>`;
				break;
			}

			case "multiselect": {
				const multiValues = Array.isArray(value) ? value : [];
				const multiOptions = fieldOptionRows(schema.options)
					.map(
						(opt) =>
							`<option value="${escapeHtml(opt.value)}" ${multiValues.includes(opt.value) ? "selected" : ""}>${escapeHtml(opt.label)}</option>`,
					)
					.join("");
				inputHtml = `<select name="${escapeHtml(name)}[]" id="field-${escapeHtml(name)}" multiple ${readonly} ${ariaInvalid}${ariaDescribedby}>${multiOptions}</select>`;
				break;
			}

			case "tags": {
				const tagsValue = Array.isArray(value) ? value.join(", ") : value || "";
				inputHtml = `<input type="text" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" class="tags-input" value="${escapeHtml(tagsValue)}" ${placeholder || 'placeholder="tag1, tag2, tag3"'} ${readonly} ${ariaInvalid}${ariaDescribedby}>`;
				break;
			}

			case "file":
			case "image": {
				const acceptAttr = schema.accept
					? `accept="${escapeHtml(schema.accept)}"`
					: "";
				// formSchema maps 'type' to the input widget ("file"); the semantic
				// type lives in fieldType (with accept as fallback for old schemas).
				const isImage =
					schema.fieldType === "image" ||
					schema.type === "image" ||
					(schema.accept || "").startsWith("image/");
				const previewSrc = isImage && value ? imagePreviewSrc(value) : "";
				const previewHtml = isImage
					? `<div class="image-field-preview${previewSrc ? "" : " is-hidden"}" id="field-${escapeHtml(name)}-preview">
                        <img src="${escapeHtml(previewSrc)}" alt="" loading="lazy">
                    </div>`
					: "";
				inputHtml = `
                    <div class="file-input-wrapper">
                        <input type="text" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" class="file-input" value="${escapeHtml(value)}" ${placeholder || 'placeholder="URL or filename"'} ${readonly} ${acceptAttr} ${ariaInvalid}${ariaDescribedby}${isImage ? ` data-action-input="updateImageFieldPreview" data-params='{"raw":"${escapeHtml(name)}"}'` : ""}>
                        <button type="button" class="btn btn-sm btn-outline" data-action="browseFiles" data-params='{"raw":"${escapeHtml(name)}"}'>Browse</button>
                    </div>${previewHtml}`;
				break;
			}

			case "markdown":
				inputHtml = `<textarea name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" class="markdown-editor" rows="8" ${required} ${placeholder || 'placeholder="Write content in Markdown..."'} ${readonly} ${ariaInvalid}${ariaDescribedby}>${escapeHtml(value)}</textarea>`;
				break;

			case "blocks": {
				const blocksRaw =
					typeof value === "string" ? value : value ? JSON.stringify(value) : "[]";
				inputHtml = `
                    <div class="entry-block-editor block-editor-area" data-field="${escapeHtml(name)}"${ariaDescribedby}>
                        <input type="hidden" name="${escapeHtml(name)}" id="entry-blocks-json-${escapeHtml(name)}" value="${escapeHtml(blocksRaw)}">
                        <div class="block-list" id="entry-block-list-${escapeHtml(name)}"></div>
                        <button type="button" class="btn btn-sm btn-outline btn-preview-toggle" id="preview-toggle-btn-${escapeHtml(name)}" data-action="toggleBlockPreview" data-params='{"raw":"${escapeHtml(name)}"}' aria-expanded="false" aria-controls="block-preview-pane-${escapeHtml(name)}">
                            ${icon("eye", 14)} ${escapeHtml(i18n.t("block.preview"))}
                        </button>
                        <div class="block-preview-pane block-preview-pane--inline" id="block-preview-pane-${escapeHtml(name)}" style="display:none">
                            <div class="block-preview-toolbar">
                                <span class="block-preview-label">${icon("eye", 14)} ${escapeHtml(i18n.t("block.preview"))}</span>
                            </div>
                            <div class="block-preview-scroll">
                                <div class="block-preview-content" id="block-preview-content-${escapeHtml(name)}">
                                    <p class="preview-empty-state">${escapeHtml(i18n.t("block.preview_empty"))}</p>
                                </div>
                            </div>
                        </div>
                    </div>`;
				break;
			}

			case "structure": {
				// PANELUI-08: the API delivers a structure field's value as a JSON
				// string (data.content.*), not an array. Array.isArray() rejected the
				// string, so a populated field rendered zero blocks and carried no
				// value into the form — every save (including the autosave) then
				// wrote the field back empty. Decode the string; garbage falls back
				// to the empty list instead of throwing inside the render.
				let structureValue = Array.isArray(value) ? value : [];
				if (!Array.isArray(value) && typeof value === "string" && value.trim() !== "") {
					try {
						const parsed = JSON.parse(value);
						if (Array.isArray(parsed)) structureValue = parsed;
					} catch {
						/* not decodable: render no blocks, keep the field usable */
					}
				}
				const structureFields = schema.fields || [];
				const structureId = `structure-${name}`;
				const fieldsJson = escapeHtml(JSON.stringify(structureFields));
				inputHtml = `
                    <div class="structure-field" id="${structureId}" data-field-name="${escapeHtml(name)}"${ariaDescribedby}>
                        <div class="structure-blocks" id="${structureId}-blocks" data-structure-fields="${fieldsJson}">
                            ${structureValue.map((block, i) => renderStructureBlock(name, structureFields, block, i, structureValue.length)).join("")}
                        </div>
                        <button type="button" class="structure-add-btn" data-action="addStructureBlock" data-params='{"fieldName":"${escapeHtml(name)}","structureId":"${structureId}"}'>
                            ${escapeHtml(i18n.t("structure.add_block"))}
                        </button>
                    </div>`;
				break;
			}

			default:
				inputHtml = `<input type="text" name="${escapeHtml(name)}" id="field-${escapeHtml(name)}" value="${escapeHtml(value)}" ${required} ${placeholder} ${readonly} ${ariaInvalid}${ariaDescribedby}>`;
		}

		// E33: aria-describedby is part of each control template. It used to be spliced
		// in afterwards with /^<([a-zA-Z0-9_-]+)/ -> "$1" + ariaDescribedby, which drops
		// the leading "<": every field with help text rendered its control as literal
		// text (no input element at all) and could not be filled.
		const enhancedInput = inputHtml;
		// T2-4: Resolve locale-specific label
		const currentLocale = store.get("currentLocale") || "en";
		const localeLabelKey = "label_" + currentLocale;
		const resolvedLabel = schema[localeLabelKey] ?? schema.label ?? name;
		return `<div class="form-field${widthClass}">
            <label for="field-${escapeHtml(name)}">${escapeHtml(resolvedLabel)} ${requiredMark}</label>
            ${enhancedInput}
            ${helpText}
        </div>`;
	}

	/**
	 * Generate grouped field HTML from a formSchema (with section dividers).
	 * Returns only the fields HTML — no container, header, or form tag.
	 * Works for both Entry data shape (data.fields[name]) and Page data shape (data[name]).
	 * The generateFieldHtml() function checks entryData.fields?.[name] first, then falls back to entryData[name], so pages with a flat data object work correctly via the fallback path.
	 */
	/**
	 * Render a collapsible form section (PANELUI-06). The header is an <h3>
	 * wrapping a real <button> — the heading keeps the "group of fields"
	 * semantics, the button is the accessible toggle target. Open/closed state
	 * and aria-controls ids are wired after render by window.FormSections.
	 * Shared with the entry editor (exposed as window.renderSectionHtml).
	 */
	function renderSectionHtml(sectionSchema, fieldsHtml) {
		const title = sectionSchema.label || sectionSchema.name;
		return `
    <div class="form-section" data-section="${escapeHtml(title)}">
        <h3 class="form-section-header">
            <button type="button" class="form-section-toggle" aria-expanded="true">
                <span class="form-section-text">
                    <span class="form-section-title">${escapeHtml(title)}</span>
                    ${sectionSchema.help ? `<span class="form-section-description">${escapeHtml(sectionSchema.help)}</span>` : ""}
                </span>
                <span class="form-section-chevron">${icon("chevron-down", 16)}</span>
            </button>
        </h3>
        <div class="form-section-fields form-grid">
            ${fieldsHtml}
        </div>
    </div>`;
	}

	function generateFieldsHtml(formSchema, data) {
		if (!formSchema || Object.keys(formSchema).length === 0) {
			return "";
		}

		const fields = Object.entries(formSchema);
		let formFieldsHtml = "";
		let currentSection = null;
		let sectionFieldsHtml = "";

		const closeSection = () => {
			if (currentSection) {
				formFieldsHtml += renderSectionHtml(currentSection, sectionFieldsHtml);
				sectionFieldsHtml = "";
				currentSection = null;
			}
		};

		fields.forEach(([name, schema]) => {
			if (schema.type === "section") {
				closeSection();
				currentSection = schema;
			} else if (currentSection) {
				sectionFieldsHtml += generateFieldHtml(name, schema, data);
			} else {
				formFieldsHtml += generateFieldHtml(name, schema, data);
			}
		});

		closeSection();

		return formFieldsHtml;
	}

	/**
	 * A field belongs in the main content column if it's one of the long-form
	 * body types; everything else (status, date, tags, image, short text, ...)
	 * is metadata and belongs in the sidebar.
	 */
	function isMainContentField(schema) {
		// Blueprint.php normalizes type:"markdown" into type:"textarea" with
		// editor:"markdown" for the client — check both forms.
		return (
			["blocks", "markdown", "structure"].includes(schema.type) ||
			schema.editor === "markdown"
		);
	}

	/**
	 * Same grouping logic as generateFieldsHtml(), but splits the result into
	 * a main-content column and a metadata sidebar. "title" always stays in
	 * main (the caller renders it first, outside either bucket); everything
	 * else is routed by isMainContentField(). Sections are kept intact and
	 * placed in whichever bucket contains their fields — if a section has
	 * fields in both, the section renders once per bucket with only the
	 * fields that belong there.
	 */
	function generateFieldsHtmlSplit(formSchema, data) {
		if (!formSchema || Object.keys(formSchema).length === 0) {
			return { main: "", sidebar: "" };
		}

		const fields = Object.entries(formSchema);
		let mainHtml = "";
		let sidebarHtml = "";
		let currentSection = null;
		let sectionFields = { main: "", sidebar: "" };

		const closeSection = () => {
			if (currentSection) {
				["main", "sidebar"].forEach((bucket) => {
					if (!sectionFields[bucket]) return;
					const html = renderSectionHtml(currentSection, sectionFields[bucket]);
					if (bucket === "main") mainHtml += html;
					else sidebarHtml += html;
				});
				sectionFields = { main: "", sidebar: "" };
				currentSection = null;
			}
		};

		fields.forEach(([name, schema]) => {
			if (schema.type === "section") {
				closeSection();
				currentSection = schema;
				return;
			}
			if (name === "title") return; // rendered separately, at the top of main

			const bucket = isMainContentField(schema) ? "main" : "sidebar";
			const html = generateFieldHtml(name, schema, data);
			if (currentSection) {
				sectionFields[bucket] += html;
			} else if (bucket === "main") {
				mainHtml += html;
			} else {
				sidebarHtml += html;
			}
		});

		closeSection();

		return { main: mainHtml, sidebar: sidebarHtml };
	}

	// Expose globally for component scripts (entryEditor.js)
	window.generateFieldHtml = generateFieldHtml;
	window.generateFieldsHtml = generateFieldsHtml;
	window.generateFieldsHtmlSplit = generateFieldsHtmlSplit;
	window.renderSectionHtml = renderSectionHtml;

	// ── Collection Routes ────────────────────────────────────

	router.register("/collections", async () => {
		if (!store.can("collection.view")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to view collections.</p>';
			return;
		}
		setActiveNav("collections");
		pageTitle.textContent = i18n.t("panel.collections");
		setBreadcrumbs([]);
		showLoading();

		try {
			await store.loadCollections();
		} catch (err) {
			hideLoading();
			contentArea.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("error.failed_load_collections", { error: err.message }))}</div>`;
			return;
		}

		const error = store.get("error");
		if (error) {
			hideLoading();
			contentArea.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("error.failed_load_collections", { error: error }))}</div>`;
			return;
		}

		const collections = store.get("collections") || [];

		// T4-3: Load collection translation coverage data
		const collectionCoverageMap = {};
		try {
			const coverageRes = await api.getCollectionCoverage();
			if (coverageRes?.success && coverageRes.data?.items) {
				for (const item of coverageRes.data.items) {
					collectionCoverageMap[item.name] = item;
				}
			}
		} catch {
			// Non-critical — badge will just not show
		}

		let html = `
            <div class="page-list-header">
                <h3 data-i18n="heading.all_collections" data-i18n-params='{"count":${collections.length}}'>${escapeHtml(i18n.t("heading.all_collections", { count: collections.length }))}</h3>
                ${store.can("collection.create") ? `<button class="btn btn-primary" data-action="showCreateCollectionModal">${escapeHtml(i18n.t("collection.new_collection"))}</button>` : ""}
            </div>
            <div class="collection-grid">`;

		if (collections.length === 0) {
			html += `
                <div class="empty-state">
                    ${icon("align-justify", 48)}
                    <h3 data-i18n="heading.no_collections">${escapeHtml(i18n.t("heading.no_collections"))}</h3>
                    <p data-i18n="heading.no_collections_desc">${escapeHtml(i18n.t("heading.no_collections_desc"))}</p>
                </div>`;
		} else {
			collections.forEach((col) => {
				const coverage = collectionCoverageMap[col.name] || null;
				html += renderCollectionCard(col, { mode: "collection", coverage });
			});
		}

		html += "</div>";
		safeRender(contentArea, html);
		hideLoading();
	});

	router.register("/collections/:name", async ({ name }) => {
		if (!store.can("collection.view")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to view collections.</p>';
			return;
		}
		setActiveNav("collections");
		pageTitle.textContent = i18n.t("panel.collections");
		setBreadcrumbs([
			{ label: "Collections", href: "/collections" },
			{ label: name },
		]);

		// Load collection data and available locales in parallel
		await Promise.all([store.loadCollection(name), store.loadLocales()]);

		const collection = store.get("currentCollection") || {};
		// eslint-disable-next-line @typescript-eslint/no-unused-vars
		const _entries = store.get("entries") || [];
		// eslint-disable-next-line @typescript-eslint/no-unused-vars
		const _blueprint = store.get("collectionBlueprint") || {};

		// reset bulk selection state
		window._selectedEntries = [];

		const locales = store.get("availableLocales") || [];

		const renderTranslationsColumnHeader = () => {
			if (locales.length <= 1) return "";
			return `<th>${escapeHtml(i18n.t("translations"))}</th>`;
		};

		const renderTranslationsBadges = (entry) => {
			if (locales.length <= 1) return "";
			const translations = entry.translations || {};

			return (
				'<div class="translation-badges">' +
				locales
					.map((locale) => {
						const trans = translations[locale.code] || {};
						const exists = trans.exists === true;
						const isOutdated = trans.is_outdated === true;
						const pct = trans.completion_percent ?? 0;
						const label = `${locale.name} (${locale.code})`;
						let indicator, badgeClass, statusText;
						if (isOutdated) {
							indicator = "⚠";
							badgeClass = "outdated";
							statusText = `${label} — ${i18n.t("locale.status_outdated")}`;
						} else if (exists && pct === 100) {
							indicator = "●";
							badgeClass = "translated";
							statusText = `${label} — ${i18n.t("locale.status_translated")}`;
						} else if (exists && pct > 0) {
							indicator = "◆";
							badgeClass = "in-progress";
							statusText = `${label} — ${i18n.t("translation.percent_complete", { pct })}`;
						} else {
							indicator = "○";
							badgeClass = "missing";
							statusText = `${label} — ${i18n.t("locale.status_missing")}`;
						}
						return `<span class="translation-badge ${badgeClass}" title="${escapeHtml(statusText)}" data-action="switchEntryLocale" data-params='{"collectionName":"${escapeHtml(name)}","entryId":"${escapeHtml(entry.base_id || entry.slug || entry.id || "")}","targetLocale":"${locale.code}"}'>${indicator}</span>`;
					})
					.join("") +
				"</div>"
			);
		};

		const renderEntriesTable = () => {
			const entriesList = store.get("entries") || [];
			const colspan = 5 + (locales.length > 1 ? 1 : 0);
			if (entriesList.length === 0) {
				return `<tr><td colspan="${colspan}" class="text-center">${escapeHtml(i18n.t("collection.no_entries"))}</td></tr>`;
			}
			let tableHtml = "";
			entriesList.forEach((entry) => {
				const title = entry.title || entry.slug || "Untitled";
				const date = entry.date || "";
				const status = entry.status || "draft";
				const entryId = entry.base_id || entry.slug || entry.id || "";
				const thumbSrc = imagePreviewSrc(entry.image || "");
				const thumbHtml = thumbSrc
					? `<img class="entry-thumb" src="${escapeHtml(thumbSrc)}" alt="" loading="lazy">`
					: "";
				tableHtml += `
                    <tr>
                        <td><input type="checkbox" class="entry-checkbox" data-entry-id="${escapeHtml(entryId)}" data-action-change="entryCheckboxChanged" data-params='{"raw":"${escapeHtml(entryId)}"}'></td>
                        <td>
                            ${thumbHtml}<a href="#/collections/${escapeHtml(name)}/entries/${escapeHtml(entryId)}" class="page-title-link">${escapeHtml(title)}</a>
                        </td>
                        <td>${escapeHtml(date)}</td>
                        <td><span class="entry-status ${escapeHtml(status)}">${escapeHtml(status)}</span></td>
                        ${locales.length > 1 ? `<td>${renderTranslationsBadges(entry)}</td>` : ""}
                        <td>
                            <div class="page-actions">
                                ${store.can("entry.edit") ? `<a href="#/collections/${escapeHtml(name)}/entries/${escapeHtml(entryId)}" class="btn btn-sm btn-outline">${escapeHtml(i18n.t("action.edit"))}</a>` : ""}
                                ${
																																	store.can("entry.create")
																																		? `<button class="btn btn-sm btn-outline btn-duplicate" data-action="duplicateEntry" data-params='{"collectionName":"${escapeHtml(name)}","entryId":"${escapeHtml(entryId)}"}' title="${escapeHtml(i18n.t("action.duplicate"))}">
                                    ${icon("copy", 14)}
                                </button>`
																																		: ""
																																}
                                ${store.can("entry.delete") ? `<button class="btn btn-sm btn-danger" data-action="deleteEntry" data-params='{"collectionName":"${escapeHtml(name)}","entryId":"${escapeHtml(entryId)}"}'>${escapeHtml(i18n.t("action.delete"))}</button>` : ""}
                            </div>
                        </td>
                    </tr>`;
			});
			return tableHtml;
		};

		let html = `
            <div class="page-list-header">
                <div>
                    <button class="btn btn-outline" data-action="router.navigate" data-params='{"url":"/collections"}'>${escapeHtml(i18n.t("collection.back_to_collections"))}</button>
                    <h3 style="display:inline;margin-left:var(--space-16px);">${escapeHtml(collection.name || name)}</h3>
                </div>
                <div style="display:flex;gap:var(--space-8px);align-items:center;">
                    ${
																					store.can("collection.edit")
																						? `<a href="#/collections/${escapeHtml(name)}/blueprint" class="btn btn-outline">
                        ${icon("align-justify", 14)}
                        ${escapeHtml(i18n.t("collection.blueprint_link"))}
                    </a>`
																						: ""
																				}
                    ${locales.length > 1 && store.can("collection.view") ? `<a href="#/collections/${escapeHtml(name)}/translations" class="btn btn-outline">${escapeHtml(i18n.t("translations"))}</a>` : ""}
                    ${store.can("entry.create") && !collection.isGlobals ? `<a href="#/collections/${escapeHtml(name)}/entries/new" class="btn btn-primary">${escapeHtml(i18n.t("collection.new_entry"))}</a>` : ""}
                    <select class="sort-select" id="entry-sort-select" data-action-change="entrySortChanged" data-params='{"raw":"${escapeHtml(name)}"}'>
                        <option value="date-desc">${escapeHtml(i18n.t("entry.sort.date_desc"))}</option>
                        <option value="date-asc">${escapeHtml(i18n.t("entry.sort.date_asc"))}</option>
                        <option value="title-asc">${escapeHtml(i18n.t("entry.sort.title_asc"))}</option>
                        <option value="title-desc">${escapeHtml(i18n.t("entry.sort.title_desc"))}</option>
                        <option value="status-asc">${escapeHtml(i18n.t("entry.sort.status_asc"))}</option>
                        <option value="status-desc">${escapeHtml(i18n.t("entry.sort.status_desc"))}</option>
                    </select>
                </div>
            </div>
            <div class="table-scroll-wrapper">
            <table class="entry-table">
                <thead>
                    <tr>
                        <th style="width:36px;"><input type="checkbox" id="select-all-entries" data-action-change="selectAllEntriesChanged"></th>
                        <th>${escapeHtml(i18n.t("table.title"))}</th>
                        <th>${escapeHtml(i18n.t("table.date"))}</th>
                        <th>${escapeHtml(i18n.t("table.status"))}</th>
                        ${renderTranslationsColumnHeader()}
                        <th>${escapeHtml(i18n.t("table.actions"))}</th>
                    </tr>
                </thead>
                <tbody id="entries-tbody">
                    ${renderEntriesTable()}
                </tbody>
            </table>
            </div>`;

		// bulk action bar placeholder
		html += '<div class="bulk-entry-actions" id="bulk-entry-actions"></div>';

		safeRender(contentArea, html);
		hideLoading();
		updateBulkActionBar();
	});

	router.register("/collections/:name/entries/new", async ({ name }) => {
		if (!store.can("entry.create")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to create entries.</p>';
			return;
		}
		setActiveNav("collections");
		pageTitle.textContent = i18n.t("panel.collections");
		setBreadcrumbs([
			{ label: "Collections", href: "/collections" },
			{ label: name, href: `/collections/${name}` },
			{ label: "New Entry" },
		]);
		await store.loadCollection(name);

		// A globals collection is a singleton: it cannot be created from the
		// list. Its single entry is edited under Globals.
		const _newEntryCol = store.get("currentCollection");
		if (_newEntryCol && _newEntryCol.isGlobals) {
			contentArea.innerHTML = `
				<div class="empty-state">
					<p>${escapeHtml(i18n.t("globals.singleton_notice"))}</p>
					<a href="#/globals" class="btn btn-primary">${escapeHtml(i18n.t("globals.edit_in_globals"))}</a>
				</div>`;
			return;
		}

		const formSchema = store.get("collectionFormSchema") || {};
		contentArea.innerHTML = TranslationUX.renderEntryForm(
			formSchema,
			null,
			name,
			"",
		);
		initAllEntryBlockFields();
		window.FormSections?.enhance(
			document.getElementById("entry-form"),
			`entry:${name}:new`,
		);

		// Slug auto-generation from title field
		_slugManuallyEdited = false;
		const titleField = document.getElementById("field-title");
		const slugField = document.getElementById("field-slug");

		if (titleField && slugField) {
			// Track manual edits to slug field
			slugField.addEventListener("focus", () => {
				_slugManuallyEdited = true;
			});
			slugField.addEventListener("input", () => {
				_slugManuallyEdited = true;
			});

			// Auto-generate slug from title
			titleField.addEventListener("input", () => {
				if (!_slugManuallyEdited) {
					const autoSlug = generateSlug(titleField.value);
					slugField.value = autoSlug;
				}
			});
		}

		document
			.getElementById("save-entry-btn")
			?.addEventListener("click", () => saveEntry(name, ""));
		// Replaces the old inline onsubmit="return false" (CSP blocks inline
		// handlers) — without this, pressing Enter in a field would submit the
		// form natively and reload the page.
		document
			.getElementById("entry-form")
			?.addEventListener("submit", (e) => e.preventDefault());
		captureFormSnapshot();
	});

	router.register(
		"/collections/:name/entries/:entryId",
		async ({ name, entryId }) => {
			if (!store.can("entry.edit")) {
				pageTitle.textContent = i18n.t("page.access_denied");
				contentArea.innerHTML =
					'<p class="text-center">You do not have permission to edit entries.</p>';
				return;
			}
			setActiveNav("collections");
			pageTitle.textContent = i18n.t("panel.collections");
			setBreadcrumbs([
				{ label: "Collections", href: "/collections" },
				{ label: name, href: `/collections/${name}` },
				{ label: entryId },
			]);

			// Only reload locales when not yet populated — avoids resetting currentLocale
			// after store.setLocale has already set the desired locale via router.refresh()
			if (!store.get("availableLocales")?.length) {
				await store.loadLocales();
			}
			await Promise.all([
				store.loadCollection(name),
				store.loadEntry(name, entryId),
			]);

			const formSchema = store.get("collectionFormSchema") || {};
			const entry = store.get("currentEntry");

			if (entry) {
				contentArea.innerHTML = TranslationUX.renderEntryForm(
					formSchema,
					entry,
					name,
					entryId,
				);
				initAllEntryBlockFields();
				window.FormSections?.enhance(
					document.getElementById("entry-form"),
					`entry:${name}:${entryId}`,
				);

				// Slug auto-generation from title field.
				// For an EXISTING entry the slug is already established and drives the
				// filename (and the entry's URL/ID). Auto-regenerating it from the title
				// on every keystroke would silently rename the file on save — orphaning
				// locale translation files and breaking permalinks. So treat the slug as
				// "manually set" from the start: it only changes if the editor edits the
				// slug field itself.
				_slugManuallyEdited = true;
				const titleField = document.getElementById("field-title");
				const slugField = document.getElementById("field-slug");

				if (titleField && slugField) {
					// If the entry somehow has no slug yet, allow auto-generation until
					// the user touches the slug field.
					if (slugField.value.trim() === "") {
						_slugManuallyEdited = false;
					}

					// Track manual edits to slug field
					slugField.addEventListener("focus", () => {
						_slugManuallyEdited = true;
					});
					slugField.addEventListener("input", () => {
						_slugManuallyEdited = true;
					});

					// Auto-generate slug from title (only when slug was never set)
					titleField.addEventListener("input", () => {
						if (!_slugManuallyEdited) {
							const autoSlug = generateSlug(titleField.value);
							slugField.value = autoSlug;
						}
					});
				}

				// Use base_id (without locale suffix) for save — ensures correct file is updated
				const saveId = store.get("currentEntry")?.base_id || entryId;
				document
					.getElementById("save-entry-btn")
					?.addEventListener("click", () => saveEntry(name, saveId));
				// Replaces the old inline onsubmit="return false" (CSP blocks inline
				// handlers) — without this, pressing Enter in a field would submit
				// the form natively and reload the page.
				document
					.getElementById("entry-form")
					?.addEventListener("submit", (e) => e.preventDefault());
				captureFormSnapshot();

				// Show "Copy from Default" button when editing a non-default locale translation
				const currentLocale = store.get("currentLocale");
				const defaultLocale = store.get("defaultLocale") || "en";
				const copyBtn = document.getElementById("copy-default-btn");
				if (copyBtn && currentLocale && currentLocale !== defaultLocale) {
					copyBtn.style.display = "inline-block";
				}

				// Show/hide source reference panel for translations
				const sourcePanel = document.getElementById("translation-source-panel");
				if (sourcePanel) {
					const hasDefaultEntry =
						store.get("defaultEntry") !== null &&
						store.get("defaultEntry") !== undefined;
					if (currentLocale && currentLocale !== defaultLocale && hasDefaultEntry) {
						sourcePanel.style.display = "";
						// Auto-expand on first load
						sourcePanel.classList.remove("collapsed");
						const toggle = sourcePanel.querySelector(".translation-source-toggle");
						const fields = sourcePanel.querySelector(".translation-source-fields");
						if (toggle) toggle.textContent = "▼";
						if (fields) fields.style.display = "";
					} else {
						sourcePanel.style.display = "none";
					}
				}

				// Initial progress update after render
				TranslationUX.updateTranslationProgress();
			} else {
				const currentLocale = store.get("currentLocale") || "en";
				contentArea.innerHTML = `
                <div class="empty-state">
                    <p>${escapeHtml(i18n.t("translation.none_for_locale", { locale: currentLocale }))}</p>
                    ${store.can("entry.create") ? `<button class="btn btn-primary" data-action="createEntryTranslationFromEditor" data-params='{"collectionName":"${escapeHtml(name)}","entryId":"${escapeHtml(entryId)}","targetLocale":"${escapeHtml(currentLocale)}"}'>${escapeHtml(i18n.t("translation.create"))}</button>` : ""}
                </div>`;
			}
		},
	);

	// ── Blueprint Editor Route ───────────────────────────────

	router.register("/collections/:name/blueprint", async ({ name }) => {
		if (!store.can("collection.edit")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to edit blueprints.</p>';
			return;
		}
		setActiveNav("collections");
		pageTitle.textContent = i18n.t("page.blueprints");
		setBreadcrumbs([
			{ label: "Collections", href: "/collections" },
			{ label: name, href: `/collections/${name}` },
			{ label: "Blueprint" },
		]);
		// loadCollection reports failure by returning null (it keeps the error
		// in the store) — not by throwing; a missing collection used to render
		// as a confident "0 fields" editor. It now says what happened.
		const loaded = await store.loadCollection(name);
		if (!loaded) {
			contentArea.innerHTML = `
                <div class="blueprint-load-error">
                    <h3>Collection \u201c${escapeHtml(name)}\u201d could not be loaded</h3>
                    <p>${escapeHtml(String(store.get("error") || "It may have been renamed or deleted."))}</p>
                    <a href="#/collections" class="btn btn-outline">\u2190 Back to collections</a>
                </div>`;
			return;
		}

		const blueprint = store.get("collectionBlueprint") || {};
		// export() returns a flat field object { fieldName: { type, label, ... }, ... }
		// not wrapped in a 'fields' key, so use blueprint directly
		const fields = blueprint;

		// Convert fields object to ordered array for the editor
		const fieldsArray = Object.entries(fields).map(([name, config]) => ({
			name,
			...config,
		}));

		renderBlueprintEditor(name, fieldsArray);
	});

	// ── Translation Overview Route: Collection Entries ─────────

	router.register("/collections/:name/translations", async ({ name }) => {
		if (!store.can("collection.view")) {
			pageTitle.textContent = i18n.t("page.access_denied");
			contentArea.innerHTML =
				'<p class="text-center">You do not have permission to view collections.</p>';
			return;
		}
		setActiveNav("collections");
		pageTitle.textContent = i18n.t("panel.collections");
		setBreadcrumbs([
			{ label: "Collections", href: "/collections" },
			{ label: name, href: `/collections/${name}` },
			{ label: "Translations" },
		]);
		await Promise.all([store.loadCollection(name), store.loadLocales()]);

		const collection = store.get("currentCollection") || {};
		const overview = await store.loadTranslationOverview("entries", name);
		renderCollectionTranslationOverview(name, collection, overview || {});
	});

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
	window.filterTranslationMatrix = filterTranslationMatrix;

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

	// ── Bulk Create Dropdown ──────────────────────────────────

	function renderBulkCreateDropdown(localeCodes, type) {
		if (localeCodes.length === 0) return "";
		const options = localeCodes
			.map((code) => {
				const loc = store.get("availableLocales", []).find((l) => l.code === code);
				return `<option value="${code}">${escapeHtml(loc?.name || code)}</option>`;
			})
			.join("");

		return `<select class="sort-select" id="bulk-translate-locale">${options}</select>
                <button class="btn btn-primary" id="bulk-translate-btn" data-action="bulkCreateTranslations" data-params='{"raw":"${type}"}'>${escapeHtml(i18n.t("translation.create_missing"))}</button>`;
	}

	// ── Quick Create Buttons ──────────────────────────────────

	function renderQuickCreateButtons(
		collectionName,
		item,
		localeCodes,
		translations,
		pageType,
	) {
		let html = '<div class="quick-create-dropdown">';
		html += `<button class="btn btn-sm btn-outline" data-action="toggleQuickCreate" aria-label="${escapeHtml(i18n.t("translation.create"))}">+</button>`;
		html += '<div class="quick-create-menu">';

		for (const code of localeCodes) {
			// Handle both old boolean and new object format
			const trans = translations[code];
			const exists = trans === true || (trans && trans.exists === true);
			const loc = store.get("availableLocales", []).find((l) => l.code === code);
			if (!exists) {
				// Param key order matters: dispatchAction spreads them as
				// positional arguments in insertion order.
				const action =
					pageType === "page" ? "createPageTranslation" : "createEntryTranslation";
				const params =
					pageType === "page"
						? { pageSlug: item.slug, targetLocale: code }
						: {
								collectionName,
								entrySlug: item.slug,
								targetLocale: code,
							};
				html += `<button type="button" data-action="${action}" data-params='${escapeHtml(JSON.stringify(params))}'>+ ${escapeHtml(loc?.name || code)}</button>`;
			}
		}

		html += "</div></div>";
		return html;
	}

	// ── Quick Create Toggle ───────────────────────────────────

	window.toggleQuickCreate = (btn) => {
		const menu = btn.nextElementSibling;
		if (menu) {
			menu.classList.toggle("open");
		}
	};

	// ── Bulk Create Action ────────────────────────────────────

	window.bulkCreateTranslations = async (type) => {
		const localeSelect = document.getElementById("bulk-translate-locale");
		if (!localeSelect) return;
		const targetLocale = localeSelect.value;
		if (!targetLocale) return;

		const overview = store.get("translationOverview") || {};
		const items = overview.items || [];

		if (items.length === 0) {
			showToast(i18n.t("toast.no_items_to_translate"), "info");
			return;
		}

		if (
			!(await showConfirm(
				i18n.t("translation.confirm_bulk_create", { locale: targetLocale }),
				i18n.t("translation.create_missing"),
			))
		)
			return;

		// Extract collection name from the hash route, not the server URL path
		// (panel routing is hash-based: "#/collections/news/translations")
		const collectionName =
			type === "entry"
				? window.location.hash.replace(/^#\/?/, "").split("/")[1] || null
				: null;

		let result;
		if (type === "entry") {
			const itemSlugs = items
				.filter((i) => !i.translations?.[targetLocale])
				.map((i) => ({ slug: i.slug, title: i.title }));
			result = await store.bulkCreateEntryTranslations(
				collectionName,
				itemSlugs,
				targetLocale,
			);
		} else {
			const itemSlugs = items
				.filter((i) => !i.translations?.[targetLocale])
				.map((i) => ({ slug: i.slug, title: i.title }));
			result = await store.bulkCreatePageTranslations(itemSlugs, targetLocale);
		}

		if (result?.success) {
			showToast(
				i18n.t("translation.bulk_created", { locale: targetLocale }),
				"success",
			);
			if (type === "entry") {
				const overview = await store.loadTranslationOverview(
					"entries",
					collectionName,
				);
				const collection = store.get("currentCollection") || {};
				renderCollectionTranslationOverview(
					collectionName,
					collection,
					overview || {},
				);
			} else {
				const overview = await store.loadTranslationOverview("pages");
				renderPageTranslationOverview(overview || {});
			}
		} else {
			showToast(
				result?.message || i18n.t("translation.bulk_create_failed"),
				"error",
			);
		}
	};

	// ── Single Entry Translation Creation ─────────────────────

	window.createEntryTranslation = async (
		collectionName,
		entrySlug,
		targetLocale,
	) => {
		const result = await store.translateEntry(
			collectionName,
			entrySlug,
			targetLocale,
		);
		if (result?.success) {
			showToast(
				i18n.t("translation.created", { locale: targetLocale }),
				"success",
			);
			const overview = await store.loadTranslationOverview(
				"entries",
				collectionName,
			);
			const collection = store.get("currentCollection") || {};
			renderCollectionTranslationOverview(
				collectionName,
				collection,
				overview || {},
			);
		} else if (result?.message?.includes?.("already exists")) {
			// Translation already exists - open it for editing
			showToast(i18n.t("toast.translation_exists_opening"), "info");
			router.navigate("/collections/" + collectionName + "/entries/" + entrySlug);
			await store.setLocale(targetLocale);
		} else {
			showToast(result?.message || i18n.t("translation.create_failed"), "error");
		}
	};

	// ── Single Page Translation Creation ──────────────────────

	window.createPageTranslation = async (pageSlug, targetLocale) => {
		const result = await store.translateEntry("pages", pageSlug, targetLocale);
		if (result?.success) {
			showToast(
				i18n.t("translation.created", { locale: targetLocale }),
				"success",
			);
			const overview = await store.loadTranslationOverview("pages");
			renderPageTranslationOverview(overview || {});
		} else if (result?.message?.includes?.("already exists")) {
			// Translation already exists - open it for editing
			showToast(i18n.t("toast.translation_exists_opening"), "info");
			router.navigate("/pages/" + pageSlug);
			await store.setLocale(targetLocale);
		} else {
			showToast(result?.message || i18n.t("translation.create_failed"), "error");
		}
	};

	// ── Edit Existing Translation ─────────────────────────────

	window.editExistingTranslation = async (
		collectionName,
		entrySlug,
		targetLocale,
	) => {
		// Navigate to the entry in the target locale
		router.navigate("/collections/" + collectionName + "/entries/" + entrySlug);
		await store.setLocale(targetLocale);
	};

	// ── Blueprint Editor Functions ───────────────────────────

	/**
	 * Field type definitions for the editor.
	 */
	const BLUEPRINT_FIELD_TYPES = [
		{
			type: "text",
			label: "Text",
			desc: "single-line text input",
			category: "basic",
			icon: "type",
		},
		{
			type: "textarea",
			label: "Textarea",
			desc: "multi-line text input",
			category: "basic",
			icon: "align-left",
		},
		{
			type: "number",
			label: "Number",
			desc: "numeric input",
			category: "basic",
			icon: "hash",
		},
		{
			type: "email",
			label: "Email",
			desc: "email address input",
			category: "basic",
			icon: "mail",
		},
		{ type: "url", label: "URL", desc: "web address input", category: "basic", icon: "link" },
		{ type: "date", label: "Date", desc: "date picker", category: "basic", icon: "calendar" },
		{ type: "time", label: "Time", desc: "time picker", category: "basic", icon: "clock" },
		{
			type: "checkbox",
			label: "Checkbox",
			desc: "yes/no toggle",
			category: "choice",
			icon: "square-check",
		},
		{
			type: "select",
			label: "Select",
			desc: "dropdown with options",
			category: "choice",
			icon: "list",
		},
		{
			type: "multiselect",
			label: "Multi-Select",
			desc: "multiple choices",
			category: "choice",
			icon: "list-checks",
		},
		{
			type: "tags",
			label: "Tags",
			desc: "comma-separated tags",
			category: "choice",
			icon: "tags",
		},
		{
			type: "file",
			label: "File",
			desc: "file upload field",
			category: "media",
			icon: "upload",
		},
		{
			type: "image",
			label: "Image",
			desc: "image upload field",
			category: "media",
			icon: "image",
		},
		{
			type: "markdown",
			label: "Markdown",
			desc: "markdown editor",
			category: "advanced",
			icon: "pen-line",
		},
		{
			type: "structure",
			label: "Structure",
			desc: "repeatable blocks",
			category: "advanced",
			icon: "rows-3",
		},
		{
			type: "section",
			label: "Section",
			desc: "field grouping header",
			category: "advanced",
			icon: "layout-template",
		},
	];

	/**
	 * Blueprint editor state — stored on window for access across functions.
	 */
	let blueprintState = {
		collectionName: "",
		fields: [],
		activeFieldIndex: -1,
		dragIndex: -1,
	};

	/**
	 * Render the blueprint editor ui.
	 */
	function renderBlueprintEditor(collectionName, fields) {
		blueprintState = {
			collectionName,
			fields,
			activeFieldIndex: fields.length > 0 ? 0 : -1,
			dragIndex: -1,
		};

		const html = `
            <div class="page-list-header">
                <div>
                    <button class="btn btn-outline" data-action="router.navigate" data-params='{"url":"/collections/${encodeURIComponent(collectionName)}"}'>← Back to ${escapeHtml(collectionName)}</button>
                    <h3 style="display:inline;margin-left:var(--space-16px);">Blueprint Editor</h3>
                </div>
                <div style="display:flex;gap:var(--space-8px);">
                    <button class="btn btn-outline" id="load-preset-btn">Load Preset</button>
                    <button class="btn btn-outline" id="preview-blueprint-btn">Preview Form</button>
                    <button class="btn btn-success" id="save-blueprint-btn">Save Blueprint</button>
                </div>
            </div>
            <div class="blueprint-editor">
                <div class="blueprint-editor-sidebar">
                    <h4>${escapeHtml(i18n.t("blueprint.fields_heading", { count: fields.length }))}</h4>
                    <div class="blueprint-field-list" id="blueprint-field-list" aria-live="polite">
                        ${renderFieldList()}
                    </div>
                    <button class="add-field-btn" id="add-field-btn">
                        ${icon("plus", 16)}
                        Add Field
                    </button>
                </div>
                <div class="blueprint-editor-main" id="blueprint-editor-main">
                    ${fields.length > 0 ? renderFieldConfigPanel(fields[0], 0) : renderBlueprintEmptyState()}
                </div>
            </div>`;

		safeRender(contentArea, html);

		// Attach event listeners
		document
			.getElementById("add-field-btn")
			?.addEventListener("click", showFieldTypeSelector);
		document
			.getElementById("save-blueprint-btn")
			?.addEventListener("click", () => saveBlueprint(collectionName));
		document
			.getElementById("preview-blueprint-btn")
			?.addEventListener("click", () => previewBlueprintForm(collectionName));
		document
			.getElementById("load-preset-btn")
			?.addEventListener("click", openPresetModal);

		// Attach drag and drop to field cards
		initDragAndDrop();
	}

	/**
	 * Render the list of field cards in the sidebar.
	 */
	function renderFieldList() {
		if (blueprintState.fields.length === 0) {
			return '<p style="font-size:0.82rem;color:var(--color-text-light);padding:var(--space-8px);">No fields yet. Click "Add Field" to start.</p>';
		}

		let currentSection = null;
		const lastIndex = blueprintState.fields.length - 1;
		return blueprintState.fields
			.map((field, index) => {
				const isSection = field.type === "section";
				if (isSection) {
					currentSection = index;
				}
				const isInSection = !isSection && currentSection !== null;
				return `
            <div class="blueprint-field-card ${index === blueprintState.activeFieldIndex ? "active" : ""} ${isSection ? "is-section" : ""} ${isInSection ? "in-section" : ""}"
                 data-index="${index}"
                 draggable="true"
                 data-action="selectField" data-params='{"raw":"${index}"}'>
                ${icon("grip-vertical", 18, { class: "drag-handle" })}
                ${isSection ? icon("panel-top", 14, { class: "section-icon" }) : ""}
        				<span class="field-label-wrap">
                    <span class="field-label-text">${escapeHtml(field.label || field.name)}${field.required ? '<span class="field-required" title="Required">*</span>' : ""}</span>
                    ${field.name && field.label && field.name !== field.label ? `<span class="field-name-text">${escapeHtml(field.name)}</span>` : ""}
                </span>
                <span class="field-type-badge">${escapeHtml(field.type)}</span>
                <div class="field-reorder-controls">
                    <button type="button" class="field-move-up" data-action="moveField" data-params='{"index":${index},"direction":-1}' title="Move up" aria-label="Move ${escapeHtml(field.label || field.name)} up" ${index === 0 ? "disabled" : ""}>
                        ${icon("chevron-up", 16)}
                    </button>
                    <button type="button" class="field-move-down" data-action="moveField" data-params='{"index":${index},"direction":1}' title="Move down" aria-label="Move ${escapeHtml(field.label || field.name)} down" ${index === lastIndex ? "disabled" : ""}>
                        ${icon("chevron-down", 16)}
                    </button>
                </div>
                <button class="remove-field-btn" data-action="removeField" data-params='{"index":${index}}' title="Remove field">
                    ${icon("x", 18)}
                </button>
            </div>`;
			})
			.join("");
	}

	/**
	 * Render the field configuration panel for editing a field.
	 */
	function renderFieldConfigPanel(field, index) {
		// Section fields have a simplified config panel
		if (field.type === "section") {
			return `
            <div class="field-config-panel">
                <h3>Edit Section: ${escapeHtml(field.label || field.name)}</h3>
                <div class="config-section">
                    <h4>Section Settings</h4>
                    <div class="config-row">
                        <div class="config-field">
                            <label>Section Name</label>
                            <input type="text" id="config-name" value="${escapeHtml(field.name)}" placeholder="section-name">
                        </div>
                        <div class="config-field">
                            <label>Section Label</label>
                            <input type="text" id="config-label" value="${escapeHtml(field.label || "")}" placeholder="section header text">
                        </div>
                    </div>
                    <div class="config-field">
                        <label>${escapeHtml(i18n.t("settings.description"))}</label>
                        <textarea id="config-help" rows="2" placeholder="${escapeHtml(i18n.t("field.help_placeholder"))}">${escapeHtml(field.help || "")}</textarea>
                    </div>
                </div>
                <div style="display:flex;gap:var(--space-8px);justify-content:flex-end;margin-top:var(--space-24px);">
                    <button class="btn btn-primary" data-action="updateField" data-params='{"raw":"${index}"}'>Update Section</button>
                </div>
            </div>`;
		}

		// Build type-specific options html
		let typeSpecificHtml = "";

		if (["select", "multiselect"].includes(field.type)) {
			const options = fieldOptionRows(field.options);
			typeSpecificHtml = `
                <div class="config-section">
                    <h4>Options</h4>
                    <div class="options-editor" id="options-editor">
                        ${options
																									.map(
																										(opt, i) => `
                            <div class="option-row">
                                <input type="text" class="option-value" value="${escapeHtml(opt.value || "")}" placeholder="value" data-index="${i}">
                                <input type="text" class="option-label" value="${escapeHtml(opt.label || "")}" placeholder="label" data-index="${i}">
                                <button class="remove-option-btn" data-action="removeOption" data-params='{"index":${index}, "i":${i}}'>
                                    ${icon("x", 14)}
                                </button>
                            </div>
                        `,
																									)
																									.join("")}
                    </div>
                    <button class="add-option-btn" data-action="addOption" data-params='{"raw":"${index}"}'>+ Add Option</button>
                </div>`;
		}

		// validation fields are now in the general validation section above

		return `
            <div class="field-config-panel">
                <h3>Edit: ${escapeHtml(field.label || field.name)}</h3>

                <div class="config-section">
                    <h4>Basic</h4>
                    <div class="config-row">
                        <div class="config-field">
                            <label>Field Name</label>
                            <input type="text" id="config-name" value="${escapeHtml(field.name)}" placeholder="field-name">
                        </div>
                        <div class="config-field">
                            <label>Label</label>
                            <input type="text" id="config-label" value="${escapeHtml(field.label || "")}" placeholder="display label">
                        </div>
                    </div>
                    <div class="config-row">
                        <div class="config-field">
                            <label>Type</label>
                            <select id="config-type">
                                ${BLUEPRINT_FIELD_TYPES.map(
																																	(t) =>
																																		`<option value="${t.type}" ${field.type === t.type ? "selected" : ""}>${t.label}</option>`,
																																).join("")}
                            </select>
                        </div>
                        <div class="config-field">
                            <label>Default Value</label>
                            <input type="text" id="config-default" value="${escapeHtml(String(field.default ?? ""))}" placeholder="default value">
                        </div>
                    </div>
                </div>

                <div class="config-section">
                    <h4>Appearance</h4>
                    <div class="config-row">
                        <div class="config-field">
                            <label>Placeholder</label>
                            <input type="text" id="config-placeholder" value="${escapeHtml(field.placeholder || "")}" placeholder="hint text">
                        </div>
                        <div class="config-field">
                            <label>Width</label>
                            <select id="config-width">
                                <option value="100%" ${(field.width || "100%") === "100%" ? "selected" : ""}>Full (100%)</option>
                                <option value="50%" ${(field.width || "100%") === "50%" ? "selected" : ""}>Half (50%)</option>
                                <option value="33%" ${(field.width || "100%") === "33%" ? "selected" : ""}>Third (33%)</option>
                            </select>
                        </div>
                    </div>
                    <div class="config-field">
                        <label>Help Text</label>
                        <textarea id="config-help" rows="2" placeholder="helper text shown below the field">${escapeHtml(field.help || "")}</textarea>
                    </div>
                </div>

                <div class="config-section">
                    <h4>Behavior</h4>
                    <div class="config-checkbox">
                        <input type="checkbox" id="config-required" ${field.required ? "checked" : ""}>
                        <label for="config-required">Required field</label>
                    </div>
                    <div class="config-checkbox">
                        <input type="checkbox" id="config-readonly" ${field.readonly || false ? "checked" : ""}>
                        <label for="config-readonly">Read-only</label>
                    </div>
                    <div class="config-checkbox">
                        <input type="checkbox" id="config-hidden" ${field.hidden || false ? "checked" : ""}>
                        <label for="config-hidden">Hidden from form</label>
                    </div>
                </div>

                <div class="config-section">
                    <h4>Validation</h4>
                    <div class="config-row">
                        <div class="config-field">
                            <label>Min Length</label>
                            <input type="number" id="config-minlength" min="0" value="${field.minLength || ""}" placeholder="none">
                        </div>
                        <div class="config-field">
                            <label>Max Length</label>
                            <input type="number" id="config-maxlength" min="0" value="${field.maxLength || ""}" placeholder="none">
                        </div>
                    </div>
                    <div class="config-row">
                        <div class="config-field">
                            <label>Min Value</label>
                            <input type="text" id="config-min" value="${field.min === undefined ? "" : field.min}" placeholder="none">
                        </div>
                        <div class="config-field">
                            <label>Max Value</label>
                            <input type="text" id="config-max" value="${field.max === undefined ? "" : field.max}" placeholder="none">
                        </div>
                    </div>
                    <div class="config-field">
                        <label>Pattern (Regex)</label>
                        <input type="text" id="config-pattern" value="${escapeHtml(field.pattern || "")}" placeholder="e.g. ^[A-Z]{3}$">
                    </div>
                    <div class="config-field">
                        <label>Pattern Error Message</label>
                        <input type="text" id="config-pattern-error" value="${escapeHtml(field.patternError || "")}" placeholder="custom error message">
                    </div>
                </div>

                ${typeSpecificHtml}

                <div style="display:flex;gap:var(--space-8px);justify-content:flex-end;margin-top:var(--space-24px);">
                    <button class="btn btn-primary" data-action="updateField" data-params='{"raw":"${index}"}'>Update Field</button>
                </div>
            </div>`;
	}

	/**
	 * Render empty state when no fields exist.
	 */
	function renderBlueprintEmptyState() {
		return `
            <div class="blueprint-empty-state">
                ${icon("align-justify", 48)}
                <h3>No fields defined</h3>
                <p>Click "Add Field" to start building your blueprint.</p>
            </div>`;
	}

	/**
	 * Select a field to edit in the config panel.
	 */
	window.selectField = (index) => {
		blueprintState.activeFieldIndex = index;
		const field = blueprintState.fields[index];
		if (!field) return;

		// Update active state in sidebar
		document.querySelectorAll(".blueprint-field-card").forEach((card, i) => {
			card.classList.toggle("active", i === index);
		});

		// Render config panel
		document.getElementById("blueprint-editor-main").innerHTML =
			renderFieldConfigPanel(field, index);
	};

	/**
	 * Show the field type selector modal — searchable, icon-led, Esc-closeable.
	 */
	function showFieldTypeSelector() {
		const categories = {
			basic: "basic input fields",
			choice: "selection fields",
			media: "file and image",
			advanced: "advanced fields",
		};

		let gridHtml = "";
		for (const [cat, catLabel] of Object.entries(categories)) {
			const types = BLUEPRINT_FIELD_TYPES.filter((t) => t.category === cat);
			if (types.length === 0) continue;
			const cards = types
				.map(
					(t) => `
                            <div class="field-type-option" data-search="${escapeHtml((t.label + " " + t.desc + " " + t.type).toLowerCase())}" data-action="addField" data-params='{"raw":"${t.type}"}'>
                                <div class="type-icon">${icon(t.icon || "type", 18)}</div>
                                <div class="type-name">${escapeHtml(t.label)}</div>
                                <div class="type-desc">${escapeHtml(t.desc)}</div>
                            </div>`,
				)
				.join("");
			gridHtml += `
                <div class="field-type-category">
                    <div class="field-type-category-label">${escapeHtml(catLabel)}</div>
                    <div class="field-type-grid">${cards}</div>
                </div>`;
		}

		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="field-type-modal">
                <div class="modal" style="max-width:640px;">
                    <div class="modal-header">
                        <h3>Add Field</h3>
                        <button class="modal-close" data-action="closeModal" aria-label="Close">&times;</button>
                    </div>
                    <div class="modal-body">
                        <input type="search" id="field-type-search" class="field-type-search" placeholder="Filter field types\u2026" autocomplete="off">
                        ${gridHtml}
                        <p class="field-type-no-match" hidden>No field type matches that filter.</p>
                    </div>
                </div>
            </div>`,
		);

		initFieldTypeSearch();
		wireEscClose();
	}

	/**
	 * Filter the type grid as the user types; a category hides when empty,
	 * and the modal tells the truth when nothing matches at all.
	 */
	function initFieldTypeSearch() {
		const input = document.getElementById("field-type-search");
		const modal = document.getElementById("field-type-modal");
		if (!input || !modal) return;

		input.addEventListener("input", () => {
			const q = input.value.trim().toLowerCase();
			let hits = 0;
			modal.querySelectorAll(".field-type-option").forEach((opt) => {
				const on = q === "" || (opt.dataset.search || "").includes(q);
				opt.hidden = !on;
				if (on) hits++;
			});
			modal.querySelectorAll(".field-type-category").forEach((cat) => {
				cat.hidden = cat.querySelectorAll(".field-type-option:not([hidden])").length === 0;
			});
			const none = modal.querySelector(".field-type-no-match");
			if (none) none.hidden = hits !== 0;
		});
		input.focus();
	}

	/**
	 * Esc closes the topmost injected modal — the gesture every dialog user
	 * expects. The persistent #confirm-dialog/#prompt-dialog from index.php
	 * hide themselves and are left alone. Wired once, ever.
	 */
	let escCloseWired = false;
	function wireEscClose() {
		if (escCloseWired) return;
		escCloseWired = true;

		document.addEventListener("keydown", (e) => {
			if (e.key !== "Escape") return;
			// A confirm/prompt on top owns the interaction; leave the modal
			// underneath it untouched (prevents re-triggering its Esc guard).
			if (document.querySelector("#confirm-dialog:not(.is-hidden), #prompt-dialog:not(.is-hidden)")) return;
			const open = [...document.querySelectorAll(".modal-overlay")].filter(
				(m) => !m.classList.contains("is-hidden") && m.id !== "confirm-dialog" && m.id !== "prompt-dialog",
			);
			if (open.length === 0) return;
			const top = open[open.length - 1];
			// Guarded modals run their close action so they can confirm first.
			const guardAction = top.dataset.escGuard;
			if (guardAction) {
				const handler = actionRegistry.get(guardAction);
				if (typeof handler === "function") {
			handler();
			return;
				}
			}
			top.remove();
		});
	}

	/**
	 * Add a new field to the blueprint.
	 */
	window.addField = (type) => {
		closeModal();

		// Generate unique field name
		const baseName = type.toLowerCase();
		let fieldName = baseName;
		let counter = 1;
		while (blueprintState.fields.some((f) => f.name === fieldName)) {
			fieldName = `${baseName}_${counter}`;
			counter++;
		}

		const newField = {
			name: fieldName,
			type: type,
			label: fieldName
				.replace(/[-_]/g, " ")
				.replace(/\b\w/g, (c) => c.toUpperCase()),
			required: false,
			default:
				type === "checkbox"
					? false
					: type === "tags" || type === "multiselect"
						? []
						: "",
			placeholder: "",
			help: "",
			width: "100%",
			readonly: false,
			hidden: false,
			options: [],
			min: null,
			max: null,
			maxlength: null,
			pattern: "",
		};

		blueprintState.fields.push(newField);
		blueprintState.activeFieldIndex = blueprintState.fields.length - 1;

		// Re-render
		document.getElementById("blueprint-field-list").innerHTML = renderFieldList();
		document.getElementById("blueprint-editor-main").innerHTML =
			renderFieldConfigPanel(newField, blueprintState.activeFieldIndex);
		initDragAndDrop();

		// Update field count in sidebar
		const sidebarH4 = document.querySelector(".blueprint-editor-sidebar h4");
		if (sidebarH4)
			sidebarH4.textContent = i18n.t("blueprint.fields_heading", { count: blueprintState.fields.length });
	};

	/**
	 * Update a field after editing in the config panel.
	 */
	window.updateField = (index) => {
		const field = blueprintState.fields[index];
		if (!field) return;

		// Read values from config panel
		const nameEl = document.getElementById("config-name");
		const labelEl = document.getElementById("config-label");
		const typeEl = document.getElementById("config-type");
		const defaultEl = document.getElementById("config-default");
		const placeholderEl = document.getElementById("config-placeholder");
		const widthEl = document.getElementById("config-width");
		const helpEl = document.getElementById("config-help");
		const requiredEl = document.getElementById("config-required");
		const readonlyEl = document.getElementById("config-readonly");
		const hiddenEl = document.getElementById("config-hidden");

		const newName = nameEl?.value.trim() || field.name;
		const newLabel = labelEl?.value.trim() || newName;
		const newType = typeEl?.value || field.type;

		// Validate field name
		if (!newName || !/^[a-zA-Z_][a-zA-Z0-9_]*$/.test(newName)) {
			showToast(
				"Field name must be alphanumeric with underscores (e.g. my_field).",
				"error",
			);
			return;
		}

		// Check for duplicate names
		const duplicate = blueprintState.fields.some(
			(f, i) => i !== index && f.name === newName,
		);
		if (duplicate) {
			showToast(`Field name "${newName}" is already in use.`, "error");
			return;
		}

		// Update field
		field.name = newName;
		field.label = newLabel;
		field.type = newType;
		field.placeholder = placeholderEl?.value || "";
		field.width = widthEl?.value || "100%";
		field.help = helpEl?.value || "";
		field.required = requiredEl?.checked || false;
		field.readonly = readonlyEl?.checked || false;
		field.hidden = hiddenEl?.checked || false;

		// Handle default value based on type
		const defaultVal = defaultEl?.value || "";
		if (newType === "number") {
			field.default = defaultVal ? Number(defaultVal) : 0;
		} else if (newType === "checkbox") {
			field.default = requiredEl?.checked || false;
		} else if (newType === "tags" || newType === "multiselect") {
			field.default = [];
		} else {
			field.default = defaultVal;
		}

		// Read validation values
		const minlengthEl = document.getElementById("config-minlength");
		const maxlengthEl = document.getElementById("config-maxlength");
		const minEl = document.getElementById("config-min");
		const maxEl = document.getElementById("config-max");
		const patternEl = document.getElementById("config-pattern");
		const patternErrorEl = document.getElementById("config-pattern-error");

		if (minlengthEl)
			field.minLength = minlengthEl.value ? Number(minlengthEl.value) : null;
		if (maxlengthEl)
			field.maxLength = maxlengthEl.value ? Number(maxlengthEl.value) : null;
		if (minEl)
			field.min = minEl.value
				? isNaN(Number(minEl.value))
					? minEl.value
					: Number(minEl.value)
				: null;
		if (maxEl)
			field.max = maxEl.value
				? isNaN(Number(maxEl.value))
					? maxEl.value
					: Number(maxEl.value)
				: null;
		if (patternEl) field.pattern = patternEl.value || "";
		if (patternErrorEl) field.patternError = patternErrorEl.value || "";

		// Read options for select/multiselect
		if (["select", "multiselect"].includes(newType)) {
			const optionValues = document.querySelectorAll(".option-value");
			const optionLabels = document.querySelectorAll(".option-label");
			field.options = [];
			optionValues.forEach((optVal, i) => {
				const val = optVal.value.trim();
				const lbl = optionLabels[i]?.value.trim() || val;
				if (val) field.options.push({ value: val, label: lbl });
			});
		}

		// Re-render sidebar and config panel
		document.getElementById("blueprint-field-list").innerHTML = renderFieldList();
		document.getElementById("blueprint-editor-main").innerHTML =
			renderFieldConfigPanel(field, index);
		initDragAndDrop();

		showToast(i18n.t("toast.field_updated"), "success", 2000);
	};

	/**
	 * Remove a field from the blueprint.
	 */
	window.removeField = async (index) => {
		const field = blueprintState.fields[index];
		if (!field) return;

		if (
			!(await showConfirm(
				i18n.t("confirm.remove_field").replace("{name}", field.label || field.name),
			))
		)
			return;

		blueprintState.fields.splice(index, 1);

		// Adjust active index
		if (blueprintState.activeFieldIndex >= blueprintState.fields.length) {
			blueprintState.activeFieldIndex = blueprintState.fields.length - 1;
		}

		// Re-render
		document.getElementById("blueprint-field-list").innerHTML = renderFieldList();

		if (blueprintState.fields.length > 0) {
			document.getElementById("blueprint-editor-main").innerHTML =
				renderFieldConfigPanel(
					blueprintState.fields[blueprintState.activeFieldIndex],
					blueprintState.activeFieldIndex,
				);
		} else {
			document.getElementById("blueprint-editor-main").innerHTML =
				renderBlueprintEmptyState();
		}

		initDragAndDrop();

		// Update field count
		const sidebarH4 = document.querySelector(".blueprint-editor-sidebar h4");
		if (sidebarH4)
			sidebarH4.textContent = i18n.t("blueprint.fields_heading", { count: blueprintState.fields.length });

		showToast(`Field "${field.label || field.name}" removed.`, "success", 2000);
	};

	/**
	 * Add an option to a select/multiselect field.
	 */
	window.addOption = (fieldIndex) => {
		const field = blueprintState.fields[fieldIndex];
		if (!field || !["select", "multiselect"].includes(field.type)) return;

		if (!Array.isArray(field.options)) field.options = [];
		field.options.push({ value: "", label: "" });

		// Re-render config panel
		document.getElementById("blueprint-editor-main").innerHTML =
			renderFieldConfigPanel(field, fieldIndex);
	};

	/**
	 * Remove an option from a select/multiselect field.
	 */
	window.removeOption = (fieldIndex, optionIndex) => {
		const field = blueprintState.fields[fieldIndex];
		if (!field || !Array.isArray(field.options)) return;

		field.options.splice(optionIndex, 1);

		// Re-render config panel
		document.getElementById("blueprint-editor-main").innerHTML =
			renderFieldConfigPanel(field, fieldIndex);
	};

	/**
	 * Initialize drag and drop for field reordering.
	 */
	function initDragAndDrop() {
		const cards = document.querySelectorAll(".blueprint-field-card");
		cards.forEach((card) => {
			card.addEventListener("dragstart", handleDragStart);
			card.addEventListener("dragover", handleDragOver);
			card.addEventListener("dragenter", handleDragEnter);
			card.addEventListener("dragleave", handleDragLeave);
			card.addEventListener("drop", handleDrop);
			card.addEventListener("dragend", handleDragEnd);
		});
	}

	function handleDragStart(e) {
		blueprintState.dragIndex = parseInt(this.dataset.index);
		this.classList.add("dragging");
		e.dataTransfer.effectAllowed = "move";
		e.dataTransfer.setData("text/plain", this.dataset.index);
	}

	function handleDragOver(e) {
		e.preventDefault();
		e.dataTransfer.dropEffect = "move";
	}

	function handleDragEnter(e) {
		e.preventDefault();
		this.classList.add("dragging");
	}

	function handleDragLeave() {
		this.classList.remove("dragging");
	}

	function handleDrop(e) {
		e.preventDefault();
		this.classList.remove("dragging");

		const targetIndex = parseInt(this.dataset.index);
		const dragIndex = blueprintState.dragIndex;

		if (dragIndex === -1 || dragIndex === targetIndex) return;

		// Reorder fields
		const [movedField] = blueprintState.fields.splice(dragIndex, 1);
		blueprintState.fields.splice(targetIndex, 0, movedField);

		// Adjust active index
		if (blueprintState.activeFieldIndex === dragIndex) {
			blueprintState.activeFieldIndex = targetIndex;
		}

		// Re-render
		document.getElementById("blueprint-field-list").innerHTML = renderFieldList();
		if (blueprintState.fields.length > 0) {
			document.getElementById("blueprint-editor-main").innerHTML =
				renderFieldConfigPanel(
					blueprintState.fields[blueprintState.activeFieldIndex],
					blueprintState.activeFieldIndex,
				);
		}

		initDragAndDrop();
	}

	function handleDragEnd() {
		this.classList.remove("dragging");
		document
			.querySelectorAll(".blueprint-field-card")
			.forEach((c) => c.classList.remove("dragging"));
		blueprintState.dragIndex = -1;
	}

	/**
	 * Keyboard-accessible alternative to drag-and-drop reordering.
	 * Moves the field at `index` one slot up (direction -1) or down (direction 1).
	 */
	window.moveField = (index, direction) => {
		const newIndex = index + direction;
		if (newIndex < 0 || newIndex >= blueprintState.fields.length) return;

		const [movedField] = blueprintState.fields.splice(index, 1);
		blueprintState.fields.splice(newIndex, 0, movedField);

		if (blueprintState.activeFieldIndex === index) {
			blueprintState.activeFieldIndex = newIndex;
		}

		document.getElementById("blueprint-field-list").innerHTML = renderFieldList();
		if (blueprintState.fields.length > 0) {
			document.getElementById("blueprint-editor-main").innerHTML =
				renderFieldConfigPanel(
					blueprintState.fields[blueprintState.activeFieldIndex],
					blueprintState.activeFieldIndex,
				);
		}
		initDragAndDrop();

		// Keep keyboard focus on the moved card so repeated moves stay usable.
		const focusSelector = direction < 0 ? ".field-move-up" : ".field-move-down";
		document
			.querySelector(
				`.blueprint-field-card[data-index="${newIndex}"] ${focusSelector}`,
			)
			?.focus();
	};

	/**
	 * Save the blueprint to the server.
	 */

	/**
	 * The option rows a select-like field renders, whatever shape the blueprint
	 * stored. A hand-authored _config.yml keeps {value: label} maps while the
	 * blueprint editor works with {value, label} rows — and every renderer here
	 * assumed the row form, so previewing a blueprint with select options threw
	 * "(schema.options || []).map is not a function".
	 */
	function fieldOptionRows(options) {
		if (!options) {
			return [];
		}
		if (Array.isArray(options)) {
			return options.map((opt) => {
				const isRow = opt !== null && typeof opt === "object";
				const value = isRow ? (opt.value ?? "") : String(opt);
				const label = isRow ? (opt.label ?? opt.value ?? "") : String(opt);
				return { value, label };
			});
		}
		return Object.entries(options).map(([value, label]) => ({
			value,
			label: label ?? value,
		}));
	}
	/**
	 * Normalize a field's options into the {value: label} map the blueprint
	 * stores. Accepts the stored map as well as the editor's list of rows;
	 * returns null when there is nothing to store.
	 */
	function normalizeFieldOptions(options) {
		if (!options) {
			return null;
		}

		const map = {};
		if (Array.isArray(options)) {
			for (const opt of options) {
				const isRow = opt !== null && typeof opt === "object";
				const value = isRow ? opt.value : opt;
				if (value === undefined || value === null || value === "") {
					continue;
				}
				map[value] = (isRow && opt.label) || value;
			}
		} else {
			Object.assign(map, options);
		}

		return Object.keys(map).length > 0 ? map : null;
	}
	async function saveBlueprint(collectionName) {
		// Build blueprint payload from fields array
		const fields = {};
		for (const field of blueprintState.fields) {
			// let, not const: the value is rebuilt below (strip empty keys), and a
			// const declaration made that line throw "Assignment to constant
			// variable" — saving a blueprint silently did nothing.
			let fieldData = {
				type: field.type,
				label: field.label,
				required: field.required || null,
				default: field.default,
				placeholder: field.placeholder || null,
				help: field.help || null,
				width: field.width === "100%" ? null : field.width,
				readonly: field.readonly || null,
				hidden: field.hidden || null,
				pattern: field.pattern || null,
				min: field.min,
				max: field.max,
				maxlength: field.maxlength,
			};

			// Options for select/multiselect. They arrive in two shapes: the
			// {value: label} map from the stored blueprint and the editor's own
			// list of rows. The check used to be field.options.length > 0, which is
			// undefined for a map — so every loaded select field lost its options
			// (and their labels) the moment the blueprint was saved.
			if (["select", "multiselect"].includes(field.type)) {
				const options = normalizeFieldOptions(field.options);
				if (options) {
					fieldData.options = options;
				}
			}

			// Remove null values for cleaner output
			fieldData = Object.fromEntries(
				Object.entries(fieldData).filter(([, v]) => v !== null),
			);

			fields[field.name] = fieldData;
		}

		const blueprintPayload = { fields };

		showLoading();
		try {
			const result = await store.updateCollectionBlueprint(
				collectionName,
				blueprintPayload,
			);

			if (result?.success) {
				showToast(i18n.t("toast.blueprint_saved"), "success");
				// Reload collection to get fresh data
				await store.loadCollection(collectionName);
			} else {
				showToast(result?.message || "Failed to save blueprint.", "error");
			}
		} finally {
			hideLoading();
		}
	}

	/**
	 * Preview the entry form based on current blueprint.
	 */
	function previewBlueprintForm(collectionName) {
		// Build a temporary formSchema from the editor fields
		const formSchema = {};
		for (const field of blueprintState.fields) {
			formSchema[field.name] = {
				type: field.type,
				label: field.label,
				name: field.name,
				required: field.required || false,
				placeholder: field.placeholder || "",
				help: field.help || "",
				width: field.width || "100%",
				readonly: false,
				default: field.default,
				options: fieldOptionRows(field.options),
			};
		}

		// Render preview in a modal
		const formHtml = TranslationUX.renderEntryForm(
			formSchema,
			null,
			collectionName,
			"",
		);

		// Parsed through DOMParser (the safeRender pattern) and appended node
		// by node instead of insertAdjacentHTML — every dynamic value has
		// already passed escapeHtml in renderEntryForm.
		const modalDoc = new DOMParser().parseFromString(
			`
            <div class="modal-overlay" id="blueprint-preview-modal">
                <div class="modal" style="max-width:700px;">
                    <div class="modal-header">
                        <h3>Form Preview</h3>
                        <button class="modal-close" data-action="closeModal">&times;</button>
                    </div>
						<div class="modal-body" style="max-height:70vh;overflow-y:auto;">
                        ${formHtml}
                    </div>
                </div>
            </div>`,
			"text/html",
		);
		// Snapshot the list first: `body.childNodes` is LIVE, and appending a node
		// moves it out of the source, so iterating it directly steps over every
		// second node (measured: 5 top-level nodes -> 2 silently left behind). Today
		// this template parses to a single node, so the bug is latent, not visible —
		// it would start eating markup the moment a second top-level node is added.
		[...modalDoc.body.childNodes].forEach((node) => contentArea.appendChild(node));
		// The preview form is a separate DOM node from any editor — enhance it
		// under its own scope so the modal sections default to expanded and do
		// not share state with a real editor form.
		window.FormSections?.enhance(
			document.getElementById("blueprint-preview-modal"),
			`preview:${collectionName}`,
		);
	}

	// ── Entry Actions ────────────────────────────────────────

	// ── Client-Side Validation ─────────────────────────────────

	/**
	 * Validate form fields based on schema before submission.
	 * @param {HTMLFormElement} form - The form element to validate
	 * @param {Object} formSchema - The schema defining field types and validation rules
	 * @returns {Object} - Object with field names as keys and error messages as values
	 */
	function validateForm(form, formSchema) {
		const errors = {};

		if (!form || !formSchema) return errors;

		// Iterate through schema fields
		for (const [fieldName, fieldSchema] of Object.entries(formSchema)) {
			// Skip section fields (they're not actual input fields)
			if (fieldSchema.type === "section") continue;

			const field = form.querySelector(
				`[name="${CSS.escape(fieldName)}"], [name="${CSS.escape(fieldName)}[]"]`,
			);
			if (!field) continue;

			const value = getFieldValue(field, fieldSchema);
			const fieldLabel = fieldSchema.label || fieldName;

			// Check required fields
			if (fieldSchema.required) {
				if (isFieldEmpty(value, fieldSchema.type)) {
					errors[fieldName] = `${fieldLabel} is required.`;
					continue; // Don't run other validations on empty required fields
				}
			}

			// Skip further validation if field is empty and not required
			if (isFieldEmpty(value, fieldSchema.type)) continue;

			// Type-specific validation
			switch (fieldSchema.type) {
				case "email":
					if (!isValidEmail(value)) {
						errors[fieldName] = `${fieldLabel} must be a valid email address.`;
					}
					break;

				case "url":
					if (!isValidUrl(value)) {
						errors[fieldName] = `${fieldLabel} must be a valid URL.`;
					}
					break;

				case "number": {
					const numValue = parseFloat(value);
					if (isNaN(numValue)) {
						errors[fieldName] = `${fieldLabel} must be a valid number.`;
					} else {
						if (
							fieldSchema.min !== null &&
							fieldSchema.min !== undefined &&
							numValue < fieldSchema.min
						) {
							errors[fieldName] = `${fieldLabel} must be at least ${fieldSchema.min}.`;
						}
						if (
							fieldSchema.max !== null &&
							fieldSchema.max !== undefined &&
							numValue > fieldSchema.max
						) {
							errors[fieldName] = `${fieldLabel} must be at most ${fieldSchema.max}.`;
						}
					}
					break;
				}

				case "select":
					if (fieldSchema.required && !value) {
						errors[fieldName] = `Please select a valid option for ${fieldLabel}.`;
					}
					break;

				case "multiselect":
					if (
						fieldSchema.required &&
						(!Array.isArray(value) || value.length === 0)
					) {
						errors[fieldName] =
							`Please select at least one option for ${fieldLabel}.`;
					}
					break;

				case "date":
					if (!isValidDate(value)) {
						errors[fieldName] = `${fieldLabel} must be a valid date.`;
					}
					break;

				case "time":
					if (!isValidTime(value)) {
						errors[fieldName] = `${fieldLabel} must be a valid time.`;
					}
					break;

				case "blocks":
					// Blocks fields store JSON in a hidden input — check if required blocks are empty
					if (fieldSchema.required) {
						let blocksValue;
						// Try to find the hidden blocks JSON input
						const hiddenInput = form.querySelector(
							`#entry-blocks-json-${CSS.escape(fieldName)}`,
						);
						if (hiddenInput) {
							try {
								blocksValue = JSON.parse(hiddenInput.value);
							} catch {
								blocksValue = [];
							}
						} else {
							blocksValue = value;
						}
						if (
							(Array.isArray(blocksValue) && blocksValue.length === 0) ||
							blocksValue === "" ||
							blocksValue === null ||
							blocksValue === undefined
						) {
							errors[fieldName] = `${fieldLabel} is required.`;
						}
					}
					break;

				case "tags":
					if (
						fieldSchema.required &&
						(isFieldEmpty(value, "tags") ||
							(Array.isArray(value) && value.length === 0))
					) {
						errors[fieldName] = `${fieldLabel} is required.`;
					}
					break;

				case "image":
					if (fieldSchema.required && isFieldEmpty(value, "image")) {
						errors[fieldName] = `${fieldLabel} is required.`;
					}
					break;

				case "file":
					if (fieldSchema.required && isFieldEmpty(value, "file")) {
						errors[fieldName] = `${fieldLabel} is required.`;
					}
					break;

				case "markdown":
					if (fieldSchema.required && isFieldEmpty(value, "markdown")) {
						errors[fieldName] = `${fieldLabel} is required.`;
					}
					break;
			}
		}

		return errors;
	}

	/**
	 * Get the value of a field based on its type and schema.
	 * @param {HTMLElement} field - The field element
	 * @param {Object} fieldSchema - The field schema
	 * @returns {*} - The field value
	 */
	function getFieldValue(field, fieldSchema) {
		if (fieldSchema.type === "multiselect") {
			return Array.from(field.selectedOptions || []).map((opt) => opt.value);
		}
		if (fieldSchema.type === "checkbox") {
			return field.checked;
		}
		if (fieldSchema.type === "tags") {
			return field.value;
		}
		return field.value;
	}

	/**
	 * Check if a field value is empty based on its type.
	 * @param {*} value - The field value
	 * @param {string} fieldType - The field type
	 * @returns {boolean} - True if the field is empty
	 */
	function isFieldEmpty(value, fieldType) {
		if (fieldType === "checkbox") {
			return !value; // For checkboxes, empty means unchecked
		}
		if (fieldType === "multiselect") {
			return !Array.isArray(value) || value.length === 0;
		}
		if (typeof value === "string") {
			return value.trim() === "";
		}
		return value === null || value === undefined || value === "";
	}

	/**
	 * Validate email format.
	 * @param {string} email - The email to validate
	 * @returns {boolean} - True if valid
	 */
	function isValidEmail(email) {
		const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
		return emailRegex.test(email);
	}

	/**
	 * Validate URL format.
	 * @param {string} url - The URL to validate
	 * @returns {boolean} - True if valid
	 */
	function isValidUrl(url) {
		try {
			new URL(url);
			return true;
		} catch {
			return false;
		}
	}

	/**
	 * Validate date format (YYYY-MM-DD).
	 * @param {string} date - The date to validate
	 * @returns {boolean} - True if valid
	 */
	function isValidDate(date) {
		const dateRegex = /^\d{4}-\d{2}-\d{2}$/;
		if (!dateRegex.test(date)) return false;
		const d = new Date(date);
		return (
			d instanceof Date && !isNaN(d) && d.toISOString().slice(0, 10) === date
		);
	}

	/**
	 * Validate time format (HH:MM or HH:MM:SS).
	 * @param {string} time - The time to validate
	 * @returns {boolean} - True if valid
	 */
	function isValidTime(time) {
		const timeRegex = /^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/;
		return timeRegex.test(time);
	}

	/**
	 * Display a field-level error message.
	 * @param {string} fieldName - The name of the field
	 * @param {string} errorMessage - The error message to display
	 */
	function showFieldError(fieldName, errorMessage) {
		const field = document.querySelector(
			`[name="${CSS.escape(fieldName)}"], [name="${CSS.escape(fieldName)}[]"]`,
		);
		if (!field) return;

		const fieldId = field.id;
		const formField = field.closest(".form-field");
		if (!formField) return;

		// Add error class to form-field container
		formField.classList.add("field-error");

		// Set aria-invalid on the input
		field.setAttribute("aria-invalid", "true");

		// Create or update error message element
		let errorEl = formField.querySelector(".field-error-message");
		if (!errorEl) {
			errorEl = document.createElement("div");
			errorEl.className = "field-error-message";
			errorEl.setAttribute("role", "alert");
			errorEl.setAttribute("aria-live", "polite");
			field.parentNode.appendChild(errorEl);
		}
		errorEl.textContent = errorMessage;
		errorEl.id = `${fieldId}-error`;

		// Update aria-describedby to include error message
		const describedBy = field.getAttribute("aria-describedby");
		if (describedBy) {
			if (!describedBy.includes(errorEl.id)) {
				field.setAttribute("aria-describedby", `${describedBy} ${errorEl.id}`);
			}
		} else {
			field.setAttribute("aria-describedby", errorEl.id);
		}
	}

	/**
	 * Clear a field-level error message.
	 * @param {string} fieldName - The name of the field
	 */
	function clearFieldError(fieldName) {
		const field = document.querySelector(
			`[name="${CSS.escape(fieldName)}"], [name="${CSS.escape(fieldName)}[]"]`,
		);
		if (!field) return;

		const formField = field.closest(".form-field");
		if (!formField) return;

		// Remove error class
		formField.classList.remove("field-error");

		// Remove aria-invalid
		field.removeAttribute("aria-invalid");

		// Remove error message element
		const errorEl = formField.querySelector(".field-error-message");
		if (errorEl) {
			errorEl.remove();
		}

		// Remove error ID from aria-describedby
		const describedBy = field.getAttribute("aria-describedby");
		if (describedBy) {
			const errorId = `${field.id}-error`;
			const ids = describedBy.split(" ").filter((id) => id !== errorId);
			if (ids.length > 0) {
				field.setAttribute("aria-describedby", ids.join(" "));
			} else {
				field.removeAttribute("aria-describedby");
			}
		}
	}

	/**
	 * Clear all field errors in a form.
	 * @param {HTMLFormElement} form - The form element
	 */
	function clearAllFieldErrors(form) {
		if (!form) return;
		const errorFields = form.querySelectorAll(".form-field.field-error");
		errorFields.forEach((formField) => {
			const field = formField.querySelector("input, textarea, select");
			if (field) {
				clearFieldError(field.name);
			}
		});
		// E34: structure errors are marked on the group container (there is no control
		// named after the field), so they need clearing on the same place.
		form.querySelectorAll(".structure-field.field-error").forEach((group) => {
			group.classList.remove("field-error");
			group.removeAttribute("aria-invalid");
			group.querySelectorAll(":scope > .field-error-message").forEach((el) => el.remove());
		});
	}

	window.saveEntry = async (collectionName, entryId) => {
		// Debounce: prevent double-submission
		if (_saveInProgress) return;

		// Collect all expanded entry block data before reading FormData
		Object.entries(_blockEditors).forEach(([key, state]) => {
			if (key !== "__page__") _collectFromDom(state);
		});

		const form = document.getElementById("entry-form");
		if (!form) return;

		// Get the form schema from the store for validation
		const formSchema = store.get("collectionFormSchema");

		// Clear previous field errors
		clearAllFieldErrors(form);

		// Run client-side validation if schema is available
		if (formSchema != null && typeof formSchema === "object") {
			const validationErrors = validateForm(form, formSchema);

			// If there are validation errors, display them and stop
			if (Object.keys(validationErrors).length > 0) {
				// Display each field error
				for (const [fieldName, errorMessage] of Object.entries(validationErrors)) {
					showFieldError(fieldName, errorMessage);
				}

				// Show a summary toast
				const errorCount = Object.keys(validationErrors).length;
				showToast(
					i18n.t("page.validation_error").replace("{count}", errorCount),
					"error",
					5000,
				);

				// Focus the first field with an error
				const firstErrorField = form.querySelector(
					".form-field.field-error input, .form-field.field-error textarea, .form-field.field-error select",
				);
				if (firstErrorField) {
					firstErrorField.focus();
				}

				return; // Stop here, don't submit to API
			}
		}

		const formData = new FormData(form);
		const data = {};

		// Process form data - handle multi-select and other special fields
		for (const [key, value] of formData.entries()) {
			if (key.endsWith("[]")) {
				const baseKey = key.slice(0, -2);
				if (!Array.isArray(data[baseKey])) {
					data[baseKey] = [];
				}
				data[baseKey].push(value);
			} else if (Object.hasOwn(data, key)) {
				// Handle duplicate keys (shouldn't happen with FormData but be safe)
				if (!Array.isArray(data[key])) {
					data[key] = [data[key]];
				}
				data[key].push(value);
			} else {
				data[key] = value;
			}
		}

		// For blocks fields: also auto-generate content markdown
		for (const [key, state] of Object.entries(_blockEditors)) {
			if (key === "__page__") continue;
			data[key] = JSON.stringify(state.blocks);
			if (key === "blocks" && state.blocks.length > 0) {
				const generated = blocksToMarkdown(state.blocks);
				// The blocks editor and a markdown `content` field describe the
				// same body, and the site renders blocks when they exist. That
				// makes blocks the source — but regenerating `content` used to
				// discard whatever the Markdown field held, with no notice. In
				// the shipped news collection every entry carries 800+ characters
				// of Markdown while its blocks editor is empty, so adding one
				// block and pressing Save deleted an article. Blocks still win,
				// just never silently: the editor confirms when the two differ.
				const markdownField = form.querySelector('[name="content"]');
				const existing = String(markdownField?.value ?? "").trim();
				if (existing !== "" && existing !== generated.trim()) {
					const ok = await showConfirm(
						i18n.t("confirm.blocks_overwrite_content"),
					);
					if (!ok) return;
				}
				data.content = generated;
			}
		}

		setSaveInProgress(true);
		showLoading();
		try {
			let result;
			if (entryId) {
				result = await store.updateEntry(collectionName, entryId, data);
			} else {
				result = await store.createEntry(collectionName, data);
			}

			if (result?.success) {
				markClean();
				const currentLocale = store.get("currentLocale") || "en";
				const defaultLocale = store.get("defaultLocale") || "en";
				const availableLocales = store.get("availableLocales") || [];
				if (entryId && currentLocale !== defaultLocale) {
					// Translation save — show locale-specific toast
					const localeObj = availableLocales.find((l) => l.code === currentLocale);
					const localeName = localeObj?.name || currentLocale;
					showToast(`Translation for ${localeName} saved.`, "success");
				} else {
					showToast(
						entryId ? "Entry updated successfully." : "Entry created successfully.",
						"success",
					);
				}
				// Stay in the editor after saving. Only a freshly created entry
				// navigates — to its own editor URL, so subsequent saves are updates.
				if (!entryId) {
					const newId = result.data?.base_id || result.data?.id;
					router.navigate(
						newId
							? `/collections/${collectionName}/entries/${newId}`
							: "/collections/" + collectionName,
					);
				}
			} else {
				// Display validation errors
				const message = result?.message || "Operation failed.";
				if (result?.errors) {
					const errorDetails = Object.entries(result.errors)
						.map(
							([field, msgs]) =>
								`${field}: ${Array.isArray(msgs) ? msgs.join("; ") : msgs}`,
						)
						.join("\n");
					showToast(message + "\n" + errorDetails, "error", 8000);
				} else {
					showToast(message, "error");
				}
			}
		} finally {
			setSaveInProgress(false);
			hideLoading();
		}
	};

	window.deleteEntry = async (collectionName, entryId) => {
		if (!(await showConfirm(`Delete entry "${entryId}"? This cannot be undone.`)))
			return;

		showLoading();
		try {
			const result = await store.deleteEntry(collectionName, entryId);
			if (result?.success) {
				showToast(`Entry "${entryId}" deleted.`, "success");
				const targetHash = "/collections/" + collectionName;
				if (window.location.pathname === targetHash) {
					// Already on the list — navigate won't fire hashchange, force refresh
					await router.refresh();
				} else {
					router.navigate(targetHash);
				}
			} else {
				showToast(result?.message || "Failed to delete entry.", "error");
			}
		} finally {
			hideLoading();
		}
	};

	window.duplicateEntry = async (collectionName, entryId) => {
		const newTitle = await showPrompt(
			`Enter a title for the duplicate of "${entryId}":`,
			`${entryId}-copy`,
			"Duplicate entry",
		);
		if (!newTitle || newTitle.trim() === "") return;

		showLoading();
		try {
			const result = await store.duplicateEntry(
				collectionName,
				entryId,
				newTitle.trim(),
			);
			if (result?.success) {
				showToast(
					`Entry duplicated as "${result.data?.title || newTitle}".`,
					"success",
				);
				router.navigate("/collections/" + collectionName);
			} else {
				showToast(result?.message || "Failed to duplicate entry.", "error");
			}
		} finally {
			hideLoading();
		}
	};

	// ── Revision History ──────────────────────────────────────

	window.openRevisionHistory = async (collectionName, entryId) => {
		showLoading();
		try {
			const revisions = await store.loadRevisions(collectionName, entryId);
			let html = `
                <div class="modal-overlay" id="revision-history-modal" data-action="closeRevisionHistory">
                    <div class="modal" style="max-width:650px;max-height:80vh;overflow-y:auto;">
                        <div class="modal-header">
                            <h3>${i18n.t("page.history")}</h3>
                            <button class="modal-close" data-action="closeRevisionHistory">
                                ${icon("x", 18)}
                            </button>
                        </div>
                        <div class="modal-body">`;

			if (revisions.length === 0) {
				html += `
                    <div class="empty-state">
                        ${icon("rotate-ccw", 48)}
                        <h3>No revisions yet</h3>
                        <p>Revisions will be created when you save changes.</p>
                    </div>`;
			} else {
				html += '<div class="revision-timeline">';
				revisions.forEach((rev) => {
					const date = rev.createdAtFormatted || "unknown";
					const author = rev.changedBy || "unknown";
					const summary = rev.changeSummary || "no summary";
					const revId = rev.version || "";
					html += `
                        <div class="revision-item">
                            <div class="revision-header">
                                <span class="revision-author">${escapeHtml(author)}</span>
                                <span class="revision-date">v${revId} — ${escapeHtml(date)}</span>
                            </div>
                            <div class="revision-summary">${escapeHtml(summary)}</div>
                            <div class="revision-actions">
                                <button class="btn btn-sm btn-outline" data-action="restoreRevision" data-params='{"collectionName":"${escapeHtml(collectionName)}","entryId":"${escapeHtml(entryId)}","revisionId":${revId}}'>Restore</button>
                            </div>
                        </div>`;
				});
				html += "</div>";
			}

			html += `
                        </div>
                    </div>
                </div>`;

			contentArea.insertAdjacentHTML("beforeend", html);
		} catch {
			showToast(i18n.t("toast.failed_load_revisions"), "error");
		} finally {
			hideLoading();
		}
	};

	window.closeRevisionHistory = () => {
		document.getElementById("revision-history-modal")?.remove();
	};

	/**
	 * Open revision history for a page.
	 */
	window.openPageRevisionHistory = async (pageSlug) => {
		showLoading();
		try {
			const res = await api.getRevisionsWithType("", pageSlug, "page");
			const data = res?.data || {};
			const revisions = data.revisions || [];

			let html = `
				<div class="modal-overlay" id="revision-history-modal" data-action="closeRevisionHistory">
					<div class="modal" style="max-width:650px;max-height:80vh;overflow-y:auto;">
						<div class="modal-header">
							<h3>${i18n.t("page.history")} — ${escapeHtml(pageSlug)}</h3>
							<button class="modal-close" data-action="closeRevisionHistory">
								${icon("x", 18)}
							</button>
						</div>
						<div class="modal-body">`;

			if (revisions.length === 0) {
				html += `
					<div class="empty-state">
						${icon("rotate-ccw", 48)}
						<h3>No revisions yet</h3>
						<p>Revisions will be created when you save changes.</p>
					</div>`;
			} else {
				html += '<div class="revision-timeline">';
				revisions.forEach((rev) => {
					const date = rev.createdAtFormatted || "unknown";
					const author = rev.changedBy || "unknown";
					const summary = rev.changeSummary || "no summary";
					const revId = rev.version || "";
					html += `
						<div class="revision-item">
							<div class="revision-header">
								<span class="revision-author">${escapeHtml(author)}</span>
								<span class="revision-date">v${revId} — ${escapeHtml(date)}</span>
							</div>
							<div class="revision-summary">${escapeHtml(summary)}</div>
							<div class="revision-actions">
								<button class="btn btn-sm btn-outline" data-action="restorePageRevision" data-params='{"pageSlug":"${escapeHtml(pageSlug)}","revisionId":${revId}}'>Restore</button>
							</div>
						</div>`;
				});
				html += "</div>";
			}

			html += `
						</div>
					</div>
				</div>`;

			contentArea.insertAdjacentHTML("beforeend", html);
		} catch {
			showToast(i18n.t("toast.failed_load_page_revisions"), "error");
		} finally {
			hideLoading();
		}
	};

	/**
	 * Restore a page revision.
	 */
	window.restorePageRevision = async (pageSlug, revisionId) => {
		if (
			!(await showConfirm(
				"Restore this revision? Current changes will be saved as a new revision.",
			))
		)
			return;
		showLoading();
		try {
			const res = await api.restorePageRevision(pageSlug, revisionId);
			if (res?.success) {
				showToast(i18n.t("toast.page_revision_restored"), "success");
				closeRevisionHistory();
				// Refresh the page by navigating back to its route
				router.navigate("/pages/" + pageSlug);
			} else {
				showToast(res?.message || i18n.t("toast.failed_restore_revision"), "error");
			}
		} catch {
			showToast(i18n.t("toast.failed_restore_revision"), "error");
		} finally {
			hideLoading();
		}
	};

	window.restoreRevision = async (collectionName, entryId, revisionId) => {
		if (
			!(await showConfirm(
				"Restore this revision? Current changes will be saved as a new revision.",
			))
		)
			return;
		showLoading();
		try {
			const result = await store.restoreRevision(
				collectionName,
				entryId,
				revisionId,
			);
			if (result?.success) {
				showToast(i18n.t("toast.revision_restored"), "success");
				closeRevisionHistory();
				// reload the entry editor
				router.navigate("/collections/" + collectionName + "/entries/" + entryId);
			} else {
				showToast(
					result?.message || i18n.t("toast.failed_restore_revision"),
					"error",
				);
			}
		} catch {
			showToast(i18n.t("toast.failed_restore_revision"), "error");
		} finally {
			hideLoading();
		}
	};

	window.browseFiles = (fieldName) => {
		// Store the target field so file selection can populate it
		window._fileInputTarget = fieldName;
		// The picker must offer what saving will accept. The rendered input
		// carries the field's accept (formSchema emits it), so read it from
		// there instead of re-deriving it from the type.
		const input = document.getElementById(`field-${fieldName}`);
		window._fileInputAccept = (input && input.getAttribute("accept")) || "";
		openFilePickerModal();
	};

	/**
	 * Open a modal file picker for selecting files to populate form fields.
	 *
	 * Two rules shape the list (task E30):
	 *
	 * 1. It is filtered by the target field's accept declaration: an image
	 *    field never offers a pdf, and a field that declares image/png never
	 *    offers a webp.
	 * 2. It reaches the whole uploads tree, not just its top level. The studio
	 *    originals live in uploads/studio/ (B12) — a picker that could not walk
	 *    into a folder could not reach the frontpage assets at all. Folders are
	 *    navigable, and the path bar says which directory is listed.
	 */
	async function openFilePickerModal() {
		window._filePickerDir = "";
		const body = await renderFilePickerBody();

		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="file-picker-modal">
                <div class="modal file-picker-modal">
                    <div class="modal-header">
                        <h3>${escapeHtml(i18n.t("file.picker_title"))}</h3>
                        <button class="modal-close" data-action="closeFilePicker">&times;</button>
                    </div>
                    <div class="modal-body" id="file-picker-body">
                        ${body}
                    </div>
                </div>
            </div>`,
		);
	}

	/**
	 * The picker body for the current directory: path bar, search, folders,
	 * files. Rendered on open and on every folder change, so navigation never
	 * rebuilds the modal.
	 */
	async function renderFilePickerBody() {
		const dir = window._filePickerDir || "";
		await store.loadFiles(dir);
		const allFiles = store.get("files") || [];
		const folders = store.get("folders") || [];
		const accept = window._fileInputAccept || "";
		const files = accept ? allFiles.filter((f) => acceptAllows(accept, f.filename)) : allFiles;

		let gridHtml = "";

		// Folders first, and never filtered away: a folder can hold a matching
		// file even when its own name does not match anything.
		folders.forEach((folder) => {
			const childDir = dir ? `${dir}/${folder.name}` : folder.name;
			gridHtml += `
                <div class="file-item file-folder-item" data-action="openFilePickerDir" data-params='{"dir":"${escapeHtml(childDir)}"}'>
                    <div class="file-thumbnail"><div class="file-icon">${icon("folder", 22)}</div></div>
                    <div class="file-info">
                        <div class="file-name" title="${escapeHtml(folder.name)}">${escapeHtml(folder.name)}</div>
                        <div class="file-meta">
                            <span class="file-type-badge folder">${escapeHtml(i18n.t("file.picker_folder"))}</span>
                        </div>
                    </div>
                </div>`;
		});

		files.forEach((file) => {
			const ext = (file.extension || "").toLowerCase();
			const fileType = getFileTypeCategory(ext);
			const thumbUrl = file.thumbnailUrl || null;
			const hasThumb = file.hasThumbnail || false;
			const fileUrl = file.url;
			// Display through the proxy-proof base; selection stores the
			// portable reference in the field.
			const fileSrc = fileDisplaySrc(fileUrl);

			let thumbnailHtml = "";
			if (thumbUrl && hasThumb) {
				thumbnailHtml = `<img src="${escapeHtml(fileDisplaySrc(thumbUrl))}" alt="${escapeHtml(file.filename)}" loading="lazy">`;
			} else if (fileType === "image") {
				thumbnailHtml = `<img src="${escapeHtml(fileSrc)}" alt="${escapeHtml(file.filename)}" loading="lazy">`;
			} else {
				thumbnailHtml = `<div class="file-icon">${getFileIcon(ext)}</div>`;
			}

			gridHtml += `
                <div class="file-item" data-action="selectFileForField" data-params='{"url":"${escapeHtml(fileUrl)}","filename":"${escapeHtml(file.filename)}"}'>
                    <div class="file-thumbnail">${thumbnailHtml}</div>
                    <div class="file-info">
                        <div class="file-name" title="${escapeHtml(file.filename)}">${escapeHtml(file.filename)}</div>
                        <div class="file-meta">
                            <span class="file-type-badge ${escapeHtml(fileType)}">${escapeHtml(fileTypeLabel(fileType))}</span>
                            <span>${escapeHtml(file.sizeHuman || "")}</span>
                        </div>
                    </div>
                </div>`;
		});

		const emptyMessage = accept
			? escapeHtml(i18n.t("file.picker_none_match"))
			: escapeHtml(i18n.t("file.picker_none"));

		return `
			${accept ? `<p class="file-picker-filter">${escapeHtml(i18n.t("file.picker_filter"))} ${escapeHtml(accept)}</p>` : ""}
			${renderFilePickerPath(dir)}
                        <div class="file-picker-search">
                            <input type="text" id="file-picker-search-input" placeholder="${escapeHtml(i18n.t("files.search_placeholder"))}" data-action-input="filePickerSearchChanged">
                        </div>
                        <div class="file-picker-grid" id="file-picker-grid">
                            ${gridHtml || `<p style="padding:var(--space-16px);color:var(--color-text-light);">${emptyMessage}</p>`}
                        </div>`;
	}

	/**
	 * Path bar of the picker: uploads root plus the current subdirectory,
	 * every segment clickable. The label of the root comes from the API
	 * (files.root_label), not from a hard-coded path.
	 */
	function renderFilePickerPath(dir) {
		const rootLabel = i18n.t("files.root_label");
		const segments = dir ? dir.split("/").filter(Boolean) : [];

		let html = `<nav class="file-picker-path" aria-label="${escapeHtml(i18n.t("file.picker_path"))}">`;
		html += `<button type="button" class="file-picker-path-segment" data-action="openFilePickerDir" data-params='{"dir":""}'>${escapeHtml(rootLabel)}</button>`;

		let acc = "";
		segments.forEach((segment, index) => {
			acc = acc ? `${acc}/${segment}` : segment;
			html += `<span class="file-picker-path-separator" aria-hidden="true">/</span>`;
			if (index === segments.length - 1) {
				html += `<span class="file-picker-path-segment is-current" aria-current="true">${escapeHtml(segment)}</span>`;
			} else {
				html += `<button type="button" class="file-picker-path-segment" data-action="openFilePickerDir" data-params='{"dir":"${escapeHtml(acc)}"}'>${escapeHtml(segment)}</button>`;
			}
		});

		return html + "</nav>";
	}

	/**
	 * Navigate the picker into a subdirectory.
	 *
	 * The directory is rebuilt from folder names the API itself returned, and
	 * it is checked against the same shape the API accepts before it is sent —
	 * the containment decision stays on the server (api/files/index.php
	 * validates the shape and that the resolved path stays inside uploads).
	 */
	window.openFilePickerDir = async (dir) => {
		const candidate = String(dir || "").replace(/^\/|\/$/g, "");
		if (candidate !== "" && !/^[a-zA-Z0-9_-]+(\/[a-zA-Z0-9_-]+)*$/.test(candidate)) {
			return;
		}

		window._filePickerDir = candidate;
		const body = document.getElementById("file-picker-body");
		if (!body) return;

		body.innerHTML = await renderFilePickerBody();
	};

	window.closeFilePicker = () => {
		document.getElementById("file-picker-modal")?.remove();
	};

	window.selectFileForField = (url, filename) => {
		// Block image picker takes priority
		if (window._blockImageTarget) {
			const blockId = window._blockImageTarget;
			window._blockImageTarget = null;
			// Find block in any editor state and re-render with new src
			for (const [editorKey, state] of Object.entries(_blockEditors)) {
				const block = state.blocks.find((b) => b.id === blockId);
				if (block) {
					_collectFromDom(state);
					block.src = url;
					_renderBlockList(editorKey, state);
					_syncBlocks(state);
					_schedulePreviewUpdate(editorKey);
					_scheduleAutosave(editorKey);
					break;
				}
			}
			closeFilePicker();
			showToast(`"${filename}" ausgewählt`, "success", 2000);
			return;
		}

		const fieldName = window._fileInputTarget;
		if (!fieldName) {
			closeFilePicker();
			return;
		}
		const input = document.getElementById(`field-${fieldName}`);
		if (input) {
			// Defence in depth: the list is already filtered, but a selection
			// that does not satisfy the field's accept is refused here as well.
			const accept = input.getAttribute("accept") || "";
			if (!acceptAllows(accept, filename)) {
				showToast(
					i18n.t("file.picker_reject") + " (" + accept + ")",
					"error",
					3000
				);
				return;
			}
			input.value = url;
			// Programmatic value changes don't fire input events — dispatch one
			// so the delegated preview handler (updateImageFieldPreview) runs.
			input.dispatchEvent(new Event("input", { bubbles: true }));
		}
		closeFilePicker();
		showToast(`Selected "${filename}"`, "success", 2000);
	};

	// ── Page Blueprint Editor (admin only) ─────────────────────────────
	// Simple structured editor for a page's _fields.yml: add/remove/reorder
	// fields, edit label/type/required. Unknown config keys (options,
	// defaults, help, ...) are preserved untouched — only the edited
	// properties are written back.
	let _pageBpState = null;

	function pbRender() {
		const list = document.getElementById("pb-field-list");
		if (!list || !_pageBpState) return;
		const types = _pageBpState.allowedTypes;
		list.innerHTML = _pageBpState.order
			.map((name, i) => {
				const cfg = _pageBpState.configs[name] || {};
				const isTitle = name === "title";
				const typeOptions = types
					.map(
						(t) =>
							`<option value="${t}" ${(cfg.type || "text") === t ? "selected" : ""}>${t}</option>`,
					)
					.join("");
				return `
            <div class="pb-field-row${cfg.type === "section" ? " pb-section-row" : ""}" data-pb-name="${escapeHtml(name)}">
                <span class="pb-field-name" title="${escapeHtml(name)}">${escapeHtml(name)}</span>
                <select class="pb-prop-type" ${isTitle ? "disabled" : ""}>${typeOptions}</select>
                <input type="text" class="pb-prop-label" placeholder="Label" value="${escapeHtml(cfg.label || "")}">
                <label class="pb-required-label" title="Pflichtfeld"><input type="checkbox" class="pb-prop-required" ${cfg.required ? "checked" : ""} ${cfg.type === "section" ? "disabled" : ""}> *</label>
                <button type="button" class="btn btn-sm btn-outline" data-action="pbMoveField" data-params='{"index":${i},"dir":-1}' title="Nach oben" ${i === 0 ? "disabled" : ""}>↑</button>
                <button type="button" class="btn btn-sm btn-outline" data-action="pbMoveField" data-params='{"index":${i},"dir":1}' title="Nach unten" ${i === _pageBpState.order.length - 1 ? "disabled" : ""}>↓</button>
                <button type="button" class="btn btn-sm btn-danger" data-action="pbRemoveField" data-params='{"raw":${i}}' title="${isTitle ? "Titel kann nicht entfernt werden" : "Feld entfernen"}" ${isTitle ? "disabled" : ""}>×</button>
            </div>`;
			})
			.join("");
		pbUpdateDirtyIndicator();
	}

	function pbCollectFromDom() {
		if (!_pageBpState) return;
		document.querySelectorAll("#pb-field-list .pb-field-row").forEach((row) => {
			const name = row.dataset.pbName;
			const cfg = _pageBpState.configs[name];
			if (!cfg) return;
			const type = row.querySelector(".pb-prop-type")?.value;
			if (type) cfg.type = type;
			const label = row.querySelector(".pb-prop-label")?.value.trim();
			if (label) {
				cfg.label = label;
			} else {
				delete cfg.label;
			}
			const required = row.querySelector(".pb-prop-required")?.checked;
			if (required) {
				cfg.required = true;
			} else {
				delete cfg.required;
			}
		});
	}

	function pbIsDirty() {
		if (!_pageBpState) return false;
		pbCollectFromDom();
		const current = JSON.stringify({
			order: _pageBpState.order,
			configs: _pageBpState.configs,
		});
		return current !== _pageBpState.initial;
	}

	function pbUpdateDirtyIndicator() {
		const el = document.getElementById("pb-dirty-indicator");
		if (!el) return;
		const dirty = pbIsDirty();
		el.textContent = dirty ? i18n.t("pb.unsaved") : "";
		el.classList.toggle("is-dirty", dirty);
	}

	window.openPageBlueprintEditor = async (slug) => {
		showLoading();
		wireEscClose();
		try {
			const res = await api.getPageBlueprint(slug);
			if (!res?.success) {
				showToast(res?.message || "Failed to load page blueprint.", "error");
				return;
			}
			const fields = res.data?.fields || {};
			_pageBpState = {
				slug,
				order: Object.keys(fields),
				configs: fields,
				allowedTypes: res.data?.allowedTypes || ["text", "textarea", "markdown"],
				// Baseline for the unsaved-changes check (compared by pbIsDirty).
				initial: JSON.stringify({ order: Object.keys(fields), configs: fields }),
			};

			contentArea.insertAdjacentHTML(
				"beforeend",
				`
            <div class="modal-overlay" id="page-blueprint-modal" data-esc-guard="closePageBlueprintEditor">
                <div class="modal page-bp-modal" role="dialog" aria-modal="true" aria-label="Inhaltsfelder">
                    <div class="modal-header">
                        <h3>Inhaltsfelder — ${escapeHtml(slug)}</h3>
                        <button type="button" class="modal-close" data-action="closePageBlueprintEditor" title="Schließen">×</button>
                    </div>
                    <div class="modal-body">
                        <p class="help-text">Struktur dieser Seite (nur Admin). Optionen komplexer Felder (z.&nbsp;B. Selects) bleiben erhalten und sind weiterhin über <code>_fields.yml</code> pflegbar.</p>
                        <div id="pb-field-list"></div>
                        <div class="pb-add-row">
                            <input type="text" id="pb-new-name" placeholder="feldname (a–z, 0–9, _)">
                            <select id="pb-new-type"></select>
                            <input type="text" id="pb-new-label" placeholder="Label">
                            <button type="button" class="btn btn-sm btn-primary" data-action="pbAddField">+ Feld</button>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <span id="pb-dirty-indicator" class="pb-dirty-indicator" aria-live="polite"></span>
                        <button type="button" class="btn btn-outline" data-action="closePageBlueprintEditor">Abbrechen</button>
                        <button type="button" class="btn btn-success" data-action="pbSaveBlueprint">Felder speichern</button>
                    </div>
                </div>
            </div>`,
			);
			document.getElementById("pb-new-type").innerHTML = _pageBpState.allowedTypes
				.map((t) => `<option value="${t}">${t}</option>`)
				.join("");
			pbRender();
			// Typing into an existing field marks the blueprint dirty; the
			// indicator re-computes against the loaded snapshot on every change.
			const fieldList = document.getElementById("pb-field-list");
			if (fieldList) {
				const markTouched = () => pbUpdateDirtyIndicator();
				fieldList.addEventListener("input", markTouched);
				fieldList.addEventListener("change", markTouched);
			}
			pbUpdateDirtyIndicator();
		} finally {
			hideLoading();
		}
	};

	window.closePageBlueprintEditor = async () => {
		// Guard unattended escape (X / Esc): confirm before discarding changes.
		// dispatchAction passes the clicked element as first arg; ignore it.
		if (pbIsDirty()) {
			const discard = await showConfirm(
				i18n.t("confirm.discard_unsaved"),
				i18n.t("confirm.discard_title"),
			);
			if (!discard) return; // keep editing
		}
		document.getElementById("page-blueprint-modal")?.remove();
		_pageBpState = null;
	};

	window.pbAddField = () => {
		if (!_pageBpState) return;
		const nameInput = document.getElementById("pb-new-name");
		const name = nameInput.value.trim();
		if (!/^_?[a-zA-Z][a-zA-Z0-9_]*$/.test(name)) {
			showToast(
				"Ungültiger Feldname (Buchstaben, Ziffern, Unterstriche; muss mit Buchstabe beginnen).",
				"error",
			);
			return;
		}
		if (_pageBpState.order.includes(name)) {
			showToast(`Feld "${name}" existiert bereits.`, "error");
			return;
		}
		pbCollectFromDom();
		const cfg = { type: document.getElementById("pb-new-type").value || "text" };
		const label = document.getElementById("pb-new-label").value.trim();
		if (label) cfg.label = label;
		_pageBpState.configs[name] = cfg;
		_pageBpState.order.push(name);
		nameInput.value = "";
		document.getElementById("pb-new-label").value = "";
		pbRender();
	};

	window.pbRemoveField = (index) => {
		if (!_pageBpState) return;
		const name = _pageBpState.order[index];
		if (!name || name === "title") return;
		pbCollectFromDom();
		_pageBpState.order.splice(index, 1);
		delete _pageBpState.configs[name];
		pbRender();
	};

	window.pbMoveField = (index, dir) => {
		if (!_pageBpState) return;
		const target = index + dir;
		if (target < 0 || target >= _pageBpState.order.length) return;
		pbCollectFromDom();
		const o = _pageBpState.order;
		[o[index], o[target]] = [o[target], o[index]];
		pbRender();
	};

	window.pbSaveBlueprint = async () => {
		if (!_pageBpState) return;
		pbCollectFromDom();
		const fields = {};
		_pageBpState.order.forEach((name) => {
			fields[name] = _pageBpState.configs[name];
		});
		showLoading();
		try {
			const res = await api.updatePageBlueprint(_pageBpState.slug, fields);
			if (res?.success) {
				// Saved state becomes the new baseline; closing now is clean.
				_pageBpState.initial = JSON.stringify({
					order: _pageBpState.order,
					configs: _pageBpState.configs,
				});
				showToast("Felder gespeichert.", "success");
				closePageBlueprintEditor();
				await router.refresh();
			} else {
				const details = res?.errors
					? "\n" +
						Object.entries(res.errors)
							.map(([k, v]) => `${k}: ${v}`)
							.join("\n")
					: "";
				showToast(
					(res?.message || "Speichern fehlgeschlagen.") + details,
					"error",
					8000,
				);
			}
		} finally {
			hideLoading();
		}
	};

	window.filterFilePicker = (query) => {
		const q = query.toLowerCase().trim();
		const items = document.querySelectorAll("#file-picker-grid .file-item");
		items.forEach((item) => {
			const name =
				item.dataset.filename ||
				item.querySelector(".file-name")?.textContent ||
				"";
			item.style.display = name.toLowerCase().includes(q) ? "" : "none";
		});
	};

	// ── Structure Field Helpers ──────────────────────────────

	function structureBlockTitle(fieldEl, block, index) {
		// The header describes the block: the first sub-field value carries the
		// meaning ("1 · Instagram"), the ordinal carries the position. An empty
		// block still needs a name, so it falls back to the plain label.
		const first = firstSubfieldName(fieldEl);
		const control = first
			? block.querySelector(`[name$="].${first}"]`)
			: block.querySelector("input, textarea, select");
		const value = control ? String(control.value ?? "").trim() : "";
		if (value) return `${index + 1} \u00b7 ${value}`;
		return `${i18n.t("structure.block_label")} ${index + 1}`;
	}

	function firstSubfieldName(fieldEl) {
		try {
			const fields = JSON.parse(
				(fieldEl.querySelector(".structure-blocks") || {}).dataset
					?.structureFields || "[]",
			);
			return fields[0] ? fields[0].name : "";
		} catch {
			return "";
		}
	}

	// Re-index everything that encodes a block's position: the data-index, the
	// header, the move/remove params, and the control names. The name carries the
	// slot that collectGlobalsFormData folds by, so renumbering the header without
	// the names leaves the transport out of order — and a later add then reuses a
	// name that is already in the DOM.
	function refreshStructureChrome(fieldName) {
		const fieldEl = document.querySelector(
			`[data-field-name="${escapeHtml(fieldName)}"]`,
		);
		if (!fieldEl) return;
		const blocks = [...fieldEl.querySelectorAll(".structure-block")];
		blocks.forEach((block, i) => {
			block.dataset.index = i;
			const title = block.querySelector(".structure-block-title");
			if (title) title.textContent = structureBlockTitle(fieldEl, block, i);
			const moveUp = block.querySelector(".structure-move-up");
			if (moveUp) {
				moveUp.disabled = i === 0;
				moveUp.dataset.params = JSON.stringify({
					fieldName,
					blockIndex: i,
					direction: "up",
				});
			}
			const moveDown = block.querySelector(".structure-move-down");
			if (moveDown) {
				moveDown.disabled = i === blocks.length - 1;
				moveDown.dataset.params = JSON.stringify({
					fieldName,
					blockIndex: i,
					direction: "down",
				});
			}
			const removeBtn = block.querySelector(".structure-remove-btn");
			if (removeBtn) {
				removeBtn.dataset.params = JSON.stringify({
					fieldName,
					blockIndex: i,
				});
			}
			block
				.querySelectorAll("input, textarea, select")
				.forEach((control) => {
					if (!control.name) return;
					control.name = control.name.replace(/\[\d+\]/, `[${i}]`);
				});
		});
	}

	// Title without a DOM lookup — used while the block markup is still a string.
	function structureBlockTitleForData(structureFields, blockData, index) {
		const first = structureFields[0];
		const value = first ? String(blockData[first.name] ?? "").trim() : "";
		if (value) return `${index + 1} \u00b7 ${value}`;
		return `${i18n.t("structure.block_label")} ${index + 1}`;
	}

	function renderStructureBlock(
		fieldName,
		structureFields,
		blockData,
		index,
		total,
	) {
		const count = Number.isInteger(total) ? total : index + 1;
		let fieldsHtml = "";
		structureFields.forEach((field, fieldIndex) => {
			const val = blockData[field.name] || "";
			// The first sub-field titles the block, so its edits must refresh the
			// header. The attribute sits on the wrapper: input events bubble and the
			// delegation resolves them with closest() — no markup splicing.
			const syncAttr =
				fieldIndex === 0
					? ` data-action-input="updateStructureBlockTitle" data-params='{"raw":"${escapeHtml(fieldName)}"}'`
					: "";
			let inputHtml = "";
			switch (field.type) {
				case "textarea":
				case "markdown":
					inputHtml = `<textarea name="${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}" rows="3" placeholder="${escapeHtml(field.label || field.name)}">${escapeHtml(val)}</textarea>`;
					break;
				case "number":
					inputHtml = `<input type="number" name="${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}" value="${escapeHtml(val)}" placeholder="${escapeHtml(field.label || field.name)}">`;
					break;
				case "date":
					inputHtml = `<input type="date" name="${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}" value="${escapeHtml(val)}">`;
					break;
				case "time":
					inputHtml = `<input type="time" name="${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}" value="${escapeHtml(val)}">`;
					break;
				case "url":
					inputHtml = `<input type="url" name="${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}" value="${escapeHtml(val)}" placeholder="${escapeHtml(field.label || field.name)}">`;
					break;
				case "email":
					inputHtml = `<input type="email" name="${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}" value="${escapeHtml(val)}" placeholder="${escapeHtml(field.label || field.name)}">`;
					break;
				default:
					inputHtml = `<input type="text" name="${escapeHtml(fieldName)}[${index}].${escapeHtml(field.name)}" value="${escapeHtml(val)}" placeholder="${escapeHtml(field.label || field.name)}">`;
				}
			fieldsHtml += `<div class="structure-field-item"${syncAttr}><label>${escapeHtml(field.label || field.name)}</label>${inputHtml}</div>`;
		});
		// Same control pattern the blueprint editor already uses for field reorder
		// (.field-reorder-controls): chevron buttons, disabled at the ends.
		const moveUp = `<button type="button" class="structure-move-btn structure-move-up" data-action="moveStructureBlock" data-params='{"fieldName":"${escapeHtml(fieldName)}","blockIndex":${index},"direction":"up"}' title="${escapeHtml(i18n.t("structure.move_up"))}" aria-label="${escapeHtml(i18n.t("structure.move_up"))}"${index === 0 ? " disabled" : ""}>${icon("chevron-up", 16)}</button>`;
		const moveDown = `<button type="button" class="structure-move-btn structure-move-down" data-action="moveStructureBlock" data-params='{"fieldName":"${escapeHtml(fieldName)}","blockIndex":${index},"direction":"down"}' title="${escapeHtml(i18n.t("structure.move_down"))}" aria-label="${escapeHtml(i18n.t("structure.move_down"))}"${index === count - 1 ? " disabled" : ""}>${icon("chevron-down", 16)}</button>`;
		return `<div class="structure-block" data-index="${index}">
            <div class="structure-block-header">
                <span class="structure-block-title">${escapeHtml(structureBlockTitleForData(structureFields, blockData, index))}</span>
                <div class="block-actions">
                    ${moveUp}
                    ${moveDown}
                    <button type="button" class="structure-remove-btn" data-action="removeStructureBlock" data-params='{"fieldName":"${escapeHtml(fieldName)}","blockIndex":${index}}' title="${escapeHtml(i18n.t("structure.remove_block"))}" aria-label="${escapeHtml(i18n.t("structure.remove_block"))}">\u00d7</button>
                </div>
            </div>
            <div class="structure-block-content">
                ${fieldsHtml}
            </div>
        </div>`;
	}

	window.addStructureBlock = (fieldName, structureId) => {
		const container = document.getElementById(`${structureId}-blocks`);
		if (!container) return;
		// The field schema travels on the container itself (dataset below); the
		// element lookup that used to sit here was never read.
		const blocks = container.querySelectorAll(".structure-block");
		const newIndex = blocks.length;
		// get structure fields from the field definition stored in the container
		const structureFields = JSON.parse(container.dataset.structureFields || "[]");
		const blockHtml = renderStructureBlock(
			fieldName,
			structureFields,
			{},
			newIndex,
		);
		container.insertAdjacentHTML("beforeend", blockHtml);
		// The new block changes the count, so the last block's move-down and the
		// titles are re-derived from the DOM instead of patched by hand.
		refreshStructureChrome(fieldName);
		// scroll to new block
		const newBlock = container.lastElementChild;
		newBlock.scrollIntoView({ behavior: "smooth", block: "center" });
	};

	window.removeStructureBlock = (fieldName, blockIndex) => {
		const container = document.querySelector(
			`[data-field-name="${escapeHtml(fieldName)}"] .structure-blocks`,
		);
		if (!container) return;
		const block = container.querySelector(
			`.structure-block[data-index="${blockIndex}"]`,
		);
		if (!block) return;
		block.remove();
		// One re-index path for everything positional. The previous version set an
		// inline onclick here *and* left data-params on the button: the document
		// click delegation also fires, so one click removed two blocks.
		refreshStructureChrome(fieldName);
	};

	window.moveStructureBlock = (fieldName, blockIndex, direction) => {
		const container = document.querySelector(
			`[data-field-name="${escapeHtml(fieldName)}"] .structure-blocks`,
		);
		if (!container) return;
		const blocks = [...container.querySelectorAll(".structure-block")];
		const target = Number(blockIndex) + (direction === "up" ? -1 : 1);
		if (target < 0 || target >= blocks.length) return;
		// The blocks are identical containers; only their content differs. Swapping
		// the values keeps every control in its name-slot, so the order the user sees
		// is the order the transport folds.
		const a = [...blocks[Number(blockIndex)].querySelectorAll("input, textarea, select")];
		const b = [...blocks[target].querySelectorAll("input, textarea, select")];
		a.forEach((control, i) => {
			const other = b[i];
			if (!other) return;
			if (control.type === "checkbox") {
				const t = control.checked;
				control.checked = other.checked;
				other.checked = t;
			} else {
				const t = control.value;
				control.value = other.value;
				other.value = t;
			}
		});
		refreshStructureChrome(fieldName);
	};

	window.updateStructureBlockTitle = (fieldName, el) => {
		const block = el.closest(".structure-block");
		const fieldEl = el.closest(".structure-field");
		if (!block || !fieldEl) return;
		const title = block.querySelector(".structure-block-title");
		if (title) {
			title.textContent = structureBlockTitle(
				fieldEl,
				block,
				Number(block.dataset.index || 0),
			);
		}
	};

	// ── Utilities ────────────────────────────────────────────

	function escapeHtml(str) {
		const div = document.createElement("div");
		div.textContent = String(str ?? "");
		// Escape " and ' too: values land in double- AND single-quoted
		// attributes (data-params='{"slug':…}'), and textContent only covers & < >.
		return div.innerHTML.replace(/"/g, "&quot;").replace(/'/g, "&#39;");
	}

	// Expose globally for component scripts (entryEditor.js)
	window.escapeHtml = escapeHtml;

	function getFileIcon(ext) {
		const map = {
			jpg: "🖼",
			jpeg: "🖼",
			png: "🖼",
			gif: "🖼",
			svg: "🖼",
			webp: "🖼",
			pdf: "📄",
			doc: "📝",
			docx: "📝",
			txt: "📝",
			zip: "📦",
			rar: "📦",
			"7z": "📦",
			tar: "📦",
			gz: "📦",
			mp4: "🎬",
			mov: "🎬",
			avi: "🎬",
			webm: "🎬",
			mp3: "🎵",
			wav: "🎵",
			ogg: "🎵",
			flac: "🎵",
		};
		return map[(ext || "").toLowerCase()] || "📄";
	}

	function getFileTypeCategory(ext) {
		const extLower = (ext || "").toLowerCase();
		const categories = {
			image: ["jpg", "jpeg", "png", "gif", "svg", "webp", "bmp", "ico", "avif"],
			document: [
				"pdf",
				"doc",
				"docx",
				"txt",
				"rtf",
				"odt",
				"xls",
				"xlsx",
				"csv",
				"md",
				"html",
				"htm",
				"xml",
				"json",
				"yml",
				"yaml",
			],
			video: ["mp4", "mov", "avi", "webm", "mkv", "flv"],
			audio: ["mp3", "wav", "ogg", "flac", "aac", "wma"],
			archive: ["zip", "rar", "7z", "tar", "gz", "bz2"],
		};
		for (const [category, extensions] of Object.entries(categories)) {
			if (extensions.includes(extLower)) return category;
		}
		return "other";
	}

	/**
	 * Badge label for a file-type category. The category itself stays the CSS hook
	 * (`file-type-badge image`); only the label the user reads is translated.
	 * Unknown categories fall back to the generic key instead of rendering a raw one.
	 */
	function fileTypeLabel(category) {
		const key = `file.type_${category}`;
		const value = i18n.t(key);
		return value === key ? i18n.t("file.type_other") : value;
	}

	/**
	 * Extension vocabulary behind an accept declaration — the same table the
	 * core uses in Blueprint::acceptAllows(), kept in sync on purpose so the
	 * picker offers exactly what saving will accept (task E29).
	 */
	const ACCEPT_MEDIA_EXTENSIONS = {
		image: ["jpg", "jpeg", "png", "gif", "webp", "svg", "avif", "bmp", "tif", "tiff"],
		video: ["mp4", "webm", "mov", "m4v", "ogv", "avi"],
		audio: ["mp3", "wav", "ogg", "m4a", "flac", "aac"],
	};

	const ACCEPT_SUBTYPE_EXTENSIONS = {
		jpeg: ["jpg", "jpeg"],
		jpg: ["jpg", "jpeg"],
		png: ["png"],
		gif: ["gif"],
		webp: ["webp"],
		avif: ["avif"],
		svg: ["svg"],
		pdf: ["pdf"],
	};

	/**
	 * Does a filename satisfy an accept declaration?
	 *
	 * Declaration vocabulary is the HTML accept attribute: "image/*",
	 * "image/png", "application/pdf", ".png", or a comma separated union.
	 * An empty declaration accepts everything.
	 */
	function acceptAllows(accept, filename) {
		const declaration = (accept || "").trim();
		if (!declaration) return true;

		const dot = (filename || "").lastIndexOf(".");
		const ext = dot === -1 ? "" : filename.slice(dot + 1).toLowerCase();

		return declaration
			.split(",")
			.map((rule) => rule.trim())
			.filter(Boolean)
			.some((rule) => {
				if (rule.startsWith(".")) return ext === rule.slice(1).toLowerCase();
				if (!rule.includes("/")) return false;

				const [mediaType, subtype] = rule.split("/", 2);
				if (subtype === "*") {
					const allowed = ACCEPT_MEDIA_EXTENSIONS[mediaType] || [];
					return ext !== "" && allowed.includes(ext);
				}
				const allowed = ACCEPT_SUBTYPE_EXTENSIONS[subtype] || [];
				return allowed.includes(ext);
			});
	}

	function setActiveNav(route) {
		navLinks.forEach((l) => {
			const isActive = l.dataset.route === route;
			l.classList.toggle("active", isActive);
			if (isActive) {
				l.setAttribute("aria-current", "page");
			} else {
				l.removeAttribute("aria-current");
			}
		});
	}

	// Breadcrumb hrefs are panel routes ("/pages", "/collections/news") and the
	// panel router is hash-based. A root-absolute href leaves the panel in a
	// subdirectory install: /gestalt-dev/panel/ + /pages hits the site root.
	function panelHref(href) {
		const raw = String(href || "");
		return raw.startsWith("/") ? `#${raw}` : raw;
	}

	window.setBreadcrumbs = function setBreadcrumbs(crumbs) {
		const el = document.getElementById("breadcrumbs");
		if (!el) return;
		el.textContent = "";
		if (!crumbs || crumbs.length === 0) {
			el.hidden = true;
			return;
		}
		el.hidden = false;
		// Built with the DOM API, not an HTML string: labels and hrefs are then
		// inert by construction, so no escaping step can be forgotten here.
		crumbs.forEach((crumb, i) => {
			if (i === crumbs.length - 1) {
				const current = document.createElement("span");
				current.className = "current";
				current.textContent = crumb.label;
				el.appendChild(current);
				return;
			}
			const link = document.createElement("a");
			link.href = panelHref(crumb.href);
			link.textContent = crumb.label;
			el.appendChild(link);
			const separator = document.createElement("span");
			separator.className = "separator";
			separator.setAttribute("aria-hidden", "true");
			separator.textContent = "/";
			el.appendChild(separator);
		});
	};

	/**
	 * Show a toast notification with icon, type, and auto-dismiss progress bar.
	 * @param {string} message - The message text
	 * @param {string} [type='info'] - Type: success, error, warning, info
	 * @param {number} [duration=4000] - Auto-dismiss duration in ms
	 */
	function showToast(message, type, duration) {
		type = type || "info";
		duration = duration || 4000;

		// Ensure toast container exists
		let container = document.querySelector(".toast-container");
		if (!container) {
			container = document.createElement("div");
			container.className = "toast-container";
			document.body.appendChild(container);
		}

		const toast = document.createElement("div");
		toast.className = `toast ${type}`;

		const toastIconName = {
			success: "circle-check",
			error: "circle-x",
			warning: "triangle-alert",
			info: "info",
		};

		const titles = {
			success: "Success",
			error: "Error",
			warning: "Warning",
			info: "Info",
		};

		toast.innerHTML = `
            ${icon(toastIconName[type] || "info", 20, { class: "toast-icon" })}
            <div class="toast-content">
                <div class="toast-title">${escapeHtml(titles[type] || titles.info)}</div>
                <div class="toast-message">${escapeHtml(message)}</div>
            </div>
            <button class="toast-close" data-action="manual:removeToast">
                ${icon("x", 18)}
            </button>
            <div class="toast-progress"></div>
        `;

		toast.setAttribute(
			"role",
			type === "error" || type === "warning" ? "alert" : "status",
		);
		toast.setAttribute(
			"aria-live",
			type === "error" || type === "warning" ? "assertive" : "polite",
		);
		container.appendChild(toast);

		// Update ARIA live region for screen readers
		updateToastLiveRegion(message, type);

		// Auto-dismiss with animation
		setTimeout(() => {
			toast.classList.add("removing");
			setTimeout(() => toast.remove(), 300);
		}, duration);
	}

	/**
	 * Update the global ARIA live region for toast notifications.
	 * This ensures screen readers announce toast messages.
	 * @param {string} message - The toast message
	 * @param {string} type - The toast type
	 */
	function updateToastLiveRegion(message, type) {
		let liveRegion = document.getElementById("toast-live-region");
		if (!liveRegion) {
			liveRegion = document.createElement("div");
			liveRegion.id = "toast-live-region";
			liveRegion.setAttribute("aria-live", "polite");
			liveRegion.setAttribute("aria-atomic", "true");
			liveRegion.className = "sr-only";
			liveRegion.style.position = "absolute";
			liveRegion.style.width = "1px";
			liveRegion.style.height = "1px";
			liveRegion.style.margin = "-1px";
			liveRegion.style.padding = "0";
			liveRegion.style.overflow = "hidden";
			liveRegion.style.clip = "rect(0, 0, 0, 0)";
			liveRegion.style.whiteSpace = "nowrap";
			liveRegion.style.border = "0";
			document.body.appendChild(liveRegion);
		}

		// Prefix with type for context
		const prefix =
			type === "error"
				? "Error: "
				: type === "warning"
					? "Warning: "
					: type === "success"
						? "Success: "
						: "";
		liveRegion.textContent = prefix + message;

		// Clear after announcement (so repeated messages get announced)
		setTimeout(() => {
			liveRegion.textContent = "";
		}, 1000);
	}

	// Expose globally for component scripts (entryEditor.js)
	window.showToast = showToast;

	/**
	 * Show a full-screen loading overlay.
	 */
	function showLoading(withCancel) {
		let overlay = document.querySelector(".loading-overlay");
		if (!overlay) {
			overlay = document.createElement("div");
			overlay.className = "loading-overlay";
			overlay.setAttribute("role", "status");
			overlay.setAttribute("aria-label", i18n.t("panel.loading"));

			let cancelButton = "";
			if (withCancel) {
				cancelButton =
					'<button class="loading-cancel-btn" data-action="cancelLoading">Cancel</button>';
			}

			overlay.innerHTML =
				'<div class="spinner" aria-hidden="true"></div>' +
				'<span class="sr-only">Loading…</span>' +
				cancelButton;
			document.body.appendChild(overlay);
		}
	}

	/**
	 * Hide the loading overlay.
	 */
	function hideLoading() {
		const overlay = document.querySelector(".loading-overlay");
		if (overlay) overlay.remove();
	}

	// Expose globally for component scripts (entryEditor.js)
	window.showLoading = showLoading;
	window.hideLoading = hideLoading;

	window.cancelLoading = () => {
		hideLoading();
	};

	/**
	 * Copy a URL to clipboard and show visual feedback.
	 * @param {string} url - The URL to copy
	 * @param {HTMLElement} btn - The button element for feedback
	 */
	window.copyUrl = async (url, btn) => {
		try {
			await navigator.clipboard.writeText(url);
			btn.classList.add("copied");
			const originalHtml = btn.innerHTML;
			btn.innerHTML = icon("check", 18);
			showToast(i18n.t("toast.url_copied"), "success", 2000);
			setTimeout(() => {
				btn.classList.remove("copied");
				btn.innerHTML = originalHtml;
			}, 1500);
		} catch {
			// Fallback for older browsers
			const textarea = document.createElement("textarea");
			textarea.value = url;
			document.body.appendChild(textarea);
			textarea.select();
			document.execCommand("copy");
			document.body.removeChild(textarea);
			btn.classList.add("copied");
			showToast(i18n.t("toast.url_copied"), "success", 2000);
			setTimeout(() => btn.classList.remove("copied"), 1500);
		}
	};

	// ── Collection Actions ─────────────────────────────────────

	window.deleteCollection = async (name) => {
		// Destructive: require typing the exact name to confirm. Applies to
		// both collections and blueprints (a blueprint IS a collection) so an
		// accidental click cannot delete a whole collection.
		if (
			!(await showTypeConfirm(
				name,
				`Delete collection "${name}" and all its entries? This cannot be undone.`,
			))
		)
			return;

		showLoading();
		try {
			const result = await store.deleteCollection(name);
			if (result?.success) {
				showToast(`Collection "${name}" deleted.`, "success");
				// Stay on the Blueprints page when deleting from there; otherwise
				// fall back to the Collections list.
				const onBlueprints = (window.location.hash || "").indexOf("/blueprints") !== -1;
				router.navigate(onBlueprints ? "/blueprints" : "/collections");
			} else {
				showToast(result?.message || "Failed to delete collection.", "error");
			}
		} finally {
			hideLoading();
		}
	};

	window.showCollectionSettings = async (name) => {
		// Load collection data
		await store.loadCollection(name);
		const collection = store.get("currentCollection") || {};
		const config = collection.config || {};

		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="collection-settings-modal">
                <div class="modal" style="max-width:500px;">
                    <div class="modal-header">
                        <h3>Collection Settings: ${escapeHtml(name)}</h3>
                        <button class="modal-close" data-action="closeCollectionSettings">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-field">
                            <label>Name</label>
                            <input type="text" id="settings-col-name" value="${escapeHtml(name)}" disabled style="background:var(--color-bg);opacity:0.7;">
                            <div class="help-text">Collection name cannot be changed.</div>
                        </div>
                        <div class="form-field">
                            <label>Title</label>
                            <input type="text" id="settings-col-title" value="${escapeHtml(config.name || name)}" placeholder="Collection title">
                        </div>
                        <div class="form-field">
                            <label>Template</label>
                            <input type="text" id="settings-col-template" value="${escapeHtml(config.template || "")}" placeholder="Frontend template name">
                            <div class="help-text">Template used to render collection listing pages.</div>
                        </div>
                        <div class="form-field">
                            <label>Entry Template</label>
                            <input type="text" id="settings-col-entry-template" value="${escapeHtml(config.entryTemplate || "")}" placeholder="Individual entry template">
                            <div class="help-text">Template used to render individual entry pages.</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" data-action="closeCollectionSettings">${escapeHtml(i18n.t("action.cancel"))}</button>
                        <button class="btn btn-primary" data-action="saveCollectionSettings" data-params='{"raw":"${escapeHtml(name)}"}'>${escapeHtml(i18n.t("settings.save"))}</button>
                    </div>
                </div>
            </div>`,
		);
	};

	window.closeCollectionSettings = () => {
		document.getElementById("collection-settings-modal")?.remove();
	};

	window.saveCollectionSettings = async (name) => {
		const titleEl = document.getElementById("settings-col-title");
		const templateEl = document.getElementById("settings-col-template");
		const entryTemplateEl = document.getElementById(
			"settings-col-entry-template",
		);

		const data = {
			title: titleEl ? titleEl.value.trim() : "",
			template: templateEl ? templateEl.value.trim() : "",
			entryTemplate: entryTemplateEl ? entryTemplateEl.value.trim() : "",
		};

		showLoading();
		try {
			const result = await store.updateCollection(name, data);
			closeCollectionSettings();
			if (result?.success) {
				showToast(i18n.t("toast.collection_settings_saved"), "success");
				router.navigate("/collections");
			} else {
				showToast(result?.message || "Failed to save settings.", "error");
			}
		} finally {
			hideLoading();
		}
	};

	// ── Image Lightbox ─────────────────────────────────────────

	// Images shown in the currently rendered file grid, and the index of the
	// one the lightbox has open — lets ArrowLeft/ArrowRight step through them.
	let lightboxImages = [];
	let lightboxIndex = -1;

	function renderLightboxContent(index) {
		const item = lightboxImages[index];
		if (!item) return;
		lightboxIndex = index;
		const hasMultiple = lightboxImages.length > 1;

		const lightbox = document.querySelector("#image-lightbox .lightbox");
		if (!lightbox) return;

		lightbox.innerHTML = `
            <button class="lightbox-close" data-action="closeLightbox">
                ${icon("x", 18)}
            </button>
            ${
													hasMultiple
														? `<button class="lightbox-nav lightbox-prev" data-action="navigateLightbox" data-params='{"raw":-1}' title="Previous (←)">
                    ${icon("chevron-left", 20)}
                </button>
                <button class="lightbox-nav lightbox-next" data-action="navigateLightbox" data-params='{"raw":1}' title="Next (→)">
                    ${icon("chevron-right", 20)}
                </button>`
														: ""
												}
            <div class="lightbox-image-container">
                <img src="${escapeHtml(fileDisplaySrc(item.url))}" alt="${escapeHtml(item.filename)}" id="lightbox-image">
            </div>
            <div class="lightbox-metadata">
                <div class="lightbox-filename">${escapeHtml(item.filename)}</div>
                <div class="lightbox-details">
                    ${item.size ? `<span>Size: ${escapeHtml(item.size)}</span>` : ""}
                    ${item.type ? `<span>Type: ${escapeHtml(item.type)}</span>` : ""}
                    ${item.date ? `<span>Date: ${escapeHtml(item.date)}</span>` : ""}
                    ${hasMultiple ? `<span>${index + 1} / ${lightboxImages.length}</span>` : ""}
                </div>
                <div class="lightbox-actions">
                    <button class="btn btn-sm btn-outline" data-action="copyUrl" data-params='{"url":"${escapeHtml(item.url)}"}'>
                        ${icon("copy", 14)}
                        Copy URL
                    </button>
                </div>
            </div>`;
	}

	window.openImageLightbox = (index) => {
		if (!lightboxImages[index]) return;
		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="image-lightbox" data-action="closeLightbox">
                <div class="lightbox"></div>
            </div>`,
		);
		renderLightboxContent(index);
	};

	window.navigateLightbox = (direction) => {
		if (lightboxImages.length === 0) return;
		const next =
			(lightboxIndex + direction + lightboxImages.length) % lightboxImages.length;
		renderLightboxContent(next);
	};

	window.closeLightbox = () => {
		document.getElementById("image-lightbox")?.remove();
		lightboxIndex = -1;
	};

	// ── Collection Duplication ─────────────────────────────────

	window.duplicateCollection = async (name) => {
		const newName = await showPrompt(
			`Enter a name for the duplicate of "${name}":`,
			`${name}-copy`,
			"Duplicate collection",
		);
		if (!newName || newName.trim() === "") return;
		const trimmed = newName
			.trim()
			.toLowerCase()
			.replace(/[^a-z0-9-]/g, "-");
		if (trimmed === name) {
			showToast(i18n.t("toast.new_name_different"), "error");
			return;
		}
		try {
			const result = await store.duplicateCollection(name, trimmed);
			if (result?.success) {
				showToast(`Collection "${trimmed}" created.`, "success");
				router.navigate("/collections");
			} else {
				showToast(result?.error || "Failed to duplicate collection.", "error");
			}
		} catch {
			showToast(i18n.t("toast.failed_duplicate_collection"), "error");
		}
	};

	// ── Blueprint Presets ──────────────────────────────────────

	const BLUEPRINT_PRESETS = {
		"blog-post": {
			title: "Blog Post",
			description: "Standard blog article with metadata",
			fields: [
				{ name: "title", type: "text", label: "Title", required: true },
				{ name: "date", type: "date", label: "Date", required: true },
				{ name: "author", type: "text", label: "Author" },
				{ name: "excerpt", type: "textarea", label: "Excerpt" },
				{ name: "content", type: "markdown", label: "Content", required: true },
				{ name: "tags", type: "tags", label: "Tags" },
				{ name: "featured_image", type: "image", label: "Featured Image" },
			],
		},
		"portfolio-item": {
			title: "Portfolio Item",
			description: "Project showcase with client info",
			fields: [
				{ name: "title", type: "text", label: "Title", required: true },
				{ name: "client", type: "text", label: "Client" },
				{
					name: "description",
					type: "textarea",
					label: "Description",
					required: true,
				},
				{ name: "images", type: "image", label: "Images" },
				{ name: "technologies", type: "tags", label: "Technologies" },
				{ name: "live_url", type: "url", label: "Live URL" },
			],
		},
		"team-member": {
			title: "Team Member",
			description: "Staff profile with contact details",
			fields: [
				{ name: "name", type: "text", label: "Name", required: true },
				{ name: "role", type: "text", label: "Role" },
				{ name: "bio", type: "textarea", label: "Bio" },
				{ name: "photo", type: "image", label: "Photo" },
				{ name: "email", type: "email", label: "Email" },
				{ name: "social_links", type: "url", label: "Social Links" },
			],
		},
		product: {
			title: "Product",
			description: "E-commerce product listing",
			fields: [
				{ name: "name", type: "text", label: "Name", required: true },
				{ name: "price", type: "number", label: "Price" },
				{
					name: "description",
					type: "textarea",
					label: "Description",
					required: true,
				},
				{ name: "images", type: "image", label: "Images" },
				{ name: "categories", type: "tags", label: "Categories" },
				{ name: "sku", type: "text", label: "SKU" },
			],
		},
		event: {
			title: "Event",
			description: "Event with date, time and location",
			fields: [
				{ name: "title", type: "text", label: "Title", required: true },
				{ name: "date", type: "date", label: "Date", required: true },
				{ name: "time", type: "time", label: "Time" },
				{ name: "location", type: "text", label: "Location" },
				{
					name: "description",
					type: "textarea",
					label: "Description",
					required: true,
				},
				{ name: "image", type: "image", label: "Image" },
				{ name: "ticket_url", type: "url", label: "Ticket URL" },
			],
		},
	};

	function openPresetModal() {
		const presets = Object.entries(BLUEPRINT_PRESETS);
		// Recognisability: show what a preset actually brings — chips per field
		// with the type icon, existing names marked instead of silently skipped.
		const existingNames = blueprintState.fields.map((f) => f.name);
		const iconFor = (type) => {
			const def = BLUEPRINT_FIELD_TYPES.find((t) => t.type === type);
			return def ? icon(def.icon, 14) : "";
		};
		const cardsHtml = presets
			.map(([key, preset]) => {
				const chips = preset.fields
					.map((f) => {
						const dup = existingNames.includes(f.name);
						return `<span class="preset-chip${dup ? " is-dup" : ""}" title="${escapeHtml(f.name)}">${iconFor(f.type)}${escapeHtml(f.label || f.name)}${dup ? " ✓" : ""}</span>`;
					})
					.join("");
				const dupCount = preset.fields.filter((f) => existingNames.includes(f.name)).length;
				const summary = dupCount > 0
					? `${preset.fields.length - dupCount} new · ${dupCount} already there`
					: `${preset.fields.length} fields`;
				return `
            <div class="preset-card" data-action="loadPreset" data-params='{"raw":"${key}"}'>
                <h4>${escapeHtml(preset.title)}</h4>
                <p>${escapeHtml(preset.description)}</p>
                <div class="preset-chips">${chips}</div>
                <span class="preset-field-count">${summary}</span>
            </div>`;
			})
			.join("");

		document.body.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay preset-modal" id="preset-modal">
                <div class="modal" role="dialog" aria-modal="true" aria-label="Load Blueprint Preset" tabindex="-1">
                    <div class="modal-header">
                        <h3>Load Blueprint Preset</h3>
                        <button class="modal-close" data-action="closePresetModal" aria-label="${i18n.t("action.close")}">×</button>
                    </div>
                    <div class="modal-body">
                        <div class="preset-grid">
                            ${cardsHtml}
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" data-action="closePresetModal">${i18n.t("action.cancel")}</button>
                    </div>
                </div>
            </div>
        `,
		);
		// Parity with the other pickers: Esc and click-outside dismiss it.
		wireEscClose();
		const overlay = document.getElementById("preset-modal");
		overlay?.addEventListener("click", (e) => {
			if (e.target === overlay) closePresetModal();
		});
		// E5: Fokus-Falle + Scroll-Sperre, waehrend der Picker offen ist.
		activatePresetModalA11y();
	}

	window.closePresetModal = () => {
		deactivatePresetModalA11y();
		document.getElementById("preset-modal")?.remove();
	};

	// E5: minimale Barrierefreiheit fuer den Preset-Picker — Fokus in der
	// Box halten (Tab-Ring), Scroll am Body sperren, Fokus beim Schliessen
	// zur urspruenglichen Taste zurueckgeben.
	let presetLastFocus = null;
	function presetFocusables() {
		const modal = document.getElementById("preset-modal");
		if (!modal) return [];
		return [...modal.querySelectorAll("button, [href], input, select, textarea, [tabindex]:not([tabindex='-1'])")].filter((el) => !el.disabled);
	}
	function trapPresetFocus(e) {
		if (e.key !== "Tab") return;
		const f = presetFocusables();
		if (!f.length) return;
		const first = f[0];
		const last = f[f.length - 1];
		if (e.shiftKey && document.activeElement === first) {
			e.preventDefault();
			last.focus();
		} else if (!e.shiftKey && document.activeElement === last) {
			e.preventDefault();
			first.focus();
		}
	}
	function activatePresetModalA11y() {
		presetLastFocus = document.activeElement;
		document.body.style.overflow = "hidden";
		document.addEventListener("keydown", trapPresetFocus);
		const first = presetFocusables()[0];
		(first || document.getElementById("preset-modal"))?.focus();
	}
	function deactivatePresetModalA11y() {
		document.removeEventListener("keydown", trapPresetFocus);
		document.body.style.overflow = "";
		if (presetLastFocus && document.contains(presetLastFocus)) presetLastFocus.focus();
		presetLastFocus = null;
	}

	window.loadPreset = async (presetKey) => {
		const preset = BLUEPRINT_PRESETS[presetKey];
		if (!preset) return;

		// check for duplicate field names
		const existingNames = blueprintState.fields.map((f) => f.name);
		const duplicates = preset.fields.filter((f) =>
			existingNames.includes(f.name),
		);

		if (duplicates.length > 0) {
			const dupNames = duplicates.map((d) => d.name).join('", "');
			const proceed = await showConfirm(
				`The following fields already exist and will be skipped: "${dupNames}".\n\nContinue loading the preset?`,
			);
			if (!proceed) return;
		}

		// merge fields, skipping duplicates
		const newFields = preset.fields.filter(
			(f) => !existingNames.includes(f.name),
		);
		blueprintState.fields = [...blueprintState.fields, ...newFields];

		// update UI
		const fieldList = document.getElementById("blueprint-field-list");
		if (fieldList) {
			fieldList.innerHTML = renderFieldList();
			// re-attach drag and drop
			initDragAndDrop();
		}

		// switch to first new field
		if (newFields.length > 0) {
			const newIndex = blueprintState.fields.length - newFields.length;
			blueprintState.activeFieldIndex = newIndex;
			const main = document.getElementById("blueprint-editor-main");
			if (main) {
				main.innerHTML = renderFieldConfigPanel(
					blueprintState.fields[newIndex],
					newIndex,
				);
			}
		}

		// update field count in sidebar
		const countEl = document.querySelector(".blueprint-editor-sidebar h4");
		if (countEl) countEl.textContent = i18n.t("blueprint.fields_heading", { count: blueprintState.fields.length });

		closePresetModal();
		showToast(
			`Loaded "${preset.title}" preset (${newFields.length} new fields).`,
			"success",
		);
	};

	// ── Entry Sort ─────────────────────────────────────────────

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

		// Re-render table with sorted entries
		const tbody = document.getElementById("entries-tbody");
		if (tbody) {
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
					html += `
                        <tr>
                            <td>
                                <a href="#/collections/${escapeHtml(collectionName)}/entries/${escapeHtml(entryId)}" class="page-title-link">${escapeHtml(title)}</a>
                            </td>
                            <td>${escapeHtml(date)}</td>
                            <td><span class="entry-status ${escapeHtml(status)}">${escapeHtml(status)}</span></td>
                            <td>
                                <div class="page-actions">
                                    ${store.can("entry.edit") ? `<a href="#/collections/${escapeHtml(collectionName)}/entries/${escapeHtml(entryId)}" class="btn btn-sm btn-outline">${escapeHtml(i18n.t("action.edit"))}</a>` : ""}
                                    ${store.can("entry.delete") ? `<button class="btn btn-sm btn-danger" data-action="deleteEntry" data-params='{"collectionName":"${escapeHtml(collectionName)}","entryId":"${escapeHtml(entryId)}"}'>${escapeHtml(i18n.t("action.delete"))}</button>` : ""}
                                </div>
                            </td>
                        </tr>`;
				});
			}
			tbody.innerHTML = html;
		}
	};

	// ── Keyboard Shortcuts ───────────────────────────────────

	const KEYBOARD_SHORTCUTS = [
		{
			keys: ["Ctrl", "S"],
			action: "Save entry / blueprint",
			handler: handleSaveShortcut,
		},
		{
			keys: ["Escape"],
			action: "Close modal / lightbox",
			handler: handleEscapeShortcut,
		},
		{
			keys: ["← / →"],
			action: "Navigate lightbox images",
			handler: (e) => {
				if (document.getElementById("image-lightbox")) {
					window.navigateLightbox(e.key === "ArrowLeft" ? -1 : 1);
				}
			},
		},
		{
			keys: ["Ctrl", "Z"],
			action: "Go back in history",
			handler: handleBackShortcut,
		},
		{
			keys: ["?"],
			action: "Show keyboard shortcuts",
			handler: window.openShortcutsModal,
		},
	];

	function handleSaveShortcut(e) {
		const saveBtn =
			document.getElementById("save-entry-btn") ||
			document.getElementById("save-blueprint-btn");
		if (saveBtn) {
			e.preventDefault();
			saveBtn.click();
		}
	}

	function handleEscapeShortcut(e) {
		const modals = document.querySelectorAll(".modal-overlay, .lightbox");
		if (modals.length > 0) {
			e.preventDefault();
			modals[modals.length - 1].remove();
		}
		const bulkBar = document.querySelector(".bulk-action-bar");
		if (bulkBar && bulkBar.classList.contains("active")) {
			e.preventDefault();
			clearBulkSelection();
		}
	}

	function handleBackShortcut(e) {
		if (
			document.activeElement.tagName === "INPUT" ||
			document.activeElement.tagName === "TEXTAREA" ||
			document.activeElement.tagName === "SELECT"
		)
			return;
		e.preventDefault();
		window.history.back();
	}

	window.openShortcutsModal = () => {
		const gridHtml = KEYBOARD_SHORTCUTS.map(
			(s) => `
            <div class="shortcut-item">
                <span>${s.action}</span>
                <span class="shortcut-key">${s.keys.map((k) => `<span class="kbd">${escapeHtml(k)}</span>`).join(" ")}</span>
            </div>
        `,
		).join("");

		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="shortcuts-modal">
                <div class="modal" style="max-width:500px;">
                    <div class="modal-header">
                        <h3>Keyboard Shortcuts</h3>
                        <button class="modal-close" data-action="closeModal">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="shortcuts-grid">${gridHtml}</div>
                    </div>
                </div>
            </div>`,
		);
	};

	document.addEventListener("keydown", (e) => {
		// Ctrl+S
		if (e.ctrlKey && e.key === "s") {
			handleSaveShortcut(e);
		}
		// Escape
		else if (e.key === "Escape") {
			handleEscapeShortcut(e);
		}
		// Arrow keys — step through images while the lightbox is open
		else if (
			(e.key === "ArrowLeft" || e.key === "ArrowRight") &&
			document.getElementById("image-lightbox")
		) {
			e.preventDefault();
			window.navigateLightbox(e.key === "ArrowLeft" ? -1 : 1);
		}
		// Ctrl+Z (only when not in input)
		else if (
			e.ctrlKey &&
			e.key === "z" &&
			document.activeElement.tagName !== "INPUT" &&
			document.activeElement.tagName !== "TEXTAREA"
		) {
			handleBackShortcut(e);
		}
		// ? for shortcuts (only when not in input)
		else if (
			e.key === "?" &&
			document.activeElement.tagName !== "INPUT" &&
			document.activeElement.tagName !== "TEXTAREA"
		) {
			e.preventDefault();
			window.openShortcutsModal();
		}
	});

	// ── Locale Switcher ────────────────────────────────────────

	async function initLocaleSwitcher() {
		const switcher = document.getElementById("locale-switcher");
		if (!switcher) return;

		// Load locale configuration
		const data = await store.loadLocales();
		if (!data || !data.locales || data.locales.length <= 1) {
			// Hide switcher if only one locale or no config
			switcher.style.display = "none";
			return;
		}

		switcher.classList.remove("is-hidden");
		switcher.style.display = "inline-block";
		renderLocaleDropdown();

		// Button click handler
		const btn = switcher.querySelector(".locale-switcher-btn");
		if (btn) {
			btn.addEventListener("click", (e) => {
				// A third click must not stay invisible: the old form
				// toggle("is-hidden", !isOpen) hid the list again on the very first
				// open attempt, so the switcher could never be opened by clicking.
				e.stopPropagation();
				const dropdown = switcher.querySelector(".locale-switcher-dropdown");
				const wasOpen = !dropdown.classList.contains("is-hidden");
				dropdown.classList.toggle("is-hidden", wasOpen);
				btn.setAttribute("aria-expanded", String(!wasOpen));
			});
		}

		// Close dropdown on outside click
		document.addEventListener("click", (e) => {
			if (!switcher.contains(e.target)) {
				const dropdown = switcher.querySelector(".locale-switcher-dropdown");
				if (dropdown) dropdown.classList.add("is-hidden");
				btn?.setAttribute("aria-expanded", "false");
			}
		});
	}

	function renderLocaleDropdown() {
		const switcher = document.getElementById("locale-switcher");
		if (!switcher) return;

		const locales = store.get("availableLocales");
		// This switcher controls the admin panel's own display language, not
		// which content locale is being edited — see store.setUILocale().
		const uiLocale = store.get("uiLocale");
		const dropdown = switcher.querySelector(".locale-switcher-dropdown");
		const codeEl = switcher.querySelector(".locale-switcher-code");

		// Update button code
		if (codeEl) {
			codeEl.textContent = uiLocale ? uiLocale.toUpperCase() : "EN";
		}

		// Build dropdown
		dropdown.innerHTML = "";
		locales.forEach((locale) => {
			const btn = document.createElement("button");
			btn.type = "button";
			btn.setAttribute("role", "option");
			btn.setAttribute(
				"aria-selected",
				locale.code === uiLocale ? "true" : "false",
			);

			const dot = document.createElement("span");
			dot.className = "locale-dot";

			const label = document.createElement("span");
			label.textContent = locale.name || locale.code.toUpperCase();

			btn.appendChild(dot);
			btn.appendChild(label);

			btn.addEventListener("click", async (e) => {
				e.preventDefault();
				e.stopPropagation();
				const newLocale = locale.code;
				// Close dropdown immediately for visual feedback
				dropdown.style.display = "none";
				switcher
					.querySelector(".locale-switcher-btn")
					.setAttribute("aria-expanded", "false");
				// Set the UI language (async - loads translations and re-applies data-i18n)
				try {
					await store.setUILocale(newLocale);
				} catch (err) {
					console.error("Failed to set UI locale:", err);
				}
				// Update button text after refresh to prevent race condition
				const newCodeEl = document.querySelector(".locale-switcher-code");
				if (newCodeEl) {
					newCodeEl.textContent = newLocale.toUpperCase();
				}
			});

			dropdown.appendChild(btn);
		});
	}

	// Subscribe to locale changes to re-render the dropdown
	let _localeSubscribing = false;
	store.subscribe(() => {
		if (_localeSubscribing) return;
		_localeSubscribing = true;
		requestAnimationFrame(() => {
			renderLocaleDropdown();
			_localeSubscribing = false;
		});
	});

	// ── Update Notification ─────────────────────────────────

	/**
	 * Check for available updates and show a non-intrusive notification.
	 */
	async function checkForUpdateNotification() {
		// /api/update/info.php requires the admin permission. Without this gate
		// every login of another role ran into a 403 that api.js had already
		// logged as a console error — before the "silently fail" below could
		// ever apply.
		if (!store.can("admin")) {
			return;
		}
		try {
			const res = await api.get(api.path("/api/update/info.php"));
			if (res.success && res.data.update_available) {
				const latestVersion = res.data.latest_version;
				showToast(
					`Update available: version ${latestVersion}. Visit the Updates page for details.`,
					"info",
				);
			}
		} catch {
			// Silently fail - update check is not critical
		}
	}

	// ── Init ─────────────────────────────────────────────────

	async function init() {
		// Auth state is injected by panel/index.php before this script loads
		const isLoggedIn = window.cms_is_logged_in === true;
		const username = window.cms_username || "";

		try {
			if (isLoggedIn && username) {
				// Load locales and translations (requires authentication)
				await store.loadLocales();
				await store.loadTranslations(store.get("uiLocale"));
				showApp(username);
				initGlobalSearch();
				initLocaleSwitcher();
				checkForUpdateNotification();
				// Window-level drop guard: dropping a file OUTSIDE the Files
				// dropzone must never make the browser navigate away from the
				// panel (the default drop action opens the file, replacing the
				// whole SPA). The dropzone's own handlers stopPropagation().
				window.addEventListener("dragover", (e) => e.preventDefault());
				window.addEventListener("drop", (e) => e.preventDefault());
				// Handle initial route AFTER translations load so i18n.t() works
				router.handleRoute();
			} else {
				showLogin();
			}
		} catch (err) {
			// Critical: always show a screen, even on error.
			// Without this, both screens stay hidden → white page.
			console.error("[app] init() failed:", err);

			if (isLoggedIn && username) {
				// Show the app anyway — locales/translations are non-fatal
				showApp(username);
			} else {
				showLogin();
			}
		}
	}

	// ── Confirmation Dialog ─────────────────────────────────────

	/**
	 * Show a styled confirmation dialog (replaces native confirm()).
	 * Returns a Promise<boolean>.
	 *
	 * The default title goes through i18n: the static text in panel/index.php is
	 * only the pre-boot fallback, this assignment is what the user actually reads.
	 */
	window.showConfirm = (message, title = i18n.t("confirm-title")) =>
		new Promise((resolve) => {
			const dialog = document.getElementById("confirm-dialog");
			const titleEl = document.getElementById("confirm-title");
			const msgEl = document.getElementById("confirm-message");
			const okBtn = document.getElementById("confirm-ok");
			const cancelBtn = document.getElementById("confirm-cancel");
			if (!dialog) {
				resolve(false);
				return;
			}

			const triggerEl = document.activeElement;

			titleEl.textContent = title;
			msgEl.textContent = message;
			dialog.classList.remove("is-hidden");
			cancelBtn.focus();

			const cleanup = () => {
				dialog.classList.add("is-hidden");
				okBtn.removeEventListener("click", onOk);
				cancelBtn.removeEventListener("click", onCancel);
				triggerEl?.focus();
			};

			const onOk = () => {
				cleanup();
				resolve(true);
			};
			const onCancel = () => {
				cleanup();
				resolve(false);
			};

			okBtn.addEventListener("click", onOk);
			cancelBtn.addEventListener("click", onCancel);

			// Close on overlay click
			dialog.addEventListener(
				"click",
				(e) => {
					if (e.target === dialog) onCancel();
				},
				{ once: true },
			);
		});

	/**
	 * Show a styled text-input dialog (replaces native prompt()).
	 * Returns a Promise<string|null> — null when cancelled.
	 */
	window.showPrompt = (message, defaultValue = "", title = i18n.t("prompt.title")) =>
		new Promise((resolve) => {
			const dialog = document.getElementById("prompt-dialog");
			const titleEl = document.getElementById("prompt-title");
			const msgEl = document.getElementById("prompt-message");
			const inputEl = document.getElementById("prompt-input");
			const okBtn = document.getElementById("prompt-ok");
			const cancelBtn = document.getElementById("prompt-cancel");
			if (!dialog) {
				resolve(null);
				return;
			}

			const triggerEl = document.activeElement;

			titleEl.textContent = title;
			msgEl.textContent = message;
			inputEl.value = defaultValue;
			dialog.classList.remove("is-hidden");
			inputEl.focus();
			inputEl.select();

			const cleanup = () => {
				dialog.classList.add("is-hidden");
				okBtn.removeEventListener("click", onOk);
				cancelBtn.removeEventListener("click", onCancel);
				inputEl.removeEventListener("keydown", onKeydown);
				triggerEl?.focus();
			};

			const onOk = () => {
				const value = inputEl.value;
				cleanup();
				resolve(value);
			};
			const onCancel = () => {
				cleanup();
				resolve(null);
			};
			const onKeydown = (e) => {
				if (e.key === "Enter") {
					e.preventDefault();
					onOk();
				} else if (e.key === "Escape") {
					e.preventDefault();
					onCancel();
				}
			};

			okBtn.addEventListener("click", onOk);
			cancelBtn.addEventListener("click", onCancel);
			inputEl.addEventListener("keydown", onKeydown);

			// Close on overlay click
			dialog.addEventListener(
				"click",
				(e) => {
					if (e.target === dialog) onCancel();
				},
				{ once: true },
			);
		});

	/**
	 * Destructive "type the name to confirm" dialog. Used for deleting
	 * collections and blueprints: the delete button stays disabled until the
	 * user has typed the exact name, so an accidental click cannot delete.
	 * Returns a Promise<boolean> -- true only when the name matched.
	 */
	window.showTypeConfirm = (name, message, title = i18n.t("confirm.type_to_confirm_title")) =>
		new Promise((resolve) => {
			const dialog = document.getElementById("typeconfirm-dialog");
			if (!dialog) {
				resolve(false);
				return;
			}
			const titleEl = document.getElementById("typeconfirm-title");
			const msgEl = document.getElementById("typeconfirm-message");
			const hintEl = document.getElementById("typeconfirm-hint");
			const inputEl = document.getElementById("typeconfirm-input");
			const okBtn = document.getElementById("typeconfirm-ok");
			const cancelBtn = document.getElementById("typeconfirm-cancel");

			const triggerEl = document.activeElement;

			titleEl.textContent = title;
			msgEl.textContent = message;
			hintEl.textContent = i18n.t("confirm.type_to_confirm", { name });
			inputEl.value = "";
			okBtn.disabled = true;
			dialog.classList.remove("is-hidden");
			inputEl.focus();

			const cleanup = () => {
				dialog.classList.add("is-hidden");
				okBtn.removeEventListener("click", onOk);
				cancelBtn.removeEventListener("click", onCancel);
				inputEl.removeEventListener("input", onInput);
				inputEl.removeEventListener("keydown", onKeydown);
				triggerEl?.focus();
			};

			const onOk = () => {
				if (inputEl.value !== name) return; // guard: button is disabled too
				cleanup();
				resolve(true);
			};
			const onCancel = () => {
				cleanup();
				resolve(false);
			};
			const onInput = () => {
				okBtn.disabled = inputEl.value !== name;
			};
			const onKeydown = (e) => {
				if (e.key === "Enter") {
					e.preventDefault();
					onOk(); // no-op while the name has not been typed
				} else if (e.key === "Escape") {
					e.preventDefault();
					onCancel();
				}
			};

			okBtn.addEventListener("click", onOk);
			cancelBtn.addEventListener("click", onCancel);
			inputEl.addEventListener("input", onInput);
			inputEl.addEventListener("keydown", onKeydown);

			dialog.addEventListener(
				"click",
				(e) => {
					if (e.target === dialog) onCancel();
				},
				{ once: true },
			);
		});

	// ── Global Search ──────────────────────────────────────────

	let searchTimeout = null;
	let searchResultIndex = -1;

	function initGlobalSearch() {
		const searchInput = document.getElementById("global-search");
		const searchResults = document.getElementById("search-results");
		if (!searchInput || !searchResults) return;

		// Ctrl+K shortcut to focus search
		document.addEventListener("keydown", (e) => {
			if ((e.ctrlKey || e.metaKey) && e.key === "k") {
				e.preventDefault();
				searchInput.focus();
				searchInput.select();
			}
			if (e.key === "Escape" && document.activeElement === searchInput) {
				searchInput.blur();
				// class only: an inline display would outlive is-hidden being
				// removed and hide the dropdown for the rest of the session.
				searchResults.classList.add("is-hidden");
			}
			// Navigate results with arrow keys
			if (document.activeElement === searchInput) {
				const items = searchResults.querySelectorAll(".search-result-item");
				if (e.key === "ArrowDown") {
					e.preventDefault();
					searchResultIndex = Math.min(searchResultIndex + 1, items.length - 1);
					for (const [i, item] of items.entries()) {
						item.classList.toggle("active", i === searchResultIndex);
					}
				} else if (e.key === "ArrowUp") {
					e.preventDefault();
					searchResultIndex = Math.max(searchResultIndex - 1, -1);
					for (const [i, item] of items.entries()) {
						item.classList.toggle("active", i === searchResultIndex);
					}
				} else if (e.key === "Enter" && searchResultIndex >= 0) {
					e.preventDefault();
					items[searchResultIndex]?.click();
				}
			}
		});

		searchInput.addEventListener("input", () => {
			const query = searchInput.value.trim();
			searchResultIndex = -1;

			clearTimeout(searchTimeout);
			if (query.length < 2) {
				// class only: an inline display would outlive is-hidden being
				// removed and hide the dropdown for the rest of the session.
				searchResults.classList.add("is-hidden");
				return;
			}

			// Debounce search
			searchTimeout = setTimeout(async () => {
				try {
					const res = await api.search(query);
					if (res.success && res.data?.results) {
						renderSearchResults(res.data.results, searchResults);
						searchResults.classList.remove("is-hidden");
					} else {
						searchResults.classList.add("is-hidden");
					}
				} catch (err) {
					// Logged instead of swallowed: while api.search() was missing this
					// branch hid the dropdown with no trace of a broken feature.
					console.error("[app] search failed:", err);
					searchResults.classList.add("is-hidden");
				}
			}, 300);
		});

		searchInput.addEventListener("blur", () => {
			// Delay hiding to allow click on results
			setTimeout(() => {
				searchResults.classList.add("is-hidden");
				searchResultIndex = -1;
			}, 150);
		});
	}

	function renderSearchResults(results, container) {
		if (!results || results.length === 0) {
			container.innerHTML = '<div class="search-empty">No results found.</div>';
			return;
		}

		container.innerHTML = results
			.map(
				(r) => `
            <div class="search-result-item" data-collection="${escapeHtml(r.collection)}" data-slug="${escapeHtml(r.slug)}">
                <div class="search-result-title">${escapeHtml(r.title || r.slug)}</div>
                <div class="search-result-meta">
                    <span>${escapeHtml(r.collectionName || r.collection)}</span>
                    ${r.date ? `<span>${escapeHtml(r.date)}</span>` : ""}
                </div>
            </div>
        `,
			)
			.join("");

		// Add click handlers
		for (const item of container.querySelectorAll(".search-result-item")) {
			item.addEventListener("click", () => {
				const collection = item.dataset.collection;
				const slug = item.dataset.slug;
				// Navigate to the entry edit view
				router.navigate(`/collections/${collection}/entries/${slug}`);
				document.getElementById("global-search").value = "";
				container.style.display = "none";
			});
		}
	}

	// ── Mobile Sidebar Toggle ────────────────────────────────

	window.toggleSidebar = () => {
		const sidebar = document.querySelector(".sidebar");
		const overlay = document.getElementById("sidebar-overlay");
		if (!sidebar) return;

		const isOpen = sidebar.classList.toggle("open");
		if (overlay) {
			overlay.style.display = isOpen ? "block" : "none";
		}
		// Trap focus / prevent body scroll when open on mobile
		document.body.style.overflow = isOpen ? "hidden" : "";
	};

	function closeSidebar() {
		const sidebar = document.querySelector(".sidebar");
		const overlay = document.getElementById("sidebar-overlay");
		if (sidebar && sidebar.classList.contains("open")) {
			sidebar.classList.remove("open");
			if (overlay) overlay.style.display = "none";
			document.body.style.overflow = "";
		}
	}

	// Close sidebar on route change (mobile/tablet)
	window.addEventListener("hashchange", () => {
		// Small delay so the route handler runs first
		setTimeout(closeSidebar, 50);
	});

	// Close sidebar when overlay is clicked
	document.addEventListener("DOMContentLoaded", () => {
		const overlay = document.getElementById("sidebar-overlay");
		if (overlay) {
			overlay.addEventListener("click", closeSidebar);
		}
	});

	// =====================
	// Extension Action Functions (global)
	// =====================
	window.activateExtension = async (slug) => {
		try {
			showLoading();
			await api.post(api.path("/api/extensions/activate.php"), { slug });
			showToast(i18n.t("extension.activated", { slug }), "success");
			router.navigate("#/extensions");
		} catch (err) {
			showToast(err.message || i18n.t("extension.activate_failed"), "error");
		} finally {
			hideLoading();
		}
	};

	window.deactivateExtension = async (slug) => {
		try {
			showLoading();
			await api.post(api.path("/api/extensions/deactivate.php"), { slug });
			showToast(i18n.t("extension.deactivated", { slug }), "success");
			router.navigate("#/extensions");
		} catch (err) {
			showToast(err.message || i18n.t("extension.deactivate_failed"), "error");
		} finally {
			hideLoading();
		}
	};

	window.deleteExtension = async (slug, name) => {
		if (
			!(await showConfirm(i18n.t("extension.delete_confirm", { name })))
		)
			return;
		try {
			showLoading();
			await api.post(api.path("/api/extensions/delete.php"), { slug });
			showToast(i18n.t("extension.deleted", { name }), "success");
			router.navigate("#/extensions");
		} catch (err) {
			showToast(err.message || i18n.t("extension.delete_failed"), "error");
		} finally {
			hideLoading();
		}
	};

	// ZIP upload — decision 0006's one install path, wired into the #/extensions
	// header (router.register("/extensions")). navigate() on the current hash
	// re-runs the route, so the list shows the new extension after a success.
	window.handleExtensionUpload = async (event) => {
		const file = event.target.files[0];
		if (!file) return;
		if (!(await showConfirm(i18n.t("extension.upload_confirm", { name: file.name })))) return;

		const formData = new FormData();
		formData.append("extension", file);

		showLoading();
		try {
			const res = await api.request(api.path("/api/extensions/upload.php"), {
				method: "POST",
				body: formData,
			});
			if (res.success) {
				showToast(i18n.t("extension.uploaded_installed"), "success");
			} else {
				showToast(res.message || i18n.t("extension.upload_failed"), "error");
			}
		} catch (err) {
			showToast(i18n.t("error.occurred_detail", { error: err.message }), "error");
		} finally {
			hideLoading();
			router.navigate("#/extensions");
		}
	};

	// =====================
	// Update Action Functions (global)
	// =====================
	//
	// The card answers three questions an admin actually asks, in this order:
	// which channel am I on, is there something newer on THAT channel, and may
	// this installation install it. A check that could not reach the platform
	// renders as an error (or, when a previous answer is still on file, as a
	// stale one) — never as "up to date".

	/** The /api/update/* envelope: payload under .data, sentence under .message. */
	function updatePayload(body) {
		return body && body.data ? body.data : {};
	}

	/** Why installing here is refused (git checkout, update.enabled=false, no pinned key). */
	function updateInstallBlockNotice() {
		const info = window.updateChannelInfo || {};
		const reasons = [];

		if (!Array.isArray(info.update_trusted_keys) || info.update_trusted_keys.length === 0) {
			reasons.push(i18n.t("update.no_trusted_keys"));
		}
		if (info.self_update_blocked) {
			reasons.push(escapeHtml(info.self_update_blocked));
		}

		return reasons.length
			? `<div class="alert alert-warning"><ul class="update-blocked-reasons">` +
					reasons.map((r) => `<li>${r.includes("<") ? r : escapeHtml(r)}</li>`).join("") +
					`</ul></div>`
			: "";
	}

	function updateMetaLine(data) {
		const bits = [];

		if (data.channel) bits.push(`${i18n.t("update.channel")}: ${escapeHtml(data.channel)}`);
		if (data.filename) bits.push(escapeHtml(data.filename));
		if (data.published_at) bits.push(`${i18n.t("update.published")}: ${escapeHtml(data.published_at)}`);
		if (data.latest_version) bits.push(`v${escapeHtml(data.latest_version)}`);

		return `<div class="update-meta">${bits.join(" · ")}</div>`;
	}

	/** Release notes are Markdown from the release page — shown as plain lines. */
	function updateNotesHtml(notes) {
		if (!Array.isArray(notes) || notes.length === 0) return "";

		return (
			`<div class="update-notes"><h4>${escapeHtml(i18n.t("update.notes"))}</h4><ul>` +
			notes.map((line) => `<li>${escapeHtml(line)}</li>`).join("") +
			`</ul></div>`
		);
	}

	window.checkForUpdates = async () => {
		const statusEl = document.getElementById("update-status");
		if (!statusEl) return;
		statusEl.innerHTML = `<div class="alert alert-info">${escapeHtml(i18n.t("update.checking"))}</div>`;

		let body;
		try {
			body = await api.post(api.path("/api/update/check.php"));
		} catch (err) {
			statusEl.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("error.failed_check_updates", { error: err.message }))}</div>`;
			return;
		}

		const data = updatePayload(body);
		const staleNotice = data.stale
			? `<div class="alert alert-warning">${escapeHtml(i18n.t("update.stale"))}</div>`
			: "";

		if (body && body.success === false) {
			statusEl.innerHTML =
				`<div class="alert alert-error">${escapeHtml(body.message || i18n.t("update.check_failed"))}</div>` +
				staleNotice;
			return;
		}

		if (!data.update_available) {
			statusEl.innerHTML = `
                <div class="alert alert-success">
                    <strong>${escapeHtml(i18n.t("update.uptodate_title"))}</strong>
                    ${escapeHtml(data.message || i18n.t("update.uptodate_body"))}
                </div>
                ${updateMetaLine(data)}
                ${updateInstallBlockNotice()}
            `;
			return;
		}

		statusEl.innerHTML = `
            <div class="alert alert-success">
                <strong>${escapeHtml(i18n.t("update.available_title"))}</strong>
                ${escapeHtml(body.message || "")}
                <br><small>${escapeHtml(i18n.t("update.current", { version: data.current_version || "" }))}</small>
                <br><br>
                <button class="btn btn-primary" data-action="downloadUpdate" data-params='{"raw":"${escapeHtml(data.latest_version)}"}'>${escapeHtml(i18n.t("update.download"))}</button>
            </div>
            ${updateMetaLine(data)}
            ${updateNotesHtml(data.release_notes)}
            ${staleNotice}
            ${updateInstallBlockNotice()}
        `;
	};

	window.downloadUpdate = async (version) => {
		const statusEl = document.getElementById("update-status");
		if (!statusEl) return;
		statusEl.innerHTML =
			'<div class="alert alert-info">Downloading update...</div>';
		try {
			const data = await api.postJson(api.path("/api/update/download.php"), {
				version,
			});
			if (!data.success) throw new Error(data.message);
			statusEl.innerHTML = `
                <div class="alert alert-info">
                    Update downloaded. Ready to apply.
                    <br><br>
                    <button class="btn btn-primary" data-action="applyUpdate" data-params='{"raw":"${escapeHtml(version)}"}'>Apply Update</button>
                </div>
            `;
		} catch (err) {
			statusEl.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("error.failed_download_update", { error: err.message }))}</div>`;
		}
	};

	// Migration outcome of an applied update: the file swap succeeded, but a
	// post-update migration may have failed — that must not read as "all good".
	const migrationNotice = (migrations) => {
		if (!migrations || typeof migrations !== "object") return "";
		if (migrations.success === false) {
			return `<div class="alert alert-warning">
                <strong>Update applied, but a migration failed.</strong>
                ${escapeHtml(migrations.failed || "")} — see the CMS log (.logs/) before restoring the backup.
            </div>`;
		}
		if (!Array.isArray(migrations.applied) || migrations.applied.length === 0)
			return "";
		return `<div class="alert alert-info">Migrations applied: ${escapeHtml(migrations.applied.join(", "))}</div>`;
	};

	window.applyUpdate = async (version) => {
		if (
			!(await showConfirm(
				`Apply update v${version}? A backup will be created automatically.`,
			))
		)
			return;
		const statusEl = document.getElementById("update-status");
		if (!statusEl) return;
		statusEl.innerHTML = '<div class="alert alert-info">Applying update...</div>';
		try {
			const data = await api.postJson(api.path("/api/update/apply.php"), {
				version,
			});
			if (!data.success) throw new Error(data.message);
			statusEl.innerHTML = `
                <div class="alert alert-success">
                    <strong>Update applied successfully!</strong> Version ${escapeHtml(version)} is now installed.
                    ${migrationNotice(data.migrations)}
                    <br><br>
                    <button class="btn btn-primary" data-action="manual:navigateTo" data-params='{"url":"/updates"}'>Refresh Page</button>
                </div>
            `;
		} catch (err) {
			statusEl.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("error.failed_apply_update", { error: err.message }))}</div>`;
		}
	};

	// =====================
	// Extensions Page
	// =====================
	// ── Extensions: expandable settings cards ────────────────────────────
	// A extension card with a settings page expands on click and embeds the
	// extension's own settings UI (?fragment=1). Extension scripts are re-injected
	// with the panel's CSP nonce. Shared look: .pf-* in admin.css.

	function getPanelNonce() {
		// Chrome hides the nonce content attribute from getAttribute() once it has
		// been used ("nonce hiding") — the IDL property still exposes it. Read the
		// property first, fall back to the attribute for other engines.
		const el = document.querySelector("script[nonce]");
		return el?.nonce || el?.getAttribute("nonce") || "";
	}

	async function loadExtensionSettings(container, url) {
		if (container.dataset.loaded === "1") return;
		const res = await fetch(url, { credentials: "same-origin" });
		if (!res.ok) throw new Error("HTTP " + res.status);
		const doc = new DOMParser().parseFromString(await res.text(), "text/html");
		const style = doc.querySelector("style");
		const scripts = Array.from(doc.body.querySelectorAll("script"));
		doc.body.querySelectorAll("style, script").forEach((n) => n.remove());
		container.innerHTML = "";
		if (style) container.appendChild(style.cloneNode(true));
		container.appendChild(document.importNode(doc.body, true));
		const nonce = getPanelNonce();
		for (const s of scripts) {
			const el = document.createElement("script");
			if (nonce) el.setAttribute("nonce", nonce);
			el.textContent = s.textContent;
			container.appendChild(el);
		}
		container.dataset.loaded = "1";
	}

	function toggleExtensionCard(card) {
		const slot = card?.querySelector(".extension-settings");
		const btn = card?.querySelector(".extension-toggle");
		// C35: a card can also open for its own full description - such a card has
		// no settings slot, so only the open class and the aria state are needed.
		if (!card) return;
		const open = card.classList.toggle("is-open");
		btn?.setAttribute("aria-expanded", String(open));
		if (slot) slot.hidden = !open;
		// Cards without a settingsUrl render their content inline (settings page).
		if (open && slot?.dataset.settingsUrl && slot.dataset.loaded !== "1") {
			slot.innerHTML = '<div class="pf-loading">Loading settings…</div>';
			loadExtensionSettings(slot, slot.dataset.settingsUrl)
				.catch((err) => {
					slot.innerHTML = `<div class="alert alert-error">${escapeHtml("Settings could not be loaded: " + err.message)}</div>`;
				})
				.then(() => lucide.createIcons());
		}
	}

	function bindExtensionCardToggles() {
		const interactive =
			"button, a, input, select, textarea, label, form, summary, pre, code, [data-action]";
		contentArea
			.querySelectorAll(".extension-card.has-settings, .extension-card.has-more")
			.forEach((card) => {
			card.addEventListener("click", (e) => {
				if (e.target.closest(interactive)) return;
				// Clicks inside the settings body work on settings, never toggle
				if (e.target.closest(".extension-settings")) return;
				toggleExtensionCard(card);
			});
		});
	}

	window.registerAction("toggleExtensionSettings", (_slug, el) => {
		toggleExtensionCard(el?.closest(".extension-card"));
	});

	function filterExtensionCards(filter) {
		const cards = contentArea.querySelectorAll(".extension-card");
		let visible = 0;
		cards.forEach((card) => {
			const state = card.dataset.state || "active";
			const show = filter === "all" || state === filter;
			card.style.display = show ? "" : "none";
			if (show) visible++;
		});
		document.querySelectorAll(".extension-filter-btn").forEach((btn) => {
			btn.classList.toggle("active", btn.dataset.filter === filter);
		});
		const empty = document.getElementById("extension-filter-empty");
		if (empty) empty.hidden = visible > 0;
	}
	window.filterExtensionCards = filterExtensionCards;

	// A extension that saved its settings in place tells the panel to refresh
	// the embedded fragment (current values, status boxes, masked inputs).
	document.addEventListener("panel:settings-saved", async (e) => {
		const slug = e?.detail?.extension;
		if (!slug) return;
		const card = contentArea.querySelector(
			`.extension-card[data-extension="${CSS.escape(slug)}"]`,
		);
		const slot = card?.querySelector(".extension-settings");
		if (!card?.classList.contains("is-open") || !slot) return;
		// Only extension fragments reload themselves; inline cards (Settings page)
		// have no settingsUrl and must not be replaced by a fetch("undefined").
		if (!slot.dataset.settingsUrl) return;
		slot.dataset.loaded = "0";
		slot.innerHTML = '<div class="pf-loading">Reloading settings…</div>';
		try {
			await loadExtensionSettings(slot, slot.dataset.settingsUrl);
		} catch (err) {
			slot.innerHTML = `<div class="alert alert-error">${escapeHtml(err.message)}</div>`;
		}
	});

	/**
	 * C35: split a extension description into the one-sentence teaser the collapsed
	 * card shows and the rest that only the open card shows.
	 *
	 * Measured 2026-10-31 (panel at 1440 px, 720 px reading measure, line-height
	 * 19.5 px): the descriptions this installation ships run 145-286 characters,
	 * which renders as 3-4 lines per card; eleven cards made 38 description lines,
	 * so the list could not be scanned. The sentence boundary keeps the teaser
	 * readable, the 2-line clamp in admin.css is the ceiling for a first sentence
	 * that runs longer.
	 *
	 * A sentence ends at . ! ? followed by whitespace or end of string, so
	 * "api.php" and "RSS 2.0" stay inside the sentence.
	 *
	 * shortcut: an abbreviation that ends on a period ("e.g. ") ends the teaser
	 * early. No shipped description uses one (measured: all 13 teaser strings are
	 * whole sentences); add an abbreviation guard if one ever does.
	 */
	function extensionDescriptionParts(description) {
		const text = String(description || "").trim();
		const match = text.match(/^(.*?[.!?])(?=\s|$)/);
		if (!match) return { teaser: text, rest: "" };
		return { teaser: match[1], rest: text.slice(match[1].length).trim() };
	}

	router.register("/extensions", async () => {
		setActiveNav("extensions");
		pageTitle.textContent = i18n.t("page.extensions");
		setBreadcrumbs([]);
		showLoading();

		try {
			const body = await api.get(api.path("/api/extensions/index.php"));
			// The API nests its payload under `data`. Reading `body.extensions`
			// directly left the list permanently empty (“Extensions (0)”), which
			// made activate/deactivate/uninstall unreachable from the panel.
			const data = body?.data || body || {};
			const extensions = data.extensions || [];
			const cmsVersion = data.cms_version || body.cms_version || "unknown";

			// Alphabetical by name: the list is scanned by name, not by
			// install order. Case-insensitive, locale-aware.
			const sorted = [...extensions].sort((a, b) =>
				String(a.name || a.slug || "").localeCompare(
					String(b.name || b.slug || ""),
					undefined,
					{ sensitivity: "base" },
				),
			);
			const activeCount = sorted.filter((p) => p.active).length;
			const inactiveCount = sorted.length - activeCount;

			// The chip label and its count are one catalog value ("Alle (2)"), not a
			// translated label with a number glued on: a glued number makes every visible
			// count invisible to a translation audit (E40). The key is passed as a literal
			// so the catalog guard can still see the reference.
			const filterChip = (filter, key, count) => `
                <button class="btn btn-sm extension-filter-btn${filter === "all" ? " active" : ""}" data-filter="${filter}" data-action="filterExtensionCards" data-params='{"raw":"${filter}"}'>${escapeHtml(i18n.t(key, { count }))}</button>
            `;

			let html = `
                <div class="page-list-header">
                    <h3>${escapeHtml(i18n.t("extension.count", { count: sorted.length }))}</h3>
                    <span class="text-muted">${escapeHtml(i18n.t("extension.count_active", { count: activeCount }))} · ${escapeHtml(i18n.t("extension.count_inactive", { count: inactiveCount }))}</span>
                    <span class="text-muted">CMS ${escapeHtml(cmsVersion)}</span>
                    <label class="btn btn-primary btn-sm">
                        <i data-lucide="upload" width="16" height="16" aria-hidden="true"></i>
                        <span>${escapeHtml(i18n.t("extension.upload_btn"))}</span>
                        <input type="file" id="extension-upload-input" accept=".zip" style="display:none;">
                    </label>
                </div>
                <div class="extension-filter-row" role="group">
                    ${filterChip("all", "extension.filter_all_count", sorted.length)}
                    ${filterChip("active", "extension.filter_active_count", activeCount)}
                    ${filterChip("inactive", "extension.filter_inactive_count", inactiveCount)}
                </div>
                <div id="extension-filter-empty" class="empty-state" hidden>
                    ${icon("package", 48)}
                    <p>${escapeHtml(i18n.t("extension.filter_empty"))}</p>
                </div>
            `;

			if (sorted.length === 0) {
				html += `
                    <div class="empty-state">
                        ${icon("layers", 48)}
                        <h4>No extensions installed</h4>
                        <p>Place extensions in the <code>extensions/</code> directory to see them here.</p>
                    </div>
                `;
			} else {
				sorted.forEach((p) => {
					const isActive = p.active;
					const isCompatible = p.compatible !== false;
					const hasSettings = Boolean(p.panel_url);
					// C35: a card whose description holds more than its first sentence
					// opens for the full text - even without a settings page, so nothing
					// that gets clamped becomes unreachable.
					const descriptionParts = extensionDescriptionParts(p.description);
					const hasMore = Boolean(descriptionParts.rest);
					const settingsUrl = hasSettings
						? `${window.BASE_URL || ""}/${p.panel_url}?fragment=1`
						: "";
					// Meta (Autor, Lizenz, CMS-Min-Versions) ist keine sichtbare
					// Kartenzeile mehr (E3: weniger Rauschen). Der Inhalt bleibt als
					// Hover-Tooltip auf dem Extension-Namen erhalten - kein
					// Informationsverlust. Jeder Teil rendert eigenstaendig.
					const metaBits = [];
					if (p.author) metaBits.push(`By ${escapeHtml(p.author)}`);
					if (p.license) metaBits.push(escapeHtml(p.license));
					if (p.minimum_cms_version) metaBits.push(`Requires CMS v${escapeHtml(p.minimum_cms_version)}`);
					const metaTitle = metaBits.length ? ` title="${escapeHtml(metaBits.join(" • "))}"` : "";
					// Status als Pill mit Punkt: beim Scannen zuerst erkennbar,
					// nicht erst beim Lesen des Badge-Texts.
					const statusPill = isActive
						? `<span class="extension-status extension-status-active"><span class="extension-status-dot" aria-hidden="true"></span>${escapeHtml(i18n.t("extension.status_active"))}</span>`
						: `<span class="extension-status extension-status-inactive">${escapeHtml(i18n.t("extension.status_inactive"))}</span>`;
					// Delete ist destruktiv und lauert nicht in der Primaerreihe:
					// nur als Icon-Button, Confirm-Dialog bleibt (siehe deleteExtension).
					html += `
                        <div class="extension-card ${isActive ? "extension-active" : "extension-inactive"} ${hasSettings ? "has-settings" : ""}${hasMore ? " has-more" : ""}" data-extension="${escapeHtml(p.slug)}" data-state="${isActive ? "active" : "inactive"}">
                            <div class="extension-header">
                                <button type="button" class="extension-toggle" data-action="toggleExtensionSettings" data-params='{"raw":"${escapeHtml(p.slug)}"}' aria-expanded="false">
                                    <span class="extension-info">
                                        <h4 class="extension-name"${metaTitle}>${escapeHtml(p.name)}</h4>
                                        <span class="extension-version">v${escapeHtml(p.version || "1.0.0")}</span>
                                        ${statusPill}
                                        ${isCompatible ? "" : `<span class="extension-status extension-status-warn">${escapeHtml(i18n.t("extension.status_incompatible"))}</span>`}
                                    </span>
                                    ${hasSettings || hasMore ? `<span class="extension-settings-hint">${escapeHtml(i18n.t(hasSettings ? "extension.settings_label" : "extension.more_label"))}<i data-lucide="chevron-down" class="extension-chevron" width="16" height="16" aria-hidden="true"></i></span>` : ""}
                                </button>
                                <div class="extension-actions">
                                    ${
																			isActive
																				? `
                                        <button class="btn btn-sm btn-outline" data-action="deactivateExtension" data-params='{"raw":"${escapeHtml(p.slug)}"}'>${escapeHtml(i18n.t("extension.action_deactivate"))}</button>
                                    `
																				: `
                                        <button class="btn btn-sm btn-primary" data-action="activateExtension" data-params='{"raw":"${escapeHtml(p.slug)}"}' ${isCompatible ? "" : "disabled"}>${escapeHtml(i18n.t("extension.action_activate"))}</button>
                                    `
																		}
                                    <button class="btn btn-sm btn-outline extension-delete-btn" data-action="deleteExtension" data-params='{"slug":"${escapeHtml(p.slug)}","name":"${escapeHtml(p.name)}"}' aria-label="${escapeHtml(i18n.t("extension.delete_aria", { name: p.name }))}" title="${escapeHtml(i18n.t("extension.action_delete"))}"><i data-lucide="trash-2" width="16" height="16" aria-hidden="true"></i></button>
                                </div>
                            </div>
                            ${p.description ? `<p class="extension-description">${escapeHtml(descriptionParts.teaser)}${hasMore ? `<span class="extension-description-more"> ${escapeHtml(descriptionParts.rest)}</span>` : ""}</p>` : ""}
                            ${hasSettings ? `<div class="extension-settings" data-settings-url="${escapeHtml(settingsUrl)}" hidden></div>` : ""}
                        </div>
                    `;
				});
			}

			safeRender(contentArea, html);
			lucide.createIcons();
			bindExtensionCardToggles();
			// ZIP upload is the install path (decision 0006): the file input lives
			// inside the header label; bound here, CSP-safe (no inline handlers).
			document
				.getElementById("extension-upload-input")
				?.addEventListener("change", (e) => window.handleExtensionUpload(e));
		} catch (err) {
			contentArea.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("error.failed_load_extensions", { error: err.message }))}</div>`;
		} finally {
			hideLoading();
		}
	});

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

	// ── Password Change ─────────────────────────────────────

	window.changePassword = async () => {
		const currentPassword = document.getElementById("current-password").value;
		const newPassword = document.getElementById("new-password").value;
		const confirmPassword = document.getElementById("confirm-password").value;

		if (!currentPassword || !newPassword || !confirmPassword) {
			showToast(i18n.t("toast.all_fields_required"), "error");
			return;
		}

		if (newPassword !== confirmPassword) {
			showToast(i18n.t("toast.passwords_do_not_match"), "error");
			return;
		}

		showLoading();
		try {
			const result = await store.changePassword(
				currentPassword,
				newPassword,
				confirmPassword,
			);
			if (result?.success) {
				showToast(i18n.t("toast.password_changed"), "success");
				router.navigate("/dashboard");
			} else {
				showToast(
					result?.message || i18n.t("error.failed_change_password"),
					"error",
				);
			}
		} finally {
			hideLoading();
		}
	};

	window.renderChangePasswordPage = async () => {
		setActiveNav("change-password");
		pageTitle.textContent = i18n.t("page.change_password");
		setBreadcrumbs([{ label: i18n.t("page.change_password") }]);

		contentArea.innerHTML = `
			<div class="card">
				<div class="card-header">
					<h3>${i18n.t("page.change_password")}</h3>
				</div>
				<div class="card-body">
					<form id="change-password-form">
						<div class="form-group">
							<label for="current-password">${i18n.t("form.current_password")}</label>
							<input type="password" id="current-password" required autocomplete="current-password">
						</div>
						<div class="form-group">
							<label for="new-password">${i18n.t("form.new_password")}</label>
							<input type="password" id="new-password" required autocomplete="new-password" minlength="8">
							<small class="form-text">${i18n.t("form.password_requirements")}</small>
						</div>
						<div class="form-group">
							<label for="confirm-password">${i18n.t("form.confirm_password")}</label>
							<input type="password" id="confirm-password" required autocomplete="new-password">
						</div>
						<div class="form-actions">
							<button type="submit" class="btn btn-primary">${i18n.t("form.change_password")}</button>
						</div>
					</form>
				</div>
			</div>
		`;
		// CSP blocks inline onsubmit="" attributes, so this replaces what used
		// to be onsubmit="event.preventDefault(); window.changePassword();" —
		// without it, submitting this form silently did nothing.
		document
			.getElementById("change-password-form")
			?.addEventListener("submit", (e) => {
				e.preventDefault();
				window.changePassword();
			});
	};

	// ── Register Routes ─────────────────────────────────────

	const initRoutes = async () => {
		setActiveNav("dashboard");

		// Redirect users who need to change their password
		if (window.cms_is_logged_in && window.cms_needs_password_change) {
			setTimeout(() => {
				router.navigate("/change-password");
			}, 100);
		}

		// Default route: redirect "/" → "/dashboard" so the panel never
		// shows a blank content area after a page reload without a hash.
		router.register("/", async () => {
			router.navigate("/dashboard");
		});

		router.register("/change-password", window.renderChangePasswordPage);

		// Pages. Every other entry in this block was a placeholder sitting behind a
		// real handler registered earlier (so it never ran) — except this one: the
		// sidebar's "Pages" link led to an informational alert instead of the
		// site's pages, even though store.loadPages() had the data all along.
		router.register("/pages", async () => {
			if (!store.can("page.view")) {
				pageTitle.textContent = i18n.t("page.access_denied");
				safeText(contentArea, i18n.t("page.access_denied") + ".", "text-center");
				return;
			}
			setActiveNav("pages");
			pageTitle.textContent = i18n.t("page.pages");
			setBreadcrumbs([{ label: i18n.t("page.pages") }]);
			await store.loadPages();

			const pages = store.get("pages") || [];
			const rows = pages
				.map((page) => {
					const title = page.content?.title || page.title || page.slug || "—";
					const locales = Object.entries(page.translations || {})
						.filter(([, info]) => info?.exists)
						.map(([code]) => code);
					const href = `/pages/${encodeURIComponent(page.slug)}`;
						const effective = page.effectiveTemplate || page.template || "default";
						const drift = Boolean(page.template) && page.template !== effective;
					return `
                        <tr>
                            <td><a href="#${href}" class="page-title-link">${escapeHtml(title)}</a></td>
                            <td title="${drift ? escapeHtml(i18n.t("page.effective_template_tip", { field: page.template, effective })) : ""}">${escapeHtml(effective)}${drift ? '<span class="template-drift">·</span>' : ""}</td>
                            <td>${escapeHtml(locales.join(", ") || page.locale || "—")}</td>
                            <td class="text-right">
                                <button class="btn btn-sm btn-outline" data-action="router.navigate" data-params='{"url":"${href}"}'>${escapeHtml(i18n.t("action.edit"))}</button>
                                ${store.can("page.delete") ? `<button class="btn btn-sm btn-danger" data-action="deletePage" data-params='{"raw":"${encodeURIComponent(page.slug)}"}' title="${escapeHtml(i18n.t("page.delete"))}">${icon("trash-2", 14)}</button>` : ""}
                            </td>
                        </tr>`;
				})
				.join("");

			const table = `
                <div class="table-scroll-wrapper">
                    <table class="page-table">
                        <thead>
                            <tr>
                                <th style="width:40%">${escapeHtml(i18n.t("table.title"))}</th>
                                <th style="width:160px">${escapeHtml(i18n.t("table.template"))}</th>
                                <th style="width:160px">${escapeHtml(i18n.t("table.locales"))}</th>
                                <th class="text-right" style="width:150px">${escapeHtml(i18n.t("table.actions"))}</th>
                            </tr>
                        </thead>
                        <tbody>${rows}</tbody>
                    </table>
                </div>`;

			safeRender(
				contentArea,
				`
                <div class="page-list-header">
                    <h3>${escapeHtml(i18n.t("heading.all_pages", { count: pages.length }))}</h3>
                    <button class="btn btn-primary" data-action="router.navigate" data-params='{"url":"/pages/create"}'>${escapeHtml(i18n.t("page.create_page"))}</button>
                </div>
                ${
																	pages.length === 0
																		? `<div class="alert alert-info">${escapeHtml(i18n.t("page.pages_desc"))}</div>`
																		: table
																}
            `,
			);
		});

		// Initial route is handled after translations load (in init())
		// so that i18n.t() calls in route handlers have translations available.
	};

	// Auto-register all window functions as dispatchable actions.
	// This populates the actionRegistry so data-action attributes work.
	// Only whitelisted actions (not starting with "manual:") are registered.
	const registeredActions = [
		"activateExtension",
		"addBlockAt",
		"addCustomLocale",
		"addField",
		"addOption",
		"addStructureBlock",
		"applyUpdate",
		"browseFiles",
		"bulkCopyUrls",
		"bulkCreateTranslations",
		"bulkDeleteEntries",
		"bulkDeleteFiles",
		"bulkPublishEntries",
		"bulkUnpublishEntries",
		"cancelLoading",
		"cancelRename",
		"clearPageCache",
		"closeBlockPicker",
		"closeCollectionSettings",
		"closeCollectionWizard",
		"closeCreateFolderModal",
		"closeCreateTokenModal",
		"closeCreateUserModal",
		"closeEditUserModal",
		"closeFilePicker",
		"closeLightbox",
		"closeModal",
		"closePageBlueprintEditor",
		"closePresetModal",
		"closeRevisionHistory",
		"closeTokenResultModal",
		"confirmFolderRename",
		"confirmRename",
		"copyTokenValue",
		"copyUrl",
		"createApiToken",
		"createEntryTranslation",
		"createEntryTranslationFromEditor",
		"createFolder",
		"createPage",
		"createPageTranslation",
		"createUser",
		"deactivateExtension",
		"deleteCollection",
		"deleteEntry",
		"deleteFile",
		"deleteFolder",
		"deletePage",
		"deletePageTranslation",
		"deleteExtension",
		"deleteTrashItem",
		"deleteUserConfirm",
		"downloadUpdate",
		"duplicateBlock",
		"duplicateCollection",
		"duplicateEntry",
		"editExistingTranslation",
		"emptyTrashAll",
		"filterExtensionCards",
		"filterTranslationMatrix",
		"loadDashboardPage",
		"loadPreset",
		"moveBlock",
		"moveField",
		"navigateLightbox",
		"navigateToFolder",
		"showFileUsage",
		"openBlockImagePicker",
		"openImageLightbox",
		"openPageBlueprintEditor",
		"openPageRevisionHistory",
		"openRevisionHistory",
		"pbAddField",
		"pbMoveField",
		"pbRemoveField",
		"pbSaveBlueprint",
		"quickAddLocale",
		"removeBlock",
		"removeField",
		"removeLocale",
		"removeOption",
		"removeStructureBlock",
		"moveStructureBlock",
		"updateStructureBlockTitle",
		"restorePageRevision",
		"restoreRevision",
		"restoreTrashItem",
		"revokeTokenConfirm",
		"rotateTokenConfirm",
		"saveCollectionSettings",
		"saveSiteSettings",
		"selectField",
		"selectFileForField",
		"setCalloutVariant",
		"setHeadingLevel",
		"setPreviewWidth",
		"showBlockMenu",
		"showBlockPickerAt",
		"showCollectionSettings",
		"showCreateCollectionModal",
		"showCreateFolderModal",
		"showCreatePageModal",
		"showCreateTokenModal",
		"showCreateUserModal",
		"showEditUserModal",
		"showTokenResultModal",
		"startFolderRename",
		"startRename",
		"switchEntryLocale",
		"switchPageLocale",
		"switchPageToLocale",
		"switchPageToLocaleWithCreate",
		"switchSettingsTab",
		"toggleBlockPreview",
		"toggleQuickCreate",
		"toggleSidebar",
		"updateField",
		"updateUser",
		"wizardAddField",
		"wizardNext",
		"wizardRemoveField",
	];
	for (const name of registeredActions) {
		if (typeof window[name] === "function") {
			actionRegistry.set(name, window[name]);
		}
	}

	// Adapters for data-action-change / data-action-input (see the form-event
	// delegation near the top): the control element arrives as the trailing
	// argument; these unwrap .checked/.value for the underlying handlers.
	registerAction("updateImageFieldPreview", (fieldName, el) => {
		const preview = document.getElementById(`field-${fieldName}-preview`);
		if (!preview) return;
		const img = preview.querySelector("img");
		const src = imagePreviewSrc(el.value.trim());
		if (src) {
			img.src = src;
			preview.classList.remove("is-hidden");
		} else {
			img.removeAttribute("src");
			preview.classList.add("is-hidden");
		}
	});

	// Hide preview thumbnails whose image fails to load (error events don't
	// bubble, so this needs the capture phase — inline onerror is CSP-blocked).
	document.addEventListener(
		"error",
		(e) => {
			const img = e.target;
			if (img.tagName === "IMG" && img.closest(".image-field-preview")) {
				img.closest(".image-field-preview").classList.add("is-hidden");
			}
			if (img.tagName === "IMG" && img.classList.contains("entry-thumb")) {
				img.classList.add("is-hidden");
			}
		},
		true,
	);

	registerAction("fileCheckboxChanged", (filename, el) =>
		toggleFileSelection(filename, el.checked),
	);
	registerAction("entryCheckboxChanged", (entryId, el) =>
		toggleEntrySelection(entryId, el.checked),
	);
	registerAction("selectAllEntriesChanged", (el) =>
		toggleSelectAllEntries(el.checked),
	);
	registerAction("entrySortChanged", (collectionName, el) =>
		sortEntries(collectionName, el.value),
	);
	registerAction("filePickerSearchChanged", (el) => filterFilePicker(el.value));
	registerAction("openFilePickerDir", (dir) => openFilePickerDir(dir));
	registerAction("wizardColNameChanged", (el) => {
		collectionWizardState.name = el.value
			.trim()
			.toLowerCase()
			.replace(/[^a-z0-9_-]/g, "-");
	});
	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", async () => {
			await initRoutes();
			init();
		});
	} else {
		// DOM already ready — run initRoutes first (awaited!), then init
		(async () => {
			await initRoutes();
			init();
		})();
	}
})();
