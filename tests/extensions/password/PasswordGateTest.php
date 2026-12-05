<?php

declare(strict_types=1);

/**
 * Unit tests for the password gate engine.
 *
 * The engine is pure enough to test through its own seam: config goes in via
 * useConfigForTests(), the gate decision via evaluate() with an explicit
 * session bag, and persistence against a temp extension directory. No HTTP, no
 * site content, no router — the arming matrix, expiry, base-path
 * derivation and the settings sanitizer are all decided from these inputs.
 */

use PasswordGate\Gate;

require_once __DIR__ . '/../../../extensions/password/lib/bootstrap.php';

// One shared hash for the whole suite: Argon2id salts are random, so every
// call to Auth::hash() would produce a different hash and "same password"
// tests would compare different strings.
if (!defined('PG_TEST_HASH')) {
    define('PG_TEST_HASH', \gestalt\Auth::hash('gate-secret'));
}

/**
 * @return array<string, mixed>
 */
function pg_test_config(array $overrides = []): array
{
    return array_replace_recursive(
        password_gate_defaults(),
        [
            'password_hash' => \PG_TEST_HASH,
        ],
        $overrides
    );
}

class PasswordGateTest extends \PHPUnit\Framework\TestCase
{
    private ?string $tmpDir = null;

    protected function setUp(): void
    {
        Gate::reset();
    }

    protected function tearDown(): void
    {
        unset($_SERVER['PHP_SELF']);
        unset($_SERVER['REQUEST_URI']);
        unset($_SERVER['SCRIPT_FILENAME']);
        if ($this->tmpDir !== null && is_dir($this->tmpDir)) {
            foreach ((array) glob($this->tmpDir . '/{*,*/*}') as $file) {
                @unlink($file);
            }
            @rmdir($this->tmpDir . '/runtime');
            @rmdir($this->tmpDir);
        }
        Gate::reset();
    }

    // ── Config ─────────────────────────────────────────────────────────────

    public function testDefaults(): void
    {
        $defaults = password_gate_defaults();

        $this->assertTrue($defaults['enabled']);
        $this->assertSame('', $defaults['password_hash']);
        $this->assertSame(720, $defaults['session_minutes']);
    }

    public function testConfigOverrideIsReturnedVerbatim(): void
    {
        $config = pg_test_config(['enabled' => false]);
        Gate::useConfigForTests($config);

        $this->assertSame($config, Gate::config());
    }

    public function testRuntimeConfigPersistsAndReadsBack(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/pg-config-' . uniqid();
        mkdir($this->tmpDir);

        Gate::boot($this->tmpDir);
        Gate::useConfigForTests(null); // read through defaults + file + runtime + site config

        $this->assertSame([], Gate::runtimeConfig());

        $saved = Gate::saveConfig(['enabled' => false, 'password_hash' => 'x', 'session_minutes' => 60]);
        $this->assertTrue($saved['ok']);

        $runtime = Gate::runtimeConfig();
        $this->assertFalse($runtime['enabled']);
        $this->assertSame('x', $runtime['password_hash']);
        $this->assertSame(60, $runtime['session_minutes']);
        $this->assertFalse(
            is_file($this->tmpDir . '/config.json'),
            'a save must never write into the committed config.json'
        );
    }

    public function testRuntimeStateWinsOverTheCommittedFile(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/pg-runtime-' . uniqid();
        mkdir($this->tmpDir);
        mkdir($this->tmpDir . '/runtime');
        file_put_contents(
            $this->tmpDir . '/config.json',
            json_encode(pg_test_config(['session_minutes' => 60]))
        );
        file_put_contents(
            $this->tmpDir . '/runtime/config.json',
            json_encode(['session_minutes' => 90])
        );

        Gate::boot($this->tmpDir);
        Gate::useConfigForTests(null);

        $this->assertSame(60, Gate::fileConfig()['session_minutes']);
        $this->assertSame(90, Gate::runtimeConfig()['session_minutes']);
        $this->assertSame(
            90,
            Gate::config()['session_minutes'],
            'machine-local state wins over the committed file'
        );
    }

    // ── Endpoints outside the gate (public_paths) ──────────────────────

    public function testPublicEndpointsAreReadFromTheConfigList(): void
    {
        $config = pg_test_config(['public_paths' => [
            'server-stats/api.php',
            'live-stream/api.php',
            'rss/sub/feed.php',
            ' server-stats/api.php ', // duplicate after trim
        ]]);

        $this->assertSame(
            ['server-stats/api.php', 'live-stream/api.php', 'rss/sub/feed.php'],
            Gate::publicPaths($config)
        );
        $this->assertSame([], Gate::refusedPaths($config));
        $this->assertTrue(Gate::isPublicPath($config, 'server-stats/api.php'));
        $this->assertFalse(Gate::isPublicPath($config, 'server-stats/lib.php'), 'a named path exempts that path only');
        $this->assertFalse(Gate::isPublicPath($config, ''), 'a page request has no endpoint and is never exempt');
    }

    public function testMalformedListEntriesAreRefusedAndNamed(): void
    {
        $config = pg_test_config(['public_paths' => [
            '../index.php',       // out of the extensions tree
            '/index.php',         // absolute
            'index.php',          // the site entry point, not an endpoint
            'probe/api.php.txt',  // not a .php endpoint
            '',                   // empty
            '*',                  // no wildcards
            42,                   // not a string
        ]]);

        $this->assertSame([], Gate::publicPaths($config), 'nothing in this list may be honoured');
        $this->assertSame(['../index.php', '/index.php', 'index.php', 'probe/api.php.txt', '', '*', 'int'], Gate::refusedPaths($config));
    }

    public function testAListThatIsNotAListIsRefused(): void
    {
        $this->assertSame([], Gate::publicPaths(pg_test_config(['public_paths' => 'probe/api.php'])));
        $this->assertSame(['the value is not a list'], Gate::refusedPaths(pg_test_config(['public_paths' => 'probe/api.php'])));
        $this->assertSame([], Gate::publicPaths(pg_test_config()));
    }

    public function testEntryEndpointIsTheExecutedFileRelativeToExtensions(): void
    {
        $extensions = realpath(dirname(__DIR__, 3) . '/extensions');
        $this->assertNotFalse($extensions, 'the repository must have a extensions/ directory');

        $_SERVER['SCRIPT_FILENAME'] = $extensions . '/password/login.php';
        $this->assertSame('password/login.php', Gate::entryPath());

        // A page entry point is not an endpoint: the list can never open it.
        $_SERVER['SCRIPT_FILENAME'] = dirname($extensions) . '/index.php';
        $this->assertSame('', Gate::entryPath());

        // The dot-dot trick is resolved before the prefix test, so it cannot
        // name its way in or out of the extensions tree.
        $_SERVER['SCRIPT_FILENAME'] = $extensions . '/password/../../index.php';
        $this->assertSame('', Gate::entryPath());
        $_SERVER['SCRIPT_FILENAME'] = $extensions . '/password/../../../etc/passwd';
        $this->assertSame('', Gate::entryPath());

        $_SERVER['SCRIPT_FILENAME'] = $extensions . '/gone/never-written.php';
        $this->assertSame('', Gate::entryPath(), 'a file that is not there answers no exemption');
        unset($_SERVER['SCRIPT_FILENAME']);
        $this->assertSame('', Gate::entryPath(), 'no server fact, no endpoint');
    }

    // ── Arming ─────────────────────────────────────────────────────────────

    public function testArmedOnlyWhenEnabledAndPasswordSet(): void
    {
        $hash = pg_test_config()['password_hash'];

        $this->assertTrue(Gate::isArmed(pg_test_config()));
        $this->assertFalse(Gate::isArmed(pg_test_config(['enabled' => false])), 'disabled gate is not armed');
        $this->assertFalse(Gate::isArmed(pg_test_config(['password_hash' => ''])), 'no hash is not armed');
        $this->assertFalse(Gate::isArmed(pg_test_config(['enabled' => false, 'password_hash' => ''])));
    }

    // ── Gate decision ──────────────────────────────────────────────────────

    public function testGateOffWinsOverAnySession(): void
    {
        $hash = pg_test_config()['password_hash'];
        $session = [Gate::SESSION_KEY => ['hash' => $hash, 'exp' => time() + 3600]];

        $this->assertSame('open', Gate::evaluate(pg_test_config(['enabled' => false]), $session));
        $this->assertSame('open', Gate::evaluate(pg_test_config(['password_hash' => '']), $session));
    }

    public function testAuthedWhenHashAndExpiryMatch(): void
    {
        $hash = pg_test_config()['password_hash'];
        $session = [Gate::SESSION_KEY => ['hash' => $hash, 'exp' => time() + 3600]];

        $this->assertSame('authed', Gate::evaluate(pg_test_config(), $session));
    }

    public function testChallengeVariants(): void
    {
        $config = pg_test_config();
        $hash = $config['password_hash'];

        $this->assertSame('challenge', Gate::evaluate($config, []), 'no session at all');
        $this->assertSame('challenge', Gate::evaluate($config, [Gate::SESSION_KEY => 'bogus']), 'bag is not an array');

        $this->assertSame(
            'challenge',
            Gate::evaluate($config, [Gate::SESSION_KEY => ['hash' => $hash, 'exp' => time() - 1]]),
            'expired is a challenge'
        );
        $this->assertSame(
            'challenge',
            Gate::evaluate($config, [Gate::SESSION_KEY => ['hash' => $hash . '-other', 'exp' => time() + 3600]]),
            'a changed password logs every visitor out'
        );
        $this->assertSame(
            'challenge',
            Gate::evaluate($config, [Gate::SESSION_KEY => ['hash' => $hash, 'exp' => 'soon']]),
            'non-integer expiry is a challenge'
        );
    }

    // ── Base path ──────────────────────────────────────────────────────────

    #[\PHPUnit\Framework\Attributes\DataProvider('basePathProvider')]
    public function testBasePathFromExtensionScriptPath(string $phpSelf, string $expected): void
    {
        $_SERVER['PHP_SELF'] = $phpSelf;

        $this->assertSame($expected, Gate::basePath());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function basePathProvider(): array
    {
        return [
            'subpath login' => ['/weberruss.studio/www/extensions/password/login.php', '/weberruss.studio/www'],
            'subpath api' => ['/weberruss.studio/www/extensions/password/api.php', '/weberruss.studio/www'],
            'deep subpath' => ['/mysite/extensions/password/api.php', '/mysite'],
            'root deployment' => ['/extensions/password/login.php', ''],
        ];
    }

    public function testBasePathFallsBackToConstantWithoutMarker(): void
    {
        // BASE_URL may be defined by other tests in the same process
        // (constants persist) — assert the contract, not a fixed value.
        $expected = defined('BASE_URL') ? (string) BASE_URL : '';

        $_SERVER['PHP_SELF'] = '/index.php/about';
        $this->assertSame($expected, Gate::basePath());

        unset($_SERVER['PHP_SELF']);
        $this->assertSame($expected, Gate::basePath());
    }

    // ── Login action (client-relative, proxy-proof) ──────────────────────

    #[\PHPUnit\Framework\Attributes\DataProvider('loginActionProvider')]
    public function testLoginActionIsClientRelative(string $phpSelf, string $requestUri, string $expected): void
    {
        $_SERVER['PHP_SELF'] = $phpSelf;
        $_SERVER['REQUEST_URI'] = $requestUri;

        $this->assertSame($expected, Gate::loginAction());
    }

    /**
     * The same relative result must hold for the client no matter how long
     * the backend subpath is — a common prefix never changes the relative
     * path between two URLs.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function loginActionProvider(): array
    {
        return [
            'subpath, root document' =>
                ['/weberruss.studio/www/index.php', '/weberruss.studio/www/', 'extensions/password/login.php'],
            'subpath, root file document' =>
                ['/weberruss.studio/www/about.php', '/weberruss.studio/www/about', 'extensions/password/login.php'],
            'subpath, root file with query + fragment' =>
                ['/weberruss.studio/www/index.php', '/weberruss.studio/www/about?x=1#top', 'extensions/password/login.php'],
            'subpath, deep file document (front controller)' =>
                ['/weberruss.studio/www/index.php', '/weberruss.studio/www/foo/bar', '../extensions/password/login.php'],
            'subpath, deep dir document' =>
                ['/weberruss.studio/www/index.php', '/weberruss.studio/www/foo/', '../extensions/password/login.php'],
            'subpath, three-level document' =>
                ['/weberruss.studio/www/index.php', '/weberruss.studio/www/a/b/c', '../../extensions/password/login.php'],
            'shorter subpath, same document' =>
                ['/site/index.php', '/site/foo/bar', '../extensions/password/login.php'],
            'domain root, root document' =>
                ['/index.php', '/', 'extensions/password/login.php'],
            'domain root, file document' =>
                ['/about.php', '/about', 'extensions/password/login.php'],
            'missing server vars fall back to flat action' =>
                ['', '', 'extensions/password/login.php'],
        ];
    }

    public function testChallengeFormUsesClientRelativeAction(): void
    {
        $_SERVER['PHP_SELF'] = '/weberruss.studio/www/index.php';
        $_SERVER['REQUEST_URI'] = '/weberruss.studio/www/about';

        $html = Gate::challengeHtml(pg_test_config(), false);

        $this->assertStringContainsString('action="extensions/password/login.php"', $html);
        $this->assertStringNotContainsString('/weberruss.studio/www/extensions', $html);
    }

    // ── Settings sanitizer ─────────────────────────────────────────────────

    public function testApplyFormStoresFreshHashAndKeepsOthers(): void
    {
        $current = pg_test_config();
        [$clean, $errors] = password_gate_apply_form(['password' => 'brand-new-secret'], $current);

        $this->assertSame([], $errors);
        $this->assertNotSame($current['password_hash'], $clean['password_hash']);
        $this->assertStringStartsWith('$argon2id$', $clean['password_hash']);
        $this->assertTrue(password_verify('brand-new-secret', $clean['password_hash']));
        $this->assertFalse(password_verify('gate-secret', $clean['password_hash']));
        // untouched keys survive
        $this->assertSame($current['enabled'], $clean['enabled']);
        $this->assertSame($current['session_minutes'], $clean['session_minutes']);
    }

    public function testApplyFormKeepsCurrentPasswordWhenEmpty(): void
    {
        $current = pg_test_config();
        [$clean, $errors] = password_gate_apply_form(['password' => ''], $current);

        $this->assertSame([], $errors);
        $this->assertSame($current['password_hash'], $clean['password_hash']);
    }

    public function testApplyFormRejectsOversizedPassword(): void
    {
        [, $errors] = password_gate_apply_form(['password' => str_repeat('a', Gate::MAX_PASSWORD_LENGTH + 1)], pg_test_config());

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('too long', $errors[0]);
    }

    public function testApplyFormAcceptsMaxLengthPassword(): void
    {
        [$clean, $errors] = password_gate_apply_form(['password' => str_repeat('a', Gate::MAX_PASSWORD_LENGTH)], pg_test_config());

        $this->assertSame([], $errors);
        $this->assertTrue(password_verify(str_repeat('a', Gate::MAX_PASSWORD_LENGTH), $clean['password_hash']));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('sessionMinutesProvider')]
    public function testApplyFormSessionMinutesBoundaries($raw, bool $expectedOk): void
    {
        [, $errors] = password_gate_apply_form(['session_minutes' => $raw], pg_test_config());

        $this->assertSame(!$expectedOk, $errors !== [], "minutes=" . var_export($raw, true));
    }

    /**
     * @return array<string, array{0: mixed, 1: bool}>
     */
    public static function sessionMinutesProvider(): array
    {
        return [
            'below minimum' => [14, false],
            'at minimum' => [15, true],
            'middle' => [720, true],
            'at maximum' => [Gate::MAX_SESSION_MINUTES, true],
            'above maximum' => [Gate::MAX_SESSION_MINUTES + 1, false],
            'garbage becomes zero' => ['abc', false],
        ];
    }

    public function testApplyFormEnabledCoercion(): void
    {
        foreach ([['1', true], [1, true], [true, true]] as [$raw, $expected]) {
            [$clean] = password_gate_apply_form(['enabled' => $raw], pg_test_config());
            $this->assertTrue($clean['enabled'], "raw=" . var_export($raw, true));
        }
        foreach ([['0', false], [0, false], [false, false], ['off', true]] as [$raw, $expected]) {
            [$clean] = password_gate_apply_form(['enabled' => $raw], pg_test_config());
            $this->assertSame($expected, $clean['enabled'], "raw=" . var_export($raw, true));
        }
    }

    public function testUpdateConfigPersistsAndReportsChanged(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/pg-update-' . uniqid();
        mkdir($this->tmpDir);
        file_put_contents(
            $this->tmpDir . '/config.json',
            json_encode(pg_test_config())
        );

        Gate::boot($this->tmpDir);
        Gate::useConfigForTests(null);
        $before = Gate::config();

        $result = Gate::updateConfig(['session_minutes' => '45', 'enabled' => '1']);

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['config']['enabled']);
        $this->assertSame(45, $result['config']['session_minutes']);
        $this->assertContains('session_minutes', $result['changed']);
        $this->assertNotContains('password_hash', $result['changed']);
        $this->assertSame(45, (int) Gate::runtimeConfig()['session_minutes']);

        // the committed file keeps its committed content: persisted state is
        // machine-local, so a save must not touch the tracked file
        $this->assertSame(
            json_encode(pg_test_config()),
            file_get_contents($this->tmpDir . '/config.json'),
            'a save must not rewrite the committed config.json'
        );

        // the hash round-tripped untouched through the persist
        $this->assertSame($before['password_hash'], Gate::runtimeConfig()['password_hash']);
    }

    public function testUpdateConfigRejectsBadInputWithoutWriting(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/pg-reject-' . uniqid();
        mkdir($this->tmpDir);
        $original = json_encode(pg_test_config());
        file_put_contents($this->tmpDir . '/config.json', $original);

        Gate::boot($this->tmpDir);
        Gate::useConfigForTests(null);

        $result = Gate::updateConfig(['session_minutes' => '3']);

        $this->assertFalse($result['ok']);
        $this->assertCount(1, $result['errors']);
        $this->assertSame([], $result['changed']);
        $this->assertSame($original, file_get_contents($this->tmpDir . '/config.json'), 'rejected input must not touch the file');
        $this->assertFalse(
            is_file($this->tmpDir . '/runtime/config.json'),
            'rejected input must not write runtime state either'
        );
    }

    public function testASaveNeverPersistsTheDeployTimeEndpointList(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/pg-public-save-' . uniqid();
        mkdir($this->tmpDir);
        file_put_contents(
            $this->tmpDir . '/config.json',
            json_encode(pg_test_config(['public_paths' => ['server-stats/api.php']]))
        );

        Gate::boot($this->tmpDir);
        Gate::useConfigForTests(null);

        $result = Gate::updateConfig(['session_minutes' => '45']);
        $this->assertTrue($result['ok']);

        /*
         * The list is deploy-time state: runtime/config.json merges AFTER the
         * tracked config.json, so a save that carried it would freeze it, and a
         * later change to the tracked list would have no effect on this install.
         */
        $this->assertArrayNotHasKey(
            Gate::PUBLIC_PATHS_KEY,
            Gate::runtimeConfig(),
            'a settings save must not copy the exemption list into machine-local state'
        );
        $this->assertSame(
            ['server-stats/api.php'],
            Gate::publicPaths(Gate::config()),
            'the tracked list keeps deciding after a save'
        );
    }

    // ── Challenge page ─────────────────────────────────────────────────────

    public function testChallengePageRendersFormAndEscapes(): void
    {
        $config = pg_test_config(['session_minutes' => 720]);
        $html = Gate::challengeHtml($config, false, 'csrf-token-123');

        $this->assertStringContainsString('extensions/password/login.php', $html);
        $this->assertStringContainsString('value="csrf-token-123"', $html);
        $this->assertStringNotContainsString('name="next"', $html);
        $this->assertStringNotContainsString('Wrong password', $html);
        $this->assertStringContainsString('12 hours', $html);
    }

    public function testChallengePageShowsErrorOnlyOnFlag(): void
    {
        $config = pg_test_config();

        $this->assertStringContainsString('Wrong password — try again.', Gate::challengeHtml($config, true));
        $this->assertStringNotContainsString('Wrong password', Gate::challengeHtml($config, false));
    }

    public function testChallengePageUnlockTimeFormatting(): void
    {
        $this->assertStringContainsString('45 minutes', Gate::challengeHtml(pg_test_config(['session_minutes' => 45]), false));
        $this->assertStringContainsString('1 hour', Gate::challengeHtml(pg_test_config(['session_minutes' => 60]), false));
        $this->assertStringContainsString('30 days', Gate::challengeHtml(pg_test_config(['session_minutes' => 43200]), false));
    }

    /**
     * The challenge page speaks the panel's design language — these values
     * are the panel's own tokens from panel/css/admin.css, not a private
     * style sheet. If the panel changes its language, this page must follow.
     */
    public function testChallengePageUsesPanelDesignLanguage(): void
    {
        $config = pg_test_config();
        $html = Gate::challengeHtml($config, false);

        // E1 type ladder (base 13px, floor 11px) + panel weights/families
        $this->assertStringContainsString('--font-size-base: 13px', $html);
        $this->assertStringContainsString('--font-size-xs: 11px', $html);
        $this->assertStringContainsString('--font-size-heading-m: 22px', $html);
        $this->assertStringContainsString('--font-weight: 300', $html);
        $this->assertStringContainsString('font-weight: 500; letter-spacing: -0.01em', $html);

        // The panel's strict B&W light palette + dark grays
        $this->assertStringContainsString('--color-bg: #ffffff', $html);
        $this->assertStringContainsString('--color-error: #c0392b', $html);
        $this->assertStringContainsString('--color-bg: #1a1a1a', $html);
        $this->assertStringContainsString('--color-error: #f87171', $html);

        // The panel's login-box recipe: 1px border-dark, 8px radius, 400px
        $this->assertStringContainsString('max-width: 400px', $html);
        $this->assertStringContainsString('border-radius: var(--space-8px)', $html);

        // Same-origin panel typefaces — no external requests, ever
        $this->assertStringContainsString('panel/fonts/MartianMono-Light-latin.woff2', $html);
        $this->assertStringContainsString('panel/fonts/Geist-Medium.woff2', $html);
        $this->assertStringContainsString('font-display: swap', $html);
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
        $this->assertStringNotContainsString('unpkg.com', $html);

        // The panel's touch + motion guards
        $this->assertStringContainsString('min-height: 44px', $html);
        $this->assertStringContainsString('prefers-reduced-motion', $html);

        // The old private style is gone: no 2px borders, no uppercase labels
        $this->assertStringNotContainsString('border: 2px', $html);
        $this->assertStringNotContainsString('text-transform: uppercase', $html);
    }

    // ── Session mechanics (real session, CLI-safe) ─────────────────────────

    public function testSessionRoundTripAndInvalidation(): void
    {
        if (session_status() !== \PHP_SESSION_NONE) {
            session_abort();
        }
        session_name('pg_test_session');
        session_id('pg' . bin2hex(random_bytes(8)));
        session_start();

        $config = pg_test_config();
        $this->assertSame('challenge', Gate::evaluate($config, $_SESSION));

        Gate::markAuthenticated($config);
        $this->assertSame('authed', Gate::evaluate($config, $_SESSION));
        $this->assertTrue(Gate::sessionAuthed($config));

        Gate::invalidate();
        $this->assertSame('challenge', Gate::evaluate($config, $_SESSION));
        $this->assertFalse(Gate::sessionAuthed($config));

        session_write_close();
    }
}
