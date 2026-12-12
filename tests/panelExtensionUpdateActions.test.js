/**
 * GODFILE-22 stage 1 — the Extension + Update Action Functions module
 * (issue #130).
 *
 * The two adjacent trailing action clusters of issue #111's remaining-mass
 * map moved verbatim out of app.js into components/extensionUpdateActions.js.
 * The 5 actions reach the module through the registry (captured at require
 * time); the two window globals the regions already owned
 * (handleExtensionUpload, checkForUpdates) move with them. The regions carry
 * no closure reference (measured) — this spec is the cut's net: the seam pins
 * and the behaviour evaluated for real, with the window deps mocked in the
 * shape the module resolves them.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "extensionUpdateActions.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");

// tests/setup.js mocks document.getElementById to null; the update chain
// renders into #update-status — the house restoration (the panelChrome spec
// carries the same shape).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);

document.body.innerHTML = '<div id="update-status"></div>';

const registered = new Map();
global.registerAction = (name, handler) => registered.set(name, handler);
global.window.registerAction = global.registerAction;

const i18n = {
	t: (key, params) => (params ? `${key}${JSON.stringify(params)}` : `t:${key}`),
};
const api = {
	path: (p) => p,
	post: jest.fn(),
	postJson: jest.fn(),
	request: jest.fn(),
};
const router = { navigate: jest.fn() };
const showToast = jest.fn();
const showConfirm = jest.fn();
const showLoading = jest.fn();
const hideLoading = jest.fn();

global.i18n = i18n;
global.api = api;
global.router = router;
global.showToast = showToast;
global.showConfirm = showConfirm;
global.showLoading = showLoading;
global.hideLoading = hideLoading;
global.escapeHtml = (s) => String(s ?? "");
// The channel info routes/updates.js assigns at route run — the module
// reads window.updateChannelInfo at call time.
global.window.updateChannelInfo = { update_trusted_keys: ["pinned"] };

require("../panel/js/components/extensionUpdateActions.js");

const statusEl = () => document.getElementById("update-status");

beforeEach(() => {
	api.post.mockReset();
	api.postJson.mockReset();
	api.request.mockReset();
	router.navigate.mockReset();
	showToast.mockReset();
	showConfirm.mockReset();
	showLoading.mockReset();
	hideLoading.mockReset();
	statusEl().innerHTML = "";
	global.window.updateChannelInfo = { update_trusted_keys: ["pinned"] };
});

const act = (name, ...args) => registered.get(name)(...args);

describe("extensionUpdateActions.js — the module seams (GODFILE-22 stage 1)", () => {
	test("the clusters left app.js without a trace", () => {
		expect(appSource).not.toContain("const activateExtension");
		expect(appSource).not.toContain("window.handleExtensionUpload =");
		expect(appSource).not.toContain("window.checkForUpdates =");
		expect(appSource).not.toContain("function updatePayload");
		expect(appSource).not.toContain("const applyUpdate");
	});

	test("the 5 actions register through the registry", () => {
		for (const name of [
			"activateExtension",
			"deactivateExtension",
			"deleteExtension",
			"downloadUpdate",
			"applyUpdate",
		]) {
			expect(typeof registered.get(name)).toBe("function");
		}
	});

	test("the two window globals the regions owned move with them", () => {
		expect(typeof window.handleExtensionUpload).toBe("function");
		expect(typeof window.checkForUpdates).toBe("function");
		expect(moduleSource).toContain("window.handleExtensionUpload = async");
		expect(moduleSource).toContain("window.checkForUpdates = async");
	});

	test("the components glob wires it", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("Extension Action Functions — evaluated for real", () => {
	test("activateExtension: the success chain toasts and navigates", async () => {
		api.post.mockResolvedValue({ success: true });
		await act("activateExtension", "img-alt");
		expect(api.post).toHaveBeenCalledWith("/api/extensions/activate.php", {
			slug: "img-alt",
		});
		expect(showToast).toHaveBeenCalledWith(
			'extension.activated{"slug":"img-alt"}',
			"success",
		);
		expect(router.navigate).toHaveBeenCalledWith("#/extensions");
		expect(showLoading).toHaveBeenCalled();
		expect(hideLoading).toHaveBeenCalled();
	});

	test("activateExtension: a thrown error surfaces its message", async () => {
		api.post.mockRejectedValue(new Error("not writable"));
		await act("activateExtension", "img-alt");
		expect(showToast).toHaveBeenCalledWith("not writable", "error");
		expect(router.navigate).not.toHaveBeenCalled();
		expect(hideLoading).toHaveBeenCalled();
	});

	test("deactivateExtension: the success chain", async () => {
		api.post.mockResolvedValue({ success: true });
		await act("deactivateExtension", "img-alt");
		expect(api.post).toHaveBeenCalledWith("/api/extensions/deactivate.php", {
			slug: "img-alt",
		});
		expect(showToast).toHaveBeenCalledWith(
			'extension.deactivated{"slug":"img-alt"}',
			"success",
		);
	});

	test("deleteExtension: the confirm gate holds the api", async () => {
		showConfirm.mockResolvedValue(false);
		await act("deleteExtension", "img-alt", "img-alt");
		expect(showConfirm).toHaveBeenCalledWith(
			'extension.delete_confirm{"name":"img-alt"}',
		);
		expect(api.post).not.toHaveBeenCalled();

		showConfirm.mockResolvedValue(true);
		api.post.mockResolvedValue({ success: true });
		await act("deleteExtension", "img-alt", "img-alt");
		expect(api.post).toHaveBeenCalledWith("/api/extensions/delete.php", {
			slug: "img-alt",
		});
		expect(router.navigate).toHaveBeenCalledWith("#/extensions");
	});

	test("handleExtensionUpload: no file, or a refused confirm, uploads nothing", async () => {
		await window.handleExtensionUpload({ target: { files: [] } });
		expect(showConfirm).not.toHaveBeenCalled();
		expect(api.request).not.toHaveBeenCalled();

		showConfirm.mockResolvedValue(false);
		const file = new File(["zip"], "ext.zip", { type: "application/zip" });
		await window.handleExtensionUpload({ target: { files: [file] } });
		expect(api.request).not.toHaveBeenCalled();
	});

	test("handleExtensionUpload: success installs and re-runs the route", async () => {
		showConfirm.mockResolvedValue(true);
		api.request.mockResolvedValue({ success: true });
		const file = new File(["zip"], "ext.zip", { type: "application/zip" });
		await window.handleExtensionUpload({ target: { files: [file] } });
		expect(api.request).toHaveBeenCalledWith("/api/extensions/upload.php", {
			method: "POST",
			body: expect.any(FormData),
		});
		expect(showToast).toHaveBeenCalledWith(
			"t:extension.uploaded_installed",
			"success",
		);
		expect(router.navigate).toHaveBeenCalledWith("#/extensions");
		expect(hideLoading).toHaveBeenCalled();
	});

	test("handleExtensionUpload: a refused or thrown upload surfaces the error", async () => {
		showConfirm.mockResolvedValue(true);
		api.request.mockResolvedValue({ success: false, message: "Bad ZIP." });
		let file = new File(["zip"], "ext.zip");
		await window.handleExtensionUpload({ target: { files: [file] } });
		expect(showToast).toHaveBeenCalledWith("Bad ZIP.", "error");

		api.request.mockRejectedValue(new Error("timeout"));
		file = new File(["zip"], "ext.zip");
		await window.handleExtensionUpload({ target: { files: [file] } });
		expect(showToast).toHaveBeenCalledWith(
			'error.occurred_detail{"error":"timeout"}',
			"error",
		);
	});
});

describe("Update Action Functions — evaluated for real", () => {
	test("checkForUpdates: a missing status element returns early", async () => {
		const el = statusEl();
		el.remove();
		await expect(window.checkForUpdates()).resolves.toBeUndefined();
		expect(api.post).not.toHaveBeenCalled();
		// The fixture survives for the tests after this one.
		document.body.appendChild(el);
	});

	test("checkForUpdates: the checking alert comes first", async () => {
		api.post.mockResolvedValue({ success: true, data: { update_available: false } });
		const promise = window.checkForUpdates();
		expect(statusEl().innerHTML).toContain("update.checking");
		await promise;
	});

	test("checkForUpdates: an unreachable platform renders the error", async () => {
		api.post.mockRejectedValue(new Error("offline"));
		await window.checkForUpdates();
		expect(statusEl().innerHTML).toContain(
			'error.failed_check_updates{"error":"offline"}',
		);
	});

	test("checkForUpdates: a refused envelope renders its message", async () => {
		api.post.mockResolvedValue({ success: false, message: "Channel locked." });
		await window.checkForUpdates();
		expect(statusEl().innerHTML).toContain("Channel locked.");
	});

	test("checkForUpdates: nothing newer renders up-to-date with the meta line", async () => {
		api.post.mockResolvedValue({
			success: true,
			data: {
				update_available: false,
				message: "All good.",
				channel: "stable",
				latest_version: "0.1.0",
			},
		});
		await window.checkForUpdates();
		const html = statusEl().innerHTML;
		expect(html).toContain("update.uptodate_title");
		expect(html).toContain("All good.");
		expect(html).toContain("stable");
		expect(html).toContain("v0.1.0");
	});

	test("checkForUpdates: an offered update carries the download action + notes", async () => {
		api.post.mockResolvedValue({
			success: true,
			message: "New release.",
			data: {
				update_available: true,
				latest_version: "0.2.0",
				current_version: "0.1.0",
				release_notes: ["Line one", "Line two"],
			},
		});
		await window.checkForUpdates();
		const html = statusEl().innerHTML;
		expect(html).toContain("update.available_title");
		expect(html).toContain("Line one");
		expect(html).toContain("Line two");
		// The button's data-params survive the parser round trip (read through
		// the DOM — the serialization escapes the attribute quotes).
		const btn = statusEl().querySelector('[data-action="downloadUpdate"]');
		expect(btn).not.toBeNull();
		expect(btn.dataset.params).toBe('{"raw":"0.2.0"}');
	});

	test("checkForUpdates: the stale notice and the block reasons ride along", async () => {
		global.window.updateChannelInfo = {
			update_trusted_keys: [],
			self_update_blocked: "git checkout",
		};
		api.post.mockResolvedValue({
			success: true,
			data: { update_available: true, latest_version: "0.2.0", stale: true },
		});
		await window.checkForUpdates();
		const html = statusEl().innerHTML;
		expect(html).toContain("update.stale");
		expect(html).toContain("update.no_trusted_keys");
		expect(html).toContain("git checkout");
	});

	test("downloadUpdate: success arms the apply action; a failure renders the error", async () => {
		api.postJson.mockResolvedValue({ success: true });
		await act("downloadUpdate", "0.2.0");
		expect(api.postJson).toHaveBeenCalledWith("/api/update/download.php", {
			version: "0.2.0",
		});
		const btn = statusEl().querySelector('[data-action="applyUpdate"]');
		expect(btn).not.toBeNull();
		expect(btn.dataset.params).toBe('{"raw":"0.2.0"}');

		api.postJson.mockResolvedValue({ success: false, message: "No key." });
		await act("downloadUpdate", "0.2.0");
		expect(statusEl().innerHTML).toContain(
			'error.failed_download_update{"error":"No key."}',
		);
	});

	test("applyUpdate: the confirm gate holds the api", async () => {
		showConfirm.mockResolvedValue(false);
		await act("applyUpdate", "0.2.0");
		expect(showConfirm).toHaveBeenCalledWith(
			"Apply update v0.2.0? A backup will be created automatically.",
		);
		expect(api.postJson).not.toHaveBeenCalled();
	});

	test("applyUpdate: success renders the applied notice with the migration outcome", async () => {
		showConfirm.mockResolvedValue(true);
		// The endpoint's body: success + migrations at the top level
		// (update-applier.php:378 — jsonApiResponse($result) ships the whole).
		api.postJson.mockResolvedValue({
			success: true,
			migrations: { applied: ["0001", "0002"] },
		});
		await act("applyUpdate", "0.2.0");
		const html = statusEl().innerHTML;
		expect(html).toContain("Update applied successfully!");
		expect(html).toContain("Migrations applied: 0001, 0002");
		expect(html).toContain('data-action="manual:navigateTo"');
	});

	test("applyUpdate: a failed migration must not read as all good", async () => {
		showConfirm.mockResolvedValue(true);
		api.postJson.mockResolvedValue({
			success: true,
			migrations: { success: false, failed: "0003 blew up" },
		});
		await act("applyUpdate", "0.2.0");
		const html = statusEl().innerHTML;
		expect(html).toContain("a migration failed");
		expect(html).toContain("0003 blew up");
	});

	test("applyUpdate: a thrown error renders the failure alert", async () => {
		showConfirm.mockResolvedValue(true);
		api.postJson.mockRejectedValue(new Error("backup failed"));
		await act("applyUpdate", "0.2.0");
		expect(statusEl().innerHTML).toContain(
			'error.failed_apply_update{"error":"backup failed"}',
		);
	});
});