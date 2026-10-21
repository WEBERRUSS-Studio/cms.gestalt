<?php

declare(strict_types=1);

namespace gestalt\tests\core\plugins;

use gestalt\plugins\PluginPlatform;
use PHPUnit\Framework\TestCase;

/**
 * cms.gestalt operates no plugin marketplace (decision 0006, .agents/decisions/
 * 0006-*.md). The endpoints stay in the code, so the only thing standing between
 * an installation and a marketplace answer is the "not configured" branch — and
 * that branch used to invent content: PluginPlatform::search() returned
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
        $GLOBALS['config']['plugin_platform_url'] = '';

        $this->assertFalse((new PluginPlatform())->isEnabled());
    }

    public function testSearchRefusesInsteadOfInventingACatalogue(): void
    {
        $GLOBALS['config']['plugin_platform_url'] = '';

        $result = (new PluginPlatform())->search('seo');

        $this->assertFalse($result['success'], 'an unconfigured marketplace must not report success');
        $this->assertArrayNotHasKey('plugins', $result, 'no catalogue may be handed out');
        $this->assertSame('Plugin platform is not configured or disabled.', $result['error']);
    }

    public function testPluginInfoRefusesForANameTheDemoListUsedToKnow(): void
    {
        $GLOBALS['config']['plugin_platform_url'] = '';

        // "seo-optimizer" was a slug of the removed demo catalogue: it used to
        // resolve to a plausible-looking plugin with needs_update and all.
        $result = (new PluginPlatform())->getPluginInfo('seo-optimizer');

        $this->assertFalse($result['success']);
        $this->assertArrayNotHasKey('info', $result);
    }

    public function testTheDemoCatalogueIsGone(): void
    {
        $this->assertFalse(
            method_exists(PluginPlatform::class, 'getDemoPlugins'),
            'the demo catalogue has to be removed, not merely bypassed'
        );
    }
}
