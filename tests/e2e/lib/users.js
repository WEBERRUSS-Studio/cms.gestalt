/**
 * Die Testkonten des E2E-Stacks — einzige Quelle der Wahrheit.
 *
 * seed.php liest diese Liste als JSON und legt die Passwörter als
 * Argon2id-Hashes in site/config.php der Testinstanz ab. Die Passwörter
 * sind absichtlich stark (PasswordPolicy) und nur lokal gültig.
 *
 * forcedChange: ohne password_changed_at → Panel erzwingt Passwortwechsel.
 * stalePassword: password_changed_at älter als PASSWORD_MAX_AGE → derselbe
 *   Zwang, aber über den Ablaufweg.
 */

/** @type {Record<string, {username: string, password: string, role: string, forcedChange?: boolean, stalePassword?: boolean}>} */
const USERS = {
	admin: { username: "e2e_admin", password: "E2eAdmin!Passwort1", role: "admin" },
	redakteur: { username: "e2e_redakteur", password: "E2eRedakteur!Passwort1", role: "redakteur" },
	autor: { username: "e2e_autor", password: "E2eAutor!Passwort1", role: "autor" },
	mitarbeiter: {
		username: "e2e_mitarbeiter",
		password: "E2eMitarbeiter!Passwort1",
		role: "mitarbeiter",
	},
	// Nur für den Fall "erzwungener Passwortwechsel nach erster Anmeldung".
	firstlogin: {
		username: "e2e_erstanmeldung",
		password: "E2eErstanmeldung!1",
		role: "autor",
		forcedChange: true,
	},
	// Nur für den Fall "Passwort abgelaufen".
	stale: {
		username: "e2e_abgelaufen",
		password: "E2eAbgelaufen!Pass1",
		role: "autor",
		stalePassword: true,
	},
	// Bekannte schwache Passwort-Vorgabe für die Validierungs-Tests.
	weak: { username: "e2e_schwach", password: "admin123", role: "autor" },
};

/** Rollen, gegen die das Berechtigungsmatrix-Spec anläuft. */
const PANEL_ROLES = ["admin", "redakteur", "autor", "mitarbeiter"];

module.exports = { USERS, PANEL_ROLES };
