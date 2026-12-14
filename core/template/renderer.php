<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Template renderer
 *
 * PHP-based template rendering with part support.
 */

class Renderer
{
    protected string $templateDir;
    protected string $componentsDir;
    protected array $data = [];
    protected static ?array $currentScope = null;

    public function __construct()
    {
        $this->templateDir = defined('SITE_TEMPLATES_DIR') ? SITE_TEMPLATES_DIR : __DIR__ . '/../../site/templates';
        $this->componentsDir = defined('SITE_COMPONENTS_DIR') ? SITE_COMPONENTS_DIR : __DIR__ . '/../../site/components';
    }

    /**
     * The content provider (PILLAR-08 Group C).
     *
     * Static because the page API is reached from static context
     * (invalidatePageTemplates) and from global helper functions. It reads the
     * shared registry, which memoizes the resolution — this class keeps no
     * cache of its own (the review counted three provider caches: registry,
     * router, renderer; two of them could be a request behind the registry).
     *
     * What a null answer really means, corrected here (review 2026-12-07):
     * this doc block used to promise "a template renders with a null site
     * instead of a fatal". It does not. The shipped components call
     * $site->option() unguarded — site/components/head.php:6,8,9 and
     * header.php:14 — so a null site is a fatal inside the body, after the
     * status line went out as 200. Nothing may rely on that path: the router
     * answers a content route with 503 before any template scope is built
     * (Router::contentUnavailable), and globals() keeps its own default
     * because a missing globals entry is ordinary, not a broken install.
     */
    private static function contentProvider(): ?ContentProvider
    {
        return ModuleRegistry::instance()->contentProvider();
    }

    /**
     * Set the current template scope for use in components
     */
    public static function setScope(array $scope): void
    {
        self::$currentScope = $scope;
    }

    /**
     * Get the current template scope
     */
    public static function getScope(): array
    {
        return self::$currentScope ?? [];
    }

    /**
     * Render a page template
     */
    public function render(ProviderPage $page, array $data = []): string
    {
        $templateName = $page->template();
        
        // Find template file
        $templateFile = $this->findTemplate($page);
        
        if (!$templateFile) {
            return '<h1>No template found for page: ' . $page->slug() . '</h1>';
        }
        
        // Set default data
        $defaultData = [
            'page' => $page,
            'site' => self::contentProvider()?->site(),
            'content' => $page->content()->toArray()
        ];

        $this->data = array_merge($defaultData, $data);

        // Render with output buffering using safe variable extraction
        ob_start();

        try {
            // Safe variable injection: only allow alphanumeric keys to be extracted
            foreach ($this->data as $key => $value) {
                if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $key)) {
                    ${$key} = $value;
                }
            }
            require $templateFile;
        } catch (\Throwable $e) {
            // \Throwable: an Error raised inside the template must not leave
            // this output buffer open — that is the half-rendered page ARCH-08
            // pins out of the wire.
            ob_end_clean();
            throw $e;
        }
        
        return ob_get_clean();
    }

    /**
     * Render a page template with caching.
     *
     * Caches the rendered HTML output to reduce file I/O on subsequent requests.
     * Cache is invalidated when entry content changes.
     *
     * @param ProviderPage $page The page to render.
     * @param array $data Additional template data.
     * @param int|null $ttl Time-to-live in seconds. Uses default if null.
     * @return string The rendered HTML.
     */
    public function renderCached(ProviderPage $page, array $data = [], ?int $ttl = null): string
    {
        // DES-07 guard three: a preview response never enters the store —
        // neither read nor write. A key built from a previewed template
        // file would still be a variant's markup sitting in a shared
        // cache behind a signed link's timing; the bypass is the honest
        // sentence ("preview responses never enter the page cache").
        if (!cache_enabled() || DesignPreview::active()) {
            return $this->render($page, $data);
        }

        $templateFile = $this->findTemplate($page);
        if (!$templateFile) {
            return '<h1>No template found for page: ' . $page->slug() . '</h1>';
        }

        // Generate cache key based on template file and page slug
        $cacheKey = 'template:' . md5($templateFile) . ':' . $page->slug();

        // Try to get cached output
        $cached = cache()->get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        // Render and cache the output
        $output = $this->render($page, $data);
        cache()->set($cacheKey, $output, $ttl);

        return $output;
    }

    /**
     * Invalidate all template caches for a given page.
     *
     * @param ProviderPage $page The page whose template caches should be invalidated.
     */
    public static function invalidatePageTemplates(ProviderPage $page): void
    {
        if (!cache_enabled()) {
            return;
        }

        $templateDir = defined('SITE_TEMPLATES_DIR') ? SITE_TEMPLATES_DIR : __DIR__ . '/../../site/templates';
        $slug = $page->slug();

        // Invalidate all template caches for this page
        foreach (glob($templateDir . '/*.php') as $templateFile) {
            $cacheKey = 'template:' . md5($templateFile) . ':' . $slug;
            cache()->forget($cacheKey);
        }
    }

    /**
     * Find the appropriate template file for a page
     */
    protected function findTemplate(ProviderPage $page): ?string
    {
        $templateName = $page->template();
        $slug = $page->slug();
        
        // Try specific templates in order of priority
        $candidates = [
            $this->templateDir . '/' . $slug . '.php',
            $this->templateDir . '/' . $templateName . '.php',
            $this->templateDir . '/default.php'
        ];
        
        foreach ($candidates as $candidate) {
            if (file_exists($candidate)) {
                return $candidate;
            }
        }
        
        return null;
    }

    /**
     * Resolve the template NAME that would be rendered for a page,
     * mirroring findTemplate priority (slug > template field > default).
     *
     * Used by the API so the panel can display the EFFECTIVE template
     * instead of the (possibly stale) frontmatter field.
     */
    public static function resolveTemplateName(string $slug, ?string $template, string $templateDir): string
    {
        $candidates = array_filter(
            [$slug, $template, 'default'],
            static fn ($name): bool => $name !== null && $name !== ''
        );

        foreach ($candidates as $name) {
            if (file_exists($templateDir . '/' . $name . '.php')) {
                return $name;
            }
        }

        return 'default';
    }

    /**
     * Render a component
     */
    public function component(string $name, array $data = [], bool $return = true): string|false
    {
        // Echo mode ($return=false): output is emitted by require, no string
        // payload is returned — '' keeps the string|false contract.
        $name = basename($name);
        $componentFile = $this->findComponent($name);

        if ($componentFile === null) {
            return false;
        }

        // Merge current template scope with component-specific data
        $scope = self::getScope();
        $scope = array_merge($scope, $data);

        // Safe variable injection: only allow alphanumeric keys to be extracted
        foreach ($scope as $key => $value) {
            if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $key)) {
                ${$key} = $value;
            }
        }

        if ($return) {
            ob_start();
            require $componentFile;
            return ob_get_clean();
        }

        require $componentFile;
        return '';
    }

    /**
     * The component resolution chain — Decision 0067 R1's sentence in one
     * seam (DES-03): site/components (the installation's override) first,
     * then the active design extensions that declare a `components`
     * directory, in activation order (the order ext:list prints: the
     * registry's discovery order). A nested call re-enters this same seam —
     * the global component() helper builds no second door, and there is no
     * caller-origin parameter anywhere.
     *
     * The shipped template half of R1 predates this row (TASK-14, the
     * `template.file` filter): its site layer is still the starter default,
     * not yet the deliberate override — the pilot (DES-06) moves the
     * starter templates into a default package and collapses the ambiguity.
     * Recorded in the DES-03 row; not silently special-cased here.
     *
     * @return string|null the file to render, null when no layer ships it
     */
    protected function findComponent(string $name): ?string
    {
        $dirs = [$this->componentsDir];

        // DES-07: the previewed package takes the design slot for the
        // previewing request — after the installation's override (R1's
        // site layer), before the active chain.
        $previewDir = DesignPreview::componentsDir();
        if ($previewDir !== '') {
            $dirs[] = $previewDir;
        }

        foreach (ExtensionManager::instance()->getActivated() as $extension) {
            $dir = $extension->componentsDir();
            if ($dir !== '') {
                $dirs[] = $dir;
            }
        }

        foreach ($dirs as $dir) {
            $candidate = $dir . DIRECTORY_SEPARATOR . $name . '.php';
            if (file_exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Render a layout with content
     */
    public function layout(string $layout, string $content, array $data = []): string
    {
        $layoutFile = $this->templateDir . '/' . $layout . '.php';
        
        if (!file_exists($layoutFile)) {
            return $content;
        }
        
        $defaultData = array_merge($data, [
            'content' => $content
        ]);
        
        ob_start();
        // Safely expose data variables to layout scope (same pattern as render() and component())
        $content = $defaultData['content'];
        foreach ($defaultData as $key => $value) {
            if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $key)) {
                ${$key} = $value;
            }
        }
        // Use `require` not `require_once` so layouts can be rendered multiple times per request.
        require $layoutFile;
        
        return ob_get_clean();
    }
}

// Global helper function
function render(): Renderer
{
    static $renderer;
    
    if ($renderer === null) {
        $renderer = new Renderer();
    }
    
    return $renderer;
}

/**
 * Render a page
 */
function page_render(ProviderPage $page, array $data = []): string
{
    return render()->render($page, $data);
}

/**
 * Read a globals (singleton) collection field, cached.
 *
 *   globals('contact')                 -> the whole field set (array)
 *   globals('contact', 'address')      -> one field value
 *   globals('contact', 'address', 'x') -> $default when the collection/field is
 *                                         missing
 *
 * Never throws: a missing globals collection, a missing field, or any error
 * returns $default, so a page cannot break over a missing contact address.
 * A non-globals collection also yields $default (globals() is only for
 * type: globals collections).
 *
 * @param string      $collection The globals collection name (slug).
 * @param string|null $field      A single field name, or null for the whole set.
 * @param mixed       $default    Returned when the collection/field is missing.
 * @return mixed The field value(s) or $default.
 */
function globals(string $collection, ?string $field = null, mixed $default = null): mixed
{
    try {
        $col = ModuleRegistry::instance()->contentProvider()?->collectionByName($collection);
        if ($col === null || !$col->isGlobals()) {
            return $default;
        }
        $entry = $col->ensureSingleton();
        if ($field === null) {
            return $entry->toArray();
        }
        return $entry->get($field, $default);
    } catch (\Throwable $e) {
        return $default;
    }
}
