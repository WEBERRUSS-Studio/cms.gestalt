/**
 * Collapsible form sections (accordion) for the panel.
 *
 * Each emitter renders a section as:
 *   <div class="form-section" data-section="<label>">
 *     <h3 class="form-section-header">
 *       <button type="button" class="form-section-toggle">…</button>
 *     </h3>
 *     <div class="form-section-fields">…</div>
 *   </div>
 *
 * enhance(root, scope) wires that up:
 * - gives every section an id (for aria-controls),
 * - persists the open/closed state per (scope, title) in localStorage,
 *   default expanded,
 * - makes the header button the single toggle target (one delegated
 *   listener per root),
 * - force-expands a section holding the first field error, so the error is
 *   never invisible behind a collapsed header.
 *
 * Pure wiring — no HTML is built here, so the static structure stays in
 * the emitters. Loaded via <script> and exposed as window.FormSections.
 */
(() => {
	const KEY = "cms.formSection.";

	function storageKey(scope, title) {
		if (!scope || !title) return null;
		return `${KEY}${scope}:${title}`;
	}

	function loadExpanded(key) {
		if (!key) return true;
		try {
			const value = window.localStorage.getItem(key);
			return value === null ? true : value === "1";
		} catch {
			return true;
		}
	}

	function saveExpanded(key, expanded) {
		if (!key) return;
		try {
			window.localStorage.setItem(key, expanded ? "1" : "0");
		} catch {
			// Storage unavailable (private mode) — the toggle still works for
			// this page load; it just does not persist.
		}
	}

	function slugify(text) {
		const slug = String(text)
			.trim()
			.toLowerCase()
			.replace(/[^a-z0-9]+/g, "-")
			.replace(/^-+|-+$/g, "");
		return slug.slice(0, 64) || "section";
	}

	function applyState(section, toggle, expanded) {
		section.classList.toggle("is-collapsed", !expanded);
		toggle.setAttribute("aria-expanded", String(expanded));
	}

	function wireSection(section, scope) {
		const title = section.dataset.section;
		const toggle = section.querySelector(".form-section-toggle");
		const fields = section.querySelector(".form-section-fields");
		if (!toggle || !fields) return;

		const id = `form-section-${slugify(scope + "-" + (title || "section"))}`;
		if (!section.id) section.id = id;
		if (!fields.id) fields.id = `${id}-fields`;

		toggle.setAttribute("aria-controls", fields.id);
		const key = storageKey(scope, title);
		section.dataset.scope = scope;

		const expanded = loadExpanded(key);
		applyState(section, toggle, expanded);

		// A section holding a field error must not render collapsed — the
		// error would be invisible and unactionable.
		if (!expanded && fields.querySelector(".field-error")) {
			applyState(section, toggle, true);
			saveExpanded(key, true);
		}
	}

	function bindOnce(root) {
		if (!root || root.dataset.formSectionsBound === "true") return;
		root.dataset.formSectionsBound = "true";
		root.addEventListener("click", (event) => {
			const toggle = event.target.closest(".form-section-toggle");
			if (!toggle || !root.contains(toggle)) return;
			const section = toggle.closest(".form-section");
			if (!section) return;
			// Flip the CURRENT state: an expanded section (no is-collapsed)
			// becomes collapsed, a collapsed one becomes expanded again.
			const expanded = section.classList.contains("is-collapsed");
			const key = storageKey(section.dataset.scope, section.dataset.section);
			applyState(section, toggle, expanded);
			saveExpanded(key, expanded);
		});
	}

	function enhance(root, scope) {
		if (!root || !root.querySelectorAll) return;
		bindOnce(root);
		const scopeKey = scope || "default";
		root.querySelectorAll(".form-section").forEach((section) => {
			wireSection(section, scopeKey);
		});
	}

	window.FormSections = { enhance };
})();

if (typeof module !== "undefined" && module.exports) {
	module.exports = {
		enhance: (...args) => window.FormSections.enhance(...args),
	};
}
