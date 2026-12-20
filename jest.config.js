module.exports = {
	testEnvironment: "jsdom",
	testMatch: ["**/tests/**/*.test.js"],
	// github/ is a generated checkout of the published branch (the retired publication helper):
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
		// GODFILE-13: the api client's domain slices — the wrapper table the
		// wire-contract specs exercise lives here now; keeping it out of the
		// report would hide it from the thresholds (the QUALITY-43 rule).
		// The entry editor's module files (GODFILE-14) stay out with the other
		// components: the report measures the client core and the state
		// domains, not the component layer — their nets are the entry specs
		// and the Playwright editor suite.
		"panel/js/api/*.js",
		"panel/js/store.js",
		// QUALITY-43: the store's domain slices — the code the store specs
		// exercise lives here now; keeping it out of the report would hide
		// it from the thresholds the façade's coverage claims to measure.
		"panel/js/store/*.js",
		"panel/js/router.js",
		"panel/js/i18n.js",
		"panel/js/theme.js",
	],
	// Enforced in CI (`npx jest --ci --coverage`, .github/workflows/ci.yml) since
	// v1.2 TASK-07 closed 2026-12-11. Measured that day: 87.33 % statements /
	// 72.90 % branches / 92.63 % functions / 87.85 % lines. The floor sits
	// under the branch number with room; it may be raised to a measured
	// value, never lowered below one.
	coverageThreshold: {
		global: {
			branches: 70,
			functions: 70,
			lines: 70,
			statements: 70,
		},
	},
};
