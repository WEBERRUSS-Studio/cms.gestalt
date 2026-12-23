/**
 * api.js — the wire contract (v1.2 TASK-07 coverage work).
 *
 * The original 31 tests pinned the base URL, the CSRF mechanics and five
 * sample wrappers; every one of the other sixty endpoint wrappers was
 * untested — a rename of an endpoint string or a lost `.php` suffix (the
 * deployment rule: no rewrites, every path maps to a real file) survived
 * until someone clicked that panel button. These pins sweep the whole
 * wrapper table against the fetch seam and pin the response policy of
 * request() itself: empty body, invalid JSON, 419 replay, 401 (including
 * the sessionEnding exception), the 403 force-password-change gate, and
 * the field-keyed failure shape callers read.
 */

const fs = require("fs");
const path = require("path");

const { ApiClient } = require("../panel/js/api.js");

// GODFILE-13: the wrapper table lives in the api/<domain>.js slices now — the
// façade keeps the transport core. The source scans below read the façade and
// every slice, so the pin follows the code (the rule does not move).
const API_JS = path.join(__dirname, "..", "panel", "js");
const SOURCE = [
	fs.readFileSync(path.join(API_JS, "api.js"), "utf8"),
	...fs
		.readdirSync(path.join(API_JS, "api"))
		.filter((f) => f.endsWith(".js"))
		.sort()
		.map((f) => fs.readFileSync(path.join(API_JS, "api", f), "utf8")),
].join("\n");

/** Fresh 200 answer per call; also re-issues the CSRF header (the C40 path). */
function okResponse() {
	return {
		status: 200,
		ok: true,
		headers: {
			get: (name) => (name === "X-CSRF-Token" ? "reissued-token" : null),
		},
		text: async () => JSON.stringify({ success: true }),
	};
}

function statusResponse(status, body) {
	return {
		status,
		ok: status >= 200 && status < 300,
		headers: { get: () => null },
		text: async () => JSON.stringify(body),
	};
}

describe("api wrapper table — the wire contract", () => {
	let api;

	beforeEach(() => {
		document.head.innerHTML = '<meta name="csrf-token" content="tok">';
		global.fetch.mockReset();
		global.fetch.mockImplementation(async () => okResponse());
		api = new ApiClient();
	});

	// [wrapper, arguments, endpoint it must hit, expected HTTP method]
	const WRAPPERS = [
		["login", ["u", "p"], "/api/login.php", "POST"],
		["logout", [], "/api/logout.php", "POST"],
		["changePassword", ["a", "b"], "/api/users/change-password.php", "POST"],
		["getPages", [], "/api/pages/index.php", "GET"],
		["getPage", ["01.home"], "/api/pages/show.php", "GET"],
		["createPage", [{ title: "x" }], "/api/pages/create.php", "POST"],
		["updatePage", ["01.home", {}], "/api/pages/update.php", "POST"],
		["deletePage", ["01.home"], "/api/pages/delete.php", "POST"],
		["getFiles", [], "/api/files/index.php", "GET"],
		["uploadFile", ["f", "/"], "/api/files/upload.php", "POST"],
		["deleteFile", ["a.png"], "/api/files/delete.php", "POST"],
		["renameFile", ["a.png", "b.png"], "/api/files/rename.php", "POST"],
		["createFolder", ["img"], "/api/files/folders.php", "POST"],
		["deleteFolder", ["img"], "/api/files/folder-delete.php", "POST"],
		["renameFolder", ["img", "pic"], "/api/files/folder-rename.php", "POST"],
		["getSiteConfig", [], "/api/site.php", "GET"],
		["getCollections", [], "/api/collections/index.php", "GET"],
		["getCollection", ["news"], "/api/collections/show.php", "GET"],
		["createCollection", [{}], "/api/collections/create.php", "POST"],
		["updateCollection", ["news", {}], "/api/collections/update.php", "POST"],
		["deleteCollection", ["news"], "/api/collections/delete.php", "POST"],
		["duplicateCollection", ["news"], "/api/collections/duplicate.php", "POST"],
		["getComponents", [], "/api/components/index.php", "GET"],
		["getEntries", ["news"], "/api/entries/index.php", "GET"],
		["getEntry", ["news", "e1"], "/api/entries/show.php", "GET"],
		["createEntry", ["news", {}], "/api/entries/create.php", "POST"],
		["updateEntry", ["news", "e1", {}], "/api/entries/update.php", "POST"],
		["deleteEntry", ["news", "e1"], "/api/entries/delete.php", "POST"],
		["createEntryTranslation", ["news", "e1", "de"], "/api/entries/translate.php", "POST"],
		["duplicateEntry", ["news", "e1", "copy"], "/api/entries/duplicate.php", "POST"],
		["getTrash", ["news"], "/api/trash/index.php", "GET"],
		["restoreTrash", ["news", "e1"], "/api/trash/restore.php", "POST"],
		["deleteTrash", ["news", "e1"], "/api/trash/delete.php", "POST"],
		["emptyTrash", ["news"], "/api/trash/index.php", "POST"],
		["getRevisions", ["news", "e1"], "/api/revisions/index.php", "GET"],
		["getRevisionsWithType", ["entry"], "/api/revisions/index.php", "GET"],
		["getPageRevisions", ["01.home"], "/api/revisions/index.php", "GET"],
		["getRevision", ["r1"], "/api/revisions/show.php", "GET"],
		["restoreRevision", ["news", "e1", "r1"], "/api/revisions/restore.php", "POST"],
		["restorePageRevision", ["01.home", "r1"], "/api/revisions/restore.php", "POST"],
		["getActivityLog", [], "/api/activity/index.php", "GET"],
		["getUsers", [], "/api/users/index.php", "GET"],
		["createUser", [{}], "/api/users/create.php", "POST"],
		["updateUser", ["u", {}], "/api/users/update.php", "POST"],
		["deleteUser", ["u"], "/api/users/delete.php", "POST"],
		["getCurrentUser", [], "/api/users/me.php", "GET"],
		["search", ["q"], "/api/search.php", "GET"],
		["getApiTokens", [], "/api/tokens/index.php", "GET"],
		["getMcpActivity", [{ actor: "anna", tool: "entry" }], "/extensions/mcp/panel-audit.php", "GET"],
		["createApiToken", [{}], "/api/tokens/create.php", "POST"],
		["rotateApiToken", ["t1"], "/api/tokens/rotate.php", "POST"],
		["revokeApiToken", ["t1"], "/api/tokens/revoke.php", "POST"],
		["getBlueprints", [], "/api/blueprints/index.php", "GET"],
		["getBlueprint", ["news"], "/api/blueprints/show.php", "GET"],
		["updateBlueprint", ["news", {}], "/api/blueprints/update.php", "POST"],
		["getPageBlueprint", ["01.home"], "/api/pages/blueprint.php", "GET"],
		["updatePageBlueprint", ["01.home", {}], "/api/pages/blueprint.php", "POST"],
		["updateSiteConfig", [{}], "/api/site.php", "POST"],
		["getLocales", [], "/api/locales/index.php", "GET"],
		["getUITranslations", ["de"], "/api/locales/ui.php", "GET"],
		["getTranslationDiff", ["entry", "e1", "de"], "/api/locales/diff.php", "GET"],
		["getTranslationStatus", [], "/api/locales/translations.php", "GET"],
		["getTranslationOverview", ["entry", "news"], "/api/locales/translations.php", "GET"],
		["getCollectionCoverage", [], "/api/locales/translations.php", "GET"],
		["translateEntry", ["news", "e1", "de"], "/api/entries/translate.php", "POST"],
		["translatePage", ["01.home", "de"], "/api/pages/translate.php", "POST"],
		["setLocale", ["de"], "/api/locales/index.php", "POST"],
		["updateLocaleConfig", [{ locales: [], default_locale: "en", fallback_locale: "en" }], "/api/locales/index.php", "POST"],
		["bulkCreateTranslations", [[], "de"], "/api/entries/bulk-translate.php", "POST"],
		["bulkCreatePageTranslations", [[], "de"], "/api/pages/bulk-translate.php", "POST"],
	];

	test.each(WRAPPERS)(
		"%s() posts to %s with %s",
		async (method, args, endpoint, httpMethod) => {
			await api[method](...args);

			expect(global.fetch).toHaveBeenCalledTimes(1);
			const [url, options] = global.fetch.mock.calls[0];
			expect(url).toContain(endpoint);
			expect(options.method).toBe(httpMethod);
			expect(options.credentials).toBe("include");
		},
	);

	test("the trash delete wire carries the underscore params the endpoint reads (QUALITY-106)", async () => {
		await api.deleteTrash("news", "e1");

		const [url, options] = global.fetch.mock.calls[0];
		expect(url).toContain("/api/trash/delete.php");
		// delete() prefixes every key with "_" — the endpoint's _collection /
		// _slug fallbacks are the other half of this seam. The pin names the
		// params, not just method/path: a wrapper that drops the prefix reddens
		// here, an endpoint that drops a fallback reddens in the trash e2e.
		expect(options.body.get("_collection")).toBe("news");
		expect(options.body.get("_slug")).toBe("e1");
	});

	test("every request carries the XHR marker; mutations carry the CSRF token", async () => {
		await api.getPages();
		await api.createPage({ title: "x" });

		const [getUrl, getOptions] = global.fetch.mock.calls[0];
		expect(getUrl).toContain("/api/pages/index.php");
		expect(getOptions.headers["X-Requested-With"]).toBe("XMLHttpRequest");
		expect(getOptions.headers["X-CSRF-Token"]).toBeUndefined();

		const [, postOptions] = global.fetch.mock.calls[1];
		expect(typeof postOptions.headers["X-CSRF-Token"]).toBe("string");
	});

	test("C40: a re-issued token lands in the meta tag, the panel's single token store", async () => {
		await api.createPage({ title: "x" });

		expect(api.getCsrfToken()).toBe("reissued-token");
	});

	test("no wrapper may drop the .php suffix — every URL maps to a real file", () => {
		const endpoints = [...SOURCE.matchAll(/path\("([^"]+)"/g)].map((m) => m[1]);
		// Non-vacuity: the scan must actually see the wrapper table.
		expect(endpoints.length).toBeGreaterThanOrEqual(60);
		for (const endpoint of endpoints) {
			expect(endpoint).toMatch(/\.php$/);
		}
	});
});

describe("api request() response policy", () => {
	let api;

	beforeEach(() => {
		document.head.innerHTML = '<meta name="csrf-token" content="tok">';
		global.fetch.mockReset();
		global.router = { navigate: jest.fn() };
		window.showLogin = jest.fn();
		window.sessionStorage.clear();
		api = new ApiClient();
		window.api = api;
	});

	test("an empty body (backend crash) throws a named error, not a parse error", async () => {
		global.fetch.mockImplementation(async () => ({
			status: 500,
			ok: false,
			headers: { get: () => null },
			text: async () => "",
		}));

		await expect(api.getPages()).rejects.toThrow(/empty response/i);
	});

	test("a non-JSON body names the HTTP status in the error", async () => {
		global.fetch.mockImplementation(async () => ({
			status: 502,
			ok: false,
			headers: { get: () => null },
			text: async () => "<html>gateway</html>",
		}));

		await expect(api.getPages()).rejects.toThrow(/invalid JSON.*502/);
	});

	test("a 419 replays once and adopts the token the answer handed back", async () => {
		let first = true;
		global.fetch.mockImplementation(async () => {
			if (first) {
				first = false;
				return {
					status: 419,
					ok: false,
					headers: { get: () => "fresh-token" },
					text: async () => JSON.stringify({ success: false, message: "expired" }),
				};
			}
			return okResponse();
		});

		const res = await api.createPage({ title: "x" });

		expect(res.success).toBe(true);
		expect(global.fetch).toHaveBeenCalledTimes(2);
		expect(global.fetch.mock.calls[1][1].headers["X-CSRF-Token"]).toBe("fresh-token");
	});

	test("a 401 on a normal request shows the login instead of a content route", async () => {
		window.location.hash = "#/entries/news";
		global.fetch.mockImplementation(async () =>
			statusResponse(401, { success: false, message: "Authentication required." }),
		);

		await expect(api.getPages()).rejects.toThrow(/Unauthorized/);
		expect(window.showLogin).toHaveBeenCalled();
		expect(global.router.navigate).not.toHaveBeenCalled();
		expect(api.sessionExpired).toBe(true);
	});

	test("the 401 envelope's optional redirect member does not move the panel's own door (API-04)", async () => {
		// The auth gate's 401 now answers the one error envelope with its
		// named optional member (errors + redirect). The panel's door works
		// against the shape and keeps its behaviour: the return URL the panel
		// carries is richer than the gate's bare panel pointer, and the
		// decision names the behaviour as unchanged — the shape is.
		window.location.hash = "#/entries/news";
		global.fetch.mockImplementation(async () =>
			statusResponse(401, {
				success: false,
				message: "Authentication required.",
				errors: [],
				redirect: "https://cms.example.org/panel/",
			}),
		);

		await expect(api.getPages()).rejects.toThrow(/Unauthorized/);
		expect(window.showLogin).toHaveBeenCalled();
		expect(global.router.navigate).not.toHaveBeenCalled();
	});

	test("the panel's own logout expects its 401: no redirect, the JSON is the answer (QUALITY-23)", async () => {
		global.fetch.mockImplementation(async () =>
			statusResponse(401, { success: false, message: "Authentication required." }),
		);

		api.beginSessionEnd();
		const res = await api.getPages();

		expect(res.success).toBe(false);
		expect(global.router.navigate).not.toHaveBeenCalled();
	});

	test("a 403 force_password_change routes to the change screen, not a toast", async () => {
		global.__mockLocation.hash = "#/dashboard";
		global.fetch.mockImplementation(async () =>
			statusResponse(403, { success: false, code: "force_password_change", message: "Change it." }),
		);

		await expect(api.updateSiteConfig({})).rejects.toThrow(/Change it/);
		expect(global.router.navigate).toHaveBeenCalledWith("/change-password");
	});

	test("a validation failure keeps the field-keyed maps on the error (E34)", async () => {
		global.fetch.mockImplementation(async () =>
			statusResponse(422, {
				success: false,
				message: "Validation failed",
				errors: { title: "required" },
				fieldErrors: { title: { required: true } },
			}),
		);

		await expect(api.createPage({})).rejects.toMatchObject({
			status: 422,
			errors: { title: "required" },
			fieldErrors: { title: { required: true } },
		});
	});
});
