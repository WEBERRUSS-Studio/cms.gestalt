module.exports = {
	testEnvironment: "jsdom",
	testMatch: ["**/tests/**/*.test.js"],
	// github/ is a generated checkout of the published branch (bin/publish-github.sh):
	// the same tests again, from a tree that is reset on every build.
	testPathIgnorePatterns: ["/node_modules/", "/github/"],
	setupFilesAfterEnv: ["<rootDir>/tests/setup.js"],
	moduleNameMapper: {
		"^@api$": "<rootDir>/panel/js/api.js",
		"^@store$": "<rootDir>/panel/js/store.js",
		"^@router$": "<rootDir>/panel/js/router.js",
		"^@i18n$": "<rootDir>/panel/js/i18n.js",
		"^@theme$": "<rootDir>/panel/js/theme.js",
	},
	collectCoverageFrom: [
		"panel/js/api.js",
		"panel/js/store.js",
		"panel/js/router.js",
		"panel/js/i18n.js",
		"panel/js/theme.js",
	],
	// Aspirational gate (v1.2 target). Measured baseline 2026-09-15: 23.86 %
	// statements / 22 % branches / 31.35 % functions / 23.68 % lines — a
	// `--coverage` run therefore fails on thresholds while all tests pass.
	// CI runs Jest without --coverage (see tests/README.md).
	coverageThreshold: {
		global: {
			branches: 70,
			functions: 70,
			lines: 70,
			statements: 70,
		},
	},
};
