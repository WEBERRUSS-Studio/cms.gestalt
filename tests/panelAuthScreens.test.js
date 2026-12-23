/**
 * GODFILE-22 stage 4 — Auth Screens + Navigation (issue #189).
 *
 * The four adjacent sections moved out of app.js to components/authScreens.js:
 * the Login wiring (submit handler), the Logout button, the Navigation
 * active-state toggle, showApp + showLogin. The module reads the six DOM
 * references at load time against the same static DOM query (the
 * utilities.js precedent), so the spec stands the fixtures up BEFORE the
 * require — the real markup shape of panel/index.php (login-screen with the
 * form + error, the app pane with the username slot, the logout button, the
 * nav links). The listeners attach at load time, exactly as they did in
 * app.js — the spec drives them through real DOM events.
 *
 * window.location.reload() is a jsdom no-op and not spy-able (measured: both
 * the getter-spy and the direct-spy fail — "not declared configurable" /
 * "read only"). The success path therefore asserts its observable state (the
 * button stays disabled, no error surfaces); the reload navigation itself is
 * covered by the existing E2E login flow. Named in issue #189, not silently
 * skipped.
 */

const fs = require("fs");
const path = require("path");

// tests/setup.js mocks the document DOM methods; the module resolves its six
// references at load time — restore from the prototype (the house shape).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.addEventListener = proto.addEventListener.bind(document);
global.document.removeEventListener = proto.removeEventListener.bind(document);

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "authScreens.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

const flush = () => new Promise((r) => setTimeout(r, 0));

// The module globals the region reads bare: i18n + store (the key passthrough
// keeps the assertions readable — t("login.signing_in") === "login.signing_in").
window.i18n = { t: (key) => key };
window.store = {
	login: jest.fn(),
	logout: jest.fn(),
	get: jest.fn(),
	set: jest.fn(),
};

// The fixture — the static markup shape of panel/index.php.
function standUpFixtures({ withUsername = true, withLoginError = true } = {}) {
	document.body.innerHTML = `
		<div id="login-screen" class="active">
			<form id="login-form">
				<input id="username"><input id="password">
				<button type="submit">Sign in</button>
			</form>
			${withLoginError ? '<div id="login-error" class="alert alert-error is-hidden" role="alert" tabindex="-1"></div>' : ""}
		</div>
		<div id="app" class="is-hidden">
			${withUsername ? '<span class="username"></span>' : ""}
		</div>
		<button id="logout-btn">Logout</button>
		<nav>
			<a class="nav-link active" href="#/dashboard">Dashboard</a>
			<a class="nav-link" href="#/collections">Collections</a>
		</nav>
	`;
}

beforeAll(() => {
	standUpFixtures();
	require(path.join(PANEL_JS, "components", "authScreens.js"));
});

beforeEach(() => {
	jest.clearAllMocks();
	window.api = {
		refreshCsrfToken: jest.fn(),
		consumeSessionReturn: jest.fn(() => null),
		sessionExpired: false,
	};
	global.router = {
		...global.router,
		validatedReturnPath: jest.fn((path) => path),
		replaceCurrentPath: jest.fn(),
	};
	window.showConfirm = jest.fn();
	window.store.get.mockImplementation((key) => (key === "error" ? null : false));
});

describe("the seam — the sections moved, the seam followed", () => {
	test("the six DOM references left app.js; the module resolves them", () => {
		expect(appSource).not.toContain('getElementById("login-form")');
		expect(appSource).not.toContain('getElementById("logout-btn")');
		expect(appSource).not.toContain('querySelectorAll(".nav-link")');
		expect(appSource).toContain("components/authScreens.js");
		expect(moduleSource).toContain('getElementById("login-form")');
		expect(moduleSource).toContain('querySelectorAll(".nav-link")');
		// The fixtures are static markup — the module's lookups resolve.
		expect(indexPhp).toContain('id="login-form"');
		expect(indexPhp).toContain('id="logout-btn"');
	});

	// PANELUI-10 (issue #508): the real markup carries the a11y attributes
	// — the spec's fixture mirrors them so the component's focus() lands
	// on a focusable element (tabindex="-1").
	test("the login error is announced and focusable in the real markup", () => {
		expect(indexPhp).toMatch(/id="login-error"[^>]*\brole="alert"/);
		expect(indexPhp).toMatch(/id="login-error"[^>]*\btabindex="-1"/);
	});

	test("showApp + showLogin publish for init() (the bare reads)", () => {
		expect(appSource).not.toContain("function showApp");
		expect(wiringSource).toContain("showApp(username);");
		expect(moduleSource).toContain("window.showApp = showApp;");
		expect(moduleSource).toContain("window.showLogin = showLogin;");
		expect(typeof window.showApp).toBe("function");
		expect(typeof window.showLogin).toBe("function");
	});
});

describe("the Login wiring", () => {
	const submit = () => {
		const form = document.getElementById("login-form");
		const event = new Event("submit", { bubbles: true, cancelable: true });
		form.dispatchEvent(event);
		return { form, event };
	};

	test("the submit is prevented (no page navigation)", () => {
		window.store.login.mockResolvedValue(true);
		const { event } = submit();
		expect(event.defaultPrevented).toBe(true);
	});

	test("the button disables itself with the signing-in label", () => {
		window.store.login.mockResolvedValue(true);
		submit();
		const btn = document.querySelector('#login-form button[type="submit"]');
		expect(btn.disabled).toBe(true);
		expect(btn.textContent).toBe("login.signing_in");
	});

	test("success keeps the button disabled and surfaces no error", async () => {
		window.store.login.mockResolvedValue(true);
		document.getElementById("username").value = "daniel";
		document.getElementById("password").value = "s3cret";
		submit();
		await flush();
		const btn = document.querySelector('#login-form button[type="submit"]');
		expect(btn.disabled).toBe(true);
		expect(document.getElementById("login-error").classList.contains("is-hidden")).toBe(true);
		expect(window.store.login).toHaveBeenCalledWith("daniel", "s3cret");
	});

	test("failure re-enables the button with the sign-in label", async () => {
		window.store.login.mockResolvedValue(false);
		submit();
		await flush();
		const btn = document.querySelector('#login-form button[type="submit"]');
		expect(btn.disabled).toBe(false);
		expect(btn.textContent).toBe("sign-in");
	});

	test("failure shows the store error", async () => {
		window.store.login.mockResolvedValue(false);
		window.store.get.mockReturnValue("Bad password");
		submit();
		await flush();
		const error = document.getElementById("login-error");
		expect(error.textContent).toBe("Bad password");
		expect(error.classList.contains("is-hidden")).toBe(false);
		// PANELUI-10 (issue #508): revealed AND focused — the real markup
		// carries role="alert" (pinned below), the error announces itself
		// and keyboard users land on it instead of BODY.
		expect(document.activeElement).toBe(error);
	});

	test("failure falls back to the i18n label when the store holds none", async () => {
		window.store.login.mockResolvedValue(false);
		window.store.get.mockReturnValue(null);
		submit();
		await flush();
		expect(document.getElementById("login-error").textContent).toBe(
			"error.login_failed",
		);
	});

	test("an expiry login refreshes CSRF before submitting credentials", async () => {
		window.api.sessionExpired = true;
		window.store.login.mockResolvedValue(true);
		submit();
		await flush();
		expect(window.api.refreshCsrfToken).toHaveBeenCalled();
		expect(window.api.refreshCsrfToken.mock.invocationCallOrder[0]).toBeLessThan(
			window.store.login.mock.invocationCallOrder[0],
		);
	});

	test("a successful expiry login restores its validated return before reload", async () => {
		window.store.login.mockResolvedValue(true);
		window.api.consumeSessionReturn.mockReturnValue("/pages/impressum?locale=de");
		global.router.validatedReturnPath.mockReturnValue("/pages/impressum?locale=de");
		submit();
		await flush();
		expect(global.router.validatedReturnPath).toHaveBeenCalledWith(
			"/pages/impressum?locale=de",
		);
		expect(global.router.replaceCurrentPath).toHaveBeenCalledWith(
			"/pages/impressum?locale=de",
		);
	});

	test("an unsafe expiry return falls back to the dashboard", async () => {
		window.store.login.mockResolvedValue(true);
		window.api.consumeSessionReturn.mockReturnValue("https://example.invalid/");
		global.router.validatedReturnPath.mockReturnValue("/dashboard");
		submit();
		await flush();
		expect(global.router.replaceCurrentPath).toHaveBeenCalledWith("/dashboard");
	});

	test("a normal login without an expiry does not rewrite the route", async () => {
		window.store.login.mockResolvedValue(true);
		submit();
		await flush();
		expect(global.router.validatedReturnPath).not.toHaveBeenCalled();
		expect(global.router.replaceCurrentPath).not.toHaveBeenCalled();
	});

	test("cancelling the dirty-unload confirmation keeps login usable", async () => {
		window.store.login.mockResolvedValue(true);
		window.store.get.mockImplementation((key) => key === "editorDirty");
		window.showConfirm.mockResolvedValue(false);
		submit();
		await flush();
		expect(window.showConfirm).toHaveBeenCalledWith(
			"confirm.discard_unsaved",
			"confirm.discard_title",
		);
		expect(document.querySelector('#login-form button[type="submit"]').disabled).toBe(false);
		expect(window.store.set).not.toHaveBeenCalledWith("editorDirty", false, {
			silent: true,
		});
		expect(global.router.replaceCurrentPath).not.toHaveBeenCalled();
	});

	test("confirming the dirty-unload allows one reload after restoring the route", async () => {
		window.store.login.mockResolvedValue(true);
		window.store.get.mockImplementation((key) => key === "editorDirty");
		window.showConfirm.mockResolvedValue(true);
		window.api.consumeSessionReturn.mockReturnValue("/pages/impressum");
		submit();
		await flush();
		expect(window.store.set).toHaveBeenCalledWith("editorDirty", false, {
			silent: true,
		});
		expect(global.router.replaceCurrentPath).toHaveBeenCalledWith("/pages/impressum");
	});
});

describe("the Logout button", () => {
	test("the click logs out", () => {
		document.getElementById("logout-btn").dispatchEvent(
			new MouseEvent("click", { bubbles: true, cancelable: true }),
		);
		expect(window.store.logout).toHaveBeenCalled();
	});
});

describe("the Navigation active-state toggle", () => {
	test("clicking a link moves the active class to it", () => {
		const links = document.querySelectorAll(".nav-link");
		links[1].dispatchEvent(new MouseEvent("click", { bubbles: true }));
		expect(links[1].classList.contains("active")).toBe(true);
		expect(links[0].classList.contains("active")).toBe(false);
	});

	test("clicking the active link keeps it active", () => {
		const links = document.querySelectorAll(".nav-link");
		links[0].dispatchEvent(new MouseEvent("click", { bubbles: true }));
		expect(links[0].classList.contains("active")).toBe(true);
		expect(links[1].classList.contains("active")).toBe(false);
	});
});

describe("showApp", () => {
	test("hides the login screen, shows the app", () => {
		const loginScreen = document.getElementById("login-screen");
		const app = document.getElementById("app");
		window.showApp("daniel");
		expect(loginScreen.classList.contains("active")).toBe(false);
		expect(loginScreen.classList.contains("is-hidden")).toBe(true);
		expect(app.classList.contains("active")).toBe(true);
		expect(app.classList.contains("is-hidden")).toBe(false);
	});

	test("writes the username into the slot", () => {
		window.showApp("daniel");
		expect(document.querySelector(".username").textContent).toBe("daniel");
	});

	test("an empty username writes nothing", () => {
		document.querySelector(".username").textContent = "old";
		window.showApp("");
		expect(document.querySelector(".username").textContent).toBe("old");
	});

	test("a missing username slot does not throw", () => {
		document.getElementById("app").innerHTML = "";
		expect(() => window.showApp("daniel")).not.toThrow();
	});
});

describe("showLogin", () => {
	test("hides the app, shows the login screen, hides the error", () => {
		const loginScreen = document.getElementById("login-screen");
		const app = document.getElementById("app");
		const error = document.getElementById("login-error");
		window.showLogin();
		expect(app.classList.contains("active")).toBe(false);
		expect(app.classList.contains("is-hidden")).toBe(true);
		expect(loginScreen.classList.contains("active")).toBe(true);
		expect(loginScreen.classList.contains("is-hidden")).toBe(false);
		expect(error.classList.contains("is-hidden")).toBe(true);
	});

	test("showLogin focuses the username field for keyboard recovery", () => {
		window.showLogin();
		expect(document.activeElement).toBe(document.getElementById("username"));
	});
});

describe("the guards — a missing element attaches nothing", () => {
	// The module resolves its references at load time; the guards are the
	// false branch of those reads. Each test removes the element, re-requires
	// the module in isolation (a fresh instance sees the absent element),
	// then restores the fixture for the tests that follow.
	test("a missing login form attaches no submit listener", () => {
		const form = document.getElementById("login-form");
		form.remove();
		expect(() => {
			jest.isolateModules(() => {
				require(path.join(PANEL_JS, "components", "authScreens.js"));
			});
		}).not.toThrow();
		// The isolated instance attached no listener to anything — the form
		// is back for the next tests, its own listeners intact (same node).
		document.getElementById("login-screen").prepend(form);
	});

	test("a missing logout button attaches nothing", () => {
		const btn = document.getElementById("logout-btn");
		btn.remove();
		expect(() => {
			jest.isolateModules(() => {
				require(path.join(PANEL_JS, "components", "authScreens.js"));
			});
		}).not.toThrow();
		document.body.appendChild(btn);
	});

	test("a missing login error does not throw from showLogin", () => {
		const error = document.getElementById("login-error");
		error.remove();
		// The guard's false branch needs the reference NULL at load time —
		// a detached node still has a classList. The isolated require
		// re-publishes window.showLogin from the instance that saw null.
		expect(() => {
			jest.isolateModules(() => {
				require(path.join(PANEL_JS, "components", "authScreens.js"));
				window.showLogin();
			});
		}).not.toThrow();
		document.getElementById("login-screen").appendChild(error);
	});
});