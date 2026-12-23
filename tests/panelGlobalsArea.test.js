/**
 * GODFILE-22 stage 4 — Globals Area (issue #179).
 *
 * The Globals region moved out of app.js in two modules: the globals cards
 * (blueprintFieldRendering-style surface) live in components/globalsArea.js,
 * and the two pure payload helpers it carried live in
 * components/formDataPayload.js. This spec is the cut's net: the seam pins,
 * the card loaders (loadGlobalsCard, loadGlobalComponents) evaluated for real
 * through their window publications, the save flow (collectGlobalsFormData +
 * the validation gate through the registered handler), the settings-tab
 * switcher and the card toggle. The pure helpers' behaviour is pinned by
 * panelFormPayload (which runs them); here their publication is pinned.
 */

const fs = require("fs");
const path = require("path");

// tests/setup.js mocks the document DOM methods; the module resolves
// contentArea at load time and the loaders write into real slots — the house
// restoration (the panelGlobalsValidation / panelSettingsTabs shape).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.addEventListener = proto.addEventListener.bind(document);
global.document.removeEventListener = proto.removeEventListener.bind(document);

// CSS.escape is a browser global jsdom does not expose — shimmed (the
// panelGlobalsValidation shape). markGlobalsFieldErrors reads it.
if (typeof global.CSS === "undefined" || !global.CSS.escape) {
	global.CSS = { escape: (s) => String(s).replace(/["\\[\]]/g, (c) => "\\" + c) };
}

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const globalsSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "globalsArea.js"),
	"utf8",
);
const formDataSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "formDataPayload.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

// The content-area must exist BEFORE the module loads — it resolves it at
// load time (the fileArea.js pattern).
document.body.innerHTML = '<div id="content-area"></div>';
const contentArea = document.getElementById("content-area");

// The window globals the module resolves bare at call time.
const registered = {};
window.registerAction = jest.fn((name, fn) => {
	registered[name] = fn;
});
const api = {
	getCollection: jest.fn(),
	getEntry: jest.fn(),
	getComponents: jest.fn(),
	updateEntry: jest.fn(),
};
const store = {
	can: jest.fn(() => true),
	setGlobalsEntry: jest.fn((_name, entry) => entry),
	updateEntry: jest.fn(),
	refreshGlobalsEntryClaim: jest.fn(),
};
window.api = api;
window.store = store;
window.SaveConflict = { handle: jest.fn() };
window.showConfirm = jest.fn();
window.actionRegistry = { get: (name) => registered[name] };
window.i18n = { t: jest.fn((key, params) => (params ? `${key}|${JSON.stringify(params)}` : key)) };
window.escapeHtml = (s) =>
	String(s ?? "").replace(
		/[&<>"]/g,
		(c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c],
	);
window.showToast = jest.fn();
window.generateFieldHtml = jest.fn(
	(name, schema) => `<input name="${name}" data-gtype="${schema.type}">`,
);
window.validateForm = jest.fn(() => ({}));
window.showFieldError = jest.fn();
window.clearAllFieldErrors = jest.fn();
window.ExtensionCards = { toggleExtensionCard: jest.fn() };
window.SettingsTabs = {
	renderGeneralSettingsTab: jest.fn(),
	renderLanguagesSettingsTab: jest.fn(),
	renderSystemSettingsTab: jest.fn(),
};
window.lucide = { createIcons: jest.fn() };

beforeAll(() => {
	require(path.join(PANEL_JS, "components", "formDataPayload.js"));
	require(path.join(PANEL_JS, "components", "globalsArea.js"));
});

beforeEach(() => {
	jest.clearAllMocks();
	window.i18n = {
		t: jest.fn((key, params) => (params ? `${key}|${JSON.stringify(params)}` : key)),
	};
	window.generateFieldHtml = jest.fn(
		(name, schema) => `<input name="${name}" data-gtype="${schema.type}">`,
	);
	window.validateForm = jest.fn(() => ({}));
	window.showToast = jest.fn();
	window.ExtensionCards = { toggleExtensionCard: jest.fn() };
	window.SettingsTabs = {
		renderGeneralSettingsTab: jest.fn(),
		renderLanguagesSettingsTab: jest.fn(),
		renderSystemSettingsTab: jest.fn(),
	};
	store.can = jest.fn(() => true);
	store.updateEntry.mockReset();
	store.refreshGlobalsEntryClaim.mockClear();
	window.SaveConflict.handle.mockReset();
	window.showConfirm.mockReset();
	// Clean the dynamic slots; keep #content-area.
	for (const el of document.body.querySelectorAll("[id^='globals-slot-'], .globals-card, .extension-card")) {
		el.remove();
	}
});

/** A slot for a globals card. */
function makeSlot(name) {
	const slot = document.createElement("div");
	slot.id = `globals-slot-${name}`;
	document.body.appendChild(slot);
	return slot;
}

describe("the seam — registrations, publications, the region gone", () => {
	test("the module registers the 3 actions and publishes its surfaces", () => {
		for (const name of ["toggleGlobalsCard", "saveGlobalsCard", "switchSettingsTab"]) {
			expect(registered[name]).toBeInstanceOf(Function);
		}
		expect(typeof window.loadGlobalsCard).toBe("function");
		expect(typeof window.loadGlobalComponents).toBe("function");
		expect(typeof window.assembleFormDataPayload).toBe("function");
	});

	test("the region left app.js without a trace; the modules carry the code", () => {
		expect(appSource).not.toContain("function renderGlobalsFields");
		expect(appSource).not.toContain("function loadGlobalsCard");
		expect(appSource).not.toContain("function loadGlobalComponents");
		expect(appSource).not.toContain('registerAction("saveGlobalsCard"');
		expect(appSource).not.toContain("function assembleFormDataPayload");
		// The tombstones name the two modules.
		expect(wiringSource).toContain("components/globalsArea.js");
		expect(wiringSource).toContain("components/formDataPayload.js");
		expect(indexPhp).toContain("glob(__DIR__ . '/js/components/*.js')");
		// The modules carry the code.
		expect(globalsSource).toContain("function renderGlobalsFields(formSchema, entryData)");
		expect(globalsSource).toContain("async function loadGlobalsCard(name, editable)");
		expect(globalsSource).toContain("const switchSettingsTab = (tabName, el) =>");
		expect(formDataSource).toContain("function nestStructureInput(data, structureKeys, key, value)");
		expect(formDataSource).toContain("function assembleFormDataPayload(formData)");
	});

	test("the ctx factories read the loaders through the publications (bare, unchanged)", () => {
		// globalsRouteCtx still lists the two bare entries — they resolve
		// through the window publications at call time (no app.js change).
		expect(wiringSource).toContain("loadGlobalsCard,");
		expect(wiringSource).toContain("loadGlobalComponents,");
		expect(wiringSource).toContain("const globalsRouteCtx = () => ({");
	});
});

describe("loadGlobalsCard — the globals card", () => {
	test("renders the editable form with the save button", async () => {
		const slot = makeSlot("site");
		api.getCollection.mockResolvedValue({
			data: {
				formSchema: { title: { type: "text", label: "Title" } },
				entries: [{ id: "g1" }],
			},
		});
		await window.loadGlobalsCard("site", true);
		expect(slot.querySelector(".globals-form")).not.toBeNull();
		expect(slot.querySelector('[data-action="saveGlobalsCard"]')).not.toBeNull();
		// The field rendered through the generateFieldHtml stub.
		expect(slot.innerHTML).toContain('name="title"');
		expect(window.generateFieldHtml).toHaveBeenCalled();
		expect(store.setGlobalsEntry).toHaveBeenCalledWith("site", { id: "g1" });
		expect(window.lucide.createIcons).toHaveBeenCalled();
	});

	test("read-only: the note replaces the save button and the inputs disable", async () => {
		const slot = makeSlot("site");
		api.getCollection.mockResolvedValue({
			data: {
				formSchema: { title: { type: "text", label: "Title" } },
				entries: [{ id: "g1" }],
			},
		});
		await window.loadGlobalsCard("site", false);
		expect(slot.querySelector(".globals-readonly-note")).not.toBeNull();
		expect(slot.querySelector('[data-action="saveGlobalsCard"]')).toBeNull();
		const input = slot.querySelector("input");
		expect(input.disabled).toBe(true);
	});

	test("a fresh collection fetches the singleton; still none → the no-entry alert", async () => {
		const slot = makeSlot("site");
		api.getCollection.mockResolvedValue({ data: { formSchema: {}, entries: [] } });
		api.getEntry.mockResolvedValue({ data: { entry: null } });
		await window.loadGlobalsCard("site", true);
		expect(api.getEntry).toHaveBeenCalledWith("site", "globals");
		expect(slot.innerHTML).toContain("globals.no_entry");
	});

	test("a server error surfaces in the slot", async () => {
		const slot = makeSlot("site");
		api.getCollection.mockRejectedValue(new Error("boom"));
		await window.loadGlobalsCard("site", true);
		expect(slot.innerHTML).toContain("alert-error");
		expect(slot.innerHTML).toContain("boom");
	});

	test("no slot → no-op", async () => {
		api.getCollection.mockResolvedValue({ data: {} });
		await expect(window.loadGlobalsCard("absent", true)).resolves.not.toThrow();
		expect(api.getCollection).not.toHaveBeenCalled();
	});
});

describe("loadGlobalComponents — the components overview", () => {
	test("renders the table with used-by chips", async () => {
		const slot = document.createElement("div");
		slot.id = "globals-components-slot";
		document.body.appendChild(slot);
		api.getComponents.mockResolvedValue({
			data: {
				components: [{ name: "hero", file: "hero.php", usedBy: ["home", "about"] }],
			},
		});
		await window.loadGlobalComponents();
		expect(slot.querySelector(".components-table")).not.toBeNull();
		expect(slot.innerHTML).toContain("hero");
		expect(slot.innerHTML).toContain("components-used");
		slot.remove();
	});

	test("no components → the none message", async () => {
		const slot = document.createElement("div");
		slot.id = "globals-components-slot";
		document.body.appendChild(slot);
		api.getComponents.mockResolvedValue({ data: { components: [] } });
		await window.loadGlobalComponents();
		expect(slot.innerHTML).toContain("globals.components_none");
		slot.remove();
	});
});

describe("saveGlobalsCard — the save flow through the registered handler", () => {
	/** A globals card with a form the collect reads. */
	function makeCard() {
		document.body.insertAdjacentHTML(
			"beforeend",
			`<div class="globals-card"><div class="globals-card-body" id="globals-slot-site">
				<form class="globals-form">
					<div class="form-field"><input type="text" name="title" value="Hi"></div>
					<div class="form-field"><input type="checkbox" name="active" checked></div>
					<span class="globals-save-status"></span>
				</form>
			</div></div>`,
		);
		return document.querySelector(".globals-card");
	}

	test("a valid form collects and posts through the globals claim seam", async () => {
		const card = makeCard();
		store.updateEntry.mockResolvedValue({ success: true });
		await registered.saveGlobalsCard("site", "g1", card);
		// collectGlobalsFormData: checkbox → "1"/"0", text → value.
		expect(store.updateEntry).toHaveBeenCalledWith(
			"site",
			"g1",
			{ title: "Hi", active: "1" },
			{ claimFromGlobals: "site" },
		);
		expect(api.updateEntry).not.toHaveBeenCalled();
		expect(window.showToast).toHaveBeenCalledWith("globals.saved", "success");
		expect(card.querySelector(".globals-save-status").className).toContain("ok");
	});

	test("a validation failure blocks the request and names the count", async () => {
		const card = makeCard();
		window.validateForm = jest.fn(() => ({ title: "required" }));
		await registered.saveGlobalsCard("site", "g1", card);
		expect(store.updateEntry).not.toHaveBeenCalled();
		expect(window.showToast).toHaveBeenCalledWith(
			expect.stringContaining("page.validation_error"),
			"error",
			5000,
		);
		expect(window.showFieldError).toHaveBeenCalledWith("title", "required");
	});

	test("no edit permission → the access-denied status", async () => {
		const card = makeCard();
		store.can = jest.fn(() => false);
		await registered.saveGlobalsCard("site", "g1", card);
		expect(store.updateEntry).not.toHaveBeenCalled();
		expect(card.querySelector(".globals-save-status").textContent).toContain(
			"page.access_denied",
		);
	});

	test("a stale claim opens the decided conflict flow with reload and refresh callbacks", async () => {
		const card = makeCard();
		const conflict = {
			fields: ["title"],
			current: { title: "theirs" },
			version: "fresh-token",
			field_versions: { title: "fresh-field" },
		};
		store.updateEntry.mockResolvedValue({ success: false, status: 409, conflict });
		window.SaveConflict.handle.mockResolvedValue("keep");

		await registered.saveGlobalsCard("site", "g1", card);

		expect(window.SaveConflict.handle).toHaveBeenCalledWith(
			conflict,
			expect.objectContaining({ kind: "entry", formEl: card.querySelector(".globals-form") }),
		);
		const ctx = window.SaveConflict.handle.mock.calls[0][1];
		ctx.refreshClaim(conflict);
		expect(store.refreshGlobalsEntryClaim).toHaveBeenCalledWith("site", conflict);
		api.getCollection.mockResolvedValue({
			data: { formSchema: {}, entries: [{ id: "g1", version: "fresh-token" }] },
		});
		await ctx.reload();
		expect(api.getCollection).toHaveBeenCalledWith("site");
	});

	test("overwrite retries through the same globals save action", async () => {
		const card = makeCard();
		const conflict = { fields: ["title"], version: "fresh-token", field_versions: {} };
		store.updateEntry
			.mockResolvedValueOnce({ success: false, status: 409, conflict })
			.mockResolvedValueOnce({ success: true });
		window.SaveConflict.handle.mockImplementation(async (fresh, ctx) => {
			ctx.refreshClaim(fresh);
			await ctx.retry();
		});

		await registered.saveGlobalsCard("site", "g1", card);

		expect(store.updateEntry).toHaveBeenCalledTimes(2);
		expect(store.refreshGlobalsEntryClaim).toHaveBeenCalledWith("site", conflict);
	});

	test("a missing-claim 400 offers a reload instead of reporting success", async () => {
		const card = makeCard();
		store.updateEntry.mockResolvedValue({
			success: false,
			status: 400,
			errors: { version: "Load the entry again." },
		});
		window.showConfirm.mockResolvedValue(true);
		api.getCollection.mockResolvedValue({
			data: { formSchema: {}, entries: [{ id: "g1", version: "fresh-token" }] },
		});

		await registered.saveGlobalsCard("site", "g1", card);

		expect(window.showConfirm).toHaveBeenCalledWith("globals.reload_required");
		expect(api.getCollection).toHaveBeenCalledWith("site");
		expect(window.showToast).not.toHaveBeenCalledWith("globals.saved", "success");
	});
});

describe("switchSettingsTab + toggleGlobalsCard — the registered interactions", () => {
	test("switchSettingsTab toggles the card and renders the open tab", () => {
		document.body.insertAdjacentHTML(
			"beforeend",
			'<div class="extension-card" data-extension="settings-general"><button>x</button></div>',
		);
		const card = document.querySelector(".extension-card");
		// The toggle stub opens the card so the renderer branch runs.
		window.ExtensionCards.toggleExtensionCard.mockImplementation((c) => {
			c.classList.add("is-open");
			return true;
		});
		registered.switchSettingsTab("general", card.querySelector("button"));
		expect(window.ExtensionCards.toggleExtensionCard).toHaveBeenCalledWith(card);
		expect(window.SettingsTabs.renderGeneralSettingsTab).toHaveBeenCalled();
		card.remove();
	});

	test("switchSettingsTab without a card is a no-op", () => {
		registered.switchSettingsTab("general", null);
		expect(window.ExtensionCards.toggleExtensionCard).not.toHaveBeenCalled();
	});

	test("toggleGlobalsCard opens and closes the card body", () => {
		document.body.insertAdjacentHTML(
			"beforeend",
			`<div class="globals-card">
				<button class="globals-card-toggle" aria-expanded="false"></button>
				<div class="globals-card-body" hidden></div>
			</div>`,
		);
		const card = document.querySelector(".globals-card");
		const btn = card.querySelector(".globals-card-toggle");
		const body = card.querySelector(".globals-card-body");
		registered.toggleGlobalsCard(null, btn);
		expect(card.classList.contains("is-open")).toBe(true);
		expect(btn.getAttribute("aria-expanded")).toBe("true");
		expect(body.hidden).toBe(false);
		registered.toggleGlobalsCard(null, btn);
		expect(card.classList.contains("is-open")).toBe(false);
		expect(body.hidden).toBe(true);
		card.remove();
	});
});

describe("formDataPayload — the publication + a smoke of the pure behaviour", () => {
	test("assembleFormDataPayload nests structure inputs (the panelFormPayload contract)", () => {
		const fakeFormData = (entries) => ({ entries: () => entries[Symbol.iterator]() });
		const payload = window.assembleFormDataPayload(
			fakeFormData([
				["nav_items[0].label", "Home"],
				["nav_items[0].url", "/"],
				["title", "T"],
			]),
		);
		expect(payload.nav_items).toEqual([{ label: "Home", url: "/" }]);
		expect(payload.title).toBe("T");
	});
});