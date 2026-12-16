/**
 * Usage scenario: scheduled publishing through the cron leg (EDT-02, Decision 0075).
 *
 * The promise, measured end to end: an entry scheduled by an editor carries
 * the scheduled badge AND its next-fire value in the panel; the frontend does
 * not surface it; `php cli/gestalt publish:scheduled` — the operator's cron
 * line, run here as a real child process against the instance copy — flips
 * it to published through the normal path, and the frontend answer follows.
 * The honesty rule rides too: a collection that did not declare publish_at
 * cannot schedule at all (the validate door answers, 400).
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const cfg = require("../lib/config");
const { spawnSync } = require("child_process");

const NEWS = "news";
const EVENTS = "events";

/** The cron leg, run where the instance lives — same command the runbook ships. */
function publishScheduled(...args) {
	return spawnSync("php", ["cli/gestalt", "publish:scheduled", ...args], {
		cwd: cfg.INSTANCE_DIR,
		encoding: "utf8",
	});
}

const isoMinutes = (date) =>
	`${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(
		date.getDate(),
	).padStart(2, "0")}T${String(date.getHours()).padStart(2, "0")}:${String(
		date.getMinutes(),
	).padStart(2, "0")}`;

test.describe("Scheduled publishing (Decision 0075)", () => {
	test("the cron leg publishes due entries and the frontend follows", async ({
		api,
		page,
		sweep,
	}) => {
		test.setTimeout(60000);
		const title = panel.unique("E2E Scheduled");
		// Written 12 h back in the installation's own wall time — comfortably
		// due under any timezone posture (0075 stores the time as written).
		const publishAt = isoMinutes(new Date(Date.now() - 12 * 3600 * 1000));

		const created = await api.post(
			"/api/entries/create.php",
			// Form-encoded string, not an object: create.php reads custom
			// blueprint fields through $_POST, and an object payload rides as
			// JSON where that loop sees nothing — publish_at would silently
			// drop (measured in development).
			new URLSearchParams({
				collection: NEWS,
				title,
				status: "scheduled",
				publish_at: publishAt,
			}).toString(),
			{ headers: { "Content-Type": "application/x-www-form-urlencoded" } },
		);
		expect(created.status, JSON.stringify(created.body)).toBe(201);

		const list = await api.get(`/api/entries/index.php?collection=${NEWS}`);
		const entry = list.body.data.entries.find((e) => e.title === title);
		expect(entry, `entry "${title}" not found after create`).toBeTruthy();
		const entryId = entry.id || entry.slug;
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", { collection: NEWS, entryId });
		});

		// The panel shows the scheduled state and the next-fire value —
		// formatted in the panel locale (PANELUI-16), never the raw ISO.
		await panel.goto(page, `#/collections/${NEWS}`);
		await page.waitForSelector(".entry-status", { timeout: 10000 });
		const row = page.locator(`tr:has-text("${title}")`);
		await expect(row.locator(".entry-status.scheduled")).toHaveCount(1);
		const badge = row.locator(".entry-next-fire");
		await expect(badge).toBeVisible();
		const panelLocale = await page.evaluate(
			() => window.i18n?.getLocale() ?? "en",
		);
		const formatted = await page.evaluate(
			([value, locale]) => new Date(value).toLocaleString(locale),
			[publishAt, panelLocale],
		);
		await expect(badge).toContainText(formatted);
		await expect(badge).not.toContainText(publishAt);

		// The frontend gate keeps its word: scheduled is not published.
		const url = entry.url || `/news/${entry.slug}`;
		expect((await api.get(url)).status).toBe(404);

		// The cron leg — the runbook's exact command, as a real process.
		// (Development evidence: a validation-carrying partial flip failed on
		// the news bundle's required title — the reason the command follows
		// update.php's pre-validated shape, pinned by the required-field test.)
		const run = publishScheduled();
		expect(run.status, run.stderr).toBe(0);
		expect(run.stdout).toContain(`${entry.slug}`);
		expect(run.stdout).toMatch(/1 published/);

		// The flip rode the normal path: the frontend now answers.
		expect((await api.get(url)).status).toBe(200);

		// And the panel badge moved with it — a reload, because the SPA's
		// same-route hash navigation keeps its rendered table (measured).
		await panel.goto(page, `#/collections/${NEWS}`);
		await page.reload();
		await page.waitForSelector(".entry-status", { timeout: 10000 });
		await expect(
			page.locator(`tr:has-text("${title}") .entry-status.published`),
		).toHaveCount(1);
	});

	test("a collection without publish_at cannot schedule — the door answers", async ({
		api,
		sweep,
	}) => {
		const title = panel.unique("E2E Undeclared");
		const refused = await api.post(
			"/api/entries/create.php",
			new URLSearchParams({
				collection: EVENTS,
				title,
				status: "scheduled",
				publish_at: isoMinutes(new Date(Date.now() + 3600 * 1000)),
			}).toString(),
			{ headers: { "Content-Type": "application/x-www-form-urlencoded" } },
		);
		expect(refused.status).toBe(422);
		expect(JSON.stringify(refused.body)).toContain("publish_at");

		// Nothing was written: the refusal is the door, not a half-save.
		const list = await api.get(`/api/entries/index.php?collection=${EVENTS}`);
		expect(list.body.data.entries.some((e) => e.title === title)).toBe(false);
	});
});
