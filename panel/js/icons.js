/**
 * icons.js — Lucide icon rendering helper for the admin panel.
 * Requires the lucide UMD bundle to be loaded before this script.
 */

(() => {
	"use strict";

	function toPascalCase(name) {
		return name
			.split("-")
			.map((w) => w.charAt(0).toUpperCase() + w.slice(1))
			.join("");
	}

	function renderNode(node) {
		var tag = node[0];
		var attrs = node[1] || {};
		var children = Array.isArray(node[2]) ? node[2] : [];
		var attrStr = Object.keys(attrs)
			.map(
				(k) =>
					k +
					'="' +
					String(attrs[k]).replace(/&/g, "&amp;").replace(/"/g, "&quot;") +
					'"',
			)
			.join(" ");
		// Guard against non-array children (defensive programming for recursive calls)
		var childStr = Array.isArray(children)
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
	 * @param {number} [size=18]  Width and height in pixels
	 * @param {object} [extra]  Extra SVG attributes (e.g. { class: 'my-icon' })
	 * @returns {string} SVG markup string, or '' if icon not found
	 */
	function icon(name, size, extra) {
		if (size == null) size = 18;
		var key = toPascalCase(name);
		var iconDef = window.lucide && window.lucide[key];
		if (!iconDef || !Array.isArray(iconDef)) return "";
		var children, attrs;
		if (typeof iconDef[0] === "string") {
			// Lucide 0.x format: ["svg", attrs, children]
			attrs = {};
			for (var k in iconDef[1] || {}) {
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
			for (var ek in extra) {
				if (Object.hasOwn(extra, ek)) attrs[ek] = extra[ek];
			}
		}
		return renderNode(["svg", attrs, children]);
	}

	window.icon = icon;

	/**
	 * Replace a single <i data-lucide="..."> element with its SVG icon.
	 * Uses DOMParser to produce a valid DOM node (no outerHTML).
	 */
	function replaceIconElement(el) {
		var name = el.getAttribute("data-lucide");
		var size =
			parseInt(el.getAttribute("width") || el.getAttribute("data-size"), 10) ||
			18;
		var svgStr = icon(name, size);
		if (!svgStr) return;
		var doc = new DOMParser().parseFromString(svgStr, "image/svg+xml");
		var svgEl = doc.documentElement;
		// Preserve attributes from the original <i> (e.g. class, aria-hidden, id)
		// that aren't already set on the generated <svg>, so styling hooks like
		// class="search-icon" survive the swap.
		for (var i = 0; i < el.attributes.length; i++) {
			var attr = el.attributes[i];
			if (attr.name === "data-lucide" || attr.name === "data-size") continue;
			if (!svgEl.hasAttribute(attr.name)) {
				svgEl.setAttribute(attr.name, attr.value);
			}
		}
		if (el.parentNode) {
			el.parentNode.replaceChild(svgEl, el);
		}
	}

	// Replace any <i data-lucide="..."> elements already present in static HTML.
	// NOTE: lucide.createIcons() in v1.x renders <path> directly into <i> without
	// an <svg> wrapper, producing invalid markup. Use window.icon() instead, which
	// correctly wraps icon children in a proper <svg> element.
	function initStaticIcons() {
		document.querySelectorAll("[data-lucide]").forEach(replaceIconElement);
	}

	// Re-render icons after dynamic content is injected into the DOM.
	// Call this after any innerHTML assignment that contains data-lucide elements.
	window.renderIcons = (container) => {
		var scope = container || document;
		scope.querySelectorAll("[data-lucide]").forEach(replaceIconElement);
	};

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", initStaticIcons);
	} else {
		initStaticIcons();
	}
})();
