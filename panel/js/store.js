/**
 * Store - Centralized state management for the admin panel.
 *
 * QUALITY-43: this file is the façade. The 64-member class it used to hold
 * whole now splits by the domains its own section comments declared: the
 * slices live in panel/js/store/<domain>.js and extend Store.prototype. This
 * file keeps the class core — the state map, permissions, the
 * subscribe/notify contract — plus the load contract, and it keeps the import
 * path: js/store.js (the panel's script tag) and require("@store") (Jest)
 * still resolve here.
 *
 * Load contract, no build step:
 * - Browser: panel/index.php loads this file, then the slices, as classic
 *   scripts. A slice's bare `Store` is the class declared here — a global
 *   lexical binding shared across classic scripts — and each slice extends
 *   Store.prototype at load time.
 * - Jest: there are no script tags, so the require below pulls the same
 *   slices after publishing the class as globalThis.Store; the bare `Store`
 *   in a slice resolves the same way. Same methods, one prototype, either
 *   context — same singleton, same subscription semantics.
 */

class Store {
	constructor() {
		this.state = {
			user: null,
			role:
				typeof window !== "undefined" && window.cms_role ? window.cms_role : "user",
			// Managed mode (Decision 0060) — a second, orthogonal condition
			// beside the role: can() stays permission-based, the mode is not
			// a role. panel/index.php injects window.cms_managed once.
			managed:
				typeof window !== "undefined" && window.cms_managed === true,
			theme: "auto",
			pages: [],
			currentPage: null,
			files: [],
			folders: [],
			currentSubdir: "/",
			siteConfig: null,
			collections: [],
			currentCollection: null,
			collectionBlueprint: null,
			collectionFormSchema: null,
			entries: [],
			// Bulk selection state (QUALITY-18 slice 2). These decide which rows
			// the bulk actions apply to; before this slice they were window-scoped
			// underscore globals — written from ten places across three files, read
			// from nine more — while the entries key already existed here and sat
			// dead. The store owns both now; the writes are silent because no view
			// subscribes and the bulk bar re-renders imperatively. (The old names
			// are deliberately not spelled out here: the source scan in
			// tests/panelSelectionState.test.js refuses them anywhere in panel/js,
			// comments included — that is the point.)
			selectedEntries: [],
			selectedFiles: [],
			// Editor dirty/save state (QUALITY-18 slice 1). These two decide whether
			// navigation discards unsaved work and whether a save is running; before
			// this slice they were window-scoped underscore globals — written from
			// seven places across two files, read from five, plus one bare read that
			// only worked because the assignment created an implicit global. The store
			// owns them now; the guards read them with `get`, and the writes are silent
			// because no view subscribes to them and dirty tracking fires on every
			// keystroke. (The old names are deliberately not spelled out here: the
			// source scan in tests/panelEditorDirtyState.test.js refuses them
			// anywhere in panel/js, comments included — that is the point.)
			editorDirty: false,
			saveInProgress: false,
			// Picker session state (QUALITY-18 slice 3). The seven slots below
			// were window-scoped underscore globals too — app.js-only UI ephemera
			// that decide what a picker targets, what it offers, and where it
			// navigates. The store owns them now; the writes are silent because
			// no view subscribes. (The old names are deliberately not spelled out
			// here: the source scan in tests/panelPickerState.test.js refuses
			// them anywhere in panel/js, comments included — that is the point.)
			blockPickerTarget: null,
			blockPickerOpener: null,
			blockPickerEscHandler: null,
			blockImageTarget: null,
			fileInputTarget: null,
			fileInputAccept: "",
			filePickerDir: "",
			currentEntry: null,
			users: [],
			// Locale state
			currentLocale: null,
			// Admin panel's own display language — independent of currentLocale,
			// which is which language of *content* (entries/pages) is being edited.
			uiLocale: null,
			availableLocales: [],
			defaultLocale: "en",
			uiTranslations: {},
			translationStatus: null,
			loading: false,
			error: null,
		};

		this.listeners = [];

		// PB-1: Entry cache for translation data (Map: collectionName → Map of entryId/locale → data)
		this._entryCache = new Map();

		// Permissions from PHP (single source of truth) — window.cms_permissions set by server
		this.permissions = window.cms_permissions || [];
	}

	/** Check if current user has a permission. */
	can(permission) {
		// Admin has all permissions
		if (this.state.role === "admin") return true;
		// Permissions are now a flat array from PHP (single source of truth)
		return this.permissions.includes(permission);
	}

	/**
	 * Managed mode is on (Decision 0060). The accessor routes and components
	 * read — window.cms_managed stays an injection detail, never an ad-hoc
	 * read (the QUALITY-43 façade rule).
	 */
	isManaged() {
		return this.state.managed === true;
	}

	get(key) {
		return key ? this.state[key] : this.state;
	}

	/** Set a single key. `silent: true` skips the notify — for state no view
	 *  subscribes to, written on a hot path (QUALITY-18: dirty tracking fires
	 *  from every input event). */
	set(key, value, options = {}) {
		this.state[key] = value;
		if (!options.silent) this.notify();
	}

	/** Merge a partial object into state. */
	update(partial) {
		Object.assign(this.state, partial);
		this.notify();
	}

	/**
	 * Decision 0063 — the save path's version claim, owned once here because
	 * every save path rides it. Attach the loaded record's version pair to a
	 * save payload; a record that carries no claim sends none, and the
	 * endpoint's defined 400 sends the editor to reload (no legacy window:
	 * 0.1.0 is unreleased and panel and API ship together).
	 */
	_versionClaimPayload(payload, record) {
		if (record && record.version) {
			payload.version = record.version;
			payload.field_versions = record.field_versions;
		}
		return payload;
	}

	/**
	 * Decision 0063 — the success response carries the fresh pair computed
	 * from disk; the next save must claim THAT state or it conflicts with its
	 * own writer. A response without a fresh pair leaves the claim untouched.
	 */
	_refreshVersionClaim(stateKey, fresh) {
		const current = this.state[stateKey];
		if (current && fresh && fresh.version) {
			this.update({
				[stateKey]: {
					...current,
					version: fresh.version,
					field_versions: fresh.field_versions,
				},
			});
		}
	}

	subscribe(callback) {
		this.listeners.push(callback);
		return () => {
			this.listeners = this.listeners.filter((l) => l !== callback);
		};
	}

	notify() {
		this.listeners.forEach((cb) => cb(this.state));
	}
}

// Domain assembly (QUALITY-43) — the Jest side of the load contract. The
// browser assembles by load order: panel/index.php loads the slices as
// classic scripts right after this file, and each extends the global Store
// class at load time. Under Jest there are no script tags, so publish the
// class and require the same slices — the identical prototype either way.
if (typeof module !== "undefined" && module.exports) {
	globalThis.Store = Store;
	require("./store/auth.js");
	require("./store/pages.js");
	require("./store/files.js");
	require("./store/site.js");
	require("./store/collections.js");
	require("./store/entries.js");
	require("./store/users.js");
	require("./store/tokens.js");
	require("./store/mcp.js");
	require("./store/trash.js");
	require("./store/revisions.js");
	require("./store/locales.js");
}

// Global instance — explicitly on window for reliable cross-script visibility
window.store = new Store();

// Export for testing
if (typeof module !== "undefined" && module.exports) {
	module.exports = { Store };
}
