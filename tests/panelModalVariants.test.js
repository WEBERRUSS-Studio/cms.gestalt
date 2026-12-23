/**
 * PANELUI-27 — reusable centered and right-docked modal variants.
 *
 * The component is a classic script loaded by the panel's component glob. The
 * tests evaluate the real dialogs module and the real focus trap, not a mock of
 * the interaction contract.
 */

const fs = require("fs");
const path = require("path");

const PANEL_CSS = path.join(__dirname, "..", "panel", "css");

function useRealDom() {
	const proto = Object.getPrototypeOf(document);
	global.document.getElementById = proto.getElementById.bind(document);
	global.document.querySelectorAll = proto.querySelectorAll.bind(document);
	global.document.querySelector = proto.querySelector.bind(document);
	global.document.addEventListener = proto.addEventListener.bind(document);
	global.document.removeEventListener = proto.removeEventListener.bind(document);
}

function keydown(target, key, init = {}) {
	target.dispatchEvent(
		new KeyboardEvent("keydown", {
			key,
			bubbles: true,
			cancelable: true,
			...init,
		}),
	);
}

function makeFocusable(root) {
	root
		.querySelectorAll("button, [href], input, select, textarea, [tabindex]")
		.forEach((element) => {
			element.getClientRects = () => [{}];
		});
}

describe("PANELUI-27 modal variants", () => {
	const open = [];

	beforeAll(() => {
		require("../panel/js/components/dialogs.js");
		require("../panel/js/components/modalVariants.js");
	});

	beforeEach(() => {
		useRealDom();
		global.i18n = { t: (key) => key };
		document.body.innerHTML = '<button id="modal-trigger" type="button">Open</button>';
		document.getElementById("modal-trigger").focus();
		document.body.style.overflow = "auto";
	});

	afterEach(() => {
		while (open.length) open.pop().close();
		document.querySelectorAll(".modal-overlay").forEach((element) => element.remove());
		document.body.style.overflow = "";
	});

	function show(options) {
		const controller = window.showModal(options);
		open.push(controller);
		makeFocusable(controller.overlay);
		return controller;
	}

	test("center keeps the existing modal shape without drawer classes", () => {
		const controller = show({ title: "Decision", content: "Continue?", variant: "center" });
		expect(controller.overlay.classList.contains("modal-center-overlay")).toBe(true);
		expect(controller.dialog.classList.contains("modal-center")).toBe(true);
		expect(controller.overlay.classList.contains("modal-drawer-overlay")).toBe(false);
		expect(controller.dialog.classList.contains("modal-drawer")).toBe(false);
		expect(controller.dialog.getAttribute("aria-modal")).toBe("true");
		expect(document.activeElement).toBe(controller.dialog.querySelector(".modal-close"));
	});

	test("drawer uses the right-docked variant and a labelled dialog", () => {
		const controller = show({ title: "Details", content: "Long content", variant: "drawer" });
		expect(controller.overlay.classList.contains("modal-drawer-overlay")).toBe(true);
		expect(controller.dialog.classList.contains("modal-drawer")).toBe(true);
		const title = controller.dialog.querySelector(".modal-header h3");
		expect(title.textContent).toBe("Details");
		expect(controller.dialog.getAttribute("aria-labelledby")).toBe(title.id);
		expect(controller.dialog.querySelector(".modal-body").textContent).toBe("Long content");
	});

	test("text is rendered as text and a supplied DOM node stays usable", () => {
		const unsafe = '<img src=x onerror="window.injected = true">';
		const text = show({ title: unsafe, content: unsafe, variant: "center" });
		expect(text.dialog.querySelector("img")).toBeNull();
		expect(text.dialog.querySelector(".modal-header h3").textContent).toBe(unsafe);
		expect(text.dialog.querySelector(".modal-body").textContent).toBe(unsafe);
		text.close();

		const content = document.createElement("div");
		const input = document.createElement("input");
		input.setAttribute("aria-label", "Long content field");
		content.append(input);
		const rich = show({ title: "Rich", content, variant: "drawer" });
		expect(rich.dialog.querySelector(".modal-body").contains(content)).toBe(true);
		expect(rich.dialog.querySelector("input")).toBe(input);
	});

	test("Tab wraps in both directions and Escape restores the opener", () => {
		const content = document.createElement("div");
		const action = document.createElement("button");
		action.type = "button";
		action.textContent = "Content action";
		content.append(action);
		const controller = show({ title: "Keyboard", content, variant: "drawer" });
		const close = controller.dialog.querySelector(".modal-close");
		makeFocusable(controller.overlay);

		keydown(action, "Tab");
		expect(document.activeElement).toBe(close);
		keydown(close, "Tab", { shiftKey: true });
		expect(document.activeElement).toBe(action);
		keydown(action, "Escape");
		expect(controller.overlay.isConnected).toBe(false);
		expect(document.activeElement).toBe(document.getElementById("modal-trigger"));
	});

	test("overlay and close-button dismissal both clean up", () => {
		const overlay = show({ title: "Overlay", content: "Close me", variant: "drawer" });
		overlay.overlay.dispatchEvent(new MouseEvent("click", { bubbles: true }));
		expect(overlay.overlay.isConnected).toBe(false);
		expect(document.activeElement).toBe(document.getElementById("modal-trigger"));

		const button = show({ title: "Button", content: "Close me", variant: "center" });
		button.dialog.querySelector(".modal-close").click();
		expect(button.overlay.isConnected).toBe(false);
		expect(document.activeElement).toBe(document.getElementById("modal-trigger"));
	});

	test("nested drawers restore the previous scroll state only after the last close", () => {
		const first = show({ title: "First", content: "One", variant: "drawer" });
		const second = show({ title: "Second", content: "Two", variant: "drawer" });
		expect(document.body.style.overflow).toBe("hidden");
		first.close();
		expect(document.body.style.overflow).toBe("hidden");
		second.close();
		expect(document.body.style.overflow).toBe("auto");
	});

	test("only the topmost nested drawer handles Escape", () => {
		const first = show({ title: "First", content: "One", variant: "drawer" });
		const second = show({ title: "Second", content: "Two", variant: "drawer" });
		keydown(second.dialog.querySelector(".modal-close"), "Escape");
		expect(second.overlay.isConnected).toBe(false);
		expect(first.overlay.isConnected).toBe(true);
		keydown(first.dialog.querySelector(".modal-close"), "Escape");
		expect(first.overlay.isConnected).toBe(false);
	});

	test("an unknown variant is rejected before a modal is opened", () => {
		expect(() => window.showModal({ title: "Bad", variant: "sideways" })).toThrow(RangeError);
		expect(document.querySelector(".modal-overlay")).toBeNull();
	});
});

describe("PANELUI-27 drawer styles", () => {
	test("the dedicated stylesheet carries the approved geometry and mobile override", () => {
		const css = fs.readFileSync(path.join(PANEL_CSS, "modal-variants.css"), "utf8");
		expect(css).toContain(".modal-drawer-overlay");
		expect(css).toContain("justify-content: flex-end");
		expect(css).toContain("width: 560px");
		expect(css).toContain("height: 100vh");
		expect(css).toContain("max-height: 100vh");
		expect(css).toContain("overflow-y: auto");
		expect(css).toContain("@media (max-width: 768px)");
		expect(css).toContain("width: 100vw");
	});

	test("the stylesheet is loaded after the existing responsive modal rules", () => {
		const links = fs.readFileSync(path.join(__dirname, "..", "panel", "css-links.php"), "utf8");
		expect(links.indexOf("modal-variants.css")).toBeGreaterThan(links.indexOf("mobile.css"));
	});
});
