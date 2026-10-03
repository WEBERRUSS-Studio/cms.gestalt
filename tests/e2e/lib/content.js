/**
 * Seed content of the isolated E2E instance.
 *
 * Why this exists: `content/` is gitignored in cms.gestalt — the engine repo
 * ships a two-page skeleton (`01.home`, `02.about`) and no entries. Specs that
 * look at a *listing* (pages table, collection rows, sorting, global search)
 * therefore passed only on a developer checkout that happened to hold demo
 * content, and failed on a fresh one. A core PR then reads as a regression.
 *
 * The seed is created through the panel's own endpoints, not by writing .md
 * files: the flat-file format (the `=== key` sections, `___id`, the i18n hash
 * block) is core-owned, and a fixture that hand-copied it would drift the
 * moment the format changes.
 *
 * Specs read the names from here. A literal "Werkzeug" in a spec and a literal
 * in a seed file are two places that must agree by accident; one list makes
 * them agree by construction.
 */

const { apiContext } = require("./api");

/** Pages the instance must have for the pages table to be a table of a site. */
const SEED_PAGES = [
	{ slug: "impressum", title: "Impressum", template: "default" },
	{ slug: "kontakt", title: "Kontakt", template: "default" },
];

/**
 * Entries per collection. `title` is what the specs assert on; `fragment` is
 * the shorter substring a spec searches for, so a rename updates one place.
 */
const SEED_ENTRIES = [
	{
		collection: "news",
		title: "Das Werkzeug tritt zurück",
		fragment: "Werkzeug",
		date: "2026-05-21",
		status: "published",
		content: "Das Werkzeug tritt zurück, wenn das Ergebnis den Blick sperrt.",
	},
	{
		collection: "news",
		title: "Weissraum ist kein Rest",
		fragment: "Weissraum",
		date: "2026-06-10",
		status: "published",
		content: "Weissraum ist kein Rest, sondern eine Entscheidung.",
	},
	{
		collection: "news",
		title: "Markdown als Langzeitformat",
		fragment: "Langzeitformat",
		date: "2026-07-02",
		status: "draft",
		content: "Markdown überlebt die Oberfläche, die es anzeigt.",
	},
	{
		collection: "team",
		title: "Ada Berger",
		fragment: "Ada",
		status: "published",
		content: "Ada Berger hält die Redaktion zusammen.",
	},
	{
		collection: "team",
		title: "Jonas Keller",
		fragment: "Jonas",
		status: "published",
		content: "Jonas Keller baut die Werkzeuge.",
	},
];

/** Titles the search spec can look for, derived from the seed above. */
const SEARCH_TERM = SEED_ENTRIES.find((e) => e.fragment === "Ada").fragment;

/**
 * Create the seed content through the panel's endpoints, as the admin session.
 *
 * Idempotent per instance: the instance is rebuilt from the repo copy on every
 * run, so the content is always created fresh — but a name that already exists
 * is skipped rather than duplicated, so a run with E2E_KEEP=1 stays usable.
 *
 * @param {string} role role whose session creates the content
 * @returns {Promise<{pages: number, entries: number}>}
 */
async function seedContent(role = "admin") {
	const api = await apiContext(role);

	const existingPages = new Set(
		((await api.get("/api/pages/index.php")).body?.data?.pages || []).map((p) => p.slug),
	);
	let pages = 0;
	for (const page of SEED_PAGES) {
		if (existingPages.has(page.slug)) continue;
		const res = await api.post("/api/pages/create.php", {
			slug: page.slug,
			title: page.title,
			template: page.template,
			content: `${page.title} — Inhalt der E2E-Instanz.`,
		});
		if (res.status >= 400) {
			throw new Error(`seed page ${page.slug}: ${res.status} ${JSON.stringify(res.body)}`);
		}
		pages++;
	}

	let entries = 0;
	for (const entry of SEED_ENTRIES) {
		const list = await api.get(`/api/entries/index.php?collection=${entry.collection}`);
		const titles = (list.body?.data?.entries || []).map((e) => e.title);
		if (titles.includes(entry.title)) continue;

		const res = await api.post("/api/entries/create.php", {
			collection: entry.collection,
			title: entry.title,
			date: entry.date,
			status: entry.status,
			content: entry.content,
		});
		if (res.status >= 400) {
			throw new Error(
				`seed entry ${entry.collection}/${entry.title}: ${res.status} ${JSON.stringify(res.body)}`,
			);
		}
		entries++;
	}

	return { pages, entries };
}

module.exports = { SEED_PAGES, SEED_ENTRIES, SEARCH_TERM, seedContent };
