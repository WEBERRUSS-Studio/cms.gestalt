/**
 * EDT-01 (Decision 0074) — the edit presence module.
 *
 * The promise under test is the client half of the decision: an editor
 * that opens claims (once), a heartbeat keeps the claim and repaints the
 * banner from the same answer, the banner shows the OTHER users only,
 * takeover is one explicit click that lands as `action: takeover`, and
 * navigation away releases. A failed claim round trip is invisible —
 * presence never errors an editor.
 */

const path = require("path");

// tests/setup.js mocks document.getElementById to null; the banner lives in
// a real DOM (the panelChrome spec's house restoration).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);

document.body.innerHTML = '<div id="content-area"></div>';

global.i18n = {
	t: (key, params = {}) =>
		`t:${key}` + (Object.keys(params).length ? `:${JSON.stringify(params)}` : ""),
};
global.escapeHtml = (s) => String(s ?? "");

const post = jest.fn();
global.api = {
	path: (p) => p,
	post,
	getCsrfToken: () => "tok",
};

const presence = require(path.join(
	__dirname,
	"..",
	"panel",
	"js",
	"components",
	"editPresence.js",
));

function claimAnswer(self, others) {
	return {
		success: true,
		self,
		ttl: 90,
		claims: [
			{ user: self, since: 1_700_000_000, seen: 1_700_000_010 },
			...others.map((user) => ({ user, since: 1_700_000_000, seen: 1_700_000_005 })),
		],
	};
}

beforeEach(() => {
	post.mockReset();
});

afterEach(async () => {
	// The module's own leave path, awaited: a pending release from test N
	// must not race into test N+1's fresh mock (measured: the nav spec saw
	// zero calls because the previous test's release landed after the
	// clear).
	presence.stop(false);
	await new Promise((resolve) => setTimeout(resolve, 0));
	document.body.innerHTML = '<div id="content-area"></div>';
});

test("opening the entry editor claims it through the entry door", async () => {
	post.mockResolvedValue(claimAnswer("me", []));
	await presence.open("entry", "story", { collection: "news" }, "#/collections/news/entries/story");

	expect(post).toHaveBeenCalledTimes(1);
	const [endpoint, body] = post.mock.calls[0];
	expect(endpoint).toBe("/api/entries/claim.php");
	expect(body).toMatchObject({ collection: "news", entryId: "story", action: "claim" });
	expect(document.getElementById("presence-banner")).toBeNull();
});

test("the banner names the other editors and never myself", async () => {
	post.mockResolvedValue(claimAnswer("me", ["redakteur"]));
	await presence.open("page", "about", {}, "#/pages/about");

	const banner = document.getElementById("presence-banner");
	expect(banner).not.toBeNull();
	expect(banner.textContent).toContain("redakteur");
	// PANELUI-16: the viewer is never in the list — a leaked self would
	// render as "me (since …)" in the users value.
	expect(banner.textContent).not.toContain("me (");
});

test("the banner times each name with its own since (PANELUI-16)", async () => {
	// Two others with different since values: the old behaviour timed
	// others[0] for the whole list — the second name carried no time claim
	// of its own. Each name now rides its own since.
	const answer = claimAnswer("me", ["alice", "bob"]);
	answer.claims[2].since = 1_700_000_600;
	post.mockResolvedValue(answer);
	await presence.open("page", "about", {}, "#/pages/about");

	const banner = document.getElementById("presence-banner");
	const aliceTime = new Date(1_700_000_000 * 1000).toLocaleTimeString();
	const bobTime = new Date(1_700_000_600 * 1000).toLocaleTimeString();
	const text = banner.textContent;
	// Both times appear, each attached to its own name (order pins the
	// association — a single-time banner reddens on the second assertion).
	expect(text).toContain(aliceTime);
	expect(text).toContain(bobTime);
	expect(text.indexOf("alice")).toBeLessThan(text.indexOf(aliceTime));
	expect(text.indexOf(aliceTime)).toBeLessThan(text.indexOf("bob"));
	expect(text.indexOf("bob")).toBeLessThan(text.indexOf(bobTime));
});

test("takeover is one click landing as an explicit takeover", async () => {
	post.mockResolvedValue(claimAnswer("me", ["redakteur"]));
	await presence.open("page", "about", {}, "#/pages/about");

	post.mockResolvedValue(claimAnswer("me", []));
	const button = document.querySelector("#presence-banner button");
	expect(button).not.toBeNull();
	button.click();
	await new Promise((resolve) => setTimeout(resolve, 0));

	expect(post).toHaveBeenCalledWith("/api/pages/claim.php", expect.objectContaining({ action: "takeover" }));
	expect(document.getElementById("presence-banner")).toBeNull(); // the fresh list came back empty
});

test("a route away from the claim releases it", async () => {
	post.mockResolvedValue(claimAnswer("me", []));
	await presence.open("entry", "story", { collection: "news" }, "#/collections/news/entries/story");
	post.mockClear();

	// The handler, not the event: jsdom queues real hashchange deliveries
	// on its own schedule (measured). The event-to-handler wiring — the
	// line in the module — is pinned by the E2E spec's real navigation.
	presence.handleHashChange("#/dashboard");
	await new Promise((resolve) => setTimeout(resolve, 0));

	expect(post).toHaveBeenCalledWith("/api/entries/claim.php", expect.objectContaining({ action: "release" }));
});

test("the locale refresh that re-renders the same route keeps the claim", async () => {
	post.mockResolvedValue(claimAnswer("me", []));
	await presence.open("entry", "story", { collection: "news" }, "#/collections/news/entries/story");
	post.mockClear();

	presence.handleHashChange("#/collections/news/entries/story");

	expect(post).not.toHaveBeenCalled();
});

test("a failing claim round trip is silent and leaves no banner", async () => {
	post.mockRejectedValue(new Error("network"));
	await presence.open("entry", "story", { collection: "news" }, "#/collections/news/entries/story");

	expect(document.getElementById("presence-banner")).toBeNull();
});

test("opening a second editor releases the first", async () => {
	post.mockResolvedValue(claimAnswer("me", []));
	await presence.open("entry", "one", { collection: "news" }, "#/collections/news/entries/one");
	await presence.open("entry", "two", { collection: "news" }, "#/collections/news/entries/two");

	expect(post).toHaveBeenCalledWith("/api/entries/claim.php", expect.objectContaining({ entryId: "one", action: "release" }));
	expect(post).toHaveBeenCalledWith("/api/entries/claim.php", expect.objectContaining({ entryId: "two", action: "claim" }));
});
