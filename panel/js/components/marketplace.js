/**
 * Marketplace - Client-side marketplace view for the admin panel.
 */
class MarketplaceComponent {
	constructor() {
		this.container = null;
	}

	/**
	 * Render the marketplace view into the provided container.
	 * @param {HTMLElement} container
	 */
	async render(container) {
		this.container = container;
		this.container.innerHTML =
			'<div class="loading">Loading marketplace...</div>';

		try {
			const res = await api.get(api.path("/api/plugins/marketplace.php"));
			if (res.success) {
				this.renderList(res.data.plugins);
			} else {
				this.renderError(res.message);
			}
		} catch (err) {
			this.renderError(err.message);
		}
	}

	/**
	 * Render the list of plugins.
	 * @param {Array<Object>} plugins
	 */
	renderList(plugins) {
		if (!plugins || plugins.length === 0) {
			this.container.innerHTML = `
                <div class="empty-state">
                    ${icon("search", 48)}
                    <h3>No plugins found</h3>
                    <p>Try a different search term or check back later.</p>
                </div>`;
			return;
		}

		let html = `
            <div class="marketplace-header">
                <h3 class="page-title">Marketplace</h3>
                <div class="marketplace-search">
                    <input type="text" id="marketplace-search-input" placeholder="Search plugins...">
                    ${icon("search", 18, { class: "search-icon" })}
                </div>
            </div>
            <div class="plugin-grid">`;

		plugins.forEach((plugin) => {
			html += this.renderPluginCard(plugin);
		});

		html += `</div>`;
		this.container.innerHTML = html;

		// Attach search event
		const searchInput = document.getElementById("marketplace-search-input");
		if (searchInput) {
			searchInput.addEventListener("input", (e) =>
				this.handleSearch(e.target.value),
			);
		}
	}

	/**
	 * Render an individual plugin card.
	 * @param {Object} plugin
	 * @returns {string} HTML string
	 */
	renderPluginCard(plugin) {
		return `
            <div class="plugin-card" data-slug="${plugin.slug}">
                <div class="plugin-card-header">
                    <div class="plugin-icon">${icon("package", 32)}</div>
                    <h4 class="plugin-name">${escapeHtml(plugin.name)}</h4>
                    <span class="plugin-version">${escapeHtml(plugin.version)}</span>
                </div>
                <p class="plugin-description">${escapeHtml(plugin.description || "No description available.")}</p>
                <div class="plugin-actions">
                    ${
											plugin.installed
												? `<button class="btn btn-sm btn-outline btn-full" onclick="marketplace.handleAction('${plugin.slug}', 'uninstall')">${plugin.needs_update ? "Update" : "Uninstall"}</button>`
												: `<button class="btn btn-sm btn-primary btn-full" onclick="marketplace.handleAction('${plugin.slug}', 'install')">Install</button>`
										}
                </div>
            </div>`;
	}

	/**
	 * Handle search input.
	 * @param {string} query
	 */
	async handleSearch(query) {
		this.container.innerHTML = '<div class="loading">Searching...</div>';
		try {
			const res = await api.get(api.path("/api/plugins/marketplace.php"), {
				q: query,
			});
			if (res.success) {
				this.renderList(res.data.plugins);
			} else {
				this.renderError(res.message);
			}
		} catch (err) {
			this.renderError(err.message);
		}
	}

	/**
	 * Handle install/uninstall actions.
	 * @param {string} slug
	 * @param {string} action
	 */
	async handleAction(slug, action) {
		if (!confirm(`Are you sure you want to ${action} "${slug}"?`)) return;

		showLoading();
		try {
			let res;
			if (action === "install") {
				res = await api.postJson(api.path("/api/plugins/install.php"), {
					slug,
					version: "latest",
				});
			} else if (action === "uninstall") {
				res = await api.post(api.path("/api/plugins/delete.php"), { slug });
			}

			if (res?.success) {
				showToast(`Plugin ${action}ed successfully!`, "success");
				await this.render(this.container); // Refresh list
			} else {
				showToast(res?.message || "Action failed.", "error");
			}
		} catch (err) {
			showToast(err.message, "error");
		} finally {
			hideLoading();
		}
	}

	/**
	 * Render error message.
	 * @param {string} message
	 */
	renderError(message) {
		this.container.innerHTML = `
            <div class="alert alert-error">
                ${icon("alert-circle", 24)}
                <p>${escapeHtml(message)}</p>
            </div>`;
	}
}

window.marketplace = new MarketplaceComponent();
