module.exports = {
	testEnvironment: "jsdom",
	testMatch: ["**/tests/**/*.test.js"],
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
	coverageThreshold: {
		global: {
			branches: 70,
			functions: 70,
			lines: 70,
			statements: 70,
		},
	},
};
