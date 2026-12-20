<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * Every rate-limit refusal answers the ONE envelope (PRD-06, issue #578).
 *
 * The OpenAPI ErrorEnvelope — the settled ONE-shape convention for refusals —
 * says "every gate … answers this shape". The limiter was the family that
 * under-delivered: the endpoint-local limiter branches answered a hand-built
 * `{success, message}` with no `errors`, the global limiter's 429 added a
 * `rate_limit` member but dropped `errors`, and the MCP surface answered
 * `{success, message}` refusals while its own 429 skipped the standard
 * headers the catalogue §7 promises ("the house shape"). A strict parser
 * trusting the prose met undocumented variance (campaign finding INT-FS-3).
 *
 * The fix closed the code to the contract; this scan keeps it closed: it
 * cannot be forgotten by the next limiter branch, because a new refusal
 * either carries `errors` or has to sit in the exemption list below with a
 * reason. Source-shape scanning is this repository's family-invariant tool
 * (the ResourcePermissionGateTest pattern) — the wire side is pinned live
 * in the MCP suite's own 429/403 legs.
 */
final class LimiterEnvelopeGateTest extends TestCase
{
    /**
     * Surfaces outside the JSON-API envelope promise, named with the reason —
     * an exemption is a decision on the record, not a hole.
     *
     * @var array<string,string> path-prefix => reason
     */
    private const EXEMPT_PREFIXES = [
        'extensions/password/api.php' => 'the password control API publishes its OWN response family ({ok, error}); visitor login/logout HTTP errors use the house envelope',
    ];

    /**
     * Every 429 answer site under api/ and extensions/.
     *
     * @return list<array{file: string, call: string}> the file and the full
     *         call text of each limiter refusal
     */
    private function refusalSites(): array
    {
        $root = dirname(__DIR__, 2);
        $sites = [];
        foreach (['api', 'extensions'] as $dir) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $file) {
                /** @var \SplFileInfo $file */
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $rel = substr($file->getPathname(), strlen($root) + 1);
                foreach (self::EXEMPT_PREFIXES as $prefix => $reason) {
                    if (str_starts_with($rel, $prefix)) {
                        $this->assertStringStartsWith('extensions/', $rel, 'exemption stays scoped: ' . $reason);
                        continue 2;
                    }
                }
                $source = (string) file_get_contents($file->getPathname());
                foreach ($this->calls429($source) as $call) {
                    $sites[] = ['file' => $rel, 'call' => $call];
                }
            }
        }
        return $sites;
    }

    /**
     * The full text of every jsonApiResponse/jsonApiError call that answers 429.
     *
     * @return list<string>
     */
    private function calls429(string $source): array
    {
        $calls = [];
        if (!preg_match_all('/,\s*429\s*\)/', $source, $marks, PREG_OFFSET_CAPTURE)) {
            return $calls;
        }
        foreach ($marks[0] as $mark) {
            $end = $mark[1] + strlen($mark[0]);
            $start = max(
                (int) strrpos(substr($source, 0, $mark[1]), 'jsonApiResponse('),
                (int) strrpos(substr($source, 0, $mark[1]), 'jsonApiError(')
            );
            $this->assertGreaterThan(0, $start, 'a 429 answer must leave through an envelope door');
            $calls[] = substr($source, $start, $end - $start);
        }
        return $calls;
    }

    public function testEveryRateLimitRefusalCarriesTheErrorsMember(): void
    {
        $sites = $this->refusalSites();
        $this->assertGreaterThan(20, count($sites), 'the scan reaches the limiter family — a moved tree shape reddens the scan, not the promise');

        $missing = [];
        foreach ($sites as $site) {
            // jsonApiError builds the errors member; a hand-built body must
            // name it (the door is the house door — jsonApiError — but a
            // literal is scannable and stays legal when it carries the family).
            if (!str_starts_with($site['call'], 'jsonApiError') && !str_contains($site['call'], "'errors'")) {
                $missing[] = $site['file'] . ' — ' . preg_replace('/\s+/', ' ', substr($site['call'], 0, 90));
            }
        }
        $this->assertSame([], $missing, 'every 429 answers the ONE envelope (jsonApiError, or a body carrying errors):');
    }

    public function testTheGlobalLimiterRefusalCarriesTheErrorsMember(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/core/security/ratelimiter.php');
        $this->assertMatchesRegularExpression(
            '/handleExceeded[\s\S]*?echo json_encode\(\s*\[[^\]]*\'errors\'\s*=>\s*\[\]/',
            $source,
            'the global limiter answers the ONE envelope — rate_limit is a NAMED optional member, not a replacement for errors'
        );
    }

    public function testTheMcpRateLegAnswersWithTheStandardHeaders(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/extensions/mcp/api.php');
        $this->assertMatchesRegularExpression(
            '/RateLimiter::checkBucket\([\s\S]{0,400}?applyHeaders\([\s\S]{0,400}?429\)/',
            $source,
            'the MCP 429 carries the X-RateLimit headers like every other limiter answer (catalogue §7: "the house shape")'
        );
    }

    public function testMcpHttpRefusalsCarryTheErrorsMember(): void
    {
        $root = dirname(__DIR__, 2);
        $missing = [];
        $scanned = 0;

        foreach (['api.php', 'panel-audit.php', 'writes-entries.php', 'writes-pages.php'] as $file) {
            $path = $root . '/extensions/mcp/' . $file;
            $this->assertFileExists($path);
            $source = (string) file_get_contents($path);
            $scanned += substr_count($source, 'jsonApiResponse(');
            preg_match_all('/jsonApiResponse\(\s*\[(.*?)\]\s*,\s*\d+\s*\)/s', $source, $matches);
            foreach ($matches[1] as $body) {
                if (str_contains($body, "'success' => false") && !str_contains($body, "'errors'")) {
                    $missing[] = 'extensions/mcp/' . $file . ' — '
                        . preg_replace('/\s+/', ' ', trim($body));
                }
            }
        }

        $this->assertGreaterThan(0, $scanned, 'the MCP source scan must reach the endpoint files');
        $this->assertSame(
            [],
            $missing,
            'HTTP-layer MCP refusals use the house envelope; JSON-RPC protocol errors keep their own envelope'
        );
    }

    public function testPasswordExemptionNamesOnlyTheControlEndpoint(): void
    {
        $this->assertSame(
            ['extensions/password/api.php'],
            array_keys(self::EXEMPT_PREFIXES),
            'visitor login/logout are not the password control API family and must stay inside the gate scan'
        );
    }

    public function testPasswordLoginRefusalCarriesTheEndpointRetryAfter(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/extensions/password/login.php');
        $this->assertStringContainsString(
            "RateLimiter::resetTime('password:login:' . \$ip, 60)",
            $source,
            'the endpoint bucket refusal calculates seconds remaining from its own key'
        );
        $this->assertStringContainsString(
            "header('Retry-After: ' . \$retryAfter)",
            $source,
            'the endpoint bucket refusal names its own retry header'
        );
    }

    public function testLegacyTooManyRequestsHelperCarriesTheErrorsMember(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/core/helpers/json-response.php');
        $this->assertMatchesRegularExpression(
            '/function tooManyRequests[\s\S]*?\'errors\'\s*=>/',
            $source,
            'the latent legacy 429 helper must not omit the standard errors member'
        );
    }
}
