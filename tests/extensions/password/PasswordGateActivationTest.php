<?php

declare(strict_types=1);

/**
 * The gate must be able to arm itself — end-to-end, in a real process.
 *
 * Defect (measured 2026-10-03 on the weberruss.studio instance): the extension
 * bootstrap calls Gate::enforce() at top level. ExtensionManager::activate()
 * requires that bootstrap so password_activate() exists. With a password already
 * stored, the gate answered 401 and exited *inside the activation request*:
 * saveSettings() never ran, and the gate could never be switched on again —
 * arming worked exactly once, on the day the password did not exist yet.
 *
 * This runs the whole thing in a subprocess, because the defect ends in exit():
 * an in-process test would take PHPUnit with it instead of failing.
 *
 *   phase A  activate the gate on an isolated instance that already holds a
 *            password  -> no challenge, activation persisted
 *   phase B  call enforce() as a page request would            -> challenge, process ends
 *
 * The instance is a copy of the extension under a temp BASE_PATH; the repository's
 * extensions/ and its runtime state are never touched.
 */

use PasswordGate\Gate;

require_once __DIR__ . '/../../../extensions/password/lib/bootstrap.php';

final class PasswordGateActivationTest extends \PHPUnit\Framework\TestCase
{
    private string $instanceDir = '';
    private string $fixture = '';

    private const CORE = __DIR__ . '/../../..';

    protected function tearDown(): void
    {
        foreach ([$this->instanceDir, $this->fixture] as $path) {
            if ($path !== '' && is_dir($path)) {
                $this->removeDir($path);
            } elseif ($path !== '') {
                @unlink($path);
            }
        }
        Gate::reset();
    }

    public function testActivatingAGateThatAlreadyHasAPasswordPersistsAndStaysSilent(): void
    {
        $this->instanceDir = sys_get_temp_dir() . '/pg-arm-' . uniqid();
        $extensionsDir = $this->instanceDir . '/extensions';

        mkdir($extensionsDir, 0777, true);
        $this->copyExtensionDir(self::CORE . '/extensions/password', $extensionsDir . '/password');

        // Machine-local state: the gate is configured and armed-by-config,
        // but not activated. This is the state the owner returns to after
        // switching it off.
        mkdir($extensionsDir . '/password/runtime', 0777, true);
        file_put_contents($extensionsDir . '/password/runtime/config.json', json_encode([
            'enabled' => true,
            'password_hash' => \gestalt\Auth::hash('gate-secret'),
        ]));
        file_put_contents($extensionsDir . '/.settings.json', json_encode([
            'password' => ['activated' => false],
        ]));

        foreach (['content', 'site', '.data'] as $dir) {
            mkdir($this->instanceDir . '/' . $dir, 0777, true);
        }

        $this->fixture = $this->instanceDir . '/arm.php';
        file_put_contents($this->fixture, $this->armFixture());

        $out = (string) shell_exec(
            escapeshellarg(PHP_BINARY) . ' -d display_errors=0 ' .
            escapeshellarg($this->fixture) . ' 2>/dev/null'
        );

        /* Phase A: the activation request must survive its own extension. */
        $parts = explode('PHASE_B_START', $out, 2);
        $phaseA = $parts[0];
        $phaseB = $parts[1] ?? '';

        $this->assertStringContainsString('PHASE_A_OK', $phaseA, implode(' | ', [
            'the activation request was hijacked by the gate it was arming',
            'stdout: ' . substr($out, 0, 200),
        ]));
        $this->assertStringNotContainsString('<!DOCTYPE', $phaseA, 'a lifecycle load must not answer the challenge page');

        $result = json_decode((string) file_get_contents($this->instanceDir . '/arm-result.json'), true);
        $this->assertSame(true, $result['result']['success'], $result['result']['message'] ?? 'no result');

        $settings = json_decode((string) file_get_contents($extensionsDir . '/.settings.json'), true);
        $this->assertTrue($settings['password']['activated'], 'activation must be persisted');

        /* The activation hook ran: it left its line in the instance log. */
        $log = '';
        foreach ((array) glob($this->instanceDir . '/.logs/*.log') as $file) {
            $log .= (string) file_get_contents($file);
        }
        $this->assertStringContainsString('gate armed', $log, 'the lifecycle hook must run and say so');

        /* Phase B: outside the lifecycle load the gate still enforces. */
        $this->assertStringContainsString('Unlock', $phaseB, 'phase B challenge page missing');
        $this->assertStringNotContainsString('PHASE_B_LEAK', $phaseB, 'enforce() must end the page request');
    }

    private function armFixture(): string
    {
        $instance = $this->instanceDir;
        $core = self::CORE;

        return <<<PHP
            <?php
            define('BASE_PATH', '{$instance}');
            define('BASE_URL', '');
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

            \\gestalt\\Translator::setScope(\\gestalt\\Translator::SCOPE_PANEL);
            if (!defined('DEBUG')) { define('DEBUG', false); }

            \\header('Content-Type: text/html; charset=utf-8');

            \$manager = \\gestalt\\ExtensionManager::instance();
            \$manager->discover();
            \$result = \$manager->activate('password');

            \\file_put_contents(BASE_PATH . '/arm-result.json', \\json_encode(['result' => \$result]));

            echo "PHASE_A_OK\\n";

            // Phase B: the same process now behaves like a page request.
            echo "PHASE_B_START\\n";
            \\PasswordGate\\Gate::enforce();

            echo "PHASE_B_LEAK\\n";
            PHP;
    }

    private function copyExtensionDir(string $from, string $to): void
    {
        mkdir($to, 0777, true);

        foreach (scandir($from) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'runtime') {
                continue;
            }

            $source = $from . '/' . $entry;
            $target = $to . '/' . $entry;

            if (is_dir($source)) {
                $this->copyExtensionDir($source, $target);
            } else {
                copy($source, $target);
            }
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
