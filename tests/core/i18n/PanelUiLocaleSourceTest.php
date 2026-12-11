<?php

declare(strict_types=1);

namespace gestalt\tests\core\i18n;

use PHPUnit\Framework\TestCase;
use gestalt\Locale;

/**
 * E36 — the panel UI language has one source, and the panel reads it.
 *
 * Measured in the live panel (Apache route, logged in, 2026-10-04):
 *
 *   ui.php                    -> de   (session via Locale::detect)
 *   ui.php?locale=en          -> en   (what the panel boot always sent)
 *   ui.php?locale=de          -> de
 *   localStorage['gestalt.uiLocale'] -> null
 *   store.state.uiLocale      -> en   (from default_locale)
 *   i18n.getLocale() after reload -> en  while the server said de
 *
 * `Api.setLocale()` wrote $_SESSION['locale'] and nothing read it back. The boot
 * derived the UI language from localStorage-or-config-default and pinned ?locale=
 * on every translations request, so a language switch survived only inside the
 * browser that made it.
 *
 * Owner decision 2026-10-04: the source is the server's detected locale
 * (URL prefix -> session -> browser header -> config default), and the session key
 * stays shared with the site — a panel language switch also drives site locale
 * detection for that browser. An explicit local choice remains a local override.
 */
final class PanelUiLocaleSourceTest extends TestCase
{
    private const ENDPOINT = __DIR__ . '/../../../api/locales/index.php';
    // QUALITY-43: loadLocales() moved from store.js (1 334 lines) into the
    // locales domain slice behind the façade — the pin follows the code it
    // pins, and the assertions below are unchanged.
    private const STORE = __DIR__ . '/../../../panel/js/store/locales.js';

    /** @var array<string,mixed>|null */
    private ?array $savedSession = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION ?? null;
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession ?? [];
        parent::tearDown();
    }

    // ── The source itself ────────────────────────────────────

    public function testSessionIsTheLocaleSourceWhenNoUrlPrefixIsPresent(): void
    {
        Locale::init(['available_locales' => ['en', 'de'], 'default_locale' => 'en']);
        $_SESSION['locale'] = 'de';

        $this->assertSame('de', Locale::detect(), 'the session entry written by handleSetLocale must be the detected locale');
    }

    public function testDetectionFallsBackToTheConfiguredDefaultWithoutASession(): void
    {
        Locale::init(['available_locales' => ['en', 'de'], 'default_locale' => 'en']);

        $this->assertSame('en', Locale::detect());
    }

    public function testASessionValueThatIsNotAvailableIsIgnored(): void
    {
        Locale::init(['available_locales' => ['en', 'de'], 'default_locale' => 'en']);
        $_SESSION['locale'] = 'xx';

        $this->assertNotSame('xx', Locale::detect());
    }

    // ── The endpoint exposes that source ─────────────────────

    public function testLocalesEndpointPayloadCarriesTheDetectedLocale(): void
    {
        $source = (string) file_get_contents(self::ENDPOINT);

        $this->assertStringContainsString(
            "'locale' => \$detectedLocale",
            $source,
            'api/locales/index.php GET must answer with the detected locale, not only the configured default'
        );
        $this->assertMatchesRegularExpression(
            '/Locale::detect\(\)/',
            $source,
            'that value has to come from Locale::detect() — the chain the panel boot reads'
        );
        // Locale::detect() reads Locale::$config; without init() it would answer from
        // the built-in ['en'] and the payload would be wrong in a quiet way.
        $this->assertMatchesRegularExpression(
            '/Locale::init\(\$config\[\'locale\'\]/',
            $source,
            'the endpoint must initialise the locale config before detecting'
        );
    }

    // ── The panel binds its boot to that source ──────────────

    public function testPanelBootReadsTheServerLocaleWhenNoLocalChoiceExists(): void
    {
        $source = (string) file_get_contents(self::STORE);

        $this->assertMatchesRegularExpression(
            '/data\.locale\s*&&\s*\(data\.locales\s*\|\|\s*\[\]\)\.some\(\(l\)\s*=>\s*l\.code\s*===\s*data\.locale\)/',
            $source,
            'store.loadLocales() must take uiLocale from the server locale when localStorage holds nothing usable'
        );
    }

    public function testServerLocaleIsConsultedBeforeTheConfiguredDefault(): void
    {
        $source = (string) file_get_contents(self::STORE);

        $uiLocaleBlock = $this->extractUiLocaleBlock($source);

        $atLocal = strpos($uiLocaleBlock, 'gestalt.uiLocale');
        $atServer = strpos($uiLocaleBlock, 'data.locale');
        $atDefault = strpos($uiLocaleBlock, 'data.default_locale');

        $this->assertNotFalse($atLocal);
        $this->assertNotFalse($atServer, 'the server locale is missing from the uiLocale decision');
        $this->assertNotFalse($atDefault);
        $this->assertLessThan($atServer, $atLocal, 'a local choice must stay the first precedence');
        $this->assertLessThan($atDefault, $atServer, 'the server answer must win over the configured default');
    }

    /**
     * The uiLocale decision inside loadLocales(), isolated so a change elsewhere in
     * the 1200-line file cannot satisfy the ordering assertions.
     */
    private function extractUiLocaleBlock(string $source): string
    {
        $start = strpos($source, 'const savedUILocale');
        $this->assertNotFalse($start, 'loadLocales() no longer has its uiLocale decision');
        $end = strpos($source, 'return data;', $start);
        $this->assertNotFalse($end);

        return substr($source, $start, $end - $start);
    }
}
