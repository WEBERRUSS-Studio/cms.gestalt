<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * The thumbnail door (SEC-09, assessment F12): api/files/thumbnail.php must
 * gate on the file.view RESOURCE permission — the door its sibling file
 * endpoints (index.php, usage.php, usage-index.php) all carry — not on bare
 * login; and the image response of an authenticated endpoint is a cache
 * posture decided IN THIS ROW: private, named, pinned. A shared cache never
 * holds bytes that sit behind a session.
 *
 * This harness is a REAL http wire (php -S + cookie jar), not the spawned
 * child of PasswordRotationWireTest: measured 2026-12-14, the CLI SAPI's
 * headers_list() is empty — header() is a no-op there — so a pin of wire
 * headers can only be taken over HTTP. api/ and core/ are COPIED into the
 * scratch (a symlink would resolve __DIR__ back to the repo via realpath and
 * BASE_PATH would name the dev checkout — Decision 0016's address rule in
 * miniature); the rest is symlinked. The thumbnail file is PLANTED so
 * hasThumbnail() answers true — gd is absent on this host (DoctorCommandTest
 * pins that state), the door and the headers are what is pinned. Two measured
 * harness traps, both hardened here: the CLI SAPI's headers_list() is empty
 * (header() is a no-op there — 2026-12-14), and a random port can meet a
 * FOREIGN listener, an open-socket probe then reads that stranger (measured
 * flake on the dev checkout the day of the merge) — so the port is
 * OS-assigned and readiness speaks the api itself.
 */
final class ThumbnailGateWireTest extends TestCase
{
    private string $dir = '';

    /** @var resource */
    private $server = null;

    private int $port = 0;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-thumb-wire-' . uniqid('', true);
        $repo = dirname(__DIR__, 2);
        mkdir($this->dir . '/content/collections', 0777, true);
        mkdir($this->dir . '/content/trash', 0777, true);
        mkdir($this->dir . '/content/revisions', 0777, true);
        mkdir($this->dir . '/site', 0777, true);
        mkdir($this->dir . '/uploads', 0777, true);

        // Copy, never symlink: __FILE__ resolves symlinks, and a symlinked
        // api/ would make BASE_PATH the dev checkout.
        exec('cp -r ' . escapeshellarg($repo . '/api') . ' ' . escapeshellarg($this->dir . '/api'));
        exec('cp -r ' . escapeshellarg($repo . '/core') . ' ' . escapeshellarg($this->dir . '/core'));
        foreach (['extensions', 'modules', 'blueprints'] as $entry) {
            if (is_dir($repo . '/' . $entry)) {
                symlink($repo . '/' . $entry, $this->dir . '/' . $entry);
            }
        }

        // The login budget is not the subject of this file (the throttle has
        // its own pins); the five logins below must not trip it. Injected via
        // auto_prepend_file — api/bootstrap.php's own declare(strict_types=1)
        // forbids prepending inside the file itself (measured fatal).
        file_put_contents($this->dir . '/prepend.php',
            "<?php\ndefine('RATE_LIMITING_DISABLED', true);\n");

        $hash = password_hash('wirepass1', PASSWORD_DEFAULT);
        $users = [];
        foreach (['admin', 'redakteur', 'autor', 'mitarbeiter', 'zuschauer'] as $role) {
            $users[] = ['username' => 'u-' . $role, 'password' => $hash, 'role' => $role];
        }
        file_put_contents($this->dir . '/site/config.php', '<?php return ' . var_export([
            'site' => ['title' => 'Wire', 'debug' => false],
            'users' => $users,
            'cache' => ['enabled' => false],
        ], true) . ';');

        // The image and its pre-existing thumbnail: hasThumbnail() is true,
        // generateThumbnail() (absent gd) never runs.
        file_put_contents($this->dir . '/uploads/photo.jpg', "\xff\xd8\xff\xe0original");
        file_put_contents($this->dir . '/uploads/photo_thumb.jpg', "\xff\xd8\xff\xe0thumbbytes");

        // OS-assigned free port, then a readiness check that speaks OUR api
        // (measured flake on the dev checkout, 2026-12-14: a random port can
        // meet a foreign listener, and an open-port probe then reads that
        // stranger — the check must be an endpoint answer, not a socket).
        $listener = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($listener === false) {
            $this->fail("no free port for php -S: $errstr");
        }
        $name = (string) stream_socket_get_name($listener, false);
        $this->port = (int) substr($name, (int) strrpos($name, ':') + 1);
        fclose($listener);

        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $this->server = proc_open(
            sprintf('php -d auto_prepend_file=%s -S 127.0.0.1:%d -t %s',
                escapeshellarg($this->dir . '/prepend.php'), $this->port, escapeshellarg($this->dir)),
            $descriptors,
            $pipes
        );
        if (!is_resource($this->server)) {
            $this->fail('php -S did not start');
        }
        $ready = false;
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $body = @file_get_contents('http://127.0.0.1:' . $this->port . '/api/csrf-token.php');
            if (is_string($body) && str_contains($body, '"token"')) {
                $ready = true;
                break;
            }
            usleep(100_000);
        }
        if (!$ready) {
            $this->fail('the scratch instance never answered /api/csrf-token.php on port ' . $this->port);
        }
    }

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /**
     * One HTTP exchange; returns status, response headers and body.
     *
     * @param list<string> $headerLines
     * @return array{status:int, headers:list<string>, body:string}
     */
    private function request(string $method, string $path, array $headerLines = [], array $postFields = []): array
    {
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $headerLines),
            'content' => $postFields === [] ? '' : http_build_query($postFields),
            'ignore_errors' => true,
            'timeout' => 10,
        ]]);
        $body = (string) @file_get_contents('http://127.0.0.1:' . $this->port . $path, false, $context);
        $headersOut = isset($http_response_header) ? $http_response_header : [];

        if ($headersOut === []) {
            $this->fail("no HTTP answer for {$method} {$path}");
        }
        if (!preg_match('#^HTTP/\S+\s+(\d{3})#', $headersOut[0], $m)) {
            $this->fail("unparseable status line for {$method} {$path}: {$headersOut[0]}");
        }

        return ['status' => (int) $m[1], 'headers' => $headersOut, 'body' => $body];
    }

    /** @return list<string> one Cookie header line for a logged-in jar */
    private function loginJar(string $username): array
    {
        $csrf = $this->request('GET', '/api/csrf-token.php');
        $token = (json_decode($csrf['body'], true)['token'] ?? '');
        $this->assertNotSame('', $token, 'csrf-token endpoint: ' . $csrf['body']);

        // The token lives in the session — the POST must carry the cookie the
        // token exchange set. The endpoint answers with TWO identical
        // Set-Cookie lines (measured): a jar keyed by cookie name collapses
        // duplicates, and one Cookie header carries the pairs (a second
        // header line re-reads the cookie — measured: the duplicate pair
        // breaks the session and the answer comes 401).
        $jar = $this->collectCookies($csrf['headers']);

        $login = $this->request('POST', '/api/login.php', array_merge([
            'Content-Type: application/x-www-form-urlencoded',
            'X-CSRF-Token: ' . $token,
        ], $this->cookieHeader($jar)), ['username' => $username, 'password' => 'wirepass1']);
        $this->assertSame(200, $login['status'], 'login for ' . $username . ': ' . $login['body']);

        // login REGENERATES the session id (session fixation defense) — the
        // new PHPSESSID must REPLACE the pre-login one, never ride beside it.
        $jar = $this->collectCookies($login['headers']) + $jar;
        $this->assertNotCount(0, $jar, 'login set no session cookie');

        return $this->cookieHeader($jar);
    }

    /** @param list<string> $headers @return array<string,string> name => value */
    private function collectCookies(array $headers): array
    {
        $jar = [];
        foreach ($headers as $line) {
            if (stripos($line, 'set-cookie:') === 0) {
                $pair = trim((string) preg_replace('/^[Ss]et-[Cc]ookie:\s*/', '', $line));
                [$name, $value] = array_pad(explode('=', explode(';', $pair, 2)[0], 2), 2, '');
                if ($name !== '') {
                    $jar[$name] = $value;
                }
            }
        }
        return $jar;
    }

    /** @param array<string,string> $jar @return list<string> */
    private function cookieHeader(array $jar): array
    {
        if ($jar === []) {
            return [];
        }
        $pairs = [];
        foreach ($jar as $name => $value) {
            $pairs[] = $name . '=' . $value;
        }
        return ['Cookie: ' . implode('; ', $pairs)];
    }

    public function testAnonymousStillAnswersFourZeroOne(): void
    {
        $response = $this->request('GET', '/api/files/thumbnail.php?filename=photo.jpg');
        $this->assertSame(401, $response['status']);
    }

    /**
     * Access by PERMISSION, not by login: every shipped role holds file.view
     * (measured ladder in auth-permissions.php) — and a role the ladder does
     * not name answers zero permissions, so it is the no-access side.
     */
    public function testEveryShippedRolePassesAndAPermissionlessRoleRefuses(): void
    {
        foreach (['admin', 'redakteur', 'autor', 'mitarbeiter'] as $role) {
            $response = $this->request(
                'GET',
                '/api/files/thumbnail.php?filename=photo.jpg',
                $this->loginJar('u-' . $role)
            );
            $this->assertSame(200, $response['status'], "role {$role} holds file.view and must be served");
        }

        // The permission side of the door: a session that IS logged in but
        // whose role holds no file.view (an unknown role answers [] permissions)
        // is refused — the difference F12's Auth::require() cannot see.
        $response = $this->request(
            'GET',
            '/api/files/thumbnail.php?filename=photo.jpg',
            $this->loginJar('u-zuschauer')
        );
        $this->assertSame(403, $response['status'],
            'the door is the file.view permission, not the fact of a session');
    }

    public function testTheImageResponseIsPrivateCachePostureNamed(): void
    {
        // The row decides the posture on this authenticated route: private
        // (no shared cache holds session-gated bytes), max-age kept — and
        // PINNED, not left at the measured 'public, max-age=86400'.
        $response = $this->request('GET', '/api/files/thumbnail.php?filename=photo.jpg', $this->loginJar('u-admin'));
        $this->assertSame(200, $response['status']);
        $this->assertContains('Cache-Control: private, max-age=86400', $response['headers'],
            'headers on the wire: ' . implode(' | ', $response['headers']));
        $this->assertStringContainsString('thumbbytes', $response['body'], 'the planted thumbnail is what gets served');
    }

    public function testASvgResponseCarriesTheSamePosture(): void
    {
        // The SVG branch serves the original vector inline — same authenticated
        // door, so the same cache posture; it measured NO Cache-Control at all.
        file_put_contents($this->dir . '/uploads/mark.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        $response = $this->request('GET', '/api/files/thumbnail.php?filename=mark.svg', $this->loginJar('u-admin'));
        $this->assertSame(200, $response['status']);
        $this->assertContains('Cache-Control: private, max-age=86400', $response['headers'],
            'headers on the wire: ' . implode(' | ', $response['headers']));
    }

    public function testTheFallbackBranchCarriesTheSamePosture(): void
    {
        // Thumbnail generation failed (measured here: gd absent, no planted
        // thumb) — the endpoint serves the original. Same authenticated
        // bytes, so the same posture, not the bootstrap's no-store leftover.
        unlink($this->dir . '/uploads/photo_thumb.jpg');

        $response = $this->request('GET', '/api/files/thumbnail.php?filename=photo.jpg', $this->loginJar('u-admin'));
        $this->assertSame(200, $response['status']);
        $this->assertContains('Cache-Control: private, max-age=86400', $response['headers'],
            'headers on the wire: ' . implode(' | ', $response['headers']));
        $this->assertStringContainsString('original', $response['body'], 'the fallback serves the original');
    }
}
