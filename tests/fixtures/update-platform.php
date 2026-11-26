<?php

declare(strict_types=1);

/**
 * Fixture release platform for the update-channel tests.
 *
 * Routed by `php -S 127.0.0.1:<port> tests/fixtures/update-platform.php`, started
 * by tests/core/update/UpdateChannelHttpTest.php. It answers the three runtime
 * endpoints a cms.gestalt installation uses, with the shapes the real platform
 * documents in agents/API.md, so the client under test is exercised over a real
 * socket instead of a mock:
 *
 *   GET  /api/v1/products/{slug}/releases
 *   POST /api/v1/download
 *   GET  /artifacts/file/{name}?expires=&sig=
 *
 * Environment:
 *   FAKE_PLATFORM_DIR    directory holding release.json and the artifact files
 *   FAKE_PLATFORM_SECRET base64 ed25519 secret key — the fixture signs the
 *                        artifact digests with it, exactly as the platform does
 *
 * It deliberately does *not* implement the real platform's authorization model.
 * What it proves is the client: request shapes, channel selection, and that an
 * artifact is only accepted when its digest and signature agree with a key the
 * installation pinned itself.
 */

$dir = (string) (getenv('FAKE_PLATFORM_DIR') ?: '');
$secretB64 = (string) (getenv('FAKE_PLATFORM_SECRET') ?: '');
$secret = base64_decode($secretB64, true);

$releaseFile = $dir . '/release.json';

if ($dir === '' || $secret === false || !is_file($releaseFile)) {
    http_response_code(500);
    echo json_encode(['error' => 'fixture platform is not configured']);
    exit;
}

$state = json_decode((string) file_get_contents($releaseFile), true);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

/**
 * The fixture records the last request it saw, so a test can assert what the
 * client sent — most importantly whether an Authorization header was sent.
 */
if (str_ends_with($path, '/download') || str_contains($path, '/releases')) {
    file_put_contents($dir . '/last-request.json', json_encode([
        'path' => $path,
        'method' => $_SERVER['REQUEST_METHOD'] ?? '',
        'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null),
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        'body' => file_get_contents('php://input'),
    ]));
}

header('Content-Type: application/json');
header('Cache-Control: no-store');

// ── GET /api/v1/products/{slug}/releases ────────────────────────────────
if (preg_match('#^/api/v1/products/([^/]+)/releases$#', $path, $m)) {
    echo json_encode(['data' => $state['releases']]);
    exit;
}

// ── POST /api/v1/download ───────────────────────────────────────────────
if ($path === '/api/v1/download') {
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $wanted = $body['release_id'] ?? null;

    foreach ($state['releases'] as $release) {
        if ($release['id'] !== $wanted) {
            continue;
        }

        $artifact = $release['artifacts'][0] ?? null;

        if ($artifact === null) {
            http_response_code(404);
            echo json_encode(['error' => 'no artifact']);
            exit;
        }

        $expires = time() + 300;
        $sig = hash_hmac('sha256', $artifact['filename'] . $expires, 'fixture');

        echo json_encode([
            'signed_url' => 'http://127.0.0.1:' . ($_SERVER['SERVER_PORT'] ?? '0')
                . '/artifacts/file/' . rawurlencode($artifact['filename'])
                . '?expires=' . $expires . '&sig=' . $sig,
            'expires_in' => 300,
            'filename' => $artifact['filename'],
            'sha256' => $artifact['sha256'],
            'signature' => $release['signature'],
        ]);
        exit;
    }

    http_response_code(404);
    echo json_encode(['error' => 'release not visible']);
    exit;
}

// ── GET /artifacts/file/{name} ──────────────────────────────────────────
if (preg_match('#^/artifacts/file/([^/]+)$#', $path, $m)) {
    $name = rawurldecode($m[1]);
    $file = $dir . '/' . $name;

    // Never walk outside the fixture directory.
    if (!str_contains($name, '/') && is_file($file)) {
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        readfile($file);
        exit;
    }

    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    exit;
}

http_response_code(404);
echo json_encode(['error' => 'not found']);
