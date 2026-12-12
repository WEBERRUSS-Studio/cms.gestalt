'use strict';

const fs = require('fs');
const path = require('path');

const PANEL_CSS = path.join(__dirname, '..', 'panel', 'css');
const LINKS_PHP = path.join(__dirname, '..', 'panel', 'css-links.php');

/**
 * GODFILE-19 — the panel's stylesheet set, concatenated in the contract
 * order (panel/css-links.php — the cascade contract).
 *
 * The admin.css split was byte-identical and order-preserving, so the
 * concatenation IS the original admin.css content: every assertion written
 * against "admin.css" behaves exactly as before — the specs that measure a
 * rule, a token or a count search the whole set, which is what "admin.css"
 * meant while it was one file.
 */
function readPanelCss() {
	const listSrc = fs.readFileSync(LINKS_PHP, 'utf8');
	const block = listSrc.slice(listSrc.indexOf('return ['));
	if (block === '') {
		throw new Error('panel/css-links.php carries no return list — the contract is broken');
	}
	const sheets = [...block.matchAll(/'([^']+)'/g)].map((m) => m[1]);
	if (sheets.length === 0) {
		throw new Error('panel/css-links.php carries no stylesheets — the contract list is empty');
	}
	return sheets
		.map((sheet) => fs.readFileSync(path.join(PANEL_CSS, sheet), 'utf8'))
		.join('');
}

module.exports = { readPanelCss, PANEL_CSS, LINKS_PHP };