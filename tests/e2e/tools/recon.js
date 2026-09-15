/**
 * Recon-Werkzeug — DOM-Struktur je Panel-Route exportieren.
 *
 * Kein Test, sondern ein Wartungswerkzeug: es fährt den isolierten Stack an,
 * öffnet jede Route und schreibt eine kompakte Zusammenfassung der
 * interaktiven Elemente nach .e2e/recon.json. Daraus werden die Selektoren
 * der Specs abgeleitet; bei UI-Umbauten einmal neu laufen und diffen.
 *
 *   node tests/e2e/tools/recon.js            # baut eine eigene Instanz
 *   E2E_REUSE=1 node tests/e2e/tools/recon.js  # nutzt einen laufenden Stack
 */

const fs = require("fs");
const path = require("path");
const { chromium } = require("@playwright/test");
const cfg = require("../lib/config");
const panel = require("../lib/panel");
const { build, teardown, resetRateLimits } = require("../lib/instance");
const { ensureSessions } = require("../lib/session");

/** Routen, deren Ansicht das Recon einsammelt (admin-Sicht). */
const ROUTES = [
	"/dashboard",
	"/pages",
	"/pages/create",
	"/pages/translations",
	"/site",
	"/collections",
	"/files",
	"/trash",
	"/blueprints",
	"/plugins",
	"/updates",
	"/users",
	"/api-tokens",
];

/** Detail-Routen (Editor-Ansichten) — werden aus den Listenansichten abgeleitet. */
const DETAIL_SUFFIXES = ["/entries/new", "/blueprint", "/translations"];

/** aus einer Listen-Route werden Detail-Routen gebaut, aber nur sparsam. */
function detailHashes(listLinks) {
	const collection = listLinks.find((h) => /#\/collections\/[^/]+$/.test(h));
	const page = listLinks.find((h) => /#\/pages\//.test(h));
	const out = [];
	if (page) {
		out.push(page.replace("#", ""));
	}
	if (collection) {
		const base = collection.replace("#", "");
		out.push(base, ...DETAIL_SUFFIXES.map((s) => base + s));
	}
	return out;
}

/** Kompakte Zusammenfassung eines Containers: ids, Buttons, Felder, Aktionen. */
const DUMP_EXPRESSION = `(() => {
	const root = document.getElementById('content-area') || document.body;
	const pick = (el) => ({
		tag: el.tagName.toLowerCase(),
		id: el.id || undefined,
		name: el.getAttribute('name') || undefined,
		type: el.getAttribute('type') || undefined,
		action: el.getAttribute('data-action') || undefined,
		params: el.getAttribute('data-params') || undefined,
		text: (el.textContent || '').replace(/\\s+/g, ' ').trim().slice(0, 60) || undefined,
	});
	return {
		title: document.getElementById('page-title')?.textContent?.trim() || null,
		breadcrumbs: Array.from(document.querySelectorAll('#breadcrumbs a, #breadcrumbs span')).map(e => e.textContent.trim()),
		buttons: Array.from(root.querySelectorAll('button, a.btn, [role="button"]')).map(pick).slice(0, 40),
		inputs: Array.from(root.querySelectorAll('input, select, textarea')).map(pick).slice(0, 60),
		actions: Array.from(new Set(Array.from(root.querySelectorAll('[data-action]')).map(e => e.getAttribute('data-action')))),
		links: Array.from(root.querySelectorAll('a[href]')).map(e => e.getAttribute('href')).slice(0, 40),
		tables: Array.from(root.querySelectorAll('table')).map(t => Array.from(t.querySelectorAll('thead th')).map(h => h.textContent.trim())),
		headings: Array.from(root.querySelectorAll('h1,h2,h3,h4')).map(h => h.textContent.trim()).slice(0, 20),
		empty: (root.textContent || '').replace(/\\s+/g, ' ').trim().slice(0, 200),
	};
})()`;

/** Seiten-Editor und Entry-Editor brauchen einen konkreten Slug/Eintrag. */
async function detailLinks(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/collections");
	const collections = await page.$$eval('a[href*="#/collections/"]', (els) =>
		Array.from(new Set(els.map((e) => e.getAttribute("href"))))
	);
	await panel.goto(page, "#/pages");
	const pages = await page.$$eval('a[href*="#/pages/"]', (els) =>
		Array.from(new Set(els.map((e) => e.getAttribute("href"))))
	);
	await context.close();
	return detailHashes([...collections, ...pages]);
}

/** Eine Route anfahren und ihre Struktur abgreifen. */
async function dumpRoute(browser, hash) {
	const { context, page } = await panel.openAs(browser, "admin");
	const consoleErrors = [];
	page.on("console", (m) => m.type() === "error" && consoleErrors.push(m.text()));
	page.on("pageerror", (e) => consoleErrors.push(`pageerror: ${e.message}`));
	await panel.goto(page, hash);
	// Listenansichten füllen sich nach einem zweiten API-Schritt; auf konkrete
	// Elemente warten die Specs selbst (auto-waiting), hier reicht Settle-Zeit.
	await page.waitForTimeout(1500);
	const snapshot = await page.evaluate(DUMP_EXPRESSION);
	await context.close();
	return { hash, snapshot, consoleErrors };
}

async function main() {
	let child = null;
	if (!process.env.E2E_REUSE) {
		({ child } = await build());
		await ensureSessions();
		resetRateLimits();
	}
	const browser = await chromium.launch();
	const routes = [...ROUTES, ...(await detailLinks(browser))];

	const out = { generated: new Date().toISOString(), routes: [] };
	for (const hash of routes) {
		const normalized = hash.startsWith("#") ? hash.slice(1) : hash;
		const entry = await dumpRoute(browser, normalized);
		out.routes.push(entry);
		console.log(`[recon] ${entry.hash} — buttons:${entry.snapshot.buttons.length} inputs:${entry.snapshot.inputs.length} errors:${entry.consoleErrors.length}`);
	}
	await browser.close();
	if (child) {
		teardown(child);
	}
	const target = path.join(cfg.E2E_DIR, "recon.json");
	fs.mkdirSync(cfg.E2E_DIR, { recursive: true });
	fs.writeFileSync(target, JSON.stringify(out, null, 1));
	console.log(`[recon] geschrieben: ${target}`);
}

main().catch((err) => {
	console.error(err);
	process.exit(1);
});
