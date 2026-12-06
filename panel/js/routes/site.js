/**
 * /site — the site settings view (QUALITY-02, route wave).
 *
 * Moved verbatim out of the app.js IIFE (registration at the old line 1150)
 * on 2026-12-06. The handler body is the moved code. The three tab renderers
 * (general / languages / system) stay in app.js — the action handlers
 * (switchSettingsTab, quickAddLocale, removeLocale, addCustomLocale) call
 * them too — and arrive here injected; lucide stays a bare global reference,
 * exactly as in app.js. Characterized by tests/panelSiteRoute.test.js,
 * written against this seam before the move.
 *
 * register(router, ctx) — same pattern as routes/files.js: no build step, the
 * module is loaded with a dynamic import() awaited inside initRoutes(), and
 * the panel CSP (script-src 'self' 'nonce-…') covers the same-origin fetch.
 */

export function register(router, ctx) {
	const {
		store,
		i18n,
		escapeHtml,
		pageTitle,
		contentArea,
		setActiveNav,
		// late-bound like the bare call the handler used to make
		setBreadcrumbs,
		bindExtensionCardToggles,
		renderGeneralSettingsTab,
		renderLanguagesSettingsTab,
		renderSystemSettingsTab,
	} = ctx;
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
}
