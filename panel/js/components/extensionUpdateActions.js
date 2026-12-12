/**
 * GODFILE-22 stage 1 — Extension + Update Action Functions (issue #130).
 *
 * The two adjacent trailing action clusters of issue #111's remaining-mass
 * map moved verbatim out of app.js: the Extension Action Functions
 * (activate/deactivate/delete + the ZIP upload handler, decision 0006's
 * one install path) and the Update Action Functions (the check/download/
 * apply chain). The 5 actions reach the module through the registry
 * (registerAction — the registry needs no seam); the two window globals
 * the regions already owned move with them (window.handleExtensionUpload,
 * window.checkForUpdates — their baseline rows survive: the seam scan
 * covers components/).
 *
 * Free variables, all window globals resolved at call time: escapeHtml,
 * i18n, api, store-free, router, showToast, showConfirm, showLoading,
 * hideLoading, registerAction, FormData, document, window
 * (updateChannelInfo — routes/updates.js assigns it at route run, read
 * here at call time). Measured: the regions carry NO closure reference —
 * zero declared resolutions.
 */
(() => {

	// Extension Action Functions (global)
	// =====================
	const activateExtension = async (slug) => {
		try {
			showLoading();
			await api.post(api.path("/api/extensions/activate.php"), { slug });
			showToast(i18n.t("extension.activated", { slug }), "success");
			router.navigate("#/extensions");
		} catch (err) {
			showToast(err.message || i18n.t("extension.activate_failed"), "error");
		} finally {
			hideLoading();
		}
	};
	registerAction("activateExtension", activateExtension);

	const deactivateExtension = async (slug) => {
		try {
			showLoading();
			await api.post(api.path("/api/extensions/deactivate.php"), { slug });
			showToast(i18n.t("extension.deactivated", { slug }), "success");
			router.navigate("#/extensions");
		} catch (err) {
			showToast(err.message || i18n.t("extension.deactivate_failed"), "error");
		} finally {
			hideLoading();
		}
	};
	registerAction("deactivateExtension", deactivateExtension);

	const deleteExtension = async (slug, name) => {
		if (
			!(await showConfirm(i18n.t("extension.delete_confirm", { name })))
		)
			return;
		try {
			showLoading();
			await api.post(api.path("/api/extensions/delete.php"), { slug });
			showToast(i18n.t("extension.deleted", { name }), "success");
			router.navigate("#/extensions");
		} catch (err) {
			showToast(err.message || i18n.t("extension.delete_failed"), "error");
		} finally {
			hideLoading();
		}
	};
	registerAction("deleteExtension", deleteExtension);

	// ZIP upload — decision 0006's one install path, wired into the #/extensions
	// header (router.register("/extensions")). navigate() on the current hash
	// re-runs the route, so the list shows the new extension after a success.
	window.handleExtensionUpload = async (event) => {
		const file = event.target.files[0];
		if (!file) return;
		if (!(await showConfirm(i18n.t("extension.upload_confirm", { name: file.name })))) return;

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
			} else {
				showToast(res.message || i18n.t("extension.upload_failed"), "error");
			}
		} catch (err) {
			showToast(i18n.t("error.occurred_detail", { error: err.message }), "error");
		} finally {
			hideLoading();
			router.navigate("#/extensions");
		}
	};

	// =====================
	// Update Action Functions (global)
	// =====================
	//
	// The card answers three questions an admin actually asks, in this order:
	// which channel am I on, is there something newer on THAT channel, and may
	// this installation install it. A check that could not reach the platform
	// renders as an error (or, when a previous answer is still on file, as a
	// stale one) — never as "up to date".

	/** The /api/update/* envelope: payload under .data, sentence under .message. */
	function updatePayload(body) {
		return body && body.data ? body.data : {};
	}

	/** Why installing here is refused (git checkout, update.enabled=false, no pinned key). */
	function updateInstallBlockNotice() {
		const info = window.updateChannelInfo || {};
		const reasons = [];

		if (!Array.isArray(info.update_trusted_keys) || info.update_trusted_keys.length === 0) {
			reasons.push(i18n.t("update.no_trusted_keys"));
		}
		if (info.self_update_blocked) {
			reasons.push(escapeHtml(info.self_update_blocked));
		}

		return reasons.length
			? `<div class="alert alert-warning"><ul class="update-blocked-reasons">` +
					reasons.map((r) => `<li>${r.includes("<") ? r : escapeHtml(r)}</li>`).join("") +
					`</ul></div>`
			: "";
	}

	function updateMetaLine(data) {
		const bits = [];

		if (data.channel) bits.push(`${i18n.t("update.channel")}: ${escapeHtml(data.channel)}`);
		if (data.filename) bits.push(escapeHtml(data.filename));
		if (data.published_at) bits.push(`${i18n.t("update.published")}: ${escapeHtml(data.published_at)}`);
		if (data.latest_version) bits.push(`v${escapeHtml(data.latest_version)}`);

		return `<div class="update-meta">${bits.join(" · ")}</div>`;
	}

	/** Release notes are Markdown from the release page — shown as plain lines. */
	function updateNotesHtml(notes) {
		if (!Array.isArray(notes) || notes.length === 0) return "";

		return (
			`<div class="update-notes"><h4>${escapeHtml(i18n.t("update.notes"))}</h4><ul>` +
			notes.map((line) => `<li>${escapeHtml(line)}</li>`).join("") +
			`</ul></div>`
		);
	}

	window.checkForUpdates = async () => {
		const statusEl = document.getElementById("update-status");
		if (!statusEl) return;
		statusEl.innerHTML = `<div class="alert alert-info">${escapeHtml(i18n.t("update.checking"))}</div>`;

		let body;
		try {
			body = await api.post(api.path("/api/update/check.php"));
		} catch (err) {
			statusEl.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("error.failed_check_updates", { error: err.message }))}</div>`;
			return;
		}

		const data = updatePayload(body);
		const staleNotice = data.stale
			? `<div class="alert alert-warning">${escapeHtml(i18n.t("update.stale"))}</div>`
			: "";

		if (body && body.success === false) {
			statusEl.innerHTML =
				`<div class="alert alert-error">${escapeHtml(body.message || i18n.t("update.check_failed"))}</div>` +
				staleNotice;
			return;
		}

		if (!data.update_available) {
			statusEl.innerHTML = `
                <div class="alert alert-success">
                    <strong>${escapeHtml(i18n.t("update.uptodate_title"))}</strong>
                    ${escapeHtml(data.message || i18n.t("update.uptodate_body"))}
                </div>
                ${updateMetaLine(data)}
                ${updateInstallBlockNotice()}
            `;
			return;
		}

		statusEl.innerHTML = `
            <div class="alert alert-success">
                <strong>${escapeHtml(i18n.t("update.available_title"))}</strong>
                ${escapeHtml(body.message || "")}
                <br><small>${escapeHtml(i18n.t("update.current", { version: data.current_version || "" }))}</small>
                <br><br>
                <button class="btn btn-primary" data-action="downloadUpdate" data-params='{"raw":"${escapeHtml(data.latest_version)}"}'>${escapeHtml(i18n.t("update.download"))}</button>
            </div>
            ${updateMetaLine(data)}
            ${updateNotesHtml(data.release_notes)}
            ${staleNotice}
            ${updateInstallBlockNotice()}
        `;
	};

	const downloadUpdate = async (version) => {
		const statusEl = document.getElementById("update-status");
		if (!statusEl) return;
		statusEl.innerHTML =
			'<div class="alert alert-info">Downloading update...</div>';
		try {
			const data = await api.postJson(api.path("/api/update/download.php"), {
				version,
			});
			if (!data.success) throw new Error(data.message);
			statusEl.innerHTML = `
                <div class="alert alert-info">
                    Update downloaded. Ready to apply.
                    <br><br>
                    <button class="btn btn-primary" data-action="applyUpdate" data-params='{"raw":"${escapeHtml(version)}"}'>Apply Update</button>
                </div>
            `;
		} catch (err) {
			statusEl.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("error.failed_download_update", { error: err.message }))}</div>`;
		}
	};
	registerAction("downloadUpdate", downloadUpdate);

	// Migration outcome of an applied update: the file swap succeeded, but a
	// post-update migration may have failed — that must not read as "all good".
	const migrationNotice = (migrations) => {
		if (!migrations || typeof migrations !== "object") return "";
		if (migrations.success === false) {
			return `<div class="alert alert-warning">
                <strong>Update applied, but a migration failed.</strong>
                ${escapeHtml(migrations.failed || "")} — see the CMS log (.logs/) before restoring the backup.
            </div>`;
		}
		if (!Array.isArray(migrations.applied) || migrations.applied.length === 0)
			return "";
		return `<div class="alert alert-info">Migrations applied: ${escapeHtml(migrations.applied.join(", "))}</div>`;
	};

	const applyUpdate = async (version) => {
		if (
			!(await showConfirm(
				`Apply update v${version}? A backup will be created automatically.`,
			))
		)
			return;
		const statusEl = document.getElementById("update-status");
		if (!statusEl) return;
		statusEl.innerHTML = '<div class="alert alert-info">Applying update...</div>';
		try {
			const data = await api.postJson(api.path("/api/update/apply.php"), {
				version,
			});
			if (!data.success) throw new Error(data.message);
			statusEl.innerHTML = `
                <div class="alert alert-success">
                    <strong>Update applied successfully!</strong> Version ${escapeHtml(version)} is now installed.
                    ${migrationNotice(data.migrations)}
                    <br><br>
                    <button class="btn btn-primary" data-action="manual:navigateTo" data-params='{"url":"/updates"}'>Refresh Page</button>
                </div>
            `;
		} catch (err) {
			statusEl.innerHTML = `<div class="alert alert-error">${escapeHtml(i18n.t("error.failed_apply_update", { error: err.message }))}</div>`;
		}
	};
	registerAction("applyUpdate", applyUpdate);
})();
