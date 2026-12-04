/**
 * Extensions Component
 *
 * Handles browsing available extensions and uploading new ones.
 */
const Extensions = {
	async render() {
		const pageTitle = document.getElementById("page-title");
		const contentArea = document.getElementById("content-area");

		if (pageTitle) pageTitle.textContent = i18n.t("page.extensions");
		if (typeof window.setBreadcrumbs === "function") {
			window.setBreadcrumbs([]);
		} else if (typeof setBreadcrumbs === "function") {
			setBreadcrumbs([]);
		}

		const html = `
            <div class="extensions-container">
                <div class="extensions-header">
                    <div class="header-text">
                        <h3>${i18n.t("extension.available_title")}</h3>
                        <p>${i18n.t("extension.available_desc")}</p>
                    </div>
                    <div class="header-actions">
                        <label class="btn btn-primary" style="cursor:pointer;">
                            <i data-lucide="upload" width="16" height="16"></i>
                            <span>${i18n.t("extension.upload_btn")}</span>
                            <input type="file" id="extension-upload-input" style="display:none;" accept=".zip">
                        </label>
                    </div>
                </div>

                <div id="extensions-grid" class="extensions-grid">
                    ${icon("loader", 48)}
                    <p>${i18n.t("extension.loading")}</p>
                </div>
            </div>
        `;
		if (contentArea) contentArea.innerHTML = html;
		lucide.createIcons();

		// Bound directly (not inline onchange= — the CSP blocks those).
		document
			.getElementById("extension-upload-input")
			?.addEventListener("change", (e) => this.handleUpload(e));

		await this.loadExtensions();
	},

	async loadExtensions(query = "") {
		const grid = document.getElementById("extensions-grid");
		if (!grid) return;

		try {
			const res = await api.request(api.path("/api/extensions/marketplace.php"), {
				method: "GET",
				params: { q: query },
			});

			if (res.success) {
				this.renderGrid(res.extensions || []);
			} else {
				grid.innerHTML = `<div class="alert alert-error">${escapeHtml(res.message || i18n.t("panel.error"))}</div>`;
			}
		} catch (err) {
			grid.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("error.unexpected_detail", { error: err.message }))}</div>`;
		}
	},

	renderGrid(extensions) {
		const grid = document.getElementById("extensions-grid");
		if (!grid) return;

		if (extensions.length === 0) {
			grid.innerHTML = `
                <div class="empty-state">
                    ${icon("package", 48)}
                    <h3>${i18n.t("extension.none_found")}</h3>
                    <p>${i18n.t("extension.none_found_desc")}</p>
                </div>
            `;
			return;
		}

		let html = "";
		extensions.forEach((extension) => {
			html += `
                <div class="extension-card">
                    <div class="extension-card-header">
                        <div class="extension-icon">${icon(extension.icon || "package", 24)}</div>
                        <div class="extension-title-group">
                            <h4>${escapeHtml(extension.name)}</h4>
                            <span class="extension-version">v${escapeHtml(extension.version)}</span>
                        </div>
                    </div>
                    <div class="extension-card-body">
                        <p>${escapeHtml(extension.description)}</p>
                        <div class="extension-meta">
                            <span><strong>${i18n.t("extension.author")}:</strong> ${escapeHtml(extension.author)}</span>
                            <span><strong>${i18n.t("extension.category")}:</strong> ${escapeHtml(extension.category)}</span>
                        </div>
                    </div>
                    <div class="extension-card-footer">
                        <button class="btn btn-sm btn-primary" data-action="extensionInstall" data-params='{"raw":"${escapeHtml(extension.slug)}"}'>${i18n.t("extension.install_btn")}</button>
                    </div>
                </div>
            `;
		});

		grid.innerHTML = html;
		lucide.createIcons();
	},

	async installExtension(slug) {
		if (!(await showConfirm(i18n.t("extension.install_confirm", { slug: slug }))))
			return;

		showLoading();
		try {
			const formData = new FormData();
			formData.append("slug", slug);

			const res = await api.request(api.path("/api/extensions/install.php"), {
				method: "POST",
				body: formData,
			});

			if (res.success) {
				showToast(i18n.t("extension.installed"), "success");
				await this.loadExtensions();
			} else {
				showToast(res.message || i18n.t("extension.install_failed"), "error");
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
			!(await showConfirm(i18n.t("extension.upload_confirm", { name: file.name })))
		)
			return;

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
				await this.loadExtensions();
			} else {
				showToast(res.message || i18n.t("extension.upload_failed"), "error");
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
window.Extensions = Extensions;
