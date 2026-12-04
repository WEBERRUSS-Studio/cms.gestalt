<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\extensions\ExtensionInstaller;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The extension pipeline refuses a module package (decision 0031 §4): "the
 * runtime refuses a module where an extension is expected and the reverse".
 * The ZIP pipeline is extension-only; a package whose manifest is
 * module.json must be refused with a kind-specific message, never installed
 * as an extension.
 *
 * The private staging helpers are driven through reflection — the local PHP
 * has no ZipArchive, so no real ZIP is extracted here (the same reason the
 * upload endpoint test mocks installFromZip).
 */
class ExtensionInstallerKindTest extends TestCase
{
    private string $stagingDir;

    protected function setUp(): void
    {
        $this->stagingDir = sys_get_temp_dir() . '/gestalt-installer-kind-' . bin2hex(random_bytes(6));
        mkdir($this->stagingDir . '/nested', 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->stagingDir);
    }

    // ========================
    // Module manifest detection
    // ========================

    public function testRootModuleManifestIsDetected(): void
    {
        file_put_contents($this->stagingDir . '/module.json', '{}');

        $found = $this->call('findModuleManifestInStaging', [$this->stagingDir]);

        $this->assertSame($this->stagingDir . '/module.json', $found);
    }

    public function testNestedModuleManifestIsDetected(): void
    {
        file_put_contents($this->stagingDir . '/nested/module.json', '{}');

        $found = $this->call('findModuleManifestInStaging', [$this->stagingDir]);

        $this->assertSame($this->stagingDir . '/nested/module.json', $found);
    }

    public function testExtensionOnlyPackageIsNotAModule(): void
    {
        file_put_contents($this->stagingDir . '/extension.json', '{}');

        $this->assertNull($this->call('findModuleManifestInStaging', [$this->stagingDir]));
    }

    // ========================
    // The refusal itself
    // ========================

    public function testModulePackageIsRefusedWithKindSpecificError(): void
    {
        file_put_contents($this->stagingDir . '/module.json', '{}');

        $result = $this->call('missingManifestResult', [$this->stagingDir]);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('module.json', $result['error']);
    }

    public function testNestedModulePackageIsRefusedToo(): void
    {
        file_put_contents($this->stagingDir . '/nested/module.json', '{}');

        $result = $this->call('missingManifestResult', [$this->stagingDir]);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('module.json', $result['error']);
    }

    public function testPackageWithoutAnyManifestKeepsTheGenericError(): void
    {
        $result = $this->call('missingManifestResult', [$this->stagingDir]);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('extension.json', $result['error']);
        $this->assertStringNotContainsString('module', $result['error']);
    }

    // ========================
    // Helpers
    // ========================

    /**
     * @param array<int, mixed> $args
     */
    private function call(string $method, array $args): mixed
    {
        $reflection = new ReflectionMethod(ExtensionInstaller::class, $method);

        return $reflection->invoke(new ExtensionInstaller(), ...$args);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $entries = scandir($dir);
        if ($entries === false) {
            return;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
