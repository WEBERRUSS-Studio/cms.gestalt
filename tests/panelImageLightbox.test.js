/**
 * GODFILE-22 stage 3 — the Image Lightbox (issue #169).
 *
 * The Image Lightbox region moved verbatim out of the app.js IIFE (125
 * lines): to panel/js/components/imageLightbox.js. The three registry
 * registrations ride with the region; navigateLightbox + closeLightbox
 * become publications (the keyboard-shortcuts ctx's bare entries);
 * setLightboxImages publishes so the /files route ctx's setter can
 * late-bind — the viewer's state lives in the module now.
 *
 * This spec is the cut's net: the seam pins, the open step through a real
 * DOM (the overlay, the rendered content, the focus entry), the stepping
 * (wrap-around, the multiple counter), the close path (overlay removed,
 * focus returned to the opening control, the trap released), and the
 * re-open case that must not stack a second trap (QUALITY-52 wave C).
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const lightboxSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "imageLightbox.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

// tests/setup.js mocks the document DOM methods; the viewer reads real
// elements — the house restoration (the panelFileArea spec carries it).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);

// The window globals the module resolves bare at call time.
const registered = {};
window.registerAction = jest.fn((name, fn) => {
	registered[name] = fn;
});
window.escapeHtml = (s) =>
	String(s ?? "").replace(
		/[&<>"']/g,
		(c) =>
			({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[
				c
			],
	);
window.icon = (name, size) => `<svg data-icon="${name}" data-size="${size}"></svg>`;
window.fileDisplaySrc = (url) => `/display${url}`;
// The focus trap publishes from components/dialogs.js — the spec observes
// the release the viewer must call (QUALITY-52 wave C).
const trapReleases = [];
window.trapDialogFocus = jest.fn(() => {
	const release = jest.fn();
	trapReleases.push(release);
	return release;
});
window.i18n = { t: (key) => key };

// The content-area must exist BEFORE the module loads — the IIFE resolves
// it at load time (the fileArea.js pattern).
const contentArea = document.createElement("div");
contentArea.id = "content-area";
document.body.appendChild(contentArea);

const IMAGES = [
	{ url: "/uploads/a.png", filename: "a.png", size: "1 KiB", type: "image/png", date: "2026-12-12" },
	{ url: "/uploads/b.png", filename: "b.png", size: "2 KiB", type: "image/png", date: "2026-12-13" },
];

beforeAll(() => {
	require(path.join(PANEL_JS, "components", "imageLightbox.js"));
});

beforeEach(() => {
	contentArea.innerHTML = "";
	trapReleases.length = 0;
	jest.clearAllMocks();
	window.trapDialogFocus = jest.fn(() => {
		const release = jest.fn();
		trapReleases.push(release);
		return release;
	});
});

describe("the seam — registrations, publications, the region gone", () => {
	test("imageLightbox registers its 3 actions and publishes its 3 names", () => {
		for (const name of [
			"openImageLightbox",
			"navigateLightbox",
			"closeLightbox",
		]) {
			expect(registered[name]).toBeInstanceOf(Function);
		}
		for (const name of [
			"navigateLightbox",
			"closeLightbox",
			"setLightboxImages",
		]) {
			expect(typeof window[name]).toBe("function");
		}
		expect(
			(lightboxSource.match(/registerAction\("/g) || []).length,
		).toBe(3);
	});

	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("let lightboxImages = []");
		expect(appSource).not.toContain("function renderLightboxContent");
		expect(appSource).not.toContain("const closeLightbox =");
		// The tombstone names the module.
		expect(appSource).toContain("panel/js/components/imageLightbox.js");
		// The module carries the code.
		expect(lightboxSource).toContain("function renderLightboxContent(index)");
		expect(lightboxSource).toContain("window.setLightboxImages =");
	});

	test("the ctx seams keep their shape (late-bound setter, bare entries)", () => {
		// The /files ctx setter late-binds to the publication — the closure
		// over the region's let is gone.
		expect(wiringSource).toContain("setLightboxImages: (images) => window.setLightboxImages(images),");
		// The keyboard-shortcuts ctx keeps its bare entries.
		expect(wiringSource).toContain("navigateLightbox,");
		expect(wiringSource).toContain("closeLightbox,");
		expect(indexPhp).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("the open step through a real DOM", () => {
	test("setLightboxImages feeds the viewer; open renders the overlay and the content", () => {
		window.setLightboxImages(IMAGES);
		registered.openImageLightbox(0);
		const overlay = document.getElementById("image-lightbox");
		expect(overlay).not.toBeNull();
		expect(overlay.dataset.action).toBe("closeLightbox");
		const img = document.getElementById("lightbox-image");
		expect(img).not.toBeNull();
		expect(img.getAttribute("src")).toBe("/display/uploads/a.png");
		expect(contentArea.innerHTML).toContain("a.png");
		expect(contentArea.innerHTML).toContain("1 KiB");
	});

	test("a single image carries no step counter", () => {
		window.setLightboxImages([IMAGES[0]]);
		registered.openImageLightbox(0);
		expect(contentArea.innerHTML).not.toContain(" / ");
		expect(contentArea.innerHTML).not.toContain("lightbox-prev");
	});

	test("an out-of-range index opens nothing", () => {
		window.setLightboxImages(IMAGES);
		registered.openImageLightbox(99);
		expect(document.getElementById("image-lightbox")).toBeNull();
		expect(window.trapDialogFocus).not.toHaveBeenCalled();
	});

	test("the focus enters the viewer (QUALITY-52 wave B)", () => {
		window.setLightboxImages(IMAGES);
		registered.openImageLightbox(0);
		expect(document.activeElement).toBe(
			document.querySelector("#image-lightbox .lightbox-close"),
		);
	});

	test("a stale trap release is replaced on re-open — one live trap, ever (QUALITY-52 wave C)", () => {
		window.setLightboxImages(IMAGES);
		registered.openImageLightbox(0);
		expect(trapReleases.length).toBe(1);
		// A route re-render wipes the overlay WITHOUT the viewer's close
		// path — the region's own comment names this case: the release left
		// over is replaced here, so a second open never stacks a trap.
		document.getElementById("image-lightbox").remove();
		registered.openImageLightbox(1);
		expect(trapReleases[0]).toHaveBeenCalled();
		expect(trapReleases.length).toBe(2);
		expect(document.querySelectorAll("#image-lightbox").length).toBe(1);
	});
});

describe("the stepping", () => {
	test("navigateLightbox steps and wraps; the counter renders with multiples", () => {
		window.setLightboxImages(IMAGES);
		registered.openImageLightbox(0);
		registered.navigateLightbox(1);
		expect(document.getElementById("lightbox-image").getAttribute("src")).toBe(
			"/display/uploads/b.png",
		);
		expect(contentArea.innerHTML).toContain("2 / 2");
		// Wrapping forward from the last image returns to the first.
		registered.navigateLightbox(1);
		expect(document.getElementById("lightbox-image").getAttribute("src")).toBe(
			"/display/uploads/a.png",
		);
		// Wrapping backward from the first lands on the last.
		registered.navigateLightbox(-1);
		expect(document.getElementById("lightbox-image").getAttribute("src")).toBe(
			"/display/uploads/b.png",
		);
	});

	test("navigateLightbox on an empty list is inert", () => {
		window.setLightboxImages([]);
		expect(() => registered.navigateLightbox(1)).not.toThrow();
		expect(document.getElementById("image-lightbox")).toBeNull();
	});
});

describe("the close path", () => {
	test("closeLightbox removes the overlay, releases the trap, resets the index", () => {
		window.setLightboxImages(IMAGES);
		registered.openImageLightbox(0);
		const release = trapReleases[0];
		registered.closeLightbox();
		expect(document.getElementById("image-lightbox")).toBeNull();
		expect(release).toHaveBeenCalled();
		// A second close is inert (the overlay is already gone).
		expect(() => registered.closeLightbox()).not.toThrow();
	});

	test("focus returns to the control that opened the viewer (QUALITY-52 wave B)", () => {
		window.setLightboxImages(IMAGES);
		const trigger = document.createElement("button");
		document.body.appendChild(trigger);
		registered.openImageLightbox(0, trigger);
		registered.closeLightbox();
		expect(document.activeElement).toBe(trigger);
		// A trigger that left the screen is not re-focused.
		window.setLightboxImages(IMAGES);
		const gone = document.createElement("button");
		document.body.appendChild(gone);
		registered.openImageLightbox(0, gone);
		gone.remove();
		registered.closeLightbox();
		expect(document.activeElement).not.toBe(gone);
	});
});
