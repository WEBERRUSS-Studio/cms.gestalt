<?php

declare(strict_types=1);

/**
 * The privilege contract of the password gate — four properties, one file
 * (ARCH-04).
 *
 * `extensions/password` is the best proof the extension layer works (a whole-site
 * gate before routing, zero Core change) and the only extension whose failure
 * mode is "the site is open" or "the owner is locked out". Until now the four
 * properties below were each commented near their code — comments describe,
 * they do not fail. This file states them as one regression set: a change to
 * ANY one of them breaks THIS file, naming the property, not just a unit test
 * of one mechanism.
 *
 *   1. Armed — with a password set, every frontend page answers 401 until the
 *      visitor passes;
 *   2. Inert when deactivated — deactivation removes the gate; there is no
 *      half-armed state (enabled-without-password opens, exactly as
 *      deactivated does);
 *   3. Panel and API are never gated — the lockout safety net. This one is
 *      structural: those entry points NEVER LOAD the gate at all, so the test
 *      is static — no tracked file in core/, api/, panel/ or index.php may
 *      reference the gate or its directory. It measures clean today (2026-12-09,
 *      zero hits over the tracked scan set); the day a require appears in a
 *      panel bootstrap path, the safety net is gone and this test says so;
 *   4. Lifecycle guard — inside ExtensionManager::inLifecycleBootstrap() the
 *      gate stays inert, or arming answers 401 inside the very request that
 *      saves the activation state (the 0.1.3 incident, measured 2026-10-03).
 *
 * Properties 1, 2 and 4 run REAL processes against a temp instance (a copy of
 * the extension — enforce() ends requests with exit(), so in-process cannot
 * host them; the harness shape is the one PasswordGatePublicPathsTest proved).
 * The repository's extensions/ and its runtime state are never touched.
 */

use PasswordGate\Gate;

require_once __DIR__ . '/../../../extensions/password/lib/bootstrap.php';

final class PasswordGatePrivilegeContractTest extends \PHPUnit\Framework\TestCase
{
    private const CORE = __DIR__ . '/../../..';

    private string $instanceDir = '';

    protected function tearDown(): void
    {
        if ($this->instanceDir !== '' && is_dir($this->instanceDir)) {
            $this->removeDir($this->instanceDir);
        }
        Gate::reset();
    }

    public function testArmedGateChallengesEveryPageUntilTheVisitorPasses(): void
    {
        $this->buildInstance(['enabled' => true, 'password_hash' => \gestalt\Auth::hash('gate-secret')]);

        $challenged = $this->runEntry('index.php');
        $this->assertStringNotContainsString('PAGE_REACHED', $challenged, implode(' | ', [
            'an armed gate must stop the page request',
            'stdout: ' . substr($challenged, 0, 300),
        ]));
        $this->assertStringContainsString('<!DOCTYPE', $challenged, 'a stopped request answers the challenge page, not a bare 401');

        $passed = $this->runEntry('unlocked.php');
        $this->assertStringContainsString('PAGE_REACHED', $passed, implode(' | ', [
            'a visitor who passed the challenge (session stamped the way login.php does) must reach the page',
            'stdout: ' . substr($passed, 0, 300),
        ]));
        $this->assertStringNotContainsString('<!DOCTYPE', $passed, 'the unlocked leg must not keep answering the challenge');
    }

    public function testDeactivationOpensTheSiteWithNoHalfArmedState(): void
    {
        // The deactivated shape: the panel switch writes enabled=false.
        $this->buildInstance(['enabled' => false, 'password_hash' => \gestalt\Auth::hash('gate-secret')]);
        $deactivated = $this->runEntry('index.php');
        $this->assertStringContainsString('PAGE_REACHED', $deactivated, implode(' | ', [
            'a deactivated gate must not answer anything — the page runs as if the extension were absent',
            'stdout: ' . substr($deactivated, 0, 300),
        ]));
        $this->assertStringNotContainsString('<!DOCTYPE', $deactivated, 'no challenge after deactivation — no half-armed state');

        // The other half: enabled but no password yet is OPEN, not armed-silent.
        $this->buildInstance(['enabled' => true]);
        $noPassword = $this->runEntry('index.php');
        $this->assertStringContainsString('PAGE_REACHED', $noPassword, 'enabled-without-password is the open state, not a silent gate');
        $this->assertStringNotContainsString('<!DOCTYPE', $noPassword);
    }

    public function testGateIsLoadedOnlyThroughTheExtensionLoaderNeverByCorePanelOrApi(): void
    {
        // Property 3 is structural: /panel and /api are separate entry points
        // that never load the gate, which is why an armed gate can never lock
        // the owner out. The load is only ever the extension loader requiring
        // extensions/password/index.php. A require in ANY other entry point —
        // especially a panel bootstrap path — deletes the safety net; the
        // reference scan below is what refuses it.
        $targets = array_merge(
            $this->trackedUnder('core/'),
            $this->trackedUnder('api/'),
            $this->trackedUnder('panel/'),
            ['index.php']
        );
        $this->assertGreaterThan(50, count($targets), 'the scan set collapsed — the assertion would pass vacuously');

        $hits = [];
        foreach ($targets as $path) {
            $source = (string) file_get_contents(self::CORE . '/' . $path);
            foreach (['PasswordGate', 'extensions/password'] as $needle) {
                if (str_contains($source, $needle)) {
                    $hits[] = $path . ' names "' . $needle . '"';
                }
            }
        }

        $this->assertSame([], $hits, implode("\n", $hits));
    }

    public function testGateStaysInertDuringALifecycleBootstrapLoad(): void
    {
        $this->buildInstance(['enabled' => true, 'password_hash' => \gestalt\Auth::hash('gate-secret')]);

        // The 0.1.3 incident: activate()/deactivate() require the bootstrap so
        // the hook functions exist; if enforce() gated THAT moment, the gate
        // answers 401 inside the request that arms it — once a password exists
        // the gate could never be switched on again (measured 2026-10-03).
        // The core marks the moment; the reflection call reproduces the mark —
        // the flag itself is private to ExtensionManager on purpose.
        $reached = $this->runEntry('lifecycle.php');
        $this->assertStringContainsString('PAGE_REACHED', $reached, implode(' | ', [
            'enforce() inside a lifecycle bootstrap must be a no-op',
            'stdout: ' . substr($reached, 0, 300),
        ]));
        $this->assertStringNotContainsString('<!DOCTYPE', $reached, 'the arming request itself must never receive the challenge');
    }

    /** @param array<string, mixed> $runtimeConfig */
    private function buildInstance(array $runtimeConfig): void
    {
        $this->instanceDir = sys_get_temp_dir() . '/pg-privilege-' . uniqid();
        mkdir($this->instanceDir . '/extensions', 0777, true);
        $this->copyDir(self::CORE . '/extensions/password', $this->instanceDir . '/extensions/password');

        mkdir($this->instanceDir . '/extensions/password/runtime', 0777, true);
        file_put_contents(
            $this->instanceDir . '/extensions/password/runtime/config.json',
            json_encode($runtimeConfig)
        );
        file_put_contents(
            $this->instanceDir . '/extensions/password/config.json',
            json_encode(['enabled' => true, 'session_minutes' => 720, 'public_paths' => []])
        );

        // The three request shapes: the page, the page after passing, and the
        // lifecycle load. Each calls enforce() the way production does.
        file_put_contents(
            $this->instanceDir . '/index.php',
            "<?php \\PasswordGate\\Gate::enforce(); echo \"PAGE_REACHED\\n\";\n"
        );
        file_put_contents($this->instanceDir . '/unlocked.php', "<?php\n"
            . "session_start();\n"
            . "\\PasswordGate\\Gate::markAuthenticated(\\PasswordGate\\Gate::config());\n"
            . "\\PasswordGate\\Gate::enforce();\n"
            . "echo \"PAGE_REACHED\\n\";\n"
        );
        file_put_contents($this->instanceDir . '/lifecycle.php', "<?php\n"
            . "// Reproduce the core's lifecycle mark (private static by design).\n"
            . "(new \\ReflectionClass(\\gestalt\\ExtensionManager::class))->setStaticPropertyValue('lifecycleBootstrap', true);\n"
            . "\\PasswordGate\\Gate::enforce();\n"
            . "echo \"PAGE_REACHED\\n\";\n"
        );

        foreach (['content', 'site', '.data'] as $dir) {
            mkdir($this->instanceDir . '/' . $dir, 0777, true);
        }
    }

    private function runEntry(string $entry): string
    {
        $instance = $this->instanceDir;
        $core = self::CORE;

        $harness = $instance . '/run.php';
        file_put_contents($harness, <<<PHP
            <?php
            define('BASE_PATH', '{$instance}');
            define('BASE_URL', '');
            define('INSTANCE', '{$instance}');
            define('CONTENT_DIR', BASE_PATH . '/content');
            define('SITE_DIR', BASE_PATH . '/site');
            define('PANEL_DIR', BASE_PATH . '/panel');
            define('UPLOADS_DIR', BASE_PATH . '/uploads');
            define('MEDIA_DIR', BASE_PATH . '/media');
            define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');
            define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');
            define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');
            define('SITE_TEMPLATES_DIR', SITE_DIR . '/templates');
            define('SITE_COMPONENTS_DIR', SITE_DIR . '/components');

            require_once '{$core}/core/autoloader.php';
            require_once '{$core}/core/version.php';
            require_once '{$core}/core/helpers.php';
            if (!defined('DEBUG')) { define('DEBUG', false); }

            require_once INSTANCE . '/extensions/password/lib/bootstrap.php';

            \$_SERVER['SCRIPT_FILENAME'] = INSTANCE . '/{$entry}';
            \$_SERVER['SCRIPT_NAME'] = '/{$entry}';
            \$_SERVER['REQUEST_METHOD'] = 'GET';

            require_once INSTANCE . '/{$entry}';
            PHP);

        $out = (string) shell_exec(
            escapeshellarg(PHP_BINARY) . ' -d display_errors=1 ' . escapeshellarg($harness) . ' 2>&1'
        );
        @unlink($harness);

        return $out;
    }

    /** @return list<string> tracked repo-relative paths under a prefix */
    private function trackedUnder(string $prefix): array
    {
        $out = [];
        $exit = 0;
        exec(
            'git -C ' . escapeshellarg(self::CORE) . ' ls-files -- ' . escapeshellarg($prefix . '*') . ' 2>/dev/null',
            $out,
            $exit
        );
        $this->assertSame(0, $exit, 'git cannot list tracked files under ' . $prefix);

        return array_values(array_filter(array_map('trim', $out), static fn (string $p): bool => str_ends_with($p, '.php')));
    }

    private function copyDir(string $from, string $to): void
    {
        mkdir($to, 0777, true);
        foreach (scandir($from) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'runtime') {
                continue;
            }
            $source = $from . '/' . $entry;
            $target = $to . '/' . $entry;
            is_dir($source) ? $this->copyDir($source, $target) : copy($source, $target);
        }
    }

    private function removeDir(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
