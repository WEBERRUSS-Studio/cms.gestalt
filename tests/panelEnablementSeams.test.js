/**
 * GODFILE-22 stage 1 — the enablement seams (issue #130).
 *
 * Cut 9 published the five panel helpers on window next to their group in
 * app.js so the remaining regions could resolve them through window at call
 * time. Cut 11 moved the whole Utilities region — definitions AND
 * publications — to components/utilities.js: the publications now live with
 * the functions, and the enablement contract (the helpers resolve through
 * window) is unchanged for every consumer. The ctx factories keep their
 * closure injection untouched throughout.
 */

const fs = require("fs");
const path = require("path");

const moduleSource = fs.readFileSync(
	path.join(__dirname, "..", "panel", "js", "components", "utilities.js"),
	"utf8",
);
const appSource = fs.readFileSync(
	path.join(__dirname, "..", "panel", "js", "app.js"),
	"utf8",
);

describe("the enablement seams (GODFILE-22 stage 1)", () => {
	test("the five helpers publish themselves on window from the component", () => {
		for (const name of [
			"setActiveNav",
			"getFileIcon",
			"getFileTypeCategory",
			"fileTypeLabel",
			"acceptAllows",
		]) {
			expect(moduleSource).toContain(`window.${name} = ${name};`);
		}
	});

	test("the functions live in the component — app.js carries no trace", () => {
		for (const needle of [
			"function setActiveNav(route) {",
			"function getFileIcon(ext) {",
			"function getFileTypeCategory(ext) {",
			"function fileTypeLabel(category) {",
			"function acceptAllows(accept, filename) {",
		]) {
			expect(moduleSource).toContain(needle);
			expect(appSource).not.toContain(needle);
		}
	});

	test("the ctx factories keep their closure injection", () => {
		// The route modules still receive these through ctx, not through the
		// globals — the publications serve the component consumers.
		const adminRoute = fs.readFileSync(
			path.join(__dirname, "..", "panel", "js", "routes", "admin.js"),
			"utf8",
		);
		expect(adminRoute).toContain("setActiveNav,");
		// No route module reads the window globals directly.
		for (const file of ["admin.js", "collections.js", "pages.js"]) {
			const src = fs.readFileSync(
				path.join(__dirname, "..", "panel", "js", "routes", file),
				"utf8",
			);
			expect(src).not.toContain("window.setActiveNav");
			expect(src).not.toContain("window.getFileIcon");
		}
	});
});
