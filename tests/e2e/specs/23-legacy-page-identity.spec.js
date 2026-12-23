/**
 * QUALITY-118: the panel loads a legacy page without ___id and saves it with
 * the claim it actually loaded. The identity is initialized by the write,
 * never reported as a user-field conflict.
 */

const fs = require("fs");
const path = require("path");
const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const cfg = require("../lib/config");

function pageDir(slug) {
	const match = fs
		.readdirSync(path.join(cfg.INSTANCE_DIR, "content"))
		.find((name) => name.endsWith("." + slug));
	expect(match, `no directory for ${slug}`).toBeTruthy();
	return path.join(cfg.INSTANCE_DIR, "content", match);
}

test("the panel saves a legacy page without a false identity conflict", async ({
	page,
	api,
	sweep,
}) => {
	const slug = panel.unique("e2e-legacy-identity");
	const created = await api.post("/api/pages/create.php", {
		slug,
		title: "Legacy page",
		template: "default",
	});
	expect(created.status, JSON.stringify(created.body)).toBeLessThan(400);
	sweep.push(async () => {
		await api.del("/api/pages/delete.php", { _slug: slug });
	});

	const dir = pageDir(slug);
	const file = path.join(dir, "index.md");
	const original = fs.readFileSync(file, "utf8");
	const legacy = original.replace(/^___id:.*\n/m, "");
	expect(legacy, "the fixture must remove the identity").not.toBe(original);
	fs.writeFileSync(file, legacy);

	await panel.goto(page, `#/pages/${slug}`);
	await expect(page.locator("#field-title")).toBeVisible();
	await page.fill("#field-title", "Legacy page saved");
	await page.click("#save-page-btn");
	await panel.waitForToast(page);
	await expect(page.locator("#conflict-dialog")).toBeHidden();

	const saved = fs.readFileSync(file, "utf8");
	expect(saved).toMatch(/^___id:\s*[0-9a-f]{32}$/m);
	const show = await api.get(`/api/pages/show.php?slug=${slug}`);
	expect(show.status, JSON.stringify(show.body)).toBe(200);
	expect(show.body.data.content.title ?? show.body.data.title).toBe(
		"Legacy page saved",
	);
});
