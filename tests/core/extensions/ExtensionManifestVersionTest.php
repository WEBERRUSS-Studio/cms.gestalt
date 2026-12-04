<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\Extension;
use PHPUnit\Framework\TestCase;

/**
 * Extension compatibility gate — the minimum-version manifest field (audit
 * P3-4, 2026-09-22). The name had drifted across three spellings between
 * the runtime gate, the install-time validator and the manifests.
 * `gestalt_min_version` is canonical (the one ManifestValidator enforces);
 * `minimum_cms_version` stays honoured as a legacy alias and the canonical
 * key wins when both are present.
 */
final class ExtensionManifestVersionTest extends TestCase
{
    /**
     * @param array<string, mixed> $manifest
     */
    private function extension(array $manifest): Extension
    {
        return new Extension('test-extension', '/tmp/test-extension', $manifest);
    }

    public function testCanonicalFieldIsTheRuntimeGateSource(): void
    {
        $this->assertSame('1.2.0', $this->extension(['gestalt_min_version' => '1.2.0'])->minimumCmsVersion());
    }

    public function testLegacyAliasStillHonouredWhenCanonicalIsAbsent(): void
    {
        $this->assertSame('1.1.0', $this->extension(['minimum_cms_version' => '1.1.0'])->minimumCmsVersion());
    }

    public function testCanonicalWinsOverLegacyAlias(): void
    {
        $extension = $this->extension(['gestalt_min_version' => '1.2.0', 'minimum_cms_version' => '1.0.0']);

        $this->assertSame('1.2.0', $extension->minimumCmsVersion());
    }

    public function testAbsentFieldsFallBackToBaseline(): void
    {
        $this->assertSame('0.1.0', $this->extension([])->minimumCmsVersion());
    }

    public function testIsCompatibleUsesTheCanonicalField(): void
    {
        // tests/bootstrap.php defines GESTALT_VERSION for the whole run, so this
        // exercises the same path production takes — not the fallback branch.
        $current = $this->extension(['gestalt_min_version' => \GESTALT_VERSION]);
        $future = $this->extension(['gestalt_min_version' => '99.0.0']);

        $this->assertTrue($current->isCompatible(), 'a extension asking for exactly this release is compatible');
        $this->assertFalse($future->isCompatible(), 'a extension from the future is not');
    }

    public function testBundledHelloWorldManifestUsesTheCanonicalField(): void
    {
        $manifest = json_decode((string) file_get_contents(BASE_PATH . '/extensions/hello-world/extension.json'), true);

        $this->assertIsArray($manifest);
        $this->assertArrayHasKey('gestalt_min_version', $manifest);
        $this->assertArrayNotHasKey('minimum_cms_version', $manifest);
        $this->assertArrayNotHasKey('min_version', $manifest);
    }
}
