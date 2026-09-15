/**
 * Nutzungszenario: Rollen und Rechte im Panelalltag.
 *
 * cms.gestalt kennt vier Rollen (core/security/auth.php):
 *   admin       — alles inkl. Struktur, Einstellungen, Benutzer
 *   redakteur   — volle Content-Kontrolle, keine Struktur
 *   autor       — anlegen und ändern, nichts löschen
 *   mitarbeiter — nur ansehen
 *
 * Geprüft wird jeweils: Sidebar, Route, UI-Aktion und — entscheidend — der
 * API-Pfad, denn die UI ist nur die Empfehlung, der Server ist die Grenze.
 */

const { test, expect } = require("../fixtures");
const { request } = require("@playwright/test");
const panel = require("../lib/panel");
const cfg = require("../lib/config");
const { withToken } = require("../lib/api");
const { PANEL_ROLES } = require("../lib/users");

/** Was welche Rolle in der Sidebar sehen darf. */
const NAV_MATRIX = {
	admin: [
		"pages",
		"collections",
		"files",
		"trash",
		"blueprints",
		"site",
		"plugins",
		"users",
		"api-tokens",
	],
	redakteur: ["pages", "collections", "files", "trash"],
	autor: ["pages", "collections"],
	mitarbeiter: ["pages", "collections"],
};

/** Routes, die eine bestimmte Berechtigung brauchen. */
const ROUTE_MATRIX = [
	{ route: "#/users", permission: "user.manage", allowed: ["admin"] },
	{ route: "#/site", permission: "site.settings", allowed: ["admin"] },
	{ route: "#/blueprints", permission: "collection.edit", allowed: ["admin"] },
	{ route: "#/trash", permission: "file.edit", allowed: ["admin", "redakteur"] },
	{
		route: "#/files",
		permission: "file.view",
		allowed: ["admin", "redakteur", "autor", "mitarbeiter"],
	},
];

for (const role of PANEL_ROLES) {
	test.describe(`Rolle ${role}`, () => {
		test("Sidebar zeigt genau die erlaubten Bereiche", async ({
			browser,
			probe,
		}) => {
			const { context, page } = await panel.openAs(browser, role);
			probe.attach(page);
			await panel.goto(page, "#/dashboard");
			for (const route of NAV_MATRIX[role]) {
				await expect(
					panel.navLink(page, route),
					`Link ${route} sichtbar`,
				).toBeVisible();
			}
			for (const hidden of [
				"blueprints",
				"site",
				"users",
				"api-tokens",
				"plugins",
			]) {
				if (!NAV_MATRIX[role].includes(hidden)) {
					await expect(
						panel.navLink(page, hidden),
						`Link ${hidden} verborgen`,
					).toHaveCount(0);
				}
			}
			await expect(page.locator(".role-badge")).toContainText(
				new RegExp(role, "i"),
			);
			await context.close();
		});

		for (const entry of ROUTE_MATRIX) {
			test(`Route ${entry.route} verhält sich für ${role} korrekt`, async ({
				browser,
				probe,
			}) => {
				const { context, page } = await panel.openAs(browser, role);
				probe.attach(page);
				await panel.goto(page, entry.route);
				const denied = await page.locator("#content-area").innerText();
				const allowed = entry.allowed.includes(role);
				if (allowed) {
					expect(denied).not.toMatch(
						/access denied|keine Berechtigung|not permitted/i,
					);
				} else {
					expect(denied, `Zugriff verweigert für ${role}`).toMatch(
						/denied|permission|Berechtigung|forbidden/i,
					);
				}
				await context.close();
			});
		}
	});
}

test.describe("API-Grenzen je Rolle", () => {
	const cases = [
		{
			role: "mitarbeiter",
			method: "del",
			url: "/api/entries/delete.php",
			data: { collection: "news", id: "gibt-nicht" },
			expected: [401, 403],
		},
		{
			role: "autor",
			method: "del",
			url: "/api/entries/delete.php",
			data: { collection: "news", id: "gibt-nicht" },
			expected: [401, 403],
		},
		{
			role: "autor",
			method: "post",
			url: "/api/collections/create.php",
			data: { name: "e2e-falsch" },
			expected: [400, 401, 403, 422],
		},
		{
			role: "redakteur",
			method: "post",
			url: "/api/users/create.php",
			data: {
				username: "e2e-falsch",
				password: "E2eFalsch!Passwort1",
				role: "autor",
			},
			expected: [401, 403],
		},
		{
			role: "redakteur",
			method: "post",
			url: "/api/site.php",
			data: { settings: { title: "geht-nicht" } },
			expected: [401, 403, 405],
		},
		{
			role: "mitarbeiter",
			method: "post",
			url: "/api/entries/update.php",
			data: { collection: "news", id: "x", fields: {} },
			expected: [401, 403, 400],
		},
	];

	for (const item of cases) {
		test(`${item.role}: ${item.method.toUpperCase()} ${item.url} wird abgewiesen`, async () => {
			const ctx = await request.newContext({
				baseURL: cfg.BASE_URL,
				storageState: panel.stateFile(item.role),
			});
			const api = withToken(ctx);
			const res =
				item.method === "del"
					? await api.del(item.url, item.data)
					: await api.post(item.url, item.data);
			expect(
				item.expected,
				`${item.method} ${item.url} → ${res.status} ${JSON.stringify(res.body)}`,
			).toContain(res.status);
			await ctx.dispose();
		});
	}
});
