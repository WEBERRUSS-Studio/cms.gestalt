<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * The password extension's visitor endpoints at the HTTP seam.
 *
 * The control API keeps its own {ok, error} family, but login/logout are not
 * that family: their HTTP errors must use the house envelope. This is a real
 * php -S wire, not a CLI child: headers_list() is empty under the CLI SAPI and
 * cannot pin Retry-After. Only tracked files are copied into the scratch
 * instance; the gate is armed through the scratch site config, never through
 * repository runtime state.
 */
final class PasswordEndpointEnvelopeWireTest extends TestCase
{
    private string $dir = '';

    /** @var resource|null */
    private $server = null;

    private int $port = 0;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-password-envelope-' . uniqid('', true);
        foreach (['content/collections', 'content/trash', 'content/revisions', 'site', 'uploads', '.logs'] as $dir) {
            mkdir($this->dir . '/' . $dir, 0777, true);
        }
        foreach (['api', 'core', 'extensions/password'] as $path) {
            $this->copyTracked($path);
        }

        $hash = password_hash('gate-secret', PASSWORD_DEFAULT);
        file_put_contents($this->dir . '/site/config.php', '<?php return ' . var_export([
            'site' => ['title' => 'Password wire', 'debug' => false],
            'users' => [
                ['username' => 'admin', 'password' => $hash, 'role' => 'admin', 'password_changed_at' => time()],
            ],
            'cache' => ['enabled' => false],
            'extensions' => ['password' => [
                'enabled' => true,
                'password_hash' => password_hash('gate-secret', PASSWORD_DEFAULT),
            ]],
        ], true) . ';');

        $listener = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($listener === false) {
            $this->fail("no free port for php -S: $errstr");
        }
        $name = (string) stream_socket_get_name($listener, false);
        $this->port = (int) substr($name, (int) strrpos($name, ':') + 1);
        fclose($listener);

        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $this->server = proc_open(
            sprintf('php -S 127.0.0.1:%d -t %s', $this->port, escapeshellarg($this->dir)),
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
            $this->fail('the scratch instance never answered /api/csrf-token.php');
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

    /** Copy only tracked files, including the current working-tree edits. */
    private function copyTracked(string $path): void
    {
        $repo = dirname(__DIR__, 2);
        $listing = (string) shell_exec(
            'git -C ' . escapeshellarg($repo) . ' ls-files -z -- ' . escapeshellarg($path)
        );
        foreach (explode("\0", rtrim($listing, "\0")) as $relative) {
            if ($relative === '') {
                continue;
            }
            $target = $this->dir . '/' . $relative;
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0777, true);
            }
            if (!copy($repo . '/' . $relative, $target)) {
                $this->fail('could not copy tracked fixture file: ' . $relative);
            }
        }
    }

    /**
     * @param list<string> $headerLines
     * @param array<string,mixed> $postFields
     * @return array{status:int, headers:list<string>, body:string}
     */
    private function request(string $method, string $path, array $headerLines = [], array $postFields = []): array
    {
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $headerLines),
            'content' => $postFields === [] ? '' : http_build_query($postFields),
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 10,
        ]]);
        $body = (string) @file_get_contents('http://127.0.0.1:' . $this->port . $path, false, $context);
        $headers = $http_response_header ?? [];
        if ($headers === []) {
            $this->fail("no HTTP answer for {$method} {$path}");
        }
        if (!preg_match('#^HTTP/\S+\s+(\d{3})#', $headers[0], $m)) {
            $this->fail("unparseable status line for {$method} {$path}: {$headers[0]}");
        }

        return ['status' => (int) $m[1], 'headers' => $headers, 'body' => $body];
    }

    /** @return array{0:string, 1:list<string>} CSRF token and session cookie header */
    private function visitorSession(): array
    {
        $csrf = $this->request('GET', '/api/csrf-token.php');
        $token = (string) (json_decode($csrf['body'], true)['token'] ?? '');
        $this->assertNotSame('', $token, 'the visitor session must receive a CSRF token');

        $jar = [];
        foreach ($csrf['headers'] as $line) {
            if (stripos($line, 'set-cookie:') !== 0) {
                continue;
            }
            $pair = trim((string) preg_replace('/^Set-Cookie:\s*/i', '', $line));
            [$name, $value] = array_pad(explode('=', explode(';', $pair, 2)[0], 2), 2, '');
            if ($name !== '') {
                $jar[$name] = $value;
            }
        }
        $cookies = $jar === [] ? [] : ['Cookie: ' . implode('; ', array_map(
            static fn (string $name, string $value): string => $name . '=' . $value,
            array_keys($jar),
            $jar
        ))];

        return [$token, $cookies];
    }

    /** @param list<string> $headers */
    private function header(array $headers, string $name): ?string
    {
        foreach ($headers as $line) {
            if (stripos($line, $name . ':') === 0) {
                return trim(substr($line, strlen($name) + 1));
            }
        }

        return null;
    }

    /** @return array<string,mixed> */
    private function jsonBody(array $response): array
    {
        $body = json_decode($response['body'], true);
        $this->assertIsArray($body, 'the endpoint must answer JSON: ' . $response['body']);

        return $body;
    }

    private function seedBucket(string $key, int $count): void
    {
        $bucketDir = $this->dir . '/.cache/rate_limits';
        if (!is_dir($bucketDir)) {
            mkdir($bucketDir, 0777, true);
        }
        file_put_contents(
            $bucketDir . '/' . md5('rate:' . $key) . '.json',
            json_encode(['timestamps' => array_fill(0, $count, time())])
        );
    }

    /** @return array{0:array{status:int, headers:list<string>, body:string}, 1:array<string,mixed>} */
    private function postLogin(string $token, array $cookies, bool $withCsrf = true): array
    {
        $headers = array_merge($cookies, ['Content-Type: application/x-www-form-urlencoded']);
        if ($withCsrf) {
            $headers[] = 'X-CSRF-Token: ' . $token;
        }
        $response = $this->request(
            'POST',
            '/extensions/password/login.php',
            $headers,
            ['password' => 'wrong']
        );

        return [$response, $this->jsonBody($response)];
    }

    public function testArmedVisitorNotFoundAnswersTheHouseEnvelope(): void
    {
        foreach (['/extensions/password/login.php', '/extensions/password/logout.php'] as $endpoint) {
            $response = $this->request('GET', $endpoint);
            $body = $this->jsonBody($response);

            $this->assertSame(404, $response['status'], $response['body']);
            $this->assertFalse($body['success'] ?? null);
            $this->assertArrayHasKey('errors', $body, $endpoint . ' must use the house envelope');
        }
    }

    public function testArmedGateRejectsMissingCsrfBeforeTheVisitorBucket(): void
    {
        [$token, $cookies] = $this->visitorSession();
        [$response, $body] = $this->postLogin($token, $cookies, false);

        $this->assertSame(419, $response['status'], $response['body']);
        $this->assertFalse($body['success'] ?? null);
        $this->assertArrayHasKey('errors', $body);
    }

    public function testExhaustedVisitorBucketAnswersTheHouseEnvelopeAndOwnRetryAfter(): void
    {
        [$token, $cookies] = $this->visitorSession();
        $this->seedBucket('password:login:127.0.0.1', 10);
        [$response, $body] = $this->postLogin($token, $cookies);

        $this->assertSame(429, $response['status'], $response['body']);
        $this->assertSame('Too many attempts — slow down.', $body['message'] ?? null);
        $this->assertArrayHasKey('errors', $body);
        $retryAfter = $this->header($response['headers'], 'Retry-After');
        $this->assertNotNull($retryAfter, 'the endpoint bucket must name its own retry delay');
        $this->assertGreaterThanOrEqual(1, (int) $retryAfter);
        $this->assertLessThanOrEqual(60, (int) $retryAfter);
        $this->assertNotNull($this->header($response['headers'], 'X-RateLimit-Limit'), 'the global limiter headers remain present');
    }

    public function testExhaustedGlobalBucketKeepsTheGlobalLimiterContract(): void
    {
        [$token, $cookies] = $this->visitorSession();
        $this->seedBucket('127.0.0.1:/extensions/password/login.php', 30);
        [$response, $body] = $this->postLogin($token, $cookies);

        $this->assertSame(429, $response['status'], $response['body']);
        $this->assertSame('Too many requests. Please try again later.', $body['message'] ?? null);
        $this->assertArrayHasKey('errors', $body);
        $this->assertArrayHasKey('rate_limit', $body);
        $this->assertNotNull($this->header($response['headers'], 'Retry-After'));
    }

    public function testWrongPasswordKeepsItsUniformRedirectShape(): void
    {
        [$token, $cookies] = $this->visitorSession();
        [$response, $body] = $this->postLogin($token, $cookies);

        $this->assertSame(303, $response['status'], $response['body']);
        $this->assertSame(['success' => false, 'message' => 'Wrong password.'], $body);
    }
}
