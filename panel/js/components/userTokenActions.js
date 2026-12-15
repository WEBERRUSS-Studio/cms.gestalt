/**
 * GODFILE-22 stage 1 — User Actions + API Token Actions (issue #130).
 *
 * The two adjacent clean regions of issue #111's remaining-mass map
 * ("clean-shaped (api + toast), same pattern as PR B") moved verbatim out
 * of app.js — together with the ad-hoc modal focus trio they exclusively
 * use (measured: every openAdhocModal/closeAdhocModal call site lives in
 * these two regions). The 15 actions reach the module through the registry
 * (registerAction — the registry needs no seam, the baseline's own words
 * for toggleSidebar); window.renderTokenTable stays the global it was
 * (routes/admin.js calls it — its baseline row is unchanged).
 *
 * Free variables, all window globals resolved at call time: escapeHtml,
 * i18n, store, router, showToast, showConfirm, showLoading, hideLoading,
 * registerAction, navigator, window (cms_username, BASE_URL). The one
 * declared resolution: contentArea — app.js's IIFE closure resolved here
 * the way components/extensionCards.js resolves it; the body line that
 * reads it stays verbatim.
 */
(() => {
	const contentArea = document.getElementById("content-area");

	// ── Ad-hoc modal focus (QUALITY-52 wave B) ─────────────────
	// The user/token modals are inserted ad-hoc (no trap, no lifecycle
	// wiring): focus stayed on the trigger while the modal sat open, and
	// closing dropped it to <body>. openAdhocModal records the opener and
	// moves focus into the modal's first field; closeAdhocModal hands focus
	// back when the opener is still on screen. The create-token flow chains
	// into the result modal, which focuses its own field — the hand-back
	// lands on the original opener after the result modal closes.
	const adhocModalOpeners = new Map();

	function openAdhocModal(modalId, html, focusSelector) {
		adhocModalOpeners.set(modalId, document.activeElement);
		contentArea.insertAdjacentHTML("beforeend", html);
		if (focusSelector) document.querySelector(focusSelector)?.focus();
	}

	function closeAdhocModal(modalId) {
		const opener = adhocModalOpeners.get(modalId);
		adhocModalOpeners.delete(modalId);
		document.getElementById(modalId)?.remove();
		if (opener && document.contains(opener)) opener.focus();
	}

	// ── User Actions ─────────────────────────────────────────

	const showCreateUserModal = () => {
		openAdhocModal(
			"create-user-modal",
			`
            <div class="modal-overlay" id="create-user-modal">
                <div class="modal">
                    <div class="modal-header">
                        <h3>Create New User</h3>
                        <button class="modal-close" data-action="closeCreateUserModal" aria-label="${escapeHtml(i18n.t("action.close"))}">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-field">
                            <label for="new-user-username">Username <span class="required">*</span></label>
                            <input type="text" id="new-user-username" placeholder="${i18n.t("login.username")}" autofocus>
                        </div>
                        <div class="form-field">
                            <label for="new-user-password">Password <span class="required">*</span></label>
                            <input type="password" id="new-user-password" placeholder="${i18n.t("user.new_password_placeholder")}">
                        </div>
                        <div class="form-field">
                            <label for="new-user-role">Role</label>
                            <select id="new-user-role">
                                <option value="mitarbeiter">Mitarbeiter (nur lesen)</option>
                                <option value="autor">Autor (erstellen & bearbeiten)</option>
                                <option value="redakteur">Redakteur (alle Inhalte, kein Struktur-Zugriff)</option>
                                <option value="admin">Admin (alles)</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" data-action="closeCreateUserModal">Cancel</button>
                        <button class="btn btn-primary" data-action="createUser">Create User</button>
                    </div>
                </div>
            </div>`,
			"#new-user-username",
		);
	};
	registerAction("showCreateUserModal", showCreateUserModal);

	const closeCreateUserModal = () => {
		closeAdhocModal("create-user-modal");
	};
	registerAction("closeCreateUserModal", closeCreateUserModal);

	const createUser = async () => {
		const username = document.getElementById("new-user-username").value.trim();
		const password = document.getElementById("new-user-password").value;
		const role = document.getElementById("new-user-role").value;

		if (!username) {
			showToast(i18n.t("toast.username_required"), "error");
			return;
		}
		if (!password) {
			showToast(i18n.t("toast.password_required"), "error");
			return;
		}

		showLoading();
		try {
			const result = await store.createUser({ username, password, role });
			if (result?.success) {
				showToast(`User "${username}" created successfully.`, "success");
				closeCreateUserModal();
				router.navigate("/users");
			} else {
				showToast(result?.message || "Failed to create user.", "error");
			}
		} finally {
			hideLoading();
		}
	};
	registerAction("createUser", createUser);

	const showEditUserModal = (username, role) => {
		// Map legacy role names from older configs to the canonical set
		const normalizedRole = { editor: "autor", user: "mitarbeiter" }[role] || role;
		contentArea.insertAdjacentHTML(
			"beforeend",
			`
            <div class="modal-overlay" id="edit-user-modal">
                <div class="modal">
                    <div class="modal-header">
                        <h3>Edit User</h3>
                        <button class="modal-close" data-action="closeEditUserModal">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div class="form-field">
                            <label>Username</label>
                            <input type="text" id="edit-user-username" value="${escapeHtml(username)}" readonly>
                        </div>
                        <div class="form-field">
                            <label>New Password (leave empty to keep current)</label>
                            <input type="password" id="edit-user-password" placeholder="${i18n.t("user.new_password_placeholder")}">
                        </div>
                        <div class="form-field">
                            <label>Role</label>
                            <select id="edit-user-role">
                                <option value="mitarbeiter" ${normalizedRole === "mitarbeiter" ? "selected" : ""}>Mitarbeiter (nur lesen)</option>
                                <option value="autor" ${normalizedRole === "autor" ? "selected" : ""}>Autor (erstellen & bearbeiten)</option>
                                <option value="redakteur" ${normalizedRole === "redakteur" ? "selected" : ""}>Redakteur (alle Inhalte, kein Struktur-Zugriff)</option>
                                <option value="admin" ${normalizedRole === "admin" ? "selected" : ""}>Admin (alles)</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" data-action="closeEditUserModal">Cancel</button>
                        <button class="btn btn-primary" data-action="updateUser" data-params='{"raw":"${escapeHtml(username)}"}'>Save Changes</button>
                    </div>
                </div>
            </div>`,
		);
	};
	registerAction("showEditUserModal", showEditUserModal);

	const closeEditUserModal = () => {
		document.getElementById("edit-user-modal")?.remove();
	};
	registerAction("closeEditUserModal", closeEditUserModal);

	const updateUser = async (username) => {
		const newPassword = document.getElementById("edit-user-password").value;
		const newRole = document.getElementById("edit-user-role").value;

		const data = { role: newRole };
		if (newPassword) {
			data.password = newPassword;
		}

		showLoading();
		try {
			const result = await store.updateUser(username, data);
			if (result?.success) {
				showToast(`User "${username}" updated successfully.`, "success");
				closeEditUserModal();
				router.navigate("/users");
			} else {
				showToast(result?.message || "Failed to update user.", "error");
			}
		} finally {
			hideLoading();
		}
	};
	registerAction("updateUser", updateUser);

	const deleteUserConfirm = async (username) => {
		if (
			!(await showConfirm(
				i18n.t("confirm.delete_user").replace("{username}", username),
			))
		)
			return;

		showLoading();
		try {
			const result = await store.deleteUser(username);
			if (result?.success) {
				showToast(`User "${username}" deleted.`, "success");
				router.navigate("/users");
			} else {
				showToast(result?.message || "Failed to delete user.", "error");
			}
		} finally {
			hideLoading();
		}
	};
	registerAction("deleteUserConfirm", deleteUserConfirm);

	// ── API Token Actions ────────────────────────────────────────────────────────
	window.renderTokenTable = () => {
		const tokens = store.state.apiTokens || [];
		const listEl = document.getElementById("api-token-list");
		const tbody = document.getElementById("token-tbody");
		if (!listEl || !tbody) return;

		// Zähler in der Sektions-Ueberschrift an die geladenen Tokens anpassen.
		const header = document.getElementById("token-list-header");
		if (header) header.textContent = i18n.t("heading.all_api_tokens", { count: tokens.length });

		// Leerzustand und Tabelle teilen sich den data-list-Container (E4):
		// genau einer ist sichtbar, gleiches Aussenmass.
		const table = listEl.querySelector("table");
		const emptyEl = document.getElementById("token-empty");
		listEl.style.display = "";

		if (!tokens.length) {
			if (table) table.style.display = "none";
			if (emptyEl) emptyEl.style.display = "";
			tbody.innerHTML = "";
			return;
		}

		if (table) table.style.display = "";
		if (emptyEl) emptyEl.style.display = "none";
		// The token name is author-supplied text: JSON.stringify alone is not safe
		// in a quoted attribute (a `'` closes it). QUALITY-29 pins the escapeHtml(
		// JSON.stringify(…)) idiom this file already uses for the same reason.
		tbody.innerHTML = tokens
			.map(
				(t) => `
		<tr>
			<td>
				<strong>${escapeHtml(t.name)}</strong>
				<br><small>${escapeHtml(t.id.slice(0, 8))}…</small>
			</td>
			<td><span class="badge">${t.permissions.includes("*") ? "*" : escapeHtml(t.permissions.join(", "))}</span></td>
			<td>${t.user_id ? escapeHtml(t.user_id) : i18n.t("token.any_user")}${t.user_id && t.user_id !== window.cms_username ? `<span class="badge" title="${escapeHtml(i18n.t("token.foreign_title"))}">${i18n.t("token.foreign")}</span>` : ""}</td>
			<td>${new Date(t.created_at * 1000).toLocaleDateString()}</td>
			<td>${t.expires_at ? new Date(t.expires_at * 1000).toLocaleDateString() : i18n.t("token.expires_never")}</td>
			<td>${t.last_used_at ? new Date(t.last_used_at * 1000).toLocaleDateString() : i18n.t("token.never")}</td>
			<td>
				<div class="row-actions">
					<button class="btn btn-outline btn-sm" data-action="rotateTokenConfirm"
						data-params='${escapeHtml(JSON.stringify({ raw: t.id, name: t.name, owner: t.user_id || "" }))}'
						title="${escapeHtml(i18n.t("token.rotate_title"))}">↻ ${i18n.t("token.rotate")}</button>
					<button class="btn btn-danger btn-sm" data-action="revokeTokenConfirm"
						data-params='${escapeHtml(JSON.stringify({ raw: t.id, name: t.name, owner: t.user_id || "" }))}'>${i18n.t("token.revoke")}</button>
				</div>
			</td>
		</tr>`,
			)
			.join("");
	};

	// ── MCP token preset (MCP-06) ─────────────────────────────────
	// The normed working set mirrors the write scope the MCP tests mint
	// (McpDraftWriteTest::mintWriteToken): the surface pair plus the
	// domains the tools check. The role intersection (MCP-02) trims it at
	// check time — the preset fills the form, it does not grant anything.
	// Checking it also sets an expiry when none is chosen: the mcp.*
	// namespace requires a finite one (MCP-02), and the preset makes that
	// refusal un-reachable by UI flow rather than by error message.
	const MCP_WORKING_SCOPE = [
		"mcp.read",
		"mcp.draft.write",
		"entry.view",
		"entry.create",
		"entry.edit",
		"page.view",
		"page.create",
		"page.edit",
		"file.view",
		"file.edit",
		"collection.view",
	];

	const applyMcpPreset = (checkbox) => {
		if (!checkbox?.checked) return;
		const perms = document.getElementById("token-permissions");
		if (perms) perms.value = MCP_WORKING_SCOPE.join(", ");
		const expires = document.getElementById("token-expires");
		if (expires && !expires.value) {
			expires.value = new Date(Date.now() + 30 * 86400 * 1000)
				.toISOString()
				.slice(0, 10);
		}
	};

	const showCreateTokenModal = () => {
		const existing = document.getElementById("create-token-modal");
		if (existing) existing.remove();

		openAdhocModal(
			"create-token-modal",
			`
			<div class="modal-overlay" id="create-token-modal">
				<div class="modal modal-lg">
					<div class="modal-header">
						<h3>${i18n.t("heading.create_api_token")}</h3>
						<button class="modal-close" data-action="closeCreateTokenModal" aria-label="${escapeHtml(i18n.t("action.close"))}">&times;</button>
					</div>
					<div class="modal-body">
						<form id="create-token-form">
							<div class="form-field">
								<label for="token-name">${i18n.t("token.name")} <span class="required">*</span></label>
								<input type="text" id="token-name" required placeholder="ci-deploy">
								<small class="hint">${i18n.t("token.name_hint")}</small>
							</div>
							<div class="form-field">
								<label for="token-permissions">${i18n.t("token.permissions")} <span class="required">*</span></label>
								<textarea id="token-permissions" rows="2" placeholder="page.view, entry.edit — or * for all"></textarea>
								<small class="hint">${i18n.t("token.permissions_hint")}</small>
							</div>
							<div class="form-field">
								<label>
									<input type="checkbox" id="token-preset-mcp">
									${i18n.t("token.mcp_preset")}
								</label>
								<small class="hint">${i18n.t("token.mcp_preset_hint")}</small>
							</div>
							<div class="form-row">
								<div class="form-field">
									<label for="token-user">${i18n.t("token.user_id_label")}</label>
									<input type="text" id="token-user" placeholder="${i18n.t("token.user")}" value="${escapeHtml(window.cms_username || "")}">
									<small class="hint">${i18n.t("token.user_hint")}</small>
								</div>
								<div class="form-field">
									<label for="token-expires">${i18n.t("token.expires_at_label")}</label>
									<input type="date" id="token-expires">
									<small class="hint">${i18n.t("token.expires_hint")}</small>
								</div>
							</div>
						</form>
					</div>
					<div class="modal-footer">
						<button class="btn btn-outline" data-action="closeCreateTokenModal">${i18n.t("action.cancel")}</button>
						<button class="btn btn-primary" data-action="createApiToken">${i18n.t("action.create")}</button>
					</div>
				</div>
			</div>`,
			"#token-name",
		);
		document
			.getElementById("token-preset-mcp")
			?.addEventListener("change", (event) =>
				applyMcpPreset(event.target),
			);
	};
	registerAction("showCreateTokenModal", showCreateTokenModal);

	const closeCreateTokenModal = () => {
		closeAdhocModal("create-token-modal");
	};
	registerAction("closeCreateTokenModal", closeCreateTokenModal);

	const createApiToken = async () => {
		const name = document.getElementById("token-name")?.value?.trim();
		if (!name) {
			showToast(i18n.t("token.name_required"), "error");
			return;
		}

		// The permission list is required (API-04, Decision 0092 §4): the
		// panel refuses before the request the same way the endpoint refuses
		// on the wire — the door says the rule, both ends.
		const permsRaw =
			document.getElementById("token-permissions")?.value?.trim() || "";
		if (!permsRaw) {
			showToast(i18n.t("token.permissions_required"), "error");
			return;
		}
		const permissions = permsRaw
			.split(",")
			.map((p) => p.trim())
			.filter(Boolean);
		const userId = document.getElementById("token-user")?.value?.trim() || "";
		const expiresRaw = document.getElementById("token-expires")?.value;
		const expiresAt = expiresRaw
			? Math.floor(new Date(expiresRaw + "T23:59:59").getTime() / 1000)
			: null;

		// The mcp.* namespace requires a finite expiry (MCP-02): the endpoint
		// refuses the shape with a 400 — the panel refuses it before the
		// request, so the refusal is not an error message but a missing date.
		if (
			permissions.some((p) => p.startsWith("mcp.")) &&
			!expiresAt
		) {
			showToast(i18n.t("token.mcp_expiry_required"), "error");
			return;
		}

		try {
			const token = await store.createApiToken({
				name,
				permissions,
				user_id: userId,
				expires_at: expiresAt,
			});

			closeCreateTokenModal();
			showTokenResultModal(token);
			await store.loadApiTokens();
			window.renderTokenTable();
			showToast(i18n.t("toast.api_token_created"), "success");
		} catch (err) {
			showToast(err.message, "error");
		}
	};
	registerAction("createApiToken", createApiToken);

	const showTokenResultModal = (token, titleKey = "token.result_title") => {
		const existing = document.getElementById("token-result-modal");
		if (existing) existing.remove();

		openAdhocModal(
			"token-result-modal",
			`
			<div class="modal-overlay" id="token-result-modal">
				<div class="modal modal-lg">
					<div class="modal-header">
						<h3>${i18n.t(titleKey)}</h3>
						<button class="modal-close" data-action="closeTokenResultModal" aria-label="${escapeHtml(i18n.t("action.close"))}">&times;</button>
					</div>
					<div class="modal-body">
						<p class="hint">${i18n.t("token.result_hint")}</p>
						<div class="form-field">
							<input type="text" id="token-plaintext" readonly value="${token.token}"
								style="font-family:monospace;font-size:0.85rem">
						</div>
						<p><small>${i18n
							.t("token.usage_example")
							.replace("{token}", token.token)
							.replace("{base}", window.BASE_URL || "")}</small></p>
					</div>
					<div class="modal-footer">
						<button class="btn btn-outline" data-action="copyTokenValue">${i18n.t("action.copy")}</button>
						<button class="btn btn-primary" data-action="closeTokenResultModal">${i18n.t("action.close")}</button>
					</div>
				</div>
			</div>`,
			"#token-plaintext",
		);
	};
	registerAction("showTokenResultModal", showTokenResultModal);

	const closeTokenResultModal = () => {
		closeAdhocModal("token-result-modal");
	};
	registerAction("closeTokenResultModal", closeTokenResultModal);

	const copyTokenValue = async () => {
		const input = document.getElementById("token-plaintext");
		if (!input) return;
		try {
			await navigator.clipboard.writeText(input.value);
			showToast(i18n.t("token.copied"), "success");
		} catch {
			input.select();
			showToast(i18n.t("token.copy_failed"), "error");
		}
	};
	registerAction("copyTokenValue", copyTokenValue);

	const rotateTokenConfirm = async (tokenId, name, _el) => {
		const confirmed = await showConfirm(
			i18n.t("confirm.rotate_token").replace("{name}", name),
		);
		if (!confirmed) return;
		try {
			const token = await store.rotateApiToken(tokenId);
			showTokenResultModal(token, "token.rotated_title");
			await store.loadApiTokens();
			window.renderTokenTable();
			showToast(i18n.t("toast.api_token_rotated"), "success");
		} catch (err) {
			showToast(err.message, "error");
		}
	};
	registerAction("rotateTokenConfirm", rotateTokenConfirm);

	const revokeTokenConfirm = async (tokenId, name, owner, _el) => {
		// SEC-06: the admin revoke door — revoking a FOREIGN token names the
		// owner in the confirm, so the incident-response act is deliberate.
		const foreign = owner && owner !== window.cms_username;
		const confirmed = await showConfirm(
			foreign
				? i18n
						.t("confirm.revoke_token_foreign")
						.replace("{name}", name)
						.replace("{owner}", owner)
				: i18n.t("confirm.revoke_token").replace("{name}", name),
		);
		if (!confirmed) return;
		try {
			await store.revokeApiToken(tokenId);
			await store.loadApiTokens();
			window.renderTokenTable();
			showToast(i18n.t("toast.api_token_revoked"), "success");
		} catch (err) {
			showToast(err.message, "error");
		}
	};
	registerAction("revokeTokenConfirm", revokeTokenConfirm);
})();
