<?php

declare(strict_types=1);

/**
 * E2E-Seed — schreibt site/config.php der isolierten Testinstanz.
 *
 * Aufgerufen von tests/e2e/lib/instance.js:
 *   php tests/e2e/lib/seed.php <instanceDir> <usersJson>
 *
 * usersJson ist der Pfad zu einer JSON-Datei im Format
 *   { "<key>": { "username": "...", "password": "...", "role": "...",
 *                "forcedChange"?: true, "stalePassword"?: true }, ... }
 * (Quelle: tests/e2e/lib/users.js — hier wird nichts dupliziert).
 *
 * Die Datei wird in das Repo geschrieben, in das die Instanz kopiert wurde,
 * damit die Kopie identisch zu einer echten Installation ist.
 */

$usage = "Usage: php seed.php <instanceDir> <usersJson>\n";

$instanceDir = rtrim((string) ($argv[1] ?? ''), '/');
$usersJson = (string) ($argv[2] ?? '');

if ($instanceDir === '' || !is_dir($instanceDir) || $usersJson === '' || !is_file($usersJson)) {
    fwrite(STDERR, $usage);
    exit(1);
}

$users = json_decode((string) file_get_contents($usersJson), true);
if (!is_array($users) || $users === []) {
    fwrite(STDERR, "seed: users JSON ist leer oder ungültig\n");
    exit(1);
}

$configFile = $instanceDir . '/site/config.php';
$templateFile = $instanceDir . '/site/config.example.php';

if (!is_file($configFile) && !is_file($templateFile)) {
    fwrite(STDERR, "seed: keine Konfigurations-Vorlage gefunden\n");
    exit(1);
}

// site/config.php ist gitignored — wenn die Kopie eine lokale Config geerbt
// hat, wird sie bewusst überschrieben, nie erweitert.
if (is_file($configFile)) {
    unlink($configFile);
}

/**
 * Argon2id-Parameter identisch zu Auth::hash(): andere Kosten würden bei
 * jedem Login password_needs_rehash() auslösen und site/config.php schreiben.
 */
function e2eHash(string $password): string
{
    return password_hash($password, PASSWORD_ARGON2ID, [
        'memory_cost' => 65536,
        'time_cost' => 4,
        'threads' => 1,
    ]);
}

/**
 * Ein User-Eintrag: ohne password_changed_at erzwingt das Panel den
 * Passwortwechsel (Szenario "erste Anmeldung"), ein Datum in der
 * Vergangenheit reproduziert "Passwort abgelaufen".
 */
function e2eUser(array $spec): array
{
    $user = [
        'username' => (string) $spec['username'],
        'password' => e2eHash((string) $spec['password']),
        'role' => (string) $spec['role'],
        'email' => $spec['username'] . '@example.invalid',
    ];

    if (!empty($spec['forcedChange'])) {
        return $user;
    }

    $user['password_changed_at'] = !empty($spec['stalePassword'])
        ? time() - (120 * 86400) // > PASSWORD_MAX_AGE (90 Tage)
        : time();

    return $user;
}

$config = is_file($configFile) ? require $configFile : (array) require $templateFile;

$config['site']['title'] = 'gestalt E2E';
$config['site']['debug'] = true;

// E2E-Tests laufen offline: kein Hintergrund-Update-Check beim Login,
// kein Self-Update, keine Marketplace-Abfragen.
$config['update_notifications'] = false;
$config['update']['enabled'] = false;
$config['users'] = array_values(array_map('e2eUser', $users));

$rendered = "<?php\n\n/**\n * gestalt site configuration — E2E-TESTINSTANZ\n *\n"
    . " * Generiert von tests/e2e/lib/seed.php. Nicht von Hand bearbeiten.\n"
    . " */\n\nreturn " . var_export($config, true) . ";\n";

file_put_contents($configFile, $rendered);

// Laufzeit-Zustände der Kopie auf "frisch installiert" setzen.
foreach (['.cache', '.logs', 'core/cache/rate_limits'] as $dir) {
    $path = $instanceDir . '/' . $dir;
    if (is_dir($path)) {
        foreach (glob($path . '/*') ?: [] as $item) {
            is_dir((string) $item) ? deleteTree((string) $item) : unlink((string) $item);
        }
        continue;
    }
    mkdir($path, 0775, true);
}

/** Rekursives Leeren eines Verzeichnisses (Instanz-Kopie, nie das Repo). */
function deleteTree(string $path): void
{
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $full = $path . '/' . $entry;
        is_dir($full) ? deleteTree($full) : unlink($full);
    }
    rmdir($path);
}

echo json_encode(['ok' => true, 'users' => count($config['users'])]), "\n";
