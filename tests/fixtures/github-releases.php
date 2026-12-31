<?php

declare(strict_types=1);

/**
 * GitHub Releases fixture for the update-channel HTTP tests.
 *
 * Routed by `php -S 127.0.0.1:<port> tests/fixtures/github-releases.php`.
 * The directory contains releases.json and the asset files named by that
 * file. Asset URLs are generated from the request's loopback origin, just as
 * GitHub generates browser_download_url values for a real release.
 */

$dir = (string) (getenv('FAKE_GITHUB_DIR') ?: '');
$releaseFile = $dir . '/releases.json';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($dir === '' || !is_file($releaseFile)) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['message' => 'fixture is not configured']);
    exit;
}

$state = json_decode((string) file_get_contents($releaseFile), true);
$releases = is_array($state['releases'] ?? null) ? $state['releases'] : [];
$origin = 'http://127.0.0.1:' . ($_SERVER['SERVER_PORT'] ?? '0');

$request = [
    'path' => $path,
    'method' => $method,
    'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null),
    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
    'accept' => $_SERVER['HTTP_ACCEPT'] ?? null,
    'body' => file_get_contents('php://input'),
];
if (preg_match('#/releases/assets/\d+$#', $path) === 1) {
    $requestFile = 'last-api-asset-request.json';
} elseif (str_starts_with($path, '/repos/')) {
    $requestFile = 'last-request.json';
} else {
    $requestFile = 'last-asset-request.json';
}
file_put_contents($dir . '/' . $requestFile, json_encode($request));

/** Add the URLs GitHub would return for each asset. */
$present = static function (array $release) use ($origin): array {
    $tag = (string) ($release['tag_name'] ?? '');
    $release['assets'] = array_map(static function (array $asset) use ($origin, $tag): array {
        $name = (string) ($asset['name'] ?? '');
        $id = (string) ($asset['id'] ?? '');
        $asset['browser_download_url'] = $origin . '/owner/repo/releases/download/' . rawurlencode($tag) . '/' . rawurlencode($name);
        $asset['url'] = $origin . '/repos/owner/repo/releases/assets/' . rawurlencode($id);
        return $asset;
    }, is_array($release['assets'] ?? null) ? $release['assets'] : []);

    return $release;
};

$json = static function (int $status, mixed $body): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body);
    exit;
};

// GET /repos/owner/repo/releases
// GET /repos/owner/repo/releases/{id}
if ($method === 'GET' && preg_match('#^/repos/owner/repo/releases(?:/(\d+))?$#', $path, $matches) === 1) {
    $id = $matches[1] ?? null;
    if ($id !== null) {
        foreach ($releases as $release) {
            if ((string) ($release['id'] ?? '') === $id) {
                $json(200, $present($release));
            }
        }
        $json(404, ['message' => 'Not Found']);
    }

    $json(200, array_map($present, array_values($releases)));
}

// GitHub's asset API endpoint redirects to the browser download URL.
if ($method === 'GET' && preg_match('#^/repos/owner/repo/releases/assets/(\d+)$#', $path, $matches) === 1) {
    foreach ($releases as $release) {
        foreach (is_array($release['assets'] ?? null) ? $release['assets'] : [] as $asset) {
            if ((string) ($asset['id'] ?? '') === $matches[1]) {
                $presentRelease = $present($release);
                foreach ($presentRelease['assets'] as $presentAsset) {
                    if ((string) $presentAsset['id'] === $matches[1]) {
                        header('Location: ' . $presentAsset['browser_download_url'], true, 302);
                        exit;
                    }
                }
            }
        }
    }
    $json(404, ['message' => 'Not Found']);
}

// A redirect endpoint lets the HTTP suite prove that every hop is checked.
if ($method === 'GET' && $path === '/redirect/foreign') {
    header('Location: https://evil.example/release.zip', true, 302);
    exit;
}
if ($method === 'GET' && $path === '/redirect/local') {
    header('Location: ' . $origin . '/owner/repo/releases/download/v0.2.0/gestalt-0.2.0.zip', true, 302);
    exit;
}

// Browser download URL: /owner/repo/releases/download/{tag}/{filename}
if ($method === 'GET' && preg_match('#^/owner/repo/releases/download/([^/]+)/([^/]+)$#', $path, $matches) === 1) {
    $name = rawurldecode($matches[2]);
    if ($name === '' || $name !== basename($name) || str_contains($name, '..')) {
        $json(403, ['message' => 'Forbidden']);
    }
    $file = $dir . '/' . $name;
    if (!is_file($file)) {
        $json(404, ['message' => 'Not Found']);
    }

    header('Content-Type: ' . (str_ends_with($name, '.json') ? 'application/json' : 'application/zip'));
    header('Content-Disposition: attachment; filename="' . $name . '"');
    readfile($file);
    exit;
}

$json(404, ['message' => 'Not Found']);
