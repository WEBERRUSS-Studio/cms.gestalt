/**
 * Extensions Component
 *
 * Handles browsing available extensions and uploading new ones.
 */
const Extensions = {
	async render() {
		const pageTitle = document.getElementById("page-title");
		const contentArea = document.getElementById("content-area");

		if (pageTitle) pageTitle.textContent = "Erweiterungen";
		if (typeof window.setBreadcrumbs === "function") {
			window.setBreadcrumbs([]);
		} else if (typeof setBreadcrumbs === "function") {
			setBreadcrumbs([]);
		}

		const html = `
            <div class="extensions-container">
                <div class="extensions-header">
                    <div class="header-text">
                        <h3>Verfügbare Erweiterungen</h3>
                        <p>Entdecke neue Funktionen für dein CMS oder lade eigene Plugins hoch.</p>
                    </div>
                    <div class="header-actions">
                        <label class="btn btn-primary" style="cursor:pointer;">
                            <i data-lucide="upload" width="16" height="16"></i>
                            <span>Plugin hochladen</span>
                            <input type="file" id="extension-upload-input" style="display:none;" accept=".zip" onchange="Extensions.handleUpload(event)">
                        </label>
                    </div>
                </div>

                <div id="extensions-grid" class="extensions-grid">
                    ${icon("loader", 48)}
                    <p>Lade Erweiterungen...</p>
                </div>
            </div>
        `;
		if (contentArea) contentArea.innerHTML = html;
		lucide.createIcons();

		await this.loadExtensions();
	},

	async loadExtensions(query = "") {
		const grid = document.getElementById("extensions-grid");
		if (!grid) return;

		try {
			const res = await api.request(api.path("/api/extensions/index.php"), {
				method: "GET",
				params: { q: query },
			});

			if (res.success) {
				this.renderGrid(res.plugins || []);
			} else {
				grid.innerHTML = `<div class="alert alert-error">${escapeHtml(res.message || "Fehler beim Laden der Erweiterungen.")}</div>`;
			}
		} catch (err) {
			grid.innerHTML = `<div class="alert alert-error">Ein unerwarteter Fehler ist aufgetreten: ${escapeHtml(err.message)}</div>`;
		}
	},

	renderGrid(plugins) {
		const grid = document.getElementById("extensions-grid");
		if (!grid) return;

		if (plugins.length === 0) {
			grid.innerHTML = `
                <div class="empty-state">
                    ${icon("package", 48)}
                    <h3>Keine Erweiterungen gefunden</h3>
                    <p>Aktuell sind keine Plugins verfügbar, die deiner Suche entsprechen.</p>
                </div>
            `;
			return;
		}

		let html = "";
		plugins.forEach((plugin) => {
			html += `
                <div class="extension-card">
                    <div class="extension-card-header">
                        <div class="extension-icon">${icon(plugin.icon || "package", 24)}</div>
                        <div class="extension-title-group">
                            <h4>${escapeHtml(plugin.name)}</h4>
                            <span class="extension-version">v${escapeHtml(plugin.version)}</span>
                        </div>
                    </div>
                    <div class="extension-card-body">
                        <p>${escapeHtml(plugin.description)}</p>
                        <div class="extension-meta">
                            <span><strong>Autor:</strong> ${escapeHtml(plugin.author)}</span>
                            <span><strong>Kategorie:</strong> ${escapeHtml(plugin.category)}</span>
                        </div>
                    </div>
                    <div class="extension-card-footer">
                        <button class="btn btn-sm btn-primary" onclick="Extensions.installPlugin('${escapeHtml(plugin.slug)}')">Installieren</button>
                    </div>
                </div>
            `;
		});

		grid.innerHTML = html;
		lucide.createIcons();
	},

	async installPlugin(slug) {
		if (
			!(await showConfirm(
				`Möchtest du die Erweiterung "${slug}" installieren?`,
			))
		)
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
				showToast("Erweiterung erfolgreich installiert!", "success");
				await this.loadExtensions();
			} else {
				showToast(res.message || "Installation fehlgeschlagen.", "error");
			}
		} catch (err) {
			showToast("Ein Fehler ist aufgetreten: " + err.message, "error");
		} finally {
			hideLoading();
		}
	},

	async handleUpload(event) {
		const file = event.target.files[0];
		if (!file) return;

		if (
			!(await showConfirm(
				`Möchtest du das Plugin "${file.name}" hochladen und installieren?`,
			))
		)
			return;

		const formData = new FormData();
		formData.append("plugin", file);

		showLoading();
		try {
			const res = await api.request(api.path("/api/extensions/upload.php"), {
				method: "POST",
				body: formData,
			});

			if (res.success) {
				showToast("Plugin erfolgreich hochgeladen und installiert!", "success");
				await this.loadExtensions();
			} else {
				showToast(res.message || "Upload fehlgeschlagen.", "error");
			}
		} catch (err) {
			showToast("Ein Fehler ist aufgetreten: " + err.message, "error");
		} finally {
			hideLoading();
		}
	},
};

// Make it global for the router and event handlers
window.Extensions = Extensions;
