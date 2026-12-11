<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\extensions\ExtensionGenerator;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Extension Generate (v1.3 TASK-11)
 *
 * POST /api/extensions/generate.php   { name, title?, description? }
 *
 * The panel door onto the one scaffold generator (core/extensions/
 * ExtensionGenerator — the CLI make:extension is the other door, and
 * ExtensionGeneratorTest pins the two byte-wise). The row sketched a
 * "Plugin Generator" writing plugin.json under PLUGINS_DIR; decision 0031
 * settled the shipped layer as extensions/ with extension.json, and the
 * generator's manifest passes the same gate a ZIP upload runs.
 *
 * Gate shape copies the upload door: code is written into the document
 * root, so admin only (audit 2026-09-22, P1-2), CSRF required, rate limit
 * AFTER auth + CSRF (C22) and with the tight upload budget. The generated
 * package is INERT — it appears in the list as inactive; activating stays
 * a separate, deliberate act.
 */

// Writing code into the install: the same tight budget as the ZIP upload.
define('EXTENSION_GENERATE_MAX_ATTEMPTS', 5);
define('EXTENSION_GENERATE_WINDOW', 900);

require_once __DIR__ . '/../bootstrap.php';

Auth::require();
// Generation writes PHP into extensions/ — admin only (audit 2026-09-22, P1-2).
Auth::requirePermission('admin');

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed. Use POST with a JSON body.'], 405);
}

// Csrf::require() answers 419 by itself and hands the next token back.
Csrf::require();

$rateKey = 'extension_generate_' . session_id();
if (!RateLimiter::attempt($rateKey, EXTENSION_GENERATE_MAX_ATTEMPTS, EXTENSION_GENERATE_WINDOW)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests. Please wait before generating extensions again.'], 429);
}

// The panel sends JSON; a form-encoded POST is answered the same way
// (settings.php measured the same transport split).
$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body) || $body === []) {
    $body = $_POST;
}

$name = trim((string) ($body['name'] ?? ''));
$title = Sanitizer::string((string) ($body['title'] ?? ''), 120);
$description = Sanitizer::string((string) ($body['description'] ?? ''), 300);

if ($name === '') {
    jsonApiResponse(['success' => false, 'message' => 'Extension name is required.'], 400);
}

try {
    ExtensionGenerator::generate($name, $title, $description, BASE_PATH . '/extensions');
} catch (InvalidArgumentException $error) {
    // The sketch answered every Throwable as 500; a refused name is the
    // caller's mistake and answers as input validation, like the CLI door.
    jsonApiResponse(['success' => false, 'message' => $error->getMessage()], 400);
} catch (RuntimeException $error) {
    $exists = str_contains($error->getMessage(), 'already exists');
    jsonApiResponse(['success' => false, 'message' => $error->getMessage()], $exists ? 409 : 500);
}

// success + data + message — the message key makes this a raw envelope
// (jsonApiSuccess emits the bare success+data pair).
jsonApiResponse([
    'success' => true,
    'data' => [
        'slug' => $name,
        'path' => 'extensions/' . $name,
        'active' => false,
    ],
    'message' => 'Extension created — it is inert until you activate it on the extensions page.',
]);
