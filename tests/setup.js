// Mock window.fetch
global.fetch = jest.fn();

// Mock localStorage
const localStorageMock = {
	getItem: jest.fn(() => null),
	setItem: jest.fn(),
	removeItem: jest.fn(),
	clear: jest.fn(),
};
global.localStorage = localStorageMock;

// Mock window.location - jsdom's location is non-configurable,
// so we can't redefine it. Instead, we'll use a different approach:
// We'll mock the properties that the router.js needs by overriding
// the getters on the existing location object.
//
// Since we can't redefine window.location, we'll store a mock location
// in a separate variable and access it through a helper function.

// Create a mock location that can be set by tests
const mockLocationState = {
	hash: "",
	href: "http://localhost/",
	origin: "http://localhost",
	pathname: "/",
};

// Store the mock location state globally so tests can access it
global.__mockLocation = mockLocationState;

// Override the hash property on the existing location object
// by defining a getter/setter on the prototype
const LocationProto = Object.getPrototypeOf(global.window.location);
Object.defineProperty(LocationProto, "hash", {
	get() {
		return global.__mockLocation.hash;
	},
	set(value) {
		global.__mockLocation.hash = value;
		global.window.dispatchEvent(new Event("hashchange"));
	},
	configurable: true,
});
Object.defineProperty(LocationProto, "href", {
	get() {
		return global.__mockLocation.href;
	},
	set(value) {
		global.__mockLocation.href = value;
	},
	configurable: true,
});
Object.defineProperty(LocationProto, "origin", {
	get() {
		return global.__mockLocation.origin;
	},
	set(value) {
		global.__mockLocation.origin = value;
	},
	configurable: true,
});
Object.defineProperty(LocationProto, "pathname", {
	get() {
		return global.__mockLocation.pathname;
	},
	set(value) {
		global.__mockLocation.pathname = value;
	},
	configurable: true,
});

// Mock window.matchMedia
Object.defineProperty(global.window, "matchMedia", {
	value: () => ({
		matches: false,
		addEventListener: jest.fn(),
		removeEventListener: jest.fn(),
	}),
	writable: true,
	configurable: true,
});

// Mock console.warn and console.error to suppress output during tests
global.console.warn = jest.fn();
global.console.error = jest.fn();

// Mock document.getElementById
global.document.getElementById = jest.fn(() => null);

// Mock document.documentElement
Object.defineProperty(global.document, "documentElement", {
	value: {
		setAttribute: jest.fn(),
	},
	writable: true,
	configurable: true,
});

// Mock document.querySelectorAll
global.document.querySelectorAll = jest.fn(() => []);

// Mock document.addEventListener
global.document.addEventListener = jest.fn((event, callback) => {
	if (event === "DOMContentLoaded") {
		// Simulate DOMContentLoaded
		setTimeout(() => callback(), 0);
	}
});

// Mock document.readyState
Object.defineProperty(global.document, "readyState", {
	value: "complete",
	writable: true,
	configurable: true,
});

// Mock window.addEventListener
global.window.addEventListener = jest.fn((event, callback) => {
	if (event === "hashchange") {
		// Simulate hashchange
		setTimeout(() => callback(), 0);
	}
});

// Mock window.dispatchEvent
global.window.dispatchEvent = jest.fn();

// Mock window.cms_role, window.cms_username, window.cms_is_logged_in
global.window.cms_role = "user";
global.window.cms_username = "testuser";
global.window.cms_is_logged_in = false;
global.window.BASE_URL = "";

// Mock router globally
global.router = {
	navigate: jest.fn(),
};

// Mock store globally
global.store = {
	state: {
		role: "user",
		currentLocale: "en",
		defaultLocale: "en",
	},
	get: jest.fn((_key) => global.window.cms_role || "user"),
	set: jest.fn(),
	update: jest.fn(),
	subscribe: jest.fn(),
	notify: jest.fn(),
};

// Mock api globally
global.api = {
	login: jest.fn(),
	logout: jest.fn(),
	changePassword: jest.fn(),
	getPages: jest.fn(),
	getPage: jest.fn(),
	createPage: jest.fn(),
	updatePage: jest.fn(),
	deletePage: jest.fn(),
	getFiles: jest.fn(),
	uploadFile: jest.fn(),
	deleteFile: jest.fn(),
	renameFile: jest.fn(),
	createFolder: jest.fn(),
	deleteFolder: jest.fn(),
	renameFolder: jest.fn(),
	getSiteConfig: jest.fn(),
	getCollections: jest.fn(),
	getCollection: jest.fn(),
	createCollection: jest.fn(),
	updateCollection: jest.fn(),
	updateCollectionBlueprint: jest.fn(),
	deleteCollection: jest.fn(),
	duplicateCollection: jest.fn(),
	getEntries: jest.fn(),
	getEntry: jest.fn(),
	createEntry: jest.fn(),
	updateEntry: jest.fn(),
	deleteEntry: jest.fn(),
	duplicateEntry: jest.fn(),
	getTrash: jest.fn(),
	restoreTrash: jest.fn(),
	deleteTrash: jest.fn(),
	emptyTrash: jest.fn(),
	getRevisions: jest.fn(),
	getRevisionsWithType: jest.fn(),
	getPageRevisions: jest.fn(),
	restorePageRevision: jest.fn(),
	getRevision: jest.fn(),
	restoreRevision: jest.fn(),
	getActivityLog: jest.fn(),
	getUsers: jest.fn(),
	createUser: jest.fn(),
	updateUser: jest.fn(),
	deleteUser: jest.fn(),
	getCurrentUser: jest.fn(),
	getBlueprints: jest.fn(),
	getBlueprint: jest.fn(),
	updateBlueprint: jest.fn(),
	updateSiteConfig: jest.fn(),
	getLocales: jest.fn(),
	getUITranslations: jest.fn(),
	getTranslationDiff: jest.fn(),
	getTranslationStatus: jest.fn(),
	translateEntry: jest.fn(),
	translatePage: jest.fn(),
	aiTranslateEntry: jest.fn(),
	aiTranslatePage: jest.fn(),
	getTranslationOverview: jest.fn(),
	setLocale: jest.fn(),
	bulkCreateTranslations: jest.fn(),
	getCollectionCoverage: jest.fn(),
	bulkCreatePageTranslations: jest.fn(),
	updateLocaleConfig: jest.fn(),
};

// Mock i18n globally
global.i18n = {
	init: jest.fn(),
	updateIfNewer: jest.fn(),
	t: jest.fn((key) => key),
	translate: jest.fn((key) => key),
	getLocale: jest.fn(() => "en"),
	has: jest.fn(() => false),
	getMissing: jest.fn(() => []),
	applyDataI18n: jest.fn(),
};
