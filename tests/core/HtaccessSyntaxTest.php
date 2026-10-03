<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the shipped Apache configuration (task F1 follow-up).
 *
 * Why this test exists: the shipped .htaccess declared
 *
 *     AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css
 *                                 application/javascript application/json
 *
 * across two lines. .htaccess has no line continuation, so the second line is a
 * directive of its own. Apache answers "Invalid command 'application/javascript'"
 * — a 500 for every request in the directory. It stayed silent for months because
 * the block sits inside <IfModule mod_deflate.c> and the module was not loaded.
 * The moment a host enabled mod_deflate, the site broke.
 *
 * A configuration file that only works while the feature it configures is absent
 * is a latent failure, and nothing in the suite noticed. This test is the notice.
 */
class HtaccessSyntaxTest extends TestCase
{
    /**
     * Directives the shipped .htaccess is allowed to use.
     *
     * The point of an allowlist rather than a "looks fine" heuristic: the failure
     * shape was a line whose first token is a MIME type. An allowlist refuses any
     * token that is not a directive, which is the same judgement Apache makes.
     *
     * @var list<string>
     */
    private const ALLOWED_DIRECTIVES = [
        'Options',
        'AddDefaultCharset',
        'AddOutputFilterByType',
        'ExpiresActive',
        'ExpiresByType',
        'Header',
        'Require',
        'RewriteCond',
        'RewriteEngine',
        'RewriteRule',
        'SetHandler',
        'AllowOverride',
        'DirectoryIndex',
        'FileETag',
        'AddType',
        'Deny',
        'Allow',
        'Include',
        'ErrorDocument',
        'CustomLog',
        'ErrorLog',
    ];

    /**
     * The non-comment, non-blank lines of a configuration file.
     *
     * Takes the path, not the contents: passing a contents string here is how a
     * helper silently returns nothing and a test passes for the wrong reason.
     *
     * @return list<string>
     */
    private function lines(string $file): array
    {
        $out = [];
        foreach (preg_split('/\r?\n/', (string) file_get_contents($file)) as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $out[] = $trimmed;
        }
        return $out;
    }

    public function testEveryLineOfTheShippedHtaccessIsADirectiveOrABlock(): void
    {
        $file = dirname(__DIR__, 2) . '/.htaccess';
        $this->assertFileExists($file);

        $offenders = [];

        foreach ($this->lines($file) as $line) {
            if (preg_match('/^<\/?[A-Za-z]/', $line)) {
                // <IfModule ...>, <FilesMatch ...>, </IfModule>
                continue;
            }

            $first = preg_split('/\s+/', $line)[0] ?? '';

            if (!in_array($first, self::ALLOWED_DIRECTIVES, true)) {
                $offenders[] = $line;
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'every line of .htaccess must start with a known directive; '
            . "these do not (Apache would read them as their own directive):\n"
            . implode("\n", $offenders)
        );
    }

    public function testAddOutputFilterByTypeIsDeclaredOnASingleLine(): void
    {
        $file = dirname(__DIR__, 2) . '/.htaccess';

        foreach ($this->lines($file) as $line) {
            if (!str_starts_with($line, 'AddOutputFilterByType')) {
                continue;
            }

            // The exact shape of the old bug: a MIME type on a line of its own.
            $this->assertMatchesRegularExpression(
                '/^AddOutputFilterByType\s+DEFLATE\s+(\S+\s*)+$/',
                $line,
                'the filter list must sit on the same line as the directive'
            );
        }
    }

    public function testDeflateCompressionLevelIsNotUsedInHtaccess(): void
    {
        // Apache: "DeflateCompressionLevel not allowed here" in .htaccess context.
        // Checked on the directive lines only - a comment may name the directive
        // while explaining why it is absent, and that is not a configuration.
        foreach ($this->lines(dirname(__DIR__, 2) . '/.htaccess') as $line) {
            $this->assertStringNotContainsString('DeflateCompressionLevel', $line);
        }
    }

    public function testCompressionIsDeclaredForTextTypesOnly(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');
        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');

        // Types that are already compressed and measured to grow under gzip
        // (woff2 +41 / +47 bytes, avif +28 bytes) must not appear in a filter list.
        // Checked inside the filter list, not anywhere in the file: the same media
        // types belong in the Expires block, with the opposite decision.
        $deflated = $this->deflatedTypes(dirname(__DIR__, 2) . '/.htaccess', 'AddOutputFilterByType');
        foreach (['image/png', 'image/jpeg', 'image/webp', 'image/avif', 'font/woff2', 'image/gif'] as $type) {
            $this->assertNotContains($type, $deflated, '.htaccess must not deflate ' . $type);
        }

        $this->assertContains('text/css', $deflated);
        $this->assertContains('application/javascript', $deflated);

        $this->assertMatchesRegularExpression('/gzip\s+on;/', $nginx, 'the nginx reference must declare compression');

        preg_match('/gzip_types[^;]*;/', $nginx, $gzipTypes);
        $nginxTypes = preg_split('/\s+/', trim((string) ($gzipTypes[0] ?? ''), ';')) ?: [];
        array_shift($nginxTypes); // the "gzip_types" token itself

        foreach (['text/css', 'application/javascript', 'image/svg+xml'] as $type) {
            $this->assertContains($type, $nginxTypes, 'the nginx reference must compress ' . $type);
        }
        foreach (['image/png', 'image/jpeg', 'image/webp', 'image/avif', 'font/woff2'] as $type) {
            $this->assertNotContains($type, $nginxTypes, 'the nginx reference must not deflate ' . $type);
        }
    }

    /**
     * The content types a directive lists, taken from the directive's own line.
     *
     * @return list<string>
     */
    private function deflatedTypes(string $file, string $directive): array
    {
        $types = [];
        foreach ($this->lines($file) as $line) {
            if (!str_starts_with($line, $directive)) {
                continue;
            }
            $tokens = preg_split('/\s+/', $line) ?: [];
            array_shift($tokens); // AddOutputFilterByType
            array_shift($tokens); // DEFLATE
            foreach ($tokens as $token) {
                if ($token !== '') {
                    $types[] = $token;
                }
            }
        }
        return $types;
    }

    public function testBothConfigsApplyTheSameRuleToCodeAssets(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');
        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');

        $rule = 'public, max-age=0, must-revalidate';

        $this->assertStringContainsString($rule, $htaccess, '.htaccess must state the revalidate rule');
        $this->assertStringContainsString($rule, $nginx, 'nginx.conf must state the same rule');

        // A long max-age on css/js is the failure this task removed: an update
        // behind a hand-maintained ?v= stamp would silently serve the old file.
        $this->assertStringNotContainsString('text/css "access plus 1 month"', $htaccess);
        $this->assertStringNotContainsString('application/javascript "access plus 1 month"', $htaccess);
        $this->assertStringNotContainsString('expires 30d', $nginx, 'css/js must not carry a 30-day max-age');
    }

    public function testUploadedMediaKeepsALongLifetimeInBothConfigs(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/.htaccess');
        $nginx = (string) file_get_contents(dirname(__DIR__, 2) . '/nginx.conf');

        // upload.php gives every file a unique suffix, so a media URL that exists
        // never changes content. That is what makes a year defensible here and not
        // defensible for css/js.
        $this->assertMatchesRegularExpression('/ExpiresByType image\/png "access plus 1 year"/', $htaccess);
        $this->assertMatchesRegularExpression('/max-age=31536000/', $htaccess);
        $this->assertMatchesRegularExpression('/max-age=31536000/', $nginx);
    }
}
