/**
 * Usage scenario: users and API tokens (admin only).
 *
 * Contracts: the user list is {success, data:{users}}, the token list is
 * {success, tokens} — the tokens endpoint has no data wrapper.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

test.describe("Users", () => {
	test("the list shows every account with its role", async ({ page }) => {
		await panel.goto(page, "#/users");
		await expect(page.locator("#content-area table")).toBeVisible();
		for (const username of ["e2e_admin", "e2e_redakteur", "e2e_autor", "e2e_mitarbeiter"]) {
			await expect(page.locator("#content-area")).toContainText(username);
		}
		await expect(page.locator('[data-action="showCreateUserModal"]')).toBeVisible();
	});

	test("create an account, change its role, delete it again", async ({ page, api, sweep }) => {
		const username = panel.unique("e2e_konto");
		const password = "E2eKonto!Passwort1";

		await panel.goto(page, "#/users");
		await page.click('[data-action="showCreateUserModal"]');
		await expect(page.locator("#create-user-modal")).toBeVisible();
		await page.fill("#new-user-username", username);
		await page.fill("#new-user-password", password);
		await page.selectOption("#new-user-role", "autor");
		await page.click("#create-user-modal [data-action='createUser'], #create-user-modal button[type=submit]");
		await panel.waitForToast(page);

		// site/config.php is replaced atomically; poll until the worker reads it.
		await expect
			.poll(async () => (await api.get("/api/users/index.php")).body.data.users.some((u) => u.username === username), { timeout: 15000 })
			.toBe(true);
		const list = await api.get("/api/users/index.php");
		const created = list.body.data.users.find((u) => u.username === username);
		expect(created.role).toBe("autor");
		sweep.push(async () => {
			await api.post("/api/users/delete.php", { username });
		});

		const updated = await api.post("/api/users/update.php", { username, role: "redakteur" });
		expect(updated.body.success, JSON.stringify(updated.body)).toBe(true);
		const after = await api.get("/api/users/index.php");
		expect(after.body.data.users.find((u) => u.username === username).role).toBe("redakteur");
	});

	test("a too short password is refused when creating", async ({ page, probe }) => {
		probe.allow(/at least 4 characters/);
		const username = panel.unique("e2e_kurz");
		await panel.goto(page, "#/users");
		await page.click('[data-action="showCreateUserModal"]');
		await page.fill("#new-user-username", username);
		await page.fill("#new-user-password", "abc");
		await page.click("#create-user-modal [data-action='createUser'], #create-user-modal button[type=submit]");
		const toast = await panel.waitForToast(page);
		expect(toast).toMatch(/short|too short|invalid|error/i);
	});

	test.fixme("the password policy of the change form also applies to user create", async ({ api }) => {
		// Finding: api/users/create.php only checks strlen($password) >= 4, while
		// Auth::validatePasswordStrength() (used by change-password) requires 8+
		// with upper, lower and digit. "12345678" is accepted for a new account.
		const res = await api.post("/api/users/create.php", {
			username: panel.unique("e2e_schwach"),
			password: "12345678",
			role: "autor",
		});
		expect(res.body.success, JSON.stringify(res.body)).toBe(false);
	});

	test("an account can be deleted after the confirm dialog", async ({ page, api }) => {
		const username = panel.unique("e2e_weg");
		const created = await api.post("/api/users/create.php", { username, password: "E2eWeg!Passwort1", role: "autor" });
		expect(created.body.success, JSON.stringify(created.body)).toBe(true);

		await panel.goto(page, "#/users");
		const row = page.locator("#content-area tbody tr", { hasText: username });
		await expect(row).toBeVisible();
		await row.locator('[data-action="deleteUserConfirm"]').click();
		await panel.confirmDialog(page, true);
		await panel.waitForToast(page);

		const list = await api.get("/api/users/index.php");
		expect(list.body.data.users.some((u) => u.username === username), "account is gone").toBe(false);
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
		await page.click("#create-token-modal [data-action='createApiToken'], #create-token-modal button[type=submit]");
		await expect(page.locator("#token-result-modal")).toBeVisible({ timeout: 15000 });

		const list = await api.get("/api/tokens/index.php");
		const token = list.body.tokens.find((t) => t.name === name);
		expect(token, "token is listed").toBeTruthy();
		sweep.push(async () => {
			await api.post("/api/tokens/revoke.php", { token_id: token.id });
		});

		const rotated = await api.post("/api/tokens/rotate.php", { token_id: token.id });
		expect(rotated.body.success, JSON.stringify(rotated.body)).toBe(true);

		const revoked = await api.post("/api/tokens/revoke.php", { token_id: token.id });
		expect(revoked.body.success, JSON.stringify(revoked.body)).toBe(true);
	});

	test("the full token value is shown once only", async ({ page, api }) => {
		const name = panel.unique("e2e-einmal");
		await panel.goto(page, "#/api-tokens");
		await page.click('[data-action="showCreateTokenModal"]');
		await page.fill("#token-name", name);
		await page.fill("#token-permissions", "page.view");
		await page.click("#create-token-modal [data-action='createApiToken'], #create-token-modal button[type=submit]");
		const secret = await page.locator("#token-result-modal input").first().inputValue();
		expect(secret.length).toBeGreaterThan(20);

		await page.click("#token-result-modal [data-action='closeTokenResultModal'], #token-result-modal .modal-close");
		const list = await api.get("/api/tokens/index.php");
		const listed = list.body.tokens.find((t) => t.name === name);
		expect(JSON.stringify(listed)).not.toContain(secret);
	});

	test("an empty token name blocks creation", async ({ page }) => {
		await panel.goto(page, "#/api-tokens");
		await page.click('[data-action="showCreateTokenModal"]');
		await page.click("#create-token-modal [data-action='createApiToken'], #create-token-modal button[type=submit]");
		const blocked = await page.evaluate(() => {
			const name = document.getElementById("token-name");
			return !name || !name.checkValidity();
		});
		expect(blocked).toBe(true);
	});
});
