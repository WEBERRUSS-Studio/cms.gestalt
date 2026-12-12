/**
 * GODFILE-22 stage 1 — the enablement seams (issue #130).
 *
 * The stage-1 map's remaining regions resolve five panel helpers through
 * window at call time instead of through the ctx factories: R8d Password
 * Change needs setActiveNav; the file-area cuts need the four file
 * helpers. The functions stay in app.js — this chore only publishes them —
 * so the net is the seam pins: the publications exist, the functions still
 * live in app.js, and the existing consumers (the ctx factories) keep their
 * closure injection untouched.
 */

const fs = require("fs");
const path = require("path");

const appSource = fs.readFileSync(
	path.join(__dirname, "..", "panel", "js", "app.js"),
	"utf8",
);

describe("the enablement seams (GODFILE-22 stage 1)", () => {
	test("the five helpers publish themselves on window", () => {
		for (const name of [
			"setActiveNav",
			"getFileIcon",
			"getFileTypeCategory",
			"fileTypeLabel",
			"acceptAllows",
		]) {
			expect(appSource).toContain(`window.${name} = ${name};`);
		}
	});

	test("the functions stay in app.js — the chore moves nothing", () => {
		expect(appSource).toContain("function setActiveNav(route) {");
		expect(appSource).toContain("function getFileIcon(ext) {");
		expect(appSource).toContain("function getFileTypeCategory(ext) {");
		expect(appSource).toContain("function fileTypeLabel(category) {");
		expect(appSource).toContain("function acceptAllows(accept, filename) {");
	});

	test("the ctx factories keep their closure injection", () => {
		// The route modules still receive these through ctx, not through the
		// globals — the publications serve the future component consumers.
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