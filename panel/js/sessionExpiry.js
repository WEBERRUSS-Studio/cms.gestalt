/**
 * PANELUI-19 — remember the route interrupted by a real session expiry.
 *
 * This is session-only storage, not a return URL for navigation. The router
 * validates the consumed value against its registered internal routes before
 * the post-login reload uses it. Storage failure is reported to the caller so
 * it can choose the dashboard instead of leaving a dead-end hash.
 *
 * The methods live on the existing ApiClient; no additional window global is
 * needed by the router, wiring, or auth screens.
 */
(() => {
	const STORAGE_KEY = "gestalt.session-expiry-return";

	function rememberCurrent() {
		const currentPath = window.location.hash
			? window.location.hash.slice(1) || "/"
			: "/";
		try {
			window.sessionStorage.setItem(STORAGE_KEY, currentPath);
			return true;
		} catch {
			return false;
		}
	}

	function consume() {
		try {
			const returnPath = window.sessionStorage.getItem(STORAGE_KEY);
			window.sessionStorage.removeItem(STORAGE_KEY);
			return returnPath;
		} catch {
			return null;
		}
	}

	Object.assign(ApiClient.prototype, {
		rememberSessionReturn: rememberCurrent,
		consumeSessionReturn: consume,
	});

	if (typeof module !== "undefined" && module.exports) {
		module.exports = { rememberCurrent, consume };
	}
})();
