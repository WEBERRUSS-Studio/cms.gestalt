/**
 * Panel-Helper — die wiederkehrenden Griffe ins Admin-UI.
 *
 * Selektoren folgen bewusst den stabilen Ankern des Panels: ids
 * (#login-form, #confirm-ok, #global-search), data-Attribute
 * ([data-route], [data-action], [data-i18n]) und Formular-names.
 * CSS-Klassen-only wird nur dort verwendet, wo das Panel keine
 * semantischeren Anker liefert (.toast, .loading-overlay).
 */

const cfg = require("./config");
const { USERS } = require("./users");

/** Pfad zur storageState-Datei einer Rolle. */
function stateFile(role) {
	return cfg.stateFor(role);
}

/** Browser-Kontext mit gespeicherter Session einer Rolle öffnen. */
async function openAs(browser, role, options = {}) {
	const context = await browser.newContext({ storageState: stateFile(role), ...options });
	return { context, page: await context.newPage() };
}

/** Direkt über das Anmeldeformular einloggen (für Auth-Szenarien). */
async function loginViaUi(page, username, password) {
	await page.fill("#username", username);
	await page.fill("#password", password);
	await page.click('button[type="submit"]');
}

/** Anmeldung mit den hinterlegten Zugangsdaten einer Rolle. */
async function login(page, role) {
	const user = USERS[role];
	await loginViaUi(page, user.username, user.password);
	return page;
}

/** Hash-Route anfahren und die fertige Ansicht abwarten. */
async function goto(page, hash) {
	await page.goto(`${cfg.PANEL_URL}${hashOf(hash)}`, { waitUntil: "domcontentloaded" });
	await waitReady(page);
}

/** Routen auch ohne führendes # annehmen; /panel/#/site ist die SPA-Form. */
function hashOf(hash) {
	if (hash === "" || hash === "/") {
		return "";
	}
	return hash.startsWith("#") ? hash : `#${hash}`;
}

/** Innerhalb der SPA navigieren (ohne kompletten Neuaufbau). */
async function navigate(page, hash) {
	await page.evaluate((h) => {
		window.location.hash = h;
	}, hashOf(hash));
	await waitReady(page);
}

/** Warten, bis das Content-Area gefüllt und kein Lade-Overlay aktiv ist. */
async function waitReady(page) {
	await page.waitForFunction(() => {
		const area = document.getElementById("content-area");
		if (!area || area.textContent.trim() === "") {
			return false;
		}
		const overlay = document.querySelector(".loading-overlay");
		return !overlay || overlay.classList.contains("is-hidden") || getComputedStyle(overlay).display === "none";
	}, null, { timeout: 15000 });
}

/** Sidebar-Link einer Route. */
function navLink(page, route) {
	return page.locator(`.nav-link[data-route="${route}"]`);
}

/** Toast-Benachrichtigung (erfolgreich/warnend/Fehler) abwarten. */
async function waitForToast(page, text = null, type = null) {
	const toast = page.locator(".toast").last();
	await toast.waitFor({ state: "visible", timeout: 10000 });
	if (type) {
		await expectClass(toast, `toast-${type}`);
	}
	if (text === null) {
		return (await toast.innerText()).trim();
	}
	await expectText(toast, text);
	return (await toast.innerText()).trim();
}

async function expectText(locator, text) {
	const content = (await locator.innerText()).toLowerCase();
	if (!content.includes(text.toLowerCase())) {
		throw new Error(`Erwartete Text „${text}“, gefunden: „${content.slice(0, 200)}“`);
	}
}

async function expectClass(locator, cls) {
	const attr = (await locator.getAttribute("class")) || "";
	if (!attr.includes(cls)) {
		throw new Error(`Erwartete Klasse „${cls}“, gefunden: „${attr}“`);
	}
}

/** Bestätigungsdialog annehmen oder abbrechen. */
async function confirmDialog(page, accept = true) {
	const dialog = page.locator("#confirm-dialog");
	await dialog.waitFor({ state: "visible", timeout: 10000 });
	await page.click(accept ? "#confirm-ok" : "#confirm-cancel");
	await dialog.waitFor({ state: "hidden", timeout: 10000 });
}

/** Prompt-Dialog (Namenseingabe) ausfüllen und bestätigen. */
async function promptDialog(page, value) {
	const dialog = page.locator("#prompt-dialog");
	await dialog.waitFor({ state: "visible", timeout: 10000 });
	await page.fill("#prompt-input", value);
	await page.click("#prompt-ok");
	await dialog.waitFor({ state: "hidden", timeout: 10000 });
}

/** Button im Content-Bereich, dessen Text (case-insensitive) passt. */
function buttonByText(page, text) {
	return page.locator("#content-area button", { hasText: new RegExp(escapeRegExp(text), "i") }).first();
}

function escapeRegExp(value) {
	return value.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
}

/** Eindeutiger Name für Testdaten, damit Läufe nicht kollidieren. */
let seq = 0;
function unique(prefix) {
	seq += 1;
	return `${prefix}-${Date.now().toString(36)}-${seq}`;
}

module.exports = {
	stateFile,
	openAs,
	login,
	loginViaUi,
	goto,
	hashOf,
	navigate,
	waitReady,
	navLink,
	waitForToast,
	confirmDialog,
	promptDialog,
	buttonByText,
	unique,
	expectText,
};
