/**
 * Plugins Component
 *
 * Handles browsing available plugins and uploading new ones.
 */
const Plugins = {
	async render() {
		const pageTitle = document.getElementById("page-title");
		const contentArea = document.getElementById("content-area");

		if (pageTitle) pageTitle.textContent = "Plugins";
		if (typeof window.setBreadcrumbs === "function") {
			window.setBreadcrumbs([]);
		} else if (typeof setBreadcrumbs === "function") {
			setBreadcrumbs([]);
		}

		const html = `
            <div class="plugins-container">
                <div class="plugins-header">
                    <div class="header-text">
                        <h3>Verfügbare Plugins</h3>
                        <p>Entdecke neue Funktionen für dein CMS oder lade eigene Plugins hoch.</p>
                    </div>
                    <div class="header-actions">
                        <label class="btn btn-primary" style="cursor:pointer;">
                            <i data-lucide="upload" width="16" height="16"></i>
                            <span>Plugin hochladen</span>
                            <input type="file" id="plugin-upload-input" style="display:none;" accept=".zip" onchange="Plugins.handleUpload(event)">
                        </label>
                    </div>
                </div>

                <div id="plugins-grid" class="plugins-grid">
                    ${icon("loader", 48)}
                    <p>Lade Plugins...</p>
                </div>
            </div>
        `;
		if (contentArea) contentArea.innerHTML = html;
		lucide.createIcons();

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
				grid.innerHTML = `<div class="alert alert-error">${escapeHtml(res.message || "Fehler beim Laden der Plugins.")}</div>`;
			}
		} catch (err) {
			grid.innerHTML = `<div class="alert alert-error">Ein unerwarteter Fehler ist aufgetreten: ${escapeHtml(err.message)}</div>`;
		}
	},

	renderGrid(plugins) {
		const grid = document.getElementById("plugins-grid");
		if (!grid) return;

		if (plugins.length === 0) {
			grid.innerHTML = `
                <div class="empty-state">
                    ${icon("package", 48)}
                    <h3>Keine Plugins gefunden</h3>
                    <p>Aktuell sind keine Plugins verfügbar, die deiner Suche entsprechen.</p>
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
                            <span><strong>Autor:</strong> ${escapeHtml(plugin.author)}</span>
                            <span><strong>Kategorie:</strong> ${escapeHtml(plugin.category)}</span>
                        </div>
                    </div>
                    <div class="plugin-card-footer">
                        <button class="btn btn-sm btn-primary" onclick="Plugins.installPlugin('${escapeHtml(plugin.slug)}')">Installieren</button>
                    </div>
                </div>
            `;
		});

		grid.innerHTML = html;
		lucide.createIcons();
	},

	async installPlugin(slug) {
		if (!(await showConfirm(`Möchtest du das Plugin "${slug}" installieren?`)))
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
				showToast("Plugin erfolgreich installiert!", "success");
				await this.loadPlugins();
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
			const res = await api.request(api.path("/api/plugins/upload.php"), {
				method: "POST",
				body: formData,
			});

			if (res.success) {
				showToast("Plugin erfolgreich hochgeladen und installiert!", "success");
				await this.loadPlugins();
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
window.Plugins = Plugins;
