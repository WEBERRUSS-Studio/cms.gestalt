<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\Cache;
use gestalt\extensions\ExtensionInstaller;
use gestalt\ExtensionManager;
use PHPUnit\Framework\TestCase;

/**
 * The ZIP pipeline itself — real archives, real extraction, real install.
 *
 * ExtensionInstallerKindTest drives the refusal logic through reflection
 * because the local CLI PHP carries no ZipArchive; the CI image does
 * (ci/php-ci.Dockerfile: docker-php-ext-install zip). These tests therefore
 * run on CI and skip locally — the refusal and the install are proven on
 * the machine that has the extension.
 *
 * The install test writes into BASE_PATH/extensions/ for the duration of
 * one test and removes everything again in a finally block (the package
 * slug is unique per run, so the bundled img-alt is never the target).
 */
class ExtensionInstallerZipTest extends TestCase
{
    private string $zipDir = '';

    protected function setUp(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive not available in this PHP build (CI has it)');
        }

        $this->zipDir = sys_get_temp_dir() . '/gestalt-installer-zip-' . substr(md5(uniqid('', true)), 0, 8);
        mkdir($this->zipDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->zipDir);
    }

    public function testAModulePackageZipIsRefusedWithTheKindSpecificError(): void
    {
        $zipPath = $this->makeZip([
            'module.json' => json_encode([
                'name' => 'Zipcheck Module',
                'slug' => 'zipcheck-module',
                'version' => '1.0.0',
            ]),
            'index.php' => "<?php\n",
        ], 'module-package.zip');

        $result = (new ExtensionInstaller())->installFromZip($zipPath);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('module.json', $result['error'] ?? '');
        $this->assertFileDoesNotExist(BASE_PATH . '/extensions/zipcheck-module');
    }

    public function testAValidExtensionPackageZipInstallsAndCleansUpAgain(): void
    {
        $slug = 'img-alt-zipcheck';
        $installedDir = BASE_PATH . '/extensions/' . $slug;

        $manifest = json_decode(
            (string) file_get_contents(BASE_PATH . '/extensions/img-alt/extension.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $manifest['slug'] = $slug;
        $manifest['name'] = 'Img Alt Zipcheck';

        $files = ['extension.json' => json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)];
        foreach (['config.json', 'README.md', 'changelog.md', 'hooks/content-markdown.php'] as $relative) {
            $files[$relative] = (string) file_get_contents(BASE_PATH . '/extensions/img-alt/' . $relative);
        }

        $zipPath = $this->makeZip($files, 'extension-package.zip');

        try {
            $result = (new ExtensionInstaller())->installFromZip($zipPath);

            $this->assertTrue($result['success'], $result['error'] ?? $result['message'] ?? '');
            $this->assertSame($slug, $result['slug'] ?? null);
            $this->assertSame('1.0.0', $result['version'] ?? null);
            $this->assertFileExists($installedDir . '/extension.json');
            $this->assertFileExists($installedDir . '/hooks/content-markdown.php');

            // The installed copy is discovered — the pipeline ends where the
            // manager picks the package up.
            $discovered = ExtensionManager::instance()->get($slug);
            $this->assertNotNull($discovered, 'the installed package must be discovered');
        } finally {
            $this->removeDir($installedDir);
            Cache::instance()->flush();
            ExtensionManager::instance()->discover();
        }

        $this->assertFileDoesNotExist($installedDir);
    }

    /**
     * @param array<string, string> $files Relative path => contents.
     */
    private function makeZip(array $files, string $name): string
    {
        $zipPath = $this->zipDir . '/' . $name;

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

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $entry;
            is_dir($path) ? $this->removeDir($path) : @unlink($path);
        }

        @rmdir($dir);
    }
}
