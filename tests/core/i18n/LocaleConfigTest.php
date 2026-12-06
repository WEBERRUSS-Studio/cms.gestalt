<?php

declare(strict_types=1);

namespace gestalt\tests\core\i18n;

use gestalt\LocaleConfig;
use PHPUnit\Framework\TestCase;

/**
 * LocaleConfig — the locale domain behind api/locales/* (PILLAR-07 wave 2).
 *
 * The rules these tests pin lived in the endpoint files before the move; every
 * message, status and result key is the endpoint's wire shape, asserted here so
 * a rewrite cannot quietly change it. The diff fixtures live under tests/tmp
 * (decisions 0014/0016: nothing versioned is ever written).
 */
final class LocaleConfigTest extends TestCase
{
    /** @var list<string> */
    private array $tmpDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tmpDirs as $dir) {
            $this->removeTree($dir);
        }
        $this->tmpDirs = [];
        parent::tearDown();
    }

    // ── add ─────────────────────────────────────────────────

    public function testAddLocaleAppendsTheCodeAndTheOptionalName(): void
    {
        $config = self::config(['en']);

        $result = LocaleConfig::addLocale($config, 'de', 'German', false);

        $this->assertTrue($result['success']);
        $this->assertSame(['en', 'de'], $config['locale']['available_locales']);
        $this->assertSame('German', $config['locale']['display_names']['de']);
        $this->assertSame('en', $config['locale']['default_locale'], 'a plain add does not touch the default');
    }

    public function testAddLocaleSetDefaultWritesDefaultAndFallback(): void
    {
        $config = self::config(['en']);

        $result = LocaleConfig::addLocale($config, 'de', 'German', true);

        $this->assertTrue($result['success']);
        $this->assertSame('de', $config['locale']['default_locale']);
        $this->assertSame('de', $config['locale']['fallback_locale']);
    }

    public function testAddLocaleRejectsAnInvalidCode(): void
    {
        $config = self::config(['en']);

        $result = LocaleConfig::addLocale($config, 'Dutch', '', false);

        $this->assertFalse($result['success']);
        $this->assertSame(400, $result['status']);
        $this->assertSame('Invalid locale code. Must be a valid language code (e.g., en, de, fr-CA).', $result['message']);
        $this->assertSame(['en'], $config['locale']['available_locales'], 'a refused add writes nothing');
    }

    public function testAddLocaleAcceptsARegionCode(): void
    {
        $config = self::config(['en']);

        $result = LocaleConfig::addLocale($config, 'fr-CA', 'French (Canada)', false);

        $this->assertTrue($result['success']);
        $this->assertSame(['en', 'fr-CA'], $config['locale']['available_locales']);
    }

    public function testAddLocaleRejectsADuplicate(): void
    {
        $config = self::config(['en', 'de']);

        $result = LocaleConfig::addLocale($config, 'de', 'German', false);

        $this->assertFalse($result['success']);
        $this->assertSame(400, $result['status']);
        $this->assertSame('Locale already exists.', $result['message']);
    }

    // ── remove ──────────────────────────────────────────────

    public function testRemoveLocaleRefusesTheDefault(): void
    {
        $config = self::config(['en', 'de']);

        $result = LocaleConfig::removeLocale($config, 'en');

        $this->assertFalse($result['success']);
        $this->assertSame(400, $result['status']);
        $this->assertSame('Cannot remove the default locale (first in list).', $result['message']);
    }

    public function testRemoveLocaleRefusesTheLast(): void
    {
        // The order of the refusals is the endpoint's: the default check runs
        // first, so the last-locale refusal answers when the requested code is
        // not the default one and the list has a single entry.
        $config = self::config(['de']);

        $result = LocaleConfig::removeLocale($config, 'en');

        $this->assertFalse($result['success']);
        $this->assertSame(400, $result['status']);
        $this->assertSame('Cannot remove the last locale.', $result['message']);
    }

    public function testRemoveLocaleUnknownIsNotFound(): void
    {
        $config = self::config(['en', 'de']);

        $result = LocaleConfig::removeLocale($config, 'fr');

        $this->assertFalse($result['success']);
        $this->assertSame(404, $result['status']);
        $this->assertSame('Locale not found.', $result['message']);
    }

    public function testRemoveLocaleReindexesAndDropsTheDisplayName(): void
    {
        $config = self::config(['en', 'de', 'fr']);
        $config['locale']['display_names'] = ['de' => 'German', 'fr' => 'French'];

        $result = LocaleConfig::removeLocale($config, 'de');

        $this->assertTrue($result['success']);
        $this->assertSame(['en', 'fr'], $config['locale']['available_locales']);
        $this->assertArrayNotHasKey('de', $config['locale']['display_names']);
        $this->assertSame('French', $config['locale']['display_names']['fr']);
    }

    // ── reorder ─────────────────────────────────────────────

    public function testReorderRejectsAPayloadThatIsNotAFilledArray(): void
    {
        $config = self::config(['en', 'de']);

        foreach (['not-json', '[]', 'null'] as $raw) {
            $result = LocaleConfig::reorderLocales($config, $raw);
            $this->assertFalse($result['success'], "payload '{$raw}' must be refused");
            $this->assertSame(400, $result['status']);
            $this->assertSame('Invalid order array.', $result['message']);
        }
    }

    public function testReorderRequiresEveryLocale(): void
    {
        $config = self::config(['en', 'de']);

        $result = LocaleConfig::reorderLocales($config, '["en"]');

        $this->assertFalse($result['success']);
        $this->assertSame(400, $result['status']);
        $this->assertSame('Order array must contain all locales.', $result['message']);
    }

    public function testReorderRejectsAnUnknownCode(): void
    {
        $config = self::config(['en', 'de']);

        $result = LocaleConfig::reorderLocales($config, '["en","xx"]');

        $this->assertFalse($result['success']);
        $this->assertSame(400, $result['status']);
        $this->assertSame('Unknown locale: xx', $result['message']);
    }

    public function testReorderAppliesTheOrderAndSyncsDefaultAndFallback(): void
    {
        $config = self::config(['en', 'de']);

        $result = LocaleConfig::reorderLocales($config, '["de","en"]');

        $this->assertTrue($result['success']);
        $this->assertSame(['de', 'en'], $config['locale']['available_locales']);
        $this->assertSame('de', $config['locale']['default_locale'], 'first in list becomes the default');
        $this->assertSame('de', $config['locale']['fallback_locale']);
        $this->assertSame(['de', 'en'], $result['data']['order']);
    }

    // ── set-default / set-fallback ──────────────────────────

    public function testSetDefaultLocaleWritesTheKeyOnlyForAKnownLocale(): void
    {
        $config = self::config(['en', 'de']);

        $unknown = LocaleConfig::setDefaultLocale($config, 'fr');
        $this->assertFalse($unknown['success']);
        $this->assertSame(400, $unknown['status']);
        $this->assertSame('Locale not found. Add it first.', $unknown['message']);

        $known = LocaleConfig::setDefaultLocale($config, 'de');
        $this->assertTrue($known['success']);
        $this->assertSame('de', $config['locale']['default_locale']);
    }

    public function testSetFallbackLocaleWritesTheKeyOnlyForAKnownLocale(): void
    {
        $config = self::config(['en', 'de']);

        $unknown = LocaleConfig::setFallbackLocale($config, 'fr');
        $this->assertFalse($unknown['success']);
        $this->assertSame('Locale not found. Add it first.', $unknown['message']);

        $known = LocaleConfig::setFallbackLocale($config, 'de');
        $this->assertTrue($known['success']);
        $this->assertSame('de', $config['locale']['fallback_locale']);
    }

    // ── update-all ──────────────────────────────────────────

    public function testUpdateAllRejectsAnEmptyList(): void
    {
        $config = self::config(['en']);

        $result = LocaleConfig::updateAllLocales($config, '[]', 'en', 'en');

        $this->assertFalse($result['success']);
        $this->assertSame(400, $result['status']);
        $this->assertSame('At least one locale is required.', $result['message']);
    }

    public function testUpdateAllRequiresCodeAndNamePerEntry(): void
    {
        $config = self::config(['en']);

        $result = LocaleConfig::updateAllLocales($config, '[{"code":"de"}]', 'en', 'en');

        $this->assertFalse($result['success']);
        $this->assertSame(400, $result['status']);
        $this->assertSame('Each locale must have a code and name.', $result['message']);
    }

    public function testUpdateAllRejectsAnInvalidCode(): void
    {
        $config = self::config(['en']);

        $result = LocaleConfig::updateAllLocales($config, '[{"code":"XX","name":"x"}]', 'en', 'en');

        $this->assertFalse($result['success']);
        $this->assertSame(400, $result['status']);
        $this->assertSame('Invalid locale code: XX. Must be a valid language code (e.g., en, de, fr-CA).', $result['message']);
    }

    public function testUpdateAllRequiresDefaultAndFallbackFromTheList(): void
    {
        $config = self::config(['en']);
        $payload = '[{"code":"en","name":"English"},{"code":"de","name":"German"}]';

        $badDefault = LocaleConfig::updateAllLocales($config, $payload, 'fr', 'en');
        $this->assertFalse($badDefault['success']);
        $this->assertSame('Default locale must be one of the configured locales.', $badDefault['message']);

        $badFallback = LocaleConfig::updateAllLocales($config, $payload, 'en', 'fr');
        $this->assertFalse($badFallback['success']);
        $this->assertSame('Fallback locale must be one of the configured locales.', $badFallback['message']);
    }

    public function testUpdateAllWritesAllFourKeys(): void
    {
        $config = self::config(['en']);
        $payload = '[{"code":"en","name":"English"},{"code":"de","name":"German"}]';

        $result = LocaleConfig::updateAllLocales($config, $payload, 'en', 'de');

        $this->assertTrue($result['success']);
        $this->assertSame(['en', 'de'], $config['locale']['available_locales']);
        $this->assertSame(['en' => 'English', 'de' => 'German'], $config['locale']['display_names']);
        $this->assertSame('en', $config['locale']['default_locale']);
        $this->assertSame('de', $config['locale']['fallback_locale']);
    }

    // ── set (user preference) ───────────────────────────────

    public function testSetUserLocaleRejectsAnInvalidFormat(): void
    {
        $config = self::config(['en', 'de']);

        $result = LocaleConfig::setUserLocale($config, 'Dutch');

        $this->assertFalse($result['success']);
        $this->assertSame(400, $result['status']);
        $this->assertSame('Invalid locale code.', $result['message']);
    }

    public function testSetUserLocaleRejectsALocaleOutsideTheConfiguration(): void
    {
        $config = self::config(['en', 'de']);

        $result = LocaleConfig::setUserLocale($config, 'fr');

        $this->assertFalse($result['success']);
        $this->assertSame(404, $result['status']);
        $this->assertSame('Locale not found in configuration.', $result['message']);
    }

    public function testSetUserLocaleReturnsTheValidatedLocaleAndTouchesNoSession(): void
    {
        $config = self::config(['en', 'de']);
        $saved = $_SESSION ?? null;
        $_SESSION = [];

        try {
            $result = LocaleConfig::setUserLocale($config, 'de');

            $this->assertTrue($result['success']);
            $this->assertSame('de', $result['data']['locale']);
            $this->assertArrayNotHasKey(
                'locale',
                $_SESSION,
                'the session write belongs to the endpoint — the service validates and answers'
            );
        } finally {
            $_SESSION = $saved ?? [];
        }
    }

    // ── diff ────────────────────────────────────────────────

    public function testDiffFallsBackToTheDefaultSourceWhenTheSourceIsUnknown(): void
    {
        $dirs = $this->fixture([
            'site' => ['en' => ['a' => 'A', 'b' => 'B'], 'de' => ['a' => 'A']],
            'panel' => [],
        ]);

        $body = LocaleConfig::diff(self::config(['en', 'de']), 'xx', null, $dirs['site'], $dirs['panel']);

        $this->assertSame('en', $body['data']['source_locale']);
        $this->assertCount(1, $body['data']['locales'], 'the source locale is not listed against itself');
        $de = $body['data']['locales'][0];
        $this->assertSame('de', $de['locale']);
        $this->assertSame(2, $de['total_keys']);
        $this->assertSame(1, $de['translated_keys']);
        $this->assertSame(1, $de['missing_count']);
        $this->assertSame(50.0, $de['coverage_percent']);
    }

    public function testDiffAgainstATargetReportsMissingExtraAndCoverage(): void
    {
        $dirs = $this->fixture([
            'site' => ['en' => ['a' => 'A', 'b' => 'B'], 'de' => ['a' => 'A']],
            'panel' => [],
        ]);

        $body = LocaleConfig::diff(self::config(['en', 'de']), 'en', 'de', $dirs['site'], $dirs['panel']);

        $this->assertSame('en', $body['data']['source_locale']);
        $this->assertSame('de', $body['data']['target_locale']);
        $this->assertSame(2, $body['data']['total_keys']);
        $this->assertSame(1, $body['data']['translated_keys']);
        $this->assertSame([['key' => 'b', 'source_value' => 'B']], $body['data']['missing']);
        $this->assertSame([], $body['data']['extra']);
        $this->assertSame(50.0, $body['data']['coverage_percent']);
    }

    public function testDiffAllLocalesBranchReadsTheSiteCatalogOnly(): void
    {
        // The asymmetry the endpoint carried before the move, pinned on purpose:
        // the target branch reports coverage over BOTH catalogs, the all-locales
        // branch over the site catalog only. Fixing it is a behaviour change and
        // a separate decision — recorded as a follow-up in the PILLAR-07 task file.
        $dirs = $this->fixture([
            'site' => ['en' => ['a' => 'A', 'b' => 'B'], 'de' => ['a' => 'A']],
            'panel' => ['de' => ['b' => 'B']],
        ]);

        $withTarget = LocaleConfig::diff(self::config(['en', 'de']), 'en', 'de', $dirs['site'], $dirs['panel']);
        $this->assertSame(0, $withTarget['data']['missing_count'], 'the panel catalog completes de in the target branch');
        $this->assertSame(100.0, $withTarget['data']['coverage_percent']);

        $allLocales = LocaleConfig::diff(self::config(['en', 'de']), 'en', null, $dirs['site'], $dirs['panel']);
        $this->assertSame(1, $allLocales['data']['locales'][0]['missing_count'], 'the all-locales branch sees the site catalog only');
        $this->assertSame(50.0, $allLocales['data']['locales'][0]['coverage_percent']);
    }

    public function testDiffUsesTheConfiguredDefaultLocaleAsSource(): void
    {
        $dirs = $this->fixture([
            'site' => ['en' => ['a' => 'A'], 'de' => ['a' => 'A', 'b' => 'B']],
            'panel' => [],
        ]);
        $config = self::config(['en', 'de']);
        $config['locale']['default_locale'] = 'de';

        $body = LocaleConfig::diff($config, null, null, $dirs['site'], $dirs['panel']);

        $this->assertSame('de', $body['data']['source_locale']);
    }

    // ── helpers ─────────────────────────────────────────────

    /**
     * @param list<string> $locales
     * @return array<string, mixed>
     */
    private static function config(array $locales): array
    {
        return ['locale' => ['available_locales' => $locales, 'default_locale' => $locales[0]]];
    }

    /**
     * Write catalog fixtures under tests/tmp and answer their side directories.
     *
     * @param array{site?: array<string, array<string, string>>, panel?: array<string, array<string, string>>} $catalogs
     * @return array{site: string, panel: string}
     */
    private function fixture(array $catalogs): array
    {
        $root = TESTS_DIR . '/tmp/i18n-diff-' . uniqid('', true);
        $this->tmpDirs[] = $root;

        $dirs = [];
        foreach (['site', 'panel'] as $side) {
            $dir = $root . '/' . $side . '/translations';
            mkdir($dir, 0755, true);
            foreach ($catalogs[$side] ?? [] as $locale => $strings) {
                file_put_contents($dir . '/' . $locale . '.json', json_encode($strings));
            }
            $dirs[$side] = $root . '/' . $side;
        }

        return $dirs;
    }

    private function removeTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeTree($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
