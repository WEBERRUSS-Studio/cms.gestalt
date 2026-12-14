<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\Collection;
use gestalt\DesignPreview;
use gestalt\ExtensionManager;
use gestalt\Page;
use gestalt\Preview;
use gestalt\Request;
use gestalt\Router;
use gestalt\tests\TestCase;

require_once __DIR__ . '/../../PreviewKeyHygiene.php';

/**
 * DES-07 — the preview: an inactive design answers the live site through
 * a signed link, for one request, with nothing written.
 *
 * The acceptance pins in order:
 *  - the inactive package resolves through the preview state (template
 *    AND component doors) while the live chain is untouched;
 *  - per-request truth — the next request without the token renders the
 *    live design again;
 *  - R1 precedence holds with the preview inserted: site override →
 *    preview package → active design packages;
 *  - forged/expired/unknown-slug tokens never open the door;
 *  - the preview never writes: no settings entry appears, the package
 *    stays inactive;
 *  - the guards: X-Robots-Tag on preview responses, the page cache
 *    bypassed on both read and write, and the entry preview door stays
 *    a different door (preview of a design does not reveal drafts).
 *
 * Fixture mechanics: the product doors read ExtensionManager::instance(),
 * so the fixture packages ride the checkout's extensions/ tree under a
 * run-unique slug and die in tearDown — same posture as the export
 * suite's fixture installs.
 */
final class DesignPreviewResolutionTest extends TestCase
{
    use \gestalt\tests\PreviewKeyHygiene;
    private string $run = '';

    /** @var list<string> run-unique package dirs inside extensions/ */
    private array $packages = [];

    /** @var list<string> scratch files under site/ */
    private array $scratch = [];

    /** @var list<string> scratch dirs under content/ */
    private array $contentDirs = [];

    private string $settingsFile;

    private ?string $settingsBefore = null;

    private ?string $savedScriptName = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->run = substr(md5(uniqid('', true)), 0, 8);
        $this->savedScriptName = $_SERVER['SCRIPT_NAME'] ?? null;
        $this->settingsFile = BASE_PATH . '/extensions/.settings.json';
        $this->settingsBefore = is_file($this->settingsFile)
            ? (string) file_get_contents($this->settingsFile)
            : null;

        DesignPreview::end();
        $this->protectPreviewKey();
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    protected function tearDown(): void
    {
        DesignPreview::end();

        foreach ($this->packages as $dir) {
            $this->removeTree(BASE_PATH . '/extensions/' . $dir);
        }
        foreach ($this->scratch as $file) {
            @unlink($file);
        }
        foreach ($this->contentDirs as $dir) {
            $this->removeTree($dir);
        }

        $restored = $this->settingsBefore;
        if ($restored === null) {
            @unlink($this->settingsFile);
        } else {
            file_put_contents($this->settingsFile, $restored);
        }

        // The singleton must forget the fixture tree again — the next test
        // class reads the same instance.
        ExtensionManager::instance()->discover();

        if (function_exists('cache')) {
            cache()->flush();
        }
        unset($_GET['design_preview'], $_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD']);
        $this->resetRequestSingleton();
        if ($this->savedScriptName !== null) {
            $_SERVER['SCRIPT_NAME'] = $this->savedScriptName;
        }
        $this->restorePreviewKey();

        parent::tearDown();
    }

    /**
     * A design package in the real extensions/ tree, inactive unless told
     * otherwise. Returns its dir.
     *
     * @param array<string,string> $templates name => body, written under templates/
     * @param array<string,string> $components name => body, under components/
     */
    private function writePackage(string $slugKey, array $templates = [], array $components = [], bool $activated = false): string
    {
        $slug = 'zzdp' . $slugKey . $this->run;
        $dir = BASE_PATH . '/extensions/' . $slug;
        $this->packages[] = $slug;

        mkdir($dir, 0777, true);
        file_put_contents($dir . '/extension.json', (string) json_encode([
            'name' => 'Preview fixture ' . $slugKey,
            'slug' => $slug,
            'version' => '1.0.0',
            'description' => 'Test fixture.',
            'author' => 'test',
            'license' => 'MIT',
            'gestalt_min_version' => '0.1.0',
            'templates' => 'templates',
            'components' => 'components',
        ]));
        if ($templates !== []) {
            mkdir($dir . '/templates', 0777, true);
            foreach ($templates as $name => $body) {
                file_put_contents($dir . '/templates/' . $name . '.php', $body . "\n");
            }
        }
        if ($components !== []) {
            mkdir($dir . '/components', 0777, true);
            foreach ($components as $name => $body) {
                file_put_contents($dir . '/components/' . $name . '.php', $body . "\n");
            }
        }

        if ($activated) {
            $settings = is_file($this->settingsFile)
                ? (array) json_decode((string) file_get_contents($this->settingsFile), true)
                : [];
            $settings[$slug] = ['activated' => true];
            file_put_contents($this->settingsFile, (string) json_encode($settings));
        }

        ExtensionManager::instance()->discover();

        return $slug;
    }

    private function templateFile(string $name): ?string
    {
        $router = new Router(Request::create());
        $method = new \ReflectionMethod($router, 'templateFile');

        return $method->invoke($router, $name);
    }

    // ── the door itself ─────────────────────────────────────────────────────

    public function testAnInactiveDesignAnswersThroughThePreviewState(): void
    {
        $slug = $this->writePackage('p', ['zzdp-home-' . $this->run => "<?php echo 'PREVIEW-PACKAGE';"]);
        $this->assertNull($this->templateFile('zzdp-home-' . $this->run), 'installed, inactive, inert — the switch contract');

        DesignPreview::begin(Preview::designToken($slug));

        $resolved = $this->templateFile('zzdp-home-' . $this->run);
        $this->assertNotNull($resolved, 'the signed preview resolves through the inactive package');
        $this->assertSame(
            realpath(BASE_PATH . '/extensions/' . $slug . '/templates/zzdp-home-' . $this->run . '.php'),
            $resolved
        );
    }

    public function testTheNextRequestWithoutTheTokenRendersTheLiveDesign(): void
    {
        // Per-request resolution is the product promise: the state answers
        // one dispatch, not the installation. The live design here is an
        // ACTIVE package (the real product shape post-DES-06); the next
        // request without the token falls back to it — no restart, and
        // the settings store never moved.
        $livePkg = $this->writePackage('l', ['zzdp-home-' . $this->run => "<?php echo 'LIVE-DESIGN';"], [], true);
        $previewPkg = $this->writePackage('p', ['zzdp-home-' . $this->run => "<?php echo 'PREVIEW-PACKAGE';"]);

        $this->assertStringContainsString('/' . $livePkg . '/', (string) $this->templateFile('zzdp-home-' . $this->run), 'the live chain starts on the active package');

        DesignPreview::begin(Preview::designToken($previewPkg));
        $this->assertStringContainsString('/' . $previewPkg . '/', (string) $this->templateFile('zzdp-home-' . $this->run));

        DesignPreview::end();

        $this->assertStringContainsString(
            '/' . $livePkg . '/',
            (string) $this->templateFile('zzdp-home-' . $this->run),
            'the live design answers again, no restart, no settings change'
        );
    }

    // ── R1 precedence with the preview inserted ─────────────────────────────

    public function testTheSiteOverrideBeatsThePreviewPackage(): void
    {
        // Decision 0067 R1, verbatim: "site/ override → ..." — the preview
        // inserts AFTER the site layer, never before it. The installation's
        // own override stands.
        $slug = $this->writePackage('p', ['zzdp-home-' . $this->run => "<?php echo 'PREVIEW-PACKAGE';"]);
        $live = BASE_PATH . '/site/templates/zzdp-home-' . $this->run . '.php';
        file_put_contents($live, "<?php echo 'SITE-OVERRIDE';\n");
        $this->scratch[] = $live;

        DesignPreview::begin(Preview::designToken($slug));

        $this->assertSame(realpath($live), $this->templateFile('zzdp-home-' . $this->run));
    }

    public function testThePreviewPackageBeatsTheActiveChain(): void
    {
        // "... → active design extensions in activation order": the variant
        // under preview takes that slot for the previewing request.
        $active = $this->writePackage('a', ['zzdp-home-' . $this->run => "<?php echo 'ACTIVE-PACKAGE';"], [], true);
        $preview = $this->writePackage('p', ['zzdp-home-' . $this->run => "<?php echo 'PREVIEW-PACKAGE';"]);

        $resolved = $this->templateFile('zzdp-home-' . $this->run);
        $this->assertStringContainsString('/' . $active . '/', (string) $resolved, 'without a token the active package answers');

        DesignPreview::begin(Preview::designToken($preview));

        $this->assertStringContainsString(
            '/' . $preview . '/',
            (string) $this->templateFile('zzdp-home-' . $this->run),
            'the previewed package wins the design slot for this request'
        );
    }

    public function testTheComponentDoorFollowsTheSamePrecedence(): void
    {
        $comp = 'zzdp-comp-' . $this->run;
        $siteFile = SITE_COMPONENTS_DIR . '/' . $comp . '.php';
        $slug = $this->writePackage('p', [], [$comp => "<?php echo 'PREVIEW-COMPONENT';"]);

        // package answers (active chain slot)
        DesignPreview::begin(Preview::designToken($slug));
        $this->assertSame('PREVIEW-COMPONENT', component($comp));

        // and the site override still beats it (R1)
        file_put_contents($siteFile, "<?php echo 'SITE-COMPONENT';\n");
        $this->scratch[] = $siteFile;
        $this->assertSame('SITE-COMPONENT', component($comp));
    }

    // ── refusals ────────────────────────────────────────────────────────────

    public function testAForgedOrExpiredTokenNeverBeginsThePreview(): void
    {
        $slug = $this->writePackage('p', ['zzdp-home-' . $this->run => "<?php echo 'PREVIEW-PACKAGE';"]);

        DesignPreview::begin('1780000000.' . str_repeat('0', 64));
        $this->assertFalse(DesignPreview::active());

        DesignPreview::begin(Preview::designToken($slug, -5));
        $this->assertFalse(DesignPreview::active(), 'the expired door stays shut');

        $this->assertNull($this->templateFile('zzdp-home-' . $this->run), 'and the package stays inert');
    }

    public function testAValidTokenForAnUnknownOrNondesignSlugIsRefused(): void
    {
        DesignPreview::begin(Preview::designToken('zzdpghost' . $this->run));
        $this->assertFalse(DesignPreview::active(), 'a signature over a slug that is not installed opens nothing');

        $plain = 'zzdpplain' . $this->run;
        $dir = BASE_PATH . '/extensions/' . $plain;
        $this->packages[] = $plain;
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/extension.json', (string) json_encode([
            'name' => 'Plain fixture', 'slug' => $plain, 'version' => '1.0.0',
            'description' => 'Test fixture.', 'author' => 'test', 'license' => 'MIT',
            'gestalt_min_version' => '0.1.0',
        ]));
        ExtensionManager::instance()->discover();

        DesignPreview::begin(Preview::designToken($plain));
        $this->assertFalse(DesignPreview::active(), 'the preview is a design category (0066), not a door for any package');
    }

    // ── no writes, no state ─────────────────────────────────────────────────

    public function testThePreviewNeverTouchesTheSettingsStore(): void
    {
        $slug = $this->writePackage('p', ['zzdp-home-' . $this->run => "<?php echo 'PREVIEW-PACKAGE';"]);
        $before = is_file($this->settingsFile) ? (string) file_get_contents($this->settingsFile) : null;

        DesignPreview::begin(Preview::designToken($slug));
        $this->assertNotNull($this->templateFile('zzdp-home-' . $this->run));
        DesignPreview::end();

        $after = is_file($this->settingsFile) ? (string) file_get_contents($this->settingsFile) : null;
        $this->assertSame($before, $after, 'R4 in the preview direction: nothing the preview does writes state');
        $this->assertFalse(
            (bool) (ExtensionManager::instance()->get($slug)?->isActivated()),
            'the package is still inactive after previewing it'
        );
    }

    // ── the guards on the wire ──────────────────────────────────────────────

    public function testAPreviewResponseCarriesNoindexAndTheLiveResponseDoesNot(): void
    {
        $slug = $this->writePackage('p', ['zzdp-home-' . $this->run => "<?php echo 'PREVIEW-PACKAGE';"]);
        $this->makePageFixture('zzdp-home-' . $this->run);

        // The wire shape of a real request: the Request singleton must be
        // this request's (RequestTest's reset pattern), and SCRIPT_NAME is
        // the web entry point's, not the phpunit binary's.
        $this->resetRequestSingleton();
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_GET['design_preview'] = Preview::designToken($slug);
        $_SERVER['REQUEST_URI'] = '/zzdp-home-' . $this->run;

        $response = (new Router(Request::create()))->dispatch();

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('PREVIEW-PACKAGE', $response->body());
        $this->assertStringContainsString('noindex', $response->getHeaders()['X-Robots-Tag'] ?? '', 'the protected-media precedent rides the preview');

        unset($_GET['design_preview']);
        $this->resetRequestSingleton();
        // The live answer is planted at the site layer, so this leg is
        // hermetic (no dependence on starter-design trust state at this
        // point in the process) and it measures R1 on the wire: without
        // the token the page resolves through the site template, and the
        // inactive package stays inactive.
        $siteTpl = SITE_TEMPLATES_DIR . '/zzdp-home-' . $this->run . '.php';
        file_put_contents($siteTpl, "<?php echo 'LIVE-DESIGN';\n");
        $this->scratch[] = $siteTpl;
        $live = (new Router(Request::create()))->dispatch();
        $this->assertSame(200, $live->status());
        $this->assertStringContainsString('LIVE-DESIGN', $live->body());
        $this->assertStringNotContainsString('PREVIEW-PACKAGE', $live->body(), 'without the token the live chain answers — the package stays inert');
        $this->assertFalse($live->hasHeader('X-Robots-Tag'));
    }

    public function testPreviewResponsesNeverEnterThePageCache(): void
    {
        // renderCached is the page-cache surface (its key hashes the
        // resolved template file). The bypass is state-driven: while a
        // preview answers, neither read nor write touches the store —
        // proven by changing the template under a live cache and seeing
        // the new body immediately.
        $slug = $this->writePackage('p', ['zzdp-surface-' . $this->run => "<?php echo 'SURFACE';"]);
        $tpl = 'zzdp-cached-' . $this->run;
        $tplFile = SITE_TEMPLATES_DIR . '/' . $tpl . '.php';
        file_put_contents($tplFile, "<?php echo 'CACHE-V1';\n");
        $this->scratch[] = $tplFile;

        $pageDir = CONTENT_DIR . '/99.' . $tpl;
        $this->contentDirs[] = $pageDir;
        mkdir($pageDir, 0777, true);
        file_put_contents($pageDir . '/index.md', "---\ntitle: DP Cache\ntemplate: " . $tpl . "\n---\n");
        $page = new Page($pageDir, $tpl, null, 'en');

        DesignPreview::begin(Preview::designToken($slug));

        $this->assertSame('CACHE-V1', \gestalt\render()->renderCached($page), 'the first preview render happens outside the store');

        file_put_contents($tplFile, "<?php echo 'CACHE-V2';\n");
        $this->assertSame('CACHE-V2', \gestalt\render()->renderCached($page), 'a preview read never hits the cache and a preview render never fills it');

        // And the store still serves the live shape after the preview ends.
        DesignPreview::end();
        file_put_contents($tplFile, "<?php echo 'CACHE-V3';\n");
        $this->assertSame('CACHE-V3', \gestalt\render()->renderCached($page), 'live render fills the cache');
        file_put_contents($tplFile, "<?php echo 'CACHE-V4';\n");
        $this->assertSame('CACHE-V3', \gestalt\render()->renderCached($page), 'the live cache was armed by the live render only');
    }

    public function testDesignPreviewDoesNotRevealDraftEntries(): void
    {
        // "A preview token is not an auth token": the design preview changes
        // presentation only — the entry publication gate stays a separate door.
        $collectionDir = CONTENT_COLLECTIONS_DIR . '/zzdp-coll-' . $this->run;
        $this->contentDirs[] = $collectionDir;
        mkdir($collectionDir, 0777, true);
        file_put_contents($collectionDir . '/_config.yml', implode("\n", [
            'name: zzdp-coll-' . $this->run,
            'entryTemplate: zzdp-entry-' . $this->run,
            '',
        ]));
        file_put_contents($collectionDir . '/draft.md', "---\ntitle: DP Draft\nstatus: draft\n---\nDP draft body");
        file_put_contents($collectionDir . '/pub.md', "---\ntitle: DP Pub\nstatus: published\n---\nDP pub body");

        $tpl = 'zzdp-entry-' . $this->run;
        $slug = $this->writePackage('p', [$tpl => "<?php echo 'DP-ENTRY:' . \$entry->slug();"]);

        $_GET['design_preview'] = Preview::designToken($slug);
        DesignPreview::begin($_GET['design_preview']);

        $router = new Router(Request::create());
        $call = new \ReflectionMethod($router, 'renderEntry');

        $pub = $call->invoke($router, new Collection('zzdp-coll-' . $this->run), 'pub');
        $this->assertSame(200, $pub->status(), 'published entries render through the previewed design');
        $this->assertStringContainsString('DP-ENTRY:pub', $pub->body());

        $draft = $call->invoke($router, new Collection('zzdp-coll-' . $this->run), 'draft');
        $this->assertSame(404, $draft->status(), 'the design preview is not an entry preview — drafts stay hidden');
    }

    // ── fixture helpers ─────────────────────────────────────────────────────

    private function resetRequestSingleton(): void
    {
        (new \ReflectionProperty(Request::class, 'instance'))->setValue(null, null);
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    private function makePageFixture(string $templateName): void
    {
        $dir = CONTENT_DIR . '/99.' . $templateName;
        $this->contentDirs[] = $dir;
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/index.md', "---\ntitle: DP Home\ntemplate: " . $templateName . "\n---\n");
    }
}
