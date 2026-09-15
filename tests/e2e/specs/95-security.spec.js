/**
 * Nutzungszenario: Sicherheit im Panelalltag.
 *
 * Hier geht es nicht um Pentesting, sondern um die Grenzen, die das Produkt
 * gegenüber dem normalen Redaktionseingang einhält: Ausgabe-Escaping,
 * CSRF-Einmaligkeit, Pfad-Validierung, Header, Session-Identität und
 * Rate-Limits.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const cfg = require("../lib/config");

const XSS_MARKER = "e2e-xss-ausgefuehrt";

/** Titel mit Markup-Fallen, wie ihn ein Redaktionstext liefern kann. */
const XSS_TITLE = `<img src=x onerror="window.${XSS_MARKER}=1">${XSS_MARKER}`;

test.describe("Ausgabe-Escaping", () => {
	test("Markup in einem Titel wird nicht ausgeführt", async ({
		page,
		api,
		sweep,
	}) => {
		const created = await api.post("/api/entries/create.php", {
			collection: "news",
			fields: { title: XSS_TITLE, status: "draft" },
		});
		expect(created.status, JSON.stringify(created.body)).toBeLessThan(400);
		const list = await api.get("/api/entries/index.php?collection=news");
		const entry = list.body.data.entries.find((e) =>
			(e.title || "").includes(XSS_MARKER),
		);
		expect(entry, "Eintrag mit Markup-Titel angelegt").toBeTruthy();
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", {
				collection: "news",
				id: entry.id,
			});
		});

		await panel.goto(page, "#/collections/news");
		const row = page.locator("#content-area tbody tr", { hasText: XSS_MARKER });
		await expect(row).toBeVisible({ timeout: 15000 });
		await expect(row.locator("img")).toHaveCount(0);

		const executed = await page.evaluate(
			(marker) => window[marker] === 1,
			XSS_MARKER,
		);
		expect(executed, "onerror wurde nicht ausgeführt").toBe(false);
	});

	test("Frontend rendert den Markup-Titel ebenfalls escape", async ({
		page,
		api,
		sweep,
	}) => {
		const created = await api.post("/api/entries/create.php", {
			collection: "news",
			fields: { title: XSS_TITLE, status: "published" },
		});
		const list = await api.get("/api/entries/index.php?collection=news");
		const entry = list.body.data.entries.find((e) =>
			(e.title || "").includes(XSS_MARKER),
		);
		expect(created.status).toBeLessThan(400);
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", {
				collection: "news",
				id: entry.id,
			});
		});

		const site = await page.request.get(`${cfg.BASE_URL}/news/${entry.slug}`);
		expect(site.status()).toBeLessThan(500);
		const html = await site.text();
		expect(html).not.toContain(`onerror="window.${XSS_MARKER}`);
	});
});

test.describe("Request-Grenzen", () => {
	test("CSRF-Token ist einmalig: zweite Nutzung schlägt fehl", async ({
		api,
	}) => {
		const token = await api.token();
		const first = await api.post(
			"/api/entries/update.php",
			{
				collection: "news",
				id: "den-gibt-es-nicht",
				fields: {},
			},
			{ token },
		);
		const second = await api.post(
			"/api/entries/update.php",
			{
				collection: "news",
				id: "den-gibt-es-nicht",
				fields: {},
			},
			{ token },
		);
		expect(first.status).toBeLessThan(500);
		expect(second.status, "Wiederverwendung wird abgewiesen").toBe(419);
	});

	test("Pfadtraversierung in Dateiname-Parametern wird abgewehrt", async ({
		api,
	}) => {
		for (const filename of [
			"../../site/config.php",
			"..%2F..%2Fsite%2Fconfig.php",
			"/etc/passwd",
		]) {
			const res = await api.get(
				`/api/files/index.php?folder=${encodeURIComponent(filename)}`,
			);
			expect(res.status, filename).toBeLessThan(500);
			const body = JSON.stringify(res.body);
			expect(body, filename).not.toMatch(/\$argon2id\$/);
			expect(body, filename).not.toMatch(/root:x:0:0/);
		}
	});

	test("Sicherheitsheader sitzen auf der Panel-Antwort", async ({ page }) => {
		const res = await page.request.get(cfg.PANEL_URL);
		const headers = res.headers();
		expect(headers["content-security-policy"]).toBeTruthy();
		expect(headers["content-security-policy"]).toMatch(/nonce-|strict-dynamic/);
		expect(
			["deny", "sameorigin"].some((v) =>
				(headers["x-frame-options"] || "").toLowerCase().includes(v),
			),
		).toBe(true);
		expect(headers["x-content-type-options"]).toMatch(/nosniff/i);
	});

	test("Nach Login ist die Session-ID eine neue (keine Fixation)", async ({
		browser,
	}) => {
		const { context, page } = await panel.openLoggedOut(browser);
		const before = (await context.cookies())
			.map((c) => `${c.name}=${c.value}`)
			.join(";");
		await panel.login(page, "autor");
		await panel.waitForApp(page);
		const after = (await context.cookies())
			.map((c) => `${c.name}=${c.value}`)
			.join(";");
		expect(after).not.toBe(before);
		await context.close();
	});

	test("Passwort-Hashes verlassen die API nicht", async ({ api }) => {
		const list = await api.get("/api/users/index.php");
		expect(list.status).toBe(200);
		expect(JSON.stringify(list.body)).not.toMatch(/\$argon2id\$|\$2y\$/);
	});

	test("Leselimit pro Endpunkt greift (100 Anfragen / Minute)", async ({
		api,
	}) => {
		let blocked = 0;
		for (let i = 0; i < 105; i += 1) {
			const res = await api.get("/api/locales/index.php");
			if (res.status === 429) {
				blocked += 1;
			}
		}
		expect(
			blocked,
			"Rate-Limiter hat mindestens eine Anfrage abgewiesen",
		).toBeGreaterThan(0);
	});
});
