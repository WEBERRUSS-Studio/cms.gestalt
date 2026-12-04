/**
 * Usage scenario: roles and permissions in day-to-day panel work.
 *
 * cms.gestalt knows four roles (core/security/auth.php):
 *   admin       — everything, including structure, settings and users
 *   redakteur   — full control over content, no structure changes
 *   autor       — creates and edits, never deletes
 *   mitarbeiter — read only
 *
 * Checked per role: sidebar, route, and — decisively — the API path, because
 * the UI is only a recommendation while the server is the boundary.
 */

const { test, expect } = require("../fixtures");
const { request } = require("@playwright/test");
const panel = require("../lib/panel");
const cfg = require("../lib/config");
const { withToken } = require("../lib/api");
const { PANEL_ROLES } = require("../lib/users");

/** Which sidebar entries each role may see. */
const NAV_MATRIX = {
	admin: ["pages", "collections", "files", "trash", "blueprints", "site", "extensions", "users", "api-tokens"],
	redakteur: ["pages", "collections", "files", "trash"],
	autor: ["pages", "collections"],
	mitarbeiter: ["pages", "collections"],
};

/** Routes that require a specific permission. */
const ROUTE_MATRIX = [
	{ route: "#/users", permission: "user.manage", allowed: ["admin"] },
	{ route: "#/site", permission: "site.settings", allowed: ["admin"] },
	{ route: "#/blueprints", permission: "collection.edit", allowed: ["admin"] },
	{ route: "#/trash", permission: "file.edit", allowed: ["admin", "redakteur"] },
	{ route: "#/files", permission: "file.view", allowed: ["admin", "redakteur", "autor", "mitarbeiter"] },
];

const ADMIN_ONLY_LINKS = ["blueprints", "site", "users", "api-tokens", "extensions"];

for (const role of PANEL_ROLES) {
	test.describe(`Role ${role}`, () => {
		test("the sidebar shows exactly the allowed sections", async ({ browser, probe }) => {
			const { context, page } = await panel.openAs(browser, role);
			probe.attach(page);
			await panel.goto(page, "#/dashboard");
			for (const route of NAV_MATRIX[role]) {
				await expect(panel.navLink(page, route), `link ${route} visible`).toBeVisible();
			}
			for (const hidden of ADMIN_ONLY_LINKS) {
				if (!NAV_MATRIX[role].includes(hidden)) {
					await expect(panel.navLink(page, hidden), `link ${hidden} hidden`).toHaveCount(0);
				}
			}
			await expect(page.locator(".role-badge")).toContainText(new RegExp(role, "i"));
			await context.close();
		});

		for (const entry of ROUTE_MATRIX) {
			test(`route ${entry.route} behaves for ${role}`, async ({ browser, probe }) => {
				const { context, page } = await panel.openAs(browser, role);
				probe.attach(page);
				await panel.goto(page, entry.route);
				const body = await page.locator("#content-area").innerText();
				if (entry.allowed.includes(role)) {
					expect(body).not.toMatch(/access denied|not permitted|no permission/i);
				} else {
					expect(body, `access refused for ${role}`).toMatch(/denied|permission|forbidden/i);
				}
				await context.close();
			});
		}
	});
}

test.describe("API boundaries per role", () => {
	const cases = [
		{ role: "mitarbeiter", url: "/api/entries/delete.php", data: { collection: "news", _entryId: "does-not-exist" } },
		{ role: "autor", url: "/api/entries/delete.php", data: { collection: "news", _entryId: "does-not-exist" } },
		{ role: "autor", url: "/api/collections/create.php", data: { name: "e2e-forbidden" } },
		{ role: "autor", url: "/api/files/delete.php", data: { _filename: "e2e-faechchen.svg" } },
		{ role: "redakteur", url: "/api/users/create.php", data: { username: "e2e-forbidden", password: "E2eForbidden!Pass1", role: "autor" } },
		{ role: "redakteur", url: "/api/site.php", data: { title: "forbidden" } },
		{ role: "redakteur", url: "/api/collections/create.php", data: { name: "e2e-forbidden" } },
		{ role: "mitarbeiter", url: "/api/entries/update.php", data: { collection: "news", entryId: "x", fields: {} } },
	];

	for (const item of cases) {
		test(`${item.role} is refused on ${item.url}`, async () => {
			const ctx = await request.newContext({ baseURL: cfg.BASE_URL, storageState: panel.stateFile(item.role) });
			const res = await withToken(ctx).post(item.url, item.data);
			expect([401, 403, 405], `${item.url} -> ${res.status} ${JSON.stringify(res.body)}`).toContain(res.status);
			await ctx.dispose();
		});
	}
});
