/**
 * Usage scenario: sign in, sign out, change password.
 *
 * Most of the suite starts already signed in through storageState; this spec
 * covers the way there — and the protection mechanisms behind it (validation,
 * CSRF, login throttle, session cookie attributes).
 *
 * api.js logs every API error through console.error, which is expected in
 * negative tests: each test declares that with probe.allow(/pattern/) instead
 * of loosening the general rule.
 */

const { test, expect } = require("../fixtures");
const panel = require("../lib/panel");
const { USERS } = require("../lib/users");
const { request } = require("@playwright/test");
const cfg = require("../lib/config");
const { resetRateLimits } = require("../lib/instance");

/** Fresh context without a session, with console watching attached. */
async function anon(browser, probe) {
	const { context, page } = await panel.openLoggedOut(browser);
	probe.attach(page);
	return { context, page };
}

test.describe("Sign in", () => {
	test("login screen shows form and submit button", async ({ browser }) => {
		const { context, page } = await panel.openLoggedOut(browser);
		await expect(page.locator("#login-screen")).toBeVisible();
		await expect(page.locator("#login-form #username")).toBeVisible();
		await expect(page.locator("#login-form #password")).toBeVisible();
		await expect(page.locator("#login-form button[type=submit]")).toBeVisible();
		await context.close();
	});

	test("username and password lead into the panel", async ({
		browser,
		probe,
	}) => {
		const { context, page } = await anon(browser, probe);
		await panel.login(page, "redakteur");
		await panel.waitForApp(page);
		await expect(page.locator(".sidebar .username")).toHaveText(
			USERS.redakteur.username,
		);
		await expect(page.locator(".role-badge")).toContainText(/redakteur/i);
		await context.close();
	});

	test("required fields block submitting", async ({ browser }) => {
		const { context, page } = await panel.openLoggedOut(browser);
		await page.click("#login-form button[type=submit]");
		const invalidFields = await page.evaluate(
			() =>
				[
					document.getElementById("username"),
					document.getElementById("password"),
				].filter((el) => !el.checkValidity()).length,
		);
		expect(invalidFields).toBe(2);
		await expect(page.locator("#app")).not.toHaveClass(/active/);
		await context.close();
	});

	test("wrong password stays on the login screen", async ({
		browser,
		probe,
	}) => {
		const { context, page } = await anon(browser, probe);
		probe.allow(/Invalid credentials/);
		await panel.loginViaUi(page, USERS.admin.username, "deliberately-wrong-123");
		await expect(page.locator("#login-error")).toContainText(
			/credentials|incorrect/i,
		);
		await expect(page.locator("#app")).not.toHaveClass(/active/);
		await context.close();
	});

	test("unknown user reports the same error (no user enumeration)", async ({
		browser,
		probe,
	}) => {
		const { context, page } = await anon(browser, probe);
		probe.allow(/Invalid credentials/);
		await panel.loginViaUi(page, "user-does-not-exist", "E2eUnknown!Pass1");
		await expect(page.locator("#login-error")).toContainText(
			/incorrect|credentials/i,
		);
		await context.close();
	});

	test("too short username returns a validation message", async ({
		browser,
		probe,
	}) => {
		const { context, page } = await anon(browser, probe);
		probe.allow(/Validation failed/);
		const pending = page.waitForResponse((res) =>
			res.url().endsWith("/api/login.php"),
		);
		await panel.loginViaUi(page, "ab", "E2eTooShort!Password1");
		const resp = await pending;
		// v1.2 TASK-12's wire shape, end to end: every JSON answer names its
		// charset — api/bootstrap.php declares it, and since 2026-12-11 no
		// endpoint cancels that declaration with its own charset-less header.
		expect(resp.headers()["content-type"]).toBe(
			"application/json; charset=utf-8",
		);
		const body = await resp.json();
		expect(body.success).toBe(false);
		expect(body.errors?.username).toBeTruthy();
		await context.close();
	});

	test("logout ends the session, the API answers 401 afterwards", async ({
		browser,
		probe,
	}) => {
		const { context, page } = await anon(browser, probe);
		await panel.login(page, "mitarbeiter");
		await panel.waitForApp(page);
		await page.click("#logout-btn");
		await panel.waitForLoginScreen(page);
		const after = await context.request.get("/api/pages/index.php");
		expect(after.status()).toBe(401);
		await context.close();
	});

	test("session cookie carries HttpOnly, SameSite=Lax and Path=/", async ({
		browser,
	}) => {
		const { context, page } = await panel.openLoggedOut(browser);
		await panel.login(page, "admin");
		await panel.waitForApp(page);
		const session = (await context.cookies()).find((c) =>
			/phpsessid/i.test(c.name),
		);
		expect(session, "PHPSESSID cookie present").toBeTruthy();
		expect(session.httpOnly).toBe(true);
		expect(session.sameSite).toBe("Lax");
		expect(session.path).toBe("/");
		await context.close();
	});
});

test.describe("Change password", () => {
	test("account without password_changed_at is redirected to #/change-password", async ({
		browser,
		probe,
	}) => {
		const { context, page } = await anon(browser, probe);
		await panel.login(page, "changeForced");
		await expect(page.locator("#change-password-form")).toBeVisible({
			timeout: 15000,
		});
		expect(page.url()).toContain("#/change-password");
		await context.close();
	});

	test("expired password is redirected the same way", async ({
		browser,
		probe,
	}) => {
		const { context, page } = await anon(browser, probe);
		await panel.login(page, "stale");
		await expect(page.locator("#change-password-form")).toBeVisible({
			timeout: 15000,
		});
		await context.close();
	});

	test("successful change: the new password works, the old one does not", async ({
		browser,
		probe,
	}) => {
		const { context, page } = await anon(browser, probe);
		probe.allow(/Invalid credentials/);
		const next = "E2eNew!Password9";
		await panel.login(page, "firstlogin");
		await expect(page.locator("#change-password-form")).toBeVisible({
			timeout: 15000,
		});
		await changePassword(page, USERS.firstlogin.password, next, next);

		const toast = await panel.waitForToast(page);
		expect(toast, `toast after the change: ${toast}`).toMatch(
			/changed|geändert|success/i,
		);
		await page.waitForFunction(() => location.hash === "#/dashboard", null, {
			timeout: 15000,
		});

		await page.click("#logout-btn");
		await panel.waitForLoginScreen(page);

		// site/config.php is replaced atomically under a new inode, so a worker can
		// still answer from the previous compiled file for a moment. Both sides of
		// the change are therefore polled against the API — which is the boundary
		// that matters — instead of asserted once through the form.
		await expect
			.poll(
				async () =>
					loginStatus(USERS.firstlogin.username, USERS.firstlogin.password),
				{ timeout: 15000, interval: 1000 },
			)
			.toBe(401);
		await expect
			.poll(async () => loginStatus(USERS.firstlogin.username, next), {
				timeout: 15000,
				interval: 1000,
			})
			.toBe(200);
		await context.close();
	});

	test("rotation kills the second session and drops the tokens named in the answer", async ({
		browser,
		probe,
	}) => {
		// SEC-07 (Decision 0069): a stolen second browser must not survive
		// the rotation — the auth door compares the session's password stamp.
		// Two logins here plus the session-bootstrap logins would exceed the
		// login budget (5 per 300 s at api/login.php) — the throttle is pinned
		// by its own test, this one clears the bucket first.
		resetRateLimits();
		const { context: ctxA, page: pageA } = await anon(browser, probe);
		await panel.login(pageA, "rotator");
		await panel.waitForApp(pageA);

		const { context: ctxB, page: pageB } = await anon(browser, probe);
		await panel.login(pageB, "rotator");
		await panel.waitForApp(pageB);

		// A token bound to the rotator account (create defaults to the caller).
		const csrf = await (await pageA.request.get("/api/csrf-token.php")).json();
		const minted = await pageA.request.post("/api/tokens/create.php", {
			form: { name: "rotation-e2e", permissions: "entry.view" },
			headers: { "X-CSRF-Token": csrf.token },
		});
		expect(minted.status()).toBe(201);

		const next = "E2eRotated!Passwort9";
		await pageA.evaluate(() => {
			location.hash = "#/change-password";
		});
		await expect(pageA.locator("#change-password-form")).toBeVisible();
		await changePassword(pageA, USERS.rotator.password, next, next);

		const toast = await panel.waitForToast(pageA);
		expect(toast, `toast after rotation: ${toast}`).toMatch(
			/changed|geändert|success/i,
		);

		// D1: the OTHER browser — its session predates the new stamp — dies
		// at the door of any authenticated endpoint.
		await expect
			.poll(async () => (await ctxB.request.get("/api/collections/index.php")).status(), {
				timeout: 15000,
				interval: 1000,
			})
			.toBe(401);

		// D3: the token is gone from the list (the answer named it — pinned
		// wire-side in PasswordRotationWireTest; the list is the truth here).
		const listed = await (await pageA.request.get("/api/tokens/index.php")).json();
		expect((listed.tokens || []).map((t) => t.name)).not.toContain("rotation-e2e");

		// The rotating session itself survives its own change.
		expect((await ctxA.request.get("/api/collections/index.php")).status()).toBe(200);

		await ctxA.close();
		await ctxB.close();
	});

	test("confirmation has to match the new password", async ({
		browser,
		probe,
	}) => {
		const { context, page } = await anon(browser, probe);
		probe.allow(/match|stimmt|überein/i);
		await panel.login(page, "changeMismatch");
		await expect(page.locator("#change-password-form")).toBeVisible({
			timeout: 15000,
		});
		await changePassword(
			page,
			USERS.changeMismatch.password,
			"E2eOther!Password1",
			"E2eMismatch!1",
		);
		const toast = await panel.waitForToast(page);
		expect(toast).toMatch(/match|stimmt|überein/i);
		await expect(page.locator("#change-password-form")).toBeVisible();
		await context.close();
	});

	test("weak new password is rejected", async ({ browser, probe }) => {
		const { context, page } = await anon(browser, probe);
		probe.allow(/requirements|Anforderung|strength|weak/i);
		await panel.login(page, "changeWeak");
		await expect(page.locator("#change-password-form")).toBeVisible({
			timeout: 15000,
		});
		await changePassword(page, USERS.changeWeak.password, "12345678", "12345678");
		const toast = await panel.waitForToast(page);
		expect(toast).toMatch(/requirements|Anforderung|strength|weak/i);
		await expect(page.locator("#change-password-form")).toBeVisible();
		await context.close();
	});
});

test.describe("Protection mechanisms", () => {
	test("mutation with an invalid CSRF token is rejected with 419", async ({
		api,
	}) => {
		const { status, body } = await api.post(
			"/api/pages/create.php",
			{ slug: "csrf-case", title: "CSRF case" },
			{ token: "swapped-and-invalid" },
		);
		expect(status).toBe(419);
		expect(body.success).toBe(false);
	});

	test("five failed attempts, then the login throttle answers 429", async ({
		browser,
		probe,
	}) => {
		const { context, page } = await anon(browser, probe);
		probe.allow(/Invalid credentials|Too many login/);
		let last = null;
		for (let attempt = 0; attempt < 6; attempt += 1) {
			const pending = page.waitForResponse((res) =>
				res.url().endsWith("/api/login.php"),
			);
			await panel.loginViaUi(
				page,
				USERS.admin.username,
				`wrong-${attempt}-123456`,
			);
			last = await pending;
		}
		expect(last.status()).toBe(429);
		expect((await last.json()).message).toMatch(/too many/i);
		await context.close();
	});

	// PANELUI-10 (issue #508): the lockout's wait is named — the error is
	// visible, announced (role="alert"), focused, and carries the wait the
	// 429's retryAfter measured. The blind wait is the failure mode.
	test("the lockout names its wait — announced, focused, no blind wait", async ({
		browser,
		probe,
	}) => {
		resetRateLimits();
		const { context, page } = await anon(browser, probe);
		probe.allow(/Invalid credentials|Too many login/);
		// Five wrong passwords spend the budget (5 per 300 s); the sixth
		// is the lockout.
		for (let attempt = 0; attempt < 6; attempt += 1) {
			await panel.loginViaUi(
				page,
				USERS.admin.username,
				`wrong-${attempt}-123456`,
			);
		}
		const error = page.locator("#login-error");
		await expect(error).toBeVisible();
		await expect(error).toHaveAttribute("role", "alert");
		await expect(error).toBeFocused();
		await expect(error).toContainText(/minute|second/);
		await context.close();
		resetRateLimits();
	});

	// PANELUI-12 (issue #512): the pre-auth screen is the one screen the
	// catalog never reached — the auth-gated ui.php 401s before a session
	// exists, so every i18n.t() fell through to the raw key (the login
	// button rendered "sign-in" after submit; the screen stayed English
	// under lang="de"). The subset bootstraps inline; the en-locale
	// distinguisher is raw-key-vs-catalog, which the button reset carries.
	test("the pre-auth screen carries the catalog — no raw keys", async ({
		browser,
		probe,
	}) => {
		resetRateLimits();
		const { context, page } = await anon(browser, probe);
		probe.allow(/Invalid credentials/);

		// The seed rides the logged-out page...
		expect(await page.evaluate(() => !!window.cms_preauth_i18n)).toBe(true);
		// ...and the catalog is live before any session exists. The seed is
		// applied at init — which the boot guard runs after the route modules
		// resolve (awaited dynamic imports) — so the observable state is
		// waited for, not assumed at load.
		await page.waitForFunction(
			() => window.i18n && window.i18n.has("login-sign-in"),
		);

		// A failed login resets the button through the catalog — the raw key
		// "sign-in" is what rendered here before the seed existed.
		await panel.loginViaUi(
			page,
			USERS.admin.username,
			"deliberately-wrong-123",
		);
		await expect(page.locator("#login-form button[type=submit]")).toHaveText(
			"Sign In",
		);

		await context.close();
		resetRateLimits();
	});

	test("without a session the API returns 401 instead of content", async ({
		browser,
	}) => {
		const { context } = await panel.openLoggedOut(browser);
		const res = await context.request.get("/api/collections/index.php");
		expect(res.status()).toBe(401);
		await context.close();
	});
});

/** Login through the API in a throwaway context; returns the HTTP status. */
async function loginStatus(username, password) {
	const probe = await request.newContext({
		baseURL: cfg.BASE_URL,
		storageState: { cookies: [], origins: [] },
	});
	const token = (await (await probe.get("/api/csrf-token.php")).json()).token;
	const res = await probe.post("/api/login.php", {
		data: { username, password },
		headers: { "X-CSRF-Token": token },
	});
	await probe.dispose();
	resetRateLimits();
	return res.status();
}

/** Fill in and submit the change-password form. */
async function changePassword(page, current, next, confirm) {
	await page.fill("#current-password", current);
	await page.fill("#new-password", next);
	await page.fill("#confirm-password", confirm);
	await page.click("#change-password-form button[type=submit]");
}
