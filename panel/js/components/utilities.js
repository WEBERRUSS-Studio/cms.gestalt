/**
 * GODFILE-22 stage 1 — Utilities (issue #130).
 *
 * The linchpin region of the stage-1 map (the map measured 376; the region
 * as it stood at 25e5955d is 387 lines, 5 906–6 292) moved verbatim out of
 * app.js: escapeHtml, the file-type helpers (getFileIcon,
 * getFileTypeCategory, fileTypeLabel, acceptAllows), setActiveNav,
 * setBreadcrumbs + panelHref, the toast system (showToast,
 * updateToastLiveRegion), the loading overlay (showLoading, hideLoading,
 * cancelLoading) and copyUrl.
 *
 * Stage 2 (issue #156) extends the file family: the file/image src helpers
 * (fileDisplaySrc, imagePreviewSrc) — the stage-2 tangle's pure utility
 * move, the map's "the utility moves to its own module first, then the
 * consumers cut". Both are pure: the only external name is window.BASE_URL.
 * AST-measured precondition (the cut-11 pattern): zero
 * load-time references to either name in app.js or any component — every
 * consumer resolves through the publications at call time, the escapeHtml
 * precedent.
 *
 * Seam decision (AST-measured before the move):
 * - The region's only app.js closure reference is navLinks (setActiveNav's
 *   link list): the component resolves it against the same static DOM query
 *   (the ".nav-link" links are static markup in panel/index.php), captured
 *   at load time exactly as app.js captured it — one declared resolution.
 * - registerAction, i18n and icon stay bare window globals resolved at call
 *   time (app.js sets window.registerAction; i18n.js and icons.js publish
 *   theirs) — the blockEditor.js load-contract idiom.
 * - Every window publication the region owned moves with it:
 *   window.escapeHtml, the five cut-9 enablement seams, window.setBreadcrumbs,
 *   window.showToast/showLoading/hideLoading. The panel-globals rows are
 *   name-keyed and survive (the seam scan covers components/).
 * - Load order: utilities.js is the last component alphabetically, so the
 *   AST measurement pinned the precondition — zero load-time references to
 *   the region's names in app.js or any component; blockEditor.js's
 *   load-time dep capture (initBlockModel({ escapeHtml, i18n })) runs via
 *   the dynamic import inside initRoutes, after the components glob.
 */
(() => {
	// The one declared resolution — see the header (navLinks: the region's
	// only app.js closure reference; the same static query, same capture).
	const navLinks = document.querySelectorAll(".nav-link");

	// ── Utilities ────────────────────────────────────────────

	function escapeHtml(str) {
		const div = document.createElement("div");
		div.textContent = String(str ?? "");
		// Escape " and ' too: values land in double- AND single-quoted
		// attributes (data-params='{"slug':…}'), and textContent only covers & < >.
		return div.innerHTML.replace(/"/g, "&quot;").replace(/'/g, "&#39;");
	}

	// Expose globally for component scripts (entryEditor.js)
	window.escapeHtml = escapeHtml;

	function getFileIcon(ext) {
		const map = {
			jpg: "🖼",
			jpeg: "🖼",
			png: "🖼",
			gif: "🖼",
			svg: "🖼",
			webp: "🖼",
			pdf: "📄",
			doc: "📝",
			docx: "📝",
			txt: "📝",
			zip: "📦",
			rar: "📦",
			"7z": "📦",
			tar: "📦",
			gz: "📦",
			mp4: "🎬",
			mov: "🎬",
			avi: "🎬",
			webm: "🎬",
			mp3: "🎵",
			wav: "🎵",
			ogg: "🎵",
			flac: "🎵",
		};
		return map[(ext || "").toLowerCase()] || "📄";
	}

	function getFileTypeCategory(ext) {
		const extLower = (ext || "").toLowerCase();
		const categories = {
			image: ["jpg", "jpeg", "png", "gif", "svg", "webp", "bmp", "ico", "avif"],
			document: [
				"pdf",
				"doc",
				"docx",
				"txt",
				"rtf",
				"odt",
				"xls",
				"xlsx",
				"csv",
				"md",
				"html",
				"htm",
				"xml",
				"json",
				"yml",
				"yaml",
			],
			video: ["mp4", "mov", "avi", "webm", "mkv", "flv"],
			audio: ["mp3", "wav", "ogg", "flac", "aac", "wma"],
			archive: ["zip", "rar", "7z", "tar", "gz", "bz2"],
		};
		for (const [category, extensions] of Object.entries(categories)) {
			if (extensions.includes(extLower)) return category;
		}
		return "other";
	}

	/**
	 * Badge label for a file-type category. The category itself stays the CSS hook
	 * (`file-type-badge image`); only the label the user reads is translated.
	 * Unknown categories fall back to the generic key instead of rendering a raw one.
	 */
	function fileTypeLabel(category) {
		const key = `file.type_${category}`;
		const value = i18n.t(key);
		return value === key ? i18n.t("file.type_other") : value;
	}

	/**
	 * Extension vocabulary behind an accept declaration — the same table the
	 * core uses in Blueprint::acceptAllows(), kept in sync on purpose so the
	 * picker offers exactly what saving will accept (task E29).
	 */
	const ACCEPT_MEDIA_EXTENSIONS = {
		image: ["jpg", "jpeg", "png", "gif", "webp", "svg", "avif", "bmp", "tif", "tiff"],
		video: ["mp4", "webm", "mov", "m4v", "ogv", "avi"],
		audio: ["mp3", "wav", "ogg", "m4a", "flac", "aac"],
	};

	const ACCEPT_SUBTYPE_EXTENSIONS = {
		jpeg: ["jpg", "jpeg"],
		jpg: ["jpg", "jpeg"],
		png: ["png"],
		gif: ["gif"],
		webp: ["webp"],
		avif: ["avif"],
		svg: ["svg"],
		pdf: ["pdf"],
	};

	/**
	 * Does a filename satisfy an accept declaration?
	 *
	 * Declaration vocabulary is the HTML accept attribute: "image/*",
	 * "image/png", "application/pdf", ".png", or a comma separated union.
	 * An empty declaration accepts everything.
	 */
	function acceptAllows(accept, filename) {
		const declaration = (accept || "").trim();
		if (!declaration) return true;

		const dot = (filename || "").lastIndexOf(".");
		const ext = dot === -1 ? "" : filename.slice(dot + 1).toLowerCase();

		return declaration
			.split(",")
			.map((rule) => rule.trim())
			.filter(Boolean)
			.some((rule) => {
				if (rule.startsWith(".")) return ext === rule.slice(1).toLowerCase();
				if (!rule.includes("/")) return false;

				const [mediaType, subtype] = rule.split("/", 2);
				if (subtype === "*") {
					const allowed = ACCEPT_MEDIA_EXTENSIONS[mediaType] || [];
					return ext !== "" && allowed.includes(ext);
				}
				const allowed = ACCEPT_SUBTYPE_EXTENSIONS[subtype] || [];
				return allowed.includes(ext);
			});
	}

	function setActiveNav(route) {
		navLinks.forEach((l) => {
			const isActive = l.dataset.route === route;
			l.classList.toggle("active", isActive);
			if (isActive) {
				l.setAttribute("aria-current", "page");
			} else {
				l.removeAttribute("aria-current");
			}
		});
	}

	// GODFILE-22 stage 1 (issue #130): the enablement seams — the five
	// panel helpers the stage-1 map's remaining regions resolve through
	// window at call time (R8d Password Change needs setActiveNav; the
	// file-area cuts need the other four). Function declarations hoist, so
	// the publications sit next to the end of the group; the existing
	// consumers (the ctx factories) keep their closure injection untouched.
	window.setActiveNav = setActiveNav;
	window.getFileIcon = getFileIcon;
	window.getFileTypeCategory = getFileTypeCategory;
	window.fileTypeLabel = fileTypeLabel;
	window.acceptAllows = acceptAllows;

	// GODFILE-22 stage 2 (issue #156): the file/image src helpers — the
	// stage-2 tangle's pure utility move. fileDisplaySrc routes the API's
	// portable root-absolute uploads references through window.BASE_URL;
	// imagePreviewSrc resolves an image field value (URL, absolute path, or
	// bare filename) to a displayable src. app.js's callers (the field
	// renderer, the Files area, the lightbox, the image-field preview
	// action) and the two ctx factories resolve them through the
	// publications at call time.
	/**
	 * Panel-safe display src for an uploads reference from the files API.
	 * The API returns portable root-absolute paths ('/uploads/x.jpg'), which
	 * only resolve when the install lives at the web root. Behind the
	 * production proxy the project root is a subpath, so route the reference
	 * through window.BASE_URL (derived proxy-proof from location.pathname).\n\t * Legacy BASE_URL-prefixed values and external URLs pass
	 * through unchanged — the /uploads/ segment marks the portable part.
	 */
	function fileDisplaySrc(url) {
		if (!url || typeof url !== "string") return url;
		const uploadsAt = url.indexOf("/uploads/");
		if (uploadsAt === -1) return url;
		return (window.BASE_URL || "") + url.slice(uploadsAt);
	}
	window.fileDisplaySrc = fileDisplaySrc;

	/**
	 * One image field value as its parts (EDT-03, Decision 0077): the value
	 * is the bare path or the JSON shape {"path": …, "focus": [x, y]} with
	 * 0..1 coordinates — both arrive here as the string the text input
	 * holds. Anything that is not our JSON stands as its own path; the
	 * server-side validator gives the verdict, the panel only renders.
	 */
	function parseImageFieldValue(value) {
		if (typeof value !== "string") return { path: "", focus: null };
		const s = value.trim();
		if (s.startsWith("{")) {
			try {
				const obj = JSON.parse(s);
				if (obj && typeof obj.path === "string") {
					let focus = null;
					if (
						Array.isArray(obj.focus) &&
						obj.focus.length === 2 &&
						typeof obj.focus[0] === "number" &&
						typeof obj.focus[1] === "number"
					) {
						focus = {
							x: Math.min(1, Math.max(0, obj.focus[0])),
							y: Math.min(1, Math.max(0, obj.focus[1])),
						};
					}
					return { path: obj.path.trim(), focus };
				}
			} catch (err) {
				// Not our shape — the string stands as the path.
			}
		}
		return { path: s, focus: null };
	}
	window.parseImageFieldValue = parseImageFieldValue;

	/**
	 * Resolve an image field value (URL, absolute path, or bare filename)
	 * to a displayable src for preview thumbnails.
	 */
	function imagePreviewSrc(value) {
		if (!value || typeof value !== "string") return "";
		value = parseImageFieldValue(value).path;
		if (!value) return "";
		if (/^(https?:)?\/\//.test(value)) return value;
		const base = window.BASE_URL || "";
		if (value.startsWith("/")) {
			// Base-relative Pfade (portables Speicherformat, z. B. /uploads/x.jpg)
			// fürs Preview präfixen; bereits präfixte Alt-Werte unverändert lassen.
			return base && !value.startsWith(base + "/") ? base + value : value;
		}
		return `${base}/uploads/${value}`;
	}
	window.imagePreviewSrc = imagePreviewSrc;

	// Breadcrumb hrefs are panel routes ("/pages", "/collections/news") and the
	// panel router is hash-based. A root-absolute href leaves the panel in a
	// subdirectory install: /gestalt-dev/panel/ + /pages hits the site root.
	function panelHref(href) {
		const raw = String(href || "");
		return raw.startsWith("/") ? `#${raw}` : raw;
	}

	window.setBreadcrumbs = function setBreadcrumbs(crumbs) {
		const el = document.getElementById("breadcrumbs");
		if (!el) return;
		el.textContent = "";
		if (!crumbs || crumbs.length === 0) {
			el.hidden = true;
			return;
		}
		el.hidden = false;
		// Built with the DOM API, not an HTML string: labels and hrefs are then
		// inert by construction, so no escaping step can be forgotten here.
		crumbs.forEach((crumb, i) => {
			if (i === crumbs.length - 1) {
				const current = document.createElement("span");
				current.className = "current";
				current.textContent = crumb.label;
				el.appendChild(current);
				return;
			}
			const link = document.createElement("a");
			link.href = panelHref(crumb.href);
			link.textContent = crumb.label;
			el.appendChild(link);
			const separator = document.createElement("span");
			separator.className = "separator";
			separator.setAttribute("aria-hidden", "true");
			separator.textContent = "/";
			el.appendChild(separator);
		});
	};

	/**
	 * Show a toast notification with icon, type, and auto-dismiss progress bar.
	 * @param {string} message - The message text
	 * @param {string} [type='info'] - Type: success, error, warning, info
	 * @param {number} [duration=4000] - Auto-dismiss duration in ms
	 */
	function showToast(message, type, duration) {
		type = type || "info";
		duration = duration || 4000;

		// Ensure toast container exists
		let container = document.querySelector(".toast-container");
		if (!container) {
			container = document.createElement("div");
			container.className = "toast-container";
			document.body.appendChild(container);
		}

		const toast = document.createElement("div");
		toast.className = `toast ${type}`;

		const toastIconName = {
			success: "circle-check",
			error: "circle-x",
			warning: "triangle-alert",
			info: "info",
		};

		// PANELUI-14 (issue #514): the toast titles come from the catalog —
		// the hardcoded English map sat outside it while the wave's sites
		// were being wired.
		const titles = {
			success: i18n.t("toast.title_success"),
			error: i18n.t("toast.title_error"),
			warning: i18n.t("toast.title_warning"),
			info: i18n.t("toast.title_info"),
		};

		toast.innerHTML = `
            ${icon(toastIconName[type] || "info", 20, { class: "toast-icon" })}
            <div class="toast-content">
                <div class="toast-title">${escapeHtml(titles[type] || titles.info)}</div>
                <div class="toast-message">${escapeHtml(message)}</div>
            </div>
            <button class="toast-close" data-action="manual:removeToast">
                ${icon("x", 18)}
            </button>
            <div class="toast-progress"></div>
        `;

		toast.setAttribute(
			"role",
			type === "error" || type === "warning" ? "alert" : "status",
		);
		toast.setAttribute(
			"aria-live",
			type === "error" || type === "warning" ? "assertive" : "polite",
		);
		container.appendChild(toast);

		// Update ARIA live region for screen readers
		updateToastLiveRegion(message, type);

		// Auto-dismiss with animation
		setTimeout(() => {
			toast.classList.add("removing");
			setTimeout(() => toast.remove(), 300);
		}, duration);
	}

	/**
	 * Update the global ARIA live region for toast notifications.
	 * This ensures screen readers announce toast messages.
	 * @param {string} message - The toast message
	 * @param {string} type - The toast type
	 */
	function updateToastLiveRegion(message, type) {
		let liveRegion = document.getElementById("toast-live-region");
		if (!liveRegion) {
			liveRegion = document.createElement("div");
			liveRegion.id = "toast-live-region";
			liveRegion.setAttribute("aria-live", "polite");
			liveRegion.setAttribute("aria-atomic", "true");
			liveRegion.className = "sr-only";
			liveRegion.style.position = "absolute";
			liveRegion.style.width = "1px";
			liveRegion.style.height = "1px";
			liveRegion.style.margin = "-1px";
			liveRegion.style.padding = "0";
			liveRegion.style.overflow = "hidden";
			liveRegion.style.clip = "rect(0, 0, 0, 0)";
			liveRegion.style.whiteSpace = "nowrap";
			liveRegion.style.border = "0";
			document.body.appendChild(liveRegion);
		}

		// Prefix with type for context
		const prefix =
			type === "error"
				? "Error: "
				: type === "warning"
					? "Warning: "
					: type === "success"
						? "Success: "
						: "";
		liveRegion.textContent = prefix + message;

		// Clear after announcement (so repeated messages get announced)
		setTimeout(() => {
			liveRegion.textContent = "";
		}, 1000);
	}

	// Expose globally for component scripts (entryEditor.js)
	window.showToast = showToast;

	/**
	 * Show a full-screen loading overlay.
	 */
	function showLoading(withCancel) {
		let overlay = document.querySelector(".loading-overlay");
		if (!overlay) {
			overlay = document.createElement("div");
			overlay.className = "loading-overlay";
			overlay.setAttribute("role", "status");
			overlay.setAttribute("aria-label", i18n.t("panel.loading"));

			let cancelButton = "";
			if (withCancel) {
				cancelButton =
					'<button class="loading-cancel-btn" data-action="cancelLoading">Cancel</button>';
			}

			overlay.innerHTML =
				'<div class="spinner" aria-hidden="true"></div>' +
				'<span class="sr-only">Loading…</span>' +
				cancelButton;
			document.body.appendChild(overlay);
		}
	}

	/**
	 * Hide the loading overlay.
	 */
	function hideLoading() {
		const overlay = document.querySelector(".loading-overlay");
		if (overlay) overlay.remove();
	}

	// Expose globally for component scripts (entryEditor.js)
	window.showLoading = showLoading;
	window.hideLoading = hideLoading;

	const cancelLoading = () => {
		hideLoading();
	};
	registerAction("cancelLoading", cancelLoading);

	/**
	 * Copy a URL to clipboard and show visual feedback.
	 * @param {string} url - The URL to copy
	 * @param {HTMLElement} btn - The button element for feedback
	 */
	const copyUrl = async (url, btn) => {
		try {
			await navigator.clipboard.writeText(url);
			btn.classList.add("copied");
			const originalHtml = btn.innerHTML;
			btn.innerHTML = icon("check", 18);
			showToast(i18n.t("toast.url_copied"), "success", 2000);
			setTimeout(() => {
				btn.classList.remove("copied");
				btn.innerHTML = originalHtml;
			}, 1500);
		} catch {
			// Fallback for older browsers
			const textarea = document.createElement("textarea");
			textarea.value = url;
			document.body.appendChild(textarea);
			textarea.select();
			document.execCommand("copy");
			document.body.removeChild(textarea);
			btn.classList.add("copied");
			showToast(i18n.t("toast.url_copied"), "success", 2000);
			setTimeout(() => btn.classList.remove("copied"), 1500);
		}
	};
	registerAction("copyUrl", copyUrl);

	// PANELUI-16 (issue #518): the dates the panel prints in its own locale
	// — the browser's default locale is not the panel's. An unparseable
	// value falls back to the raw string (the badge still names the entry);
	// empty values stay empty. The badge sites (routes/collections.js,
	// components/entrySort.js) resolve the publication bare at call time —
	// the imagePreviewSrc precedent.
	function formatPanelDateTime(value) {
		const date = new Date(value || "");
		if (Number.isNaN(date.getTime())) {
			return String(value ?? "");
		}
		return date.toLocaleString(i18n.getLocale());
	}
	window.formatPanelDateTime = formatPanelDateTime;
})();
