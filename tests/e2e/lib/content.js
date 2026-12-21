/**
 * Seed content of the isolated E2E instance.
 *
 * Why this exists: `content/` is gitignored in cms.gestalt — the engine repo
 * ships one landing page (`00.landing`) and collection schemas, but no entries.
 * Specs that look at a *listing* (pages table, collection rows, sorting, global search)
 * therefore passed only on a developer checkout that happened to hold demo
 * content, and failed on a fresh one. A core PR then reads as a regression.
 *
 * The seed is created through the panel's own endpoints, not by writing .md
 * files: the flat-file format (frontmatter, `___id`, the i18n hash field) is
 * core-owned, and a fixture that hand-copied it would drift the moment the
 * format changes.
 *
 * Specs read the names from here. A literal "Werkzeug" in a spec and a literal
 * in a seed file are two places that must agree by accident; one list makes
 * them agree by construction.
 *
 * The seed owns the collections it writes into (C31). A project checkout is not
 * the demo installation: its content carries its own collections, and seeding
 * `team` into a site that has none died with `404 "Collection not found."` in
 * the global setup — before the first spec ran (measured in the
 * weberruss.studio snapshot, whose collections are `cases`/`contact`/`news`/
 * `thoughts`). In the engine repo the same line only worked because the demo
 * `_config.yml` of `team`/`news` happens to be committed.
 */

const { apiContext } = require("./api");

/** Pages the instance must have for the pages table to be a table of a site. */
const SEED_PAGES = [
	{ slug: "impressum", title: "Impressum", template: "default" },
	{ slug: "kontakt", title: "Kontakt", template: "default" },
];

/**
 * Collections the seed writes into. A missing one is created through
 * `/api/collections/create.php`, its fields through `/api/blueprints/update.php`
 * — the panel's own endpoints, so the fixture cannot drift from the format the
 * panel writes.
 *
 * The field set is what the specs read, not a copy of the demo blueprint:
 * `#field-email`/`#field-tags` in 30-entries, and the `status` select with its
 * option labels in 50-structure. Declaring it here is what lets the same suite
 * run against a project's content: an existing collection keeps the project's
 * own blueprint, a created one gets this shape.
 */
const SEED_COLLECTIONS = [
	{
		name: "news",
		title: "Journal",
		// The trash specs (30-entries, 40-files) delete an entry and look for it
		// again — that only works in a collection declaring softDeletes.
		softDeletes: true,
		fields: {
			title: { type: "text", label: "Titel", required: true },
			slug: { type: "text", label: "Slug" },
			date: { type: "date", label: "Datum", default: "today" },
			status: {
				type: "select",
				label: "Status",
				default: "published",
				options: { published: "Veröffentlicht", draft: "Entwurf" },
			},
			excerpt: { type: "textarea", label: "Kurzbeschreibung", rows: 3 },
			content: { type: "markdown", label: "Inhalt (Markdown)" },
		},
	},
	{
		// The file-picker spec (45-file-picker) opens the entry editor of a
		// collection whose blueprint declares an image field.
		name: "events",
		title: "Events",
		fields: {
			title: { type: "text", label: "Titel", required: true },
			slug: { type: "text", label: "Slug" },
			date: { type: "date", label: "Datum", default: "today" },
			location: { type: "text", label: "Ort" },
			image: { type: "image", label: "Titelbild", accept: "image/*" },
			excerpt: { type: "textarea", label: "Kurzbeschreibung", rows: 3 },
			content: { type: "markdown", label: "Inhalt (Markdown)" },
		},
	},
	{
		name: "team",
		title: "Team",
		fields: {
			title: { type: "text", label: "Name", required: true },
			slug: { type: "text", label: "Slug" },
			status: {
				type: "select",
				label: "Status",
				default: "published",
				options: { published: "Veröffentlicht", draft: "Entwurf" },
			},
			role: { type: "text", label: "Rolle / Berufsbezeichnung" },
			email: { type: "email", label: "E-Mail" },
			tags: { type: "tags", label: "Skills / Tags" },
			content: { type: "markdown", label: "Biografie (Markdown)" },
		},
	},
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
/**
 * Create every seeded collection the instance does not have, and give it the
 * seeded field set. Idempotent: an existing collection is left as it is.
 *
 * @param {object} api CSRF-aware API helper of the seeding role
 * @returns {Promise<string[]>} the collections this run created
 */
async function seedCollections(api) {
	// "Exists" means "exists with its own _config.yml" (C45). A directory without
	// that file is listed as a collection, but its schema is the 4-field
	// fallback: creating an entry in it answers 400 with
	// {"date": ["The date format is invalid."]} (the fallback date is a text field
	// without `default: today`) and its deletes bypass the trash. Skipping it by
	// name handed exactly that phantom to the entry and trash specs — measured in
	// the engine repo: 6 failed / 123 passed. A half-installed collection has no
	// blueprint of its own to protect, so the seed completes it here; the C31
	// rule (a project's own collection keeps its schema) still holds.
	const existing = new Set(
		(
			(await api.get("/api/collections/index.php")).body?.data?.collections || []
		)
			.filter((c) => !c.configMissing)
			.map((c) => c.name),
	);

	const created = [];
	for (const collection of SEED_COLLECTIONS) {
		if (existing.has(collection.name)) continue;

		const res = await api.post("/api/collections/create.php", {
			name: collection.name,
			title: collection.title,
			template: collection.name,
			softDeletes: collection.softDeletes === true,
		});
		if (res.status >= 400) {
			throw new Error(
				`seed collection ${collection.name}: ${res.status} ${JSON.stringify(res.body)}`,
			);
		}

		// create.php only takes a flat field list; the typed schema the entry
		// editor renders lives in the blueprint, so it goes in right after.
		const blueprint = await api.post("/api/blueprints/update.php", {
			collection: collection.name,
			blueprint: JSON.stringify({ fields: collection.fields }),
		});
		if (blueprint.status >= 400) {
			throw new Error(
				`seed blueprint ${collection.name}: ${blueprint.status} ${JSON.stringify(blueprint.body)}`,
			);
		}
		created.push(collection.name);
	}
	return created;
}

async function seedContent(role = "admin") {
	const api = await apiContext(role);

	// Collections before entries: an entry cannot be created into a collection
	// the instance does not have (C31).
	const collections = await seedCollections(api);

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

	return { collections, pages, entries };
}

module.exports = {
	SEED_PAGES,
	SEED_COLLECTIONS,
	SEED_ENTRIES,
	SEARCH_TERM,
	seedCollections,
	seedContent,
};
