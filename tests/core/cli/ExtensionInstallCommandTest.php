<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\ExtensionInstallCommand;

require_once __DIR__ . '/ExtensionCommandTestBase.php';

/**
 * ext:install — the install door (EXTUX-02/03, Decision 0059).
 *
 * The directory form is the harness workflow: validate, collision-check
 * against OTHER installations, flush+discover — never copy. The ZIP form
 * rides the unchanged installer pipeline. The confirm carries the boundary
 * sentence; a pipe gets the refusal pointing at --yes, never silence.
 */
final class ExtensionInstallCommandTest extends ExtensionCommandTestBase
{
    public function testNoSourceIsAUsageRefusal(): void
    {
        [$exit, , $err] = $this->runCli(new ExtensionInstallCommand($this->manager()), 'ext:install');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Usage: ext:install', $err);
    }

    public function testAMissingSourceIsRefused(): void
    {
        [$exit, , $err] = $this->runCli(
            new ExtensionInstallCommand($this->manager()),
            'ext:install',
            $this->tmp . '/does-not-exist.zip'
        );

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Source not found', $err);
    }

    public function testADirectoryOutsideTheTreeIsRefusedWithBothPaths(): void
    {
        $outside = $this->tmp . '/loose-package';
        mkdir($outside, 0755, true);
        file_put_contents($outside . '/extension.json', (string) json_encode([
            'name' => 'Loose',
            'slug' => 'loose',
            'version' => '1.0.0',
        ]));

        [$exit, , $err] = $this->runCli(
            new ExtensionInstallCommand($this->manager()),
            'ext:install',
            $outside,
            '--yes'
        );

        $this->assertSame(1, $exit);
        // Both paths are named: build a ZIP, or move it into the tree.
        $this->assertStringContainsString('extensions/<slug>', $err);
        $this->assertStringContainsString('ZIP', $err);
    }

    public function testAModuleDirectoryIsRefusedByKind(): void
    {
        $dir = $this->extensionsDir . '/module-fixture';
        mkdir($dir, 0755, true);
        file_put_contents($dir . '/module.json', (string) json_encode([
            'name' => 'Module fixture',
            'slug' => 'module-fixture',
            'version' => '1.0.0',
        ]));

        [$exit, , $err] = $this->runCli(
            new ExtensionInstallCommand($this->manager()),
            'ext:install',
            $dir,
            '--yes'
        );

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('module (module.json)', $err);
        $this->assertStringContainsString('extension.json packages only', $err);
    }

    public function testADirectoryWithoutAManifestIsRefused(): void
    {
        $dir = $this->extensionsDir . '/empty-fixture';
        mkdir($dir, 0755, true);

        [$exit, , $err] = $this->runCli(
            new ExtensionInstallCommand($this->manager()),
            'ext:install',
            $dir,
            '--yes'
        );

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('No extension.json', $err);
    }

    public function testAnInvalidManifestIsRefusedWithTheValidationErrors(): void
    {
        $dir = $this->extensionsDir . '/bad-fixture';
        mkdir($dir, 0755, true);
        file_put_contents($dir . '/extension.json', (string) json_encode([
            'name' => 'Bad',
            'slug' => 'Not A Slug',
            'version' => 'not-a-version',
        ]));

        [$exit, , $err] = $this->runCli(
            new ExtensionInstallCommand($this->manager()),
            'ext:install',
            $dir,
            '--yes'
        );

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('manifest is invalid', $err);
    }

    public function testAValidInPlaceDirectoryInstallsAndIsDiscovered(): void
    {
        $dir = $this->writeExtension('alpha');

        [$exit, $out] = $this->runCli(
            new ExtensionInstallCommand($this->manager()),
            'ext:install',
            $dir,
            '--yes'
        );

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('ext:activate alpha', $out);
        // E7: the directory path adds the install log entry.
        $this->assertStringContainsString('Extension installed', $this->logContents());
        // The package is discovered through the manager afterwards.
        $this->assertNotNull($this->manager()->get('alpha'));
    }

    public function testTheConfirmCarriesTheBoundarySentenceAndAPipeIsRefused(): void
    {
        $this->writeExtension('alpha', ['author' => 'Fixture Author']);

        [$exit, $out, $err] = $this->runCli(
            new ExtensionInstallCommand($this->manager()),
            'ext:install',
            $this->extensionsDir . '/alpha'
            // no --yes, stdin is not a tty in the suite — ask() answers null
        );

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('there is no sandbox', $out);
        $this->assertStringContainsString('alpha', $out);
        $this->assertStringContainsString('Fixture Author', $out);
        $this->assertStringContainsString('nothing installed', $err);
        $this->assertStringContainsString('--yes', $err);
        // Refusal means no registration act: nothing logged as installed.
        $this->assertStringNotContainsString('Extension installed', $this->logContents());
    }

    public function testACollisionWithAnotherInstallationIsRefused(): void
    {
        // Two directories claiming one slug: discovery keeps the first, the
        // second install must be refused — the collision refusal is the
        // protection against a package silently replacing an installation.
        $this->writeExtension('a-alpha', ['slug' => 'alpha']);
        $this->writeExtension('b-alpha', ['slug' => 'alpha']);

        [$exit, , $err] = $this->runCli(
            new ExtensionInstallCommand($this->manager()),
            'ext:install',
            $this->extensionsDir . '/b-alpha',
            '--yes'
        );

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('already installed', $err);
        $this->assertStringContainsString('Update policy', $err);
    }

    public function testTheZipCollisionRefusalStays(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive not available in this PHP build (CI has it)');
        }

        // The installer has no injectable path (core mechanics stay), so the
        // ZIP tests follow the ExtensionInstallerZipTest pattern: a unique
        // slug in the real tree, removed in finally — git status stays clean.
        $slug = 'extcli-zipcollide';
        $installedDir = BASE_PATH . '/extensions/' . $slug;

        try {
            // The slug is installed first…
            $first = $this->makeZip($slug, '1.0.0');
            $result = (new \gestalt\extensions\ExtensionInstaller())->installFromZip($first);
            $this->assertTrue($result['success'], $result['error'] ?? '');

            // …then a second ZIP claiming the same slug must be refused — the
            // collision refusal is the only protection against a ZIP silently
            // replacing an installed extension.
            $second = $this->makeZip($slug, '2.0.0');
            [$exit, , $err] = $this->runCli(
                new ExtensionInstallCommand($this->manager()),
                'ext:install',
                $second,
                '--yes'
            );

            $this->assertSame(1, $exit);
            $this->assertStringContainsString('already installed', $err);
        } finally {
            $this->removeTreeAt($installedDir);
            \gestalt\Cache::instance()->flush();
            \gestalt\ExtensionManager::instance()->discover();
        }

        $this->assertFileDoesNotExist($installedDir);
    }

    public function testAValidZipInstallsThroughTheUnchangedPipeline(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive not available in this PHP build (CI has it)');
        }

        $slug = 'extcli-zipbeta';
        $installedDir = BASE_PATH . '/extensions/' . $slug;

        try {
            [$exit, $out] = $this->runCli(
                new ExtensionInstallCommand($this->manager()),
                'ext:install',
                $this->makeZip($slug, '1.0.0'),
                '--yes'
            );

            $this->assertSame(0, $exit);
            $this->assertStringContainsString("ext:activate $slug", $out);
            $this->assertFileExists($installedDir . '/extension.json');
            // The pipeline ends where the manager picks the package up.
            $this->assertNotNull(\gestalt\ExtensionManager::instance()->get($slug));
        } finally {
            $this->removeTreeAt($installedDir);
            \gestalt\Cache::instance()->flush();
            \gestalt\ExtensionManager::instance()->discover();
        }

        $this->assertFileDoesNotExist($installedDir);
    }

    /**
     * @param array<string, string> $files Relative path => contents.
     */
    private function makeZipFiles(array $files, string $name): string
    {
        $zipPath = $this->tmp . '/' . $name;
        $zip = new \ZipArchive();
        $opened = $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $this->assertTrue($opened === true, 'the ZIP archive must open for creation');
        foreach ($files as $relative => $contents) {
            $zip->addFromString($relative, $contents);
        }
        $zip->close();
        $this->assertFileExists($zipPath);
        return $zipPath;
    }

    private function makeZip(string $slug, string $version): string
    {
        return $this->makeZipFiles([
            'extension.json' => (string) json_encode([
                'name' => 'Zip fixture ' . $slug,
                'slug' => $slug,
                'version' => $version,
                'description' => 'ZIP fixture.',
                'author' => 'test',
                'license' => 'MIT',
            ], JSON_PRETTY_PRINT),
            'index.php' => "<?php // bootstrap stub\n",
        ], 'extcli-' . $slug . '-' . $version . '.zip');
    }

    private function removeTreeAt(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) && !is_link($path) ? $this->removeTreeAt($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
