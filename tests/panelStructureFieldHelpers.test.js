/**
 * GODFILE-22 stage 1 — the Structure Field Helpers module (issue #130).
 *
 * The region issue #111's remaining-mass map measured (247 lines, verdict
 * "inbound-only entanglement") moved verbatim out of app.js into
 * components/structureFieldHelpers.js: the structure block widget's
 * helpers. The 4 actions reach the module through the registry (captured
 * at require time); the one inbound reference — app.js generateFieldHtml's
 * block markup — resolves the component's window.renderStructureBlock at
 * render time (the host seam, pre-declared in the cut's issue). This spec
 * is the cut's net: the seam pins and the behaviour evaluated for real,
 * including the E35 defect the widget was built to kill (the header
 * renumbering without the names).
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const moduleSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "structureFieldHelpers.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
// GODFILE-22 stage 3 (issue #160): generateFieldHtml moved to blueprintForm.js
// — the inbound caller of renderStructureBlock lives there now.
const blueprintFormSource = fs.readFileSync(
	path.join(PANEL_JS, "blueprintForm.js"),
	"utf8",
);

// tests/setup.js mocks document.getElementById to null; the actions look up
// real DOM containers — the house restoration (the panelChrome spec carries
// the same shape).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelector = (sel) => proto.querySelector.call(document, sel);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
// jsdom has no layout: the add action scrolls the new block into view.
Element.prototype.scrollIntoView = jest.fn();

document.body.innerHTML = `
	<div class="structure-field" data-field-name="social">
		<div class="structure-blocks" id="structure-social-blocks"
			data-structure-fields='[{"name":"platform","label":"Platform","type":"text"},{"name":"url","label":"URL","type":"url"}]'></div>
	</div>
`;

const registered = new Map();
global.registerAction = (name, handler) => registered.set(name, handler);
global.window.registerAction = global.registerAction;

global.escapeHtml = (s) =>
	String(s ?? "").replace(/[&<>"']/g, (c) => ({
		"&": "&amp;",
		"<": "&lt;",
		">": "&gt;",
		'"': "&quot;",
		"'": "&#39;",
	}[c]));
global.i18n = { t: (key) => `t:${key}` };
global.icon = (name, size) => `<svg data-icon="${name}" width="${size}"></svg>`;

require("../panel/js/components/structureFieldHelpers.js");

const act = (name, ...args) => registered.get(name)(...args);
const container = () => document.getElementById("structure-social-blocks");
const fields = [
	{ name: "platform", label: "Platform", type: "text" },
	{ name: "url", label: "URL", type: "url" },
];

const seedBlock = (data, index) => {
	container().insertAdjacentHTML(
		"beforeend",
		window.renderStructureBlock("social", fields, data, index, 3),
	);
};

beforeEach(() => {
	container().innerHTML = "";
	Element.prototype.scrollIntoView.mockClear();
});

describe("structureFieldHelpers.js — the module seams (GODFILE-22 stage 1)", () => {
	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("function renderStructureBlock(");
		expect(appSource).not.toContain("function refreshStructureChrome(");
		expect(appSource).not.toContain("const addStructureBlock");
		expect(appSource).not.toContain('registerAction("addStructureBlock"');
		expect(appSource).not.toContain(
			'registerAction("updateStructureBlockTitle"',
		);
	});

	test("the host seam publishes the renderer for the inbound caller", () => {
		expect(moduleSource).toContain(
			"window.renderStructureBlock = renderStructureBlock;",
		);
		expect(typeof window.renderStructureBlock).toBe("function");
		// generateFieldHtml (now in blueprintForm.js, GODFILE-22 stage 3) still
		// calls the bare name — it resolves through the global at render time
		// (the late-binding idiom).
		expect(blueprintFormSource).toContain(
			"renderStructureBlock(name, structureFields",
		);
	});

	test("the 4 actions register through the registry", () => {
		for (const name of [
			"addStructureBlock",
			"removeStructureBlock",
			"moveStructureBlock",
			"updateStructureBlockTitle",
		]) {
			expect(typeof registered.get(name)).toBe("function");
		}
	});

	test("the components glob wires it", () => {
		const indexSource = fs.readFileSync(
			path.join(__dirname, "..", "panel", "index.php"),
			"utf8",
		);
		expect(indexSource).toContain("glob(__DIR__ . '/js/components/*.js')");
	});
});

describe("renderStructureBlock — evaluated for real", () => {
	test("the block markup: title, label association, sync attr, typed inputs", () => {
		const html = window.renderStructureBlock(
			"social",
			fields,
			{ platform: "Instagram", url: "https://example.com" },
			0,
			3,
		);
		// The header carries the first sub-field's value.
		expect(html).toContain("1 \u00b7 Instagram");
		// The label/input pair: label for === input id (the a11y association).
		expect(html).toContain('for="field-social-0-platform"');
		expect(html).toContain('id="field-social-0-platform"');
		// The first sub-field syncs the title; the second does not.
		expect(html).toContain('data-action-input="updateStructureBlockTitle"');
		expect((html.match(/data-action-input=/g) || []).length).toBe(1);
		// Declared types reach the markup: text + url.
		expect(html).toContain('name="social[0].platform"');
		expect(html).toContain('type="url"');
	});

	test("move buttons: disabled at the ends, params carry position", () => {
		const first = window.renderStructureBlock("social", fields, {}, 0, 3);
		expect(first).toContain(
			'class="structure-move-btn structure-move-up"',
		);
		expect(first).toContain(
			'data-params=\'{"fieldName":"social","blockIndex":0,"direction":"up"}\'',
		);
		expect(first).toContain(
			'data-params=\'{"fieldName":"social","blockIndex":0,"direction":"down"}\'',
		);
		const upFirst = first.match(
			/class="structure-move-btn structure-move-up"[^>]*/,
		);
		expect(upFirst[0]).toContain("disabled"); // index 0: no up

		const last = window.renderStructureBlock("social", fields, {}, 2, 3);
		const downLast = last.match(
			/class="structure-move-btn structure-move-down"[^>]*/,
		);
		expect(downLast[0]).toContain("disabled"); // index === count - 1: no down
	});

	test("an empty block falls back to the plain label title", () => {
		const html = window.renderStructureBlock("social", fields, {}, 1, 3);
		expect(html).toContain("t:structure.block_label 2");
	});

	test("an unknown field type falls back to text", () => {
		const html = window.renderStructureBlock(
			"social",
			[{ name: "weird", label: "Weird", type: "holodeck" }],
			{},
			0,
			1,
		);
		expect(html).toContain('<input type="text"');
	});

	test("the markdown sub-field renders a textarea", () => {
		const html = window.renderStructureBlock(
			"social",
			[{ name: "notes", label: "Notes", type: "markdown" }],
			{ notes: "line one" },
			0,
			1,
		);
		expect(html).toContain("<textarea ");
		expect(html).toContain("line one</textarea>");
	});
});

describe("addStructureBlock — evaluated for real", () => {
	test("a missing container is a no-op", () => {
		act("addStructureBlock", "nope", "structure-nope");
		expect(container().querySelectorAll(".structure-block").length).toBe(0);
	});

	test("adds a block and re-derives the chrome from the DOM", () => {
		seedBlock({ platform: "Instagram" }, 0);
		act("addStructureBlock", "social", "structure-social");
		const blocks = container().querySelectorAll(".structure-block");
		expect(blocks.length).toBe(2);
		expect(blocks[1].dataset.index).toBe("1");
		// The chrome re-derives: the new block is last, its down button disabled.
		expect(blocks[1].querySelector(".structure-move-down").disabled).toBe(true);
		expect(blocks[0].querySelector(".structure-move-down").disabled).toBe(false);
		// The control names carry the new slot.
		expect(blocks[1].querySelector("input").name).toBe("social[1].platform");
		expect(Element.prototype.scrollIntoView).toHaveBeenCalled();
	});
});

describe("removeStructureBlock — evaluated for real (E35 defect 2)", () => {
	test("removes the block and re-numbers every name", () => {
		seedBlock({ platform: "a" }, 0);
		seedBlock({ platform: "b" }, 1);
		seedBlock({ platform: "c" }, 2);
		act("removeStructureBlock", "social", 1);
		const blocks = container().querySelectorAll(".structure-block");
		expect(blocks.length).toBe(2);
		// The measured defect: after remove + add, two controls shared a name
		// because the header renumbered without the names. Now they renumber.
		const names = [...container().querySelectorAll("input")]
			.map((i) => i.name)
			.sort();
		expect(names).toEqual([
			"social[0].platform",
			"social[0].url",
			"social[1].platform",
			"social[1].url",
		]);
	});

	test("a missing container or block is a no-op", () => {
		act("removeStructureBlock", "nope", "structure-nope", 0);
		act("removeStructureBlock", "social", 99);
		expect(container().querySelectorAll(".structure-block").length).toBe(0);
	});
});

describe("moveStructureBlock — evaluated for real", () => {
	test("swaps the control values and re-derives the chrome", () => {
		seedBlock({ platform: "a", url: "1" }, 0);
		seedBlock({ platform: "b", url: "2" }, 1);
		act("moveStructureBlock", "social", 0, "down");
		const blocks = container().querySelectorAll(".structure-block");
		expect(blocks[0].querySelector('input[name$="platform"]').value).toBe("b");
		expect(blocks[1].querySelector('input[name$="platform"]').value).toBe("a");
		// The chrome follows: titles re-derived from the swapped values.
		expect(
			blocks[0].querySelector(".structure-block-title").textContent,
		).toContain("1 \u00b7 b");
		expect(
			blocks[1].querySelector(".structure-block-title").textContent,
		).toContain("2 \u00b7 a");
	});

	test("an out-of-range move is a no-op", () => {
		seedBlock({ platform: "a" }, 0);
		act("moveStructureBlock", "social", 0, "up");
		act("moveStructureBlock", "social", 0, "down");
		const blocks = container().querySelectorAll(".structure-block");
		expect(blocks.length).toBe(1);
		expect(blocks[0].querySelector("input").value).toBe("a");
	});
});

describe("updateStructureBlockTitle — evaluated for real", () => {
	test("the first sub-field's edits re-title the block", () => {
		seedBlock({ platform: "Instagram" }, 0);
		const input = container().querySelector('input[name$="platform"]');
		input.value = "Mastodon";
		act("updateStructureBlockTitle", "social", input);
		expect(
			container().querySelector(".structure-block-title").textContent,
		).toContain("1 \u00b7 Mastodon");
	});

	test("an element outside the widget is a no-op", () => {
		const stray = document.createElement("input");
		document.body.appendChild(stray);
		act("updateStructureBlockTitle", "social", stray);
		expect(
			container().querySelector(".structure-block-title"),
		).toBeNull();
		stray.remove();
	});
});

describe("the full widget cycle — evaluated for real", () => {
	test("add → edit → move → remove keeps names, titles and chrome consistent", () => {
		act("addStructureBlock", "social", "structure-social");
		act("addStructureBlock", "social", "structure-social");
		let blocks = container().querySelectorAll(".structure-block");
		expect(blocks.length).toBe(2);

		// Edit the first block's title field, sync it through the action the
		// delegation would fire.
		blocks[0].querySelector('input[name$="platform"]').value = "Instagram";
		act(
			"updateStructureBlockTitle",
			"social",
			blocks[0].querySelector('input[name$="platform"]'),
		);
		expect(
			blocks[0].querySelector(".structure-block-title").textContent,
		).toContain("1 \u00b7 Instagram");

		// Move the second up, then remove the first — the surviving block is
		// the Instagram one, slot 0, names contiguous.
		act("moveStructureBlock", "social", 1, "up");
		act("removeStructureBlock", "social", 0);
		blocks = container().querySelectorAll(".structure-block");
		expect(blocks.length).toBe(1);
		expect(blocks[0].dataset.index).toBe("0");
		expect(
			blocks[0].querySelector(".structure-block-title").textContent,
		).toContain("1 \u00b7 Instagram");
		const names = [...blocks[0].querySelectorAll("input")].map((i) => i.name);
		expect(names).toEqual(["social[0].platform", "social[0].url"]);
	});
});