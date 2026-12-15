/**
 * GODFILE-22 stage 1 — the User Actions + API Token Actions module
 * (issue #130).
 *
 * The two adjacent clean regions of issue #111's remaining-mass map moved
 * verbatim out of app.js into components/userTokenActions.js, together
 * with the ad-hoc modal focus trio they exclusively use. The module is a
 * classic-script IIFE; the 15 actions reach it through the registry
 * (registerAction — the handlers are captured at require time, the
 * panelSettingsTabs shape), window.renderTokenTable stays the global it
 * was. This spec is the cut's net: the registration pins and the
 * behaviour evaluated for real, with the window deps mocked in the shape
 * the module resolves them.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "userTokenActions.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");

// tests/setup.js mocks document.getElementById to null; the component
// resolves contentArea at load time and the modals live in the real DOM —
// the house restoration (the panelChrome spec carries the same shape).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);

const FIXTURE_HTML =
	'<div id="content-area"></div>' +
	'<div id="token-list-header"></div>' +
	'<div id="api-token-list"><table><tbody id="token-tbody"></tbody></table>' +
	'<div id="token-empty"></div></div>';
document.body.innerHTML = FIXTURE_HTML;

const registered = new Map();
global.registerAction = (name, handler) => registered.set(name, handler);
global.window.registerAction = global.registerAction;

const i18n = {
	t: (key, params) => (params ? `${key}${JSON.stringify(params)}` : `t:${key}`),
};
const store = {
	state: { apiTokens: [] },
	createUser: jest.fn(),
	updateUser: jest.fn(),
	deleteUser: jest.fn(),
	createApiToken: jest.fn(),
	loadApiTokens: jest.fn(),
	revokeApiToken: jest.fn(),
	rotateApiToken: jest.fn(),
};
const router = { navigate: jest.fn() };
const showToast = jest.fn();
const showConfirm = jest.fn();
const showLoading = jest.fn();
const hideLoading = jest.fn();

global.i18n = i18n;
global.store = store;
global.router = router;
global.showToast = showToast;
global.showConfirm = showConfirm;
global.showLoading = showLoading;
global.hideLoading = hideLoading;
global.escapeHtml = (s) => String(s ?? "");

require("../panel/js/components/userTokenActions.js");

beforeEach(() => {
	for (const fn of Object.values(store)) {
		if (typeof fn.mockReset === "function") fn.mockReset();
	}
	router.navigate.mockReset();
	showToast.mockReset();
	showConfirm.mockReset();
	showLoading.mockReset();
	hideLoading.mockReset();
	// The component resolved contentArea at load time — the container must
	// survive; the per-test cleanup removes the ad-hoc modals and resets the
	// token fixture's state instead of rebuilding the tree.
	document.querySelectorAll(".modal-overlay").forEach((el) => el.remove());
	document.getElementById("token-tbody").innerHTML = "";
	document.getElementById("token-empty").style.display = "";
	document
		.getElementById("api-token-list")
		.querySelector("table").style.display = "";
	document.getElementById("token-list-header").textContent = "";
	store.state.apiTokens = [];
});

const act = (name, ...args) => registered.get(name)(...args);

describe("userTokenActions.js — the module seam (GODFILE-22 stage 1)", () => {
	test("the regions left app.js without a trace", () => {
		expect(appSource).not.toContain("openAdhocModal");
		expect(appSource).not.toContain('registerAction("deleteUserConfirm"');
		expect(appSource).not.toContain("window.renderTokenTable =");
	});

	test("the 15 actions register through the registry", () => {
		const expected = [
			"showCreateUserModal",
			"closeCreateUserModal",
			"createUser",
			"showEditUserModal",
			"closeEditUserModal",
			"updateUser",
			"deleteUserConfirm",
			"showCreateTokenModal",
			"closeCreateTokenModal",
			"createApiToken",
			"showTokenResultModal",
			"closeTokenResultModal",
			"copyTokenValue",
			"rotateTokenConfirm",
			"revokeTokenConfirm",
		];
		for (const name of expected) {
			expect(typeof registered.get(name)).toBe("function");
		}
	});

	test("renderTokenTable stays the window global it was", () => {
		expect(typeof window.renderTokenTable).toBe("function");
		expect(moduleSource).toContain("window.renderTokenTable =");
	});

	test("the components glob wires it", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("the ad-hoc modal focus trio — evaluated for real", () => {
	test("open records the opener, inserts the modal, focuses the field", () => {
		const trigger = document.createElement("button");
		document.body.appendChild(trigger);
		trigger.focus();
		act("showCreateUserModal");
		expect(document.getElementById("create-user-modal")).not.toBeNull();
		expect(document.activeElement).toBe(
			document.getElementById("new-user-username"),
		);
		act("closeCreateUserModal");
		expect(document.getElementById("create-user-modal")).toBeNull();
		// The hand-back lands on the original opener.
		expect(document.activeElement).toBe(trigger);
	});

	test("a second open of the same modal replaces it, not stacks", () => {
		act("showCreateTokenModal");
		act("showCreateTokenModal");
		expect(
			document.querySelectorAll("#create-token-modal").length,
		).toBe(1);
		act("closeCreateTokenModal");
	});
});

describe("User Actions — evaluated for real", () => {
	const openUserModal = () => {
		act("showCreateUserModal");
		document.getElementById("new-user-username").value = "alice";
		document.getElementById("new-user-password").value = "secret123";
		document.getElementById("new-user-role").value = "autor";
	};

	test("createUser: an empty username stops with the i18n error", async () => {
		act("showCreateUserModal");
		document.getElementById("new-user-username").value = "  ";
		document.getElementById("new-user-password").value = "x";
		await act("createUser");
		expect(showToast).toHaveBeenCalledWith("t:toast.username_required", "error");
		expect(store.createUser).not.toHaveBeenCalled();
	});

	test("createUser: an empty password stops with the i18n error", async () => {
		act("showCreateUserModal");
		document.getElementById("new-user-username").value = "alice";
		document.getElementById("new-user-password").value = "";
		await act("createUser");
		expect(showToast).toHaveBeenCalledWith("t:toast.password_required", "error");
		expect(store.createUser).not.toHaveBeenCalled();
	});

	test("createUser: success toasts, closes the modal, navigates", async () => {
		openUserModal();
		store.createUser.mockResolvedValue({ success: true });
		await act("createUser");
		expect(store.createUser).toHaveBeenCalledWith({
			username: "alice",
			password: "secret123",
			role: "autor",
		});
		expect(showToast).toHaveBeenCalledWith(
			'User "alice" created successfully.',
			"success",
		);
		expect(document.getElementById("create-user-modal")).toBeNull();
		expect(router.navigate).toHaveBeenCalledWith("/users");
		expect(showLoading).toHaveBeenCalled();
		expect(hideLoading).toHaveBeenCalled();
	});

	test("createUser: a failure surfaces the store's message", async () => {
		openUserModal();
		store.createUser.mockResolvedValue({ success: false, message: "Taken." });
		await act("createUser");
		expect(showToast).toHaveBeenCalledWith("Taken.", "error");
		expect(router.navigate).not.toHaveBeenCalled();
	});

	test("showEditUserModal maps the legacy role names", () => {
		act("showEditUserModal", "alice", "editor");
		const selected = document
			.querySelector("#edit-user-role option[selected]")
			.value;
		expect(selected).toBe("autor");
		act("closeEditUserModal");
		act("showEditUserModal", "bob", "user");
		expect(
			document.querySelector("#edit-user-role option[selected]").value,
		).toBe("mitarbeiter");
		act("closeEditUserModal");
	});

	test("updateUser: the password joins the payload only when set", async () => {
		act("showEditUserModal", "alice", "autor");
		document.getElementById("edit-user-password").value = "";
		document.getElementById("edit-user-role").value = "admin";
		store.updateUser.mockResolvedValue({ success: true });
		await act("updateUser", "alice");
		expect(store.updateUser).toHaveBeenCalledWith("alice", { role: "admin" });

		// The success closed the modal — reopen for the second leg.
		act("showEditUserModal", "alice", "admin");
		document.getElementById("edit-user-password").value = "newsecret";
		document.getElementById("edit-user-role").value = "admin";
		await act("updateUser", "alice");
		expect(store.updateUser).toHaveBeenCalledWith("alice", {
			role: "admin",
			password: "newsecret",
		});
	});

	test("deleteUserConfirm: the confirm gate holds the store", async () => {
		showConfirm.mockResolvedValue(false);
		await act("deleteUserConfirm", "alice");
		expect(store.deleteUser).not.toHaveBeenCalled();
		showConfirm.mockResolvedValue(true);
		store.deleteUser.mockResolvedValue({ success: true });
		await act("deleteUserConfirm", "alice");
		// The body interpolates through .replace on the t() result — the mock's
		// plain key carries no placeholder, so the replace is a no-op.
		expect(showConfirm).toHaveBeenCalledWith("t:confirm.delete_user");
		expect(store.deleteUser).toHaveBeenCalledWith("alice");
		expect(showToast).toHaveBeenCalledWith('User "alice" deleted.', "success");
	});
});

describe("API Token Actions — evaluated for real", () => {
	const token = (over = {}) => ({
		id: "abcd1234efgh5678",
		name: "ci-deploy",
		permissions: ["content.read"],
		user_id: "",
		created_at: 1765000000,
		expires_at: null,
		...over,
	});

	test("renderTokenTable: rows carry the name, badge, user, dates, actions", () => {
		store.state.apiTokens = [token()];
		window.renderTokenTable();
		const html = document.getElementById("token-tbody").innerHTML;
		expect(html).toContain("<strong>ci-deploy</strong>");
		expect(html).toContain("abcd1234");
		expect(html).toContain("content.read");
		expect(html).toContain("t:token.any_user");
		expect(html).toContain('data-action="rotateTokenConfirm"');
		expect(html).toContain('data-action="revokeTokenConfirm"');
		expect(document.getElementById("token-list-header").textContent).toBe(
			'heading.all_api_tokens{"count":1}',
		);
	});

	test("renderTokenTable: the last-used column — a used token shows its date, an unused one the never label (MCP-06)", () => {
		const used = 1765000000 + 86400;
		store.state.apiTokens = [
			token({ last_used_at: used }),
			token({ id: "9999zzzz", name: "never-used", last_used_at: 0 }),
		];
		window.renderTokenTable();
		const html = document.getElementById("token-tbody").innerHTML;
		expect(html).toContain(
			new Date(used * 1000).toLocaleDateString(),
		);
		expect(html).toContain("t:token.never");
	});

	test("renderTokenTable: the empty state shows the empty block, hides the table", () => {
		store.state.apiTokens = [];
		window.renderTokenTable();
		const list = document.getElementById("api-token-list");
		expect(list.querySelector("table").style.display).toBe("none");
		expect(document.getElementById("token-empty").style.display).toBe("");
		expect(document.getElementById("token-tbody").innerHTML).toBe("");
	});

	test("renderTokenTable: a missing fixture does not throw", () => {
		// Remove only the token fixture — the element (with its table/tbody)
		// goes back after, so the load-time-resolved contentArea and the
		// fixture state survive for the tests after this one.
		const list = document.getElementById("api-token-list");
		list.remove();
		expect(() => window.renderTokenTable()).not.toThrow();
		document.body.appendChild(list);
	});

	test("createApiToken: an empty name stops with the i18n error", async () => {
		act("showCreateTokenModal");
		document.getElementById("token-name").value = "  ";
		await act("createApiToken");
		expect(showToast).toHaveBeenCalledWith("t:token.name_required", "error");
		expect(store.createApiToken).not.toHaveBeenCalled();
	});

	test("createApiToken: permissions split/trim/filter, then the result chain", async () => {
		act("showCreateTokenModal");
		document.getElementById("token-name").value = " ci-deploy ";
		document.getElementById("token-permissions").value = " content.read , ,content.write ";
		document.getElementById("token-user").value = "alice";
		document.getElementById("token-expires").value = "";
		const created = { token: "plaintext-token" };
		store.createApiToken.mockResolvedValue(created);
		await act("createApiToken");
		expect(store.createApiToken).toHaveBeenCalledWith({
			name: "ci-deploy",
			permissions: ["content.read", "content.write"],
			user_id: "alice",
			expires_at: null,
		});
		expect(store.loadApiTokens).toHaveBeenCalled();
		expect(typeof window.renderTokenTable).toBe("function");
		expect(showToast).toHaveBeenCalledWith("t:toast.api_token_created", "success");
		// The result modal chained open, showing the plaintext.
		expect(document.getElementById("token-plaintext").value).toBe(
			"plaintext-token",
		);
		act("closeTokenResultModal");
	});

	test("createApiToken: empty permissions stop with the i18n error (API-04)", async () => {
		act("showCreateTokenModal");
		document.getElementById("token-name").value = "ci";
		document.getElementById("token-permissions").value = "  ";
		await act("createApiToken");
		expect(showToast).toHaveBeenCalledWith("t:token.permissions_required", "error");
		expect(store.createApiToken).not.toHaveBeenCalled();
	});

	test("createApiToken: a thrown error surfaces its message", async () => {
		act("showCreateTokenModal");
		document.getElementById("token-name").value = "ci";
		document.getElementById("token-permissions").value = "page.view";
		store.createApiToken.mockRejectedValue(new Error("denied"));
		await act("createApiToken");
		expect(showToast).toHaveBeenCalledWith("denied", "error");
	});

	test("copyTokenValue: the clipboard path toasts; the failure selects the input", async () => {
		const writeText = jest.fn().mockResolvedValue(undefined);
		global.navigator.clipboard = { writeText };
		act("showTokenResultModal", { token: "abc123" });
		const input = document.getElementById("token-plaintext");
		input.value = "abc123";
		const select = jest.fn();
		input.select = select;
		await act("copyTokenValue");
		expect(writeText).toHaveBeenCalledWith("abc123");
		expect(showToast).toHaveBeenCalledWith("t:token.copied", "success");

		writeText.mockRejectedValue(new Error("no clipboard"));
		await act("copyTokenValue");
		expect(select).toHaveBeenCalled();
		expect(showToast).toHaveBeenCalledWith("t:token.copy_failed", "error");
	});

	test("rotateTokenConfirm: the confirm gate holds the store; success chains", async () => {
		showConfirm.mockResolvedValue(false);
		await act("rotateTokenConfirm", "id1", "ci");
		expect(store.rotateApiToken).not.toHaveBeenCalled();

		showConfirm.mockResolvedValue(true);
		store.rotateApiToken.mockResolvedValue({ token: "rotated" });
		await act("rotateTokenConfirm", "id1", "ci");
		expect(store.rotateApiToken).toHaveBeenCalledWith("id1");
		expect(document.getElementById("token-result-modal")).not.toBeNull();
		expect(document.getElementById("token-plaintext").value).toBe("rotated");
		expect(store.loadApiTokens).toHaveBeenCalled();
		expect(showToast).toHaveBeenCalledWith("t:toast.api_token_rotated", "success");
		act("closeTokenResultModal");
	});

	test("revokeTokenConfirm: the confirm gate holds the store; success toasts", async () => {
		showConfirm.mockResolvedValue(false);
		await act("revokeTokenConfirm", "id1", "ci");
		expect(store.revokeApiToken).not.toHaveBeenCalled();

		showConfirm.mockResolvedValue(true);
		await act("revokeTokenConfirm", "id1", "ci");
		expect(store.revokeApiToken).toHaveBeenCalledWith("id1");
		expect(store.loadApiTokens).toHaveBeenCalled();
		expect(showToast).toHaveBeenCalledWith("t:toast.api_token_revoked", "success");
	});

	test("SEC-06: the table marks foreign ownership with a badge", () => {
		global.window.cms_username = "tester";
		store.state.apiTokens = [
			{ id: "tok_a", name: "own", permissions: ["*"], user_id: "tester", created_at: 1, expires_at: null, last_used_at: null },
			{ id: "tok_b", name: "agent", permissions: ["*"], user_id: "anna", created_at: 2, expires_at: null, last_used_at: null },
		];
		window.renderTokenTable();
		const html = document.getElementById("token-tbody").innerHTML;
		// One badge, on the foreign row only (the title key carries a suffix
		// the word-boundary excludes).
		expect(html.match(/t:token\.foreign\b/g)).toHaveLength(1);
		expect(html).toContain("t:token.foreign_title");
	});

	test("SEC-06: revoking a foreign token confirms naming the owner", async () => {
		global.window.cms_username = "tester";
		showConfirm.mockResolvedValue(true);
		store.revokeApiToken.mockResolvedValue({ success: true });
		await act("revokeTokenConfirm", "tok_b", "agent", "anna");
		expect(showConfirm.mock.calls[0][0]).toBe("t:confirm.revoke_token_foreign");
		expect(store.revokeApiToken).toHaveBeenCalledWith("tok_b");
	});

	test("SEC-06: revoking one's own token keeps the plain confirm", async () => {
		global.window.cms_username = "tester";
		showConfirm.mockResolvedValue(false);
		await act("revokeTokenConfirm", "tok_a", "own", "tester");
		expect(showConfirm.mock.calls[0][0]).toBe("t:confirm.revoke_token");
		expect(store.revokeApiToken).not.toHaveBeenCalled();
	});

	test("revokeTokenConfirm: a thrown error surfaces its message", async () => {
		showConfirm.mockResolvedValue(true);
		store.revokeApiToken.mockRejectedValue(new Error("gone wrong"));
		await act("revokeTokenConfirm", "id1", "ci");
		expect(showToast).toHaveBeenCalledWith("gone wrong", "error");
	});
});

describe("MCP token preset (MCP-06) — the deliberate gesture", () => {
	// The normed working set mirrors the write-scope the MCP tests mint
	// (McpDraftWriteTest::mintWriteToken): the surface pair plus the
	// domains the tools check. The role intersection (MCP-02) trims it
	// at check time — the preset fills, it does not grant.
	const WORKING_SCOPE = [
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

	test("the preset checkbox fills the normed working scope and an expiry", () => {
		act("showCreateTokenModal");
		const preset = document.getElementById("token-preset-mcp");
		expect(preset).not.toBeNull();
		preset.checked = true;
		preset.dispatchEvent(new Event("change", { bubbles: true }));

		const perms = document.getElementById("token-permissions").value;
		for (const perm of WORKING_SCOPE) {
			expect(perms).toContain(perm);
		}
		// The mcp.* namespace requires a finite expiry (MCP-02) — the
		// preset makes the refusal un-reachable: a date is set.
		const expires = document.getElementById("token-expires").value;
		expect(expires).toMatch(/^\d{4}-\d{2}-\d{2}$/);
	});

	test("the preset keeps an expiry the admin already chose", () => {
		act("showCreateTokenModal");
		document.getElementById("token-expires").value = "2030-01-15";
		const preset = document.getElementById("token-preset-mcp");
		preset.checked = true;
		preset.dispatchEvent(new Event("change", { bubbles: true }));

		expect(document.getElementById("token-expires").value).toBe("2030-01-15");
	});

	test("createApiToken: an mcp-scoped token without expiry is refused before the store", async () => {
		act("showCreateTokenModal");
		document.getElementById("token-name").value = "scopeless";
		document.getElementById("token-permissions").value = "mcp.read, entry.view";
		document.getElementById("token-expires").value = "";
		await act("createApiToken");
		expect(showToast).toHaveBeenCalledWith(
			"t:token.mcp_expiry_required",
			"error",
		);
		expect(store.createApiToken).not.toHaveBeenCalled();
	});

	test("createApiToken: the preset flow sends the working scope with the expiry", async () => {
		act("showCreateTokenModal");
		document.getElementById("token-name").value = "editor-agent";
		const preset = document.getElementById("token-preset-mcp");
		preset.checked = true;
		preset.dispatchEvent(new Event("change", { bubbles: true }));
		document.getElementById("token-user").value = "anna";
		// The date the preset chose — read before the create closes the modal.
		const expiresValue = document.getElementById("token-expires").value;
		store.createApiToken.mockResolvedValue({ token: "plain" });

		await act("createApiToken");
		const sent = store.createApiToken.mock.calls[0][0];
		expect(sent.name).toBe("editor-agent");
		expect(sent.user_id).toBe("anna");
		expect(sent.permissions).toEqual(WORKING_SCOPE);
		expect(sent.expires_at).toBe(
			Math.floor(
				new Date(expiresValue + "T23:59:59").getTime() / 1000,
			),
		);
		expect(showToast).toHaveBeenCalledWith("t:toast.api_token_created", "success");
		act("closeTokenResultModal");
	});
});