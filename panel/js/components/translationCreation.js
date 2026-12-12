/**
 * GODFILE-22 stage 4 — Translation Creation (issue #185).
 *
 * The translation-creation cluster moved out of app.js — seven adjacent
 * sections, one contiguous region: the bulk-create dropdown, the quick-create
 * buttons (with their toggle), the bulk-create action, and the three single
 * translation flows (entry, page, edit-existing). The region is
 * self-contained: registerAction resolves through the window publication at
 * module load (components load after app.js), and everything else — store,
 * i18n, router, escapeHtml, showToast, showConfirm, the two overview
 * renderers — resolves bare at call time through the other modules'
 * publications.
 *
 * The two window assignments ride with the region (the name-keyed ratchet
 * rows survive): translationOverviews reads renderBulkCreateDropdown +
 * renderQuickCreateButtons bare at render time. Five registry registrations
 * ride (toggleQuickCreate, bulkCreateTranslations, createEntryTranslation,
 * createPageTranslation, editExistingTranslation). No new publications.
 */
(() => {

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

	// GODFILE-22 stage 1 (issue #130): the host seam — the translation
	// overviews component calls this at render time; the bare name inside
	// the component resolves to this property (the late-binding idiom).
	window.renderBulkCreateDropdown = renderBulkCreateDropdown;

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

	// GODFILE-22 stage 1 (issue #130): the host seam — the translation
	// overviews component calls this at render time; the bare name inside
	// the component resolves to this property (the late-binding idiom).
	window.renderQuickCreateButtons = renderQuickCreateButtons;

	// ── Quick Create Toggle ───────────────────────────────────

	const toggleQuickCreate = (btn) => {
		const menu = btn.nextElementSibling;
		if (menu) {
			menu.classList.toggle("open");
		}
	};
	registerAction("toggleQuickCreate", toggleQuickCreate);

	// ── Bulk Create Action ────────────────────────────────────

	const bulkCreateTranslations = async (type) => {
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
	registerAction("bulkCreateTranslations", bulkCreateTranslations);

	// ── Single Entry Translation Creation ─────────────────────

	const createEntryTranslation = async (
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
	registerAction("createEntryTranslation", createEntryTranslation);

	// ── Single Page Translation Creation ──────────────────────

	const createPageTranslation = async (pageSlug, targetLocale) => {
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
	registerAction("createPageTranslation", createPageTranslation);

	// ── Edit Existing Translation ─────────────────────────────

	const editExistingTranslation = async (
		collectionName,
		entrySlug,
		targetLocale,
	) => {
		// Navigate to the entry in the target locale
		router.navigate("/collections/" + collectionName + "/entries/" + entrySlug);
		await store.setLocale(targetLocale);
	};
	registerAction("editExistingTranslation", editExistingTranslation);
})();
