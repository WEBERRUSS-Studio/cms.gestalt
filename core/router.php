<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - router
 *
 * Handles URL routing and request dispatching.
 */

class Router
{
    /**
     * QUALITY-76 / Decision 0088 — the page answer's freshness posture.
     * Shared caches hold the answer for the TTL; browsers revalidate every
     * time (the 304 is the cheap half); the content-identity validator makes
     * revalidation correct — an edit changes the hash, the next revalidation
     * answers 200 with the fresh body.
     */
    private const PAGE_CACHE_CONTROL = 'public, s-maxage=60, max-age=0, must-revalidate';

    /** The floor every non-page frontend answer keeps (errors, previews, discovery). */
    private const NO_STORE_CACHE_CONTROL = 'no-store, no-cache, must-revalidate';

    protected Request $request;

    public function __construct(?Request $request = null)
    {
        $this->request = $request ?? Request::create();
    }

    /**
     * The content provider for this request (PILLAR-08 Group B).
     *
     * The router reaches collection/page/site objects through the contract
     * instead of naming them (decision 0031 §2: Core knows the shape, never
     * the name). It reads the shared registry, which memoizes the resolution —
     * one discovery pass per request, and no second cache here to fall out of
     * step with it (the review found three provider caches: registry, router,
     * renderer).
     *
     * A null answer is not a degraded request, it is a broken installation:
     * routeFrontend() turns it into a 503 rather than serving the ordinary 404
     * of a healthy site.
     */
    private function contentProvider(): ?ContentProvider
    {
        return ModuleRegistry::instance()->contentProvider();
    }

    public function dispatch(): Response
    {
        $path = $this->request->path();

        // Normalize: remove trailing slash (except root)
        if (strlen($path) > 1) {
            $path = rtrim($path, '/');
        }

        // Detect and set locale from URL, session, browser, or default
        $locale = Locale::detect();
        Locale::set($locale);
        Translator::load($locale);

        // Strip locale prefix from URI for routing
        $path = Locale::stripFromUrl($path);

        // API requests
        if (strpos($path, '/api/') === 0 || $path === '/api') {
            return $this->routeApi($path);
        }

        // Panel (Admin SPA)
        if (strpos($path, '/panel') === 0) {
            return $this->routePanel($path);
        }

        // Frontend pages. The design preview (DES-07) is frontend state
        // only — the API and the panel never preview. The token parameter
        // is read at the one door that verifies it; a bad token is simply
        // no preview.
        DesignPreview::begin(is_string($_GET['design_preview'] ?? null) ? $_GET['design_preview'] : null);

        // The discovery path (DES-09) answers before the frontend: robots.txt,
        // sitemap.xml (+ its bounded pages) and the per-collection Atom feed.
        // null is "not a discovery path" — or an opted-out resource — and the
        // frontend's own 404 answers. The preview guard below covers every
        // answer, the discovery answers included.
        $response = Discovery::route($path, $this->contentProvider()) ?? $this->routeFrontend($path);

        // Guard two of the four (DES-07): a preview response must never be
        // indexed — the protected-media header precedent, on every preview
        // answer including a 404 under preview.
        if (DesignPreview::active()) {
            $response = $response->withHeader('X-Robots-Tag', 'noindex, nosnippet, noarchive, noimageindex');
        }

        return $this->frontendCacheFloor($response);
    }

    /**
     * QUALITY-76 / Decision 0088 — the frontend cache floor.
     *
     * Every frontend answer declares its cache posture: the frontend entry
     * emits no floor (the router owns the story), so an answer without a
     * Cache-Control of its own takes the no-store floor here — errors,
     * discovery answers, collection and entry pages. The page answer carries
     * its cacheable posture from the page branch; the preview answer carries
     * no-store from its branch. No answer is silent, and no answer carries a
     * duplicate.
     */
    private function frontendCacheFloor(Response $response): Response
    {
        if (!$response->hasHeader('Cache-Control')) {
            return $response->withHeader('Cache-Control', self::NO_STORE_CACHE_CONTROL);
        }

        return $response;
    }

    /**
     * Route API requests.
     * Tries the path directly, then appends .php or /index.php.
     */
    protected function routeApi(string $path): Response
    {
        $candidates = [
            BASE_PATH . $path,                              // /api/pages/show.php  → direct
            BASE_PATH . $path . '.php',                     // /api/login           → /api/login.php
            rtrim(BASE_PATH . $path, '/') . '/index.php',  // /api/pages/          → /api/pages/index.php
        ];

        foreach ($candidates as $apiFile) {
            if (is_file($apiFile)) {
                // Prevent directory traversal
                $real = realpath($apiFile);
                $base = realpath(BASE_PATH . '/api');

                if ($real === false || $base === false || strpos($real, $base . DIRECTORY_SEPARATOR) !== 0) {
                    return Response::json(['success' => false, 'message' => 'Access denied.'], 403);
                }

                try {
                    require_once $apiFile;
                    return Response::make(200);
                } catch (\Exception $e) {
                    return Response::json([
                        'success' => false,
                        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'Internal server error.',
                        'error'   => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
                    ], 500);
                }
            }
        }

        return Response::json(['success' => false, 'message' => 'API endpoint not found.'], 404);
    }

    /**
     * Route Panel requests — serve the PHP entry point or static assets.
     */
    protected function routePanel(string $path): Response
    {
        $panelDir = BASE_PATH . '/panel';

        // Serve panel static assets (css, js, images, …)
        $assetPath = $panelDir . substr($path, strlen('/panel'));

        if (is_file($assetPath)) {
            $real    = realpath($assetPath);
            $realDir = realpath($panelDir);

            if ($real && $realDir && strpos($real, $realDir . DIRECTORY_SEPARATOR) === 0) {
                $ext = strtolower(pathinfo($assetPath, PATHINFO_EXTENSION));
                $types = [
                    'js'   => 'application/javascript',
                    'css'  => 'text/css',
                    'png'  => 'image/png',
                    'jpg'  => 'image/jpeg',
                    'jpeg' => 'image/jpeg',
                    'gif'  => 'image/gif',
                    'svg'  => 'image/svg+xml',
                    'ico'  => 'image/x-icon',
                    'webp' => 'image/webp',
                    'woff' => 'font/woff',
                    'woff2'=> 'font/woff2',
                    'ttf'  => 'font/ttf',
                ];

                if (isset($types[$ext])) {
                    header('Content-Type: ' . $types[$ext]);
                    readfile($assetPath);
                    return Response::make(200);
                }
            }
        }

        // Serve panel entry point
        $indexPhp = $panelDir . '/index.php';
        if (file_exists($indexPhp)) {
            ob_start();
            try {
                require_once $indexPhp;
                $output = ob_get_clean();
                return Response::html($output ?: '');
            } catch (\Throwable $e) {
                if (ob_get_level() > 0) {
                    ob_end_clean();
                }
                Log::error('Panel render failed', ['file' => $indexPhp, 'error' => $e->getMessage()]);
                return Response::html('<h1>Panel error</h1>', 500);
            }
        }

        // Fallback to static HTML
        $indexHtml = $panelDir . '/index.html';
        if (file_exists($indexHtml)) {
            return Response::html(file_get_contents($indexHtml));
        }

        return Response::html('<h1>Panel not found</h1>', 404);
    }

    /**
     * Route frontend page requests.
     *
     * @param string $path The URL path to route.
     * @param bool $isFallback Whether this is a locale fallback call (prevents infinite recursion).
     */
    protected function routeFrontend(string $path, bool $isFallback = false): Response
    {
        $slug = ltrim($path, '/');

        // Every branch below reads content through the provider. With none,
        // each `?->` answers null and the request lands in the site's normal
        // 404 — a broken installation wearing a missing-page costume, with an
        // empty log and a status a cache is happy to keep (review 2026-12-07,
        // finding 3; the doc block used to call this "degrades gracefully").
        if ($this->contentProvider() === null) {
            return $this->contentUnavailable();
        }

        // Split path into segments for collection/entry routing
        $segments = array_filter(explode('/', $slug));

        // Try collection routing first (e.g. /events or /events/concert)
        if (count($segments) >= 1) {
            $collectionName = $segments[0];
            // The null guard above retires the nullsafe: the provider is
            // resolved once per registry and cached, so the repeated call
            // answers the same non-null instance (PHPStan narrows it).
            $collection = $this->contentProvider()->collectionByName($collectionName);

            if ($collection && $collection->exists()) {
                // Single segment: /events → collection listing
                if (count($segments) === 1) {
                    return $this->renderCollection($collection);
                }

                // Two segments: /events/concert → single entry
                if (count($segments) === 2) {
                    $entrySlug = $segments[1];
                    return $this->renderEntry($collection, $entrySlug);
                }
            }
        }

        // Fall back to page routing. The directory listing comes from the
        // provider (ARCH-02): the content store's layout — and the listing's
        // cache key and TTL — belong to the module that owns the store; the
        // router only matches 'NN.slug' names against the request.
        $locale = Locale::current();
        $pageDirs = $this->contentProvider()->pageDirectories();

        $pageDir = null;
        $pageSlug = $slug;

        if ($slug === '') {
            // Homepage: first directory in content/
            foreach ($pageDirs as $dirPath) {
                $parts = explode('.', basename($dirPath), 2);
                if (isset($parts[1]) && $this->contentProvider()->hasContentFile($dirPath)) {
                    $pageDir  = $dirPath;
                    $pageSlug = $parts[1];
                    break;
                }
            }
        } else {
            // Match slug against 'NN.slug' directory names
            foreach ($pageDirs as $dirPath) {
                $parts = explode('.', basename($dirPath), 2);
                if (isset($parts[1]) && $parts[1] === $slug && $this->contentProvider()->hasContentFile($dirPath)) {
                    $pageDir = $dirPath;
                    break;
                }
            }
        }

        if ($pageDir) {
            // QUALITY-76 / Decision 0088: the anonymous page answer is the
            // one response class the cache earns. The frontend entry emits
            // no Cache-Control floor (the posture above); the router applies
            // it here, where the response class is known: the page answer
            // cacheable with its content-identity validator, everything
            // around it (errors, previews) at the no-store floor.
            if (DesignPreview::active()) {
                // DES-07's sentence at the HTTP layer: a previewed variant
                // never enters a shared cache — the answer goes around the
                // page cache, no-store and all.
                $rendered = $this->renderPage($pageDir, $pageSlug);
                if ($rendered !== false) {
                    return Response::html($rendered)
                        ->withHeader('Cache-Control', self::NO_STORE_CACHE_CONTROL);
                }
            } else {
                // The validator rides before the render: a matching
                // If-None-Match answers 304 without rendering at all —
                // the transfer story the row measured.
                $pageEtag = $this->pageCacheEtag($pageDir, $pageSlug);
                if (Etag::validate(Etag::getClientEtag(), $pageEtag)) {
                    return Response::make(304)
                        ->withHeader('Cache-Control', self::PAGE_CACHE_CONTROL)
                        ->withHeader('ETag', $pageEtag);
                }

                $rendered = $this->renderPage($pageDir, $pageSlug);
                if ($rendered !== false) {
                    return Response::html($rendered)
                        ->withHeader('Cache-Control', self::PAGE_CACHE_CONTROL)
                        ->withHeader('ETag', $pageEtag);
                }
            }
        }

        // If a non-default locale was requested, try falling back to the default locale
        // Guard against infinite recursion: only allow one level of fallback
        if (!$isFallback) {
            $locale = Locale::current();
            $fallback = Locale::fallback();
            if ($locale !== $fallback) {
                $savedLocale = $locale;
                Locale::set($fallback);
                Translator::load($fallback);
                // Re-run frontend routing with fallback locale (isFallback=true prevents recursion)
                $response = $this->routeFrontend($path, true);
                // Restore original locale
                Locale::set($savedLocale);
                Translator::load($savedLocale);
                // If the fallback found something, return it
                if ($response->getStatusCode() !== 404) {
                    return $response;
                }
            }
        }

        http_response_code(404);
        // The error answer keeps the no-store floor (Decision 0088): a 404
        // is not the page the cache earns — and a cached 404 would outlive
        // the page that answers it once it exists.
        return Response::html($this->renderNotFound(), 404)
            ->withHeader('Cache-Control', self::NO_STORE_CACHE_CONTROL);
    }

    /**
     * A content route the site cannot serve because no installed module
     * declares a content provider (PILLAR-08).
     *
     * 503, not 404: the content is not missing, the machinery that reads it
     * is. 404 tells the visitor "this page does not exist", gets cached as if
     * it were permanent, and sends the operator to the content directory
     * instead of the module directory. The registry wrote the reason when it
     * scanned the tree, so this adds no second log line — the body names the
     * cause for the human standing in front of the site.
     */
    protected function contentUnavailable(): Response
    {
        http_response_code(503);

        return Response::html(
            '<h1>Service Unavailable</h1><p>This site cannot serve content: no installed module provides it.</p>',
            503
        )->withHeader('Cache-Control', self::NO_STORE_CACHE_CONTROL);
    }

    /**
     * Render a collection listing page.
     */
    protected function renderCollection(ProviderCollection $collection): Response
    {
        $templateName = $collection->template();
        $slug = $collection->slug();

        // No default.php: that template is a PAGE template and reads $page, which
        // this scope never sets. Measured for a collection with no template file
        // (a half-installed collection names its template after the directory,
        // C45): "Undefined variable $page" plus the fatal "Call to a member
        // function title() on null", delivered as HTTP 200 with a broken body.
        // A missing collection template is a 404, not a half-rendered page.
        $templates = array_values(array_filter([
            $this->templateFile($templateName),
            $this->templateFile($slug),
            $this->templateFile('collection'),
        ]));

        $templateFile = $templates[0] ?? null;

        if (!$templateFile) {
            http_response_code(404);
            return Response::html($this->renderNotFound(), 404);
        }

        $locale = Locale::current();
        $entries = $collection->getEntries($locale)->published()->sortByDate('desc');
        $site = $this->contentProvider()?->site();

        Renderer::setScope(compact('collection', 'entries', 'site', 'locale') + ['template' => basename($templateFile, '.php')]);
        // Template variables are already in local scope via require_once.
        // extract() removed — redundant and flagged by security linters.

        ob_start();
        require_once $templateFile;
        return Response::html(ob_get_clean());
    }

    /**
     * Render a single entry page.
     */
    protected function renderEntry(ProviderCollection $collection, string $entrySlug): Response
    {
        $locale = Locale::current();
        // Signierter Vorschau-Token macht genau diesen Draft kurzzeitig sichtbar
        $isPreview = Preview::validate($collection->slug(), $entrySlug, $_GET['preview'] ?? null);
        $visible = fn (?ProviderEntry $e): bool => $e !== null && ($e->isPublished() || $isPreview);

        $entry = $collection->getEntries($locale)->findBySlug($entrySlug);

        if (!$visible($entry)) {
            // Fallback: if entry not found in requested locale, try the fallback locale
            $fallback = Locale::fallback();
            if ($locale !== $fallback) {
                $entry = $collection->getEntries($fallback)->findBySlug($entrySlug);
            }

            if (!$visible($entry)) {
                http_response_code(404);
                return Response::html($this->renderNotFound(), 404);
            }
        }

        $templateName = $collection->entryTemplate();
        // Remove .php extension if present for template lookup
        $templateName = str_replace('.php', '', $templateName);

        // Same rule as renderCollection(): default.php cannot render an entry.
        $templates = array_values(array_filter([
            $this->templateFile($templateName),
            $this->templateFile('entry'),
        ]));

        $templateFile = $templates[0] ?? null;

        if (!$templateFile) {
            http_response_code(404);
            return Response::html($this->renderNotFound(), 404);
        }

        $site = $this->contentProvider()?->site();

        Renderer::setScope(compact('collection', 'entry', 'site', 'locale') + ['template' => basename($templateFile, '.php')]);
        // Template variables are already in local scope via require_once.
        // extract() removed — redundant and flagged by security linters.

        ob_start();
        require_once $templateFile;
        return Response::html(ob_get_clean());
    }

    /**
     * QUALITY-76 / Decision 0088 — the page answer's content-identity ETag.
     *
     * The payload: the locale, plus the contentFileValidator hash (QUALITY-58's
     * validator — the hash of the file's bytes, sound against every writer,
     * including the ones that bypass the page door) over every content file
     * the page directory carries, plus the resolved template's stat (mtime +
     * size) so a design-package edit moves the validator too. The template
     * resolves through the same chain renderPage() uses; the declared name
     * comes from the page's frontmatter — a frontmatter edit changes the
     * content hash anyway, so the two halves cover each other's blind spots.
     *
     * A content edit changes the hash: the next revalidation answers 200 with
     * the fresh body; unchanged content answers 304 — staleness is
     * self-healing (the QUALITY-73 lesson at the HTTP layer).
     *
     * The boundary, named: site-global edits (the globals collection) do not
     * move this validator — they ride the deploy act or wait out s-maxage;
     * the row's measurement is the page answer's transfer story.
     */
    private function pageCacheEtag(string $pageDir, string $slug): string
    {
        $payload = ['locale=' . Locale::current()];

        foreach (glob($pageDir . '/index*.md') ?: [] as $file) {
            $validator = contentFileValidator($file);
            if ($validator !== null) {
                $payload[] = basename($file) . '=' . $validator;
            }
        }

        // The template half: the resolved template's stat. The provider is
        // proven non-null above (routeFrontend's contentUnavailable guard),
        // so the nullsafe is the same shape renderPage() carries.
        $page = $this->contentProvider()?->page($pageDir, $slug, Locale::current());
        if ($page !== null) {
            $templateName = $page->template();
            $candidates = array_values(array_filter([
                $this->templateFile($templateName),
                $this->templateFile($slug),
                $this->templateFile('default'),
            ]));
            $templateFile = $candidates[0] ?? null;
            if (is_string($templateFile) && is_file($templateFile)) {
                $payload[] = 'tpl=' . filemtime($templateFile) . ':' . filesize($templateFile);
            }
        }

        return Etag::generate(implode('|', $payload));
    }

    protected function renderPage(string $pageDir, string $slug): string|false
    {
        if (!is_dir($pageDir)) {
            return false;
        }

        $locale = Locale::current();
        $page = $this->contentProvider()?->page($pageDir, $slug, $locale);
        if ($page === null) {
            // No module declares a content provider — nothing to render.
            return false;
        }
        // page() answers a non-null ProviderPage, so a null page can only
        // mean a null provider — the guard above proved there is none.
        $site = $this->contentProvider()->site();

        $templateName = $page->template();

        // Explicitly declared template wins over the slug convention —
        // otherwise a page slug can collide with a collection template
        // (e.g. page "product" vs. entry template product.php).
        $templates = array_values(array_filter([
            $this->templateFile($templateName),
            $this->templateFile($slug),
            $this->templateFile('default'),
        ]));

        $templateFile = $templates[0] ?? null;

        if (!$templateFile) {
            return false;
        }

        Renderer::setScope(compact('page', 'site', 'locale') + ['template' => basename($templateFile, '.php')]);
        // Template variables are already in local scope via require_once.
        // extract() removed — redundant and flagged by security linters.

        ob_start();
        require_once $templateFile;
        return ob_get_clean();
    }

    /**
     * Resolve a template NAME to a file inside the templates directory.
     *
     * A template name is content an editor writes — `template:` in a page's
     * index.md, `template:`/`entryTemplate:` in a collection's _config.yml — so
     * it is a name, never a path. Concatenating it into
     * `SITE_TEMPLATES_DIR . "/{$name}.php"` and asking file_exists() about the
     * result let a page carrying `template: ../../core/version` name a real PHP
     * file outside the templates directory, which require_once() then executed
     * (security audit 2026-11-28, finding 1 — `page.edit` belongs to redakteur
     * and autor too, not only to admin). Renderer::component() applies the same
     * rule for components; these three render*() methods now share it.
     *
     * Names may contain dots ("home.twig" is a real value in this project's
     * content), a walk-out may not: no `..` segment, and the resolved path must
     * sit inside the templates directory (PathValidator::isInsideRoot).
     *
     * @param string|null $name Template name as written in the content.
     * @return string|null Absolute path of the template, or null when the name
     *                     is not a plain name or no such template exists.
     */
    private function templateFile(?string $name): ?string
    {
        if (!is_string($name) || $name === '' || !preg_match('/^[a-zA-Z0-9._-]+$/', $name)) {
            return null;
        }

        if (strpos($name, '..') !== false) {
            return null;
        }

        $file = SITE_TEMPLATES_DIR . '/' . $name . '.php';
        $resolved = null;
        if (is_file($file)) {
            $resolved = realpath($file);
            $root = realpath(SITE_TEMPLATES_DIR);
            if ($resolved === false || $root === false || !PathValidator::isInsideRoot($resolved, $root)) {
                return null;
            }
        }

        // The design seam answers below; the site layer's own answer is
        // built here and always stands as the seed.
        return $this->filteredTemplateFile($resolved ?? DesignPreview::templateFile($name), $name);
    }

    /**
     * Design seam (v1.3 TASK-14, Decision 0066): the resolved path passes
     * the generic `template.file` filter — an activated extension may
     * override the template, by declaring a `templates` directory (config)
     * or a hook file for this event (code). The filtered value is never
     * trusted: it wins only as a real file inside the installation,
     * otherwise the seed stands. A broken or hostile filter cannot name
     * a file the audit finding 1 rule refuses.
     *
     * R1 order (the DES-07 flip, measured on a live tree): the site
     * answer stands — the directory half of a package now defers to any
     * resolved answer. The design preview (DES-07) seeds the design slot:
     * with the site layer silent and a preview active, the previewed
     * package's file is the seed the chain starts from, and the active
     * packages defer to it. The seed is built by the caller from
     * containment-checked accessors, never from a request value.
     */
    private function filteredTemplateFile(?string $seed, string $name): ?string
    {
        $filtered = ExtensionManager::instance()->filterEvent(
            HookNames::TEMPLATE_FILE,
            $seed,
            ['name' => $name]
        );
        if (is_string($filtered) && $filtered !== '') {
            $candidate = realpath($filtered);
            $install = realpath(BASE_PATH);
            if ($candidate !== false && $install !== false && is_file($candidate)
                && PathValidator::isInsideRoot($candidate, $install)) {
                return $candidate;
            }
        }

        return $seed;
    }

    protected function renderNotFound(): string
    {
        $base = defined('BASE_URL') ? BASE_URL : '/';
        $lang = Locale::current();
        return '<!DOCTYPE html>
<html lang="' . $lang . '">
<head>
    <meta charset="UTF-8">
    <title>' . __('page-title') . '</title>
    <style>
        /* Keine externen Requests — Martian Mono greift, wenn der Browser
           sie kennt, sonst System-Monospace (gleiches Idiom wie das Panel). */
        body{font-family:"Martian Mono",ui-monospace,monospace;font-weight:300;
             display:flex;justify-content:center;align-items:center;
             min-height:100vh;margin:0;background:#fff;color:#000}
        .c{text-align:center;padding:2rem}
        h1{font-size:3rem;font-weight:300;margin:0 0 0.5rem}
        p{font-size:0.9375rem}
        a{color:inherit;text-decoration:underline;text-underline-offset:3px}
        @media (prefers-color-scheme:dark){body{background:#1a1a1a;color:#e0e0e0}}
    </style>
</head>
<body>
    <div class="c">
        <h1>404</h1>
        <p>' . __('page-not-found') . '</p>
        <p><a href="' . Html::e($base) . '/index.php">' . __('return-home') . '</a></p>
    </div>
</body>
</html>';
    }
}
