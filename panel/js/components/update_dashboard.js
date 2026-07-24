/**
 * Update Dashboard - Client-side view for the admin panel.
 */
class UpdateDashboardComponent {
	constructor() {
		this.container = null;
	}

	/**
	 * Render the update dashboard into the provided container.
	 * @param {HTMLElement} container
	 */
	async render(container) {
		this.container = container;
		this.container.innerHTML = '<div class="loading">Loading updates...</div>';

		try {
			const [infoRes, logRes] = await Promise.all([
				api.get(api.path("/api/update/info.php")),
				api.get(api.path("/api/update/log.php")),
			]);

			if (infoRes.success && logRes.success) {
				this.renderDashboard(infoRes.data, logRes.data);
			} else {
				this.renderError(
					infoRes.message ||
						logRes.message ||
						"Failed to load update information.",
				);
			}
		} catch (err) {
			this.renderError(err.message);
		}
	}

	/**
	 * Render the dashboard content.
	 * @param {Object} info - Info from /api/update/info
	 * @param {Object} logData - Data from /api/update/log
	 */
	renderDashboard(info, logData) {
		const html = `
            <div class="dashboard-header">
                <h3 class="page-title">Updates</h3>
                ${this.renderVersionBadge(info)}
            </div>

            <div class="update-grid">
                <div class="update-card">
                    <h4>Current Status</h4>
                    <ul class="status-list">
                        <li><strong>Version:</strong> ${escapeHtml(info.version)}</li>
                        <li><strong>PHP Version:</strong> ${escapeHtml(info.php_version)}</li>
                        <li><strong>Last Checked:</strong> ${this.formatDate(info.last_checked)}</li>
                    </ul>
                </div>

                ${info.update_available ? this.renderUpdateAction(info) : ""}
            </div>

            <div class="update-history">
                <div class="section-header">
                    <h3>Update History</h3>
                </div>
                ${this.renderUpdateLog(logData.updates)}
            </div>

            <div class="backup-history">
                <div class="section-header">
                    <h3>Backups</h3>
                </div>
                ${this.renderBackupList(logData.backups)}
            </div>
        `;

		this.container.innerHTML = html;

		// Attach event listener for update button (safe, no inline handler)
		const updateBtn = this.container.querySelector("#update-now-btn");
		if (updateBtn) {
			updateBtn.addEventListener("click", () => this.handleUpdate());
		}
	}

	/**
	 * Render version badge.
	 * @param {Object} info
	 * @returns {string} HTML string
	 */
	renderVersionBadge(info) {
		if (info.update_available) {
			return `<span class="badge badge-warning">Update Available: ${escapeHtml(info.latest_version)}</span>`;
		}
		return `<span class="badge badge-success">Up to date</span>`;
	}

	/**
	 * Render update action button.
	 * @param {Object} info
	 * @returns {string} HTML string
	 */
	renderUpdateAction(info) {
		// Self-update blocked (git checkout or update.enabled = false):
		// show the reason instead of a button that would only return an error.
		if (info.self_update_blocked) {
			return `
            <div class="update-card">
                <h4>New Version Available</h4>
                <p>Version <strong>${escapeHtml(info.latest_version)}</strong> is available.</p>
                <p class="help-text">⚠️ ${escapeHtml(info.self_update_blocked)}</p>
            </div>
        `;
		}
		return `
            <div class="update-card highlight">
                <h4>New Version Available</h4>
                <p>Version <strong>${escapeHtml(info.latest_version)}</strong> is available.</p>
                <div class="update-actions">
                    <button class="btn btn-primary" id="update-now-btn">Update Now</button>
                </div>
            </div>
        `;
	}

	/**
	 * Render update log.
	 * @param {Array<Object>} updates
	 * @returns {string} HTML string
	 */
	renderUpdateLog(updates) {
		if (!updates || updates.length === 0) {
			return '<p class="text-muted">No update history found.</p>';
		}

		let html = '<ul class="timeline">';
		updates.forEach((entry) => {
			const statusClass =
				entry.status === "success"
					? "status-success"
					: entry.status === "rollback"
						? "status-warning"
						: "status-danger";
			html += `
                <li class="timeline-item">
                    <div class="timeline-marker ${statusClass}"></div>
                    <div class="timeline-content">
                        <span class="timeline-date">${this.formatDate(entry.timestamp)}</span>
                        <span class="timeline-version">v${escapeHtml(entry.version)}</span>
                        <p class="timeline-message">${escapeHtml(entry.message || "No message provided.")}</p>
                    </div>
                </li>
            `;
		});
		html += "</ul>";
		return html;
	}

	/**
	 * Render backup list.
	 * @param {Array<string>} backups
	 * @returns {string} HTML string
	 */
	renderBackupList(backups) {
		if (!backups || backups.length === 0) {
			return '<p class="text-muted">No backups available.</p>';
		}

		let html = '<ul class="backup-list">';
		backups.forEach((backup) => {
			html += `
                <li class="backup-item">
                    <span class="backup-name">${escapeHtml(backup)}</span>
                    <span class="backup-date">${this.formatDate(backup)}</span>
                </li>
            `;
		});
		html += "</ul>";
		return html;
	}

	/**
	 * Handle update action.
	 * @param {string} downloadUrl
	 */
	async handleUpdate(_downloadUrl) {
		if (
			!confirm(
				"Are you sure you want to apply this update? This may take a few minutes.",
			)
		)
			return;

		showLoading();
		try {
			// In a real implementation, we would call api.postJson(api.path("/api/update/apply.php"), { version: ... })
			// For now, we simulate the process as Phase 3 is still in progress.
			await new Promise((resolve) => setTimeout(resolve, 2000));
			showToast(
				"Update simulation successful! (Phase 3 implementation pending)",
				"success",
			);
		} catch (err) {
			showToast(err.message, "error");
		} finally {
			hideLoading();
		}
	}

	/**
	 * Format date.
	 * @param {string} dateStr
	 * @returns {string} Formatted date
	 */
	formatDate(dateStr) {
		if (!dateStr) return "";
		const date = new Date(dateStr);
		return isNaN(date.getTime()) ? dateStr : date.toLocaleDateString();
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

window.updateDashboard = new UpdateDashboardComponent();
