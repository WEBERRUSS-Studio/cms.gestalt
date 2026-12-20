/**
 * EDT-10 (issue #528) — the revision diff region, its own component.
 *
 * The region moved out of components/revisionHistory.js verbatim (the
 * GODFILE-22 region-move idiom the file's own header records): the row's
 * additions — the page half of the seam below — cannot fit under the 600-line
 * file ceiling, so the diff region moves as a unit and the registration
 * rides with it. revisionHistory.js keeps the revision modals and the
 * restore actions; this file owns what a version selection answers.
 *
 * The seam itself: EDT-06 gave the entry modal the diff on selection; EDT-10
 * gives the page modal the same view (the recorded decision — the two
 * revision UIs must not disagree inside one product). Both halves differ
 * only in the fetch; the leg arithmetic, the toggle and the markup are one.
 *
 * Free variables, all window globals resolved at call time: api, i18n,
 * escapeHtml, store, registerAction. The file publishes nothing — the two
 * handlers reach the delegation through registerAction alone.
 */
(() => {
	const renderDiffLeg = (leg, fields) => {
		const names = Object.keys(fields);
		let html = `<div class="revision-diff-leg"><strong>v${leg.from} → v${leg.to}</strong>`;
		if (names.length === 0) {
			return html + `<p>${escapeHtml(i18n.t("revision.diff_no_changes"))}</p></div>`;
		}
		html += "<ul>";
		for (const name of names) {
			const field = fields[name];
			const label =
				field.status === "added"
					? i18n.t("revision.diff_added")
					: field.status === "removed"
						? i18n.t("revision.diff_removed")
						: i18n.t("revision.diff_changed");
			html += `<li><span class="revision-diff-field">${escapeHtml(name)}</span> <span class="revision-diff-status">${escapeHtml(label)}</span>`;
			if (field.lines) {
				const added = field.lines.filter((line) => line.op === "+").length;
				const removed = field.lines.filter((line) => line.op === "-").length;
				html += ` <span class="revision-diff-counts">${escapeHtml(i18n.t("revision.diff_lines", { added, removed }))}</span><pre class="revision-diff-lines">`;
				for (const line of field.lines) {
					html += `${line.op}${escapeHtml(line.text)}\n`;
				}
				html += "</pre>";
			}
			html += "</li>";
		}
		return html + "</ul></div>";
	};

	const renderDiffLegs = async (legs, fetchLeg) => {
		let html = "";
		for (const leg of legs) {
			try {
				const res = await fetchLeg(leg);
				html += renderDiffLeg(leg, (res && res.data && res.data.fields) || {});
			} catch {
				html += `<p class="revision-diff-error">${escapeHtml(i18n.t("toast.failed_load_revisions"))}</p>`;
			}
		}
		return html;
	};

	// Each timeline anchor has one pending selection. A repeated click while
	// that selection is pending is ignored; a removed anchor invalidates its
	// late response. The generation also invalidates a collapsed selection.
	const pendingDiffs = new Map();
	let diffGeneration = 0;

	// The selection answer, one machinery for both halves: the anchor is the
	// timeline item the button sits in; a second click collapses the region.
	const toggleDiffRegion = async (version, legs, fetchLeg) => {
		if (legs.length === 0) return;
		const anchor = document.getElementById(`revision-item-${version}`);
		if (!anchor) return;
		const existing = document.getElementById(`revision-diff-${version}`);
		if (existing) {
			existing.remove();
			pendingDiffs.delete(anchor);
			return;
		}
		if (pendingDiffs.has(anchor)) return;
		const generation = ++diffGeneration;
		pendingDiffs.set(anchor, generation);
		try {
			const html = `<div class="revision-diff" id="revision-diff-${version}">${await renderDiffLegs(legs, fetchLeg)}</div>`;
			if (
				pendingDiffs.get(anchor) === generation &&
				anchor.isConnected &&
				!document.getElementById(`revision-diff-${version}`)
			) {
				anchor.insertAdjacentHTML("afterend", html);
			}
		} finally {
			if (pendingDiffs.get(anchor) === generation) pendingDiffs.delete(anchor);
		}
	};

	// EDT-06: the two legs a selection answers — older → this and this →
	// newer, when the neighbours exist.
	const diffLegsFor = (version, older, newer) => {
		const legs = [];
		if (older) legs.push({ from: older, to: version });
		if (newer) legs.push({ from: version, to: newer });
		return legs;
	};

	const showRevisionDiff = async (collectionName, entryId, version, older, newer) => {
		const locale = store.get("currentLocale") || "";
		await toggleDiffRegion(version, diffLegsFor(version, older, newer), (leg) =>
			api.getRevisionDiff(collectionName, entryId, leg.from, leg.to, locale),
		);
	};
	registerAction("showRevisionDiff", showRevisionDiff);

	// EDT-10: the page half — the same selection answer through the page
	// branch of the diff endpoint (type=page; the wire shape is the entry's).
	const showPageRevisionDiff = async (pageSlug, version, older, newer) => {
		const locale = store.get("currentLocale") || "";
		await toggleDiffRegion(version, diffLegsFor(version, older, newer), (leg) =>
			api.getPageRevisionDiff(pageSlug, leg.from, leg.to, locale),
		);
	};
	registerAction("showPageRevisionDiff", showPageRevisionDiff);
})();