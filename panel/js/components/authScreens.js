/**
 * GODFILE-22 stage 4 — Auth Screens + Navigation (issue #189).
 *
 * The four adjacent sections moved out of app.js: the Login wiring (the
 * submit handler), the Logout button, the Navigation active-state toggle and
 * the Show/hide screens functions (showApp, showLogin). The region body is
 * verbatim (one chunk, 104-170).
 *
 * The six DOM references the region read (loginScreen, appEl, loginForm,
 * loginError, logoutBtn, navLinks) resolve here against the same static DOM
 * — the utilities.js precedent (navLinks: "the component resolves it against
 * the same static DOM query"); the fixtures are static markup in
 * panel/index.php and the script runs at the end of the body, so the
 * getElementById calls resolve at load time, like app.js's did. The listeners
 * attach at component parse time — after app.js, before DOMContentLoaded —
 * the same lifecycle point the delegation listeners already use.
 *
 * showApp + showLogin publish for init() (app.js reads them bare at call
 * time — the fileArea.js precedent); the two names are pre-declared in
 * issue #189. i18n + store are window globals, read bare.
 */
(() => {

	// The six DOM references the region read — resolved against the same
	// static DOM query (the utilities.js precedent; see the header).
	const loginScreen = document.getElementById("login-screen");
	const appEl = document.getElementById("app");
	const loginForm = document.getElementById("login-form");
	const loginError = document.getElementById("login-error");
	const logoutBtn = document.getElementById("logout-btn");
	const navLinks = document.querySelectorAll(".nav-link");

	// ── Login ────────────────────────────────────────────────

	function resetLoginButton(btn) {
		if (!btn) return;
		btn.disabled = false;
		btn.textContent = i18n.t("sign-in");
	}

	function restoreSessionReturn() {
		const returnPath = window.api?.consumeSessionReturn?.();
		if (returnPath === null || returnPath === undefined) return;
		router.replaceCurrentPath(router.validatedReturnPath(returnPath));
	}

	async function reloadAfterLogin(btn) {
		if (store.get("editorDirty") && !store.get("saveInProgress")) {
			const confirmed =
				typeof window.showConfirm === "function" &&
				(await window.showConfirm(
					i18n.t("confirm.discard_unsaved"),
					i18n.t("confirm.discard_title"),
				));
			if (!confirmed) {
				resetLoginButton(btn);
				return;
			}
			// The explicit dialog authorizes the discard. Clear the existing dirty
			// flag so its native beforeunload guard cannot ask a second time.
			store.set("editorDirty", false, { silent: true });
		}
		restoreSessionReturn();
		window.location.reload();
	}

	if (loginForm) {
		loginForm.addEventListener("submit", async (e) => {
			e.preventDefault();

			const btn = loginForm.querySelector('button[type="submit"]');
			if (btn) {
				btn.disabled = true;
				btn.textContent = i18n.t("login.signing_in");
			}

			const username = document.getElementById("username").value;
			const password = document.getElementById("password").value;
			if (window.api?.sessionExpired) {
				// Clearing the session cookie also invalidates the token the old
				// document carried. Refresh it before the credential POST; the
				// normal login path deliberately stays byte-for-byte unchanged.
				await window.api.refreshCsrfToken();
			}
			const success = await store.login(username, password);

			if (success) {
				// Reload so panel/index.php creates a fresh CSRF token in the new
				// session (session_regenerate_id on login invalidates the old token).
				await reloadAfterLogin(btn);
			} else {
				if (btn) {
					btn.disabled = false;
					btn.textContent = i18n.t("sign-in");
				}
				loginError.textContent = store.get("error") || i18n.t("error.login_failed");
				loginError.classList.remove("is-hidden");
				// PANELUI-10: focus lands on the revealed error — keyboard
				// users arrive here instead of BODY; role="alert" (the real
				// markup's) announces the content change to assistive tech.
				loginError.focus();
			}
		});
	}

	// ── Logout ───────────────────────────────────────────────

	if (logoutBtn) {
		logoutBtn.addEventListener("click", () => store.logout());
	}

	// ── Navigation ───────────────────────────────────────────

	navLinks.forEach((link) => {
		link.addEventListener("click", () => {
			navLinks.forEach((l) => l.classList.remove("active"));
			link.classList.add("active");
		});
	});

	// ── Show / hide screens ──────────────────────────────────

	function showApp(username) {
		loginScreen.classList.remove("active");
		loginScreen.classList.add("is-hidden");
		appEl.classList.add("active");
		appEl.classList.remove("is-hidden");

		const usernameEl = appEl.querySelector(".username");
		if (usernameEl && username) {
			usernameEl.textContent = username;
		}
	}

	function showLogin() {
		appEl.classList.remove("active");
		appEl.classList.add("is-hidden");
		loginScreen.classList.add("active");
		loginScreen.classList.remove("is-hidden");
		if (loginError) loginError.classList.add("is-hidden");
		document.getElementById("username")?.focus();
	}
	// GODFILE-22 stage 4 (issue #189): the two publications init() reads
	// bare at call time (pre-declared; the fileArea.js precedent).
	window.showApp = showApp;
	window.showLogin = showLogin;
})();
