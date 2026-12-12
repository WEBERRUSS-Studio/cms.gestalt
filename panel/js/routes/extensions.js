/**
 * The extensions route module (QUALITY-02, route wave, task #10).
 *
 * Moved verbatim out of the app.js IIFE on 2026-12-06: the /extensions
 * handler (old region 10897-11036).
 * 
 * Seam: bindExtensionCardToggles and extensionDescriptionParts stay in
 * app.js and arrive injected; api, lucide and window.BASE_URL stay bare
 * globals, resolved at call time exactly as in app.js.
 * 
 * Characterized by tests/panelExtensionsRoute.test.js, written against
 * this seam before the move.
 */

export function register(router, ctx) {
	const {
		i18n,
		escapeHtml,
		icon,
		safeRender,
		pageTitle,
		contentArea,
		setActiveNav,
		setBreadcrumbs,
		showLoading,
		hideLoading,
		bindExtensionCardToggles,
		extensionDescriptionParts,
	} = ctx;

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

			// v1.3 TASK-11 — the create form. The component ships as
			// window.ExtensionGenerator (panel/js/components/ auto-load);
			// the GENERATOR is the PHP class behind both doors, this is the
			// form only. Without the component the list still renders.
			const generatorForm = window.ExtensionGenerator
				? window.ExtensionGenerator.formHtml((key, vars) => i18n.t(key, vars))
				: "";

			let html = `
                <div class="page-list-header">
                    <h3>${escapeHtml(i18n.t("extension.count", { count: sorted.length }))}</h3>
                    <span class="text-muted">${escapeHtml(i18n.t("extension.count_active", { count: activeCount }))} · ${escapeHtml(i18n.t("extension.count_inactive", { count: inactiveCount }))}</span>
                    <span class="text-muted">CMS ${escapeHtml(cmsVersion)}</span>
                    <button type="button" class="btn btn-primary btn-sm" data-action="manual:triggerExtensionUpload">
                        <i data-lucide="upload" width="16" height="16" aria-hidden="true"></i>
                        <span>${escapeHtml(i18n.t("extension.upload_btn"))}</span>
                    </button>
                    <input type="file" id="extension-upload-input" accept=".zip" style="display:none;">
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
                ${generatorForm}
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
					// v1.3 TASK-13: settings can arrive two ways — the package's
					// own panel.php fragment, or a manifest-declared `settings`
					// schema the panel renders (window.ExtensionSettings).
					const settingsSchema =
						p.settings_schema && Object.keys(p.settings_schema).length ? p.settings_schema : null;
					const hasSettings = Boolean(p.panel_url) || Boolean(settingsSchema);
					// C35: a card whose description holds more than its first sentence
					// opens for the full text - even without a settings page, so nothing
					// that gets clamped becomes unreachable.
					const descriptionParts = extensionDescriptionParts(p.description);
					const hasMore = Boolean(descriptionParts.rest);
					const settingsUrl = p.panel_url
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
                            ${hasSettings
                                ? `<div class="extension-settings" ${
                                        settingsSchema
                                            ? `data-settings-slug="${escapeHtml(p.slug)}" data-settings-schema="${escapeHtml(JSON.stringify(settingsSchema))}" data-settings-values="${escapeHtml(JSON.stringify(p.settings || {}))}"`
                                            : `data-settings-url="${escapeHtml(settingsUrl)}"`
                                    } hidden></div>`
                                : ""}
                        </div>
                    `;
				});
			}

			safeRender(contentArea, html);
			lucide.createIcons();
			bindExtensionCardToggles();
			// ZIP upload is the install path (decision 0006): the header button
			// (a <button> since QUALITY-52 wave B — the label-wrapped input was
			// unreachable by keyboard) opens the transport input via
			// manual:triggerExtensionUpload; bound here, CSP-safe (no inline
			// handlers).
			document
				.getElementById("extension-upload-input")
				?.addEventListener("change", (e) => window.handleExtensionUpload(e));
		} catch (err) {
			contentArea.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("error.failed_load_extensions", { error: err.message }))}</div>`;
		} finally {
			hideLoading();
		}
	});
}
