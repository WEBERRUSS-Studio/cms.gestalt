/**
 * The settings module (GODFILE-17 PR B, issue #107).
 *
 * Four regions moved verbatim out of app.js: the three settings-tab
 * renderers (1 032-1 168), the locale drag & drop (1 529-1 617), the
 * system tab's cache action (1 638-1 671) and the site/locale form actions
 * (3 655-3 773). Free variables measured: every dep is a window global or
 * a built-in — store, api, i18n, escapeHtml, registerAction, showConfirm,
 * showLoading/showToast/hideLoading — so the closure is fully
 * self-sufficient: no init call, no ctx injection.
 *
 * The export seam: siteRouteCtx() and switchSettingsTab stay in app.js and
 * reach the three renderers through window.SettingsTabs (the GODFILE-14
 * TranslationUX shape — the module's one new global row, pre-declared in
 * issue #107). The actions need no seam: registerAction is the registry.
 */

(() => {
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

	// E13: Seiten-Cache leeren. Nur bei cache.clear, mit Bestaetigung und
	// Erfolgs-/Fehlermeldung (inline + Toast).
	const clearPageCache = async () => {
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
	registerAction("clearPageCache", clearPageCache);

	// ── Site Settings ────────────────────────────────────────

	const saveSiteSettings = async () => {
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
	registerAction("saveSiteSettings", saveSiteSettings);

	// ── Locale Actions ────────────────────────────────────────

	const quickAddLocale = async (code, name) => {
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
	registerAction("quickAddLocale", quickAddLocale);

	const removeLocale = async (code) => {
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
	registerAction("removeLocale", removeLocale);

	const addCustomLocale = async () => {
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
	registerAction("addCustomLocale", addCustomLocale);
	// The export seam (issue #107): the renderers cross the file boundary —
	// siteRouteCtx() injects them into routes/site.js, switchSettingsTab
	// calls them. Both resolve window.SettingsTabs at interaction time.
	window.SettingsTabs = {
		renderGeneralSettingsTab,
		renderSystemSettingsTab,
		renderLanguagesSettingsTab,
	};
})();
