<?php

declare(strict_types=1);

namespace gestalt\tests\core\i18n;

use gestalt\Application;
use gestalt\Locale;
use PHPUnit\Framework\TestCase;

/**
 * The locale policy has one home — `Locale::available()` / `Locale::isAvailable()` —
 * and the path that validates a request locale never opens it.
 *
 * QUALITY-39, measured 2026-12-10. `Locale::init()` runs in exactly two places, both
 * frontend: `index.php:119` and `Application::initI18n()`. `api/bootstrap.php` imports
 * `Locale` and calls `Locale::set($locale)` (api/collections/index.php:49,
 * api/entries/index.php:80) but never initialises it, so on an API request
 * `Locale::$config` is null and the policy answers its own default:
 *
 *     config('locale.available_locales')  → ["en","de"]     (the site's configuration)
 *     Locale::available()                 → ["en"]          (measured, uninitialised)
 *     Locale::isAvailable('de')           → false           (measured, uninitialised)
 *
 * That is why the eleven endpoints that validate a request locale hand-read the
 * configuration instead (`api/entries/create.php:64`, `api/entries/update.php:56`,
 * `api/entries/index.php:43`, …): they are right, and they are right by accident. The
 * trap is the refactor that "uses the existing helper" — it would answer 400 to every
 * German request, and nothing in the suite would notice, because no test puts the
 * policy in the state an API request starts in.
 *
 * So both states are pinned here: setUp puts the application's configuration and the
 * policy into the state an API request starts in (a configured locale list, an
 * uninitialised policy) and tearDown restores them. The first test is the contract —
 * the policy answers the configuration it has never been told about. The second keeps
 * the other direction honest: an explicit `init()` still wins, so the frontend path
 * and the locales API (`api/locales/index.php:145`, `:166`) keep their behaviour. The
 * third pins the state the locales API actually reaches (`Locale::init([])`), where an
 * initialised-but-empty policy means "nothing configured", not "read the file".
 */
final class LocalePolicySourceTest extends TestCase
{
    private ?array $savedPolicy = null;

    private array $savedConfig = [];

    protected function setUp(): void
    {
        $policy = new \ReflectionProperty(Locale::class, 'config');
        $this->savedPolicy = $policy->getValue();
        $policy->setValue(null, null);

        $app = new \ReflectionProperty(Application::class, 'config');
        $holder = Application::instance();
        $this->savedConfig = (array) $app->getValue($holder);
        $app->setValue(
            $holder,
            [
                'locale' => [
                    'available_locales' => ['en', 'de'],
                    'default_locale' => 'en',
                ],
            ]
        );
    }

    protected function tearDown(): void
    {
        $policy = new \ReflectionProperty(Locale::class, 'config');
        $policy->setValue(null, $this->savedPolicy);

        $app = new \ReflectionProperty(Application::class, 'config');
        $app->setValue(Application::instance(), $this->savedConfig);
    }

    public function testThePolicyAnswersTheConfiguredLocalesWithoutBeingInitialised(): void
    {
        $configured = config('locale.available_locales', ['en']);
        $this->assertSame(['en', 'de'], $configured, 'the fixture above is what this test reasons about');

        foreach ($configured as $code) {
            $this->assertTrue(
                Locale::isAvailable((string) $code),
                sprintf(
                    'Locale::isAvailable(%s) is false on the API path, where Locale::init() never '
                        . 'runs — the policy answers %s while the configuration says %s. An endpoint '
                        . 'that used it would refuse a locale the site serves.',
                    $code,
                    json_encode(Locale::available()),
                    json_encode($configured)
                )
            );
        }
    }

    public function testThePolicyAnswersWhatTheHandWrittenCheckAnswered(): void
    {
        // The fifteen endpoints read the configuration and tested membership **loosely**
        // (`in_array($locale, $availableLocales)`); the policy tests **strictly** against
        // the same list. The migration therefore had to change no endpoint's answer, and
        // that is measured here rather than assumed: for every input a request can carry,
        // the two verdicts agree. (They can only diverge when a configured locale is a
        // numeric string — `LocaleConfig::LOCALE_CODE_PATTERN` is `/^[a-z]{2}(-[a-zA-Z]{2,4})?$/`,
        // so none can be.)
        $configured = config('locale.available_locales', ['en']);
        $inputs = ['en', 'de', 'fr', '', '0', '00', '0e0', '1', 'DE', 'de ', 'en-GB', 'e', 'en.', 'true', 'null', 'de.jpg'];

        foreach ($inputs as $input) {
            $this->assertSame(
                in_array($input, $configured),
                Locale::isAvailable($input),
                sprintf(
                    'the policy and the hand-written check disagree on %s (configured: %s)',
                    var_export($input, true),
                    json_encode($configured)
                )
            );
        }
    }

    public function testAnExplicitInitStillWins(): void
    {
        Locale::init(['available_locales' => ['fr'], 'default_locale' => 'fr']);

        $this->assertSame(['fr'], Locale::available());
        $this->assertTrue(Locale::isAvailable('fr'));
        $this->assertFalse(Locale::isAvailable('en'));
        $this->assertSame('fr', Locale::default());
    }

    public function testAnInitialisedButEmptyPolicyMeansNothingConfigured(): void
    {
        // api/locales/index.php:145 calls Locale::init($config['locale'] ?? []), so an
        // empty array is a state the code reaches. It means "initialised, nothing
        // configured" — the documented default, not the configuration file, which the
        // caller just decided is empty. Pinned so the fallback above cannot widen into
        // "read the configuration whenever the list looks short".
        Locale::init([]);

        $this->assertSame(['en'], Locale::available());
        $this->assertFalse(Locale::isAvailable('de'));
    }
}
