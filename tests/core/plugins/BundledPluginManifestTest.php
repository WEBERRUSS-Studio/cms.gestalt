<?php

declare(strict_types=1);

namespace gestalt\tests\core\plugins;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The plugins this repository ships carry the discipline its own rule asks for
 * (weberruss.studio board row C38, measured 2026-10-31).
 *
 * Why the rule needed a door: `.agents/rules/extensions.md` requires a README and a
 * changelog per plugin, and states that a `version` bump and the changelog line
 * belong in the same commit as the change (`301f64b`, 2026-10-25). The next
 * change to a bundled plugin, one day later, ignored both: `357f2fc` (2026-10-26,
 * C37) rewrote the address `plugins/password/login.php` rate-limits per and left
 * `version` at 0.1.3 with its changelog head at 2026-10-03. `hello-world` was
 * worse - it shipped no README and no changelog at all, in this repository and
 * in the consuming snapshot, with `version` 1.0.0 set in `e278919` (2026-06-02)
 * and never moved across two later changes (`0eca298`, `0e2e3a4`).
 *
 * Scope, deliberately narrow: this covers `plugins/*` - the plugins **this**
 * repository owns. The description caps measured against the panel column stay
 * in the snapshot's `www/tests/plugins/PluginDescriptionTest.php` (B23), so a
 * panel width change has one place to update rather than two; that gate checks
 * these two copies again after the forward-sync.
 */
final class BundledPluginManifestTest extends TestCase
{
    /**
     * @return array<string,array{string}> plugin slug => [directory]
     */
    public static function pluginDirs(): array
    {
        $dirs = glob(BASE_PATH . '/plugins/*', GLOB_ONLYDIR) ?: [];

        $rows = [];
        foreach ($dirs as $dir) {
            $rows[basename($dir)] = [$dir];
        }

        self::assertNotEmpty($rows, 'no plugin dir under plugins/ - the scan cannot be the gate');

        return $rows;
    }

    #[DataProvider('pluginDirs')]
    public function testABundledPluginShipsReadmeAndChangelog(string $dir): void
    {
        foreach (['README.md', 'changelog.md'] as $file) {
            self::assertFileExists(
                $dir . '/' . $file,
                'plugins/' . basename($dir) . ' ships without ' . $file
                    . ' - .agents/rules/extensions.md: "Doku ist Teil der Extension"'
                    . ' (README with the summary the panel card shows, plus the changelog)'
            );
        }
    }

    #[DataProvider('pluginDirs')]
    public function testTheManifestVersionIsTheChangelogHead(string $dir): void
    {
        $slug = basename($dir);
        $manifest = json_decode(
            (string) file_get_contents($dir . '/plugin.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertIsArray($manifest, 'plugins/' . $slug . '/plugin.json must hold an object');
        self::assertNotEmpty($manifest['version'] ?? '', 'plugins/' . $slug . '/plugin.json carries no version');

        $released = self::changelogHead((string) file_get_contents($dir . '/changelog.md'));
        self::assertNotNull(
            $released,
            'plugins/' . $slug . '/changelog.md carries no released version heading'
                . ' (## [x.y.z] - date or ## x.y.z — date)'
        );

        self::assertSame(
            $released,
            $manifest['version'],
            'plugins/' . $slug . ': plugin.json says ' . $manifest['version']
                . ' but its changelog has already released ' . $released
                . ' - the version field is what a consuming project reads to know whether its copy'
                . ' holds the fix, so bump it in the same commit as the change (.agents/rules/extensions.md)'
        );
    }

    #[DataProvider('pluginDirs')]
    public function testNoBundledChangelogWaitsOnAnUnreleasedSection(string $dir): void
    {
        self::assertSame(
            0,
            preg_match('/^##+\s*\[?Unreleased\]?/mi', (string) file_get_contents($dir . '/changelog.md')),
            'plugins/' . basename($dir) . '/changelog.md keeps an [Unreleased] section on main: merged work'
                . ' is released work, so give it its version heading and bump plugin.json with it'
        );
    }

    /** Newest (first) version heading in a changelog, either heading grammar. */
    private static function changelogHead(string $changelog): ?string
    {
        return preg_match('/^##+\s*\[?(\d+\.\d+\.\d+)\]?/m', $changelog, $m) === 1
            ? $m[1]
            : null;
    }
}
