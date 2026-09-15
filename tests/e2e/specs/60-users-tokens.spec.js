/**
 * Nutzungszenario: Benutzer und API-Tokens verwalten (nur admin).
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

test.describe("Benutzer", () => {
	test("Liste zeigt alle Konten mit Rolle", async ({ page }) => {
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

	test("Konto anlegen, Rolle ändern, löschen", async ({ page, api, sweep }) => {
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

		const list = await (await page.request.get("/api/users/index.php")).json();
		const created = list.data.users.find((u) => u.username === username);
		expect(created, "Konto existiert").toBeTruthy();
		expect(created.role).toBe("autor");
		sweep.push(async () => {
			await api.del("/api/users/delete.php", { username });
		});

		const updated = await api.post("/api/users/update.php", {
			username,
			role: "redakteur",
		});
		expect(updated.body.success, JSON.stringify(updated.body)).toBe(true);
		const after = await (await page.request.get("/api/users/index.php")).json();
		expect(after.data.users.find((u) => u.username === username).role).toBe(
			"redakteur",
		);
	});

	test("schwaches Passwort beim Anlegen wird abgelehnt", async ({ page }) => {
		await panel.goto(page, "#/users");
		await page.click('[data-action="showCreateUserModal"]');
		await page.fill("#new-user-username", panel.unique("e2e_schwach"));
		await page.fill("#new-user-password", "12345678");
		await page.click(
			"#create-user-modal [data-action='createUser'], #create-user-modal button[type=submit]",
		);
		const toast = await panel.waitForToast(page);
		expect(toast).toMatch(
			/requirement|schwach|strength|error|ungültig|Anforderung/i,
		);
	});

	test("eigenes Admin-Konto wird in der Liste angezeigt, aber nicht gelöscht", async ({
		page,
	}) => {
		await panel.goto(page, "#/users");
		const row = page.locator("#content-area tbody tr", { hasText: "e2e_admin" });
		await expect(row).toBeVisible();
		const deleteButton = row.locator('[data-action="deleteUserConfirm"]');
		if (await deleteButton.count()) {
			await deleteButton.first().click();
			const dialog = page.locator("#confirm-dialog");
			await expect(dialog).toBeVisible();
			await panel.confirmDialog(page, false);
		}
		const list = await (await page.request.get("/api/users/index.php")).json();
		expect(list.data.users.some((u) => u.username === "e2e_admin")).toBe(true);
	});
});

test.describe("API-Tokens", () => {
	test("Token anlegen, rotieren und widerrufen", async ({
		page,
		api,
		sweep,
	}) => {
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

		const list = await (await page.request.get("/api/tokens/index.php")).json();
		const token = JSON.parse(JSON.stringify(list)).data.tokens.find(
			(t) => t.name === name,
		);
		expect(token, "Token gelistet").toBeTruthy();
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

	test("leerer Token-Name verhindert das Anlegen", async ({ page }) => {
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
});
