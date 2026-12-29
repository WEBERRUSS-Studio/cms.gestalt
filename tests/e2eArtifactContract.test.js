const fs = require("fs");
const path = require("path");

const root = path.join(__dirname, "..");
const config = fs.readFileSync(
	path.join(root, "tests/e2e/playwright.config.js"),
	"utf8",
);
const workflow = fs.readFileSync(
	path.join(root, ".github/workflows/ci.yml"),
	"utf8",
);

describe("Playwright CI artifact contract", () => {
	test("CI emits the HTML report at the uploaded report path", () => {
		const reporter = config.slice(
			config.indexOf("reporter:"),
			config.indexOf("use:"),
		);

		const ciReporter = reporter.match(
			/process\.env\.CI\s*\?([\s\S]*?): \[/,
		)?.[1] || "";

		expect(config).toContain(
			'outputDir: process.env.E2E_OUTPUT_DIR || "./.e2e-artifacts"',
		);
		expect(ciReporter).toContain('["html"');
		expect(ciReporter).toContain('outputFolder: "../.e2e/playwright-report"');
	});

	test("the upload includes hidden output and fails when no files match", () => {
		const upload = workflow.slice(
			workflow.indexOf("name: playwright-e2e-failure"),
			workflow.indexOf("retention-days: 7"),
		);

		expect(upload).toContain("tests/e2e/.e2e-artifacts/");
		expect(upload).toContain("tests/.e2e/playwright-report/");
		expect(upload).toContain("include-hidden-files: true");
		expect(upload).toContain("if-no-files-found: error");
	});
});
