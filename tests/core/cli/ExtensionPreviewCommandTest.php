<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\ExtensionPreviewCommand;
use gestalt\Preview;

require_once __DIR__ . '/ExtensionCommandTestBase.php';
require_once __DIR__ . '/../../PreviewKeyHygiene.php';

/**
 * ext:preview — minting a design preview link is an operator act (DES-07,
 * Decision 0059's door: the CLI creates, sharing the URL is the operator's
 * choice; the panel has no part in it).
 *
 * The command signs; it never activates. The settings file staying absent
 * is the pin for that sentence.
 */
final class ExtensionPreviewCommandTest extends ExtensionCommandTestBase
{
    use \gestalt\tests\PreviewKeyHygiene;

    protected function setUp(): void
    {
        parent::setUp();
        $this->protectPreviewKey();
    }

    protected function tearDown(): void
    {
        // PreviewTest's contract: a test that minted a key hands it back.
        $this->restorePreviewKey();
        parent::tearDown();
    }

    /**
     * writeExtension + a real templates/ directory — templatesDir() is
     * inert when the declared directory is absent, and ext:preview gates
     * on the design surface, not the manifest text alone.
     *
     * @return string the package dir
     */
    private function writeDesignPackage(string $slug): string
    {
        $dir = $this->writeExtension($slug, ['templates' => 'templates']);
        mkdir($dir . '/templates', 0777, true);

        return $dir;
    }

    public function testTheCommandMintsAPreviewUrlForADesignPackage(): void
    {
        $this->writeDesignPackage('aurora');

        [$exit, $out] = $this->runCli(new ExtensionPreviewCommand($this->manager()), 'ext:preview', 'aurora');

        $this->assertSame(0, $exit);
        $this->assertMatchesRegularExpression(
            '/\?design_preview=aurora\.\d+\.[a-f0-9]{64}/',
            $out,
            'the printed URL carries the signed token in the wire parameter'
        );
        $this->assertStringContainsString('aurora', $out, 'the print names the previewed slug');
    }

    public function testANotInstalledSlugIsRefused(): void
    {
        [$exit, , $err] = $this->runCli(new ExtensionPreviewCommand($this->manager()), 'ext:preview', 'ghost');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not found', $err);
    }

    public function testANonDesignPackageIsRefused(): void
    {
        // The design-category rule: a package without a design surface has nothing to preview.
        $this->writeExtension('plainmod');

        [$exit, , $err] = $this->runCli(new ExtensionPreviewCommand($this->manager()), 'ext:preview', 'plainmod');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('design', $err);
    }

    public function testTheTtlOptionMovesTheExpiry(): void
    {
        $this->writeDesignPackage('aurora');

        [$exit, $out] = $this->runCli(new ExtensionPreviewCommand($this->manager()), 'ext:preview', 'aurora', '--ttl=7200');
        $this->assertSame(0, $exit);

        preg_match('/design_preview=[a-z0-9-]+\.(\d+)\./', $out, $m);
        $this->assertNotEmpty($m);
        $this->assertGreaterThanOrEqual(time() + 7100, (int) $m[1], '--ttl reaches the signed expiry');

        [$badExit, , $badErr] = $this->runCli(new ExtensionPreviewCommand($this->manager()), 'ext:preview', 'aurora', '--ttl=0');
        $this->assertSame(1, $badExit, 'a zero TTL would sign a dead link — refused, not silent');
        $this->assertStringContainsString('ttl', strtolower($badErr));
    }

    public function testTheDefaultTtlIsTheDraftTokensWindow(): void
    {
        $this->writeDesignPackage('aurora');

        [$exit, $out] = $this->runCli(new ExtensionPreviewCommand($this->manager()), 'ext:preview', 'aurora');
        $this->assertSame(0, $exit);

        preg_match('/design_preview=[a-z0-9-]+\.(\d+)\./', $out, $m);
        $this->assertLessThanOrEqual(time() + Preview::TTL + 5, (int) $m[1]);
        $this->assertGreaterThanOrEqual(time() + Preview::TTL - 5, (int) $m[1]);
    }

    public function testMintingNeverWritesExtensionState(): void
    {
        $this->writeDesignPackage('aurora');

        [$exit] = $this->runCli(new ExtensionPreviewCommand($this->manager()), 'ext:preview', 'aurora');
        $this->assertSame(0, $exit);

        $this->assertFileDoesNotExist(
            $this->extensionsDir . '/.settings.json',
            'the preview is a signature, not an activation (R4)'
        );
    }

    public function testThePathOptionHangsTheTokenOnAChosenRoute(): void
    {
        $this->writeDesignPackage('aurora');

        [$exit, $out] = $this->runCli(new ExtensionPreviewCommand($this->manager()), 'ext:preview', 'aurora', '--path=/news/');

        $this->assertSame(0, $exit);
        $this->assertMatchesRegularExpression('#/news/\?design_preview=aurora\.\d+\.[a-f0-9]{64}#', $out);
    }
}
