<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\ExtensionManager;
use PHPUnit\Framework\TestCase;

/**
 * C19 — temp file names must be unpredictable.
 *
 * The atomic write pattern (temp file + rename) is correct, but the temp
 * names were built from uniqid(), which is guessable in advance. On a shared
 * host a local user who knows the target path could pre-create the file or
 * directory and redirect the write. tempnam() names come from a random
 * component a local user cannot predict.
 *
 * This test family has two parts:
 * - a tripwire over the sources that used uniqid() temp names (a new
 *   occurrence fails the build), and
 * - behaviour tests that the temp-file + rename path still works and leaves
 *   nothing behind.
 */
final class TempFileHardeningTest extends TestCase
{
    private const TARGETS = [
        'core/extensions/extension-installer.php',
        // The extension-state WRITER moved here (QUALITY-08 split #2) — the
        // scan followed it. QUALITY-80 swapped it OUT again: both writers
        // ride the atomic seam now, so the tripwire's tempnam scan has
        // nothing to scan there — testTheStateStoreRidesTheSeam below pins
        // that this swap reflects the code, not a way to dodge the rule.
        'core/update/migrator.php',
    ];

    public function testTheManagerIsNoLongerATempWriter(): void
    {
        // Companion to the TARGETS swap above: ExtensionManager gave its
        // atomic-write IO to ExtensionStateStore; if a temp write ever returns
        // to the manager, the TARGETS list must grow again — this test says
        // so instead of the scan quietly under-covering.
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/core/extensions/extension-manager.php');
        $this->assertStringNotContainsString('tempnam(', $source);
        $this->assertStringNotContainsString('file_put_contents(', $source);
    }

    public function testTheStateStoreRidesTheSeam(): void
    {
        // Companion to the QUALITY-80 TARGETS swap: the state store left the
        // tempnam scan because it ROUTED THROUGH the atomic seam — not
        // because its writes disappeared. If a rolled temp write ever
        // returns to the store, the TARGETS list must grow again; this test
        // says so instead of the scan quietly under-covering.
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/core/extensions/extension-state-store.php');
        $this->assertStringContainsString('atomicFilePutContents(', $source,
            'the state store writes through the seam');
        $this->assertStringNotContainsString("'.tmp'", $source,
            'the fixed predictable temp name stays out of the store');
    }

    public function testTempPathsUseUnpredictableNames(): void
    {
        $root = dirname(__DIR__, 2);
        $violations = [];

        foreach (self::TARGETS as $relative) {
            $source = (string) file_get_contents($root . '/' . $relative);

            // No string literal concatenated with uniqid() may form a path.
            if (preg_match("/['\"]\s*\.\s*uniqid\(\)/", $source)) {
                $violations[] = $relative . ' (uniqid() path)';
                continue;
            }

            // And the atomic writers must use tempnam() in the target's own
            // directory so the rename stays on one filesystem.
            if (!str_contains($source, 'tempnam(')) {
                $violations[] = $relative . ' (no tempnam)';
            }
        }

        $this->assertSame([], $violations, 'predictable temp file names: ' . implode(', ', $violations));
    }

    public function testSaveSettingsWritesAtomicallyWithNoLeftovers(): void
    {
        $dir = sys_get_temp_dir() . '/gestalt-plugset-' . uniqid('', true);
        mkdir($dir, 0755, true);

        try {
            $manager = $this->managerWithScratchDirs($dir);
            $save = new \ReflectionMethod(ExtensionManager::class, 'saveSettings');
            $save->invoke($manager, ['demo' => ['active' => true]]);

            $settingsFile = $dir . '/.settings.json';
            $this->assertFileExists($settingsFile);
            $settings = json_decode((string) file_get_contents($settingsFile), true);
            $this->assertSame(['demo' => ['active' => true]], $settings);

            // No temp leftovers in the extensions directory.
            $leftovers = array_values(array_diff(
                glob($dir . '/*') ?: [],
                ['.settings.json']
            ));
            $this->assertSame([], $leftovers, 'no temp files may remain: ' . implode(', ', $leftovers));
        } finally {
            exec('rm -rf ' . escapeshellarg($dir));
        }
    }

    /**
     * ExtensionManager is a private-constructor singleton bound to BASE_PATH —
     * build an instance whose private path properties point at the scratch
     * directory instead of the live extensions/ tree.
     */
    private function managerWithScratchDirs(string $dir): ExtensionManager
    {
        $manager = (new \ReflectionClass(ExtensionManager::class))->newInstanceWithoutConstructor();
        foreach ([
            'extensionsDir' => $dir,
            'settingsFile' => $dir . '/.settings.json',
            'userStateFile' => $dir . '/.user-state.json',
        ] as $name => $value) {
            (new \ReflectionProperty(ExtensionManager::class, $name))->setValue($manager, $value);
        }

        return $manager;
    }
}
