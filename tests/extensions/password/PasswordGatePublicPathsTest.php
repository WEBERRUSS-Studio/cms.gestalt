<?php

declare(strict_types=1);

/**
 * Which extension endpoints stand outside the gate is decided by one config list.
 *
 * Before this, coverage was a property of the endpoint file: `rss/feed.php` and
 * `tts/stream.php` run the gate because each file happens to boot the activated
 * extension lifecycle, and `server-stats`/`live-stream` are public because they
 * never do (measured 2026-10-25, weberruss.studio B16 finding F2; the rule is
 * weberruss.studio decision 0038 point 3). The gate reads the list itself now,
 * so an exemption is a named line of tracked config and not an accident of a
 * `require` line — and this proves it end-to-end in a real process, because
 * `enforce()` answers the challenge and ends the request with `exit()`.
 *
 * The instance is a copy of the extension under a temp BASE_PATH with two probe
 * endpoints next to it and one page entry point above it. The repository's
 * extensions/ and its runtime state are never touched.
 */

use PasswordGate\Gate;

require_once __DIR__ . '/../../../extensions/password/lib/bootstrap.php';

final class PasswordGatePublicPathsTest extends \PHPUnit\Framework\TestCase
{
    private const CORE = __DIR__ . '/../../..';

    private string $instanceDir = '';
    private string $fixture = '';

    protected function tearDown(): void
    {
        foreach ([$this->instanceDir, $this->fixture] as $path) {
            if ($path === '') {
                continue;
            }
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }
        Gate::reset();
    }

    public function testAnEndpointNamedInTheListAnswersWithoutASession(): void
    {
        $out = $this->runInstance(['probe/api.php'], 'extensions/probe/api.php');

        $this->assertStringContainsString('PROBE_REACHED', $out, implode(' | ', [
            'an endpoint named in public_paths must answer without a session',
            'stdout: ' . substr($out, 0, 300),
        ]));
        $this->assertStringNotContainsString('<!DOCTYPE', $out, 'a named endpoint must not answer the challenge');
    }

    public function testTheListNamesPathsAndNeverTheWholeGate(): void
    {
        // Same instance, the list naming one of its two endpoints.
        $other = $this->runInstance(['probe/api.php'], 'extensions/other/api.php');
        $this->assertStringNotContainsString('OTHER_REACHED', $other, 'the exemption is per path, not per extension');
        $this->assertStringContainsString('Unlock', $other, 'an endpoint the list does not name must answer the challenge');
    }

    public function testAPageCanNeverBeExemptedByTheList(): void
    {
        foreach ([['probe/api.php'], ['index.php'], ['../index.php'], ['*']] as $list) {
            $out = $this->runInstance($list, 'index.php');
            $this->assertStringNotContainsString('PAGE_REACHED', $out, 'a page stays gated: ' . json_encode($list));
            $this->assertStringContainsString('Unlock', $out, 'a page request must answer the challenge');
        }
    }

    public function testAnEmptyListGatesTheEndpointToo(): void
    {
        $out = $this->runInstance([], 'extensions/probe/api.php');

        $this->assertStringNotContainsString('PROBE_REACHED', $out, 'no exemption without a named entry');
        $this->assertStringContainsString('Unlock', $out, 'the default is: the endpoint follows the gate');
    }

    public function testAMalformedEntryOpensNothing(): void
    {
        // Every shape that could reach outside the extensions tree, in one list.
        $out = $this->runInstance(
            ['../index.php', '/index.php', 'index.php', 'probe/../probe/api.php', 'probe/api.php.bak'],
            'extensions/probe/api.php'
        );

        $this->assertStringNotContainsString('PROBE_REACHED', $out, 'a malformed list must not exempt its endpoint');
        $this->assertStringContainsString('Unlock', $out, 'the endpoint answers the challenge instead');
    }

    /**
     * Builds one throwaway instance, writes the tracked list, and runs the given
     * entry point the way a request runs it: the server facts about the executed
     * file are set before the gate is consulted.
     *
     * @param string[] $publicPaths the tracked `public_paths` list
     * @param string $entry instance-relative path of the executed file
     * @return string stdout + stderr of the instance run
     */
    private function runInstance(array $publicPaths, string $entry): string
    {
        $this->instanceDir = sys_get_temp_dir() . '/pg-public-' . uniqid();
        $this->buildInstance($publicPaths);

        $this->fixture = $this->instanceDir . '/run.php';
        file_put_contents($this->fixture, $this->harness($entry));

        return (string) shell_exec(
            escapeshellarg(PHP_BINARY) . ' -d display_errors=1 ' .
            escapeshellarg($this->fixture) . ' 2>&1'
        );
    }

    /**
     * @param string[] $publicPaths
     * @return void
     */
    private function buildInstance(array $publicPaths): void
    {
        mkdir($this->instanceDir . '/extensions', 0777, true);
        $this->copyDir(self::CORE . '/extensions/password', $this->instanceDir . '/extensions/password');

        // Armed gate: enabled + a password, as machine-local state.
        mkdir($this->instanceDir . '/extensions/password/runtime', 0777, true);
        file_put_contents($this->instanceDir . '/extensions/password/runtime/config.json', json_encode([
            'enabled' => true,
            'password_hash' => \gestalt\Auth::hash('gate-secret'),
        ]));

        // The tracked config carries the exemption list - deploy-time state.
        file_put_contents(
            $this->instanceDir . '/extensions/password/config.json',
            json_encode(['enabled' => true, 'session_minutes' => 720, 'public_paths' => $publicPaths])
        );

        // Two extension endpoints that consult the gate the way rss/feed.php does,
        // and one page entry point: the page is what the gate exists for.
        foreach (['probe', 'other'] as $extension) {
            mkdir($this->instanceDir . '/extensions/' . $extension, 0777, true);
            file_put_contents($this->instanceDir . '/extensions/' . $extension . '/api.php', sprintf(
                "<?php \\PasswordGate\\Gate::enforce(); echo \"%s_REACHED\\n\";\n",
                strtoupper($extension)
            ));
        }
        file_put_contents(
            $this->instanceDir . '/index.php',
            "<?php \\PasswordGate\\Gate::enforce(); echo \"PAGE_REACHED\\n\";\n"
        );

        foreach (['content', 'site', '.data'] as $dir) {
            mkdir($this->instanceDir . '/' . $dir, 0777, true);
        }
    }

    /**
     * The request harness. It boots the engine from the instance's own copy, so
     * the config under test is the instance's config, and it sets the server
     * facts a web server would set about the file it executed.
     */
    private function harness(string $entry): string
    {
        $instance = $this->instanceDir;
        $core = self::CORE;

        return <<<PHP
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
            PHP;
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
