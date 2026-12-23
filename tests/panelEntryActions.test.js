/**
 * GODFILE-22 stage 3 — Entry Actions + Client-Side Validation (issue #173).
 *
 * The region moved verbatim out of app.js (549 lines): the validation pass,
 * the field-error display, saveEntry, deleteEntry and duplicateEntry. The
 * two registry registrations ride with it; saveEntry is the region's own
 * publication; validateForm, showFieldError and clearAllFieldErrors become
 * publications (the app.js globals code reads them bare); the six references
 * the region reads reach the module through initEntryActions — the
 * host-seam idiom (cuts 1 + 6).
 *
 * This spec is the cut's net: the seam pins, the init wiring observed
 * through saveEntry (the block path is the six references' only reader),
 * the validation trio (required / email / mark-and-clear), saveEntry's
 * debounce and validation-failure paths, and the delete/duplicate actions.
 */

const fs = require("fs");
const path = require("path");

const PANEL_JS = path.join(__dirname, "..", "panel", "js");
const actionsSource = fs.readFileSync(
	path.join(PANEL_JS, "components", "entryActions.js"),
	"utf8",
);
const appSource = fs.readFileSync(path.join(PANEL_JS, "app.js"), "utf8");
const wiringSource = fs.readFileSync(path.join(PANEL_JS, "wiring.js"), "utf8");
const indexPhp = fs.readFileSync(
	path.join(__dirname, "..", "panel", "index.php"),
	"utf8",
);

// tests/setup.js mocks the document DOM methods; saveEntry reads real
// elements — the house restoration (the panelFileArea spec carries it).
const proto = Object.getPrototypeOf(document);
global.document.getElementById = (id) => proto.getElementById.call(document, id);
global.document.querySelectorAll = (sel) =>
	proto.querySelectorAll.call(document, sel);
global.document.querySelector = (sel) =>
	proto.querySelector.call(document, sel);

// The window globals the module resolves bare at call time.
// jsdom does not expose CSS — the house shim (the panelGlobalsValidation
// spec carries the same one for its extracted factory).
if (typeof window.CSS === "undefined") {
	window.CSS = {
		escape: (s) => String(s).replace(/["\\[\]]/g, (c) => "\\" + c),
	};
}
const registered = {};
window.registerAction = jest.fn((name, fn) => {
	registered[name] = fn;
});
window.i18n = { t: (key) => key };
window.showToast = jest.fn();
window.showLoading = jest.fn();
window.hideLoading = jest.fn();
window.showConfirm = jest.fn(async () => true);
window.showPrompt = jest.fn(async () => "copied-title");

// store + router (setup.js mocks both globally; the calls are re-stubbed
// per test below).
const storeState = {
	saveInProgress: false,
	collectionFormSchema: null,
	currentLocale: "en",
	defaultLocale: "en",
	availableLocales: [],
};
function resetStore() {
	for (const key of Object.keys(storeState)) storeState[key] = "";
	storeState.saveInProgress = false;
	storeState.collectionFormSchema = null;
	storeState.currentLocale = "en";
	storeState.defaultLocale = "en";
	storeState.availableLocales = [];
	global.store.get = jest.fn((key) => storeState[key]);
	global.store.set = jest.fn((key, value) => {
		storeState[key] = value;
	});
	global.store.createEntry = jest.fn(async () => ({
		success: true,
		// PANELUI-11 (issue #510): the measured create wire double-wraps —
		// jsonApiSuccess(['message', 'data' => entry]) wraps again in
		// core/helpers-api.php, so the entry sits at data.data (QUALITY-41
		// preserved the wire shape). The spec's old mock single-wrapped
		// (data: { id }) — it never matched the wire, which is how the
		// client's one-level-up read stayed invisible.
		data: {
			message: "Entry created successfully.",
			data: { id: "e9", base_id: "e9" },
		},
	}));
	global.store.updateEntry = jest.fn(async () => ({ success: true }));
	global.store.deleteEntry = jest.fn(async () => ({ success: true }));
	global.store.duplicateEntry = jest.fn(async () => ({
		success: true,
		data: { title: "copied-title" },
	}));
	global.router.navigate = jest.fn();
	global.router.refresh = jest.fn();
}

// The init deps — the block-editor state is mutable per test.
const blockEditorApi = {
	state: {},
	collectFromDom: jest.fn(),
	blocksToMarkdown: jest.fn(() => "# G"),
};
const assembleFormDataPayload = jest.fn(() => ({ title: "T" }));
const markClean = jest.fn();
const setSaveInProgress = jest.fn();

beforeAll(() => {
	require(path.join(PANEL_JS, "components", "entryActions.js"));
	window.initEntryActions({
		blockEditorApi,
		assembleFormDataPayload,
		markClean,
		setSaveInProgress,
	});
});

beforeEach(() => {
	document.body.innerHTML = "";
	resetStore();
	// The init captured the state OBJECT at beforeAll — clear its keys, do
	// not reassign (the reference the module holds is the one that counts).
	for (const key of Object.keys(blockEditorApi.state)) {
		delete blockEditorApi.state[key];
	}
	jest.clearAllMocks();
	window.i18n = { t: (key) => key };
	window.showToast = jest.fn();
	window.showLoading = jest.fn();
	window.hideLoading = jest.fn();
	window.showConfirm = jest.fn(async () => true);
	window.showPrompt = jest.fn(async () => "copied-title");
	// The location lands on "/" — the on-list test moves it with pushState
	// (jsdom's window.location is unforgeable; pushState is the legal way).
	window.history.pushState({}, "", "/");
});

/** A form shaped like the entry editor's: one plain text field, one textarea. */
function buildForm() {
	document.body.innerHTML = `
		<form id="entry-form">
			<div class="form-field">
				<label for="field-title">Title *</label>
				<input type="text" name="title" id="field-title" value="">
			</div>
			<div class="form-field">
				<label for="field-content">Content</label>
				<textarea name="content" id="field-content"></textarea>
			</div>
		</form>`;
	return document.getElementById("entry-form");
}

describe("the seam — registrations, publications, the region gone", () => {
	test("entryActions registers its 2 actions and publishes its names", () => {
		for (const name of ["deleteEntry", "duplicateEntry"]) {
			expect(registered[name]).toBeInstanceOf(Function);
		}
		for (const name of [
			"saveEntry",
			"initEntryActions",
			"validateForm",
			"showFieldError",
			"clearAllFieldErrors",
		]) {
			expect(typeof window[name]).toBe("function");
		}
		expect((actionsSource.match(/registerAction\("/g) || []).length).toBe(2);
	});

	test("the region left app.js without a trace", () => {
		expect(appSource).not.toContain("window.saveEntry =");
		expect(appSource).not.toContain("function validateForm(");
		expect(appSource).not.toContain("const deleteEntry =");
		// The tombstone names the module and the init seam.
		expect(appSource).toContain("panel/js/components/entryActions.js");
		expect(wiringSource).toContain("window.initEntryActions({");
		// The index.php glob loads the component after app.js.
		expect(indexPhp).toContain("glob(__DIR__ . '/js/components/*.js')");
		// The module carries the code.
		expect(actionsSource).toContain("function validateForm(form, formSchema)");
		expect(actionsSource).toContain("window.saveEntry = async");
	});
});

describe("the init wiring — observed through saveEntry", () => {
	test("a plain create: the store call, markClean, the toast, the navigation", async () => {
		const form = buildForm();
		form.querySelector('[name="title"]').value = "Hello";
		await window.saveEntry("news", "");
		expect(global.store.createEntry).toHaveBeenCalledWith("news", {
			title: "T",
		});
		expect(markClean).toHaveBeenCalled();
		expect(window.showToast).toHaveBeenCalledWith(
			// PANELUI-14: the toast reads the catalog; the spec's i18n mock
			// passes the key through.
			"toast.entry_created",
			"success",
		);
		// A fresh entry navigates to its own editor URL.
		expect(global.router.navigate).toHaveBeenCalledWith(
			"/collections/news/entries/e9",
		);
		// The in-progress flag brackets the request.
		const calls = setSaveInProgress.mock.calls.map(([v]) => v);
		expect(calls).toEqual([true, false]);
		expect(window.showLoading).toHaveBeenCalled();
		expect(window.hideLoading).toHaveBeenCalled();
	});

	test("a successful existing-entry save restores focus to its Save button", async () => {
		const form = buildForm();
		const save = document.createElement("button");
		save.id = "save-entry-btn";
		document.body.prepend(save);
		save.focus();
		setSaveInProgress
			.mockImplementationOnce((inProgress) => {
				if (inProgress) save.blur();
				save.disabled = inProgress;
			})
			.mockImplementationOnce((inProgress) => {
				save.disabled = inProgress;
			});

		await window.saveEntry("news", "e1");

		expect(global.store.updateEntry).toHaveBeenCalledWith("news", "e1", {
			title: "T",
		});
		expect(document.activeElement).toBe(save);
		expect(form.isConnected).toBe(true);
	});

	test("a successful existing-entry save does not pull focus back from another control", async () => {
		buildForm();
		const save = document.createElement("button");
		save.id = "save-entry-btn";
		const other = document.createElement("button");
		other.id = "other-control";
		document.body.prepend(save, other);
		save.focus();
		let finishUpdate;
		global.store.updateEntry.mockImplementation(
			() =>
				new Promise((resolve) => {
					finishUpdate = resolve;
				}),
		);

		const pending = window.saveEntry("news", "e1");
		expect(global.store.updateEntry).toHaveBeenCalled();
		other.focus();
		finishUpdate({ success: true });
		await pending;

		expect(document.activeElement).toBe(other);
	});

	test("the debounce refuses a second save while one runs", async () => {
		buildForm();
		storeState.saveInProgress = true;
		await window.saveEntry("news", "");
		expect(global.store.createEntry).not.toHaveBeenCalled();
		expect(setSaveInProgress).not.toHaveBeenCalled();
	});

	test("the block path: collectFromDom, the JSON payload, the markdown overwrite confirm", async () => {
		const form = buildForm();
		const content = form.querySelector('[name="content"]');
		content.value = "an existing article";
		// Two editors: one with blocks, one without; "__page__" is skipped.
		const blocksState = { blocks: [{ id: "b1" }] };
		blockEditorApi.state.blocks = blocksState;
		blockEditorApi.state.news = { blocks: [] };
		blockEditorApi.state.__page__ = { blocks: [{ id: "skip" }] };

		// The overwrite confirm refuses — the save stops before the store.
		window.showConfirm = jest.fn(async () => false);
		await window.saveEntry("news", "");
		expect(window.showConfirm).toHaveBeenCalledWith(
			"confirm.blocks_overwrite_content",
		);
		expect(global.store.createEntry).not.toHaveBeenCalled();

		// The confirm allows — the generated markdown replaces the content.
		window.showConfirm = jest.fn(async () => true);
		await window.saveEntry("news", "");
		expect(global.store.createEntry).toHaveBeenCalledWith("news", {
			title: "T",
			blocks: JSON.stringify(blocksState.blocks),
			news: JSON.stringify([]),
			content: "# G",
		});
		// collectFromDom ran for every editor except the page one.
		const collected = blockEditorApi.collectFromDom.mock.calls.map(
			([state]) => state,
		);
		expect(collected).toContain(blocksState);
		expect(collected).not.toContainEqual(
			expect.objectContaining({ blocks: [{ id: "skip" }] }),
		);
	});

	test("a validation failure stops before the request and marks the field", async () => {
		const form = buildForm();
		storeState.collectionFormSchema = {
			title: { type: "text", label: "Title", required: true },
		};
		await window.saveEntry("news", "");
		expect(global.store.createEntry).not.toHaveBeenCalled();
		// The field carries the mark; the summary toast names the count.
		const wrap = form.querySelector('[name="title"]').closest(".form-field");
		expect(wrap.classList.contains("field-error")).toBe(true);
		expect(window.showToast).toHaveBeenCalledWith(
			"page.validation_error",
			"error",
			5000,
		);
		// The first error field takes the focus.
		expect(document.activeElement).toBe(form.querySelector('[name="title"]'));
	});
});

describe("the validation trio (publications)", () => {
	test("validateForm: required, section and empty-optional fields", () => {
		const form = buildForm();
		const errors = window.validateForm(form, {
			section1: { type: "section", label: "Basics" },
			title: { type: "text", label: "Title", required: true },
			subtitle: { type: "text", label: "Subtitle" },
		});
		// The spec's i18n mock returns keys; the real en/de interpolation is
		// covered by panelWorkflowCatalog.test.js.
		expect(errors).toEqual({ title: "validation.required" });
	});

	test("validateForm: the email shape decides, a valid address passes", () => {
		const form = buildForm();
		const input = document.createElement("input");
		input.name = "email";
		form.appendChild(input);
		const schema = { email: { type: "email", label: "Email" } };
		input.value = "not-an-email";
		expect(Object.keys(window.validateForm(form, schema))).toEqual(["email"]);
		input.value = "redactor@example.com";
		expect(window.validateForm(form, schema)).toEqual({});
	});

	test("showFieldError marks, clearAllFieldErrors clears", () => {
		const form = buildForm();
		window.showFieldError("title", "Title is required.");
		const wrap = form.querySelector('[name="title"]').closest(".form-field");
		expect(wrap.classList.contains("field-error")).toBe(true);
		expect(
			form.querySelector('[name="title"]').getAttribute("aria-invalid"),
		).toBe("true");
		expect(wrap.querySelector(".field-error-message").textContent).toBe(
			"Title is required.",
		);
		window.clearAllFieldErrors(form);
		expect(form.querySelectorAll(".field-error").length).toBe(0);
		// The mark is removed, not set to "false" (the shipped behavior).
		expect(
			form.querySelector('[name="title"]').getAttribute("aria-invalid"),
		).toBeNull();
	});
});

describe("deleteEntry and duplicateEntry", () => {
	test("deleteEntry: the confirm refusal aborts; success navigates", async () => {
		window.showConfirm = jest.fn(async () => false);
		await registered.deleteEntry("news", "e1");
		expect(global.store.deleteEntry).not.toHaveBeenCalled();

		window.showConfirm = jest.fn(async () => true);
		await registered.deleteEntry("news", "e1");
		expect(global.store.deleteEntry).toHaveBeenCalledWith("news", "e1");
		// PANELUI-14: the outcome toast reads the catalog — the mock has no
		// trashed flag, so the deleted arm is the one that fires.
		expect(window.showToast).toHaveBeenCalledWith(
			"toast.entry_deleted",
			"success",
		);
		expect(global.router.navigate).toHaveBeenCalledWith("/collections/news");
	});

	test("deleteEntry: on the list it refreshes instead of navigating", async () => {
		window.history.pushState({}, "", "/collections/news");
		await registered.deleteEntry("news", "e1");
		expect(global.router.refresh).toHaveBeenCalled();
		expect(global.router.navigate).not.toHaveBeenCalled();
	});

	test("duplicateEntry: an empty prompt aborts; success duplicates and navigates", async () => {
		window.showPrompt = jest.fn(async () => "   ");
		await registered.duplicateEntry("news", "e1");
		expect(global.store.duplicateEntry).not.toHaveBeenCalled();

		// The second attempt answers with a title.
		window.showPrompt = jest.fn(async () => "copied-title");
		await registered.duplicateEntry("news", "e1");
		expect(global.store.duplicateEntry).toHaveBeenCalledWith(
			"news",
			"e1",
			"copied-title",
		);
		expect(window.showToast).toHaveBeenCalledWith(
			'Entry duplicated as "copied-title".',
			"success",
		);
		expect(global.router.navigate).toHaveBeenCalledWith("/collections/news");
	});
});
