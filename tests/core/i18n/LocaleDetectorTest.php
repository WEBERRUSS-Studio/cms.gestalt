<?php

declare(strict_types=1);

namespace gestalt\tests\core\i18n;

use gestalt\Locale;
use PHPUnit\Framework\TestCase;

/**
 * Unified locale detection with a strategy chain (v1.3 TASK-08).
 *
 * The chain itself (URL prefix → session → browser → default) shipped and
 * was pinned — `Locale::detect()`, one call point (router), LocaleTest's
 * table. What the row asked for and the tree lacked (2026-09-10 note:
 * "keine Strategie-API"): registration with priority, so a package can
 * put its own detection step INTO the chain instead of forking the chain.
 *
 * The rules this file pins:
 *   - the built-in chain keeps its shipped order and results (the
 *     strategies are the mechanism, not a behavior change);
 *   - a custom strategy above the built-ins wins;
 *   - a strategy answering an unavailable locale is skipped, not obeyed —
 *     the availability gate is the chain's, no strategy bypasses it;
 *   - a throwing strategy is contained (Iron Loop — detection must never
 *     take the request down) and the chain continues;
 *   - registering under a built-in name REPLACES that step (a package
 *     refusing the URL prefix gets the chain it asked for);
 *   - detect() always lands on the default when every step abstains.
 */
final class LocaleDetectorTest extends TestCase
{
    /** @var array<string,mixed> */
    private array $savedServer = [];

    /** @var array<string,mixed> */
    private array $savedSession = [];

    protected function setUp(): void
    {
        Locale::init(['available_locales' => ['en', 'de'], 'default_locale' => 'en']);
        \gestalt\LocaleDetector::clearStrategies();

        $this->savedServer = $_SERVER;
        $this->savedSession = $_SESSION ?? [];
        unset($_SERVER['REQUEST_URI'], $_SERVER['HTTP_ACCEPT_LANGUAGE']);
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        $_SESSION = $this->savedSession;
        \gestalt\LocaleDetector::clearStrategies();
        Locale::init([]);
    }

    public function testTheBuiltInChainKeepsItsShippedOrderAndResults(): void
    {
        $_SERVER['REQUEST_URI'] = '/de/news';
        $_SESSION['locale'] = 'en';
        $this->assertSame('de', Locale::detect(), 'URL prefix beats session — as shipped');

        $_SERVER['REQUEST_URI'] = '/news';
        $_SESSION['locale'] = 'de';
        $this->assertSame('de', Locale::detect(), 'session wins when the URL prefix abstains');

        unset($_SESSION['locale']);
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'de-AT,de;q=0.9,en;q=0.5';
        $this->assertSame('de', Locale::detect(), 'browser matches the available prefix');

        unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
        $this->assertSame('en', Locale::detect(), 'the default answers last');
    }

    public function testACustomStrategyAboveTheBuiltInsWins(): void
    {
        $_SERVER['REQUEST_URI'] = '/de/news';
        \gestalt\LocaleDetector::registerStrategy('cookie', fn (array $available): string => 'en', 110);

        $this->assertSame('en', Locale::detect(), 'priority 110 runs before the URL step at 100');
    }

    public function testAStrategyAnsweringAnUnavailableLocaleIsSkipped(): void
    {
        \gestalt\LocaleDetector::registerStrategy(
            'wild',
            fn (array $available): string => 'xx',
            110,
        );

        $this->assertSame(
            'en',
            Locale::detect(),
            'the availability gate belongs to the chain — no strategy bypasses it'
        );
    }

    public function testAThrowingStrategyIsContainedAndTheChainContinues(): void
    {
        $_SERVER['REQUEST_URI'] = '/de/about';
        \gestalt\LocaleDetector::registerStrategy('broken', function (array $available): string {
            throw new \RuntimeException('strategy exploded');
        }, 110);

        $this->assertSame('de', Locale::detect(), 'a broken strategy logs and steps aside');
    }

    public function testRegisteringUnderABuiltInNameReplacesThatStep(): void
    {
        $_SERVER['REQUEST_URI'] = '/de/about';
        \gestalt\LocaleDetector::registerStrategy('url', fn (array $available) => null);

        $this->assertSame(
            'en',
            Locale::detect(),
            'a package replacing the URL step with a abstention gets exactly that'
        );
    }

    public function testTheChainSeesTheAvailableLocales(): void
    {
        $seen = null;
        \gestalt\LocaleDetector::registerStrategy(
            'observer',
            function (array $available) use (&$seen) {
                $seen = $available;
                return null;
            },
            110,
        );
        Locale::detect();

        $this->assertSame(['en', 'de'], $seen, 'strategies decide against the real policy');
    }

    public function testStrategyNamesIntrospectInExecutionOrder(): void
    {
        \gestalt\LocaleDetector::registerStrategy('low', fn () => null, 5);
        $names = \gestalt\LocaleDetector::strategyNames();

        $this->assertSame('url', $names[0], 'priority 100 leads');
        $this->assertSame('session', $names[1]);
        $this->assertSame('browser', $names[2]);
        $this->assertSame('low', $names[3], 'the custom step joins at its priority');
    }

    public function testLocaleDetectIsTheDetectorChainAndNotAParallelOne(): void
    {
        // The row's first problem was THREE detectors. detect() must BE the
        // chain — a second hardcoded order would re-open it.
        \gestalt\LocaleDetector::registerStrategy('only', fn (array $available): string => 'de', 110);
        $this->assertSame('de', Locale::detect());

        \gestalt\LocaleDetector::clearStrategies();
        \gestalt\LocaleDetector::registerStrategy('url', fn () => null);
        \gestalt\LocaleDetector::registerStrategy('session', fn () => null);
        \gestalt\LocaleDetector::registerStrategy('browser', fn () => null);
        $this->assertSame('en', Locale::detect(), 'with every step abstaining, the default answers');
    }
}
