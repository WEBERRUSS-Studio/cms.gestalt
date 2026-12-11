/**
 * A11y sweep tool — QUALITY-46 subtask 1 (sweep, recorded), extended by
 * QUALITY-52 subtask 1 (every registered route) and subtask 5 (target sizes).
 *
 *   node tests/e2e/tools/a11y-sweep.js              # builds its own instance
 *   E2E_REUSE=1 node tests/e2e/tools/a11y-sweep.js  # reuses a running stack
 *
 * A11Y_EVIDENCE_DIR names the evidence folder (default "a11y-sweep") — the
 * re-sweep of subtask 6 runs with A11Y_EVIDENCE_DIR=a11y-sweep-resweep so
 * the before/after sets sit side by side.
 *
 * Not a test but a measuring tool: drives the panel's core jobs and reads
 * each screen's accessibility surface. Evidence lands in .e2e/a11y-sweep/ —
 * one JSON per screen + one aria snapshot (.yml) per screen + summary.json.
 * Re-running after the fixes is the re-sweep: same screens, same jobs,
 * counts compared.
 *
 * Measured per screen:
 *   - unnamed controls: interactive elements whose accessible name comes out
 *     empty through the standard chain (labelledby → aria-label → <label> →
 *     alt/title → text content); placeholder-only names flagged as weak;
 *     positive tabindex and aria-hidden-on-focusable flagged.
 *   - focus walk: a bounded Tab chain — each stop's name and whether a
 *     visible focus indicator exists (outline or box-shadow while focused).
 *   - contrast: every visible text leaf's color against its effective
 *     background (ancestor walk), WCAG ratio; below 4.5 (3.0 for large text)
 *     flagged with the pair named.
 *   - target sizes (QUALITY-52 subtask 5): every visible interactive
 *     element's hit rect against WCAG 2.5.8's 24×24 CSS-px line — "small"
 *     (both dimensions under) and "narrow" (exactly one dimension under) —
 *     plus the standard's own spacing exception (centre ≥ 24px from every
 *     other target), measured per flagged target. Targets failing size AND
 *     spacing are the designer's batched list (Decisions 0027/0028); the
 *     rest are accepted with the measured reason named — never silently.
 *   - dialogs: focus entry, Tab containment, Escape, focus return.
 *   - jobs: keyboard-only sign-in through the login form itself; a full
 *     entry edit+save cycle; a full trash+restore cycle — each completed
 *     keyboard-only and verified by reading the result back.
 *
 * Screen set (QUALITY-52): every registered route. The ten list screens are
 * listed; the detail routes (page editor, entry create, collection blueprint,
 * collection translations) are discovered through the APIs — same shapes the
 * jobs' read-back proofs use.
 */

const fs = require("fs");
const path = require("path");
const { chromium } = require("@playwright/test");
const cfg = require("../lib/config");
const panel = require("../lib/panel");
const { build, teardown, resetRateLimits } = require("../lib/instance");
const { ensureSessions } = require("../lib/session");
const { seedContent } = require("../lib/content");
const { USERS } = require("../lib/users");

const EVIDENCE = path.join(cfg.E2E_DIR, process.env.A11Y_EVIDENCE_DIR || "a11y-sweep");
const FOCUS_MAX = Number(process.env.A11Y_FOCUS_MAX || 45);

/** Admin routes the sweep reads (detail routes are discovered, not listed). */
const SCREENS = [
	"/dashboard",
	"/pages",
	"/pages/create",
	"/pages/translations",
	"/collections",
	"/files",
	"/trash",
	"/blueprints",
	"/globals",
	"/extensions",
	"/users",
	"/api-tokens",
	"/change-password",
	"/site",
	"/updates",
];

/**
 * Accessible-name chain, evaluated in the page. Returns findings for every
 * visible interactive element: reason no-accessible-name | name-weak-
 * placeholder | aria-hidden-focusable | positive-tabindex.
 */
const NAME_SCAN = `(() => {
	const SEL = 'a[href], button, input, select, textarea, summary, [contenteditable="true"], [role="button"], [role="link"], [role="tab"], [role="menuitem"], [role="checkbox"], [role="switch"], [role="textbox"], [role="combobox"]';
	const textOf = (s) => (s || "").replace(/\\s+/g, " ").trim();
	const nameOf = (el) => {
		const lb = el.getAttribute("aria-labelledby");
		if (lb) {
			const t = textOf(lb.split(/\\s+/).map((id) => document.getElementById(id)?.textContent).join(" "));
			if (t) return { name: t };
		}
		const al = el.getAttribute("aria-label");
		if (al && textOf(al)) return { name: textOf(al) };
		if (el.labels && el.labels.length) {
			const t = textOf(Array.from(el.labels).map((l) => l.textContent).join(" "));
			if (t) return { name: t };
		}
		const alt = el.getAttribute("alt");
		if (alt && textOf(alt)) return { name: textOf(alt) };
		const title = el.getAttribute("title");
		if (title && textOf(title)) return { name: textOf(title) };
		const t = textOf(el.textContent);
		if (t) return { name: t.slice(0, 80) };
		const ph = el.getAttribute("placeholder");
		if (ph && textOf(ph)) return { name: textOf(ph), weak: true };
		return { name: "" };
	};
	const identify = (el) => ({
		tag: el.tagName.toLowerCase(),
		id: el.id || undefined,
		cls: typeof el.className === "string" ? el.className.slice(0, 60) : undefined,
		type: el.getAttribute("type") || undefined,
		action: el.getAttribute("data-action") || undefined,
		text: textOf(el.textContent).slice(0, 40) || undefined,
	});
	const out = [];
	for (const el of document.querySelectorAll(SEL)) {
		const cs = getComputedStyle(el);
		if (cs.display === "none" || cs.visibility === "hidden") continue;
		const r = el.getBoundingClientRect();
		if (r.width === 0 && r.height === 0 && cs.position !== "fixed") continue;
		if (el.tabIndex > 0) out.push({ ...identify(el), reason: "positive-tabindex", tabindex: el.tabIndex });
		if (el.getAttribute("aria-hidden") === "true" || el.closest('[aria-hidden="true"]')) {
			out.push({ ...identify(el), reason: "aria-hidden-focusable" });
			continue;
		}
		const n = nameOf(el);
		if (!n.name) out.push({ ...identify(el), reason: "no-accessible-name" });
		else if (n.weak) out.push({ ...identify(el), reason: "name-weak-placeholder", name: n.name });
	}
	return out;
})()`;

/** One Tab stop: identity, name (short chain) and focus-indicator presence. */
const FOCUS_INFO = `(() => {
	const el = document.activeElement;
	if (!el || el === document.body || el === document.documentElement) return { lost: true };
	const textOf = (s) => (s || "").replace(/\\s+/g, " ").trim();
	const cs = getComputedStyle(el);
	const outline = cs.outlineStyle !== "none" && parseFloat(cs.outlineWidth || "0") > 0;
	const shadow = cs.boxShadow !== "none" && cs.boxShadow !== "";
	let name = el.getAttribute("aria-label") || textOf(el.labels?.[0]?.textContent) || textOf(el.textContent);
	if (!name) name = el.getAttribute("title") || el.getAttribute("placeholder") || el.getAttribute("name") || "";
	return {
		tag: el.tagName.toLowerCase(),
		id: el.id || undefined,
		cls: typeof el.className === "string" ? el.className.slice(0, 60) : undefined,
		type: el.getAttribute("type") || undefined,
		action: el.getAttribute("data-action") || undefined,
		name: textOf(name).slice(0, 60) || undefined,
		focusVisible: outline || shadow,
	};
})()`;

/**
 * Contrast scan: every visible text leaf's color vs its effective background
 * (first opaque ancestor). WCAG 2.x relative-luminance ratio; large text
 * (>= 24px, or >= 18.66px bold) needs 3.0, everything else 4.5.
 */
const CONTRAST_SCAN = `(() => {
	const parse = (s) => {
		const m = (s || "").match(/rgba?\\(\\s*([\\d.]+)[,\\s]+([\\d.]+)[,\\s]+([\\d.]+)(?:[,/\\s]+([\\d.]+))?\\s*\\)/);
		return m ? { r: +m[1], g: +m[2], b: +m[3], a: m[4] === undefined ? 1 : +m[4] } : null;
	};
	const lum = (c) => {
		const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); };
		return 0.2126 * f(c.r) + 0.7152 * f(c.g) + 0.0722 * f(c.b);
	};
	const ratio = (a, b) => {
		const [hi, lo] = lum(a) >= lum(b) ? [lum(a), lum(b)] : [lum(b), lum(a)];
		return (hi + 0.05) / (lo + 0.05);
	};
	const bgOf = (el) => {
		let n = el;
		while (n && n !== document.documentElement) {
			const c = parse(getComputedStyle(n).backgroundColor);
			if (c && c.a >= 0.99) return c;
			n = n.parentElement;
		}
		return { r: 255, g: 255, b: 255, a: 1 };
	};
	const out = [];
	let scanned = 0;
	for (const el of document.querySelectorAll("body *")) {
		const cs = getComputedStyle(el);
		if (cs.display === "none" || cs.visibility === "hidden" || +cs.opacity === 0) continue;
		const hasText = Array.from(el.childNodes).some((n) => n.nodeType === 3 && n.textContent.trim());
		if (!hasText) continue;
		const r = el.getBoundingClientRect();
		if (r.width === 0 || r.height === 0) continue;
		const fg = parse(cs.color);
		if (!fg) continue;
		scanned++;
		const bg = bgOf(el);
		const cr = ratio(fg, bg);
		const size = parseFloat(cs.fontSize);
		const large = size >= 24 || (parseInt(cs.fontWeight, 10) >= 700 && size >= 18.66);
		const need = large ? 3 : 4.5;
		if (cr < need) {
			out.push({
				tag: el.tagName.toLowerCase(),
				id: el.id || undefined,
				cls: typeof el.className === "string" ? el.className.slice(0, 60) : undefined,
				text: el.textContent.trim().replace(/\\s+/g, " ").slice(0, 50),
				color: cs.color,
				bg: "rgb(" + bg.r + "," + bg.g + "," + bg.b + ")",
				ratio: Math.round(cr * 100) / 100,
				need,
				fontSize: cs.fontSize,
				fontWeight: cs.fontWeight,
			});
		}
	}
	return { scanned, failures: out };
})()`;

/**
 * Target-size scan (QUALITY-52 subtask 5): every visible interactive
 * element's hit rect against WCAG 2.5.8's 24×24 CSS-px line — and the
 * standard's own spacing exception: a target whose centre is at least 24px
 * from every other target's centre passes regardless of size (the 24px
 * circles around the targets then cannot intersect). "small" = both
 * dimensions under 24; "narrow" = exactly one dimension under. Each flagged
 * target carries spacingOk: the measured exception verdict. Targets failing
 * size AND spacing are the designer's batched list (Decisions 0027/0028);
 * targets passing via spacing are accepted with the reason named — never a
 * silent pass either way.
 */
const TARGET_SCAN = `(() => {
	const SEL = 'a[href], button, input, select, textarea, summary, [role="button"], [role="link"], [role="tab"], [role="menuitem"], [role="checkbox"], [role="switch"]';
	const textOf = (s) => (s || "").replace(/\\s+/g, " ").trim();
	const visible = [];
	for (const el of document.querySelectorAll(SEL)) {
		const cs = getComputedStyle(el);
		if (cs.display === "none" || cs.visibility === "hidden") continue;
		const r = el.getBoundingClientRect();
		if (r.width === 0 && r.height === 0) continue;
		visible.push({
			el,
			r,
			rec: {
				tag: el.tagName.toLowerCase(),
				id: el.id || undefined,
				cls: typeof el.className === "string" ? el.className.slice(0, 60) : undefined,
				text: textOf(el.getAttribute("aria-label") || el.textContent).slice(0, 50),
				w: Math.round(r.width * 10) / 10,
				h: Math.round(r.height * 10) / 10,
			},
		});
	}
	// The spacing exception: centre-to-centre distance ≥ 24px to every other
	// visible target (the circle approximation of the standard's wording).
	const centres = visible.map(({ r }) => ({ x: r.left + r.width / 2, y: r.top + r.height / 2 }));
	const spacingOk = (i) => {
		for (let j = 0; j < centres.length; j++) {
			if (j === i) continue;
			const dx = centres[i].x - centres[j].x;
			const dy = centres[i].y - centres[j].y;
			if (Math.sqrt(dx * dx + dy * dy) < 24) return false;
		}
		return true;
	};
	const out = { total: visible.length, small: [], narrow: [] };
	visible.forEach(({ r, rec }, i) => {
		if (r.width === 0 || r.height === 0) {
			// One dimension zero: invisible hit area — always under the line.
			out.small.push({ ...rec, spacingOk: spacingOk(i) });
		} else if (r.width < 24 && r.height < 24) {
			out.small.push({ ...rec, spacingOk: spacingOk(i) });
		} else if (r.width < 24 || r.height < 24) {
			out.narrow.push({ ...rec, spacingOk: spacingOk(i) });
		}
	});
	return out;
})()`;

/**
 * The bounded Tab chain; stops when focus leaves the document.
 *
 * The walk must start at the document top: blur() alone leaves Chromium's
 * sequential-focus starting point at the last focused element (the previous
 * screen's walk end), so the body gets programmatic focus first (tabindex -1)
 * — that resets the starting point to the top without adding a tab stop.
 */
async function focusWalk(page) {
	const reset = () =>
		page.evaluate(() => {
			document.activeElement?.blur?.();
			const b = document.body;
			b.setAttribute("tabindex", "-1");
			b.focus();
			b.removeAttribute("tabindex");
		});
	await reset();
	const stops = [];
	for (let i = 0; i < FOCUS_MAX; i++) {
		await page.keyboard.press("Tab");
		const info = await page.evaluate(FOCUS_INFO);
		if (info.lost) break;
		stops.push(info);
	}
	// A view that re-renders after the API round-trip can drop focus to the
	// body mid-walk — a short walk is a render race, not a short tab order.
	// One retry after a fresh settle separates the two.
	if (stops.length < 5) {
		await page.waitForTimeout(1200);
		await reset();
		const retry = [];
		for (let i = 0; i < FOCUS_MAX; i++) {
			await page.keyboard.press("Tab");
			const info = await page.evaluate(FOCUS_INFO);
			if (info.lost) break;
			retry.push(info);
		}
		if (retry.length > stops.length) {
			return { stops: retry, truncated: retry.length >= FOCUS_MAX, retried: true };
		}
	}
	return { stops, truncated: stops.length >= FOCUS_MAX };
}

/**
 * Non-vacuity guard for the contrast scan: a known-failing pair (colour
 * #767676 is the WCAG boundary grey — #777 on white measures 4.48:1, under
 * 4.5) must be reported; a known-passing pair must not. A scanner that
 * misses its own injected failure is worse than no scanner — it publishes
 * a false "0 failures".
 */
async function contrastSelfCheck(page) {
	const probe = await page.evaluate((scanSrc) => {
		const div = document.createElement("div");
		div.id = "a11y-sweep-probe";
		div.style.cssText = "color:#777;background:#fff;font-size:14px;position:fixed;top:0;left:0;";
		div.textContent = "sweep contrast probe";
		document.body.appendChild(div);
		const res = eval(scanSrc);
		const failures = res.failures;
		const hit = failures.some((f) => f.text === "sweep contrast probe");
		div.remove();
		return { hit, total: failures.length };
	}, CONTRAST_SCAN);
	if (!probe.hit) {
		throw new Error("[sweep] contrast scanner is vacuous — injected 4.48:1 pair not reported");
	}
}

/**
 * Non-vacuity guard for the target scan: a known 10×10 button must be
 * reported small and a known 40×10 button narrow. A scanner that misses its
 * own injected targets would publish a false "0 small targets".
 */
async function targetSelfCheck(page) {
	const probe = await page.evaluate((scanSrc) => {
		const mk = (id, w, h) => {
			const b = document.createElement("button");
			b.id = id;
			b.style.cssText = `width:${w}px;height:${h}px;position:fixed;top:0;left:0;`;
			b.textContent = id;
			document.body.appendChild(b);
		};
		mk("a11y-sweep-probe-small", 10, 10);
		mk("a11y-sweep-probe-narrow", 40, 10);
		const res = eval(scanSrc);
		const small = res.small.some((s) => s.id === "a11y-sweep-probe-small");
		const narrow = res.narrow.some((s) => s.id === "a11y-sweep-probe-narrow");
		document.getElementById("a11y-sweep-probe-small")?.remove();
		document.getElementById("a11y-sweep-probe-narrow")?.remove();
		return { small, narrow };
	}, TARGET_SCAN);
	if (!probe.small || !probe.narrow) {
		throw new Error(
			`[sweep] target scanner is vacuous — injected 10×10/40×10 buttons not reported (${JSON.stringify(probe)})`,
		);
	}
}

/** One screen's full measurement; writes the JSON + aria snapshot evidence. */
async function measureScreen(page, name) {
	const names = await page.evaluate(NAME_SCAN);
	const contrast = await page.evaluate(CONTRAST_SCAN);
	const targets = await page.evaluate(TARGET_SCAN);
	const walk = await focusWalk(page);
	let snapshot = "";
	try {
		snapshot = await page.locator("body").ariaSnapshot();
	} catch {
		snapshot = "<aria snapshot failed>";
	}
	fs.writeFileSync(path.join(EVIDENCE, name + ".yml"), snapshot);
	const record = { screen: name, names, contrast, targets, focusWalk: walk };
	fs.writeFileSync(path.join(EVIDENCE, name + ".json"), JSON.stringify(record, null, 2));
	return record;
}

/** Dialog mechanics: focus entry, Tab containment, Escape, focus return. */
async function dialogProbe(page) {
	const result = {};
	// Probe A: a bare Escape with NO dialog open — the global handler removes
	// the LAST .modal-overlay in DOM order; the persistent dialogs are always
	// in the DOM, so the first Escape can destroy one for good.
	result.bareEscape = await page.evaluate(() => {
		const before = {
			overlays: document.querySelectorAll(".modal-overlay").length,
			typeconfirm: !!document.getElementById("typeconfirm-dialog"),
			confirm: !!document.getElementById("confirm-dialog"),
			prompt: !!document.getElementById("prompt-dialog"),
		};
		return before;
	});
	await page.keyboard.press("Escape");
	await page.waitForTimeout(200);
	result.bareEscapeAfter = await page.evaluate(() => ({
		overlays: document.querySelectorAll(".modal-overlay").length,
		typeconfirm: !!document.getElementById("typeconfirm-dialog"),
		confirm: !!document.getElementById("confirm-dialog"),
		prompt: !!document.getElementById("prompt-dialog"),
	}));
	await page.evaluate(() => {
		window.__sweepTrigger = document.activeElement;
		window.showConfirm("A11y sweep probe — this dialog can be cancelled.");
	});
	await page.waitForSelector("#confirm-dialog:not(.is-hidden)");
	result.focusOnOpen = await page.evaluate(() => ({
		id: document.activeElement?.id || null,
		insideDialog: !!document.activeElement?.closest("#confirm-dialog"),
	}));
	const tabStops = [];
	for (let i = 0; i < 8; i++) {
		await page.keyboard.press("Tab");
		tabStops.push(
			await page.evaluate(() => ({
				id: document.activeElement?.id || null,
				insideDialog: !!document.activeElement?.closest("#confirm-dialog"),
			})),
		);
	}
	result.tabStaysInside = tabStops.every((s) => s.insideDialog);
	result.tabEscaped = tabStops.some((s) => !s.insideDialog);
	await page.keyboard.press("Escape");
	await page.waitForTimeout(300);
	result.afterEscape = await page.evaluate(() => ({
		dialogStillInDom: !!document.getElementById("confirm-dialog"),
		dialogHidden: document.getElementById("confirm-dialog")?.classList.contains("is-hidden") ?? null,
		focusReturned: document.activeElement === window.__sweepTrigger,
		focusId: document.activeElement?.id || document.activeElement?.tagName?.toLowerCase() || null,
	}));
	// The Escape probe may have removed the persistent node — verify the
	// dialog can open again (the finding class: one Escape kills it for good).
	result.reopenAfterEscape = await page.evaluate(async () => {
		let opened = false;
		const p = window.showConfirm("reopen probe");
		await new Promise((r) => setTimeout(r, 200));
		const d = document.getElementById("confirm-dialog");
		opened = !!d && !d.classList.contains("is-hidden");
		document.getElementById("confirm-cancel")?.click();
		await p;
		return opened;
	});
	return result;
}

/** Keyboard typing into the focused field: select-all, then type. */
async function typeSelectAll(page, text) {
	await page.keyboard.down("Control");
	await page.keyboard.press("KeyA");
	await page.keyboard.up("Control");
	await page.keyboard.type(text, { delay: 5 });
}

/**
 * Wait for a toast whose text differs from the previous one — the plain
 * waitForToast resolves against a still-visible earlier toast (measured in
 * the trash+restore job: the restore step read the delete toast that had
 * not auto-dismissed yet). Returns null when no changed toast arrives; the
 * jobs' API read-backs are the hard proof either way.
 */
async function waitForChangedToast(page, prevText) {
	const deadline = Date.now() + 10000;
	while (Date.now() < deadline) {
		const texts = await page.locator(".toast").allInnerTexts();
		const last = texts.length ? texts[texts.length - 1].trim() : null;
		if (last && last !== prevText) return last;
		await page.waitForTimeout(100);
	}
	return null;
}

/**
 * Tab until a stop matches (by id or data-action); returns the stop index or
 * -1 when the focus left the document or the bound ran out. `backward` walks
 * with Shift+Tab — the editor's save button sits BEFORE the fields in DOM
 * order, so a forward walk from a field can never reach it.
 */
async function tabTo(page, matcher, max = 80, backward = false) {
	const key = backward ? "Shift+Tab" : "Tab";
	for (let i = 0; i < max; i++) {
		await page.keyboard.press(key);
		const info = await page.evaluate(FOCUS_INFO);
		if (info.lost) return -1;
		if (matcher.id !== undefined && info.id === matcher.id) return i;
		if (matcher.action !== undefined && info.action === matcher.action) return i;
	}
	return -1;
}

/** Is the entry in the collection's list right now? (the jobs' hard proof) */
async function entryInList(page, collection, entryId) {
	return page.evaluate(
		async ([col, id]) => {
			const r = await fetch(`/api/entries/index.php?collection=${col}`);
			const j = await r.json();
			return (j.data?.entries || []).some((e) => e.id === id);
		},
		[collection, entryId],
	);
}

/** Keyboard job: open the entry editor, retitle, save — all keyboard-only. */
async function entryEditSaveJob(browser, entryHash, marker) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, entryHash);
	await page.waitForTimeout(1500);
	const titleStop = await tabTo(page, { id: "field-title" });
	const titleTyped = titleStop >= 0;
	if (titleTyped) await typeSelectAll(page, marker);
	// The save button precedes the fields in DOM order — walk backward.
	const saveStop = titleTyped ? await tabTo(page, { id: "save-entry-btn" }, 40, true) : -1;
	let toast = null;
	if (saveStop >= 0) {
		await page.keyboard.press("Enter");
		toast = await panel.waitForToast(page).catch(() => null);
	}
	// Proof the save persisted: the collection's list endpoint must carry the
	// marker title (works whether the editor was an existing entry or a new
	// one — the discovered link can be either).
	let persisted = false;
	let dump = null;
	if (toast) {
		const collection = (entryHash.match(/#\/collections\/([^/]+)/) || [])[1];
		const res = await page.evaluate(async ([col, m]) => {
			const r = await fetch(`/api/entries/index.php?collection=${col}`);
			const j = await r.json().catch(() => null);
			return {
				status: r.status,
				titles: (j?.data?.entries || []).map((e) => e.title),
				marker: m,
			};
		}, [collection, marker]);
		persisted = res.titles.includes(res.marker);
		if (!persisted) dump = res;
	}
	const record = {
		job: "keyboard-only entry edit + save",
		titleFieldReached: titleTyped,
		saveButtonReached: saveStop >= 0,
		toast,
		persistedViaListApi: persisted,
		persistDump: dump,
	};
	fs.writeFileSync(path.join(EVIDENCE, "job-entry-save.json"), JSON.stringify(record, null, 2));
	console.log("[sweep] job entry-save:", JSON.stringify(record));
	await context.close();
	return record;
}

/** Keyboard job: trash the first news entry, restore it from the trash view. */
async function trashRestoreJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/collections/news");
	await page.waitForTimeout(1500);
	const entryId = await page.evaluate(() => {
		const b = document.querySelector('[data-action="deleteEntry"]');
		return b ? JSON.parse(b.getAttribute("data-params")).entryId : null;
	});
	const record = { job: "keyboard-only trash + restore", entryId };
	record.inListBefore = await entryInList(page, "news", entryId);
	record.deleteReached = (await tabTo(page, { action: "deleteEntry" })) >= 0;
	if (record.deleteReached) {
		await page.keyboard.press("Enter");
		// The confirm dialog opens with focus on cancel; Tab reaches confirm.
		await page.waitForSelector("#confirm-dialog:not(.is-hidden)");
		await page.keyboard.press("Tab");
		await page.keyboard.press("Enter");
		record.deletedToast = await panel.waitForToast(page).catch(() => null);
		// Hard proof: the entry left the list (it is in the trash now).
		record.goneFromListAfterDelete = !(await entryInList(page, "news", entryId));
	}
	await panel.goto(page, "#/trash");
	await page.waitForTimeout(1500);
	record.restoreReached = (await tabTo(page, { action: "restoreTrashItem" })) >= 0;
	if (record.restoreReached) {
		await page.keyboard.press("Enter");
		await page.waitForSelector("#confirm-dialog:not(.is-hidden)");
		await page.keyboard.press("Tab");
		await page.keyboard.press("Enter");
		record.restoredToast = await waitForChangedToast(page, record.deletedToast);
		// Hard proof: the entry is back in the collection's list.
		record.backInListAfterRestore = await entryInList(page, "news", entryId);
	}
	fs.writeFileSync(path.join(EVIDENCE, "job-trash-restore.json"), JSON.stringify(record, null, 2));
	console.log("[sweep] job trash-restore:", JSON.stringify(record));
	await context.close();
	return record;
}

/** Keyboard-only sign-in: Tab chain into the form, Enter submits. */
async function loginKeyboardJob(browser) {
	const { context, page } = await panel.openLoggedOut(browser);
	const order = [];
	let reached = { username: false, password: false, submit: false };
	for (let i = 0; i < 15 && !(reached.username && reached.password && reached.submit); i++) {
		await page.keyboard.press("Tab");
		const info = await page.evaluate(FOCUS_INFO);
		order.push(info.id || info.name || info.tag);
		if (info.id === "username") reached.username = true;
		if (info.id === "password") reached.password = true;
		if (info.tag === "button" && info.type === "submit") reached.submit = true;
	}
	let signedIn = false;
	let errorVisible = false;
	if (reached.username && reached.password && reached.submit) {
		// Credentials typed with the keyboard only — no fill(), no click().
		await page.evaluate(() => document.getElementById("username")?.focus());
		await typeSelectAll(page, USERS.admin.username);
		await page.keyboard.press("Tab");
		await typeSelectAll(page, USERS.admin.password);
		await page.keyboard.press("Tab");
		await page.keyboard.press("Enter");
		try {
			await panel.waitForApp(page);
			signedIn = true;
		} catch {
			errorVisible = await page.locator(".login-error, #login-error").isVisible().catch(() => false);
		}
	}
	const record = { job: "keyboard-only sign-in", tabOrder: order, reached, signedIn, errorVisible };
	fs.writeFileSync(path.join(EVIDENCE, "job-login.json"), JSON.stringify(record, null, 2));
	await context.close();
	return record;
}

/** First collection's entry-editor hash (discovered, not listed). */
async function discoverEntryTargets(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/collections");
	const links = await page.$$eval('a[href*="#/collections/"]', (els) =>
		Array.from(new Set(els.map((e) => e.getAttribute("href")))),
	);
	await context.close();
	const detail = links.find((h) => /^#\/collections\/[^/]+$/.test(h));
	const entryLinks = links.filter(
		(h) => /^#\/collections\/[^/]+\/[^/]+$/.test(h) && !/\/(blueprint|entries)$/.test(h),
	);
	if (!detail) return null;
	// detail already carries the leading "#" — appending keeps the hash valid
	// ("#/collections/team/entries/new"); stripping it first produced
	// "#collections/..." and a collection parse that found nothing (404).
	return { detail, entry: entryLinks[0] || detail + "/entries/new" };
}

/** Discover the first collection's entry editor and measure it. */
async function entryEditorScreen(browser) {
	const targets = await discoverEntryTargets(browser);
	if (!targets) return null;
	const { context: ctx2, page: page2 } = await panel.openAs(browser, "admin");
	const out = [];
	await panel.goto(page2, targets.detail);
	await page2.waitForTimeout(1500);
	out.push(await measureScreen(page2, targets.detail.replace("#", "").replace(/\//g, "_") + "-entries"));
	await panel.goto(page2, targets.entry);
	await page2.waitForTimeout(1500);
	out.push(await measureScreen(page2, "entry-editor"));
	await ctx2.close();
	return out;
}

/**
 * The detail routes, discovered through the APIs (the same shapes the jobs'
 * read-back proofs use): the page editor, entry create, the collection's
 * blueprint editor and translations screen. QUALITY-52 subtask 1 — the row's
 * inventory listed these as never swept; the discovery replaces the inventory
 * with what the instance actually has.
 */
async function discoveredScreens(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	// The fresh page sits at about:blank, where a relative fetch cannot
	// resolve — navigate into the panel first, then read the APIs.
	await panel.goto(page, "#/dashboard");
	const found = await page.evaluate(async () => {
		const cols = await (await fetch("/api/collections/index.php")).json().catch(() => null);
		const pages = await (await fetch("/api/pages/index.php")).json().catch(() => null);
		return {
			collections: (cols?.data?.collections || []).map((c) => ({
				name: c.name,
				isGlobals: !!c.isGlobals,
			})),
			pages: (pages?.data?.pages || []).map((p) => p.slug),
		};
	});
	await context.close();

	const targets = [];
	if (found.pages.length) {
		targets.push({
			name: "page-editor",
			hash: `#/pages/${encodeURIComponent(found.pages[0])}`,
		});
	}
	const col = found.collections.find((c) => !c.isGlobals) || found.collections[0];
	if (col) {
		targets.push(
			{ name: "entry-create", hash: `#/collections/${col.name}/entries/new` },
			{ name: "collection-blueprint", hash: `#/collections/${col.name}/blueprint` },
			{ name: "collection-translations", hash: `#/collections/${col.name}/translations` },
		);
	}

	const { context: ctx2, page: page2 } = await panel.openAs(browser, "admin");
	const out = [];
	for (const t of targets) {
		await panel.goto(page2, t.hash);
		await page2.waitForTimeout(1500);
		out.push(await measureScreen(page2, t.name));
	}
	await ctx2.close();
	return out;
}

/** One measured screen's summary line (counts only — the JSON holds detail). */
function screenSummary(rec) {
	const flagged = [...rec.targets.small, ...rec.targets.narrow];
	return {
		screen: rec.screen,
		nameFindings: rec.names.length,
		contrastFailures: rec.contrast.failures.length,
		targetSmall: rec.targets.small.length,
		targetNarrow: rec.targets.narrow.length,
		// Failing size AND the spacing exception — the designer's batch.
		targetFailing: flagged.filter((t) => !t.spacingOk).length,
		focusStops: rec.focusWalk.stops.length,
		invisibleFocusStops: rec.focusWalk.stops.filter((s) => !s.focusVisible).length,
	};
}

async function main() {
	fs.mkdirSync(EVIDENCE, { recursive: true });
	let child = null;
	if (!process.env.E2E_REUSE) {
		({ child } = await build());
		await ensureSessions();
		await seedContent("admin");
		resetRateLimits();
	}
	const browser = await chromium.launch({
		args: ["--no-sandbox", "--disable-dev-shm-usage"],
	});
	const summary = { screens: [], jobs: {}, dialog: null };

	summary.jobs.login = await loginKeyboardJob(browser);

	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/dashboard");
	await page.waitForTimeout(1500);
	await contrastSelfCheck(page);
	await targetSelfCheck(page);
	for (const route of SCREENS) {
		const name = route.replace(/\//g, "_").replace(/^_/, "");
		await panel.goto(page, "#" + route);
		await page.waitForTimeout(1500);
		const rec = await measureScreen(page, name);
		summary.screens.push(screenSummary(rec));
		console.log(
			`[sweep] ${name}: ${rec.names.length} name findings, ${rec.contrast.failures.length}/${rec.contrast.scanned} contrast, ${rec.targets.small.length}+${rec.targets.narrow.length} small/narrow targets (${screenSummary(rec).targetFailing} failing spacing), ${rec.focusWalk.stops.filter((s) => !s.focusVisible).length} invisible-focus stops`,
		);
	}

	// Dialog mechanics on a settled screen (dashboard).
	await panel.goto(page, "#/dashboard");
	await page.waitForTimeout(500);
	summary.dialog = await dialogProbe(page);
	console.log("[sweep] dialog:", JSON.stringify(summary.dialog));
	await context.close();

	// Keyboard completion jobs — the DoD wording is "completable", not
	// "reachable": a full edit+save cycle and a full trash+restore cycle,
	// keyboard-only, each verified by reading the result back.
	const targets = await discoverEntryTargets(browser);
	if (targets) {
		summary.jobs.entryEditSave = await entryEditSaveJob(
			browser,
			targets.entry,
			"keyboard job marker",
		);
		summary.jobs.trashRestore = await trashRestoreJob(browser);
	}

	const editorScreens = await entryEditorScreen(browser);
	if (editorScreens) {
		for (const rec of editorScreens) {
			summary.screens.push(screenSummary(rec));
			console.log(
				`[sweep] ${rec.screen}: ${rec.names.length} name findings, ${rec.contrast.failures.length} contrast, ${rec.targets.small.length}+${rec.targets.narrow.length} small/narrow (${screenSummary(rec).targetFailing} failing spacing)`,
			);
		}
	}

	// QUALITY-52 subtask 1: the detail routes, discovered through the APIs.
	const detailScreens = await discoveredScreens(browser);
	for (const rec of detailScreens) {
		summary.screens.push(screenSummary(rec));
		console.log(
			`[sweep] ${rec.screen}: ${rec.names.length} name findings, ${rec.contrast.failures.length} contrast, ${rec.targets.small.length}+${rec.targets.narrow.length} small/narrow (${screenSummary(rec).targetFailing} failing spacing)`,
		);
	}

	await browser.close();
	fs.writeFileSync(path.join(EVIDENCE, "summary.json"), JSON.stringify(summary, null, 2));
	if (child) teardown(child);
	console.log(`[sweep] evidence: ${EVIDENCE}`);
}

main().catch((err) => {
	console.error("[sweep] FATAL:", err);
	process.exit(1);
});
