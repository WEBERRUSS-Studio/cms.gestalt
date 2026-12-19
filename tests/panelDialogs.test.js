/**
 * GODFILE-17 PR A — the dialogs module (issue #105).
 *
 * The confirmation-dialog region moved verbatim out of app.js (region
 * 9 013-9 258) to panel/js/components/dialogs.js: trapDialogFocus + trapTab
 * (the QUALITY-46 F2/F3 focus trap) and showConfirm / showPrompt /
 * showTypeConfirm. This spec is the row's AC-3 net: the seam pins (the move,
 * the two app.js call sites, the one new global row) and the behaviour —
 * the dialogs and the trap evaluated for real in jsdom. The module is a
 * classic-script IIFE (no ESM syntax), so require() executes it exactly as
 * the components glob does.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const dialogsSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "dialogs.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const keyboardSource = fs.readFileSync(
	path.join(PANEL_JS, "keyboardShortcuts.js"),
	"utf8",
);

describe("dialogs.js — the module seam (GODFILE-17 PR A)", () => {
	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("function trapDialogFocus");
		expect(appSource).not.toContain("function trapTab");
		expect(appSource).not.toContain("window.showConfirm =");
		expect(appSource).not.toContain("window.showPrompt =");
		expect(appSource).not.toContain("window.showTypeConfirm =");
		expect(appSource).not.toContain("── Confirmation Dialog ──");
	});

	test("the two trap call sites stay byte-identical", () => {
		// Resolved through window.trapDialogFocus at call time — the lightbox
		// and the shortcuts modal open long after the components glob ran.
		// GODFILE-22 stage 2 (issue #158): the shortcuts modal moved to
		// keyboardShortcuts.js. GODFILE-22 stage 3 (issue #169): the
		// lightbox site moved to components/imageLightbox.js — the scan
		// follows the code, the rule does not move.
		const lightboxSource = fs.readFileSync(
			path.join(PANEL_JS, "components", "imageLightbox.js"),
			"utf8",
		);
		expect(lightboxSource).toContain(
			"if (overlay) lightboxTrapRelease = trapDialogFocus(overlay, closeLightbox);",
		);
		expect(keyboardSource).toContain(
			"const releaseTrap = trapDialogFocus(modal, cleanup);",
		);
	});

	test("the module assigns the existing globals + the one new export row", () => {
		expect(dialogsSource).toContain("window.showConfirm =");
		expect(dialogsSource).toContain("window.showPrompt =");
		expect(dialogsSource).toContain("window.showTypeConfirm =");
		// The export seam (pre-declared in issue #105): the trap crosses the
		// file boundary. trapTab has no external caller — it stays private.
		expect(dialogsSource).toContain(
			"window.trapDialogFocus = trapDialogFocus;",
		);
		expect(dialogsSource).not.toContain("window.trapTab");
		// The module owns no state — QUALITY-18: state stays in store.js.
		expect(dialogsSource).not.toContain("scheduleAutosave");
		expect(dialogsSource).not.toContain("registerAction");
	});

	test("the components glob wires it (index.php AC 3)", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

// The module under test — required once, exactly as the browser loads it.
require("../panel/js/components/dialogs.js");

// tests/setup.js mocks document.getElementById to null and document.
// addEventListener to a DOMContentLoaded-only stub (the API-mock harness);
// the dialog fixtures need the real DOM — the house restoration, the shape
// panelDataI18nAfterRender's useRealDom carries, extended for the trap: it
// registers its keydown listener on document (capture phase).
function useRealDom() {
	const proto = Object.getPrototypeOf(document);
	global.document.getElementById = (id) =>
		proto.getElementById.call(document, id);
	global.document.querySelectorAll = (sel) =>
		proto.querySelectorAll.call(document, sel);
	global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
	global.document.addEventListener = proto.addEventListener.bind(document);
	global.document.removeEventListener = proto.removeEventListener.bind(document);
}

const i18n = {
	t: (key, params) => (params ? `${key}${JSON.stringify(params)}` : `t:${key}`),
};

function dialogFixture(id, inner) {
	document.body.innerHTML =
		`<div id="${id}" class="overlay is-hidden"><div class="dialog">` +
		`${inner}</div></div>` +
		'<button id="trigger" type="button">trigger</button>';
	document.getElementById("trigger").focus();
}

const CONFIRM = (id) =>
	dialogFixture(
		id,
		`<h2 id="${id.slice(0, -7)}-title"></h2><p id="${id.slice(0, -7)}-message"></p>` +
			`<button id="${id.slice(0, -7)}-cancel" type="button">Cancel</button>` +
			`<button id="${id.slice(0, -7)}-ok" type="button">OK</button>`,
	);

const esc = (key, target, init) =>
	target.dispatchEvent(
		new KeyboardEvent("keydown", {
			key,
			bubbles: true,
			cancelable: true,
			...init,
		}),
	);

beforeEach(() => {
	useRealDom();
	global.i18n = i18n;
});

describe("showConfirm — evaluated for real", () => {
	test("the missing-dialog guard resolves false instead of throwing", async () => {
		document.body.innerHTML = "";
		await expect(window.showConfirm("m")).resolves.toBe(false);
	});

	test("OK resolves true; the chrome carries message + i18n title; cleanup restores", async () => {
		CONFIRM("confirm-dialog");
		const p = window.showConfirm("Delete it?");
		const dialog = document.getElementById("confirm-dialog");
		expect(dialog.classList.contains("is-hidden")).toBe(false);
		expect(document.getElementById("confirm-title").textContent).toBe(
			"t:confirm-title",
		);
		expect(document.getElementById("confirm-message").textContent).toBe(
			"Delete it?",
		);
		expect(document.activeElement).toBe(
			document.getElementById("confirm-cancel"),
		);
		document.getElementById("confirm-ok").click();
		await expect(p).resolves.toBe(true);
		expect(dialog.classList.contains("is-hidden")).toBe(true);
		expect(document.activeElement).toBe(document.getElementById("trigger"));
	});

	test("cancel, Escape and the overlay click all resolve false", async () => {
		CONFIRM("confirm-dialog");
		const cancel = window.showConfirm("m");
		document.getElementById("confirm-cancel").click();
		await expect(cancel).resolves.toBe(false);

		const escaped = window.showConfirm("m");
		esc("Escape", document.getElementById("confirm-ok"));
		await expect(escaped).resolves.toBe(false);

		const overlay = window.showConfirm("m");
		document
			.getElementById("confirm-dialog")
			.dispatchEvent(new MouseEvent("click", { bubbles: true }));
		await expect(overlay).resolves.toBe(false);
	});
});

describe("showConfirm — the enrichment slot (EDT-10)", () => {
	// EDT-10: the entry restore confirm fired ≤2 silent fetches before its
	// dialog. The fix gives showConfirm an optional third argument — an
	// enrichment function whose suffix lands in the open dialog when it
	// resolves. Default undefined: every existing caller keeps today's
	// behaviour byte-for-byte.

	const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

	test("the dialog opens on the standing sentence; a resolving enrichment updates in place", async () => {
		CONFIRM("confirm-dialog");
		let resolveEnrich;
		const p = window.showConfirm("Standing.", undefined, () => {
			return new Promise((resolve) => {
				resolveEnrich = resolve;
			});
		});
		// The dialog is up before the enrichment resolves — that is the fix.
		expect(document.getElementById("confirm-message").textContent).toBe(
			"Standing.",
		);
		await flush(); // the enrichment has been invoked; its promise hangs
		resolveEnrich("The restore undoes: title.");
		await flush();
		expect(document.getElementById("confirm-message").textContent).toBe(
			"Standing. The restore undoes: title.",
		);
		document.getElementById("confirm-ok").click();
		await expect(p).resolves.toBe(true);
	});

	test("a late enrichment after the dialog closed is dropped", async () => {
		CONFIRM("confirm-dialog");
		let resolveEnrich;
		const p = window.showConfirm("Standing.", undefined, () => {
			return new Promise((resolve) => {
				resolveEnrich = resolve;
			});
		});
		document.getElementById("confirm-cancel").click();
		await expect(p).resolves.toBe(false);
		await flush(); // the enrichment has been invoked; the dialog is closed
		resolveEnrich(" late.");
		await flush();
		expect(document.getElementById("confirm-message").textContent).toBe(
			"Standing.",
		);
	});

	test("a late enrichment cannot overwrite a reopened confirmation", async () => {
		CONFIRM("confirm-dialog");
		let resolveFirst;
		let resolveSecond;
		const first = window.showConfirm("First.", undefined, () => {
			return new Promise((resolve) => {
				resolveFirst = resolve;
			});
		});
		await flush();
		document.getElementById("confirm-cancel").click();
		await expect(first).resolves.toBe(false);

		const second = window.showConfirm("Second.", undefined, () => {
			return new Promise((resolve) => {
				resolveSecond = resolve;
			});
		});
		await flush();
		resolveFirst(" first late");
		await flush();
		expect(document.getElementById("confirm-message").textContent).toBe(
			"Second.",
		);

		resolveSecond("second detail");
		await flush();
		expect(document.getElementById("confirm-message").textContent).toBe(
			"Second. second detail",
		);
		document.getElementById("confirm-cancel").click();
		await expect(second).resolves.toBe(false);
	});

	test("rapid cancel and reopen also invalidates the previous enrichment", async () => {
		CONFIRM("confirm-dialog");
		let resolveFirst;
		let resolveSecond;
		const first = window.showConfirm("First.", undefined, () => {
			return new Promise((resolve) => {
				resolveFirst = resolve;
			});
		});
		await flush();
		document.getElementById("confirm-cancel").click();

		const second = window.showConfirm("Second.", undefined, () => {
			return new Promise((resolve) => {
				resolveSecond = resolve;
			});
		});
		await flush();
		resolveFirst(" first late");
		await flush();
		expect(document.getElementById("confirm-message").textContent).toBe(
			"Second.",
		);

		resolveSecond("second detail");
		await flush();
		expect(document.getElementById("confirm-message").textContent).toBe(
			"Second. second detail",
		);
		document.getElementById("confirm-cancel").click();
		await expect(first).resolves.toBe(false);
		await expect(second).resolves.toBe(false);
	});

	test("a failing enrichment keeps the standing sentence (EDT-06's rule)", async () => {
		CONFIRM("confirm-dialog");
		const p = window.showConfirm("Standing.", undefined, () =>
			Promise.reject(new Error("no network")),
		);
		await flush();
		expect(document.getElementById("confirm-message").textContent).toBe(
			"Standing.",
		);
		document.getElementById("confirm-ok").click();
		await expect(p).resolves.toBe(true);
	});

	test("an empty suffix leaves the sentence untouched", async () => {
		CONFIRM("confirm-dialog");
		const p = window.showConfirm("Standing.", undefined, async () => "");
		await flush();
		expect(document.getElementById("confirm-message").textContent).toBe(
			"Standing.",
		);
		document.getElementById("confirm-ok").click();
		await expect(p).resolves.toBe(true);
	});
});

describe("showPrompt — evaluated for real", () => {
	const PROMPT =
		'<h2 id="prompt-title"></h2><p id="prompt-message"></p>' +
		'<input id="prompt-input" type="text">' +
		'<button id="prompt-cancel" type="button">Cancel</button>' +
		'<button id="prompt-ok" type="button">OK</button>';

	test("the guard resolves null; cancel resolves null", async () => {
		document.body.innerHTML = "";
		await expect(window.showPrompt("m")).resolves.toBeNull();

		dialogFixture("prompt-dialog", PROMPT);
		const p = window.showPrompt("m");
		document.getElementById("prompt-cancel").click();
		await expect(p).resolves.toBeNull();
	});

	test("the default value lands in the input; Enter and OK return it", async () => {
		dialogFixture("prompt-dialog", PROMPT);
		const p = window.showPrompt("Name?", "fallback");
		expect(document.getElementById("prompt-input").value).toBe("fallback");
		expect(document.getElementById("prompt-title").textContent).toBe(
			"t:prompt.title",
		);
		const input = document.getElementById("prompt-input");
		input.value = "typed";
		esc("Enter", input);
		await expect(p).resolves.toBe("typed");

		const second = window.showPrompt("Name?");
		document.getElementById("prompt-input").value = "via-ok";
		document.getElementById("prompt-ok").click();
		await expect(second).resolves.toBe("via-ok");
	});
});

describe("showTypeConfirm — evaluated for real", () => {
	const TYPECONFIRM =
		'<h2 id="typeconfirm-title"></h2><p id="typeconfirm-message"></p>' +
		'<p id="typeconfirm-hint"></p><input id="typeconfirm-input" type="text">' +
		'<button id="typeconfirm-cancel" type="button">Cancel</button>' +
		'<button id="typeconfirm-ok" type="button">Delete</button>';

	test("the guard resolves false", async () => {
		document.body.innerHTML = "";
		await expect(window.showTypeConfirm("x", "m")).resolves.toBe(false);
	});

	test("OK stays disabled until the exact name is typed; Enter no-ops before that", async () => {
		dialogFixture("typeconfirm-dialog", TYPECONFIRM);
		const p = window.showTypeConfirm("DELETE", "Sure?");
		const ok = document.getElementById("typeconfirm-ok");
		const input = document.getElementById("typeconfirm-input");
		// The hint carries the i18n params (the name) — measured contract.
		expect(document.getElementById("typeconfirm-hint").textContent).toBe(
			`confirm.type_to_confirm{"name":"DELETE"}`,
		);
		expect(ok.disabled).toBe(true);

		input.value = "DELETE-ish";
		input.dispatchEvent(new Event("input", { bubbles: true }));
		expect(ok.disabled).toBe(true);
		esc("Enter", input); // no-op while the name has not matched
		ok.click(); // the guard behind the disabled button
		// The promise is still pending — neither path resolved.
		let settled = false;
		p.then(() => {
			settled = true;
		});
		await Promise.resolve();
		expect(settled).toBe(false);

		input.value = "DELETE";
		input.dispatchEvent(new Event("input", { bubbles: true }));
		expect(ok.disabled).toBe(false);
		ok.click();
		await expect(p).resolves.toBe(true);
	});
});

describe("trapDialogFocus — the QUALITY-46 trap, evaluated for real", () => {
	let release;

	function trapFixture() {
		document.body.innerHTML =
			'<div id="trap-dialog"><button id="ta" type="button">a</button>' +
			'<button id="tb" type="button">b</button></div>' +
			'<button id="outside" type="button">outside</button>';
		const a = document.getElementById("ta");
		const b = document.getElementById("tb");
		// jsdom has no layout — the visibility filter reads getClientRects;
		// the per-element mock is the house shape for it (QUALITY-46 specs).
		a.getClientRects = () => [{}];
		b.getClientRects = () => [{}];
		return { a, b };
	}

	afterEach(() => {
		if (release) release();
		release = undefined;
	});

	test("Tab wraps at the edges; Shift+Tab wraps back; escaped focus is reclaimed", () => {
		const { a, b } = trapFixture();
		let escaped = false;
		release = window.trapDialogFocus(
			document.getElementById("trap-dialog"),
			() => {
				escaped = true;
			},
		);

		b.focus();
		esc("Tab", b);
		expect(document.activeElement).toBe(a);

		a.focus();
		esc("Tab", a); // forward from first: stays inside, reclaims to first
		expect(document.getElementById("trap-dialog").contains(
			document.activeElement,
		)).toBe(true);

		a.focus();
		esc("Tab", document.getElementById("outside"));
		expect(document.activeElement).toBe(a);
	});

	test("Shift+Tab from the first wraps to the last", () => {
		const { a, b } = trapFixture();
		release = window.trapDialogFocus(
			document.getElementById("trap-dialog"),
			() => {},
		);
		a.focus();
		esc("Tab", a, { shiftKey: true });
		expect(document.activeElement).toBe(b);
	});

	test("Escape cancels once; the release removes the trap", () => {
		const { a } = trapFixture();
		let calls = 0;
		release = window.trapDialogFocus(document.getElementById("trap-dialog"), () => {
			calls++;
		});
		esc("Escape", a);
		expect(calls).toBe(1);
		release();
		release = undefined;
		esc("Escape", a);
		expect(calls).toBe(1);
	});
});