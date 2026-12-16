/**
 * GODFILE-22 stage 1 — the Utilities module (issue #130).
 *
 * The linchpin region of the stage-1 map (387 lines @ 25e5955d) moved
 * verbatim out of app.js into components/utilities.js: escapeHtml, the
 * file-type helpers, setActiveNav, setBreadcrumbs, the toast system, the
 * loading overlay and copyUrl. The region's only app.js closure reference
 * (navLinks) is the one declared resolution; every window publication it
 * owned moves with it. This spec is the cut's net: the seam pins and the
 * behaviour evaluated for real.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "utilities.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");

// tests/setup.js mocks document.getElementById to null; the component
// resolves navLinks at load time and renders into the DOM — the house
// restoration (the passwordChange spec carries the same shape).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);

// The nav links are static markup in panel/index.php — the component
// captures the list at load time, so the DOM carries them BEFORE the
// require and beforeEach never replaces the nodes (only their state).
document.body.innerHTML = `
	<nav>
		<a class="nav-link" data-route="dashboard" href="#/dashboard">Dashboard</a>
		<a class="nav-link" data-route="collections" href="#/collections">Collections</a>
		<a class="nav-link" data-route="change-password" href="#/change-password">Password</a>
	</nav>
	<div id="breadcrumbs"></div>
`;

const registerAction = jest.fn();
// Catalog-aware: known keys get the house "t:" shape, unknown keys come
// back as themselves — the shape a missing translation has, which is what
// fileTypeLabel's fallback branch needs.
const KNOWN_KEYS = new Set([
	"file.type_image",
	"file.type_other",
	"panel.loading",
	"toast.url_copied",
]);
const i18n = {
	t: (key, params) => {
		if (params) return `${key}${JSON.stringify(params)}`;
		return KNOWN_KEYS.has(key) ? `t:${key}` : key;
	},
	// PANELUI-16: formatPanelDateTime resolves the panel locale through
	// getLocale — the stub carries it like the browser's i18n does.
	getLocale: () => "en",
};
const icon = (name, size, opts) =>
	`<svg data-icon="${name}" width="${size}" height="${size}"${opts ? ` class="${opts.class || ""}"` : ""}></svg>`;

global.registerAction = registerAction;
global.window.registerAction = registerAction;
global.i18n = i18n;
global.window.i18n = i18n;
global.icon = icon;
global.window.icon = icon;

require("../panel/js/components/utilities.js");

// The two load-time registrations, captured once.
const registered = Object.fromEntries(registerAction.mock.calls);

beforeEach(() => {
	jest.useFakeTimers();
	// Nav state reset — the same nodes the component captured.
	document.querySelectorAll(".nav-link").forEach((l) => {
		l.classList.remove("active");
		l.removeAttribute("aria-current");
	});
	document.querySelector(".toast-container")?.remove();
	document.querySelector(".loading-overlay")?.remove();
	document.getElementById("toast-live-region")?.remove();
	const crumbs = document.getElementById("breadcrumbs");
	crumbs.innerHTML = "";
	crumbs.hidden = false;
});

afterEach(() => {
	jest.useRealTimers();
});

describe("utilities.js — the module seams (GODFILE-22 stage 1)", () => {
	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("function escapeHtml(str)");
		expect(appSource).not.toContain("function showToast(");
		expect(appSource).not.toContain("window.setBreadcrumbs = function");
		expect(appSource).not.toContain('registerAction("copyUrl", copyUrl);');
		// The component carries the code.
		expect(moduleSource).toContain("function escapeHtml(str)");
		expect(moduleSource).toContain("function showToast(");
		expect(moduleSource).toContain("window.setBreadcrumbs = function");
		expect(moduleSource).toContain('registerAction("copyUrl", copyUrl);');
	});

	test("the declared resolution: navLinks against the same static query", () => {
		expect(moduleSource).toContain('document.querySelectorAll(".nav-link")');
	});

	test("the window publications the region owned move with it", () => {
		for (const name of [
			"escapeHtml",
			"setActiveNav",
			"getFileIcon",
			"getFileTypeCategory",
			"fileTypeLabel",
			"acceptAllows",
			"setBreadcrumbs",
			"showToast",
			"showLoading",
			"hideLoading",
		]) {
			expect(typeof window[name]).toBe("function");
		}
		expect(moduleSource).toContain("window.escapeHtml = escapeHtml;");
		expect(moduleSource).toContain("window.showToast = showToast;");
	});

	test("the two actions register through the registry at load time", () => {
		expect(typeof registered.cancelLoading).toBe("function");
		expect(typeof registered.copyUrl).toBe("function");
	});

	test("stage 2: the file/image src helpers publish and left app.js", () => {
		// GODFILE-22 stage 2 (issue #156): the stage-2 tangle's pure utility
		// move — both functions live in the component now; app.js's callers
		// (the field renderer, the Files area, the lightbox, the image-field
		// preview action) and the two ctx factories resolve through the
		// publications at call time.
		expect(typeof window.fileDisplaySrc).toBe("function");
		expect(typeof window.imagePreviewSrc).toBe("function");
		expect(moduleSource).toContain("window.fileDisplaySrc = fileDisplaySrc;");
		expect(moduleSource).toContain(
			"window.imagePreviewSrc = imagePreviewSrc;",
		);
		expect(appSource).not.toContain("function fileDisplaySrc(");
		expect(appSource).not.toContain("function imagePreviewSrc(");
		// The ctx factories keep injecting them — the bare entries resolve
		// through the publications at ctx-construction time (the escapeHtml
		// precedent, cut 11).
		expect(wiringSource).toContain("fileDisplaySrc,");
		expect(wiringSource).toContain("imagePreviewSrc,");
	});

	test("the components glob wires it", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("escapeHtml + the file-type helpers — evaluated for real", () => {
	test("escapeHtml escapes the five characters", () => {
		expect(window.escapeHtml(`<a href="x">Tom's & "co"</a>`)).toBe(
			"&lt;a href=&quot;x&quot;&gt;Tom&#39;s &amp; &quot;co&quot;&lt;/a&gt;",
		);
	});

	test("getFileIcon maps known extensions and falls back", () => {
		// The helper takes the extension (the callers slice it off the name).
		expect(window.getFileIcon("JPG")).toBe("🖼");
		expect(window.getFileIcon("pdf")).toBe("📄");
		expect(window.getFileIcon("txt")).toBe("📝");
		expect(window.getFileIcon("zip")).toBe("📦");
		expect(window.getFileIcon("mp4")).toBe("🎬");
		expect(window.getFileIcon("mp3")).toBe("🎵");
		expect(window.getFileIcon("bin")).toBe("📄");
		expect(window.getFileIcon("")).toBe("📄");
		expect(window.getFileIcon(null)).toBe("📄");
	});

	test("getFileTypeCategory maps the five categories and the fallback", () => {
		expect(window.getFileTypeCategory("png")).toBe("image");
		expect(window.getFileTypeCategory("pdf")).toBe("document");
		expect(window.getFileTypeCategory("mp4")).toBe("video");
		expect(window.getFileTypeCategory("mp3")).toBe("audio");
		expect(window.getFileTypeCategory("zip")).toBe("archive");
		expect(window.getFileTypeCategory("unknown")).toBe("other");
		expect(window.getFileTypeCategory(null)).toBe("other");
	});

	test("fileTypeLabel translates the category; unknown falls back to the generic key", () => {
		expect(window.fileTypeLabel("image")).toBe("t:file.type_image");
		expect(window.fileTypeLabel("bogus")).toBe("t:file.type_other");
	});

	test("acceptAllows: an empty declaration accepts everything", () => {
		expect(window.acceptAllows("", "anything.txt")).toBe(true);
		expect(window.acceptAllows(null, "anything.txt")).toBe(true);
	});

	test("acceptAllows: extension rules, wildcards, subtypes and unions", () => {
		expect(window.acceptAllows(".png", "photo.png")).toBe(true);
		expect(window.acceptAllows(".png", "photo.jpg")).toBe(false);
		expect(window.acceptAllows("image/*", "photo.png")).toBe(true);
		expect(window.acceptAllows("image/*", "photo.txt")).toBe(false);
		expect(window.acceptAllows("image/*", "noext")).toBe(false);
		expect(window.acceptAllows("image/*", "clip.webm")).toBe(false);
		expect(window.acceptAllows("video/*", "clip.webm")).toBe(true);
		expect(window.acceptAllows("image/png", "a.png")).toBe(true);
		expect(window.acceptAllows("image/png", "a.jpg")).toBe(false);
		expect(window.acceptAllows("image/jpeg", "a.jpg")).toBe(true);
		expect(window.acceptAllows(".png, image/*", "photo.png")).toBe(true);
		expect(window.acceptAllows(".png, video/*", "clip.webm")).toBe(true);
		expect(window.acceptAllows("application/pdf", "a.pdf")).toBe(true);
	});
});

describe("setActiveNav + setBreadcrumbs — evaluated for real", () => {
	test("setActiveNav toggles the active class and aria-current", () => {
		window.setActiveNav("collections");
		const links = document.querySelectorAll(".nav-link");
		expect(links[0].classList.contains("active")).toBe(false);
		expect(links[0].hasAttribute("aria-current")).toBe(false);
		expect(links[1].classList.contains("active")).toBe(true);
		expect(links[1].getAttribute("aria-current")).toBe("page");
		// Switching routes clears the previous one.
		window.setActiveNav("dashboard");
		expect(links[1].classList.contains("active")).toBe(false);
		expect(links[0].classList.contains("active")).toBe(true);
	});

	test("setBreadcrumbs hides on empty and renders links, separators, current", () => {
		window.setBreadcrumbs([]);
		let el = document.getElementById("breadcrumbs");
		expect(el.hidden).toBe(true);

		window.setBreadcrumbs([
			{ label: "Home", href: "/" },
			{ label: "Pages", href: "/pages" },
			{ label: "Current" },
		]);
		expect(el.hidden).toBe(false);
		const anchors = el.querySelectorAll("a");
		expect(anchors.length).toBe(2);
		// panelHref: root-absolute hrefs become hash routes.
		expect(anchors[0].getAttribute("href")).toBe("#/");
		expect(anchors[1].getAttribute("href")).toBe("#/pages");
		expect(anchors[0].textContent).toBe("Home");
		const separators = el.querySelectorAll("span.separator");
		expect(separators.length).toBe(2);
		const current = el.querySelector("span.current");
		expect(current.textContent).toBe("Current");
	});

	test("setBreadcrumbs keeps non-absolute hrefs verbatim", () => {
		window.setBreadcrumbs([
			{ label: "Ext", href: "https://example.com" },
			{ label: "Now" },
		]);
		const anchor = document
			.getElementById("breadcrumbs")
			.querySelector("a");
		expect(anchor.getAttribute("href")).toBe("https://example.com");
	});
});

describe("the toast system — evaluated for real", () => {
	test("showToast builds the container, the toast and its ARIA shape", () => {
		window.showToast("Saved", "success");
		const container = document.querySelector(".toast-container");
		expect(container).not.toBeNull();
		const toast = container.querySelector(".toast");
		expect(toast.classList.contains("toast")).toBe(true);
		expect(toast.classList.contains("success")).toBe(true);
		expect(toast.getAttribute("role")).toBe("status");
		expect(toast.getAttribute("aria-live")).toBe("polite");
		expect(toast.querySelector(".toast-icon")).not.toBeNull();
		// Read through the DOM: escapeHtml serializes, textContent gives back.
		expect(toast.querySelector(".toast-message").textContent).toBe("Saved");
		expect(toast.querySelector(".toast-close")).not.toBeNull();
	});

	test("showToast uses the alert role for error and warning", () => {
		window.showToast("Bad", "error");
		const toast = document.querySelector(".toast.error");
		expect(toast.getAttribute("role")).toBe("alert");
		expect(toast.getAttribute("aria-live")).toBe("assertive");
		window.showToast("Hm", "warning");
		const warn = document.querySelector(".toast.warning");
		expect(warn.getAttribute("role")).toBe("alert");
	});

	test("showToast announces through the live region with the type prefix", () => {
		window.showToast("File gone", "error");
		const region = document.getElementById("toast-live-region");
		expect(region).not.toBeNull();
		expect(region.getAttribute("aria-live")).toBe("polite");
		expect(region.textContent).toBe("Error: File gone");
		jest.advanceTimersByTime(1000);
		expect(region.textContent).toBe("");
	});

	test("showToast auto-dismisses: removing class, then removal", () => {
		window.showToast("Bye", "info", 4000);
		const toast = document.querySelector(".toast");
		jest.advanceTimersByTime(3999);
		expect(toast.classList.contains("removing")).toBe(false);
		jest.advanceTimersByTime(1);
		expect(toast.classList.contains("removing")).toBe(true);
		jest.advanceTimersByTime(300);
		expect(document.querySelector(".toast")).toBeNull();
	});
});

describe("the loading overlay — evaluated for real", () => {
	test("showLoading builds the overlay; withCancel adds the cancel button", () => {
		window.showLoading();
		let overlay = document.querySelector(".loading-overlay");
		expect(overlay).not.toBeNull();
		expect(overlay.getAttribute("role")).toBe("status");
		expect(overlay.getAttribute("aria-label")).toBe("t:panel.loading");
		expect(overlay.querySelector(".spinner")).not.toBeNull();
		expect(overlay.querySelector(".loading-cancel-btn")).toBeNull();

		window.hideLoading();
		expect(document.querySelector(".loading-overlay")).toBeNull();

		window.showLoading(true);
		overlay = document.querySelector(".loading-overlay");
		expect(overlay.querySelector(".loading-cancel-btn")).not.toBeNull();
		// Idempotent: a second call does not stack overlays.
		window.showLoading(true);
		expect(document.querySelectorAll(".loading-overlay").length).toBe(1);
	});

	test("the cancelLoading action removes the overlay", () => {
		window.showLoading(true);
		expect(document.querySelector(".loading-overlay")).not.toBeNull();
		registered.cancelLoading();
		expect(document.querySelector(".loading-overlay")).toBeNull();
	});
});

describe("copyUrl — evaluated for real", () => {
	test("the clipboard path: write, feedback, toast, restore", async () => {
		const writeText = jest.fn().mockResolvedValue(undefined);
		Object.defineProperty(navigator, "clipboard", {
			value: { writeText },
			configurable: true,
		});
		const btn = document.createElement("button");
		btn.innerHTML = "Copy";
		await registered.copyUrl("https://example.com/file.png", btn);
		expect(writeText).toHaveBeenCalledWith("https://example.com/file.png");
		expect(btn.classList.contains("copied")).toBe(true);
		expect(btn.innerHTML).toContain('data-icon="check"');
		const toast = document.querySelector(".toast.success");
		expect(toast.querySelector(".toast-message").textContent).toBe(
			"t:toast.url_copied",
		);
		jest.advanceTimersByTime(1500);
		expect(btn.classList.contains("copied")).toBe(false);
		expect(btn.innerHTML).toBe("Copy");
		delete navigator.clipboard;
	});

	test("the fallback path: a throwing clipboard lands in the textarea branch", async () => {
		Object.defineProperty(navigator, "clipboard", {
			value: {
				writeText: () => {
					throw new Error("denied");
				},
			},
			configurable: true,
		});
		// jsdom has no execCommand; the browser does — the test provides it.
		const execCommand = jest.fn();
		Object.defineProperty(document, "execCommand", {
			value: execCommand,
			configurable: true,
			writable: true,
		});
		const btn = document.createElement("button");
		await registered.copyUrl("https://example.com/x", btn);
		expect(execCommand).toHaveBeenCalledWith("copy");
		expect(btn.classList.contains("copied")).toBe(true);
		expect(document.querySelector(".toast.success")).not.toBeNull();
		delete navigator.clipboard;
		delete document.execCommand;
	});
});

describe("file/image src helpers — evaluated for real (GODFILE-22 stage 2)", () => {
	const originalBase = window.BASE_URL;

	afterEach(() => {
		window.BASE_URL = originalBase;
	});

	describe("fileDisplaySrc", () => {
		test("non-strings pass through untouched", () => {
			expect(window.fileDisplaySrc(null)).toBe(null);
			expect(window.fileDisplaySrc("")).toBe("");
			expect(window.fileDisplaySrc(42)).toBe(42);
		});

		test("references without /uploads/ pass through", () => {
			window.BASE_URL = "/gestalt";
			expect(window.fileDisplaySrc("https://x.io/a.jpg")).toBe(
				"https://x.io/a.jpg",
			);
			expect(window.fileDisplaySrc("/other/path.jpg")).toBe("/other/path.jpg");
		});

		test("a portable reference routes through BASE_URL", () => {
			window.BASE_URL = "/gestalt";
			expect(window.fileDisplaySrc("/uploads/x.jpg")).toBe(
				"/gestalt/uploads/x.jpg",
			);
		});

		test("an empty BASE_URL leaves the reference as-is", () => {
			window.BASE_URL = "";
			expect(window.fileDisplaySrc("/uploads/x.jpg")).toBe("/uploads/x.jpg");
		});

		test("a legacy BASE_URL-prefixed value passes through unchanged", () => {
			window.BASE_URL = "/gestalt";
			expect(window.fileDisplaySrc("/gestalt/uploads/x.jpg")).toBe(
				"/gestalt/uploads/x.jpg",
			);
		});
	});

	describe("imagePreviewSrc", () => {
		test("non-strings resolve to the empty src", () => {
			expect(window.imagePreviewSrc(null)).toBe("");
			expect(window.imagePreviewSrc("")).toBe("");
			expect(window.imagePreviewSrc(undefined)).toBe("");
		});

		test("the JSON focus shape previews its path, not the wrapper (EDT-03)", () => {
			window.BASE_URL = "";
			expect(
				window.imagePreviewSrc('{"path":"/uploads/x.jpg","focus":[0.5,0.5]}'),
			).toBe("/uploads/x.jpg");
		});

		test("external URLs pass through (http, https, protocol-relative)", () => {
			window.BASE_URL = "/gestalt";
			expect(window.imagePreviewSrc("http://x.io/a.jpg")).toBe(
				"http://x.io/a.jpg",
			);
			expect(window.imagePreviewSrc("https://x.io/a.jpg")).toBe(
				"https://x.io/a.jpg",
			);
			expect(window.imagePreviewSrc("//cdn.x.io/a.jpg")).toBe(
				"//cdn.x.io/a.jpg",
			);
		});

		test("a base-relative path gains the BASE_URL prefix", () => {
			window.BASE_URL = "/gestalt";
			expect(window.imagePreviewSrc("/uploads/x.jpg")).toBe(
				"/gestalt/uploads/x.jpg",
			);
		});

		test("an already-prefixed value stays unchanged", () => {
			window.BASE_URL = "/gestalt";
			expect(window.imagePreviewSrc("/gestalt/uploads/x.jpg")).toBe(
				"/gestalt/uploads/x.jpg",
			);
		});

		test("an empty BASE_URL leaves a base-relative path as-is", () => {
			window.BASE_URL = "";
			expect(window.imagePreviewSrc("/uploads/x.jpg")).toBe("/uploads/x.jpg");
		});

		test("a bare filename resolves under uploads", () => {
			window.BASE_URL = "/gestalt";
			expect(window.imagePreviewSrc("avatar.png")).toBe(
				"/gestalt/uploads/avatar.png",
			);
			window.BASE_URL = "";
			expect(window.imagePreviewSrc("avatar.png")).toBe("/uploads/avatar.png");
		});
	});

	describe("parseImageFieldValue — the EDT-03 shape reader, evaluated for real", () => {
		test("a bare path stands as itself", () => {
			expect(window.parseImageFieldValue("/uploads/x.jpg")).toEqual({
				path: "/uploads/x.jpg",
				focus: null,
			});
		});

		test("the JSON shape splits into path and focus", () => {
			expect(
				window.parseImageFieldValue(
					'{"path":"/uploads/x.jpg","focus":[0.25,0.75]}',
				),
			).toEqual({ path: "/uploads/x.jpg", focus: { x: 0.25, y: 0.75 } });
		});

		test("focus coordinates clamp into 0..1", () => {
			const parsed = window.parseImageFieldValue(
				'{"path":"/uploads/x.jpg","focus":[1.4,-0.5]}',
			);
			expect(parsed.focus).toEqual({ x: 1, y: 0 });
		});

		test("garbage JSON stands as the path — validators give the verdict", () => {
			expect(window.parseImageFieldValue("{not json")).toEqual({
				path: "{not json",
				focus: null,
			});
			expect(
				window.parseImageFieldValue('{"nope":true}'),
			).toEqual({ path: '{"nope":true}', focus: null });
		});

		test("non-strings parse to the empty value", () => {
			expect(window.parseImageFieldValue(null)).toEqual({
				path: "",
				focus: null,
			});
		});
	});
});

describe("formatPanelDateTime (PANELUI-16)", () => {
	test("the helper formats in the panel locale", () => {
		const value = "2026-04-15T09:30";
		const expected = new Date(value).toLocaleString(i18n.getLocale());
		expect(window.formatPanelDateTime(value)).toBe(expected);
	});

	test("an unparseable value falls back to the raw string", () => {
		expect(window.formatPanelDateTime("not a date")).toBe("not a date");
		expect(window.formatPanelDateTime("")).toBe("");
		expect(window.formatPanelDateTime(null)).toBe("");
		expect(window.formatPanelDateTime(undefined)).toBe("");
	});

	test("the helper is published on window (the badge sites resolve it bare)", () => {
		expect(moduleSource).toContain("window.formatPanelDateTime");
	});
});
