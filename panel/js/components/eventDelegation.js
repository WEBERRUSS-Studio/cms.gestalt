/**
 * GODFILE-22 stage 4 — Event Delegation System (issue #187).
 *
 * The delegation behavior moved out of app.js: dispatchAction (the manual:
 * actions, router.navigate, the registry lookup with the param spreading),
 * the global click delegation, the form-event delegation (change/input —
 * the nonce CSP kills inline on*=), and the Ctrl+K keyboard delegation.
 * The region body is verbatim (one chunk, 88–209).
 *
 * The registry + registerAction stay in app.js — they are the load-time
 * seam every component registers through (components load after app.js;
 * the module's bare actionRegistry read resolves through the app.js
 * publication at dispatch time, the blueprintState precedent). dispatchAction
 * has no external callers — nothing new publishes.
 */
(() => {

	function dispatchAction(action, params = {}, el = null, event = null) {
		try {
			// Handle manual: prefix for special actions
			if (action.startsWith("manual:")) {
				const methodName = action.substring(7);
				const handlers = {
					removeToast: () => {
						const toast = document.querySelector(".toast");
						if (toast) toast.remove();
					},
					triggerFileUpload: () => {
						const input = document.getElementById("file-upload-input");
						if (input) input.click();
					},
					navigateTo: () => {
						const url = params.url || "";
						if (url) window.location.href = url;
					},
				};
				if (handlers[methodName]) {
					handlers[methodName]();
				} else {
					console.warn(`[app] Unknown manual action: ${methodName}`);
				}
				return;
			}

			// Handle router.navigate actions
			// Note: `router` is a bare top-level identifier from router.js, not a
			// window property — classic <script> tags share one lexical scope, but
			// don't attach their top-level const/let bindings to window.
			if (action === "router.navigate") {
				const url = params.url || "";
				if (url) {
					router.navigate(url);
				}
				return;
			}

			// Look up in registry — only registered actions are allowed
			const handler = actionRegistry.get(action);
			if (typeof handler === "function") {
				// Extract params: single "raw" key → pass value directly
				// Multi-key object → spread as individual arguments
				// The clicked element is always appended last, for handlers that need
				// a DOM reference (e.g. to toggle a class or read a sibling element);
				// the originating click event rides behind it, optional, for handlers
				// that need the pointer position (the image-field focus click).
				// Handlers that don't declare the trailing parameters simply ignore them.
				const keys = Object.keys(params);
				if (keys.length === 1 && keys[0] === "raw") {
					handler(params.raw, el, event);
				} else if (keys.length > 0) {
					handler(...keys.map((k) => params[k]), el, event);
				} else {
					handler(el, event);
				}
			} else {
				console.warn(`[app] Unknown or unregistered action: ${action}`);
			}
		} catch (err) {
			console.error(`[app] Error dispatching action '${action}':`, err);
		}
	}

	// Global click delegation — handles all data-action clicks
	document.addEventListener("click", (e) => {
		const target = e.target.closest("[data-action]");
		if (!target) return;

		e.preventDefault();
		e.stopPropagation();

		const action = target.dataset.action;
		let params = {};
		try {
			params = target.dataset.params ? JSON.parse(target.dataset.params) : {};
		} catch {
			params = {};
		}

		dispatchAction(action, params, target, e);
	});

	// Global change/input delegation — the nonce CSP kills inline on*=
	// attributes, so form controls declare data-action-change / data-action-input
	// instead. Unlike the click delegation above there is no preventDefault:
	// change/input fire after native control behavior (checkbox toggle, typing)
	// that must go through. Handlers read .checked/.value off the element,
	// which dispatchAction passes as the trailing argument.
	const delegateFormEvent = (eventType, attr) => {
		document.addEventListener(eventType, (e) => {
			const target = e.target.closest(`[${attr}]`);
			if (!target) return;

			const action = target.getAttribute(attr);
			let params = {};
			try {
				params = target.dataset.params ? JSON.parse(target.dataset.params) : {};
			} catch {
				params = {};
			}

			dispatchAction(action, params, target);
		});
	};
	delegateFormEvent("change", "data-action-change");
	delegateFormEvent("input", "data-action-input");

	// Global keyboard shortcut delegation
	document.addEventListener("keydown", (e) => {
		// Ctrl+K / Cmd+K → focus global search
		if ((e.ctrlKey || e.metaKey) && e.key === "k") {
			e.preventDefault();
			const searchInput = document.getElementById("global-search");
			if (searchInput) searchInput.focus();
		}
	});
})();
