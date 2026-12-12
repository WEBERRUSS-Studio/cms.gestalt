/**
 * GODFILE-22 stage 1 — the Password Change module (issue #130).
 *
 * The region issue #111's remaining-mass map measured (80 lines, verdict
 * "trivial once setActiveNav seamed") moved verbatim out of app.js into
 * components/passwordChange.js: the change-password page and its submit
 * handler. Both were already window globals and move with the region; the
 * enablement seam (cut 9) supplies setActiveNav. This spec is the cut's
 * net: the seam pins and the behaviour evaluated for real.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "passwordChange.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");

// tests/setup.js mocks document.getElementById to null; the module resolves
// contentArea + pageTitle at load time and renders into them — the house
// restoration (the panelChrome spec carries the same shape).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);

document.body.innerHTML =
	'<div id="content-area"></div><h1 id="page-title"></h1><div id="breadcrumbs"></div>';

const setActiveNav = jest.fn();
const setBreadcrumbs = jest.fn();
const showToast = jest.fn();
const showLoading = jest.fn();
const hideLoading = jest.fn();
const store = { changePassword: jest.fn() };
const router = { navigate: jest.fn() };
const i18n = {
	t: (key, params) =>
		params ? `${key}${JSON.stringify(params)}` : `t:${key}`,
};

global.setActiveNav = setActiveNav;
global.window.setActiveNav = setActiveNav;
global.setBreadcrumbs = setBreadcrumbs;
global.window.setBreadcrumbs = setBreadcrumbs;
global.showToast = showToast;
global.window.showToast = showToast;
global.showLoading = showLoading;
global.window.showLoading = showLoading;
global.hideLoading = hideLoading;
global.window.hideLoading = hideLoading;
global.store = store;
global.window.store = store;
global.router = router;
global.window.router = router;
global.i18n = i18n;
global.window.i18n = i18n;

require("../panel/js/components/passwordChange.js");

const contentArea = document.getElementById("content-area");
const pageTitle = document.getElementById("page-title");

beforeEach(() => {
	setActiveNav.mockClear();
	setBreadcrumbs.mockClear();
	showToast.mockClear();
	showLoading.mockClear();
	hideLoading.mockClear();
	store.changePassword.mockReset();
	router.navigate.mockReset();
	contentArea.innerHTML = "";
	pageTitle.textContent = "";
});

describe("passwordChange.js — the module seams (GODFILE-22 stage 1)", () => {
	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("window.changePassword = async");
		expect(appSource).not.toContain("window.renderChangePasswordPage = async");
	});

	test("the two window globals the region owned move with it", () => {
		expect(moduleSource).toContain("window.changePassword = async");
		expect(moduleSource).toContain(
			"window.renderChangePasswordPage = async",
		);
		expect(typeof window.changePassword).toBe("function");
		expect(typeof window.renderChangePasswordPage).toBe("function");
		// The /change-password route maps the latter at registration time —
		// the mapping itself stays in routes/admin.js, untouched.
		const adminRoute = fs.readFileSync(
			path.join(PANEL_JS, "routes", "admin.js"),
			"utf8",
		);
		expect(adminRoute).toContain(
			'router.register("/change-password", window.renderChangePasswordPage)',
		);
	});

	test("the components glob wires it", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("renderChangePasswordPage — evaluated for real", () => {
	test("the chrome: active nav, page title, breadcrumb", async () => {
		await window.renderChangePasswordPage();
		expect(setActiveNav).toHaveBeenCalledWith("change-password");
		expect(pageTitle.textContent).toBe("t:page.change_password");
		expect(setBreadcrumbs).toHaveBeenCalledWith([
			{ label: "t:page.change_password" },
		]);
	});

	test("the form: three password fields with labels and the submit button", async () => {
		await window.renderChangePasswordPage();
		const form = document.getElementById("change-password-form");
		expect(form).not.toBeNull();
		for (const [id, labelKey] of [
			["current-password", "t:form.current_password"],
			["new-password", "t:form.new_password"],
			["confirm-password", "t:form.confirm_password"],
		]) {
			const input = document.getElementById(id);
			expect(input).not.toBeNull();
			expect(input.type).toBe("password");
			const label = form.querySelector(`label[for="${id}"]`);
			expect(label.textContent).toBe(labelKey);
		}
		expect(
			form.querySelector('button[type="submit"]').textContent,
		).toBe("t:form.change_password");
		// The new-password field carries the house minlength.
		expect(document.getElementById("new-password").getAttribute("minlength")).toBe(
			"8",
		);
	});

	test("the submit listener prevents the default and calls the handler", async () => {
		await window.renderChangePasswordPage();
		const form = document.getElementById("change-password-form");
		const spy = jest
			.spyOn(window, "changePassword")
			.mockResolvedValue(undefined);
		const event = new Event("submit", { cancelable: true });
		form.dispatchEvent(event);
		expect(event.defaultPrevented).toBe(true);
		expect(spy).toHaveBeenCalled();
		spy.mockRestore();
	});
});

describe("changePassword — evaluated for real", () => {
	const fill = (current, next, confirm) => {
		document.getElementById("current-password").value = current;
		document.getElementById("new-password").value = next;
		document.getElementById("confirm-password").value = confirm;
	};

	test("an empty field toasts and calls nothing", async () => {
		await window.renderChangePasswordPage();
		fill("", "E2e!Password1", "E2e!Password1");
		await window.changePassword();
		expect(showToast).toHaveBeenCalledWith(
			"t:toast.all_fields_required",
			"error",
		);
		expect(store.changePassword).not.toHaveBeenCalled();
	});

	test("a mismatch toasts and calls nothing", async () => {
		await window.renderChangePasswordPage();
		fill("E2e!Old1", "E2e!New1", "E2e!Typo1");
		await window.changePassword();
		expect(showToast).toHaveBeenCalledWith(
			"t:toast.passwords_do_not_match",
			"error",
		);
		expect(store.changePassword).not.toHaveBeenCalled();
	});

	test("success toasts and navigates to the dashboard", async () => {
		await window.renderChangePasswordPage();
		fill("E2e!Old1", "E2e!New1", "E2e!New1");
		store.changePassword.mockResolvedValue({ success: true });
		await window.changePassword();
		expect(store.changePassword).toHaveBeenCalledWith(
			"E2e!Old1",
			"E2e!New1",
			"E2e!New1",
		);
		expect(showToast).toHaveBeenCalledWith("t:toast.password_changed", "success");
		expect(router.navigate).toHaveBeenCalledWith("/dashboard");
		expect(showLoading).toHaveBeenCalled();
		expect(hideLoading).toHaveBeenCalled();
	});

	test("a refused response surfaces its message", async () => {
		await window.renderChangePasswordPage();
		fill("E2e!Old1", "12345678", "12345678");
		store.changePassword.mockResolvedValue({
			success: false,
			message: "Too weak.",
		});
		await window.changePassword();
		expect(showToast).toHaveBeenCalledWith("Too weak.", "error");
		expect(router.navigate).not.toHaveBeenCalled();
		expect(hideLoading).toHaveBeenCalled();
	});

	test("a refused response without a message falls back to the generic key", async () => {
		await window.renderChangePasswordPage();
		fill("E2e!Old1", "E2e!New1", "E2e!New1");
		store.changePassword.mockResolvedValue({ success: false });
		await window.changePassword();
		expect(showToast).toHaveBeenCalledWith(
			"t:error.failed_change_password",
			"error",
		);
	});
});