/**
 * Schema-driven extension settings in the panel (v1.3 TASK-13).
 *
 * The generic settings subsystem was orphaned at every seam: the endpoint
 * unreachable (404 in the {slug} spelling, 400 in the file spelling), the
 * panel never calling it, and packages having nowhere to DECLARE settings.
 * window.ExtensionSettings is the panel half: it renders a typed form from
 * the manifest schema the API now ships (`settings_schema` on every
 * extension card's payload), collects typed values, and POSTs them.
 *
 * Pins: the per-type form shape, the collect contract (boolean -> real
 * bool, the rest raw strings the server's schema gate coerces or refuses),
 * the save call's exact wire shape ({ slug, settings }), the fallback to
 * declared defaults for never-saved values, and the wiring (app.js renders
 * the form for a schema slot; routes/extensions.js carries the data).
 */

const fs = require("fs");
const path = require("path");

const ROOT = path.join(__dirname, "..");
const MODULE = path.join(ROOT, "panel", "js", "components", "extensionSettings.js");

function loadModule() {
	const source = fs.readFileSync(MODULE, "utf8");
	// eslint-disable-next-line no-new-func
	new Function(source).call(window);
	return window.ExtensionSettings;
}

const SCHEMA = {
	log_level: { type: "select", label: "Log level", default: "debug", options: { debug: "Debug", info: "Info" } },
	max_items: { type: "number", label: "Max items", default: 10 },
	keep_html: { type: "boolean", label: "Keep HTML" },
	note: { type: "text", label: "Note", help: "Shown under the field" },
};

describe("ExtensionSettings.formHtml renders the declared types", () => {
	const { formHtml } = loadModule();

	test("select carries every option and preselects the current value", () => {
		const html = formHtml(SCHEMA, { log_level: "info" }, "demo", (k) => k);
		const host = document.createElement("div");
		host.innerHTML = html;
		const select = host.querySelector('[data-setting="log_level"]');
		expect(select).not.toBeNull();
		expect(select.options).toHaveLength(2);
		expect(select.value).toBe("info");
	});

	test("never-saved values fall back to the declared defaults", () => {
		const html = formHtml(SCHEMA, {}, "demo", (k) => k);
		const host = document.createElement("div");
		host.innerHTML = html;
		expect(host.querySelector('[data-setting="log_level"]').value).toBe("debug");
		expect(host.querySelector('[data-setting="max_items"]').value).toBe("10");
	});

	test("boolean renders a checked checkbox, number a number input, help text appears", () => {
		const html = formHtml(SCHEMA, { keep_html: true }, "demo", (k) => k);
		const host = document.createElement("div");
		host.innerHTML = html;
		expect(host.querySelector('[data-setting="keep_html"]').checked).toBe(true);
		expect(host.querySelector('[data-setting="max_items"]').type).toBe("number");
		expect(html).toContain("Shown under the field");
	});
});

describe("ExtensionSettings.collect answers the save contract", () => {
	const { formHtml, collect } = loadModule();

	test("boolean comes back typed, the rest as the form's strings", () => {
		const host = document.createElement("div");
		host.innerHTML = formHtml(SCHEMA, { keep_html: false, max_items: 10 }, "demo", (k) => k);
		host.querySelector('[data-setting="keep_html"]').checked = true;
		host.querySelector('[data-setting="max_items"]').value = "25";
		const collected = collect(host, SCHEMA);
		expect(collected.keep_html).toBe(true);
		expect(collected.max_items).toBe("25"); // the server's number space coerces the string
	});
});

describe("ExtensionSettings.render wires the save call", () => {
	test("save posts { slug, settings } to the reachable endpoint", async () => {
		const { render } = loadModule();
		const posted = [];
		window.api = {
			path: (p) => p,
			postJson: async (url, payload) => {
				posted.push({ url, payload });
				return { success: true, message: "Settings updated." };
			},
		};

		const slot = document.createElement("div");
		slot.dataset.settingsSlug = "demo";
		slot.dataset.settingsSchema = JSON.stringify(SCHEMA);
		slot.dataset.settingsValues = JSON.stringify({ note: "kept" });
		document.body.innerHTML = "";
		document.body.appendChild(slot);

		await render(slot, (k) => k);

		const button = slot.querySelector("[data-es-save]");
		expect(button).not.toBeNull();
		button.click();
		// the post is awaited inside the click handler
		await new Promise((r) => setTimeout(r, 0));

		expect(posted).toHaveLength(1);
		expect(posted[0].url).toBe("/api/extensions/settings.php");
		expect(posted[0].payload.slug).toBe("demo");
		expect(posted[0].payload.settings.note).toBe("kept");
	});

	test("a refusal from the schema gate surfaces to the operator", async () => {
		const { render } = loadModule();
		window.api = {
			path: (p) => p,
			postJson: async () => ({ success: false, message: "Unknown setting 'evil'." }),
		};
		const slot = document.createElement("div");
		slot.dataset.settingsSlug = "demo";
		slot.dataset.settingsSchema = JSON.stringify(SCHEMA);
		slot.dataset.settingsValues = JSON.stringify({});
		document.body.innerHTML = "";
		document.body.appendChild(slot);
		await render(slot, (k) => k);
		slot.querySelector("[data-es-save]").click();
		await new Promise((r) => setTimeout(r, 0));
		expect(slot.textContent).toContain("Unknown setting 'evil'.");
	});
});

describe("the schema form is wired at the card, not beside it", () => {
	test("routes/extensions.js carries the schema and values into the slot", () => {
		const src = fs.readFileSync(path.join(ROOT, "panel", "js", "routes", "extensions.js"), "utf8");
		expect(src.match(/data-settings-schema/g)).toHaveLength(1);
		expect(src).toContain("p.settings_schema");
	});

	test("the card wiring renders the form when the opened slot carries a schema", () => {
		// GODFILE-17 PR C (issue #109): the card wiring moved to
		// components/extensionCards.js — the schema branch (the one
		// window.ExtensionSettings call) follows the code.
		const src = fs.readFileSync(
			path.join(ROOT, "panel", "js", "components", "extensionCards.js"),
			"utf8",
		);
		expect(src.match(/window\.ExtensionSettings\b/g)).toHaveLength(1);
	});

	test("both locales carry the settings keys", () => {
		for (const locale of ["de", "en"]) {
			const json = JSON.parse(fs.readFileSync(path.join(ROOT, "panel", "translations", `${locale}.json`), "utf8"));
			for (const key of ["extension.settings_save", "extension.settings_saved", "extension.settings_error"]) {
				expect(json).toHaveProperty([key], expect.any(String));
			}
		}
	});
});
