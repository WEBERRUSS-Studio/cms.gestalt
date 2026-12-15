<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Collection;
use gestalt\Locale;
use gestalt\Site;
use PHPUnit\Framework\TestCase;
use gestalt\tests\Support\SiteConfigFixture;

/**
 * DES-08 — the SEO field groups reach the head, or they are deleted.
 *
 * The decision, named in the row: WIRE. The groups (site/fields/seo.yml,
 * social.yml, author.yml) are advertised in the designer guide and pulled
 * into blueprints, but no shipped template read them — the operator filled
 * SEO fields and none of it reached the output (assessment N10, measured:
 * zero template reads). The head now reads what the panel writes:
 *
 *  - seo_title → <title> and og:title, falling back to the old values;
 *  - seo_description → meta description and og:description, same fallback;
 *  - seo_image → og:image + twitter:* (portable references made absolute);
 *  - an ABSOLUTE self-referencing canonical (the duplicate-content guard
 *    the locale prefixes need);
 *  - hreflang self-referencing and absolute (Google expects the page to
 *    list itself; url() is root-relative);
 *  - an EMPTY description omits the tag — no empty-tag noise.
 *
 * The head is rendered the way the template door renders it: the scope
 * variables the router injects (site/collection/entry/page/locale), then
 * the component file itself — no copy of the component under test.
 */
final class SeoHeadFieldsTest extends TestCase
{
    private string $collectionName = '';

    /** @var array<string,mixed>|null the Locale config before the test set it */
    private ?array $localeConfigBefore = null;

    /** @var string|null the site config's bytes before the test rewrote it */
    private ?string $configBefore = null;

    /** @var array<string,string> the $_SERVER keys the test owns */
    private array $serverBefore = [];

    private const SERVER_KEYS = ['HTTP_HOST', 'HTTPS', 'REQUEST_URI', 'SCRIPT_NAME'];

    protected function setUp(): void
    {
        require_once BASE_PATH . '/cli/bootstrap.php';

        // The locale door: two locales so the hreflang loop has something to
        // say; restored from the private static after (one door, one source).
        $prop = new \ReflectionProperty(Locale::class, 'config');
        $this->localeConfigBefore = $prop->getValue(null);
        Locale::init(['available_locales' => ['en', 'de'], 'default_locale' => 'en']);

        // The request shape the head reads (host, scheme, route).
        foreach (self::SERVER_KEYS as $key) {
            $this->serverBefore[$key] = isset($_SERVER[$key]) ? (string) $_SERVER[$key] : '';
        }
        $_SERVER['HTTP_HOST'] = 'example.test';
        unset($_SERVER['HTTPS']);
        $_SERVER['REQUEST_URI'] = '/en/ranked';
        $_SERVER['SCRIPT_NAME'] = '/index.php';

        // The site config: captured, then a shape the empty-description pin needs.
        $this->configBefore = is_file(SITE_CONFIG_FILE) ? (string) file_get_contents(SITE_CONFIG_FILE) : null;

        // A collection with one entry carrying the SEO groups' fields.
        $this->collectionName = 'des08-' . substr(md5((string) mt_rand()), 0, 6);
        $dir = CONTENT_DIR . '/collections/' . $this->collectionName;
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/_config.yml', "name: {$this->collectionName}\n");
        Collection::clearCache($this->collectionName);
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

        if ($this->configBefore !== null) {
            file_put_contents(SITE_CONFIG_FILE, $this->configBefore);
        }

        exec('rm -rf ' . escapeshellarg(CONTENT_DIR . '/collections/' . $this->collectionName));
        Collection::clearCache($this->collectionName);
        \gestalt\Cache::instance()->forget('collections:list');
    }

    private function writeEntry(string $slug, array $fields): void
    {
        $lines = ['---', 'title: ' . ($fields['title'] ?? ucfirst($slug))];
        foreach ($fields as $key => $value) {
            if ($key === 'title') {
                continue;
            }
            $lines[] = $key . ': ' . $value;
        }
        $lines[] = '---';
        $lines[] = '';
        $lines[] = 'Body.';
        file_put_contents(
            CONTENT_DIR . '/collections/' . $this->collectionName . '/' . $slug . '.md',
            implode("\n", $lines) . "\n"
        );
        Collection::clearCache($this->collectionName);
    }

    /**
     * Render the shipped head component with the router's scope shape —
     * the component under test is the shipped file, never a copy.
     */
    private function renderHead(bool $withEntry = true): string
    {
        $site = new Site();
        $collection = null;
        $entry = null;
        if ($withEntry) {
            foreach (Collection::all() as $col) {
                if ($col->name() === $this->collectionName) {
                    $collection = $col;
                    break;
                }
            }
            $this->assertNotNull($collection, 'the test collection must be discoverable');
            $entry = $collection->getEntries()->findBySlug('ranked');
            $this->assertNotNull($entry, 'the ranked entry must be discoverable');
        }

        $page = null;
        $locale = 'en';

        ob_start();
        require BASE_PATH . '/extensions/default-design/components/head.php';

        return (string) ob_get_clean();
    }

    public function testSeoFieldsReachTheTitleDescriptionAndOpenGraph(): void
    {
        // Red first on main: the fields were filled in the panel and read by
        // no template — zero hits, measured by the assessment.
        $this->writeEntry('ranked', [
            'title' => 'Plain Title',
            'seo_title' => 'Ranked Title',
            'seo_description' => 'Ranked description',
            'seo_image' => '/uploads/seo/cover.jpg',
        ]);

        $html = $this->renderHead();

        $this->assertStringContainsString('<title>Ranked Title', $html,
            'seo_title rides the <title>, falling back to the old value when unset');
        $this->assertStringContainsString('<meta property="og:title" content="Ranked Title — ', $html,
            'og:title carries the same title the <title> carries');
        $this->assertStringContainsString('<meta name="description" content="Ranked description">', $html);
        $this->assertStringContainsString('<meta property="og:description" content="Ranked description">', $html);
        // The portable reference made ABSOLUTE — og:image must be crawlable.
        $this->assertStringContainsString(
            '<meta property="og:image" content="http://example.test/uploads/seo/cover.jpg">',
            $html
        );
        $this->assertStringContainsString(
            '<meta name="twitter:image" content="http://example.test/uploads/seo/cover.jpg">',
            $html
        );
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html,
            'an image upgrades the card shape');
    }

    public function testUnsetSeoFieldsKeepTheOldFallbacksWithoutEmptyNoise(): void
    {
        $this->writeEntry('ranked', ['title' => 'Plain Title']);

        $html = $this->renderHead();

        // The old fallbacks stand UNCHANGED: the entry door's title was the
        // collection name on main (the head never read the entry title) —
        // the row wires the SEO fields, it changes no fallback.
        $this->assertStringContainsString('<title>' . $this->collectionName, $html);
        $this->assertStringContainsString('<meta property="og:title" content="' . $this->collectionName, $html,
            'og:title falls back to the old title value — the tag rides, filled');
        // No image set: no empty og:/twitter: tags.
        $this->assertStringNotContainsString('og:image', $html);
        $this->assertStringNotContainsString('twitter:image', $html);
        $this->assertStringNotContainsString('twitter:card', $html);
    }

    public function testTheCanonicalIsAbsoluteAndSelfReferencing(): void
    {
        $this->writeEntry('ranked', ['title' => 'Plain Title']);
        $_SERVER['REQUEST_URI'] = '/en/ranked';

        $html = $this->renderHead();

        // The duplicate-content guard the locale prefixes need: absolute,
        // carrying the current locale's own URL (Locale::urlFor's rule —
        // the default locale rides without a prefix).
        $this->assertStringContainsString(
            '<link rel="canonical" href="http://example.test/ranked">',
            $html
        );
    }

    public function testHreflangIsSelfReferencingAndAbsolute(): void
    {
        $this->writeEntry('ranked', ['title' => 'Plain Title']);
        $_SERVER['REQUEST_URI'] = '/en/ranked';

        $html = $this->renderHead();

        // Google expects the page to list ITSELF: the active locale rides
        // (main's loop skipped it), every href absolute. The prefix rule is
        // Locale::urlFor's: the default locale carries NO prefix.
        $this->assertStringContainsString(
            '<link rel="alternate" hreflang="en" href="http://example.test/ranked">',
            $html
        );
        $this->assertStringContainsString(
            '<link rel="alternate" hreflang="de" href="http://example.test/de/ranked">',
            $html
        );
        $this->assertStringContainsString(
            '<link rel="alternate" hreflang="x-default" href="http://example.test/ranked">',
            $html
        );
    }

    public function testAnEmptySiteDescriptionOmitsTheMetaDescriptionTag(): void
    {
        // The acceptance's second half: the starter ships no description —
        // so the head must OMIT the empty tag, not emit noise.
        SiteConfigFixture::write(SITE_CONFIG_FILE, [], ['site' => ['description' => '']]);

        $html = $this->renderHead(false); // the site/landing door: no collection, no entry

        $this->assertStringNotContainsString('<meta name="description"', $html,
            'an empty description omits the tag — no empty meta noise');
    }

    public function testAFilledSiteDescriptionStillRides(): void
    {
        SiteConfigFixture::write(SITE_CONFIG_FILE, [], ['site' => ['description' => 'The site description.']]);

        $html = $this->renderHead(false);

        $this->assertStringContainsString('<meta name="description" content="The site description.">', $html,
            'the configured description still rides the tag');
    }
}
