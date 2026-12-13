<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use PHPUnit\Framework\TestCase;

/**
 * Decision 0031 §5: the marketplace machinery is deleted, not left disabled.
 *
 * The old MarketplaceStaysDisabledTest asserted that the "not configured"
 * branch refused to answer — that branch is gone with the class that held it.
 * This is its successor: an absence tripwire. No marketplace class, endpoint,
 * config key or panel view exists, so there is no switch that could ever need
 * re-enabling. The local ZIP pipeline (ExtensionInstaller) is decision 0006's
 * one install path and must survive the deletion — both halves are asserted.
 */
final class MarketplaceStaysGoneTest extends TestCase
{
    public function testNoMarketplaceClassExists(): void
    {
        $this->assertFalse(
            class_exists('gestalt\extensions\ExtensionPlatform'),
            'the remote marketplace client is deleted, not disabled (decision 0031 §5)'
        );
        $this->assertFalse(
            class_exists('gestalt\extensions\Rating'),
            'marketplace ratings are deleted with the catalogue they rated'
        );
    }

    public function testNoMarketplaceFileExists(): void
    {
        $root = dirname(__DIR__, 3);
        $gone = [
            'core/extensions/extension-platform.php',
            'core/extensions/rating.php',
            'api/extensions/marketplace.php',
            'api/extensions/marketplace-show.php',
            'api/extensions/rating.php',
            'api/extensions/install.php',
            'panel/js/components/extensions.js',
        ];

        foreach ($gone as $file) {
            $this->assertFileDoesNotExist(
                $root . '/' . $file,
                $file . ' is deleted, not disabled (decision 0031 §5)'
            );
        }
    }

    public function testTheLocalZipPipelineSurvives(): void
    {
        $this->assertTrue(
            class_exists('gestalt\extensions\ExtensionInstaller'),
            'decision 0006 install path: the local ZIP pipeline must survive'
        );
        $this->assertTrue(method_exists('gestalt\extensions\ExtensionInstaller', 'installFromZip'));

        foreach (['search', 'getExtensionInfo', 'install', 'checkForExtensionUpdates', 'fetchJson', 'downloadZip'] as $remote) {
            $this->assertFalse(
                method_exists('gestalt\extensions\ExtensionInstaller', $remote),
                "the installer carries no remote method: {$remote}"
            );
        }
    }

    public function testNoMarketplaceConfigKeyIsShipped(): void
    {
        $example = strtolower((string) file_get_contents(dirname(__DIR__, 3) . '/site/config.example.php'));

        $this->assertStringNotContainsString('marketplace', $example);
        $this->assertStringNotContainsString('extension_platform', $example);
    }

    public function testThePanelCatalogCarriesNoMarketplaceKeyAndNoInstallPath(): void
    {
        $root = dirname(__DIR__, 3);
        $en = json_decode((string) file_get_contents($root . '/panel/translations/en.json'), true, 512, JSON_THROW_ON_ERROR);

        foreach (array_keys((array) $en) as $key) {
            $this->assertStringNotContainsString('marketplace', strtolower((string) $key));
        }

        // EXTUX-04 (Decision 0059): the install path left the panel with the
        // upload door — the catalog keeps no marketplace key AND no
        // install-path key; the operator channel (cli/gestalt ext:*) is the
        // install path now.
        foreach (['extension.upload_btn', 'extension.upload_confirm', 'extension.uploaded_installed', 'extension.upload_failed'] as $key) {
            $this->assertArrayNotHasKey($key, $en, "install-path label survived the reduction: {$key}");
        }

        // QUALITY-02 (2026-12-06) moved the /extensions view out of app.js to
        // panel/js/routes/extensions.js — the guard's subject is the panel's JS,
        // not one file, so the scan covers app.js and every route module. The
        // glob keeps this honest for the next module move too.
        $panelJs = (string) file_get_contents($root . '/panel/js/app.js');
        foreach (glob($root . '/panel/js/routes/*.js') ?: [] as $routeFile) {
            $panelJs .= "\n" . (string) file_get_contents($routeFile);
        }
        $this->assertStringNotContainsString('extension-upload-input', $panelJs, 'the panel must carry no upload transport');
        $this->assertStringNotContainsString('handleExtensionUpload', $panelJs);
        $this->assertStringNotContainsString('window.Extensions', $panelJs, 'the deleted marketplace component must stay deleted');
    }
}
