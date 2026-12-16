/**
 * Edit presence (EDT-01, Decision 0074) — the claim banner.
 *
 * Advisory presence: an open editor claims its document, heartbeats while
 * it is open, and releases on navigation or tab close. A claim answers one
 * question — who else is in here — and never touches a save: the 0063
 * merge and the conflict dialog stay exactly as they are. The heartbeat
 * response carries the claim list, so banner and heartbeat share one round
 * trip; a stopped heartbeat dies at the server-side TTL (three missed
 * beats), which is why NO client-side timer here tries to mirror expiry.
 *
 * Free variables, all window globals resolved at call time: api, i18n,
 * escapeHtml. The editors call open() when they render (entry route,
 * page editor); everything else — heartbeat, leave, tab close — is this
 * module's own lifecycle.
 */
(() => {
	// Decision 0074 § 2: the cadence is 30 s; the TTL stays server-side.
	const HEARTBEAT_MS = 30_000;

	// {type, id, params, route, timer} — one claim per tab, the editor it
	// is open in. Null means "no editor of ours is open".
	let claim = null;

	function endpointFor(type) {
		return type === "entry" ? "/api/entries/claim.php" : "/api/pages/claim.php";
	}

	function targetFields(c) {
		return c.type === "entry"
			? { collection: c.params.collection, entryId: c.id }
			: { slug: c.id };
	}

	// Advisory presence: a claim round trip that fails is a banner that
	// does not show, never an editor error and never a toast.
	async function postAction(c, action) {
		if (!c) {
			return null;
		}
		try {
			return await api.post(api.path(endpointFor(c.type)), { ...targetFields(c), action });
		} catch {
			return null;
		}
	}

	function bannerLine(others) {
		// PANELUI-16 (issue #518): the time claim matches the name list —
		// each name carries its own since (the decision on the row: time per
		// name). The old shape timed others[0] for the whole list.
		const names = others
			.map((c) => {
				const since = new Date((c.since || 0) * 1000).toLocaleTimeString();
				return `${c.user} (${i18n.t("presence.since", { time: since })})`;
			})
			.join(", ");
		return i18n.t("presence.being_edited", { users: names });
	}

	function takeoverButton() {
		const take = document.createElement("button");
		take.type = "button";
		take.className = "btn btn-sm btn-outline";
		take.textContent = i18n.t("presence.takeover");
		take.addEventListener("click", () => {
			void takeover();
		});
		return take;
	}

	function renderBanner(data) {
		const host = document.getElementById("content-area");
		if (!host) {
			return;
		}
		const existing = document.getElementById("presence-banner");
		const others = ((data && data.claims) || []).filter((c) => c.user !== data.self);

		if (others.length === 0) {
			existing?.remove();
			return;
		}

		const box = existing || document.createElement("div");
		box.id = "presence-banner";
		box.className = "presence-banner";
		box.setAttribute("role", "status");

		const text = document.createElement("span");
		text.textContent = bannerLine(others);

		box.replaceChildren(text, takeoverButton());
		if (!existing) {
			host.insertBefore(box, host.firstChild);
		}
	}

	async function takeover() {
		if (!claim) {
			return;
		}
		// 0074 § 4: the break is explicit and server-logged; the list comes
		// back in the same answer, so the banner updates with no second trip.
		renderBanner(await postAction(claim, "takeover"));
	}

	function stopTimer() {
		if (claim?.timer) {
			clearInterval(claim.timer);
			claim.timer = null;
		}
	}

	function stop(release = true) {
		if (!claim) {
			return;
		}
		const c = claim;
		claim = null;
		stopTimer();
		document.getElementById("presence-banner")?.remove();
		if (release) {
			void postAction(c, "release");
		}
	}

	/**
	 * Claim the document the editor has just rendered and keep the claim
	 * alive. route is the hash the editor lives on; a hashchange away
	 * from it is the leave signal.
	 */
	async function open(type, id, params = {}, route = "") {
		if (claim) {
			stop(true);
		}
		claim = { type, id, params, route, timer: null };
		const data = await postAction(claim, "claim");
		if (claim === undefined || claim === null || claim.id !== id) {
			return; // a fast navigation already replaced us
		}
		renderBanner(data);
		claim.timer = setInterval(async () => {
			const fresh = await postAction(claim, "claim");
			if (claim) {
				renderBanner(fresh);
			}
		}, HEARTBEAT_MS);
	}

	// Leaving the editor is navigation — the hash is the panel's whole
	// navigation surface (router.js), so one listener covers route changes,
	// locale refreshes that land elsewhere, and logouts. The handler is
	// named and exposed: jsdom delivers the event through an internal queue
	// (measured — a dispatched hashchange arrives when jsdom decides), so
	// the unit test drives the handler and the two-session E2E spec pins
	// the wiring with real navigation.
	function handleHashChange(hash) {
		const current = hash === undefined ? window.location.hash : hash;
		if (claim && claim.route && current !== claim.route) {
			stop(true);
		}
	}

	window.addEventListener("hashchange", () => handleHashChange());

	// Tab close: best effort — the TTL is the real rule (§ 2), the beacon
	// only shortens the window a closed tab leaves open. The CSRF token
	// rides the form body because sendBeacon cannot set headers.
	window.addEventListener("pagehide", () => {
		if (!claim || typeof navigator.sendBeacon !== "function") {
			return;
		}
		const c = claim;
		stopTimer();
		claim = null;
		const form = new FormData();
		Object.entries(targetFields(c)).forEach(([key, value]) => form.append(key, value));
		form.append("action", "release");
		form.append("_csrf_token", api.getCsrfToken() || "");
		navigator.sendBeacon(api.path(endpointFor(c.type)), form);
	});

	window.EditPresence = { open, stop, takeover, handleHashChange };

	// Jest seam (the formSections.js shape): the tests drive the module
	// through the same object the editors use.
	if (typeof module !== "undefined" && module.exports) {
		module.exports = window.EditPresence;
	}
})();
