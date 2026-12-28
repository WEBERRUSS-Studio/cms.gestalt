const { test } = require("@playwright/test");

test("intentional CI artifact probe", async ({ page }) => {
	await page.goto("/panel/");
	throw new Error("intentional CI artifact probe");
});
