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
        'core/extensions/extension-manager.php',
        'core/update/migrator.php',
    ];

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
