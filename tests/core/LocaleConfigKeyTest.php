<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Application;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the default-locale config key (E37).
 *
 * The defect, measured (.agents/audits/2026-10-04-e37-locale-config-key.md):
 *
 *   config shape                              config('locale.default_locale')
 *   ---------------------------------------------------------------------
 *   locale.default_locale = 'de'              'de'
 *   locale.default        = 'de'              'en'   <- the config had NO effect
 *   both (canonical 'en', legacy 'de')        'en'
 *
 * Every reader in core, in modules/content and in api/locales/* uses `locale.default_locale`
 * (modules/content/src/pages/page.php, modules/content/src/entries/entry.php,
 * modules/content/src/content/content.php, api/locales/translations.php,
 * api/entries/update.php ...), and the locales API
 * writes that same key (api/locales/index.php). But site/config.example.php,
 * tests/TestCase.php, tests/core/AuthTest.php and tests/e2e/lib/seed.php wrote
 * `locale.default` — a key nothing read. A site created from the example could
 * set a default locale that did nothing.
 *
 * The fix resolves the legacy spelling once, at config load
 * (Application::normalizeLocaleConfig), and corrects the writers to the canonical
 * spelling. Legacy is accepted, never preferred.
 */

final class LocaleConfigKeyTest extends TestCase
{
    /**
     * Invoke the private normalization the same way the constructor does.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private static function normalize(array $config): array
    {
        $app = (new \ReflectionClass(Application::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(Application::class, 'normalizeLocaleConfig');
        /** @var array<string, mixed> $result */
        $result = $method->invoke($app, $config);
        return $result;
    }

    public function testLegacyKeyResolvesToTheCanonicalKey(): void
    {
        $out = self::normalize(['locale' => ['available_locales' => ['en', 'de'], 'default' => 'de']]);
        self::assertSame('de', $out['locale']['default_locale'] ?? null, 'a config that only spells the legacy key must still take effect');
    }

    public function testCanonicalKeyWinsWhenBothSpellingsExist(): void
    {
        $out = self::normalize(['locale' => ['available_locales' => ['en', 'de'], 'default_locale' => 'en', 'default' => 'de']]);
        self::assertSame('en', $out['locale']['default_locale']);
        // The legacy entry is not deleted: a config file keeps its own content
        // when it is rewritten by the panel.
        self::assertSame('de', $out['locale']['default']);
    }

    public function testCanonicalKeyIsLeftAlone(): void
    {
        $out = self::normalize(['locale' => ['available_locales' => ['en', 'de'], 'default_locale' => 'de']]);
        self::assertSame('de', $out['locale']['default_locale']);
        self::assertArrayNotHasKey('default', $out['locale'], 'no legacy key is invented');
    }

    public function testConfigWithoutALocaleBlockIsUntouched(): void
    {
        $in = ['site' => ['title' => 'x']];
        self::assertSame($in, self::normalize($in));
    }

    public function testEmptyCanonicalValueIsReplacedByTheLegacyValue(): void
    {
        $out = self::normalize(['locale' => ['default_locale' => '', 'default' => 'de']]);
        self::assertSame('de', $out['locale']['default_locale'], "an empty canonical value must not shadow a real legacy value");
    }

    /**
     * No reader may read the legacy spelling again — that is what made the key
     * silently ineffective in the first place.
     */
    public function testNoReaderUsesTheLegacySpelling(): void
    {
        $files = self::phpFiles(['core', 'api', 'extensions']);
        $hits = [];
        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            // config('locale.default') or config('locale.default' — but never default_locale
            if (preg_match('/config\(\s*[\'"]locale\.default[\'"](?!\s*[\'"]?\s*,\s*[\'"]?_locale)/', $source)) {
                $hits[] = str_replace(dirname(__DIR__, 2) . '/', '', $file);
            }
        }
        self::assertSame([], $hits, 'readers must use locale.default_locale; the legacy spelling is resolved once at config load');
    }

    /**
     * The writers that created the defect must now write the canonical key.
     */
    public function testExampleConfigAndFixturesWriteTheCanonicalKey(): void
    {
        $root = dirname(__DIR__, 2);
        // tests/TestCase.php and tests/core/AuthTest.php used to be listed here. Since
        // under the isolation rule they write no config at all — both delegate to
        // tests/Support/SiteConfigFixture.php, which is the single writer and therefore
        // the file this assertion has to read.
        $targets = [
            'site/config.example.php',
            'tests/Support/SiteConfigFixture.php',
            'tests/e2e/lib/seed.php',
        ];
        foreach ($targets as $relative) {
            $source = (string) file_get_contents($root . '/' . $relative);
            self::assertStringContainsString('default_locale', $source, "{$relative} must write the canonical key");
            self::assertDoesNotMatchRegularExpression(
                '/\'locale\'\s*=>\s*\[[^\]]*?\'default\'\s*=>/s',
                $source,
                "{$relative} must not write the inert 'default' key inside the locale block"
            );
        }
    }

    /**
     * The canonical key is the one the locales API maintains, and the panel's
     * order rule (first available locale = default) keeps it in sync.
     *
     * PILLAR-07 wave 2 moved the write logic from api/locales/index.php to
     * core/i18n/locale-config.php — the rule is unchanged and the test follows
     * the writer.
     */
    public function testLocalesApiWritesTheCanonicalKey(): void
    {
        $root = dirname(__DIR__, 2);
        $service = (string) file_get_contents($root . '/core/i18n/locale-config.php');
        self::assertMatchesRegularExpression('/\$config\[\'locale\'\]\[\'default_locale\'\]\s*=/', $service);
        self::assertDoesNotMatchRegularExpression('/\$config\[\'locale\'\]\[\'default\'\]\s*=/', $service);

        // The endpoint keeps no locale write of its own anymore — neither key.
        $endpoint = (string) file_get_contents($root . '/api/locales/index.php');
        self::assertDoesNotMatchRegularExpression('/\$config\[\'locale\'\]\[\'default(_locale)?\'\]\s*=/', $endpoint);
    }

    /**
     * End-to-end: the constructor must actually apply the normalization.
     *
     * The unit tests above call the private method directly, which would still
     * pass if nothing ever called it (proven by mutation: removing the call from
     * the constructor left them green). This test therefore boots the real core
     * in a child process — its own SITE_DIR, its own singleton — and asserts
     * what config('locale.default_locale') returns for the three config shapes.
     */
    public function testConfigLoadNormalizesTheLegacyKeyEndToEnd(): void
    {
        $root = dirname(__DIR__, 2);
        $tmp = sys_get_temp_dir() . '/e37-config-test-' . getmypid();
        @mkdir($tmp . '/site', 0755, true);

        $child = $tmp . '/child.php';
        file_put_contents($child, <<<'PHP'
            <?php
            $checkout = $argv[1];
            $siteDir  = $argv[2];
            define('BASE_PATH', $checkout);
            define('SITE_DIR', $siteDir);
            define('CONTENT_DIR', dirname($siteDir) . '/content');
            require_once $checkout . '/core/autoloader.php';
            require_once $checkout . '/core/helpers.php';
            echo config('locale.default_locale', 'en');
            PHP);

        $cases = [
            'canonical only'        => ['locale' => ['available_locales' => ['en', 'de'], 'default_locale' => 'de']],
            'legacy only'           => ['locale' => ['available_locales' => ['en', 'de'], 'default' => 'de']],
            'both, canonical en'    => ['locale' => ['available_locales' => ['en', 'de'], 'default_locale' => 'en', 'default' => 'de']],
        ];
        $expected = ['canonical only' => 'de', 'legacy only' => 'de', 'both, canonical en' => 'en'];

        try {
            foreach ($cases as $label => $configArray) {
                file_put_contents(
                    $tmp . '/site/config.php',
                    "<?php\n\nreturn " . var_export($configArray, true) . ";\n"
                );
                $out = shell_exec(sprintf(
                    '%s %s %s %s 2>&1',
                    escapeshellarg(PHP_BINARY),
                    escapeshellarg($child),
                    escapeshellarg($root),
                    escapeshellarg($tmp . '/site')
                ));
                self::assertSame(
                    $expected[$label],
                    trim((string) $out),
                    "config shape '{$label}' must resolve to {$expected[$label]} (got: {$out})"
                );
            }
        } finally {
            $rm = static function (string $dir) use (&$rm): void {
                foreach (scandir($dir) ?: [] as $entry) {
                    if ($entry === '.' || $entry === '..') continue;
                    $path = $dir . '/' . $entry;
                    is_dir($path) ? $rm($path) : @unlink($path);
                }
                @rmdir($dir);
            };
            $rm($tmp);
        }
    }

    /**
     * @param list<string> $dirs
     * @return list<string>
     */
    private static function phpFiles(array $dirs): array
    {
        $root = dirname(__DIR__, 2);
        $out = [];
        foreach ($dirs as $dir) {
            $base = $root . '/' . $dir;
            if (!is_dir($base)) continue;
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                    $out[] = $file->getPathname();
                }
            }
        }
        return $out;
    }

    /**
    * The isolation rule: a test never names the real site config. The two files that used to
     * write one must now delegate, so a future test cannot reintroduce the defect.
     */
    public function testTestsNeverWriteTheRealSiteConfig(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['tests/TestCase.php', 'tests/core/AuthTest.php'] as $relative) {
            $source = (string) file_get_contents($root . '/' . $relative);
            self::assertStringNotContainsString(
                "/site/config.php",
                $source,
                "{$relative} must not name the real site config — write through tests/Support/SiteConfigFixture.php"
            );
        }
    }
}
