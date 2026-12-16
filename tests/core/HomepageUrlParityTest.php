<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Discovery;
use gestalt\Locale;
use gestalt\Site;
use PHPUnit\Framework\TestCase;

/**
 * DES-12 (issue #524) — the homepage discovery seam.
 *
 * The audit measured the split (OUT-FS-5): the sitemap loc and the de
 * hreflang-alternate said /de; the page's canonical and its own hreflang
 * alternates said /de/. Crawlers string-match — the sitemap loc ≠ the page
 * canonical, and the hreflang cluster split across two URLs. Root: the
 * sitemap passes '' for the homepage, the head normalizes to '/', and
 * Locale::urlFor prepends the locale without normalizing.
 *
 * The recorded decision: normalization at ONE point — urlFor, '' → '/'
 * before the locale prefix. This test measures the acceptance: sitemap loc
 * == page canonical == every hreflang href, both locales, both doors.
 *
 * The head is rendered the way the template door renders it (the SeoHead-
 * FieldsTest harness): the scope variables the router injects, then the
 * component file itself — no copy of the component under test.
 */
final class HomepageUrlParityTest extends TestCase
{
    private const SERVER_KEYS = ['HTTP_HOST', 'HTTPS', 'REQUEST_URI', 'SCRIPT_NAME'];

    /** @var array<string,string> */
    private array $serverBefore = [];

    /** @var array<string,mixed>|null the Locale config before the test set it */
    private ?array $localeConfigBefore = null;

    protected function setUp(): void
    {
        require_once BASE_PATH . '/cli/bootstrap.php';

        // The locale door: two locales, en the default — the shape the audit
        // measured (the de homepage is the prefixed side of the seam).
        $prop = new \ReflectionProperty(Locale::class, 'config');
        $this->localeConfigBefore = $prop->getValue(null);
        Locale::init(['available_locales' => ['en', 'de'], 'default_locale' => 'en']);

        foreach (self::SERVER_KEYS as $key) {
            $this->serverBefore[$key] = isset($_SERVER[$key]) ? (string) $_SERVER[$key] : '';
        }
        $_SERVER['HTTP_HOST'] = 'example.test';
        unset($_SERVER['HTTPS']);
        $_SERVER['SCRIPT_NAME'] = '/index.php';
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(Locale::class, 'config'))->setValue(null, $this->localeConfigBefore);

        foreach (self::SERVER_KEYS as $key) {
            if ($this->serverBefore[$key] === '' && !isset($_SERVER[$key])) {
                continue;
            }
            if ($this->serverBefore[$key] === '') {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $this->serverBefore[$key];
            }
        }
    }

    public function testTheHomepageAgreesAcrossBothDoors(): void
    {
        // The sitemap door — the provider's home shape: the first content
        // directory rides as path '' (content-domain-provider.php).
        $sitemap = Discovery::sitemapUrlset(
            [['path' => '', 'lastmod' => null]],
            ['en', 'de'],
            'en'
        );

        // The head door — home rendered in both locales.
        $headEn = $this->renderHead('en', '/');
        $headDe = $this->renderHead('de', '/de/');

        // The sitemap's home blocks: one per locale. The de block is the one
        // whose loc carries the prefix (Locale::urlFor's rule — the default
        // locale rides bare); the en block is the root.
        $blocks = $this->sitemapBlocks($sitemap);
        $this->assertCount(2, $blocks, 'one block per locale');
        $enBlock = null;
        $deBlock = null;
        foreach ($blocks as $block) {
            if ($this->blockLoc($block) === 'http://example.test/') {
                $enBlock = $block;
            } else {
                $deBlock = $block;
            }
        }
        $this->assertNotNull($enBlock, 'the sitemap carries the en home');
        $this->assertNotNull($deBlock, 'the sitemap carries the de home');

        // The acceptance, per locale: sitemap loc == page canonical == every
        // hreflang href, across both doors.
        $this->assertSame(
            'http://example.test/',
            $this->blockLoc($enBlock),
            'the en home: the sitemap loc is the root'
        );
        $this->assertSame(
            $this->blockLoc($enBlock),
            $this->headCanonical($headEn),
            'the en home: sitemap loc == canonical'
        );
        $this->assertSame(
            'http://example.test/de/',
            $this->blockLoc($deBlock),
            'the de home: the sitemap loc is the prefixed root'
        );
        $this->assertSame(
            $this->blockLoc($deBlock),
            $this->headCanonical($headDe),
            'the de home: sitemap loc == canonical'
        );

        // Every hreflang href agrees across the doors, both locales.
        foreach (['en', 'de'] as $lang) {
            $this->assertSame(
                $this->blockHreflang($enBlock, $lang),
                $this->headHreflang($headEn, $lang),
                "the en home: the {$lang} hreflang agrees"
            );
            $this->assertSame(
                $this->blockHreflang($deBlock, $lang),
                $this->headHreflang($headDe, $lang),
                "the de home: the {$lang} hreflang agrees"
            );
            $this->assertSame(
                $this->headHreflang($headEn, $lang),
                $this->headHreflang($headDe, $lang),
                "the {$lang} hreflang names the same URL from both pages"
            );
        }

        // x-default: both doors point at the default locale's root.
        $this->assertSame(
            'http://example.test/',
            $this->blockHreflang($deBlock, 'x-default'),
            'the sitemap x-default is the default root'
        );
        $this->assertSame(
            'http://example.test/',
            $this->headHreflang($headDe, 'x-default'),
            'the head x-default is the default root'
        );
    }

    /**
     * Render the shipped head component with the router's scope shape —
     * the component under test is the shipped file, never a copy.
     */
    private function renderHead(string $locale, string $requestUri): string
    {
        $site = new Site();
        $collection = null;
        $entry = null;
        $page = null;

        $_SERVER['REQUEST_URI'] = $requestUri;

        ob_start();
        require BASE_PATH . '/extensions/default-design/components/head.php';

        return (string) ob_get_clean();
    }

    /** @return list<string> the <url> block bodies */
    private function sitemapBlocks(string $xml): array
    {
        preg_match_all('#<url>\s*(.*?)\s*</url>#s', $xml, $matches);

        return $matches[1] ?? [];
    }

    private function blockLoc(string $block): string
    {
        $this->assertSame(1, preg_match('#<loc>(.*?)</loc>#', $block, $m), 'the block carries a loc');

        return $m[1];
    }

    private function blockHreflang(string $block, string $lang): string
    {
        $this->assertSame(
            1,
            preg_match(
                '#<xhtml:link rel="alternate" hreflang="' . preg_quote($lang, '#') . '" href="(.*?)"#',
                $block,
                $m
            ),
            "the block carries the {$lang} alternate"
        );

        return $m[1];
    }

    private function headCanonical(string $html): string
    {
        $this->assertSame(
            1,
            preg_match('#<link rel="canonical" href="(.*?)">#', $html, $m),
            'the head carries a canonical'
        );

        return $m[1];
    }

    private function headHreflang(string $html, string $lang): string
    {
        $this->assertSame(
            1,
            preg_match(
                '#<link rel="alternate" hreflang="' . preg_quote($lang, '#') . '" href="(.*?)"#',
                $html,
                $m
            ),
            "the head carries the {$lang} alternate"
        );

        return $m[1];
    }
}
