/**
 * Usage scenario: users and API tokens (admin only).
 *
 * Contracts: the user list is {success, data:{users}}, the token list is
 * {success, tokens} — the tokens endpoint has no data wrapper.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const cfg = require("../lib/config");
const instance = require("../lib/instance");

test.describe("Users", () => {
	test("the list shows every account with its role", async ({ page }) => {
		await panel.goto(page, "#/users");
		await expect(page.locator("#content-area table")).toBeVisible();
		for (const username of [
			"e2e_admin",
			"e2e_redakteur",
			"e2e_autor",
			"e2e_mitarbeiter",
		]) {
			await expect(page.locator("#content-area")).toContainText(username);
		}
		await expect(
			page.locator('[data-action="showCreateUserModal"]'),
		).toBeVisible();
	});

	test("create an account, change its role, delete it again", async ({
		page,
		api,
		sweep,
	}) => {
		const username = panel.unique("e2e_konto");
		const password = "E2eKonto!Passwort1";

		await panel.goto(page, "#/users");
		await page.click('[data-action="showCreateUserModal"]');
		await expect(page.locator("#create-user-modal")).toBeVisible();
		await page.fill("#new-user-username", username);
		await page.fill("#new-user-password", password);
		await page.selectOption("#new-user-role", "autor");
		await page.click(
			"#create-user-modal [data-action='createUser'], #create-user-modal button[type=submit]",
		);
		await panel.waitForToast(page);

		// site/config.php is replaced atomically; poll until the worker reads it.
		await expect
			.poll(
				async () =>
					(await api.get("/api/users/index.php")).body.data.users.some(
						(u) => u.username === username,
					),
				{ timeout: 15000, interval: 1000 },
			)
			.toBe(true);
		const list = await api.get("/api/users/index.php");
		const created = list.body.data.users.find((u) => u.username === username);
		expect(created.role).toBe("autor");
		sweep.push(async () => {
			await api.post("/api/users/delete.php", { username });
		});

		const updated = await api.post("/api/users/update.php", {
			username,
			role: "redakteur",
		});
		expect(updated.body.success, JSON.stringify(updated.body)).toBe(true);
		// Polled: the list is rebuilt from site/config.php, which the update
		// replaced atomically under a fresh inode.
		await expect
			.poll(
				async () =>
					(
						await (
							await api.get("/api/users/index.php")
						).body.data.users.find((u) => u.username === username)
					)?.role,
				{ timeout: 15000, interval: 1000 },
			)
			.toBe("redakteur");
	});

	test("a too short password is refused when creating", async ({
		page,
		probe,
	}) => {
		probe.allow(/does not meet requirements/);
		const username = panel.unique("e2e_kurz");
		await panel.goto(page, "#/users");
		await page.click('[data-action="showCreateUserModal"]');
		await page.fill("#new-user-username", username);
		await page.fill("#new-user-password", "abc");
		await page.click(
			"#create-user-modal [data-action='createUser'], #create-user-modal button[type=submit]",
		);
		const toast = await panel.waitForToast(page);
		expect(toast).toMatch(/short|too short|invalid|error/i);
	});

	test("the password policy of the change form also applies to user create", async ({
		api,
		sweep,
	}) => {
		// 12345678 is 8+ chars but carries no upper/lower letter: refused by the
		// shared strength check that change-password uses.
		const res = await api.post("/api/users/create.php", {
			username: panel.unique("e2e_schwach"),
			password: "12345678",
			role: "autor",
		});
		expect(res.body.success, JSON.stringify(res.body)).toBe(false);

		// The same check guards the update path: a non-empty password that fails
		// strength is refused, the account keeps its stored password.
		const username = panel.unique("e2e_update_schwach");
		sweep.push(async () => {
			await api.post("/api/users/delete.php", { username });
		});
		const created = await api.post("/api/users/create.php", {
			username,
			password: "E2eStarg!Passwort1",
			role: "autor",
		});
		expect(created.body.success, JSON.stringify(created.body)).toBe(true);

		// The create rewrites site/config.php atomically; poll until the read
		// side sees the new inode before mutating the account (same pattern as
		// the account lifecycle test above).
		await expect
			.poll(
				async () =>
					(await api.get("/api/users/index.php")).body.data.users.some(
						(u) => u.username === username,
					),
				{ timeout: 15000, interval: 500 },
			)
			.toBe(true);

		const weak = await api.post("/api/users/update.php", {
			username,
			password: "12345678",
		});
		expect(weak.body.success, JSON.stringify(weak.body)).toBe(false);

		// A strong password still updates (the clean path, not only the refusal).
		const strong = await api.post("/api/users/update.php", {
			username,
			password: "E2eNeues!Passwort1",
		});
		expect(strong.body.success, JSON.stringify(strong.body)).toBe(true);
	});

	test("an account can be deleted after the confirm dialog", async ({
		page,
		api,
	}) => {
		const username = panel.unique("e2e_weg");

		// Created through the modal, not the API: the account has to be present in
		// the very list this test deletes from, and going through the same view
		// keeps the scenario self-contained. (Observation while this was created
		// through the API: users/create.php reported success, yet the account was
		// gone from the list later in the file — see the open item in
		// .agents/notes/handoff-e2e-admin-panel-tests.md about the unlocked
		// read-modify-write of site/config.php in api/users/*.php.)
		await panel.goto(page, "#/users");
		await page.click('[data-action="showCreateUserModal"]');
		await page.fill("#new-user-username", username);
		await page.fill("#new-user-password", "E2eWeg!Passwort1");
		await page.selectOption("#new-user-role", "autor");
		await page.click(
			"#create-user-modal [data-action='createUser'], #create-user-modal button[type=submit]",
		);
		await panel.waitForToast(page);

		// The endpoint reported the account as created; wait until it is readable
		// through the API, then rebuild the panel from scratch. Navigating to
		// #/users is not enough — the hash is unchanged, so nothing reloads.
		await expect
			.poll(
				async () =>
					(await api.get("/api/users/index.php")).body.data.users.some(
						(u) => u.username === username,
					),
				{ timeout: 20000, interval: 1000 },
			)
			.toBe(true);

		await page.goto(`${cfg.BASE_URL}/panel/#/users`);
		await page.reload();
		// Wait for the boot to finish inside this test: the panel fires its locale
		// and switcher requests after the first paint, and letting them run into
		// the next test trips the instance's rate limiter there.
		await panel.waitReady(page);
		const row = page.locator("#content-area tbody tr", { hasText: username });
		await expect(row, "the new account is listed").toBeVisible({
			timeout: 15000,
		});
		await row.locator('[data-action="deleteUserConfirm"]').click();
		await panel.confirmDialog(page, true);
		await panel.waitForToast(page);

		// Polled for the same reason as above: the list is rebuilt from
		// site/config.php, which the delete replaced atomically.
		await expect
			.poll(
				async () =>
					(await api.get("/api/users/index.php")).body.data.users.some(
						(u) => u.username === username,
					),
				{ timeout: 20000, interval: 1000 },
			)
			.toBe(false);
	});
});

test.describe("API tokens", () => {
	test("create a token, rotate it, revoke it", async ({ page, api, sweep }) => {
		const name = panel.unique("e2e-token");
		await panel.goto(page, "#/api-tokens");
		await page.click('[data-action="showCreateTokenModal"]');
		await expect(page.locator("#create-token-modal")).toBeVisible();
		await page.fill("#token-name", name);
		await page.fill("#token-permissions", "page.view");
		await page.click(
			"#create-token-modal [data-action='createApiToken'], #create-token-modal button[type=submit]",
		);
		await expect(page.locator("#token-result-modal")).toBeVisible({
			timeout: 15000,
		});

		const list = await api.get("/api/tokens/index.php");
		const token = list.body.tokens.find((t) => t.name === name);
		expect(token, "token is listed").toBeTruthy();
		sweep.push(async () => {
			await api.post("/api/tokens/revoke.php", { token_id: token.id });
		});

		const rotated = await api.post("/api/tokens/rotate.php", {
			token_id: token.id,
		});
		expect(rotated.body.success, JSON.stringify(rotated.body)).toBe(true);

		const revoked = await api.post("/api/tokens/revoke.php", {
			token_id: token.id,
		});
		expect(revoked.body.success, JSON.stringify(revoked.body)).toBe(true);
	});

	test("the full token value is shown once only", async ({ page, api }) => {
		const name = panel.unique("e2e-einmal");
		await panel.goto(page, "#/api-tokens");
		await page.click('[data-action="showCreateTokenModal"]');
		await page.fill("#token-name", name);
		await page.fill("#token-permissions", "page.view");
		await page.click(
			"#create-token-modal [data-action='createApiToken'], #create-token-modal button[type=submit]",
		);
		const secret = await page
			.locator("#token-result-modal input")
			.first()
			.inputValue();
		expect(secret.length).toBeGreaterThan(20);

		await page.click(
			"#token-result-modal [data-action='closeTokenResultModal'], #token-result-modal .modal-close",
		);
		const list = await api.get("/api/tokens/index.php");
		const listed = list.body.tokens.find((t) => t.name === name);
		expect(JSON.stringify(listed)).not.toContain(secret);
	});

	test("an empty token name blocks creation", async ({ page }) => {
		await panel.goto(page, "#/api-tokens");
		await page.click('[data-action="showCreateTokenModal"]');
		await page.click(
			"#create-token-modal [data-action='createApiToken'], #create-token-modal button[type=submit]",
		);
		const blocked = await page.evaluate(() => {
			const name = document.getElementById("token-name");
			return !name || !name.checkValidity();
		});
		expect(blocked).toBe(true);
	});

	// QUALITY-29 (security): the token name is display data the panel renders
	// inside a quoted data-params attribute on the rotate/revoke buttons. The API
	// now refuses the characters that would close that attribute, and a name that
	// only needs escaping comes back out of the attribute unchanged — so the
	// handler receives the id it was given and the name stays text.
	test("a name that would break the attribute is refused, a name that only needs escaping round-trips", async ({
		page,
		api,
		sweep,
	}) => {
		const rejected = await api.post("/api/tokens/create.php", {
			name: "e2e'quoted\"name",
			permissions: ["page.view"],
		});
		expect(rejected.status, JSON.stringify(rejected.body)).toBe(400);

		const name = panel.unique("e2e-a&name");
		const created = await api.post("/api/tokens/create.php", {
			name,
			permissions: ["page.view"],
		});
		expect(created.body.success, JSON.stringify(created.body)).toBe(true);
		const token = created.body.token;
		sweep.push(async () => {
			await api.post("/api/tokens/revoke.php", { token_id: token.id });
		});

		await panel.goto(page, "#/api-tokens");
		const roundTrip = await page.$$eval(
			'[data-action="revokeTokenConfirm"]',
			(nodes, id) => {
				for (const node of nodes) {
					const raw = node.getAttribute("data-params");
					if (!raw) {
						continue;
					}
					let parsed;
					try {
						parsed = JSON.parse(raw);
					} catch (e) {
						continue;
					}
					if (parsed && parsed.raw === id) {
						return parsed.name;
					}
				}
				return null;
			},
			token.id
		);
		expect(roundTrip, "the name survives the attribute round trip").toBe(name);

		// The action path, not just the markup: the click delegation JSON.parses
		// data-params and falls back to an empty object when parsing fails
		// (app.js:155-159), so a broken attribute would fail silently — the id
		// would be missing and the rotate would quietly do nothing. Clicking
		// through proves both values arrive: the dialog shows the NAME and the
		// result modal only opens when the ID reached the endpoint.
		const row = page.locator("#token-tbody tr", { hasText: name });
		await expect(row, "the token is listed in the panel").toBeVisible({
			timeout: 15000,
		});
		await row.locator('[data-action="rotateTokenConfirm"]').click();
		await expect(
			page.locator("#confirm-dialog"),
			"the confirm dialog received the name",
		).toContainText(name, { timeout: 10000 });
		await panel.confirmDialog(page, true);
		await expect(page.locator("#token-result-modal")).toBeVisible({
			timeout: 15000,
		});
		await page.click(
			"#token-result-modal [data-action='closeTokenResultModal'], #token-result-modal .modal-close",
		);
	});

	// QUALITY-35: the endpoint ran `trim(Sanitizer::string($name, 128))` BEFORE the
	// manager saw the value, so an over-long name was silently shortened and
	// created — a surprising success, and the reason one sentence of the QUALITY-29
	// changelog entry was not true over HTTP (a 129-character name was answered
	// with 201, not with the message it quotes). The manager's own rule is the one
	// that answers, and it names the limit.
	test("an over-long token name is refused, not truncated into existence", async ({ api }) => {
		const rejected = await api.post("/api/tokens/create.php", {
			name: "x".repeat(129),
			permissions: ["page.view"],
		});
		expect(rejected.status, JSON.stringify(rejected.body)).toBe(400);
		expect(rejected.body.message).toMatch(/1-128/);
	});
});

// MCP-06: the whole panel surface in one flow — the preset fills the form,
// the created token authenticates against the MCP endpoint, its tools/call
// is recorded (catalog §8), and the activity view reads the record back.
// The unit nets pin each half; this pin proves the halves connect.
test.describe("MCP panel surface", () => {
	test("the preset token authenticates, gets audited, and shows in the activity view", async ({
		page,
		api,
		sweep,
	}) => {
		// 1. Activate the extension (the seed ships it inactive; the switch
		// contract answers 404 without this). EXTUX-04 (Decision 0059) moved
		// the lifecycle out of the panel — the door an operator runs is the
		// instance's own CLI, and that is the door this flow runs.
		instance.runCli("ext:activate", "mcp", "--yes");
		sweep.push(async () => {
			instance.runCli("ext:deactivate", "mcp");
		});

		// 2. The preset gesture: the checkbox fills the normed working scope
		// and a finite expiry — the namespace's refusal stays un-reachable
		// by UI flow.
		const name = panel.unique("e2e-mcp");
		await panel.goto(page, "#/api-tokens");
		await page.click('[data-action="showCreateTokenModal"]');
		await expect(page.locator("#create-token-modal")).toBeVisible();
		await page.check("#token-preset-mcp");
		await expect(page.locator("#token-permissions")).toHaveValue(
			/mcp\.read[\s\S]*mcp\.draft\.write/,
		);
		await expect(page.locator("#token-expires")).not.toHaveValue("");
		await page.fill("#token-name", name);
		await page.click(
			"#create-token-modal [data-action='createApiToken'], #create-token-modal button[type=submit]",
		);
		await expect(page.locator("#token-result-modal")).toBeVisible({
			timeout: 15000,
		});
		const secret = await page
			.locator("#token-result-modal input")
			.first()
			.inputValue();
		expect(secret.length).toBeGreaterThan(20);

		// 3. The bound user and the finite expiry ride the wire (the index
		// lists every credential the admin manages).
		const list = await api.get("/api/tokens/index.php");
		const token = list.body.tokens.find((t) => t.name === name);
		expect(token, "token is listed").toBeTruthy();
		expect(token.user_id).toBe("e2e_admin");
		expect(token.expires_at).toBeGreaterThan(0);
		sweep.push(async () => {
			await api.post("/api/tokens/revoke.php", { token_id: token.id });
		});

		// 4. The token authenticates against the MCP endpoint — the JSON-RPC
		// body plus the protocol headers, as any MCP client sends them.
		const mcpHeaders = (method, tool) => ({
			"X-Api-Token": secret,
			"MCP-Protocol-Version": "2026-07-28",
			"MCP-Method": method,
			...(tool ? { "MCP-Name": tool } : {}),
		});
		const listed = await api.post(
			"/extensions/mcp/api.php",
			{ jsonrpc: "2.0", id: 1, method: "tools/list" },
			{ headers: mcpHeaders("tools/list"), noCsrf: true },
		);
		expect(listed.status, JSON.stringify(listed.body)).toBe(200);
		const toolNames = (listed.body.result?.tools || []).map((t) => t.name);
		expect(toolNames).toContain("list_entries");
		// The working scope carries both namespaces: the read AND the
		// draft-write toolgroup enter tools/list (scope ∩ role).
		expect(toolNames).toContain("create_entry_draft");

		// 5. A tools/call goes through...
		const called = await api.post(
			"/extensions/mcp/api.php",
			{
				jsonrpc: "2.0",
				id: 2,
				method: "tools/call",
				params: { name: "list_entries", arguments: { collection: "news" } },
			},
			{
				headers: mcpHeaders("tools/call", "list_entries"),
				noCsrf: true,
			},
		);
		expect(called.status, JSON.stringify(called.body)).toBe(200);
		expect(Array.isArray(called.body.result?.entries)).toBe(true);

		// 6. ...and is recorded (catalog §8): the audit read surface answers
		// it back, newest first.
		const audit = await api.get("/extensions/mcp/panel-audit.php");
		expect(audit.status, JSON.stringify(audit.body)).toBe(200);
		const record = (audit.body.records || []).find(
			(r) => r.tool === "list_entries" && r.actor === "e2e_admin",
		);
		expect(record, "the call is audited").toBeTruthy();

		// 7. The panel's activity view reads the same record — and its
		// filter narrows and restores. The row is pinned by actor as well:
		// the store is append-only, so earlier runs may have recorded the
		// same tool under other actors.
		await panel.goto(page, "#/mcp-activity");
		const row = page
			.locator("#mcp-activity-tbody tr", { hasText: "list_entries" })
			.filter({ hasText: "e2e_admin" });
		await expect(row, "the record shows in the activity view").toBeVisible({
			timeout: 15000,
		});
		await page.fill("#mcp-activity-tool", "zzz-no-such-tool");
		await page.click('[data-action="applyMcpActivityFilter"]');
		await expect(
			page.locator("#mcp-activity-empty"),
			"the filter narrows to the empty state",
		).toBeVisible({ timeout: 10000 });
		await page.fill("#mcp-activity-tool", "");
		await page.click('[data-action="applyMcpActivityFilter"]');
		await expect(row, "clearing the filter restores the record").toBeVisible({
			timeout: 10000,
		});
	});
});
