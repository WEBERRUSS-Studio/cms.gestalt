/**
 * The pages route group (QUALITY-02, route wave, task #9).
 *
 * Moved verbatim out of the app.js IIFE on 2026-12-06. Region A (old lines
 * 770-848): /pages/create, /pages/translations and /pages/:slug — the
 * static-before-dynamic order is load-bearing (the router matches
 * first-registration-wins, a dynamic /pages/:slug would swallow the static
 * routes) and the moved code keeps it. Region B (old initRoutes() block):
 * the /pages list, re-indented by one tab when it left initRoutes() —
 * whitespace only, the code is verbatim. Its position relative to the other
 * patterns is unchanged: /pages registers after /pages/:slug, as before.
 *
 * Seam decisions:
 * - renderPageEditor arrives injected — it lives in panel/js/pageEditor.js
 *   (GODFILE-22 stage 1, issue #154) and reaches the factory as the
 *   init-assigned alias.
 * - renderPageTranslationOverview moved to
 *   components/translationOverviews.js (GODFILE-22 stage 1, issue #130) and
 *   publishes itself — callers outside the pages routes resolve it through
 *   the global.
 * - api stays a bare window global (api.js sets window.api), resolved at
 *   call time exactly as in app.js.
 *
 * register(router, ctx) — same pattern as the other route modules: no build
 * step, dynamic import() awaited inside initRoutes(), panel CSP script-src
 * 'self' covers the same-origin module fetch.
 *
 * Characterized by tests/panelPagesRoutes.test.js, written against this seam
 * before the move.
 */

function denyPageEdit(ctx) {
	ctx.pageTitle.textContent = ctx.i18n.t("page.access_denied");
	ctx.safeText(
		ctx.contentArea,
		"You do not have permission to edit pages.",
		"text-center",
	);
}

function renderPageLoadError(ctx, slug, loadError) {
	const retryPath = `/pages/${encodeURIComponent(slug)}`;
	ctx.safeRender(
		ctx.contentArea,
		`<div id="page-load-error" class="alert alert-error" role="alert">
			<p>${ctx.escapeHtml(ctx.i18n.t("error.failed_load_page", { error: loadError }))}</p>
			<button type="button" class="btn btn-outline" data-action="router.navigate" data-params='{"url":"${ctx.escapeHtml(retryPath)}"}'>${ctx.escapeHtml(ctx.i18n.t("action.retry"))}</button>
		</div>`,
	);
}

async function loadDefaultPage(ctx, slug, page) {
	const defaultLocale = ctx.store.get("defaultLocale") || "en";
	const currentLocale = ctx.store.get("currentLocale") || defaultLocale;
	if (!page || currentLocale === defaultLocale || page.locale !== currentLocale) {
		return null;
	}
	try {
		const res = await api.getPage(slug, defaultLocale);
		return res.success ? res.data : null;
	} catch {
		return null;
	}
}

async function renderPageDetail(ctx, slug) {
	const { store } = ctx;
	if (!store.can("page.edit")) {
		denyPageEdit(ctx);
		return;
	}
	ctx.pageTitle.textContent = ctx.i18n.t("panel.pages");
	ctx.setBreadcrumbs([
		{ label: ctx.i18n.t("breadcrumb.pages"), href: "/pages" },
		{ label: slug },
	]);
	const page = await store.loadPage(slug);
	const loadError = store.get("error");
	if (!page && loadError) {
		renderPageLoadError(ctx, slug, loadError);
		return;
	}
	const defaultPage = await loadDefaultPage(ctx, slug, page);
	if (page) {
		ctx.renderPageEditor(page, defaultPage);
	} else {
		ctx.safeRender(
			ctx.contentArea,
			`<p class="text-center">${ctx.i18n.t("page.not_found")}</p>`,
		);
	}
}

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
		renderPageEditor,
		renderPageTranslationOverview,
	} = ctx;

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
	router.register("/pages/:slug", ({ slug }) => renderPageDetail(ctx, slug));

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
				const titleCell = store.can("page.edit")
					? `<td><a href="#${href}" class="page-title-link">${escapeHtml(title)}</a></td>`
					: `<td><span class="page-title-text">${escapeHtml(title)}</span></td>`;
				const editButton = store.can("page.edit")
					? `<button class="btn btn-sm btn-outline" data-action="router.navigate" data-params='{"url":"${href}"}'>${escapeHtml(i18n.t("action.edit"))}</button>`
					: "";
				const effective = page.effectiveTemplate || page.template || "default";
				const drift = Boolean(page.template) && page.template !== effective;
				return `
                        <tr>
                            ${titleCell}
                            <td title="${drift ? escapeHtml(i18n.t("page.effective_template_tip", { field: page.template, effective })) : ""}">${escapeHtml(effective)}${drift ? '<span class="template-drift">·</span>' : ""}</td>
                            <td>${escapeHtml(locales.join(", ") || page.locale || "—")}</td>
                            <td class="text-right">
                                ${editButton}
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
                    ${store.can("page.create") ? `<button class="btn btn-primary" data-action="router.navigate" data-params='{"url":"/pages/create"}'>${escapeHtml(i18n.t("page.create_page"))}</button>` : ""}
                </div>
                ${
																pages.length === 0
																	? `<div class="alert alert-info">${escapeHtml(i18n.t("page.pages_desc"))}</div>`
																	: table
															}
            `,
		);
	});
}
