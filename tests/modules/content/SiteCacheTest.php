<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Site;
use PHPUnit\Framework\TestCase;

/**
 * Site cache invalidation tests.
 *
 * The site caches are written per locale ("site:children:en", "site:pages:de"),
 * but clearCache() used to forget the bare key names only — so nothing was ever
 * invalidated and a page created, translated or deleted through the panel stayed
 * invisible (or kept its old title) until the cache TTL ran out. Found by the
 * E2E suite (tests/e2e/specs/20-pages.spec.js, handoff finding §3.9).
 */
class SiteCacheTest extends TestCase
{
    protected function tearDown(): void
    {
        cache()->flush();
        parent::tearDown();
    }

    public function testClearCacheForgetsLocaleScopedEntries(): void
    {
        foreach (['en', 'de'] as $locale) {
            cache()->setWithTags('site:children:' . $locale, [['slug' => 'home']], ['site']);
            cache()->setWithTags('site:pages:' . $locale, [['slug' => 'home']], ['site']);
        }

        Site::clearCache();

        foreach (['en', 'de'] as $locale) {
            $this->assertNull(
                cache()->get('site:children:' . $locale),
                'children cache of "' . $locale . '" must be invalidated'
            );
            $this->assertNull(
                cache()->get('site:pages:' . $locale),
                'pages cache of "' . $locale . '" must be invalidated'
            );
        }
    }

    public function testClearCacheStillForgetsTheUnsuffixedKeys(): void
    {
        cache()->set('site:children', [['slug' => 'home']]);
        cache()->set('site:pages', [['slug' => 'home']]);

        Site::clearCache();

        $this->assertNull(cache()->get('site:children'));
        $this->assertNull(cache()->get('site:pages'));
    }
}
