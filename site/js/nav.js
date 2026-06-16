(() => {
	var toggle = document.getElementById("nav-toggle");
	var menu = document.getElementById("nav-menu");
	var overlay = document.getElementById("nav-overlay");
	if (!toggle || !menu) return;

	var openLabel =
		toggle.dataset.labelOpen ||
		toggle.getAttribute("aria-label") ||
		"Open menu";
	var closeLabel = toggle.dataset.labelClose || "Close menu";

	function openMenu() {
		var newState = "true";
		toggle.setAttribute("aria-expanded", newState);
		toggle.setAttribute("aria-label", closeLabel);
		menu.classList.add("is-open");
		if (overlay) {
			overlay.classList.add("active");
			overlay.setAttribute("aria-hidden", "false");
		}
		// Prevent body scroll when menu is open
		document.body.style.overflow = "hidden";
		// Focus first link for accessibility
		var firstLink = menu.querySelector("a");
		if (firstLink) {
			setTimeout(() => {
				firstLink.focus();
			}, 100);
		}
	}

	function closeMenu() {
		var newState = "false";
		toggle.setAttribute("aria-expanded", newState);
		toggle.setAttribute("aria-label", openLabel);
		menu.classList.remove("is-open");
		if (overlay) {
			overlay.classList.remove("active");
			overlay.setAttribute("aria-hidden", "true");
		}
		// Restore body scroll
		document.body.style.overflow = "";
		toggle.focus();
	}

	toggle.addEventListener("click", function () {
		var expanded = this.getAttribute("aria-expanded") === "true";
		if (expanded) {
			closeMenu();
		} else {
			openMenu();
		}
	});

	// Close menu on overlay click
	if (overlay) {
		overlay.addEventListener("click", closeMenu);
	}

	// Close menu on escape
	document.addEventListener("keydown", (e) => {
		if (e.key === "Escape" && menu.classList.contains("is-open")) {
			closeMenu();
		}
	});

	// Close menu when a nav link is clicked (mobile)
	menu.addEventListener("click", (e) => {
		var link = e.target.closest("a");
		if (link && window.innerWidth <= 768) {
			closeMenu();
		}
	});

	// Close menu on resize past breakpoint
	var resizeTimer;
	window.addEventListener("resize", () => {
		clearTimeout(resizeTimer);
		resizeTimer = setTimeout(() => {
			if (window.innerWidth > 768 && menu.classList.contains("is-open")) {
				closeMenu();
			}
		}, 150);
	});

	// Focus trap within mobile menu
	menu.addEventListener("keydown", (e) => {
		if (e.key !== "Tab" || !menu.classList.contains("is-open")) return;

		var focusable = Array.from(
			menu.querySelectorAll('a[href], button, [tabindex]:not([tabindex="-1"])'),
		);
		if (focusable.length === 0) return;

		var firstFocusable = focusable[0];
		var lastFocusable = focusable[focusable.length - 1];

		if (e.shiftKey) {
			// Shift+Tab: if on first element, wrap to last
			if (document.activeElement === firstFocusable) {
				e.preventDefault();
				lastFocusable.focus();
			}
		} else {
			// Tab: if on last element, wrap to first
			if (document.activeElement === lastFocusable) {
				e.preventDefault();
				firstFocusable.focus();
			}
		}
	});
})();
