<?php

declare(strict_types=1);

namespace gestalt\tests\core\template;

use gestalt\Page;
use gestalt\Renderer;
use gestalt\tests\TestCase;

/**
 * PILLAR-08 Group C characterization — the renderer's page API.
 *
 * The survey that preceded this file (2026-12-06): render()/renderCached()/
 * invalidatePageTemplates()/page_render() have NO production caller in this
 * tree and no test coverage — the router renders pages through its own
 * renderPage(). These pins are the first characterization of that API; they
 * are written green against the current renderer and must stay green after
 * the provider delegation (the allow-list entries for
 * core/template/renderer.php are removed in the same commit as the fix).
 *
 * Pinned:
 *  - render() injects $page, $site, $content and the caller's data keys, and
 *    renders the template the page names;
 *  - findTemplate priority: the slug convention beats the template field;
 *  - renderCached() serves the cached output until
 *    invalidatePageTemplates() forgets it;
 *  - page_render() delegates to the shared render();
 *  - globals() degrades to the default for a collection nobody provides
 *    (the provider nullsafe path — GlobalsTest pins the positive path).
 */
final class RendererPageApiTest extends TestCase
{
    private string $run;
    /** @var array<int, string> */
    private array $scratchDirs = [];
    /** @var array<int, string> */
    private array $scratchTemplates = [];

    protected function setUp(): void
    {
        parent::setUp();
        // House pattern (GlobalsTest): render(), page_render() and globals()
        // are namespace functions defined by this file — requiring it defines
        // them. The autoloader resolves the Renderer CLASS, never the
        // functions on their own, so a solo run needs the require.
        require_once BASE_PATH . '/core/template/renderer.php';
        $this->run = substr(md5(uniqid('', true)), 0, 8);
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->scratchDirs as $dir) {
            foreach (glob($dir . '/*') ?: [] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            if (is_dir($dir)) {
                @rmdir($dir);
            }
        }
        foreach ($this->scratchTemplates as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (function_exists('cache')) {
            cache()->flush();
        }
        parent::tearDown();
    }

    public function testRenderInjectsPageSiteContentAndData(): void
    {
        $page = $this->makePage('zz-renderer-' . $this->run, 'zz-renderer-tpl-' . $this->run, 'Renderer Pin');
        $this->writeTemplate('zz-renderer-tpl-' . $this->run,
            "<?php echo 'RP:' . \$page->slug() . '|SITE:' . (is_object(\$site) ? get_class(\$site) : 'NULL')"
            . " . '|TITLE:' . (\$content['title'] ?? 'none') . '|DATA:' . (\$marker ?? 'none');");

        $out = \gestalt\render()->render($page, ['marker' => 'XYZ']);

        $this->assertStringContainsString('RP:zz-renderer-' . $this->run, $out);
        $this->assertStringContainsString('|SITE:gestalt\\Site', $out, 'the site config reaches the template');
        $this->assertStringContainsString('|TITLE:Renderer Pin', $out, 'the content array reaches the template');
        $this->assertStringContainsString('|DATA:XYZ', $out, 'caller data is injected by key');
    }

    public function testSlugTemplateWinsOverTheTemplateField(): void
    {
        $slug = 'zz-renderer-pri-' . $this->run;
        $page = $this->makePage($slug, 'zz-renderer-tplB-' . $this->run, 'Priority Pin');
        $this->writeTemplate($slug, "<?php echo 'PRI-SLUG';");
        $this->writeTemplate('zz-renderer-tplB-' . $this->run, "<?php echo 'PRI-FIELD';");

        $out = \gestalt\render()->render($page);

        $this->assertStringContainsString('PRI-SLUG', $out, 'the slug convention is the first candidate');
        $this->assertStringNotContainsString('PRI-FIELD', $out);
    }

    public function testRenderCachedServesUntilInvalidated(): void
    {
        $this->assertTrue(cache_enabled(), 'this pin requires caching on — config(cache.enabled) defaults to true');

        $slug = 'zz-renderer-cache-' . $this->run;
        $page = $this->makePage($slug, 'zz-renderer-tplC-' . $this->run, 'Cache Pin');
        $template = 'zz-renderer-tplC-' . $this->run;
        $this->writeTemplate($template, "<?php echo 'CACHE-V1';");

        $this->assertSame('CACHE-V1', \gestalt\render()->renderCached($page), 'first render caches');

        $this->writeTemplate($template, "<?php echo 'CACHE-V2';");
        $this->assertSame('CACHE-V1', \gestalt\render()->renderCached($page), 'the cache is served before the file is read again');

        Renderer::invalidatePageTemplates($page);

        $this->assertSame('CACHE-V2', \gestalt\render()->renderCached($page), 'invalidation forgets the cache — the new template renders');
    }

    public function testPageRenderDelegatesToTheSharedRenderer(): void
    {
        $page = $this->makePage('zz-renderer-deleg-' . $this->run, 'zz-renderer-tplD-' . $this->run, 'Delegation Pin');
        $this->writeTemplate('zz-renderer-tplD-' . $this->run, "<?php echo 'DELEG:' . \$page->slug();");

        $this->assertSame(
            \gestalt\page_render($page),
            \gestalt\render()->render($page),
            'the global helper renders through the same singleton'
        );
    }

    public function testGlobalsDegradesToDefaultForAnUnknownCollection(): void
    {
        $this->assertSame(
            'fallback',
            \gestalt\globals('zz-no-globals-' . $this->run, 'field', 'fallback'),
            'a collection nobody provides never breaks a page'
        );
    }

    private function makePage(string $slug, string $templateName, string $title): Page
    {
        $dir = CONTENT_DIR . '/99.' . $slug;
        mkdir($dir, 0777, true);
        $this->scratchDirs[] = $dir;
        file_put_contents($dir . '/index.md', "---\ntitle: " . $title . "\ntemplate: " . $templateName . "\n---\n");

        return new Page($dir, $slug, null, 'en');
    }

    private function writeTemplate(string $name, string $code): void
    {
        $file = SITE_TEMPLATES_DIR . '/' . $name . '.php';
        file_put_contents($file, $code . "\n");
        $this->scratchTemplates[] = $file;
    }
}