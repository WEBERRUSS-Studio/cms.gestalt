/**
 * Gemeinsame Fixtures der E2E-Suite.
 *
 * - `page` startet dank storageState bereits angemeldet als admin
 *   (config: use.storageState). Andere Rollen: openAs(browser, rolle).
 * - `api`   : APIRequestContext mit derselben Admin-Session.
 * - `probe` : Konsole- und Ausnahmenspeicher — jeder Test, bei dem am Ende
 *             etwas darin liegt, fällt durch (Iron Loop: Konsolenfehler sind
 *             Fehler). Ressourcenfehler hinter GET/POST sind ausgenommen,
 *             weil sie in Negativtests erwartbar sind.
 * - Rate-Limits der Instanz werden vor jedem Test zurückgesetzt, damit die
 *   Login-Sperre (5 Versuche / 5 min) kein Test-Artefakt ist.
 */

const base = require("@playwright/test");
const { expect } = base;
const { apiContext } = require("./lib/api");
const { resetRateLimits } = require("./lib/instance");

/** Ressourcen-/Netzwerkfehler, die kein Panel-Bug sind. */
const IGNORED_CONSOLE = [/Failed to load resource/i, /net::ERR_/i];

const test = base.test.extend({
	/** sammelt Console-Errors und ungefangene Ausnahmen des Tests. */
	probe: [
		async ({ page }, use) => {
			const problems = [];
			page.on("console", (msg) => {
				if (msg.type() !== "error") {
					return;
				}
				const text = msg.text();
				if (!IGNORED_CONSOLE.some((re) => re.test(text))) {
					problems.push(`console.error: ${text}`);
				}
			});
			page.on("pageerror", (err) => problems.push(`pageerror: ${err.message}`));
			await use(problems);
		},
		{ auto: true },
	],

	/** API-Zugriff mit der Admin-Session (Vorbedingung + Aufräumen). */
	api: async ({}, use) => {
		const ctx = await apiContext("admin");
		await use(ctx);
		await ctx.dispose();
	},
});

test.beforeEach(async () => {
	resetRateLimits();
});

test.afterEach(async ({ probe }) => {
	expect(probe, `Unerwartete Konsolenfehler/Ausnahmen:\n${probe.join("\n")}`).toEqual([]);
});

module.exports = { test, expect, base };
