<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\extensions\ExtensionPlatform;
use PHPUnit\Framework\TestCase;

/**
 * cms.gestalt operates no extension marketplace (decision 0006, .agents/decisions/
 * 0006-*.md). The endpoints stay in the code, so the only thing standing between
 * an installation and a marketplace answer is the "not configured" branch — and
 * that branch used to invent content: ExtensionPlatform::search() returned
 * success: true with a fabricated catalogue ("SEO Optimizer", "Advanced Forms")
 * whenever no URL was configured, which reads exactly like a store that exists.
 */
final class MarketplaceStaysDisabledTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $savedConfig = [];

    protected function setUp(): void
    {
        $this->savedConfig = $GLOBALS['config'] ?? [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['config'] = $this->savedConfig;
    }

    public function testAnUnconfiguredMarketplaceIsDisabled(): void
    {
        $GLOBALS['config']['extension_platform_url'] = '';

        $this->assertFalse((new ExtensionPlatform())->isEnabled());
    }

    public function testSearchRefusesInsteadOfInventingACatalogue(): void
    {
        $GLOBALS['config']['extension_platform_url'] = '';

        $result = (new ExtensionPlatform())->search('seo');

        $this->assertFalse($result['success'], 'an unconfigured marketplace must not report success');
        $this->assertArrayNotHasKey('extensions', $result, 'no catalogue may be handed out');
        $this->assertSame('Extension platform is not configured or disabled.', $result['error']);
    }

    public function testExtensionInfoRefusesForANameTheDemoListUsedToKnow(): void
    {
        $GLOBALS['config']['extension_platform_url'] = '';

        // "seo-optimizer" was a slug of the removed demo catalogue: it used to
        // resolve to a plausible-looking extension with needs_update and all.
        $result = (new ExtensionPlatform())->getExtensionInfo('seo-optimizer');

        $this->assertFalse($result['success']);
        $this->assertArrayNotHasKey('info', $result);
    }

    public function testTheDemoCatalogueIsGone(): void
    {
        $this->assertFalse(
            method_exists(ExtensionPlatform::class, 'getDemoExtensions'),
            'the demo catalogue has to be removed, not merely bypassed'
        );
    }
}
