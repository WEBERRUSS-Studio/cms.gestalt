<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use PHPUnit\Framework\TestCase;

/**
 * DES-07 guard four, on the export's own door: the exported site can
 * never contain a frozen preview.
 *
 * cli/render-route.php renders one route per process — a route is a PATH,
 * the inventory's own sentence. A route URL carrying a query string is
 * refused before any rendering: it names a request shape the export has
 * no use for, and the one query the export must never act on is
 * `design_preview`. The refusal is query-general (measured: the route
 * inventory never emits a '?', so refusing costs nothing and buys the
 * guard for every future parameter), and the subprocess is the product
 * door — pinning it here pins the freeze, not a mirror of it.
 */
final class RenderRouteQueryTest extends TestCase
{
    private string $run = '';

    private string $target = '';

    protected function setUp(): void
    {
        $this->run = substr(md5(uniqid('', true)), 0, 8);
        $this->target = \sys_get_temp_dir() . '/gestalt-render-route-' . $this->run . '.html';

        // A real route on the test installation: page + template, both
        // run-unique, both die in tearDown.
        $dir = CONTENT_DIR . '/99.zzrr-' . $this->run;
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/index.md', "---\ntitle: RR Home\ntemplate: zzrr-" . $this->run . "\n---\n");
        file_put_contents(SITE_TEMPLATES_DIR . '/zzrr-' . $this->run . '.php', "<?php echo 'RR-LIVE';\n");
    }

    protected function tearDown(): void
    {
        $this->removeTree(CONTENT_DIR . '/99.zzrr-' . $this->run);
        @unlink(SITE_TEMPLATES_DIR . '/zzrr-' . $this->run . '.php');
        @unlink($this->target);
    }

    public function testABareRouteRendersAndAQueryCarryingRouteIsRefused(): void
    {
        [$bareExit, $bareOut] = $this->runRenderRoute('/zzrr-' . $this->run);
        $this->assertSame(0, $bareExit, $bareOut);
        $this->assertStringStartsWith('OK ', $bareOut);
        $this->assertStringContainsString('RR-LIVE', (string) file_get_contents($this->target));

        foreach (['?design_preview=aurora.1780000000.' . str_repeat('0', 64), '?anything=1'] as $query) {
            @unlink($this->target);
            [$exit, $out, $err] = $this->runRenderRoute('/zzrr-' . $this->run . $query);

            $this->assertSame(1, $exit, 'the runner refuses: ' . $query);
            $this->assertStringStartsWith('FAIL ', $out, 'the failure contract holds — a marker line, not a crash');
            $this->assertStringContainsString('query', strtolower($out . $err), 'the refusal names the reason');
            $this->assertFileDoesNotExist($this->target, 'nothing moves into the freeze for a refused route');
        }
    }

    /**
     * @return array{int,string,string}
     */
    private function runRenderRoute(string $routeUrl): array
    {
        // The parent's contract, mirrored: install constants ride the env
        // blob (the FIXED scan of ExportStaticCommand), one route per call.
        $carry = [];
        foreach (\get_defined_constants() as $name => $value) {
            if (!\is_string($value) || $value === '') {
                continue;
            }
            if (\str_starts_with((string) $name, 'CONTENT_') || \in_array((string) $name, [
                'BASE_PATH', 'SITE_DIR', 'SITE_CONFIG_FILE', 'SITE_MANAGED_FILE',
                'UPLOADS_DIR', 'MEDIA_DIR', 'SITE_TEMPLATES_DIR', 'SITE_COMPONENTS_DIR',
                'CACHE_DIR',
            ], true)) {
                $carry[$name] = $value;
            }
        }

        $env = (array) getenv();
        $env['GESTALT_EXPORT_INSTALL'] = (string) \json_encode($carry);
        $env['GESTALT_EXPORT_BASE_URL'] = '/';
        $env['GESTALT_EXPORT_LOCALE'] = (string) \json_encode(['default_locale' => 'en', 'available_locales' => ['en']]);

        $proc = \proc_open(
            [\PHP_BINARY, '-d', 'display_errors=0', BASE_PATH . '/cli/render-route.php', $routeUrl, $this->target],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            BASE_PATH,
            $env
        );
        $out = (string) \stream_get_contents($pipes[1]);
        $err = (string) \stream_get_contents($pipes[2]);
        \fclose($pipes[0]);
        \fclose($pipes[1]);
        \fclose($pipes[2]);
        $exit = \proc_close($proc);

        return [$exit, $out, $err];
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
