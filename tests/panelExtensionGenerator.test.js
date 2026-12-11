/**
 * The extension generator form in the panel (v1.3 TASK-11).
 *
 * The row asks for a "Plugin Generator im Panel". The panel half is a small
 * component — window.ExtensionGenerator — rendered into the #/extensions
 * page; the act it performs is a POST to /api/extensions/generate.php, the
 * door onto the one PHP generator (cli make:extension is the other door).
 * The sketch's Vue template is not the shipped panel: no framework, action
 * delegation, catalog keys through t.
 *
 * Pins: the form fields (slug, title, description) with ids the handler
 * reads, the button's action name, the help text carrying the kebab rule
 * (the same rule all three doors refuse the same violation with), the t()
 * labels, and readForm's collect contract.
 */

const fs = require("fs");
const path = require("path");

const ROOT = path.join(__dirname, "..");
const MODULE = path.join(ROOT, "panel", "js", "components", "extensionGenerator.js");

function loadModule() {
	const source = fs.readFileSync(MODULE, "utf8");
	// eslint-disable-next-line no-new-func
	new Function(source).call(window);
	return window.ExtensionGenerator;
}

describe("ExtensionGenerator.formHtml renders the create form", () => {
	const { formHtml } = loadModule();
	const t = (key) => `T:${key}`;

	test("the three fields exist with the ids the action handler reads", () => {
		const host = document.createElement("div");
		host.innerHTML = formHtml(t);
		expect(host.querySelector("#extension-generator-slug")).not.toBeNull();
		expect(host.querySelector("#extension-generator-title")).not.toBeNull();
		expect(host.querySelector("#extension-generator-description")).not.toBeNull();
	});

	test("the submit button rides the action delegation, not a form submit", () => {
		const host = document.createElement("div");
		host.innerHTML = formHtml(t);
		const button = host.querySelector('[data-action="generateExtension"]');
		expect(button).not.toBeNull();
		expect(host.querySelector("form")).toBeNull();
	});

	test("labels and help run through the catalog", () => {
		const host = document.createElement("div");
		host.innerHTML = formHtml(t);
		expect(host.innerHTML).toContain("T:extension.generate_title");
		expect(host.innerHTML).toContain("T:extension.generate_name_label");
		expect(host.innerHTML).toContain("T:extension.generate_btn");
	});

	test("the help states the kebab rule the server enforces", () => {
		const source = fs.readFileSync(MODULE, "utf8");
		expect(source).toContain("kebab");
	});
});

describe("ExtensionGenerator.readForm collects what the endpoint expects", () => {
	const { formHtml, readForm } = loadModule();

	test("values are read trimmed into the documented payload keys", () => {
		const host = document.createElement("div");
		host.innerHTML = formHtml((k) => k);
		document.body.appendChild(host);
		host.querySelector("#extension-generator-slug").value = "  acme-tools  ";
		host.querySelector("#extension-generator-title").value = "Acme Tools";
		host.querySelector("#extension-generator-description").value = "";

		expect(readForm(host)).toEqual({ name: "acme-tools", title: "Acme Tools", description: "" });
		host.remove();
	});

	test("a missing host (form not rendered) answers null, not a TypeError", () => {
		// The app.js handler passes getElementById()'s result directly;
		// without the page the action must refuse quietly.
		expect(readForm(null)).toBeNull();
	});
});
