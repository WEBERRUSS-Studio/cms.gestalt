<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Template renderer
 *
 * PHP-based template rendering with snippet support.
 */

class Renderer
{
    protected string $templateDir;
    protected string $snippetDir;
    protected array $data = [];
    protected static ?array $currentScope = null;

    public function __construct()
    {
        $this->templateDir = defined('SITE_TEMPLATES_DIR') ? SITE_TEMPLATES_DIR : __DIR__ . '/../../site/templates';
        $this->snippetDir = defined('SITE_SNIPPETS_DIR') ? SITE_SNIPPETS_DIR : __DIR__ . '/../../site/snippets';
    }

    /**
     * Set the current template scope for use in snippets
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
    public function render(page $page, array $data = []): string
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
            'site' => new Site(),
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
        } catch (\Exception $e) {
            ob_end_clean();
            throw $e;
        }
        
        return ob_get_clean();
    }

    /**
     * Find the appropriate template file for a page
     */
    protected function findTemplate(page $page): ?string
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
     * Render a snippet/partial
     */
    public function snippet(string $name, array $data = [], bool $return = true): string|false
    {
        $name = basename($name);
        $snippetFile = $this->snippetDir . '/' . $name . '.php';

        if (!file_exists($snippetFile)) {
            return false;
        }

        // Merge current template scope with snippet-specific data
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
            require $snippetFile;
            return ob_get_clean();
        }

        require $snippetFile;
        return true;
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
        // Safely expose data variables to layout scope (same pattern as render() and snippet())
        $content = $defaultData['content'] ?? '';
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
function page_render(page $page, array $data = []): string
{
    return render()->render($page, $data);
}
