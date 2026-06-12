/**
 * icons.js — Lucide icon rendering helper for the admin panel.
 * Requires the lucide UMD bundle to be loaded before this script.
 */

(() => {
	function toPascalCase(name) {
		return name
			.split("-")
			.map((w) => w.charAt(0).toUpperCase() + w.slice(1))
			.join("");
	}

	function renderNode(node) {
		const tag = node[0];
		const attrs = node[1] || {};
		const children = Array.isArray(node[2]) ? node[2] : [];
		const attrStr = Object.keys(attrs)
			.map((k) => {
				return (
					k +
					'="' +
					String(attrs[k]).replace(/&/g, "&amp;").replace(/"/g, "&quot;") +
					'"'
				);
			})
			.join(" ");
		// Guard against non-array children (defensive programming for recursive calls)
		const childStr = Array.isArray(children)
			? children.map(renderNode).join("")
			: "";
		return (
			"<" +
			tag +
			(attrStr ? " " + attrStr : "") +
			">" +
			childStr +
			"</" +
			tag +
			">"
		);
	}

	/**
	 * Render a Lucide icon as an SVG string.
	 * @param {string} name  Lucide icon name in kebab-case (e.g. 'file-text')
	 * @param {number} size  Width and height in pixels (default 18)
	 * @param {object} extra Extra SVG attributes (e.g. { class: 'my-icon' })
	 * @returns {string} SVG markup string, or '' if icon not found
	 */
	window.icon = (name, size, extra) => {
		if (size === undefined || size === null) size = 18;
		const key = toPascalCase(name);
		const iconDef = window.lucide && window.lucide[key];
		if (!iconDef || !Array.isArray(iconDef)) return "";
		let children, attrs;
		if (typeof iconDef[0] === "string") {
			// Lucide 0.x format: ["svg", attrs, children]
			attrs = {};
			for (const k in iconDef[1] || {}) {
				if (Object.hasOwn(iconDef[1], k)) attrs[k] = iconDef[1][k];
			}
			children = Array.isArray(iconDef[2]) ? iconDef[2] : [];
		} else {
			// Lucide 1.x format: [[child], [child], ...] — wrap in SVG manually
			attrs = {
				xmlns: "http://www.w3.org/2000/svg",
				viewBox: "0 0 24 24",
				fill: "none",
				stroke: "currentColor",
				"stroke-width": "2",
				"stroke-linecap": "round",
				"stroke-linejoin": "round",
			};
			children = iconDef;
		}
		attrs.width = size;
		attrs.height = size;
		if (extra) {
			for (const k in extra) {
				if (Object.hasOwn(extra, k)) attrs[k] = extra[k];
			}
		}
		return renderNode(["svg", attrs, children]);
	};

	// Replace any <i data-lucide="..."> elements already present in static HTML
	function initStaticIcons() {
		if (window.lucide && window.lucide.createIcons) {
			window.lucide.createIcons();
		}
	}

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", initStaticIcons);
	} else {
		initStaticIcons();
	}
})();
