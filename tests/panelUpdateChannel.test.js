/**
 * The Updates page must show the truth about a release channel.
 *
 * Measured defect (panel/js/app.js, pre-existing before the channel work): the
 * `/api/update/*` endpoints answer the house envelope `{success, data, message}`,
 * and `api.request()` returns that body unchanged — but `checkForUpdates()` read
 * `data.update_available` **at the top level**. On every response of every
 * version that ever existed that is `undefined`, so the page rendered
 * "Up to date!" whatever the platform said, including when an update was offered
 * and when the platform had refused outright.
 *
 * These tests render the real function against stubbed transports and assert the
 * four states the admin can be in — update offered, nothing newer, channel
 * unreachable, and "this installation could not verify a package anyway" — stay
 * four different answers.
 */

const fs = require("fs");
const path = require("path");

const APP_JS = path.join(__dirname, "../panel/js/app.js");
// GODFILE-22 stage 1 (issue #130) moved the Update Action Functions to
// components/extensionUpdateActions.js; the extractor and the catalog scan
// below follow the code — the same widening mechanism as the route reads.
const COMPONENT_JS = path.join(
	__dirname,
	"../panel/js/components/extensionUpdateActions.js",
);
const EN = JSON.parse(
	fs.readFileSync(path.join(__dirname, "../panel/translations/en.json"), "utf8"),
);
const DE = JSON.parse(
	fs.readFileSync(path.join(__dirname, "../panel/translations/de.json"), "utf8"),
);

/** Extract a top-level `name(...) { ... }` or `name = (...) => { ... }` from app.js. */
function extract(source, needle) {
	const at = source.indexOf(needle);
	if (at < 0) throw new Error(`${needle} not found in app.js — the extractor is stale`);

	let depth = 0;
	let started = false;

	for (let i = at; i < source.length; i++) {
		const ch = source[i];
		if (ch === "{") {
			depth++;
			started = true;
		} else if (ch === "}") {
			depth--;
			if (started && depth === 0) return source.slice(at, i + 1);
		}
	}

	throw new Error(`unbalanced braces while extracting ${needle}`);
}

function escapeHtml(value) {
	return String(value)
		.replace(/&/g, "&amp;")
		.replace(/</g, "&lt;")
		.replace(/>/g, "&gt;")
		.replace(/"/g, "&quot;");
}

/**
 * Build the real checkForUpdates() with the helpers it calls, the real
 * translations, and a stubbed api. Returns { render, calls }.
 */
function buildChecker(body, channelInfo) {
	// The helpers and the checker ship in the component since GODFILE-22
	// stage 1 (issue #130) — the extraction track follows the code.
	const source = fs.readFileSync(COMPONENT_JS, "utf8");
	const helpers = [
		"function updatePayload(",
		"function updateInstallBlockNotice(",
		"function updateMetaLine(",
		"function updateNotesHtml(",
	].map((needle) => extract(source, needle));

	const checker = extract(source, "window.checkForUpdates = async (");
	const store = { can: () => true };
	const i18n = {
		t: (key, params = {}) =>
			Object.entries(params).reduce(
				(text, [name, value]) => text.replaceAll(`{${name}}`, String(value)),
				EN[key] ?? `!!missing:${key}!!`,
			),
	};
	const api = {
		path: (p) => p,
		post: jest.fn(async () => {
			if (body instanceof Error) throw body;
			return body;
		}),
		get: jest.fn(async () => ({ success: true, data: channelInfo })),
	};

	const factory = new Function(
		"api",
		"i18n",
		"store",
		"escapeHtml",
		"document",
		"window",
		`
		${helpers.join("\n\n")}
		${checker}
		return window.checkForUpdates;
		`,
	);

	const status = { innerHTML: "" };
	const document = { getElementById: (id) => (id === "update-status" ? status : null) };
	const localWindow = { updateChannelInfo: channelInfo === undefined ? null : channelInfo };

	const render = factory(api, i18n, store, escapeHtml, document, localWindow);

	return { render, status, api, localWindow };
}

const offered = {
	success: true,
	message: "Version 0.2.0 is available on the stable channel.",
	data: {
		current_version: "0.1.0",
		latest_version: "0.2.0",
		update_available: true,
		channel: "stable",
		release_id: "rel-0.2.0",
		filename: "gestalt-0.2.0.zip",
		signing_key_id: null,
		release_notes: ["Signed artifacts", "No more manifest"],
		published_at: "2026-11-20T10:00:00Z",
		stale: false,
	},
};

const trusted = { update_trusted_keys: ["ws-2026-01"], self_update_blocked: null };

describe("Updates page", () => {
	test("an offered update renders the version, the package and the download action", async () => {
		const { render, status } = buildChecker(offered, trusted);
		await render();

		expect(status.innerHTML).toContain("0.2.0");
		expect(status.innerHTML).toContain("gestalt-0.2.0.zip");
		expect(status.innerHTML).toContain("stable");
		expect(status.innerHTML).toContain("data-action=\"downloadUpdate\"");
		expect(status.innerHTML).not.toContain("Up to date");
	});

	test("the payload is read from the envelope's data, not from the body", async () => {
		// The defect: the same answer with update_available false must NOT render
		// an update, and a flat (unwrapped) body must not be mistaken for one.
		const none = { ...offered, message: "Nothing newer.", data: { ...offered.data, update_available: false } };
		const flat = { update_available: true, latest_version: "9.9.9" };

		const first = buildChecker(none, trusted);
		await first.render();
		expect(first.status.innerHTML).toContain("Up to date");
		expect(first.status.innerHTML).not.toContain("data-action=\"downloadUpdate\"");

		const second = buildChecker(flat, trusted);
		await second.render();
		expect(second.status.innerHTML).not.toContain("9.9.9");
	});

	test("a refused check is an error, never \"up to date\"", async () => {
		const refused = {
			success: false,
			message: "The update platform answered HTTP 404: The resource does not exist.",
			data: { update_available: false, channel: "stable", current_version: "0.1.0" },
		};
		const { render, status } = buildChecker(refused, trusted);
		await render();

		expect(status.innerHTML).toContain("alert-error");
		expect(status.innerHTML).toContain("HTTP 404");
		expect(status.innerHTML).not.toContain("Up to date");
	});

	test("a transport failure is an error too", async () => {
		const { render, status } = buildChecker(new Error("cURL error 7"), trusted);
		await render();

		expect(status.innerHTML).toContain("alert-error");
		expect(status.innerHTML).toContain("cURL error 7");
	});

	test("an answer kept from a previous check is marked stale", async () => {
		const stale = { ...offered, data: { ...offered.data, stale: true } };
		const { render, status } = buildChecker(stale, trusted);
		await render();

		expect(status.innerHTML).toContain("alert-warning");
		expect(status.innerHTML).toContain("last answer received");
	});

	test("without a pinned signing key the page says nothing can be installed", async () => {
		const noKeys = { update_trusted_keys: [], self_update_blocked: null };
		const { render, status } = buildChecker(offered, noKeys);
		await render();

		expect(status.innerHTML).toContain("alert-warning");
		expect(status.innerHTML).toContain("no update can be verified");

		// …and the same page stays quiet when a key is pinned.
		const withKey = buildChecker(offered, trusted);
		await withKey.render();
		expect(withKey.status.innerHTML).not.toContain("no update can be verified");
	});

	test("a git checkout names the reason instead of offering a download", async () => {
		const blocked = {
			update_trusted_keys: ["ws-2026-01"],
			self_update_blocked: "This installation is a git checkout.",
		};
		const { render, status } = buildChecker(offered, blocked);
		await render();

		expect(status.innerHTML).toContain("git checkout");
		expect(status.innerHTML).toContain("alert-warning");
	});

	test("release notes are listed, and markup in them never reaches the page", async () => {
		const withScript = {
			...offered,
			data: { ...offered.data, release_notes: ["<img src=x onerror=alert(1)>"] },
		};
		const { render, status } = buildChecker(withScript, trusted);
		await render();

		expect(status.innerHTML).toContain("update-notes");
		expect(status.innerHTML).toContain("&lt;img src=x onerror=alert(1)&gt;");
		expect(status.innerHTML).not.toContain("<img src=x");
	});

	test("the page loads the channel facts before it renders the card", () => {
		// the /updates route and its loadUpdateChannelInfo helper moved to
		// routes/updates.js (QUALITY-02 route wave); the ordering invariant is
		// pinned against the module now
		const source = fs.readFileSync(
			path.join(__dirname, "../panel/js/routes/updates.js"),
			"utf8",
		);

		// The card reads what may or may not be installed from info.php, and the
		// check runs after it — in the other order the warning is one refresh late.
		const at = source.indexOf('router.register("/updates"');
		expect(at).toBeGreaterThan(-1);
		const route = source.slice(at, source.indexOf("async function loadUpdateChannelInfo"));

		expect(route).toContain("window.updateChannelInfo = await loadUpdateChannelInfo()");
		expect(route.indexOf("loadUpdateChannelInfo()")).toBeLessThan(
			route.indexOf("await window.checkForUpdates()"),
		);
	});

	test("every update.* key the page uses exists in both catalogs", () => {
		// the update actions ship in the component since GODFILE-22 stage 1
		// (issue #130) — the scan covers both sources.
		const source =
			fs.readFileSync(APP_JS, "utf8") + "\n" + fs.readFileSync(COMPONENT_JS, "utf8");
		const used = new Set(
			[...source.matchAll(/i18n\.t\("(update\.[a-z_.]+)"/g)].map((m) => m[1]),
		);

		expect(used.size).toBeGreaterThan(8);

		const missing = [...used].filter(
			(key) => typeof EN[key] !== "string" || typeof DE[key] !== "string",
		);

		expect(missing).toEqual([]);
	});
});
