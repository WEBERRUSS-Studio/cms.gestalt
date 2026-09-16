<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Guard for the class aliases created by api/bootstrap.php.
 *
 * The endpoints run in the global namespace and reach core classes without a
 * `use` statement (`Auth::`, `Locale::`, …) because api/bootstrap.php registers
 * aliases for them. That silently breaks as soon as a PHP extension already
 * owns the global name: ext-intl ships `Locale`, the alias is skipped, and the
 * call lands on the internal class.
 *
 * Invariant: if an alias name collides with an internal class, no endpoint may
 * rely on the alias for it — it has to import `gestalt\<Name>` explicitly.
 * This is exactly what the E2E suite (tests/e2e) hit on 2026-09-15 in
 * api/pages|collections|entries/index.php and api/locales/ui.php.
 */
final class ApiGlobalAliasTest extends TestCase
{
    private const string BOOTSTRAP = __DIR__ . '/../../api/bootstrap.php';
    private const string API_DIR = __DIR__ . '/../../api';

    public function testAliasNamesCollidingWithInternalClassesAreNeverUsedUnqualified(): void
    {
        $colliding = $this->collidingAliases();
        $this->assertNotSame([], $colliding, 'Expected at least one colliding alias (Locale via ext-intl) — otherwise this test proves nothing.');

        foreach ($this->endpointFiles() as $file) {
            $source = (string) file_get_contents($file);
            foreach ($colliding as $alias) {
                $this->assertQualifiedUsage($source, $alias, $file);
            }
        }
    }

    /**
     * Alias names that already exist as an internal class before aliasing.
     *
     * @return list<string>
     */
    private function collidingAliases(): array
    {
        $source = (string) file_get_contents(self::BOOTSTRAP);
        $this->assertMatchesRegularExpression('/\$gestaltApiAliases = \[/', $source, 'Alias list not found in api/bootstrap.php.');

        preg_match('/\$gestaltApiAliases = \[(.*?)\];/s', $source, $block);
        preg_match_all("/'([A-Za-z_]+)'/", (string) ($block[1] ?? ''), $names);

        return array_values(array_filter(
            $names[1],
            static function (string $name): bool {
                if (!class_exists($name, false)) {
                    return false;
                }
                return (new ReflectionClass($name))->getExtension() !== null;
            }
        ));
    }

    /**
     * @return list<string>
     */
    private function endpointFiles(): array
    {
        $files = glob(self::API_DIR . '/*.php') ?: [];
        foreach (glob(self::API_DIR . '/*/*.php') ?: [] as $subDir) {
            $files = array_merge($files, glob($subDir) ?: []);
        }
        return $files;
    }

    /**
     * A bare `Locale::` call is only allowed when the file imports the gestalt
     * class; fully qualified calls (\gestalt\Locale::) are fine as well.
     */
    private function assertQualifiedUsage(string $source, string $alias, string $file): void
    {
        $bareCalls = substr_count(str_replace('\\gestalt\\' . $alias . '::', '', $source), $alias . '::');
        if ($bareCalls === 0) {
            return;
        }

        $hasImport = str_contains($source, "use gestalt\\{$alias};");
        $this->assertTrue(
            $hasImport,
            sprintf(
                '%s: %d bare "%s::" calls without "use gestalt\\%s;". The bootstrap alias is not created when an extension already owns that global name.',
                basename($file),
                $bareCalls,
                $alias,
                $alias
            )
        );
    }
}
