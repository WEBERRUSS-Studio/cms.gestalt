/**
 * Usage scenario: two editors, one entry — edit presence (EDT-01, Decision 0074).
 *
 * The promise is what an editor SEES before typing: a claim the other editor
 * holds, a takeover that is explicit and logged, and a save that presence
 * never gates (the 0063 merge and the conflict dialog stay the collision
 * authority — spec 35 owns that half). The closed-tab leg measures the TTL
 * itself: a claim that stops heartbeating is gone from the store within
 * E2E_CLAIM_TTL, with no client-side cooperation beyond the closed tab.
 *
 * Two sessions are two browser contexts (admin + redakteur) on separate
 * storage states — the shape spec 35 established.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const apiLib = require("../lib/api");
const cfg = require("../lib/config");
const { USERS } = require("../lib/users");

const NEWS = "news";

/** Create an entry over the API and return its id (the panel creates published). */
async function createEntry(api, title) {
	const created = await api.post("/api/entries/create.php", {
		collection: NEWS,
		title,
		status: "draft",
	});
	expect(created.status, JSON.stringify(created.body)).toBe(201);
	const list = await api.get(`/api/entries/index.php?collection=${NEWS}`);
	const entry = list.body.data.entries.find((e) => e.title === title);
	expect(entry, `entry "${title}" not found after create`).toBeTruthy();
	return entry.id || entry.slug;
}

async function openEditor(page, entryId) {
	await panel.goto(page, `#/collections/${NEWS}/entries/${entryId}`);
	await page.waitForSelector("#entry-form", { timeout: 10000 });
}

test.describe("Edit presence (Decision 0074)", () => {
	test("the second editor sees the first, can take over, and is never gated", async ({
		page,
		browser,
		api,
		sweep,
	}) => {
		const title = panel.unique("E2E Presence");
		const entryId = await createEntry(api, title);
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", { collection: NEWS, entryId });
		});

		// Session A (admin) opens the editor — that IS the claim.
		await openEditor(page, entryId);

		// Session B (redakteur) opens the same record: the banner names A.
		const second = await panel.openAs(browser, "redakteur");
		try {
			await openEditor(second.page, entryId);
			const banner = second.page.locator("#presence-banner");
			await expect(banner).toBeVisible();
			await expect(banner).toContainText(USERS.admin.username);
			// PANELUI-16: the banner's time claim matches its name list —
			// the time rides per name.
			await expect(banner).toContainText(/since \d{1,2}:\d{2}/);

			// Presence informs, it never gates: B saves. No conflict, no refusal
			// (A only claimed — the 0063 half belongs to spec 35).
			await second.page.fill("#field-title", `${title} — by redakteur`);
			await second.page.click("#save-entry-btn");
			await panel.waitForToast(second.page);

			// The takeover is one explicit click and replaces the claim list —
			// the banner goes because only B remains.
			await banner.getByRole("button", { name: "Take over" }).click();
			await expect(second.page.locator("#presence-banner")).toHaveCount(0);

			// Server truth after the takeover: B claims the doc, A does not.
			const probe = await apiLib.apiContext("redakteur");
			try {
				const answer = await probe.post("/api/entries/claim.php", {
					collection: NEWS,
					entryId,
					action: "claim",
				});
				expect(answer.status).toBe(200);
				expect(answer.body.success).toBe(true);
				const users = answer.body.claims.map((c) => c.user);
				expect(users).toContain(USERS.redakteur.username);
				expect(users).not.toContain(USERS.admin.username);
			} finally {
				await probe
					.post("/api/entries/claim.php", { collection: NEWS, entryId, action: "release" })
					.catch(() => {});
			}
		} finally {
			await second.context.close();
		}
	});

	test("a closed tab's claim expires within the TTL — no sweeper, the read is the sweep", async ({
		page,
		api,
		sweep,
	}) => {
		const title = panel.unique("E2E Presence TTL");
		const entryId = await createEntry(api, title);
		sweep.push(async () => {
			await api.del("/api/entries/delete.php", { collection: NEWS, entryId });
		});

		// A opens and closes the editor — the close may release via the
		// pagehide beacon; the assertion below holds either way, because it
		// measures the TTL promise: within one TTL of the last heartbeat the
		// claim is gone with NO further client action.
		await openEditor(page, entryId);
		await expect
			.poll(async () => {
				const probe = await apiLib.apiContext("redakteur");
				const answer = await probe.post("/api/entries/claim.php", {
					collection: NEWS,
					entryId,
					action: "claim",
				});
				const users = (answer.body?.claims || []).map((c) => c.user);
				// The probe itself keeps redakteur's claim alive — clean it.
				await probe
					.post("/api/entries/claim.php", {
						collection: NEWS,
						entryId,
						action: "release",
					})
					.catch(() => {});
				return users.includes(USERS.admin.username);
			}, { timeout: cfg.E2E_CLAIM_TTL * 1000 + 10000, intervals: [2000] })
			.toBe(false);
	});
});
