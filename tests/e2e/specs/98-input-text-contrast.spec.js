/**
 * Regression pin for issue #227 — the panel theme must pin the UA color
 * scheme.
 *
 * The finding: input fields take their `background` from the theme tokens
 * (`data-theme` on <html>), but their text color came from the UA `fieldtext`,
 * which follows the *used* color scheme. `:root { color-scheme: light dark }`
 * makes the used scheme follow the OS `prefers-color-scheme` — not the panel
 * toggle. Whenever the two disagreed (light OS + dark theme, dark OS + light
 * theme) the UA painted field text in the OS scheme onto the token background:
 * invisible until selected, exactly what #227 reported.
 *
 * The fix (panel/css/tokens.css): `[data-theme="light"]` declares
 * `color-scheme: light`, `[data-theme="dark"]` declares `color-scheme: dark`,
 * so the UA scheme always equals the token scheme.
 *
 * The pin walks all four OS/theme combinations against the live panel and
 * measures the entry form's text input — computed foreground vs. background
 * contrast must stay at or above the WCAG AA threshold for normal text
 * (4.5:1). Watched red before the fix: OS light + theme dark measured 1.21:1
 * and OS dark + theme light 1.00:1 on the same input.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");

const NEWS = "news";

/** Parse "rgb(r, g, b)" into channels. */
function channels(rgb) {
	return rgb.match(/\d+/g).map(Number);
}

/** WCAG relative luminance of an rgb() string. */
function luminance(rgb) {
	const [r, g, b] = channels(rgb).map((v) => {
		const c = v / 255;
		return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
	});
	return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/** WCAG contrast ratio of two rgb() strings. */
function contrastRatio(fg, bg) {
	const [a, b] = [luminance(fg), luminance(bg)].sort((x, y) => y - x);
	return (a + 0.05) / (b + 0.05);
}

for (const osScheme of ["light", "dark"]) {
	for (const theme of ["light", "dark"]) {
		test(
			`entry form input text stays readable — OS ${osScheme} + theme ${theme}`,
			async ({ browser }) => {
				const { context, page } = await panel.openAs(browser, "admin", {
					colorScheme: osScheme,
				});
				// theme.js reads the stored preference at boot; seed it so the
				// theme is applied before the first paint, like a returning user.
				await context.addInitScript((stored) => {
					try {
						localStorage.setItem("gestalt-theme", stored);
					} catch (_) {
						/* private mode — the test then rides the OS scheme */
					}
				}, theme);
				await panel.goto(page, `#/collections/${NEWS}/entries/new`);
				const input = page.locator("#field-title");
				await expect(input).toBeVisible({ timeout: 15000 });
				const styles = await input.evaluate((el) => {
					const cs = getComputedStyle(el);
					return { color: cs.color, background: cs.backgroundColor };
				});
				expect(
					contrastRatio(styles.color, styles.background),
					`input text ${styles.color} on ${styles.background} fails AA contrast (4.5:1)`,
				).toBeGreaterThanOrEqual(4.5);
				await context.close();
			},
		);
	}
}
