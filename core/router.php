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
    protected request $request;

    public function __construct(?request $request = null)
    {
        $this->request = $request ?? Request::create();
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

        // Frontend pages
        return $this->routeFrontend($path);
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
            require_once $indexPhp;
            return Response::html(ob_get_clean());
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
     */
    protected function routeFrontend(string $path): Response
    {
        $slug = ltrim($path, '/');

        // Split path into segments for collection/entry routing
        $segments = array_filter(explode('/', $slug));

        // Try collection routing first (e.g. /events or /events/concert)
        if (count($segments) >= 1) {
            $collectionName = $segments[0];
            $collection = Collection::findByName($collectionName);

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

        // Fall back to page routing
        $locale = $GLOBALS['locale'] ?? config('site.language', 'en');
        $contentCacheKey = 'content_directory:' . $locale;
        $cachedPages = Cache::instance()->get($contentCacheKey);
        if ($cachedPages === null || !is_array($cachedPages)) {
            // cache miss or corrupted/legacy data (e.g., JSON string instead of array) - rebuild
            $pages = [];
            $contentDir = CONTENT_DIR;
            if (is_dir($contentDir)) {
                foreach (scandir($contentDir) as $dirName) {
                    if ($dirName[0] !== '.' && is_dir($contentDir . '/' . $dirName)) {
                        $pages[] = $dirName;
                    }
                }
            }
            Cache::instance()->set($contentCacheKey, $pages, 3600); // cache for 1 hour
        } else {
            $pages = $cachedPages;
        }

        $pageDir = null;
        $pageSlug = $slug;

        if ($slug === '') {
            // Homepage: first directory in content/
            foreach ($pages as $dirName) {
                $dirPath = CONTENT_DIR . '/' . $dirName;
                $parts = explode('.', $dirName, 2);
                if (isset($parts[1]) && file_exists($dirPath . '/index.md')) {
                    $pageDir  = $dirPath;
                    $pageSlug = $parts[1];
                    break;
                }
            }
        } else {
            // Match slug against 'NN.slug' directory names
            foreach ($pages as $dirName) {
                $dirPath = CONTENT_DIR . '/' . $dirName;
                $parts = explode('.', $dirName, 2);
                if (isset($parts[1]) && $parts[1] === $slug && file_exists($dirPath . '/index.md')) {
                    $pageDir = $dirPath;
                    break;
                }
            }
        }

        if ($pageDir) {
            $rendered = $this->renderPage($pageDir, $pageSlug);
            if ($rendered !== false) {
                return Response::html($rendered);
            }
        }

        // If a non-default locale was requested, try falling back to the default locale
        $locale = Locale::current();
        $fallback = Locale::fallback();
        if ($locale !== $fallback) {
            $savedLocale = $locale;
            Locale::set($fallback);
            Translator::load($fallback);
            // Re-run frontend routing with fallback locale
            $response = $this->routeFrontend($path);
            // Restore original locale
            Locale::set($savedLocale);
            Translator::load($savedLocale);
            // If the fallback found something, return it
            if ($response->getStatusCode() !== 404) {
                return $response;
            }
        }

        http_response_code(404);
        return Response::html($this->renderNotFound());
    }

    /**
     * Render a collection listing page.
     */
    protected function renderCollection(collection $collection): Response
    {
        $templateName = $collection->template();
        $slug = $collection->slug();

        $templates = [
            SITE_TEMPLATES_DIR . '/' . $templateName . '.php',
            SITE_TEMPLATES_DIR . '/' . $slug . '.php',
            SITE_TEMPLATES_DIR . '/collection.php',
            SITE_TEMPLATES_DIR . '/default.php',
        ];

        $templateFile = null;
        foreach ($templates as $t) {
            if (file_exists($t)) {
                $templateFile = $t;
                break;
            }
        }

        if (!$templateFile) {
            http_response_code(404);
            return Response::html($this->renderNotFound());
        }

        $entries = $collection->published()->sortByDate('desc');
        $site = new Site();
        $locale = Locale::current();

        Renderer::setScope(compact('collection', 'entries', 'site', 'locale'));
        extract(compact('collection', 'entries', 'site', 'locale'));

        ob_start();
        require_once $templateFile;
        return Response::html(ob_get_clean());
    }

    /**
     * Render a single entry page.
     */
    protected function renderEntry(collection $collection, string $entrySlug): Response
    {
        $entry = $collection->find($entrySlug);

        if (!$entry || !$entry->isPublished()) {
            // Fallback: if entry not found in requested locale, try the default locale
            $locale = Locale::current();
            $fallback = Locale::fallback();
            if ($locale !== $fallback) {
                // Save current locale, try fallback
                $savedLocale = $locale;
                Locale::set($fallback);
                Translator::load($fallback);
                $entry = $collection->find($entrySlug);
                // Restore original locale if fallback didn't find it either
                if (!$entry || !$entry->isPublished()) {
                    Locale::set($savedLocale);
                    Translator::load($savedLocale);
                }
            }

            if (!$entry || !$entry->isPublished()) {
                http_response_code(404);
                return Response::html($this->renderNotFound());
            }
        }

        $templateName = $collection->entryTemplate();
        // Remove .php extension if present for template lookup
        $templateName = str_replace('.php', '', $templateName);
        $collectionSlug = $collection->slug();

        $templates = [
            SITE_TEMPLATES_DIR . '/' . $templateName . '.php',
            SITE_TEMPLATES_DIR . '/entry.php',
            SITE_TEMPLATES_DIR . '/default.php',
        ];

        $templateFile = null;
        foreach ($templates as $t) {
            if (file_exists($t)) {
                $templateFile = $t;
                break;
            }
        }

        if (!$templateFile) {
            http_response_code(404);
            return Response::html($this->renderNotFound());
        }

        $site = new Site();
        $locale = Locale::current();

        Renderer::setScope(compact('collection', 'entry', 'site', 'locale'));
        extract(compact('collection', 'entry', 'site', 'locale'));

        ob_start();
        require_once $templateFile;
        return Response::html(ob_get_clean());
    }

    protected function renderPage(string $pageDir, string $slug): string|false
    {
        if (!is_dir($pageDir)) {
            return false;
        }

        $page = new Page($pageDir, $slug);
        $site = new Site();

        $templateName = $page->template();

        $templates = [
            SITE_TEMPLATES_DIR . '/' . $slug . '.php',
            SITE_TEMPLATES_DIR . '/' . $templateName . '.php',
            SITE_TEMPLATES_DIR . '/default.php',
        ];

        $templateFile = null;
        foreach ($templates as $t) {
            if (file_exists($t)) {
                $templateFile = $t;
                break;
            }
        }

        if (!$templateFile) {
            return false;
        }

        $locale = Locale::current();
        Renderer::setScope(compact('page', 'site', 'locale'));

        extract(compact('page', 'site', 'locale'));

        ob_start();
        require_once $templateFile;
        return ob_get_clean();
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
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Martian+Mono:wght@300&display=swap" rel="stylesheet">
    <style>
        body{font-family:"Martian Mono",monospace;
             display:flex;justify-content:center;align-items:center;
             min-height:100vh;margin:0;background:#f5f5f5}
        .c{text-align:center;padding:2rem}
        h1{font-size:4rem;color:#333;margin:0}
        p{color:#666;font-size:1.2rem}
        a{color:#2563eb;text-decoration:none}
    </style>
</head>
<body>
    <div class="c">
        <h1>404</h1>
        <p>' . __('page-not-found') . '</p>
        <p><a href="' . htmlspecialchars($base, ENT_QUOTES) . '">' . __('return-home') . '</a></p>
    </div>
</body>
</html>';
    }
}
