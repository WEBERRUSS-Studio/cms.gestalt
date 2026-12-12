/**
 * A11y sweep tool — QUALITY-46 subtask 1 (sweep, recorded), extended by
 * QUALITY-52 subtask 1 (every registered route), subtask 5 (target sizes),
 * subtask 3 (operations jobs) and subtask 4 (one dialog-contract job per
 * dialog class).
 *
 *   node tests/e2e/tools/a11y-sweep.js              # builds its own instance
 *   E2E_REUSE=1 node tests/e2e/tools/a11y-sweep.js  # reuses a running stack
 *
 * A11Y_EVIDENCE_DIR names the evidence folder (default "a11y-sweep") — the
 * re-sweep of subtask 6 runs with A11Y_EVIDENCE_DIR=a11y-sweep-resweep so
 * the before/after sets sit side by side.
 *
 * A11Y_JOBS_ONLY=1 skips the screen measurements and the dialog probe and
 * runs the jobs alone — the fast loop for debugging a job's completion
 * proof (a full sweep measures 21 screens before the jobs ever run).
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
 *     entry edit+save cycle; a full trash+restore cycle; the Wave A
 *     editor jobs (page edit+save, blueprint edit+save, globals edit+save
 *     with a self-provisioned collection, page-translation create); and the
 *     Wave B operation jobs (file upload, block reorder + picker, lightbox,
 *     user create, API-token create, extension install path, site-settings
 *     save, change-password with revert, updates) — each completed
 *     keyboard-only and verified by reading the result back.
 *
 * Screen set (QUALITY-52): every registered route. The ten list screens are
 * listed; the detail routes (page editor, entry create, collection blueprint,
 * collection translations) are discovered through the APIs — same shapes the
 * jobs' read-back proofs use.
 */

const fs = require("fs");
const os = require("os");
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
		href: el.getAttribute("href") || undefined,
		params: el.getAttribute("data-params") || undefined,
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
 * Tab until a stop matches the matcher; returns the stop index or -1 when the
 * focus left the document for a run or the bound ran out. The matcher's keys
 * are a conjunction — every given key must match (id, action, href exact;
 * params a substring of data-params). `backward` walks with Shift+Tab — the
 * editor's save button sits BEFORE the fields in DOM order, so a forward walk
 * from a field can never reach it.
 */
async function tabTo(page, matcher, max = 80, backward = false) {
	const key = backward ? "Shift+Tab" : "Tab";
	let lostRun = 0;
	for (let i = 0; i < max; i++) {
		await page.keyboard.press(key);
		const info = await page.evaluate(FOCUS_INFO);
		// A single lost stop is transient: an async re-render (the dashboard's
		// activity feed, the update check) swaps the focused region's DOM and
		// drops focus to <body> — Tab again and focus re-enters the document.
		// Measured 2026-12-12: the dashboard walk lost focus at stop 4 and a
		// first-lost abort never reached the sidebar. Only a RUN of lost stops
		// (the walk left the page for real) ends the walk.
		if (info.lost) {
			lostRun++;
			if (lostRun > 3) return -1;
			continue;
		}
		lostRun = 0;
		const matches =
			(matcher.id === undefined || info.id === matcher.id) &&
			(matcher.action === undefined || info.action === matcher.action) &&
			(matcher.href === undefined || info.href === matcher.href) &&
			(matcher.params === undefined ||
				(info.params || "").includes(matcher.params));
		if (matches) return i;
	}
	return -1;
}

/**
 * Press Tab `steps` times and record whether focus stayed inside `selector`
 * the whole way — a dialog's trap contract. Returns { stayed, escapes },
 * escapes listing the stop indices where focus left the dialog.
 */
async function walkTabInside(page, selector, steps = 6) {
	const escapes = [];
	for (let i = 0; i < steps; i++) {
		await page.keyboard.press("Tab");
		const inside = await page.evaluate(
			(sel) => !!document.activeElement?.closest?.(sel),
			selector,
		);
		if (!inside) escapes.push(i);
	}
	return { stayed: escapes.length === 0, escapes };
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

/**
 * Wave A job targets (QUALITY-52 subtask 2), discovered through the APIs —
 * the same shapes the jobs' read-back proofs use.
 */
async function discoverWaveATargets(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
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
	return {
		pageSlug: found.pages[0] || null,
		collection:
			(found.collections.find((c) => !c.isGlobals) || found.collections[0])?.name || null,
	};
}

/** Keyboard job: retitle the first page in the page editor, save, read back. */
async function pageEditSaveJob(browser, pageSlug, marker) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, `#/pages/${encodeURIComponent(pageSlug)}`);
	await page.waitForTimeout(1500);
	const record = { job: "keyboard-only page edit + save", pageSlug };
	// A rejected save names its field only in the response body — the job
	// records it instead of guessing which rule tripped (measured: the first
	// run of this job saw "Validation failed." with no field named).
	const serverRejections = [];
	page.on("response", async (res) => {
		if (res.url().includes("/api/pages/update.php") && res.status() >= 400) {
			serverRejections.push({
				status: res.status(),
				body: await res.json().catch(() => null),
			});
		}
	});
	const titleStop = await tabTo(page, { id: "field-title" });
	record.titleFieldReached = titleStop >= 0;
	if (titleStop >= 0) await typeSelectAll(page, marker);
	// The save button sits in the editor header — before the fields in DOM
	// order — so the walk to it goes backward, as in the entry editor.
	const saveStop =
		titleStop >= 0 ? await tabTo(page, { id: "save-page-btn" }, 40, true) : -1;
	record.saveButtonReached = saveStop >= 0;
	if (saveStop >= 0) {
		await page.keyboard.press("Enter");
		record.toast = await waitForChangedToast(page, null);
	}
	// Hard proof: the show endpoint must carry the marker title.
	const proof = await page.evaluate(
		async ([slug, m]) => {
			const r = await fetch(`/api/pages/show.php?slug=${encodeURIComponent(slug)}`);
			const j = await r.json().catch(() => null);
			return {
				status: r.status,
				title: j?.data?.content?.title ?? j?.data?.title ?? null,
				marker: m,
			};
		},
		[pageSlug, marker],
	);
	record.persistedViaShowApi = proof.title === proof.marker;
	if (!record.persistedViaShowApi) {
		record.proof = proof;
		record.serverRejections = serverRejections;
	}
	fs.writeFileSync(path.join(EVIDENCE, "job-page-save.json"), JSON.stringify(record, null, 2));
	console.log("[sweep] job page-save:", JSON.stringify(record));
	await context.close();
	return record;
}

/** Keyboard job: relabel the first blueprint field, update, save, read back. */
async function blueprintEditJob(browser, collectionName, marker) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, `#/collections/${encodeURIComponent(collectionName)}/blueprint`);
	await page.waitForTimeout(1500);
	const record = { job: "keyboard-only blueprint edit + save", collectionName };
	const serverRejections = [];
	page.on("response", async (res) => {
		if (res.url().includes("/api/blueprints/update.php") && res.status() >= 400) {
			serverRejections.push({
				status: res.status(),
				body: await res.json().catch(() => null),
			});
		}
	});
	// The first field's config panel opens on arrival (activeFieldIndex 0).
	const labelStop = await tabTo(page, { id: "config-label" });
	record.labelFieldReached = labelStop >= 0;
	if (labelStop >= 0) await typeSelectAll(page, marker);
	const updateStop = labelStop >= 0 ? await tabTo(page, { action: "updateField" }) : -1;
	record.updateReached = updateStop >= 0;
	if (updateStop >= 0) {
		await page.keyboard.press("Enter");
		// Name the update step's own toast — a rejection here (measured: the
		// duplicate check on a string index) must not surface later as the
		// save step's toast.
		record.updateToast = await waitForChangedToast(page, null);
		// The update re-renders sidebar and config panel: the focused button is
		// removed and the sequential-navigation start point sits at the config
		// panel's end — near the document end. The save button lives in the
		// header, before everything, so the walk to it goes backward.
		await page.waitForTimeout(500);
		record.focusAfterUpdate = await page.evaluate(FOCUS_INFO);
	}
	const saveStop = await tabTo(page, { id: "save-blueprint-btn" }, 80, true);
	record.saveButtonReached = saveStop >= 0;
	if (saveStop >= 0) {
		await page.keyboard.press("Enter");
		// prevText = the update step's toast: the plain null would resolve
		// against the still-visible "Field updated" toast.
		record.toast = await waitForChangedToast(page, record.updateToast || null);
	}
	// Hard proof: the blueprint's first field carries the marker label.
	const proof = await page.evaluate(
		async ([col, m]) => {
			const r = await fetch(`/api/blueprints/show.php?collection=${encodeURIComponent(col)}`);
			const j = await r.json().catch(() => null);
			const first = Object.values(j?.data?.fields || {})[0];
			return { status: r.status, label: first?.label ?? null, marker: m };
		},
		[collectionName, marker],
	);
	record.persistedViaBlueprintApi = proof.label === proof.marker;
	if (!record.persistedViaBlueprintApi) {
		record.proof = proof;
		record.serverRejections = serverRejections;
	}
	fs.writeFileSync(path.join(EVIDENCE, "job-blueprint.json"), JSON.stringify(record, null, 2));
	console.log("[sweep] job blueprint:", JSON.stringify(record));
	await context.close();
	return record;
}

/**
 * Keyboard job: globals edit + save. The shared E2E seed has no globals
 * collection and the job must not change it for every spec, so the job
 * self-provisions one through the panel's own endpoint (type: globals —
 * create.php creates the singleton entry up front), then completes the
 * card's edit+save cycle keyboard-only.
 */
async function globalsEditSaveJob(browser, marker) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/dashboard");
	const name = `e2eglobals${Date.now().toString(36)}`;
	const record = { job: "keyboard-only globals edit + save", collection: name };
	record.provisioned = await page.evaluate(async (n) => {
		const token = document.querySelector('meta[name="csrf-token"]')?.content;
		const r = await fetch("/api/collections/create.php", {
			method: "POST",
			headers: { "Content-Type": "application/json", "X-CSRF-Token": token || "" },
			body: JSON.stringify({ name: n, title: "E2E Globals", type: "globals" }),
		});
		return { status: r.status, body: await r.json().catch(() => null) };
	}, name);
	await panel.goto(page, "#/globals");
	await page.waitForTimeout(2000);
	const titleStop = await tabTo(page, { id: "field-title" });
	record.titleFieldReached = titleStop >= 0;
	if (titleStop >= 0) await typeSelectAll(page, marker);
	const saveStop =
		titleStop >= 0 ? await tabTo(page, { action: "saveGlobalsCard" }) : -1;
	record.saveButtonReached = saveStop >= 0;
	if (saveStop >= 0) {
		await page.keyboard.press("Enter");
		record.toast = await waitForChangedToast(page, null);
	}
	// Hard proof: the singleton entry carries the marker title.
	const proof = await page.evaluate(
		async ([col, m]) => {
			const r = await fetch(
				`/api/entries/show.php?collection=${encodeURIComponent(col)}&entryId=globals`,
			);
			const j = await r.json().catch(() => null);
			return { status: r.status, title: j?.data?.entry?.title ?? null, marker: m };
		},
		[name, marker],
	);
	record.persistedViaEntryApi = proof.title === proof.marker;
	if (!record.persistedViaEntryApi) record.proof = proof;
	fs.writeFileSync(path.join(EVIDENCE, "job-globals.json"), JSON.stringify(record, null, 2));
	console.log("[sweep] job globals:", JSON.stringify(record));
	await context.close();
	return record;
}

/**
 * Keyboard job: create a page translation through the translations screen's
 * quick-create menu — toggle, then the missing locale's item — and read the
 * overview API back. The target (first row, a locale it is missing) is
 * discovered from the same API the screen renders, never assumed.
 */
async function pageTranslationJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/dashboard");
	const target = await page.evaluate(async () => {
		const r = await fetch("/api/locales/translations.php?type=pages");
		const j = await r.json().catch(() => null);
		const items = j?.data?.items || [];
		const locales = Object.keys(j?.data?.locales || {});
		const first = items[0] || null;
		const translations = first?.translations || {};
		const missing = locales.find((loc) => {
			const t = translations[loc];
			return !(t === true || (t && t.exists === true));
		});
		return { slug: first?.slug || null, missing, locales };
	});
	const record = { job: "keyboard-only translation create", ...target };
	if (target.slug && target.missing) {
		await panel.goto(page, "#/pages/translations");
		await page.waitForTimeout(1500);
		// The first row's quick-create menu offers exactly the missing locales.
		const toggleStop = await tabTo(page, { action: "toggleQuickCreate" });
		record.toggleReached = toggleStop >= 0;
		if (toggleStop >= 0) {
			await page.keyboard.press("Enter");
			await page.waitForTimeout(300);
			const createStop = await tabTo(page, { action: "createPageTranslation" });
			record.createItemReached = createStop >= 0;
			if (createStop >= 0) {
				await page.keyboard.press("Enter");
				record.toast = await waitForChangedToast(page, null);
			}
		}
		// Hard proof: the overview API now reports the translation.
		const proof = await page.evaluate(
			async ([slug, loc]) => {
				const r = await fetch("/api/locales/translations.php?type=pages");
				const j = await r.json().catch(() => null);
				const item = (j?.data?.items || []).find((p) => p.slug === slug);
				const t = item?.translations?.[loc];
				return {
					status: r.status,
					exists: t === true || !!(t && t.exists === true),
					raw: t ?? null,
				};
			},
			[target.slug, target.missing],
		);
		record.persistedViaOverviewApi = proof.exists;
		if (!proof.exists) record.proof = proof;
	}
	fs.writeFileSync(
		path.join(EVIDENCE, "job-page-translation.json"),
		JSON.stringify(record, null, 2),
	);
	console.log("[sweep] job page-translation:", JSON.stringify(record));
	await context.close();
	return record;
}

// ── Wave B jobs (QUALITY-52 subtask 3) ─────────────────────────
// The operations screens' completion proofs. Same rules as wave A: each job
// completes its task keyboard-only and verifies by reading the result back
// through an API; a job that cannot complete stops at a named finding, not
// at a workaround. Provisioning steps (the blocks collection, the two
// lightbox images) run through the panel's own API client — window.api
// carries the CSRF retry — and are setup, never the proven act.

/**
 * A minimal stored (no-compression) ZIP carrying one extension.json — the
 * package shape the install endpoint documents. The container's PHP has no
 * ZipArchive (measured 2026-12-11), so the server rejects at extraction
 * regardless; the builder exists so the job attempts a REAL package, not a
 * placeholder file.
 */
const CRC_TABLE = (() => {
	const t = new Uint32Array(256);
	for (let n = 0; n < 256; n++) {
		let c = n;
		for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
		t[n] = c;
	}
	return t;
})();

function crc32(buf) {
	let c = 0xffffffff;
	for (const b of buf) c = CRC_TABLE[(c ^ b) & 0xff] ^ (c >>> 8);
	return (c ^ 0xffffffff) >>> 0;
}

function buildMinimalZip(dirName, manifest) {
	const content = Buffer.from(JSON.stringify(manifest, null, 2) + "\n", "utf8");
	const nameBuf = Buffer.from(`${dirName}/extension.json`, "utf8");
	const crc = crc32(content);

	const local = Buffer.alloc(30);
	local.writeUInt32LE(0x04034b50, 0); // local file header signature
	local.writeUInt16LE(20, 4); // version needed
	local.writeUInt16LE(0, 8); // method: stored
	local.writeUInt16LE(0, 10); // mod time
	local.writeUInt16LE(0x21, 12); // mod date: 1980-01-01 (the DOS epoch)
	local.writeUInt32LE(crc, 14);
	local.writeUInt32LE(content.length, 18);
	local.writeUInt32LE(content.length, 22);
	local.writeUInt16LE(nameBuf.length, 26);

	const central = Buffer.alloc(46);
	central.writeUInt32LE(0x02014b50, 0); // central directory signature
	central.writeUInt16LE(20, 4); // version made by
	central.writeUInt16LE(20, 6); // version needed
	central.writeUInt16LE(0, 10); // method: stored
	central.writeUInt16LE(0, 12); // mod time
	central.writeUInt16LE(0x21, 14); // mod date: 1980-01-01
	central.writeUInt32LE(crc, 16);
	central.writeUInt32LE(content.length, 20);
	central.writeUInt32LE(content.length, 24);
	central.writeUInt16LE(nameBuf.length, 28);
	central.writeUInt32LE(0, 42); // local header offset

	const eocd = Buffer.alloc(22);
	eocd.writeUInt32LE(0x06054b50, 0); // end-of-central-directory signature
	eocd.writeUInt16LE(1, 8); // entries on this disk
	eocd.writeUInt16LE(1, 10); // total entries
	eocd.writeUInt32LE(46 + nameBuf.length, 12); // central directory size
	eocd.writeUInt32LE(30 + nameBuf.length + content.length, 16); // central offset

	return Buffer.concat([local, nameBuf, content, central, nameBuf, eocd]);
}

/** Keyboard job: the files screen's upload path — keyboard to the picker. */
async function fileUploadJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/files");
	await page.waitForTimeout(1500);
	const marker = `e2e-upload-${Date.now().toString(36)}.svg`;
	const record = { job: "keyboard-only file upload", file: marker };
	const tmp = path.join(os.tmpdir(), marker);
	fs.writeFileSync(
		tmp,
		'<svg xmlns="http://www.w3.org/2000/svg" width="4" height="4"><rect width="4" height="4" fill="#0ea5e9"/></svg>',
	);
	// The drop zone is a <button> since this wave — the div it replaced had
	// no keyboard entry at all, so the upload path had none either. Enter on
	// the focused button opens the picker; the picker's own file selection
	// (setFiles) is the OS dialog's mechanism, exactly as a user's click.
	// One attempt records; when the chooser event does not arrive the flow
	// runs once more. Measured 2026-12-12: the chooser event intermittently
	// never arrives (2 of 7 observed runs — a jobs-only sweep and a standalone
	// run; the other 5 arrived), with no console error and focus confirmed on
	// the button — an intermittent Chromium/Playwright artifact at the
	// input.click() layer, not a keyboard finding: the identical flow
	// completes when the event arrives. Both attempts are recorded; the job
	// passes when a chooser arrived on any attempt.
	record.attempts = [];
	let chooser = null;
	for (let attempt = 1; attempt <= 2 && !chooser; attempt++) {
		const a = { attempt };
		a.dropZoneReached = (await tabTo(page, { id: "file-drop-zone" })) >= 0;
		if (a.dropZoneReached) {
			const got = page
				.waitForEvent("filechooser", { timeout: 8000 })
				.catch(() => null);
			await page.keyboard.press("Enter");
			chooser = await got;
			a.chooserOpened = !!chooser;
		}
		record.attempts.push(a);
	}
	record.dropZoneReached = record.attempts.some((a) => a.dropZoneReached);
	record.chooserOpened = !!chooser;
	if (chooser) {
		await chooser.setFiles(tmp);
		record.toast = await waitForChangedToast(page, null);
	}
	fs.unlinkSync(tmp);
	// Hard proof: the files index carries the uploaded file. The server stores
	// uploads hash-suffixed (name_hash.ext — measured 2026-12-12), so the
	// match is on the base name, not the exact marker.
	const proof = await page.evaluate(async (name) => {
		const r = await fetch("/api/files/index.php");
		const j = await r.json().catch(() => null);
		const files = (j?.data?.files || []).map((f) => f.filename);
		const base = name.replace(/\.[^.]+$/, "");
		const match = files.find((f) => f === name || f.startsWith(base));
		return { status: r.status, found: !!match, matched: match || null };
	}, marker);
	record.persistedViaFilesApi = proof.found;
	record.matched = proof.matched;
	if (!proof.found) record.proof = proof;
	fs.writeFileSync(path.join(EVIDENCE, "job-file-upload.json"), JSON.stringify(record, null, 2));
	console.log("[sweep] job file-upload:", JSON.stringify(record));
	await context.close();
	return record;
}

/** Keyboard job: block picker + kebab-menu reorder, end to end. */
async function blockReorderPickerJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/dashboard");
	const name = `e2eblocks${Date.now().toString(36)}`;
	const titleMarker = `Block job entry ${name}`;
	const record = { job: "keyboard-only block reorder + picker", collection: name };
	record.provisioned = await page.evaluate(async (n) => {
		try {
			const created = await window.api.post(window.api.path("/api/collections/create.php"), {
				name: n,
				title: "E2E Blocks",
				// Scoped to the field this job's operation needs. The 4-field
				// fallback blueprint carries a date field with default "" (the
				// seeded collections use `default: today`), and an empty date
				// POST is rejected by entries/create.php ("The date is
				// required.") — that dead-end is a product finding named in the
				// PR, not this job's concern; the job proves the picker +
				// reorder path, so the blueprint carries what that path needs.
				// The shape is the API's comma-separated string: an array here
				// would be JSON-stringified by the client and land as a field
				// literally named '["title"]' (measured 2026-12-12).
				fields: "title",
			});
			const bp = await window.api.get(window.api.path("/api/blueprints/show.php"), {
				collection: n,
			});
			const fields = { ...(bp?.data?.fields || {}), blocks: { type: "blocks", label: "Blocks" } };
			const saved = await window.api.post(window.api.path("/api/blueprints/update.php"), {
				collection: n,
				blueprint: JSON.stringify({ fields }),
			});
			return { created: created?.success !== false, blueprint: saved?.success !== false };
		} catch (err) {
			return { error: err.message };
		}
	}, name);
	await panel.goto(page, `#/collections/${encodeURIComponent(name)}/entries/new`);
	await page.waitForTimeout(1800);
	const titleStop = await tabTo(page, { id: "field-title" });
	record.titleFieldReached = titleStop >= 0;
	if (titleStop >= 0) await typeSelectAll(page, titleMarker);
	// Two blocks through the picker: the empty-state / between-add buttons
	// open the modal, its cards are buttons, Enter adds and focuses the new
	// block's field — the marker goes in by keyboard.
	record.pickerSteps = [];
	for (const content of ["block one marker", "block two marker"]) {
		const openStop = await tabTo(page, { action: "showBlockPickerAt" });
		record.pickerSteps.push({ openReached: openStop >= 0 });
		if (openStop < 0) break;
		await page.keyboard.press("Enter");
		await page.waitForSelector("#block-picker-modal", { timeout: 3000 }).catch(() => {});
		const pickStop = await tabTo(page, { action: "addBlockAt" });
		record.pickerSteps[record.pickerSteps.length - 1].pickReached = pickStop >= 0;
		if (pickStop < 0) break;
		await page.keyboard.press("Enter");
		await page.waitForTimeout(300);
		await page.keyboard.type(content, { delay: 5 });
	}
	const domOrder = () =>
		page.evaluate(() => [...document.querySelectorAll('[id^="block-card-"]')].map((el) => el.id));
	record.domOrderBefore = await domOrder();
	// The first block's kebab opens the context menu; focus enters it on the
	// first ENABLED item — on block 1 that is "move down" (move up is
	// disabled). Enter activates; moveBlock re-renders and restores focus.
	const kebabStop = await tabTo(page, { action: "showBlockMenu" });
	record.menuReached = kebabStop >= 0;
	if (record.menuReached) {
		await page.keyboard.press("Enter");
		await page.waitForTimeout(200);
		record.menuFirstItem = await page.evaluate(FOCUS_INFO);
		await page.keyboard.press("Enter");
		await page.waitForTimeout(300);
	}
	record.domOrderAfter = await domOrder();
	record.orderChanged =
		record.domOrderBefore.length === 2 &&
		record.domOrderAfter[0] === record.domOrderBefore[1] &&
		record.domOrderAfter[1] === record.domOrderBefore[0];
	// Save and read the order back through the entry API.
	const saveStop = await tabTo(page, { id: "save-entry-btn" }, 60, true);
	record.saveButtonReached = saveStop >= 0;
	if (saveStop >= 0) {
		await page.keyboard.press("Enter");
		record.toast = await waitForChangedToast(page, null);
	}
	const proof = await page.evaluate(
		async ([col, title]) => {
			const list = await (
				await fetch(`/api/entries/index.php?collection=${encodeURIComponent(col)}`)
			).json().catch(() => null);
			const entry = (list?.data?.entries || []).find((e) => e.title === title);
			if (!entry) return { found: false };
			const show = await (
				await fetch(
					`/api/entries/show.php?collection=${encodeURIComponent(col)}&entryId=${encodeURIComponent(entry.id)}`,
				)
			).json().catch(() => null);
			let blocks = show?.data?.entry?.fields?.blocks;
			// Blueprint fields travel under data.entry.fields (toArray exposes
			// them there; the blocks type is NOT JSON-decoded like structure —
			// the string parse below covers it). Measured 2026-12-12: reading
			// data.entry.blocks directly came back undefined on a saved entry.
			if (typeof blocks === "string") {
				try {
					blocks = JSON.parse(blocks);
				} catch {
					blocks = null;
				}
			}
			return { found: true, blocks };
		},
		[name, titleMarker],
	);
	record.persistedViaEntryApi = !!(
		Array.isArray(proof.blocks) &&
		proof.blocks.length === 2 &&
		(proof.blocks[0].content || "").includes("block two") &&
		(proof.blocks[1].content || "").includes("block one")
	);
	if (!record.persistedViaEntryApi) record.proof = proof;
	fs.writeFileSync(
		path.join(EVIDENCE, "job-block-reorder.json"),
		JSON.stringify(record, null, 2),
	);
	console.log("[sweep] job block-reorder:", JSON.stringify(record));
	await context.close();
	return record;
}

/** Keyboard job: two images provisioned, then the lightbox walked. */
async function lightboxJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/dashboard");
	const stamp = Date.now().toString(36);
	const record = { job: "keyboard-only lightbox navigation" };
	record.provisioned = await page.evaluate(async (s) => {
		const out = [];
		for (const name of [`e2e-lb-${s}-a.svg`, `e2e-lb-${s}-b.svg`]) {
			const fd = new FormData();
			fd.append(
				"file",
				new Blob(
					['<svg xmlns="http://www.w3.org/2000/svg" width="4" height="4"><rect width="4" height="4" fill="#0ea5e9"/></svg>'],
					{ type: "image/svg+xml" },
				),
				name,
			);
			try {
				const res = await window.api.request(window.api.path("/api/files/upload.php"), {
					method: "POST",
					body: fd,
				});
				out.push({ name, ok: res?.success !== false });
			} catch (err) {
				out.push({ name, error: err.message });
			}
		}
		return out;
	}, stamp);
	await panel.goto(page, "#/files");
	await page.waitForTimeout(1500);
	// The thumbnail is a <button> since this wave — the div with the click
	// action had no keyboard entry, so the lightbox had none either.
	record.thumbnailReached = (await tabTo(page, { action: "openImageLightbox" })) >= 0;
	if (record.thumbnailReached) {
		await page.keyboard.press("Enter");
		await page.waitForSelector("#image-lightbox", { timeout: 3000 }).catch(() => {});
		record.focusInsideViewer = await page.evaluate(() => ({
			onCloseButton: document.activeElement?.classList?.contains("lightbox-close"),
			insideLightbox: !!document.activeElement?.closest?.("#image-lightbox"),
		}));
		record.nameBefore = await page.locator(".lightbox-filename").innerText().catch(() => null);
		await page.keyboard.press("ArrowRight");
		await page.waitForTimeout(300);
		record.nameAfter = await page.locator(".lightbox-filename").innerText().catch(() => null);
		record.stepped = record.nameBefore !== null && record.nameBefore !== record.nameAfter;
		record.focusAfterStep = await page.evaluate(FOCUS_INFO);
		await page.keyboard.press("Escape");
		await page.waitForTimeout(300);
		record.closedByEscape = (await page.locator("#image-lightbox").count()) === 0;
		record.focusReturnedToThumbnail = await page.evaluate(
			() => document.activeElement?.getAttribute?.("data-action") === "openImageLightbox",
		);
	}
	fs.writeFileSync(path.join(EVIDENCE, "job-lightbox.json"), JSON.stringify(record, null, 2));
	console.log("[sweep] job lightbox:", JSON.stringify(record));
	await context.close();
	return record;
}

/** Keyboard job: the create-user modal, completed and read back. */
async function userCreateJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/users");
	await page.waitForTimeout(1500);
	const username = `e2euser${Date.now().toString(36)}`;
	const record = { job: "keyboard-only user create", username };
	record.triggerReached = (await tabTo(page, { action: "showCreateUserModal" })) >= 0;
	if (record.triggerReached) {
		await page.keyboard.press("Enter");
		await page.waitForSelector("#create-user-modal", { timeout: 3000 }).catch(() => {});
		record.focusInModal = await page.evaluate(FOCUS_INFO);
		await typeSelectAll(page, username);
		await page.keyboard.press("Tab");
		record.passwordFieldReached =
			(await page.evaluate(FOCUS_INFO)).id === "new-user-password";
		await typeSelectAll(page, `Q52!wv${Date.now().toString(36)}A`);
		await page.keyboard.press("Tab"); // role select — the default stands
		const createStop = await tabTo(page, { action: "createUser" });
		record.createButtonReached = createStop >= 0;
		if (createStop >= 0) {
			await page.keyboard.press("Enter");
			record.toast = await waitForChangedToast(page, null);
		}
	}
	// Hard proof: the users index carries the new account.
	const proof = await page.evaluate(async (u) => {
		const r = await fetch("/api/users/index.php");
		const j = await r.json().catch(() => null);
		const users = (j?.data?.users || []).map((x) => x.username);
		return { status: r.status, found: users.includes(u) };
	}, username);
	record.persistedViaUsersApi = proof.found;
	if (!proof.found) record.proof = proof;
	fs.writeFileSync(path.join(EVIDENCE, "job-user-create.json"), JSON.stringify(record, null, 2));
	console.log("[sweep] job user-create:", JSON.stringify(record));
	await context.close();
	return record;
}

/** Keyboard job: the API-token modal, result shown, read back. */
async function apiTokenCreateJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/api-tokens");
	await page.waitForTimeout(1500);
	const name = `e2etok${Date.now().toString(36)}`;
	const record = { job: "keyboard-only API-token create", name };
	record.triggerReached = (await tabTo(page, { action: "showCreateTokenModal" })) >= 0;
	if (record.triggerReached) {
		await page.keyboard.press("Enter");
		await page.waitForSelector("#create-token-modal", { timeout: 3000 }).catch(() => {});
		record.focusOnTokenName = await page.evaluate(
			() => document.activeElement?.id === "token-name",
		);
		await typeSelectAll(page, name);
		const createStop = await tabTo(page, { action: "createApiToken" });
		record.createButtonReached = createStop >= 0;
		if (createStop >= 0) {
			await page.keyboard.press("Enter");
			await page.waitForSelector("#token-result-modal", { timeout: 5000 }).catch(() => {});
			record.resultFocusOnPlaintext = await page.evaluate(
				() => document.activeElement?.id === "token-plaintext",
			);
			// The plaintext's LENGTH proves the value arrived; the value itself
			// never enters the evidence.
			record.plaintextPresent = await page.evaluate(
				() => (document.getElementById("token-plaintext")?.value || "").length >= 20,
			);
			const closeStop = await tabTo(page, { action: "closeTokenResultModal" });
			record.closeReached = closeStop >= 0;
			if (closeStop >= 0) {
				await page.keyboard.press("Enter");
				await page.waitForTimeout(200);
				record.focusReturnedToTrigger = await page.evaluate(
					() =>
						document.activeElement?.getAttribute?.("data-action") === "showCreateTokenModal",
				);
			}
		}
	}
	// Hard proof: the tokens index carries the new token.
	const proof = await page.evaluate(async (n) => {
		const r = await fetch("/api/tokens/index.php");
		const j = await r.json().catch(() => null);
		const tokens = j?.tokens || j?.data?.tokens || [];
		return { status: r.status, found: tokens.some((t) => t.name === n) };
	}, name);
	record.persistedViaTokensApi = proof.found;
	if (!proof.found) record.proof = proof;
	fs.writeFileSync(path.join(EVIDENCE, "job-api-token.json"), JSON.stringify(record, null, 2));
	console.log("[sweep] job api-token:", JSON.stringify(record));
	await context.close();
	return record;
}

/**
 * Keyboard job: the extensions install flow's keyboard path. The header
 * upload control is a button since this wave (the label-wrapped display:none
 * input had no keyboard entry). The container's PHP has no ZipArchive
 * (measured 2026-12-11), so the server answers the upload with its documented
 * "ZIP extension is required" rejection — the job records that limit by name:
 * the keyboard path is what this job proves; the install itself is
 * environment-blocked, not keyboard-blocked.
 */
async function extensionInstallJob(browser) {
	const record = {
		job: "keyboard-only extension install path",
		limit:
			"container PHP has no ZipArchive — the server's documented rejection is the install endpoint's answer (environment, not a keyboard finding)",
	};
	const zip = buildMinimalZip("e2e-kbd-ext", {
		slug: "e2e-kbd-ext",
		name: "E2E Keyboard Extension",
		version: "0.0.1",
	});
	const tmp = path.join(os.tmpdir(), `e2e-kbd-ext-${Date.now()}.zip`);
	fs.writeFileSync(tmp, zip);
	const serverAnswers = [];
	// One keyboard flow per attempt, each in a FRESH browser context (a
	// transport reset). Measured 2026-12-12: inside the sweep's context the
	// upload POST deterministically never reached the listener (zero Accepted
	// in the server log for the whole window; net::ERR_ALPN_NEGOTIATION_FAILED
	// on plain http), while 11 of 11 standalone flows reached it — the trigger
	// is context-level state, not the keyboard path or the product. Both
	// attempts are recorded; the keyboard path is complete when the server
	// ANSWERED on any attempt — a job that never reached the endpoint proves
	// nothing about it.
	const runAttempt = async (attempt) => {
		const { context, page } = await panel.openAs(browser, "admin");
		await panel.goto(page, "#/extensions");
		await page.waitForTimeout(1500);
		const a = { attempt, freshContext: attempt > 1 };
		const failures = [];
		const onFailed = (req) => {
			if (req.url().includes("/api/extensions/upload.php")) {
				failures.push(req.failure()?.errorText ?? "unknown");
			}
		};
		const onResp = (res) => {
			if (res.url().includes("/api/extensions/upload.php")) {
				res
					.json()
					.then((b) => serverAnswers.push({ attempt, status: res.status(), body: b }))
					.catch(() => serverAnswers.push({ attempt, status: res.status() }));
			}
		};
		page.on("requestfailed", onFailed);
		page.on("response", onResp);
		a.buttonReached =
			(await tabTo(page, { action: "manual:triggerExtensionUpload" })) >= 0;
		if (a.buttonReached) {
			// The chooser event gets a bounded wait + catch like the file
			// upload's: a missing event is a recorded miss for this attempt,
			// not a FATAL — the loop may retry in a fresh context.
			const chooserPromise = page
				.waitForEvent("filechooser", { timeout: 8000 })
				.catch(() => null);
			await page.keyboard.press("Enter");
			const chooser = await chooserPromise;
			a.chooserOpened = !!chooser;
			if (chooser) await chooser.setFiles(tmp);
			// handleExtensionUpload gates the upload behind showConfirm (measured
			// 2026-12-12: without confirming, no request ever left the browser).
			// The dialog opens with focus on Cancel and traps Tab — walk to OK and
			// press Enter, the same keyboard path a user takes.
			a.confirmDialogReached = await page
				.waitForSelector("#confirm-dialog:not(.is-hidden)", { timeout: 3000 })
				.then(() => true)
				.catch(() => false);
			if (a.confirmDialogReached) {
				a.confirmOkReached = (await tabTo(page, { id: "confirm-ok" })) >= 0;
				if (a.confirmOkReached) {
					await page.keyboard.press("Enter");
				}
			}
			a.toast = await waitForChangedToast(page, null);
			await page.waitForTimeout(500);
		}
		a.failure = failures[0] ?? null;
		a.reachedServer = serverAnswers.some((u) => u.attempt === attempt);
		a.serverAnswer = a.reachedServer
			? serverAnswers[serverAnswers.length - 1]
			: null;
		page.off("requestfailed", onFailed);
		page.off("response", onResp);
		await context.close();
		return a;
	};
	record.attempts = [];
	let reachedServer = false;
	for (let attempt = 1; attempt <= 2 && !reachedServer; attempt++) {
		const a = await runAttempt(attempt);
		reachedServer = a.reachedServer;
		record.attempts.push(a);
	}
	fs.unlinkSync(tmp);
	const last = record.attempts[record.attempts.length - 1];
	record.buttonReached = record.attempts.some((a) => a.buttonReached);
	record.chooserOpened = record.attempts.some((a) => a.chooserOpened);
	record.confirmDialogReached = record.attempts.some((a) => a.confirmDialogReached);
	record.confirmOkReached = record.attempts.some((a) => a.confirmOkReached);
	record.toast = last.toast ?? null;
	record.failure = last.failure ?? null;
	record.serverAnswers = serverAnswers;
	record.keyboardPathComplete = record.attempts.some(
		(a) => a.buttonReached && a.chooserOpened && a.confirmOkReached && a.reachedServer,
	);
	record.installCompleted = serverAnswers.some((u) => u.body?.success === true);
	fs.writeFileSync(
		path.join(EVIDENCE, "job-extension-install.json"),
		JSON.stringify(record, null, 2),
	);
	console.log("[sweep] job extension-install:", JSON.stringify(record));
	return record;
}

/** Keyboard job: the site settings form, saved and read back. */
async function siteSettingsJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/site");
	await page.waitForTimeout(1500);
	const marker = `E2E site ${Date.now().toString(36)}`;
	const record = { job: "keyboard-only site-settings save", marker };
	record.titleFieldReached = (await tabTo(page, { id: "site-title" })) >= 0;
	if (record.titleFieldReached) {
		await typeSelectAll(page, marker);
		const saveStop = await tabTo(page, { action: "saveSiteSettings" });
		record.saveButtonReached = saveStop >= 0;
		if (saveStop >= 0) {
			await page.keyboard.press("Enter");
			record.toast = await waitForChangedToast(page, null);
		}
	}
	// Hard proof: the site endpoint carries the new title.
	const proof = await page.evaluate(async () => {
		const r = await fetch("/api/site.php");
		const j = await r.json().catch(() => null);
		return { status: r.status, title: j?.data?.site?.title ?? null };
	});
	record.persistedViaSiteApi = proof.title === marker;
	if (!record.persistedViaSiteApi) record.proof = proof;
	fs.writeFileSync(
		path.join(EVIDENCE, "job-site-settings.json"),
		JSON.stringify(record, null, 2),
	);
	console.log("[sweep] job site-settings:", JSON.stringify(record));
	await context.close();
	return record;
}

/**
 * Keyboard job: change-password completes keyboard-only (the form's labels
 * were already associated; the submit listener is CSP-safe). The proof is an
 * API login with the new password; the job then reverts the account through
 * the API and proves the seed password authenticates again — it leaves the
 * account as it found it.
 */
async function changePasswordJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/change-password");
	await page.waitForTimeout(1500);
	const current = USERS.admin.password;
	const next = `Q52!rv${Date.now().toString(36)}A`;
	const record = { job: "keyboard-only change-password", steps: {} };
	const loginProof = (pw) =>
		page.evaluate(
			async ([u, p]) => {
				try {
					const res = await window.api.post(window.api.path("/api/login.php"), {
						username: u,
						password: p,
					});
					return res?.success === true;
				} catch (err) {
					return { error: err.message };
				}
			},
			[USERS.admin.username, pw],
		);
	record.steps.currentReached =
		(await tabTo(page, { id: "current-password" })) >= 0;
	if (record.steps.currentReached) {
		await typeSelectAll(page, current);
		await page.keyboard.press("Tab");
		record.steps.newReached = (await page.evaluate(FOCUS_INFO)).id === "new-password";
		await typeSelectAll(page, next);
		await page.keyboard.press("Tab");
		record.steps.confirmReached =
			(await page.evaluate(FOCUS_INFO)).id === "confirm-password";
		await typeSelectAll(page, next);
		// The form's submit button follows the confirm field — Enter in a
		// field of a form with a submit button submits implicitly.
		await page.keyboard.press("Enter");
		record.steps.toast = await waitForChangedToast(page, null);
	}
	record.steps.verifiedViaLoginApi = await loginProof(next);
	record.steps.revertedViaApi = await page.evaluate(async ([p, orig]) => {
		try {
			const res = await window.api.post(window.api.path("/api/users/change-password.php"), {
				currentPassword: p,
				newPassword: orig,
				confirmPassword: orig,
			});
			return res?.success === true;
		} catch (err) {
			return { error: err.message };
		}
	}, [next, current]);
	record.steps.originalVerifiedAgain = await loginProof(current);
	// Auth::changePassword regenerates the session ID server-side, so the saved
	// admin storageState carries a dead cookie — every consumer that opens a
	// fresh context from it (the updates job, the final screens section) would
	// land on the login screen (measured 2026-12-12: waitForApp timed out
	// there). Refresh the state from this context: its cookie jar holds the
	// current, valid session (the revert ran through it). No login is spent.
	await context.storageState({ path: cfg.stateFor("admin") });
	record.complete =
		record.steps.currentReached &&
		record.steps.newReached &&
		record.steps.confirmReached &&
		record.steps.verifiedViaLoginApi === true &&
		record.steps.revertedViaApi === true &&
		record.steps.originalVerifiedAgain === true;
	fs.writeFileSync(
		path.join(EVIDENCE, "job-change-password.json"),
		JSON.stringify(record, null, 2),
	);
	console.log("[sweep] job change-password:", JSON.stringify(record));
	await context.close();
	return record;
}

/**
 * Keyboard job: the updates page. The check runs on route load and its
 * result depends on outbound network (the container may not have it) — the
 * honest scope: the route is reachable from the keyboard (the sidebar link,
 * walked by href), the check activates, and the status card renders a result
 * (success, stale-warning or error alert). What rendered is recorded, not
 * assumed; a timeout is recorded as a timeout.
 */
async function updatesJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/dashboard");
	await page.waitForTimeout(800);
	const record = { job: "keyboard-only updates route + check result" };
	record.navLinkReached = (await tabTo(page, { href: "#/updates" }, 60)) >= 0;
	if (record.navLinkReached) {
		await page.keyboard.press("Enter");
		await page.waitForTimeout(1000);
		record.routeLoaded = await page.evaluate(() => location.hash === "#/updates");
		// Every result state renders an alert inside #update-status: success
		// (update available / up to date), warning (stale) or error (the check
		// failed — a network refusal is a result too, and is recorded as one).
		await page
			.waitForSelector("#update-status .alert-success, #update-status .alert-warning, #update-status .alert-error", {
				timeout: 20000,
			})
			.catch(() => {});
		record.statusRendered = await page.evaluate(() => {
			const el = document.getElementById("update-status");
			const text = (el?.textContent || "").replace(/\s+/g, " ").trim();
			return {
				alert: el?.querySelector(".alert")?.className || null,
				text: text.slice(0, 160),
				channelInfoLoaded: typeof window.updateChannelInfo !== "undefined",
			};
		});
		record.resultRendered = !!record.statusRendered?.alert;
	}
	record.complete = record.navLinkReached && record.routeLoaded && record.resultRendered;
	fs.writeFileSync(path.join(EVIDENCE, "job-updates.json"), JSON.stringify(record, null, 2));
	console.log("[sweep] job updates:", JSON.stringify(record));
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

// ── Wave C: one dialog-contract job per dialog class (QUALITY-52 subtask 4) ──
//
// QUALITY-46 proved the focus trap by construction — a probe on the confirm
// dialog and the code that built it. This wave proves each dialog class
// individually: focus enters, Tab cycles inside, Escape closes, focus returns
// to the opener. Each job opens its dialog through a keyboard-reached trigger;
// the ones whose completion re-renders the list record where focus lands after
// the result (the opener may be gone — measured, not assumed).

/** Does the persistent dialog carry .is-hidden right now? (waitForSelector
 * waits for VISIBLE by default — an .is-hidden dialog never becomes visible,
 * so the class check has to be a class check. Measured 2026-12-12.) */
async function dialogHidden(page, id) {
	return page.evaluate(
		(el) => document.getElementById(el)?.classList.contains("is-hidden") === true,
		id,
	);
}

/** Provision a throwaway collection through the panel's API client. */
async function provisionCollection(page, name) {
	return page.evaluate(async (n) => {
		try {
			const created = await window.api.post(
				window.api.path("/api/collections/create.php"),
				{ name: n, title: "E2E Dialog Job", fields: "title" },
			);
			return { ok: created?.success !== false };
		} catch (err) {
			return { error: err.message };
		}
	}, name);
}

/** Delete a collection through the API (job teardown). "Already gone" is
 * success — the typeconfirm job's own completion deletes its collection. */
async function teardownCollection(page, name) {
	if (!(await collectionInList(page, name))) return true;
	return page
		.evaluate(async (n) => {
			try {
				await window.api.post(window.api.path("/api/collections/delete.php"), {
					name: n,
				});
				return true;
			} catch {
				return false;
			}
		}, name)
		.catch(() => false);
}

/** Does the collection exist in the API's list right now? */
async function collectionInList(page, name) {
	return page.evaluate(async (n) => {
		const r = await fetch("/api/collections/index.php");
		const j = await r.json().catch(() => null);
		const list = j?.data?.collections ?? j?.collections ?? [];
		return list.some((c) => (c.name ?? c) === n);
	}, name);
}

/**
 * Job: the confirm dialog's contract — focus in, Tab trap, Escape, focus
 * return. Trigger: the entry list's Delete button (deleteEntry → showConfirm).
 * The dialog is CANCELLED with Escape, so the entry survives: the job records
 * that too (a cancelled dialog must have no side effect).
 */
async function dialogConfirmJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/dashboard");
	const name = `e2edlgcf${Date.now().toString(36)}`;
	const record = { job: "dialog confirm — trap/Escape/focus-return", collection: name };
	record.provisioned = await provisionCollection(page, name);
	await page.evaluate(async (n) => {
		await window.api.post(window.api.path("/api/entries/create.php"), {
			collection: n,
			title: "dialog confirm probe",
		});
	}, name);
	await panel.goto(page, `#/collections/${encodeURIComponent(name)}`);
	await page.waitForTimeout(1500);
	record.deleteButtonReached = (await tabTo(page, { action: "deleteEntry" })) >= 0;
	if (record.deleteButtonReached) {
		await page.keyboard.press("Enter");
		record.dialogOpened = await page
			.waitForSelector("#confirm-dialog:not(.is-hidden)", { timeout: 3000 })
			.then(() => true)
			.catch(() => false);
		if (record.dialogOpened) {
			record.focusOnCancel =
				(await page.evaluate(FOCUS_INFO)).id === "confirm-cancel";
			record.tabTrap = await walkTabInside(page, "#confirm-dialog", 6);
			await page.keyboard.press("Escape");
			record.closedByEscape = await dialogHidden(page, "confirm-dialog");
			record.focusReturnedToTrigger =
				(await page.evaluate(FOCUS_INFO)).action === "deleteEntry";
		}
		record.entrySurvivesCancel = await entryInList(
			page,
			name,
			await page.evaluate(async (n) => {
				const r = await fetch(`/api/entries/index.php?collection=${n}`);
				const j = await r.json().catch(() => null);
				return (j?.data?.entries || [])[0]?.id ?? null;
			}, name),
		);
	}
	record.teardown = await teardownCollection(page, name);
	fs.writeFileSync(
		path.join(EVIDENCE, "job-dialog-confirm.json"),
		JSON.stringify(record, null, 2),
	);
	console.log("[sweep] job dialog-confirm:", JSON.stringify(record));
	await context.close();
	return record;
}

/**
 * Job: the prompt dialog's contract, both paths. Trigger: the collections
 * screen's Duplicate button (duplicateCollection → showPrompt, default value
 * "<name>-copy"). First pass: Escape cancels — no duplicate, focus returns.
 * Second pass: type a name, Enter — the duplicate exists (API read-back);
 * where focus lands after the re-render is recorded, not assumed.
 */
async function dialogPromptJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/dashboard");
	const name = `e2edlgpr${Date.now().toString(36)}`;
	const copyName = `${name}-copy`;
	const record = { job: "dialog prompt — trap/Escape/focus-return", collection: name };
	record.provisioned = await provisionCollection(page, name);
	await panel.goto(page, "#/collections");
	await page.waitForTimeout(1500);
	record.triggerReached =
		(await tabTo(page, { action: "duplicateCollection", params: name })) >= 0;
	if (record.triggerReached) {
		await page.keyboard.press("Enter");
		record.dialogOpened = await page
			.waitForSelector("#prompt-dialog:not(.is-hidden)", { timeout: 3000 })
			.then(() => true)
			.catch(() => false);
		if (record.dialogOpened) {
			record.focusOnInput =
				(await page.evaluate(FOCUS_INFO)).id === "prompt-input";
			record.defaultValue = await page
				.inputValue("#prompt-input")
				.catch(() => null);
			record.tabTrap = await walkTabInside(page, "#prompt-dialog", 5);
			await page.keyboard.press("Escape");
			record.closedByEscape = await dialogHidden(page, "prompt-dialog");
			record.focusReturnedToTrigger =
				(await page.evaluate(FOCUS_INFO)).action === "duplicateCollection";
			record.cancelMadeNoDuplicate = !(await collectionInList(page, copyName));
		}
		// Completion pass: the value must arrive.
		record.triggerReached2 =
			(await tabTo(page, { action: "duplicateCollection", params: name })) >= 0;
		if (record.triggerReached2) {
			await page.keyboard.press("Enter");
			await page
				.waitForSelector("#prompt-dialog:not(.is-hidden)", { timeout: 3000 })
				.catch(() => {});
			await typeSelectAll(page, copyName);
			await page.keyboard.press("Enter");
			await page.waitForTimeout(1200);
			record.duplicateCreated = await collectionInList(page, copyName);
			record.focusAfterCompletion = await page.evaluate(FOCUS_INFO);
		}
	}
	record.teardown = await teardownCollection(page, name);
	await teardownCollection(page, copyName);
	fs.writeFileSync(
		path.join(EVIDENCE, "job-dialog-prompt.json"),
		JSON.stringify(record, null, 2),
	);
	console.log("[sweep] job dialog-prompt:", JSON.stringify(record));
	await context.close();
	return record;
}

/**
 * Job: the typeconfirm dialog's contract and its name gate. Trigger: the
 * collections screen's Delete button on the throwaway collection (delete-
 * Collection → showTypeConfirm). Proof chain: focus on the input, OK disabled,
 * a wrong name keeps it disabled, the exact name enables it, Tab stays inside,
 * Enter deletes — API read-back — and where focus lands after the list
 * re-renders (the opener is gone by then) is recorded.
 */
async function dialogTypeConfirmJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/dashboard");
	const name = `e2edlgty${Date.now().toString(36)}`;
	const record = { job: "dialog typeconfirm — trap/Escape/focus-return", collection: name };
	record.provisioned = await provisionCollection(page, name);
	await panel.goto(page, "#/collections");
	await page.waitForTimeout(1500);
	record.triggerReached =
		(await tabTo(page, { action: "deleteCollection", params: name })) >= 0;
	if (record.triggerReached) {
		await page.keyboard.press("Enter");
		record.dialogOpened = await page
			.waitForSelector("#typeconfirm-dialog:not(.is-hidden)", { timeout: 3000 })
			.then(() => true)
			.catch(() => false);
		if (record.dialogOpened) {
			record.focusOnInput =
				(await page.evaluate(FOCUS_INFO)).id === "typeconfirm-input";
			record.okDisabledInitially = await page
				.evaluate(() => document.getElementById("typeconfirm-ok")?.disabled === true);
			await typeSelectAll(page, "wrong name");
			record.okStaysDisabledOnMismatch = await page
				.evaluate(() => document.getElementById("typeconfirm-ok")?.disabled === true);
			await typeSelectAll(page, name);
			record.okEnabledOnMatch = await page
				.evaluate(() => document.getElementById("typeconfirm-ok")?.disabled === false);
			record.tabTrap = await walkTabInside(page, "#typeconfirm-dialog", 5);
			await page.keyboard.press("Enter");
			record.closedByEnter = await dialogHidden(page, "typeconfirm-dialog");
			await page.waitForTimeout(1000);
			record.collectionDeleted = !(await collectionInList(page, name));
			record.focusAfterCompletion = await page.evaluate(FOCUS_INFO);
		}
	}
	record.teardown = await teardownCollection(page, name);
	fs.writeFileSync(
		path.join(EVIDENCE, "job-dialog-typeconfirm.json"),
		JSON.stringify(record, null, 2),
	);
	console.log("[sweep] job dialog-typeconfirm:", JSON.stringify(record));
	await context.close();
	return record;
}

/**
 * Job: the shortcuts modal's contract. Trigger: the "?" key (the only
 * keyboard entry it has). Proof chain: the modal opens, focus enters, Tab
 * cycles inside, Escape closes, focus lands somewhere honest (the opener was
 * the document body — recorded, not assumed).
 */
async function dialogShortcutsJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/dashboard");
	await page.waitForTimeout(1500);
	const record = { job: "dialog shortcuts — trap/Escape/focus-return" };
	await page.keyboard.press("?");
	record.modalOpened = await page
		.waitForSelector("#shortcuts-modal", { timeout: 3000 })
		.then(() => true)
		.catch(() => false);
	if (record.modalOpened) {
		record.focusInsideModal = await page.evaluate(() => {
			const el = document.activeElement;
			return !!el?.closest?.("#shortcuts-modal");
		});
		record.tabTrap = await walkTabInside(page, "#shortcuts-modal", 5);
		await page.keyboard.press("Escape");
		record.closedByEscape =
			(await page.locator("#shortcuts-modal").count()) === 0;
		record.focusAfterClose = await page.evaluate(FOCUS_INFO);
	}
	fs.writeFileSync(
		path.join(EVIDENCE, "job-dialog-shortcuts.json"),
		JSON.stringify(record, null, 2),
	);
	console.log("[sweep] job dialog-shortcuts:", JSON.stringify(record));
	await context.close();
	return record;
}

/**
 * Job: the block picker's contract. Trigger: the entry editor's add-block
 * button (showBlockPickerAt). The picker is built with DOM methods and owns a
 * document-level Tab/Escape handler; the job proves it: focus enters the
 * search field, Tab cycles inside, Escape closes, focus returns to the opener.
 */
async function dialogBlockPickerJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/dashboard");
	const name = `e2edlgpk${Date.now().toString(36)}`;
	const record = { job: "dialog block picker — trap/Escape/focus-return", collection: name };
	record.provisioned = await page.evaluate(async (n) => {
		try {
			const created = await window.api.post(
				window.api.path("/api/collections/create.php"),
				{ name: n, title: "E2E Dialog Picker", fields: "title" },
			);
			const bp = await window.api.get(window.api.path("/api/blueprints/show.php"), {
				collection: n,
			});
			const fields = {
				...(bp?.data?.fields || {}),
				blocks: { type: "blocks", label: "Blocks" },
			};
			await window.api.post(window.api.path("/api/blueprints/update.php"), {
				collection: n,
				blueprint: JSON.stringify({ fields }),
			});
			const entry = await window.api.post(
				window.api.path("/api/entries/create.php"),
				{
					collection: n,
					title: "dialog picker probe",
					blocks: JSON.stringify([
						{ id: "b1", type: "text", content: "picker probe one" },
						{ id: "b2", type: "text", content: "picker probe two" },
					]),
				},
			);
			const list = await window.api.get(window.api.path("/api/entries/index.php"), {
				collection: n,
			});
			const row = (list?.data?.entries || [])[0];
			return {
				created: created?.success !== false,
				entry: entry?.success !== false,
				entryId: row?.id ?? null,
			};
		} catch (err) {
			return { error: err.message };
		}
	}, name);
	if (!record.provisioned?.entryId) {
		record.failed = "provisioning";
	} else {
		await panel.goto(
			page,
			`#/collections/${encodeURIComponent(name)}/entries/${encodeURIComponent(record.provisioned.entryId)}`,
		);
		await page.waitForTimeout(1800);
		record.triggerReached =
			(await tabTo(page, { action: "showBlockPickerAt" })) >= 0;
		if (record.triggerReached) {
			await page.keyboard.press("Enter");
			record.pickerOpened = await page
				.waitForSelector("#block-picker-modal", { timeout: 3000 })
				.then(() => true)
				.catch(() => false);
			if (record.pickerOpened) {
				record.focusOnSearch =
					(await page.evaluate(FOCUS_INFO)).id === "block-picker-search";
				record.tabTrap = await walkTabInside(page, "#block-picker-modal", 6);
				await page.keyboard.press("Escape");
				record.closedByEscape =
					(await page.locator("#block-picker-modal").count()) === 0;
				record.focusReturnedToTrigger =
					(await page.evaluate(FOCUS_INFO)).action === "showBlockPickerAt";
			}
		}
	}
	record.teardown = await teardownCollection(page, name);
	fs.writeFileSync(
		path.join(EVIDENCE, "job-dialog-block-picker.json"),
		JSON.stringify(record, null, 2),
	);
	console.log("[sweep] job dialog-block-picker:", JSON.stringify(record));
	await context.close();
	return record;
}

/**
 * Job: the media (lightbox) dialog's contract. Trigger: a thumbnail button →
 * Enter (openImageLightbox). Wave B proved focus-in (close button), arrow
 * stepping and Escape + focus return; this job adds the missing member of the
 * contract: Tab cycles inside the viewer instead of walking out to the page
 * behind it.
 */
async function dialogMediaJob(browser) {
	const { context, page } = await panel.openAs(browser, "admin");
	await panel.goto(page, "#/dashboard");
	const stamp = Date.now().toString(36);
	const record = { job: "dialog media — trap/Escape/focus-return" };
	record.provisioned = await page.evaluate(async (s) => {
		const out = [];
		for (const name of [`e2e-dm-${s}-a.svg`, `e2e-dm-${s}-b.svg`]) {
			const fd = new FormData();
			fd.append(
				"file",
				new Blob(
					['<svg xmlns="http://www.w3.org/2000/svg" width="4" height="4"><rect width="4" height="4" fill="#0ea5e9"/></svg>'],
					{ type: "image/svg+xml" },
				),
				name,
			);
			try {
				const res = await window.api.request(window.api.path("/api/files/upload.php"), {
					method: "POST",
					body: fd,
				});
				out.push({ name, ok: res?.success !== false });
			} catch (err) {
				out.push({ name, error: err.message });
			}
		}
		return out;
	}, stamp);
	await panel.goto(page, "#/files");
	await page.waitForTimeout(1500);
	record.thumbnailReached = (await tabTo(page, { action: "openImageLightbox" })) >= 0;
	if (record.thumbnailReached) {
		await page.keyboard.press("Enter");
		record.viewerOpened = await page
			.waitForSelector("#image-lightbox", { timeout: 3000 })
			.then(() => true)
			.catch(() => false);
		if (record.viewerOpened) {
			record.focusOnCloseButton = await page.evaluate(
				() => document.activeElement?.classList?.contains("lightbox-close") === true,
			);
			record.tabTrap = await walkTabInside(page, "#image-lightbox", 6);
			await page.keyboard.press("Escape");
			record.closedByEscape =
				(await page.locator("#image-lightbox").count()) === 0;
			record.focusReturnedToTrigger =
				(await page.evaluate(FOCUS_INFO)).action === "openImageLightbox";
		}
	}
	fs.writeFileSync(
		path.join(EVIDENCE, "job-dialog-media.json"),
		JSON.stringify(record, null, 2),
	);
	console.log("[sweep] job dialog-media:", JSON.stringify(record));
	await context.close();
	return record;
}

async function main() {
	fs.mkdirSync(EVIDENCE, { recursive: true });
	let child = null;
	let browser = null;
	const summary = { screens: [], jobs: {}, dialog: null };
	// The teardown and the summary write live in the finally: a FATAL must not
	// leave the server running on the port. Measured 2026-12-12 — an orphaned
	// server from a FATALed run answered every later build's probe (the
	// instance directory is recreated under the same path, so the token
	// matched) and was silently adopted; its stale compiled config.php then
	// made every read-back after a write come back old.
	try {
		if (!process.env.E2E_REUSE) {
			({ child } = await build());
			await ensureSessions();
			await seedContent("admin");
			resetRateLimits();
		}
		browser = await chromium.launch({
			args: ["--no-sandbox", "--disable-dev-shm-usage"],
		});

		summary.jobs.login = await loginKeyboardJob(browser);

		// A11Y_JOBS_ONLY=1 skips the screen measurements and the dialog probe and
		// runs the jobs alone — the fast loop for debugging a job's completion
		// proof without paying for the full 21-screen sweep each cycle.
		if (!process.env.A11Y_JOBS_ONLY) {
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
		}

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

		// Wave A jobs (QUALITY-52 subtask 2): the editor screens' completion
		// proofs — each keyboard-only and verified by reading the result back
		// through an API. The blueprint job relabels a field, so it runs after
		// the entry jobs, which assert on entry content, not labels.
		const waveA = await discoverWaveATargets(browser);
		if (waveA.pageSlug) {
			summary.jobs.pageEditSave = await pageEditSaveJob(
				browser,
				waveA.pageSlug,
				"Keyboard job page marker",
			);
		}
		if (waveA.collection) {
			summary.jobs.blueprintEdit = await blueprintEditJob(
				browser,
				waveA.collection,
				"Keyboard job field label",
			);
		}
		summary.jobs.globalsEditSave = await globalsEditSaveJob(
			browser,
			"Keyboard job globals marker",
		);
		summary.jobs.pageTranslation = await pageTranslationJob(browser);

		// Wave B jobs (QUALITY-52 subtask 3): the operations screens' completion
		// proofs — file upload, block reorder + picker, lightbox, user create,
		// API-token create, extension install path, site settings, change
		// password, updates. Each keyboard-only, each read back through an API;
		// the ones that touch shared state (change-password) revert themselves.
		// The order is safe as listed because change-password refreshes the
		// saved session state — its server-side session_regenerate_id would
		// otherwise leave every later consumer on the login screen.
		summary.jobs.fileUpload = await fileUploadJob(browser);
		summary.jobs.blockReorderPicker = await blockReorderPickerJob(browser);
		summary.jobs.lightbox = await lightboxJob(browser);
		summary.jobs.userCreate = await userCreateJob(browser);
		summary.jobs.apiTokenCreate = await apiTokenCreateJob(browser);
		summary.jobs.extensionInstall = await extensionInstallJob(browser);
		summary.jobs.siteSettings = await siteSettingsJob(browser);
		summary.jobs.changePassword = await changePasswordJob(browser);
		summary.jobs.updates = await updatesJob(browser);

		// Wave C jobs (QUALITY-52 subtask 4): one dialog-contract proof per
		// dialog class — confirm, prompt, typeconfirm, shortcuts, block picker,
		// media. Each opens its dialog through a keyboard-reached trigger and
		// proves focus-in / Tab trap / Escape / focus return, replacing
		// QUALITY-46's by-construction step. The throwaway collections each job
		// provisions are torn down through the API.
		summary.jobs.dialogConfirm = await dialogConfirmJob(browser);
		summary.jobs.dialogPrompt = await dialogPromptJob(browser);
		summary.jobs.dialogTypeConfirm = await dialogTypeConfirmJob(browser);
		summary.jobs.dialogShortcuts = await dialogShortcutsJob(browser);
		summary.jobs.dialogBlockPicker = await dialogBlockPickerJob(browser);
		summary.jobs.dialogMedia = await dialogMediaJob(browser);

		if (!process.env.A11Y_JOBS_ONLY) {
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
		}
	} finally {
		if (browser) await browser.close().catch(() => {});
		fs.writeFileSync(
			path.join(EVIDENCE, "summary.json"),
			JSON.stringify(summary, null, 2),
		);
		if (child) teardown(child);
	}
	console.log(`[sweep] evidence: ${EVIDENCE}`);
}

main().catch((err) => {
	console.error("[sweep] FATAL:", err);
	process.exit(1);
});
