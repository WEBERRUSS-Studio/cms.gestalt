/**
 * icons.js — Lucide icon rendering helper for the admin panel.
 * Requires the lucide UMD bundle to be loaded before this script.
 */

(function () {
    'use strict';

    function toPascalCase(name) {
        return name.split('-').map(function (w) {
            return w.charAt(0).toUpperCase() + w.slice(1);
        }).join('');
    }

    function renderNode(node) {
        var tag = node[0];
        var attrs = node[1] || {};
        var children = Array.isArray(node[2]) ? node[2] : [];
        var attrStr = Object.keys(attrs).map(function (k) {
            return k + '="' + String(attrs[k]).replace(/&/g, '&amp;').replace(/"/g, '&quot;') + '"';
        }).join(' ');
        // Guard against non-array children (defensive programming for recursive calls)
        var childStr = Array.isArray(children) ? children.map(renderNode).join('') : '';
        return '<' + tag + (attrStr ? ' ' + attrStr : '') + '>' + childStr + '</' + tag + '>';
    }

    /**
     * Render a Lucide icon as an SVG string.
     * @param {string} name  Lucide icon name in kebab-case (e.g. 'file-text')
     * @param {number} size  Width and height in pixels (default 18)
     * @param {object} extra Extra SVG attributes (e.g. { class: 'my-icon' })
     * @returns {string} SVG markup string, or '' if icon not found
     */
    window.icon = function (name, size, extra) {
        if (size === undefined || size === null) size = 18;
        var key = toPascalCase(name);
        var iconDef = window.lucide && window.lucide[key];
        if (!iconDef) return '';
        var tag = iconDef[0];
        var baseAttrs = iconDef[1] || {};
        var children = Array.isArray(iconDef[2]) ? iconDef[2] : [];
        var attrs = {};
        var k;
        for (k in baseAttrs) {
            if (Object.prototype.hasOwnProperty.call(baseAttrs, k)) attrs[k] = baseAttrs[k];
        }
        attrs.width = size;
        attrs.height = size;
        if (extra) {
            for (k in extra) {
                if (Object.prototype.hasOwnProperty.call(extra, k)) attrs[k] = extra[k];
            }
        }
        return renderNode([tag, attrs, children]);
    };

    // Replace any <i data-lucide="..."> elements already present in static HTML
    function initStaticIcons() {
        if (window.lucide && window.lucide.createIcons) {
            window.lucide.createIcons();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initStaticIcons);
    } else {
        initStaticIcons();
    }

})();
