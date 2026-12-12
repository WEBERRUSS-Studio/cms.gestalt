/**
 * GODFILE-22 stage 1 — Password Change (issue #130).
 *
 * The region issue #111's remaining-mass map measured (80 lines, verdict
 * "trivial once setActiveNav seamed") moved verbatim out of app.js: the
 * change-password page and its submit handler. Both were already window
 * globals (window.changePassword, window.renderChangePasswordPage — the
 * /change-password route maps the latter at registration time) and move
 * with the region; their baseline rows survive (the seam scan covers
 * components/).
 *
 * Free variables, all window globals resolved at call time: showToast,
 * i18n, store (store.js), router, showLoading, hideLoading, setActiveNav
 * (the enablement seam, cut 9), setBreadcrumbs, document. The two declared
 * resolutions: contentArea + pageTitle — stable DOM elements, resolved the
 * way components/extensionCards.js resolves them; the body lines that read
 * them stay verbatim.
 */
(() => {
	const contentArea = document.getElementById("content-area");
	const pageTitle = document.getElementById("page-title");

	// ── Password Change ─────────────────────────────────────

	window.changePassword = async () => {
		const currentPassword = document.getElementById("current-password").value;
		const newPassword = document.getElementById("new-password").value;
		const confirmPassword = document.getElementById("confirm-password").value;

		if (!currentPassword || !newPassword || !confirmPassword) {
			showToast(i18n.t("toast.all_fields_required"), "error");
			return;
		}

		if (newPassword !== confirmPassword) {
			showToast(i18n.t("toast.passwords_do_not_match"), "error");
			return;
		}

		showLoading();
		try {
			const result = await store.changePassword(
				currentPassword,
				newPassword,
				confirmPassword,
			);
			if (result?.success) {
				showToast(i18n.t("toast.password_changed"), "success");
				router.navigate("/dashboard");
			} else {
				showToast(
					result?.message || i18n.t("error.failed_change_password"),
					"error",
				);
			}
		} finally {
			hideLoading();
		}
	};

	window.renderChangePasswordPage = async () => {
		setActiveNav("change-password");
		pageTitle.textContent = i18n.t("page.change_password");
		setBreadcrumbs([{ label: i18n.t("page.change_password") }]);

		contentArea.innerHTML = `
			<div class="card">
				<div class="card-header">
					<h3>${i18n.t("page.change_password")}</h3>
				</div>
				<div class="card-body">
					<form id="change-password-form">
						<div class="form-group">
							<label for="current-password">${i18n.t("form.current_password")}</label>
							<input type="password" id="current-password" required autocomplete="current-password">
						</div>
						<div class="form-group">
							<label for="new-password">${i18n.t("form.new_password")}</label>
							<input type="password" id="new-password" required autocomplete="new-password" minlength="8">
							<small class="form-text">${i18n.t("form.password_requirements")}</small>
						</div>
						<div class="form-group">
							<label for="confirm-password">${i18n.t("form.confirm_password")}</label>
							<input type="password" id="confirm-password" required autocomplete="new-password">
						</div>
						<div class="form-actions">
							<button type="submit" class="btn btn-primary">${i18n.t("form.change_password")}</button>
						</div>
					</form>
				</div>
			</div>
		`;
		// CSP blocks inline onsubmit="" attributes, so this replaces what used
		// to be onsubmit="event.preventDefault(); window.changePassword();" —
		// without it, submitting this form silently did nothing.
		document
			.getElementById("change-password-form")
			?.addEventListener("submit", (e) => {
				e.preventDefault();
				window.changePassword();
			});
	};

})();
