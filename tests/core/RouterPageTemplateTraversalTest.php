<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Collection;
use gestalt\Page;
use gestalt\Request;
use gestalt\Router;
use gestalt\tests\TestCase;

/**
 * A template name is a name, never a path (security audit 2026-11-28, finding 1).
 *
 * `template:` in a page's index.md and `template:`/`entryTemplate:` in a
 * collection's `_config.yml` are values an editor writes — `page.edit` belongs
 * to `redakteur` and `autor`, not only to admin. The three render*() methods
 * built `SITE_TEMPLATES_DIR . '/' . $name . '.php'` and asked file_exists()
 * about the result, so a name carrying `..` selected a PHP file OUTSIDE the
 * templates directory and require_once() executed it.
 *
 * Measured against main (4027487) with the two lines the router used:
 *
 *   $templateName = "../../core/version";
 *   chosen: <repo>/site/templates/../../core/version.php
 *   GESTALT_VERSION defined after include: true (0.1.0)
 *
 * i.e. the include really ran. `../../vendor/autoload` and
 * `../../extensions/password/login` pass the same gate. A `php://filter` wrapper
 * does NOT (file_exists() is false for stream paths), so nothing here claims a
 * source-read primitive.
 *
 * Renderer::component() already basename()s the component name
 * (core/template/renderer.php); the fix gives the router the same rule.
 *
 * Fixture notes, both measured here rather than assumed:
 *  - The renders use scratch templates under site/templates named after this
 *    run, not the real ones: a real page template pulls the package's header component,
 *    which declares a global function, and rendering two full pages in one PHP
 *    process fatals with "Cannot redeclare function isActiveNav()".
 *  - The traversal target is the package's components/header.php, reached
 *    through the templates dir with three ".." (DES-06 moved it).
 *    In this checkout `site/templates/..` does not resolve to the project root
 *    (subvolume boundary: `ls site/templates/../.cache` fails while
 *    `ls site/templates/../../core/version.php` succeeds), so the one-level form
 *    is not testable here. In a plain layout one level is enough to reach the
 *    docroot; the fix rejects both.
 */
final class RouterPageTemplateTraversalTest extends TestCase
{
    /** A PHP file outside site/templates that outputs markup when included. */
    // DES-06 moved the components into the default-design package; the
    // traversal target follows the file, the depth rule is unchanged.
    private const OUTSIDE_TEMPLATE = '../../extensions/default-design/components/header';

    private string $run;
    private string $pageDir;
    private string $slug = '';
    private bool $headerFunctionPreexisting = false;
    /** @var array<int, string> scratch templates, removed in tearDown */
    private array $scratchTemplates = [];
    /** @var array<int, string> scratch content dirs, removed in tearDown */
    private array $scratchDirs = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->run = substr(md5(uniqid('', true)), 0, 8);
        $this->slug = 'zz-traversal-' . $this->run;
        $this->headerFunctionPreexisting = function_exists('isActiveNav');

        // The fallback every rejected name must land on.
        $this->scratchTemplates[] = $this->writeTemplate($this->slug, 'FALLBACK-RENDERED');

        $this->pageDir = CONTENT_DIR . '/99.' . $this->slug;
        mkdir($this->pageDir, 0777, true);
        $this->scratchDirs[] = $this->pageDir;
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
                rmdir($dir);
            }
        }
        foreach ($this->scratchTemplates as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        // Sweep by run id as well: a fatal mid-test (see the class docblock —
        // two full real page templates in one process) never reaches the loop
        // above, and a scratch template left in site/templates is a stray file
        // in a tracked directory.
        foreach (glob(SITE_TEMPLATES_DIR . '/zz*' . $this->run . '.php') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (function_exists('cache')) {
            cache()->flush();
        }
        parent::tearDown();
    }

    public function testPageTemplateWalkingOutOfTheTemplatesDirIsNeverIncluded(): void
    {
        $this->writePage(self::OUTSIDE_TEMPLATE);

        // Two non-vacuity guards: the page really carries the traversal value,
        // and that value really names an existing PHP file. Without them a
        // green run could come from a missing page instead of a working fix.
        $this->assertSame(
            self::OUTSIDE_TEMPLATE,
            (new Page($this->pageDir, $this->slug))->template(),
            'the guard behind this test is the template value, not a missing page'
        );
        $this->assertFileExists(
            SITE_TEMPLATES_DIR . '/' . self::OUTSIDE_TEMPLATE . '.php',
            'the traversal target must exist for this test to mean anything'
        );

        $out = $this->renderPage();

        $this->assertIsString($out, 'an unusable template name falls back, it does not fatal');
        $this->assertStringContainsString('FALLBACK-RENDERED', (string) $out);
        $this->assertStringNotContainsString('site-header', (string) $out, 'header.php was included as the page template');
        $this->assertSame(
            $this->headerFunctionPreexisting,
            function_exists('isActiveNav'),
            'a template outside site/templates must never be included'
        );
    }

    public function testPageTemplateWalkingUpToTheCoreDirectoryIsNeverIncluded(): void
    {
        // The exact value measured executable on main.
        $this->writePage('../../core/version');

        $this->assertSame(
            '../../core/version',
            (new Page($this->pageDir, $this->slug))->template(),
            'the guard behind this test is the template value, not a missing page'
        );
        $this->assertFileExists(BASE_PATH . '/core/version.php');

        $out = $this->renderPage();

        $this->assertStringContainsString('FALLBACK-RENDERED', (string) $out);
        $this->assertStringNotContainsString('0.1.0', (string) $out);
    }

    public function testCollectionTemplateWalkingOutOfTheTemplatesDirIsNeverIncluded(): void
    {
        $collection = $this->makeCollection('../../site/components/header', null);

        $response = $this->call('renderCollection', [$collection]);

        $this->assertStringNotContainsString('site-header', $response->body());
        $this->assertSame(
            $this->headerFunctionPreexisting,
            function_exists('isActiveNav'),
            'a collection template outside site/templates must never be included'
        );
    }

    public function testCollectionEntryTemplateWalkingOutOfTheTemplatesDirIsNeverIncluded(): void
    {
        // site/templates/entry.php does not exist in this project, so with the
        // name rejected there is no template at all — and per C45 a missing
        // template is a 404, never a half-rendered page. Before the fix this
        // route answered 200 with header.php as its template.
        $collection = $this->makeCollection($this->slug, '../../site/components/header');

        $response = $this->call('renderEntry', [$collection, 'einem']);

        $this->assertSame(404, $response->status());
        $this->assertStringNotContainsString('site-header', $response->body());
        $this->assertSame(
            $this->headerFunctionPreexisting,
            function_exists('isActiveNav'),
            'a collection entryTemplate outside site/templates must never be included'
        );
    }

    public function testTemplateDeclaredInsideTheTemplatesDirStillRenders(): void
    {
        // The fix must not break the documented behaviour: an explicitly
        // declared template wins over the slug convention.
        $name = 'zz-declared-' . $this->run;
        $this->scratchTemplates[] = $this->writeTemplate($name, 'DECLARED-RENDERED');
        $this->writePage($name);

        $this->assertSame(
            $name,
            (new Page($this->pageDir, $this->slug))->template(),
            'the declared template must reach the router'
        );

        $out = $this->renderPage();

        $this->assertStringContainsString('DECLARED-RENDERED', (string) $out);
        $this->assertStringNotContainsString('FALLBACK-RENDERED', (string) $out);
    }

    public function testDottedTemplateNameInsideTheDirectoryIsStillAName(): void
    {
        // Regression guard for the allowlist: content/pages/home.md really
        // carries `template: home.twig`, so a dot in a template name is
        // legitimate — only a walk-out is not.
        $name = 'zz.twig-' . $this->run;
        $this->scratchTemplates[] = $this->writeTemplate($name, 'DOTTED-RENDERED');
        $this->writePage($name);

        $out = $this->renderPage();

        $this->assertStringContainsString('DOTTED-RENDERED', (string) $out);
    }

    /**
     * @return array<int, string> A collection whose _config.yml names the given templates.
     */
    private function makeCollection(string $template, ?string $entryTemplate): Collection
    {
        $name = 'zztraversal' . $this->run;
        $dir = CONTENT_COLLECTIONS_DIR . '/' . $name;
        mkdir($dir, 0777, true);
        $this->scratchDirs[] = $dir;

        $config = "name: Traversal\ntemplate: {$template}\n";
        if ($entryTemplate !== null) {
            $config .= "entryTemplate: {$entryTemplate}\n";
        }
        file_put_contents($dir . '/_config.yml', $config);
        file_put_contents(
            $dir . '/einem.md',
            "---\ntitle: Erster Eintrag\nstatus: published\n---\nText"
        );

        if (function_exists('cache')) {
            cache()->flush();
        }

        return new Collection($name);
    }

    private function writeTemplate(string $name, string $body): string
    {
        $file = SITE_TEMPLATES_DIR . '/' . $name . '.php';
        file_put_contents($file, "<html><body><?= '{$body}' ?></body></html>");

        return $file;
    }

    /**
     * Page content is the frontmatter format in index.md — the shape
     * api/pages/update.php writes, and the only shape Page::hasContentFile()
     * (index.md / index.<locale>.md) accepts.
     */
    private function writePage(string $templateValue): void
    {
        file_put_contents(
            $this->pageDir . '/index.md',
            "---\ntitle: Traversal page\nslug: {$this->slug}\ntemplate: {$templateValue}\n---\nText"
        );
    }

    /**
     * @return string|false
     */
    private function renderPage()
    {
        return $this->call('renderPage', [$this->pageDir, $this->slug]);
    }

    /**
     * @param array<int, mixed> $args
     * @return mixed
     */
    private function call(string $method, array $args)
    {
        $router = new Router(Request::create());
        $reflection = new \ReflectionMethod($router, $method);

        return $reflection->invoke($router, ...$args);
    }
}
