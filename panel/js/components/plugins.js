/**
 * Plugins Component
 *
 * Handles browsing available plugins and uploading new ones.
 */
const Plugins = {
	async render() {
		const pageTitle = document.getElementById("page-title");
		const contentArea = document.getElementById("content-area");

		if (pageTitle) pageTitle.textContent = i18n.t("page.plugins");
		if (typeof window.setBreadcrumbs === "function") {
			window.setBreadcrumbs([]);
		} else if (typeof setBreadcrumbs === "function") {
			setBreadcrumbs([]);
		}

		const html = `
            <div class="plugins-container">
                <div class="plugins-header">
                    <div class="header-text">
                        <h3>${i18n.t("plugin.available_title")}</h3>
                        <p>${i18n.t("plugin.available_desc")}</p>
                    </div>
                    <div class="header-actions">
                        <label class="btn btn-primary" style="cursor:pointer;">
                            <i data-lucide="upload" width="16" height="16"></i>
                            <span>${i18n.t("plugin.upload_btn")}</span>
                            <input type="file" id="plugin-upload-input" style="display:none;" accept=".zip">
                        </label>
                    </div>
                </div>

                <div id="plugins-grid" class="plugins-grid">
                    ${icon("loader", 48)}
                    <p>${i18n.t("plugin.loading")}</p>
                </div>
            </div>
        `;
		if (contentArea) contentArea.innerHTML = html;
		lucide.createIcons();

		// Bound directly (not inline onchange= — the CSP blocks those).
		document
			.getElementById("plugin-upload-input")
			?.addEventListener("change", (e) => this.handleUpload(e));

		await this.loadPlugins();
	},

	async loadPlugins(query = "") {
		const grid = document.getElementById("plugins-grid");
		if (!grid) return;

		try {
			const res = await api.request(api.path("/api/plugins/marketplace.php"), {
				method: "GET",
				params: { q: query },
			});

			if (res.success) {
				this.renderGrid(res.plugins || []);
			} else {
				grid.innerHTML = `<div class="alert alert-error">${escapeHtml(res.message || i18n.t("panel.error"))}</div>`;
			}
		} catch (err) {
			grid.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("error.unexpected_detail", { error: err.message }))}</div>`;
		}
	},

	renderGrid(plugins) {
		const grid = document.getElementById("plugins-grid");
		if (!grid) return;

		if (plugins.length === 0) {
			grid.innerHTML = `
                <div class="empty-state">
                    ${icon("package", 48)}
                    <h3>${i18n.t("plugin.none_found")}</h3>
                    <p>${i18n.t("plugin.none_found_desc")}</p>
                </div>
            `;
			return;
		}

		let html = "";
		plugins.forEach((plugin) => {
			html += `
                <div class="plugin-card">
                    <div class="plugin-card-header">
                        <div class="plugin-icon">${icon(plugin.icon || "package", 24)}</div>
                        <div class="plugin-title-group">
                            <h4>${escapeHtml(plugin.name)}</h4>
                            <span class="plugin-version">v${escapeHtml(plugin.version)}</span>
                        </div>
                    </div>
                    <div class="plugin-card-body">
                        <p>${escapeHtml(plugin.description)}</p>
                        <div class="plugin-meta">
                            <span><strong>${i18n.t("plugin.author")}:</strong> ${escapeHtml(plugin.author)}</span>
                            <span><strong>${i18n.t("plugin.category")}:</strong> ${escapeHtml(plugin.category)}</span>
                        </div>
                    </div>
                    <div class="plugin-card-footer">
                        <button class="btn btn-sm btn-primary" data-action="pluginInstall" data-params='{"raw":"${escapeHtml(plugin.slug)}"}'>${i18n.t("plugin.install_btn")}</button>
                    </div>
                </div>
            `;
		});

		grid.innerHTML = html;
		lucide.createIcons();
	},

	async installPlugin(slug) {
		if (!(await showConfirm(i18n.t("plugin.install_confirm", { slug: slug }))))
			return;

		showLoading();
		try {
			const formData = new FormData();
			formData.append("slug", slug);

			const res = await api.request(api.path("/api/plugins/install.php"), {
				method: "POST",
				body: formData,
			});

			if (res.success) {
				showToast(i18n.t("plugin.installed"), "success");
				await this.loadPlugins();
			} else {
				showToast(res.message || i18n.t("plugin.install_failed"), "error");
			}
		} catch (err) {
			showToast(
				i18n.t("error.occurred_detail", { error: err.message }),
				"error",
			);
		} finally {
			hideLoading();
		}
	},

	async handleUpload(event) {
		const file = event.target.files[0];
		if (!file) return;

		if (
			!(await showConfirm(i18n.t("plugin.upload_confirm", { name: file.name })))
		)
			return;

		const formData = new FormData();
		formData.append("plugin", file);

		showLoading();
		try {
			const res = await api.request(api.path("/api/plugins/upload.php"), {
				method: "POST",
				body: formData,
			});

			if (res.success) {
				showToast(i18n.t("plugin.uploaded_installed"), "success");
				await this.loadPlugins();
			} else {
				showToast(res.message || i18n.t("plugin.upload_failed"), "error");
			}
		} catch (err) {
			showToast(
				i18n.t("error.occurred_detail", { error: err.message }),
				"error",
			);
		} finally {
			hideLoading();
		}
	},
};

// Make it global for the router and event handlers
window.Plugins = Plugins;
