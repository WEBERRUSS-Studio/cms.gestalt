<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - the discovery path (DES-09)
 *
 * The recorded posture: robots.txt, sitemap.xml and the per-collection Atom
 * feed are ROUTER endpoints — runtime routes, not build-time files. The live
 * tree is a flat-file tree with no build step; a build-time sitemap would
 * rot the moment content moves, and a flat file named sitemap.xml in the
 * document root would shadow the router's own answer forever. The site opts
 * out per install through the config toggles (`seo.sitemap`, `seo.feed`,
 * `seo.sitemapPageSize`); robots itself is never the opt-out — it is the
 * door that tells every crawler where the doors are.
 *
 * The builders are pure: they serialise what the provider answers (the
 * contract's sitemapUrls()/feedItems() — the module keeps the protected-
 * content posture, a draft never rides) and what Locale knows (the prefix
 * rule DES-08 decided for hreflang — Locale::urlFor, absolute hrefs through
 * absolute_url). Escaping is the serializer's job: every content string
 * rides through e() — a feed excerpt is content, and content never becomes
 * markup.
 */
class Discovery
{
    private const GENERATION_KEY = 'discovery:generation';
    private const CACHE_TTL = 3600;

    /**
     * The discovery router (DES-09): robots.txt, sitemap.xml with its
     * bounded pages, and the per-collection Atom feed.
     *
     * null is not an error — it is "not a discovery path", "opted out", or
     * "unknown collection/page", and the frontend's own 404 answers. The
     * bodies are cacheable (the config toggles and the content state are the
     * cache's dimensions; content writes invalidate the discovery generation
     * at the library seams). The toggle door is the site config, read at call
     * time — the same door `site.description` rides.
     */
    public static function route(string $path, ?ContentProvider $provider): ?Response
    {
        if ($path === '/robots.txt') {
            return self::routeRobots($provider);
        }
        if (preg_match('#^/sitemap(?:-(\d+))?\.xml$#', $path, $m) === 1) {
            return self::routeSitemap($provider, (string) ($m[1] ?? ''));
        }
        if (preg_match('#^/([^/]+)/feed\.xml$#', $path, $m) === 1) {
            return self::routeFeed($provider, $m[1]);
        }

        return null;
    }

    /**
     * robots.txt: the door that always answers — even a broken install (no
     * provider) gets its disallows; the Sitemap: line rides only a healthy,
     * opted-in install.
     */
    private static function routeRobots(?ContentProvider $provider): Response
    {
        $sitemapOn = $provider !== null && (bool) $provider->site()->option('seo.sitemap', true);
        $sitemapUrl = $sitemapOn ? absolute_url('/sitemap.xml') : '';
        $body = self::rememberBody(
            'discovery:robots:' . ($sitemapOn ? 'on' : 'off'),
            static fn (): string => self::robots($sitemapOn, $sitemapUrl)
        );

        return new Response((string) $body, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /**
     * sitemap.xml (the index or the single page) and its bounded pages
     * sitemap-1.xml …; opted out or unknown page → null, the frontend 404s.
     */
    private static function routeSitemap(?ContentProvider $provider, string $page): ?Response
    {
        if ($provider === null || !$provider->site()->option('seo.sitemap', true)) {
            return null;
        }
        $pageSize = max(1, (int) $provider->site()->option('seo.sitemapPageSize', 1000));
        $urls = $provider->sitemapUrls();
        $locales = Locale::available();
        $default = Locale::default();
        $pageCount = (int) ceil(count($urls) / $pageSize);

        if ($page === '') {
            $body = $pageCount <= 1
                ? self::rememberBody(
                    'discovery:sitemap:main:' . $pageSize,
                    static fn (): string => self::sitemapUrlset($urls, $locales, $default)
                )
                : self::rememberBody(
                    'discovery:sitemap:index:' . $pageSize . ':' . $pageCount,
                    static fn (): string => self::sitemapIndex($pageCount)
                );
        } else {
            $n = (int) $page;
            if ($n < 1 || $n > $pageCount) {
                return null;
            }
            $slice = array_slice($urls, ($n - 1) * $pageSize, $pageSize);
            $body = self::rememberBody(
                'discovery:sitemap:p' . $n . ':' . $pageSize,
                static fn (): string => self::sitemapUrlset($slice, $locales, $default)
            );
        }

        return new Response((string) $body, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    /**
     * One collection's Atom feed; opted out, no provider or an unknown
     * collection → null, the frontend 404s.
     */
    private static function routeFeed(?ContentProvider $provider, string $collectionSlug): ?Response
    {
        if ($provider === null || !$provider->site()->option('seo.feed', true)) {
            return null;
        }
        $collection = $provider->collectionByName($collectionSlug);
        if ($collection === null || !$collection->exists()) {
            return null;
        }

        $locale = Locale::current();
        $slug = $collection->slug();
        $siteTitle = (string) $provider->site()->option('site.title', 'My Website');
        $feedUrl = absolute_url(Locale::urlFor('/' . $slug . '/feed.xml', $locale));
        $items = [];
        foreach ($provider->feedItems($slug, $locale) as $item) {
            $items[] = [
                'title' => $item['title'],
                'link' => absolute_url(Locale::urlFor('/' . $slug . '/' . $item['slug'], $locale)),
                'date' => $item['date'],
                'excerpt' => $item['excerpt'],
            ];
        }
        // DES-15 (issue #538): the reader sees the name the site shows. The
        // title reads the collection's display name through the model's own
        // door — name() IS the acceptance rule (display name, capitalized
        // slug only when no name exists); the seam stops re-implementing the
        // fallback. The cache shape is untouched: the title is woven at
        // generation, like the entries.
        $feedTitle = $collection->name() . ' — ' . $siteTitle;
        $body = self::rememberBody(
            'discovery:feed:' . $slug . ':' . $locale,
            static fn (): string => self::feed($feedTitle, $feedUrl, $siteTitle, $items)
        );

        return new Response((string) $body, 200, ['Content-Type' => 'application/atom+xml; charset=utf-8']);
    }

    /**
     * Invalidate every discovery body without enumerating its dynamic keys.
     *
     * Each write advances a random generation. A body only answers while its
     * generation is current; legacy plain-string bodies and bodies warmed
     * before a write therefore miss instead of surviving until TTL expiry.
     * The generation write is atomic, so a concurrent warm cannot become
     * current after this invalidation.
     */
    public static function clearCache(): void
    {
        cache()->set(self::GENERATION_KEY, bin2hex(random_bytes(16)));
    }

    /**
     * Read or write one discovery body without changing its established key.
     *
     * @param callable(): string $callback
     */
    private static function rememberBody(string $key, callable $callback): string
    {
        $generation = cache()->get(self::GENERATION_KEY);
        if (!is_string($generation) || $generation === '') {
            $generation = bin2hex(random_bytes(16));
            cache()->set(self::GENERATION_KEY, $generation);
        }

        $cached = cache()->get($key);
        if (
            is_array($cached)
            && isset($cached['generation'], $cached['body'])
            && is_string($cached['generation'])
            && is_string($cached['body'])
            && hash_equals($generation, $cached['generation'])
        ) {
            return $cached['body'];
        }

        $body = (string) $callback();
        cache()->set($key, [
            'generation' => $generation,
            'body' => $body,
        ], self::CACHE_TTL);
        return $body;
    }

    /**
     * The crawl refusals every install shares: the panel is no crawl surface
     * and the API is not for crawlers. The preview-link pattern needs no
     * line — its noindex posture is header-borne (DES-07's guard), stronger
     * than any Disallow.
     */
    public const CRAWL_DISALLOWALS = ['/panel/', '/api/'];

    /**
     * robots.txt: allow everything but the refusals, and name the sitemap
     * while the sitemap toggle is on.
     */
    public static function robots(bool $sitemapOn, string $sitemapUrl): string
    {
        $lines = ['User-agent: *', 'Allow: /'];
        foreach (self::CRAWL_DISALLOWALS as $disallow) {
            $lines[] = 'Disallow: ' . $disallow;
        }
        if ($sitemapOn && $sitemapUrl !== '') {
            $lines[] = 'Sitemap: ' . $sitemapUrl;
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * One sitemap page: every base URL × every available locale, each with
     * the hreflang alternates DES-08 decided — absolute, the Locale::urlFor
     * prefix rule, x-default to the default locale. The locale-prefixed
     * answer resolves through the router's own locale fallback, so an
     * alternate never names a dead URL.
     *
     * @param list<array{path: string, lastmod: int|null}> $urls
     * @param list<string> $locales
     */
    public static function sitemapUrlset(array $urls, array $locales, string $defaultLocale): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'
            . ' xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";

        foreach ($urls as $url) {
            foreach ($locales as $locale) {
                $xml .= "  <url>\n";
                $xml .= '    <loc>' . e(absolute_url(Locale::urlFor($url['path'], $locale))) . "</loc>\n";
                if (!empty($url['lastmod'])) {
                    $xml .= '    <lastmod>' . gmdate('Y-m-d', (int) $url['lastmod']) . "</lastmod>\n";
                }
                foreach ($locales as $alternate) {
                    $xml .= '    <xhtml:link rel="alternate" hreflang="' . e($alternate) . '"'
                        . ' href="' . e(absolute_url(Locale::urlFor($url['path'], $alternate))) . "\"/>\n";
                }
                $xml .= '    <xhtml:link rel="alternate" hreflang="x-default"'
                    . ' href="' . e(absolute_url(Locale::urlFor($url['path'], $defaultLocale))) . "\"/>\n";
                $xml .= "  </url>\n";
            }
        }

        $xml .= "</urlset>\n";

        return $xml;
    }

    /**
     * The bounded sitemap: over the page size, sitemap.xml becomes the index
     * and the pages ride sitemap-1.xml … (QUALITY-74's second bound,
     * aligned — the page size is the install's own toggle).
     */
    public static function sitemapIndex(int $pageCount): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        for ($page = 1; $page <= $pageCount; $page++) {
            $xml .= "  <sitemap>\n";
            $xml .= '    <loc>' . e(absolute_url('/sitemap-' . $page . '.xml')) . "</loc>\n";
            $xml .= "  </sitemap>\n";
        }
        $xml .= "</sitemapindex>\n";

        return $xml;
    }

    /**
     * One collection's Atom feed. Every item string rides through e() — the
     * excerpt is content, never markup. The feed's <updated> is the newest
     * item's date (ISO 8601 strings compare as strings); an empty feed still
     * answers, a subscription needs the door even when the collection is
     * quiet.
     *
     * @param list<array{title: string, link: string, date: string, excerpt: string}> $items
     */
    public static function feed(string $title, string $url, string $author, array $items): string
    {
        $newest = '';
        foreach ($items as $item) {
            if ($item['date'] > $newest) {
                $newest = $item['date'];
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<feed xmlns="http://www.w3.org/2005/Atom">' . "\n";
        $xml .= '  <title>' . e($title) . "</title>\n";
        $xml .= '  <link href="' . e($url) . "\"/>\n";
        $xml .= '  <link rel="self" href="' . e($url) . "\"/>\n";
        $xml .= '  <id>' . e($url) . "</id>\n";
        $xml .= '  <updated>' . e($newest !== '' ? $newest : gmdate('c')) . "</updated>\n";
        $xml .= '  <author><name>' . e($author) . "</name></author>\n";

        foreach ($items as $item) {
            $xml .= "  <entry>\n";
            $xml .= '    <title>' . e($item['title']) . "</title>\n";
            $xml .= '    <link href="' . e($item['link']) . "\"/>\n";
            $xml .= '    <id>' . e($item['link']) . "</id>\n";
            if ($item['date'] !== '') {
                $xml .= '    <published>' . e($item['date']) . "</published>\n";
                $xml .= '    <updated>' . e($item['date']) . "</updated>\n";
            }
            $xml .= '    <summary type="html">' . e($item['excerpt']) . "</summary>\n";
            $xml .= "  </entry>\n";
        }

        $xml .= "</feed>\n";

        return $xml;
    }
}