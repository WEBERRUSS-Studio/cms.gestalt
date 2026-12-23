/**
 * Panel helpers — the recurring interactions with the admin UI.
 *
 * Selectors deliberately follow the panel's stable anchors: ids (#login-form,
 * #confirm-ok, #global-search), data attributes ([data-route], [data-action],
 * [data-i18n]) and form field names. Bare CSS classes are used only where the
 * panel offers nothing more semantic (.toast, .loading-overlay).
 */

const cfg = require("./config");
const { USERS } = require("./users");
const { resetRateLimits } = require("./instance");

/** Path of a role's storageState file. */
function stateFile(role) {
	return cfg.stateFor(role);
}

/** Open a browser context carrying a role's stored session. */
async function openAs(browser, role, options = {}) {
	const context = await browser.newContext({
		storageState: stateFile(role),
		...options,
	});
	return { context, page: await context.newPage() };
}

/**
 * Context WITHOUT a session.
 *
 * Important: the suite's `browser` fixture inherits `use.storageState` from the
 * config, so a bare browser.newContext() would already be signed in as admin.
 * Testing the login screen or 401/403 means clearing the session explicitly.
 */
async function openLoggedOut(browser, options = {}) {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
		...options,
	});
	const page = await context.newPage();
	await page.goto(cfg.PANEL_URL, { waitUntil: "domcontentloaded" });
	await waitForLoginReady(page);
	return { context, page };
}

/** Log in through the login form itself (for auth scenarios). */
async function loginViaUi(page, username, password) {
	await page.fill("#username", username);
	await page.fill("#password", password);
	await page.click('button[type="submit"]');
}

/**
 * Log in with a role's stored credentials.
 *
 * The chain is awaited phase by phase (issue #395): the credential POST
 * gets its own response wait, so a refused or failing login fails here
 * with its status and body instead of surfacing as a timeout on a view
 * further down; the boot wait is the suite's existing budget; whatever
 * a test asserts after login measures that test's promise, not this
 * chain.
 */
async function login(page, role) {
	const user = USERS[role];
	const pending = page.waitForResponse(
		(res) => res.url().endsWith("/api/login.php"),
		{ timeout: 30_000 },
	);
	await loginViaUi(page, user.username, user.password);
	const response = await pending;
	if (!response.ok()) {
		const body = await response.text().catch(() => "");
		throw new Error(
			`login as ${user.username} answered ${response.status()}: ${body.slice(0, 300)}`,
		);
	}
	// The app screen is active once init() has locales and translations
	// (wiring.js); that is the same 15 s the rest of the suite gives a
	// boot. The forced-change form renders right after it.
	await waitForApp(page);
	return page;
}

/** Wait until the SPA is active (app view instead of the login screen). */
async function waitForApp(page) {
	await page.waitForFunction(
		() => document.getElementById("app")?.classList.contains("active") === true,
		null,
		{ timeout: 15000 },
	);
}

/** Wait until the login screen is visible again. */
async function waitForLoginScreen(page) {
	await page.waitForFunction(
		() => {
			const screen = document.getElementById("login-screen");
			return !!screen && !screen.classList.contains("is-hidden");
		},
		null,
		{ timeout: 15000 },
	);
}

/** Wait for the asynchronous route boot before filling the login form. */
async function waitForLoginReady(page) {
	await waitForLoginScreen(page);
	await page.waitForFunction(() => window.i18n?.has("login-sign-in") === true, null, {
		timeout: 15000,
	});
}

/** Navigate to a hash route and wait for the rendered view. */
async function goto(page, hash) {
	// The suite boots the panel hundreds of times a minute and the instance
	// allows 100 reads per minute per endpoint, so a plain navigation can trip
	// the limiter — after which the panel repeats the failed locale fetch and
	// makes it worse. Clearing the counters before navigating keeps test volume
	// out of the picture; rate limiting itself is asserted on purpose in
	// 95-security, which drives the API directly.
	resetRateLimits();
	await page.goto(`${cfg.PANEL_URL}${hashOf(hash)}`, {
		waitUntil: "domcontentloaded",
	});
	await waitReady(page);
}

/** Accepts routes without a leading #; /panel/#/site is the SPA form. */
function hashOf(hash) {
	if (hash === "" || hash === "/") {
		return "";
	}
	return hash.startsWith("#") ? hash : `#${hash}`;
}

/** Navigate inside the SPA (no full reload). */
async function navigate(page, hash) {
	await page.evaluate((h) => {
		window.location.hash = h;
	}, hashOf(hash));
	await waitReady(page);
}

/** Wait until the content area has content and no loading overlay is active. */
async function waitReady(page) {
	await page.waitForFunction(
		() => {
			const area = document.getElementById("content-area");
			if (!area || area.textContent.trim() === "") {
				return false;
			}
			const overlay = document.querySelector(".loading-overlay");
			return (
				!overlay ||
				overlay.classList.contains("is-hidden") ||
				getComputedStyle(overlay).display === "none"
			);
		},
		null,
		{ timeout: 15000 },
	);
}

/** Sidebar link of a route. */
function navLink(page, route) {
	return page.locator(`.nav-link[data-route="${route}"]`);
}

/** Wait for a toast notification (success/warning/error). */
async function waitForToast(page, text = null, type = null) {
	const toast = page.locator(".toast").last();
	await toast.waitFor({ state: "visible", timeout: 10000 });
	if (type) {
		// The toast renders `class="toast ${type}"` (utilities.js showToast) —
		// the type is a second class, not a "toast-" prefix (QUALITY-106's
		// honest-toast pin exposed the dead, mismatched branch).
		await expectClass(toast, type);
	}
	if (text === null) {
		return (await toast.innerText()).trim();
	}
	await expectText(toast, text);
	return (await toast.innerText()).trim();
}

async function expectText(locator, text) {
	const content = (await locator.innerText()).toLowerCase();
	if (!content.includes(text.toLowerCase())) {
		throw new Error(`expected text "${text}", found "${content.slice(0, 200)}"`);
	}
}

async function expectClass(locator, cls) {
	const attr = (await locator.getAttribute("class")) || "";
	if (!attr.includes(cls)) {
		throw new Error(`expected class "${cls}", found "${attr}"`);
	}
}

/** Accept or cancel the confirmation dialog. */
async function confirmDialog(page, accept = true) {
	const dialog = page.locator("#confirm-dialog");
	await dialog.waitFor({ state: "visible", timeout: 10000 });
	await page.click(accept ? "#confirm-ok" : "#confirm-cancel");
	await dialog.waitFor({ state: "hidden", timeout: 10000 });
}

/** Fill and confirm the prompt dialog (name entry). */
async function promptDialog(page, value) {
	const dialog = page.locator("#prompt-dialog");
	await dialog.waitFor({ state: "visible", timeout: 10000 });
	await page.fill("#prompt-input", value);
	await page.click("#prompt-ok");
	await dialog.waitFor({ state: "hidden", timeout: 10000 });
}

/** Button in the content area whose text matches (case-insensitive). */
function buttonByText(page, text) {
	return page
		.locator("#content-area button", {
			hasText: new RegExp(escapeRegExp(text), "i"),
		})
		.first();
}

function escapeRegExp(value) {
	return value.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
}

/** Unique name for test data, so runs cannot collide. */
let seq = 0;
function unique(prefix) {
	seq += 1;
	return `${prefix}-${Date.now().toString(36)}-${seq}`;
}

module.exports = {
	stateFile,
	openAs,
	openLoggedOut,
	login,
	loginViaUi,
	waitForApp,
	waitForLoginScreen,
	waitForLoginReady,
	goto,
	hashOf,
	navigate,
	waitReady,
	navLink,
	waitForToast,
	confirmDialog,
	promptDialog,
	buttonByText,
	unique,
	expectText,
};
