/**
 * The panel chrome module (GODFILE-17 PR D, issue #111).
 *
 * Four measured regions moved verbatim out of app.js: the locale switcher
 * (8 451-8 566), the update notification (8 567-8 592), the global search
 * (8 635-8 752) and the mobile sidebar toggle (8 753-8 791). Free variables
 * measured: every dep is a window global or a built-in — store, api, i18n,
 * escapeHtml, router, showToast, registerAction, document, window — so the
 * closure is fully self-sufficient: no init call, no ctx injection.
 *
 * The export seam: init() stays in app.js and calls the three init-time
 * helpers through window.PanelChrome (the GODFILE-14/PR-B/C shape — the
 * module's one new global row, pre-declared in issue #111). toggleSidebar
 * needs no new seam: registerAction is the registry, and the existing dialog
 * trap is resolved through window at call time.
 *
 * The fixtures (#global-search, #locale-switcher, .sidebar,
 * #sidebar-overlay) are static markup in panel/index.php — the module's
 * getElementById calls resolve at interaction time, like app.js's did.
 */

(() => {
	// ── Locale Switcher ────────────────────────────────────────

	async function initLocaleSwitcher() {
		const switcher = document.getElementById("locale-switcher");
		if (!switcher) return;

		// Load locale configuration
		const data = await store.loadLocales();
		if (!data || !data.locales || data.locales.length <= 1) {
			// Hide switcher if only one locale or no config
			switcher.style.display = "none";
			return;
		}

		switcher.classList.remove("is-hidden");
		switcher.style.display = "inline-block";
		renderLocaleDropdown();

		// Button click handler
		const btn = switcher.querySelector(".locale-switcher-btn");
		if (btn) {
			btn.addEventListener("click", (e) => {
				// A third click must not stay invisible: the old form
				// toggle("is-hidden", !isOpen) hid the list again on the very first
				// open attempt, so the switcher could never be opened by clicking.
				e.stopPropagation();
				const dropdown = switcher.querySelector(".locale-switcher-dropdown");
				const wasOpen = !dropdown.classList.contains("is-hidden");
				dropdown.classList.toggle("is-hidden", wasOpen);
				btn.setAttribute("aria-expanded", String(!wasOpen));
			});
		}

		// Close dropdown on outside click
		document.addEventListener("click", (e) => {
			if (!switcher.contains(e.target)) {
				const dropdown = switcher.querySelector(".locale-switcher-dropdown");
				if (dropdown) dropdown.classList.add("is-hidden");
				btn?.setAttribute("aria-expanded", "false");
			}
		});
	}

	function renderLocaleDropdown() {
		const switcher = document.getElementById("locale-switcher");
		if (!switcher) return;

		const locales = store.get("availableLocales");
		// This switcher controls the admin panel's own display language, not
		// which content locale is being edited — see store.setUILocale().
		const uiLocale = store.get("uiLocale");
		const dropdown = switcher.querySelector(".locale-switcher-dropdown");
		const codeEl = switcher.querySelector(".locale-switcher-code");

		// Update button code
		if (codeEl) {
			codeEl.textContent = uiLocale ? uiLocale.toUpperCase() : "EN";
		}

		// Build dropdown
		dropdown.innerHTML = "";
		locales.forEach((locale) => {
			const btn = document.createElement("button");
			btn.type = "button";
			btn.setAttribute("role", "option");
			btn.setAttribute(
				"aria-selected",
				locale.code === uiLocale ? "true" : "false",
			);

			const dot = document.createElement("span");
			dot.className = "locale-dot";

			const label = document.createElement("span");
			label.textContent = locale.name || locale.code.toUpperCase();

			btn.appendChild(dot);
			btn.appendChild(label);

			btn.addEventListener("click", async (e) => {
				e.preventDefault();
				e.stopPropagation();
				const newLocale = locale.code;
				// Close dropdown immediately for visual feedback
				dropdown.style.display = "none";
				switcher
					.querySelector(".locale-switcher-btn")
					.setAttribute("aria-expanded", "false");
				// Set the UI language (async - loads translations and re-applies data-i18n)
				try {
					await store.setUILocale(newLocale);
				} catch (err) {
					console.error("Failed to set UI locale:", err);
				}
				// Update button text after refresh to prevent race condition
				const newCodeEl = document.querySelector(".locale-switcher-code");
				if (newCodeEl) {
					newCodeEl.textContent = newLocale.toUpperCase();
				}
			});

			dropdown.appendChild(btn);
		});
	}

	// Subscribe to locale changes to re-render the dropdown
	let _localeSubscribing = false;
	store.subscribe(() => {
		if (_localeSubscribing) return;
		_localeSubscribing = true;
		requestAnimationFrame(() => {
			renderLocaleDropdown();
			_localeSubscribing = false;
		});
	});

	// ── Update Notification ─────────────────────────────────

	/**
	 * Check for available updates and show a non-intrusive notification.
	 */
	async function checkForUpdateNotification() {
		if (store.isManaged()) {
			// The toast points at the Updates page — a dead end in managed
			// mode. The operator channel learns of updates where it acts.
			return;
		}
		// /api/update/info.php requires the admin permission. Without this gate
		// every login of another role ran into a 403 that api.js had already
		// logged as a console error — before the "silently fail" below could
		// ever apply.
		if (!store.can("admin")) {
			return;
		}
		try {
			const res = await api.get(api.path("/api/update/info.php"));
			if (res.success && res.data.update_available) {
				const latestVersion = res.data.latest_version;
				showToast(
					`Update available: version ${latestVersion}. Visit the Updates page for details.`,
					"info",
				);
			}
		} catch {
			// Silently fail - update check is not critical
		}
	}


	// ── Global Search ──────────────────────────────────────────

	let searchTimeout = null;
	let searchResultIndex = -1;

	function initGlobalSearch() {
		const searchInput = document.getElementById("global-search");
		const searchResults = document.getElementById("search-results");
		if (!searchInput || !searchResults) return;

		// Ctrl+K shortcut to focus search
		document.addEventListener("keydown", (e) => {
			if ((e.ctrlKey || e.metaKey) && e.key === "k") {
				e.preventDefault();
				searchInput.focus();
				searchInput.select();
			}
			if (e.key === "Escape" && document.activeElement === searchInput) {
				searchInput.blur();
				// class only: an inline display would outlive is-hidden being
				// removed and hide the dropdown for the rest of the session.
				searchResults.classList.add("is-hidden");
			}
			// Navigate results with arrow keys
			if (document.activeElement === searchInput) {
				const items = searchResults.querySelectorAll(".search-result-item");
				if (e.key === "ArrowDown") {
					e.preventDefault();
					searchResultIndex = Math.min(searchResultIndex + 1, items.length - 1);
					for (const [i, item] of items.entries()) {
						item.classList.toggle("active", i === searchResultIndex);
					}
				} else if (e.key === "ArrowUp") {
					e.preventDefault();
					searchResultIndex = Math.max(searchResultIndex - 1, -1);
					for (const [i, item] of items.entries()) {
						item.classList.toggle("active", i === searchResultIndex);
					}
				} else if (e.key === "Enter" && searchResultIndex >= 0) {
					e.preventDefault();
					items[searchResultIndex]?.click();
				}
			}
		});

		searchInput.addEventListener("input", () => {
			const query = searchInput.value.trim();
			searchResultIndex = -1;

			clearTimeout(searchTimeout);
			if (query.length < 2) {
				// class only: an inline display would outlive is-hidden being
				// removed and hide the dropdown for the rest of the session.
				searchResults.classList.add("is-hidden");
				return;
			}

			// Debounce search
			searchTimeout = setTimeout(async () => {
				try {
					const res = await api.search(query);
					if (res.success && res.data?.results) {
						renderSearchResults(res.data.results, searchResults);
						searchResults.classList.remove("is-hidden");
					} else {
						searchResults.classList.add("is-hidden");
					}
				} catch (err) {
					// Logged instead of swallowed: while api.search() was missing this
					// branch hid the dropdown with no trace of a broken feature.
					console.error("[app] search failed:", err);
					searchResults.classList.add("is-hidden");
				}
			}, 300);
		});

		searchInput.addEventListener("blur", () => {
			// Delay hiding to allow click on results
			setTimeout(() => {
				searchResults.classList.add("is-hidden");
				searchResultIndex = -1;
			}, 150);
		});
	}

	function renderSearchResultMeta(r) {
		return `
			<div class="search-result-meta">
				<span>${escapeHtml(r.collectionName || r.collection)}</span>
				${r.date ? `<span>${escapeHtml(r.date)}</span>` : ""}
				${r.status ? `<span class="entry-status ${escapeHtml(r.status)}">${escapeHtml(r.status)}</span>` : ""}
			</div>`;
	}

	function renderSearchResults(results, container) {
		if (!results || results.length === 0) {
			container.innerHTML = '<div class="search-empty">No results found.</div>';
			return;
		}

		container.innerHTML = results
			.map(
				(r) => `
            <div class="search-result-item" data-collection="${escapeHtml(r.collection)}" data-slug="${escapeHtml(r.slug)}">
                <div class="search-result-title">${escapeHtml(r.title || r.slug)}</div>
                ${renderSearchResultMeta(r)}
            </div>
        `,
			)
			.join("");

		// Add click handlers
		for (const item of container.querySelectorAll(".search-result-item")) {
			item.addEventListener("click", () => {
				const collection = item.dataset.collection;
				const slug = item.dataset.slug;
				// Navigate to the entry edit view
				router.navigate(`/collections/${collection}/entries/${slug}`);
				document.getElementById("global-search").value = "";
				container.style.display = "none";
			});
		}
	}

	// ── Mobile Sidebar Toggle ────────────────────────────────

	let sidebarTrapRelease = null;
	let sidebarReturnFocus = null;

	const toggleSidebar = (el) => {
		const sidebar = document.querySelector(".sidebar");
		const overlay = document.getElementById("sidebar-overlay");
		if (!sidebar) return;

		if (sidebar.classList.contains("open")) {
			closeSidebar();
			return;
		}

		sidebar.classList.add("open");
		if (overlay) overlay.style.display = "block";
		document.body.style.overflow = "hidden";
		sidebarReturnFocus =
			el || document.getElementById("hamburger-btn") || document.activeElement;
		const firstControl = sidebar.querySelector(
			'a[href], button, input, select, textarea, [tabindex]:not([tabindex="-1"])',
		);
		firstControl?.focus();
		if (typeof window.trapDialogFocus === "function") {
			sidebarTrapRelease = window.trapDialogFocus(
				sidebar,
				closeSidebar,
				() => sidebar.classList.contains("open"),
			);
		}
	};
	registerAction("toggleSidebar", toggleSidebar);

	function closeSidebar() {
		const sidebar = document.querySelector(".sidebar");
		const overlay = document.getElementById("sidebar-overlay");
		const wasOpen = sidebar?.classList.contains("open");
		if (!wasOpen && !sidebarTrapRelease && !sidebarReturnFocus) return;
		sidebar?.classList.remove("open");
		if (overlay) overlay.style.display = "none";
		document.body.style.overflow = "";
		if (sidebarTrapRelease) {
			sidebarTrapRelease();
			sidebarTrapRelease = null;
		}
		if (sidebarReturnFocus) {
			sidebarReturnFocus.focus();
			sidebarReturnFocus = null;
		}
	}

	// Close sidebar on route change (mobile/tablet)
	window.addEventListener("hashchange", () => {
		// Small delay so the route handler runs first
		setTimeout(closeSidebar, 50);
	});

	// Close sidebar when overlay is clicked
	document.addEventListener("DOMContentLoaded", () => {
		const overlay = document.getElementById("sidebar-overlay");
		if (overlay) {
			overlay.addEventListener("click", closeSidebar);
		}
	});

	// The export seam (issue #111): init() calls the three init-time
	// helpers — the seam read resolves at interaction time (init runs at
	// DOMContentLoaded or after parse; the components glob loads with the
	// synchronous scripts, so the seam exists before init reads it).
	window.PanelChrome = {
		initGlobalSearch,
		initLocaleSwitcher,
		checkForUpdateNotification,
	};
})();
