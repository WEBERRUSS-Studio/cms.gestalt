<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use PHPUnit\Framework\TestCase;

/**
 * DES-03 — the component resolution chain, one seam, the R1 sentence in full.
 *
 * Decision 0067 R1: "a template or component resolves: site/ override →
 * active design extensions in activation order → core/site default; nested
 * calls follow the same chain." The template half shipped early (TASK-14);
 * this is the component half: the manifest `components` key, and
 * Renderer::findComponent as the ONE call path — no caller-origin parameter,
 * no second door.
 *
 * The scenarios run in a subprocess against a fixture instance (the
 * UpdaterApplySideBehaviourTest harness shape): the constants bind the whole
 * core to the fixture, so ExtensionManager::instance() and the global
 * component() helper — the nested-call door every template and component
 * file uses — walk the same fixture-bound chain. Activation state is a file
 * read, so the deactivation scenario (its own fresh discovery) is the honest
 * answer to "stops resolving immediately".
 *
 * Activation order is the order ext:list prints: the discovery order of the
 * registry (scandir over the extensions dir) — the row's mechanic, pinned by
 * the slug pair below (the alphabetically earlier package wins).
 */
final class ComponentResolutionChainTest extends TestCase
{
    private string $instanceDir = '';

    private string $siteComponents = '';

    /** @var string unique suffix so slugs never collide with a parallel suite */
    private string $uniq = '';

    protected function setUp(): void
    {
        $this->uniq = substr(md5(uniqid('', true)), 0, 8);
        $this->instanceDir = sys_get_temp_dir() . '/gestalt-compgate-' . $this->uniq;
        $this->siteComponents = $this->instanceDir . '/site/components';

        mkdir($this->siteComponents, 0777, true);
        file_put_contents($this->siteComponents . '/card.php', "<?php echo 'SITE_CARD';");

        $this->package('a', ['shared.php' => 'A_SHARED', 'inner.php' => 'A_INNER', 'only-a.php' => 'A_ONLY', 'outer.php' => "<?php echo 'A_OUTER:' . component('inner');"]);
        $this->package('b', ['shared.php' => 'B_SHARED', 'inner.php' => 'B_INNER', 'card.php' => 'B_CARD']);

        $this->activate(['adesign' . $this->uniq, 'bdesign' . $this->uniq]);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->instanceDir));
    }

    private function package(string $letter, array $components): void
    {
        $dir = $this->instanceDir . '/extensions/' . $letter . 'design' . $this->uniq . '/components';
        mkdir($dir, 0777, true);
        foreach ($components as $name => $body) {
            file_put_contents($dir . '/' . $name, str_starts_with($body, '<?php') ? $body : "<?php echo '" . $body . "';");
        }

        file_put_contents(dirname($dir) . '/extension.json', json_encode([
            'name' => 'Design ' . $letter,
            'slug' => $letter . 'design' . $this->uniq,
            'version' => '1.0.0',
            'gestalt_min_version' => '0.1.0',
            'components' => 'components',
        ], JSON_PRETTY_PRINT));
    }

    /** @param list<string> $activated */
    private function activate(array $activated): void
    {
        $settings = [];
        foreach ($activated as $slug) {
            $settings[$slug] = ['activated' => true];
        }
        file_put_contents($this->instanceDir . '/extensions/.settings.json', json_encode($settings, JSON_PRETTY_PRINT));
    }

    /**
     * Run one lookup in a fixture-bound subprocess: constants first, so
     * Renderer, ExtensionManager::instance() and the component() helper all
     * belong to the fixture — then print the answer.
     *
     * @return array<string,mixed> the scenario's json report
     */
    private function lookup(string $name): array
    {
        $fixture = $this->instanceDir;
        $core = dirname(__DIR__, 3);
        $harness = $fixture . '/run-lookup.php';
        file_put_contents($harness, <<<PHP
            <?php
            define('BASE_PATH', '{$fixture}');
            define('BASE_URL', '');
            define('INSTANCE', '{$fixture}');
            define('CONTENT_DIR', BASE_PATH . '/content');
            define('SITE_DIR', BASE_PATH . '/site');
            define('PANEL_DIR', BASE_PATH . '/panel');
            define('UPLOADS_DIR', BASE_PATH . '/uploads');
            define('MEDIA_DIR', BASE_PATH . '/media');
            define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');
            define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');
            define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');
            define('SITE_TEMPLATES_DIR', SITE_DIR . '/templates');
            define('SITE_COMPONENTS_DIR', SITE_DIR . '/components');

            require_once '{$core}/core/autoloader.php';
            require_once '{$core}/core/version.php';
            require_once '{$core}/core/helpers.php';
            if (!defined('DEBUG')) { define('DEBUG', false); }

            \$result = component('{$name}');
            echo json_encode(['name' => '{$name}', 'result' => \$result === false ? null : \$result]), PHP_EOL;
            PHP);

        exec('php ' . escapeshellarg($harness) . ' 2>&1', $out);
        $decoded = json_decode(implode("\n", $out), true);
        $this->assertIsArray($decoded, 'the scenario did not report — raw output: ' . implode("\n", $out));

        return $decoded;
    }

    public function testTheSiteComponentOverridesEveryPackage(): void
    {
        $report = $this->lookup('card');

        $this->assertSame('SITE_CARD', $report['result'], 'site/components is the override — the R1 sentence starts here');
    }

    public function testAPackageSuppliesAComponentTheSiteLacks(): void
    {
        $report = $this->lookup('only-a');

        $this->assertSame('A_ONLY', $report['result']);
    }

    public function testTheEarlierActivatedPackageWinsOverTheLater(): void
    {
        // ext:list prints discovery order (scandir); 'adesign' precedes
        // 'bdesign', so the a package sits earlier in the chain.
        $report = $this->lookup('shared');

        $this->assertSame('A_SHARED', $report['result']);
    }

    public function testANestedCallInsideAPackageComponentFollowsTheSameChain(): void
    {
        // a/outer.php calls component('inner') — the global helper, the door
        // every package file uses. 'inner' exists in both packages; the same
        // activation-order rule answers, inside a package body.
        $report = $this->lookup('outer');

        $this->assertSame('A_OUTER:A_INNER', $report['result'], 'nested resolution re-enters the one chain');
    }

    public function testADeactivatedPackageStopsResolvingImmediately(): void
    {
        $this->activate(['bdesign' . $this->uniq]);

        $this->assertSame('B_SHARED', $this->lookup('shared')['result'], 'the later package answers once the earlier is off');
        $this->assertNull($this->lookup('only-a')['result'], 'nothing resolves out of an inert package');
        $this->assertNull($this->lookup('outer')['result'], 'the package body disappears with the package');
        $this->assertSame('B_INNER', $this->lookup('inner')['result'], 'and the remaining chain still answers');
    }

    public function testAnUnknownComponentStillAnswersFalseThroughTheChain(): void
    {
        $report = $this->lookup('no-such-component');

        $this->assertNull($report['result'], 'the false contract of component() survives the seam');
    }
}
