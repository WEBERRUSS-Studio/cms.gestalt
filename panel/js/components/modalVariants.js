/**
 * PANELUI-27 — reusable centered and right-docked modal variants.
 *
 * The component is a classic script, like the other panel components. It owns
 * only the dynamic modal surface; the existing confirmation, prompt,
 * type-confirm and save-conflict dialogs keep their own markup and callers.
 */
(() => {
	const stack = [];
	let sequence = 0;
	let scrollOwners = 0;
	let scrollOriginal = "";

	function element(tag, className, text) {
		const node = document.createElement(tag);
		if (className) node.className = className;
		if (text !== undefined) node.textContent = text;
		return node;
	}

	function createHeader(title, titleId, onClose) {
		const titleElement = element("h3", "", String(title ?? ""));
		titleElement.id = titleId;
		const closeButton = element("button", "modal-close", "×");
		closeButton.type = "button";
		closeButton.setAttribute(
			"aria-label",
			window.i18n?.t?.("modal.close") || "Close",
		);
		closeButton.addEventListener("click", onClose);
		const header = element("div", "modal-header");
		header.append(titleElement, closeButton);
		return { header, closeButton };
	}

	function createBody(content) {
		const body = element("div", "modal-body");
		if (content && typeof content === "object" && content.nodeType) {
			body.append(content);
		} else if (content !== undefined && content !== null) {
			body.textContent = String(content);
		}
		return body;
	}

	function lockScroll() {
		if (scrollOwners === 0) {
			scrollOriginal = document.body.style.overflow;
			document.body.style.overflow = "hidden";
		}
		scrollOwners += 1;
	}

	function unlockScroll() {
		scrollOwners = Math.max(0, scrollOwners - 1);
		if (scrollOwners === 0 && !document.querySelector(".modal-overlay")) {
			document.body.style.overflow = scrollOriginal;
		}
	}

	function restoreFocus(controller) {
		const top = stack[stack.length - 1];
		if (top) {
			(top.dialog.querySelector(".modal-close") || top.dialog).focus();
			return;
		}
		if (controller.opener?.isConnected) controller.opener.focus();
	}

	function closeController(controller) {
		if (controller.closed) return;
		controller.closed = true;
		const index = stack.indexOf(controller);
		if (index !== -1) stack.splice(index, 1);
		controller.releaseTrap();
		controller.closeButton.removeEventListener("click", controller.onClose);
		controller.overlay.removeEventListener("click", controller.onOverlayClick);
		controller.overlay.remove();
		unlockScroll();
		restoreFocus(controller);
	}

	function createModal(options, variant, titleId, opener) {
		const overlay = element("div", `modal-overlay modal-${variant}-overlay`);
		const dialog = element("div", `modal modal-${variant}`);
		dialog.setAttribute("role", "dialog");
		dialog.setAttribute("aria-modal", "true");
		dialog.setAttribute("aria-labelledby", titleId);
		dialog.tabIndex = -1;
		const controller = {
			overlay,
			dialog,
			opener,
			closed: false,
			releaseTrap: () => {},
		};
		controller.close = () => closeController(controller);
		controller.onClose = controller.close;
		controller.onOverlayClick = (event) => {
			if (event.target === overlay) controller.onClose();
		};
		overlay.addEventListener("click", controller.onOverlayClick);
		const header = createHeader(options.title, titleId, controller.onClose);
		controller.closeButton = header.closeButton;
		dialog.append(header.header, createBody(options.content));
		overlay.append(dialog);
		return controller;
	}

	function showModal(options = {}) {
		const variant = options.variant || "center";
		if (variant !== "center" && variant !== "drawer") {
			throw new RangeError(`Unknown modal variant: ${variant}`);
		}
		const controller = createModal(
			options,
			variant,
			`modal-title-${++sequence}`,
			document.activeElement,
		);
		document.body.append(controller.overlay);
		stack.push(controller);
		lockScroll();
		controller.releaseTrap = window.trapDialogFocus(
			controller.dialog,
			controller.onClose,
			() => stack[stack.length - 1] === controller,
		);
		controller.closeButton.focus();
		return controller;
	}

	window.showModal = showModal;
})();
