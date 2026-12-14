/**
 * The test accounts of the E2E stack — single source of truth.
 *
 * seed.php reads this list as JSON and stores the passwords as Argon2id hashes
 * in the instance's site/config.php.
 *
 * One account per scenario that changes a password: otherwise the first test
 * destroys the next one (the change test writes a new password into the
 * instance, and whoever logs in with the old one afterwards gets
 * "Invalid credentials").
 *
 * forcedChange:  no password_changed_at → the panel forces a password change.
 * stalePassword: password_changed_at older than PASSWORD_MAX_AGE → same force,
 *                but through the expiry path.
 */

/** @type {Record<string, {username: string, password: string, role: string, forcedChange?: boolean, stalePassword?: boolean}>} */
const USERS = {
	admin: {
		username: "e2e_admin",
		password: "E2eAdmin!Passwort1",
		role: "admin",
	},
	redakteur: {
		username: "e2e_redakteur",
		password: "E2eRedakteur!Passwort1",
		role: "redakteur",
	},
	autor: {
		username: "e2e_autor",
		password: "E2eAutor!Passwort1",
		role: "autor",
	},
	mitarbeiter: {
		username: "e2e_mitarbeiter",
		password: "E2eMitarbeiter!Passwort1",
		role: "mitarbeiter",
	},

	// — Forced change after the first login —
	// own account per scenario, see the header comment.
	firstlogin: {
		username: "e2e_wechsel_erfolg",
		password: "E2eErstanmeldung!1",
		role: "autor",
		forcedChange: true,
	},
	changeForced: {
		username: "e2e_wechsel_umgeleitet",
		password: "E2eErstanmeldung!2",
		role: "autor",
		forcedChange: true,
	},
	changeMismatch: {
		username: "e2e_wechsel_bestaetigung",
		password: "E2eErstanmeldung!3",
		role: "autor",
		forcedChange: true,
	},
	changeWeak: {
		username: "e2e_wechsel_schwach",
		password: "E2eErstanmeldung!4",
		role: "autor",
		forcedChange: true,
	},

	// — Password expired (PASSWORD_MAX_AGE exceeded) —
	stale: {
		username: "e2e_abgelaufen",
		password: "E2eAbgelaufen!Pass1",
		role: "autor",
		stalePassword: true,
	},

	// — Rotation kills stale credentials (SEC-07) — own account, the test
	// rotates this password; nobody else logs in with it. admin role: the
	// test also mints an API token, and token management is user.manage.
	rotator: {
		username: "e2e_rotation",
		password: "E2eRotation!Passwort1",
		role: "admin",
	},
};

/** Roles the permission spec runs against. */
const PANEL_ROLES = ["admin", "redakteur", "autor", "mitarbeiter"];

/** Roles global-setup creates a session for up front. */
const SESSION_ROLES = PANEL_ROLES;

module.exports = { USERS, PANEL_ROLES, SESSION_ROLES };
