<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\Events;
use gestalt\ExtensionManager;
use gestalt\HookNames;
use PHPUnit\Framework\TestCase;

/**
 * A declared `templates` directory overrides through the filter chain, with
 * no package code at all (v1.3 TASK-14).
 *
 * Decision 0010 is the house rule this rides: behavior delivered by config,
 * zero template code in consuming packages. The manifest names the
 * directory; Core registers the lookup listener itself — a design author
 * writes template files, not PHP.
 *
 * Fixture mechanics are ExtensionHookLoadOnceTest's: own temp instance,
 * repository extensions/ never touched.
 */
final class ExtensionTemplateOverrideTest extends TestCase
{
    private string $instanceDir = '';

    private string $extensionsDir = '';

    private string $slug = '';

    /**
     * Run-unique template name. A shared name ("news") would make these
     * pins depend on which OTHER test class registered a live design
     * listener into the process-global Events table first — under R1's
     * defer order the first listener answering a name wins, so the probe
     * must answer a name only it ships (the product tree ships "news").
     */
    private string $tpl = '';

    protected function setUp(): void
    {
        $uniq = substr(md5(uniqid('', true)), 0, 8);

        $this->instanceDir = sys_get_temp_dir() . '/gestalt-design-' . $uniq;
        $this->extensionsDir = $this->instanceDir . '/extensions';
        $this->slug = 'designprobe' . $uniq;
        $this->tpl = 'zzprobetpl' . $uniq;

        mkdir($this->extensionsDir . '/' . $this->slug . '/templates', 0777, true);
        file_put_contents(
            $this->extensionsDir . '/' . $this->slug . '/templates/' . $this->tpl . '.php',
            "<?php // design override\n"
        );
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->instanceDir));
    }

    private function writeManifest(string $templatesValue = 'templates'): void
    {
        file_put_contents($this->extensionsDir . '/' . $this->slug . '/extension.json', json_encode([
            'name' => 'Design Probe',
            'slug' => $this->slug,
            'version' => '1.0.0',
            'gestalt_min_version' => '0.1.0',
            'templates' => $templatesValue,
        ], JSON_PRETTY_PRINT));
    }

    private function writeActivated(): void
    {
        file_put_contents(
            $this->extensionsDir . '/.settings.json',
            json_encode([$this->slug => ['activated' => true]], JSON_PRETTY_PRINT)
        );
    }

    private function manager(): ExtensionManager
    {
        $reflection = new \ReflectionClass(ExtensionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();

        foreach ([
            'extensionsDir' => $this->extensionsDir,
            'settingsFile' => $this->extensionsDir . '/.settings.json',
            'userStateFile' => $this->instanceDir . '/.data/extension-user-state.json',
        ] as $property => $value) {
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        return $manager;
    }

    public function testAnAlreadyResolvedSiteAnswerBeatsThePackageDirectory(): void
    {
        // Decision 0067 R1, the sentence: "site/ override → active design
        // extensions in activation order". The TASK-14-era version of this
        // pin let the package directory overwrite an already-resolved site
        // answer — the DES-07 probe measured it on a live tree (a planted
        // site/templates override lost to the package). The flip is the
        // rule, not the probe: the directory half answers only while the
        // chain has answered nothing yet.
        $this->writeManifest();
        $this->writeActivated();

        $default = '/some/site/templates/' . $this->tpl . '.php';
        $filtered = $this->manager()->filterEvent(HookNames::TEMPLATE_FILE, $default, ['name' => $this->tpl]);

        $this->assertSame(
            $default,
            $filtered,
            'the site layer stands — a package never overwrites a resolved answer'
        );
    }

    public function testThePackageDirectoryAnswersWhenNothingResolvedYet(): void
    {
        $this->writeManifest();
        $this->writeActivated();

        $filtered = $this->manager()->filterEvent(HookNames::TEMPLATE_FILE, null, ['name' => $this->tpl]);

        $this->assertSame(
            realpath($this->extensionsDir . '/' . $this->slug . '/templates/' . $this->tpl . '.php'),
            $filtered,
            'with the site layer silent, the activated package answers'
        );
    }

    public function testADeactivatedDesignNeverOverrides(): void
    {
        $this->writeManifest();
        // No .settings.json — the extension is installed but not activated.

        $default = '/some/site/templates/' . $this->tpl . '.php';
        $filtered = $this->manager()->filterEvent(HookNames::TEMPLATE_FILE, $default, ['name' => $this->tpl]);

        $this->assertSame($default, $filtered, 'inactive packages are inert (the switch contract)');
    }

    public function testATemplateTheDesignDoesNotShipKeepsTheDefault(): void
    {
        $this->writeManifest();
        $this->writeActivated();

        $default = '/some/site/templates/' . $this->tpl . '-absent.php';
        $filtered = $this->manager()->filterEvent(HookNames::TEMPLATE_FILE, $default, ['name' => $this->tpl . '-absent']);

        $this->assertSame($default, $filtered, 'a design extension that is silent about a template changes nothing');
    }

    public function testAMissingNameLeavesTheValueAlone(): void
    {
        $this->writeManifest();
        $this->writeActivated();

        $default = '/some/site/templates/' . $this->tpl . '.php';
        $filtered = $this->manager()->filterEvent(HookNames::TEMPLATE_FILE, $default, []);

        $this->assertSame($default, $filtered);
    }

    public function testANameThatWalksOutIsRefusedByTheLookup(): void
    {
        $this->writeManifest();
        $this->writeActivated();

        // A real file one level up — without the name gate, the name
        // "../escape" would resolve to it. A phantom target would let a
        // missing-gate mutant survive on is_file() alone.
        file_put_contents(
            $this->extensionsDir . '/' . $this->slug . '/escape.php',
            "<?php // outside the declared directory\n"
        );

        $default = '/some/site/templates/x.php';
        $walkOut = $this->manager()->filterEvent(
            HookNames::TEMPLATE_FILE,
            $default,
            ['name' => '../escape']
        );
        $this->assertSame($default, $walkOut, 'the name is content and content is never trusted');
    }

    public function testAManifestPointingOutsideThePackageIsInertAtRuntime(): void
    {
        // The manifest value stays honest ("templates") — the directory
        // itself is a symlink to another tree (a ZIP install carries it in).
        // Containment is re-derived on every lookup (the C23 rule: the
        // boundary lives at each gate, not one).
        //
        // A second untouched slug: the setUp fixture stat-ed the first
        // slug's templates path as a real directory, and PHP's realpath
        // cache then answers a hot swap with the stale entry (measured
        // 2026-12-11) — a test-only artifact. The install-shaped attack
        // (symlink from the moment the package exists) is the real one.
        $slug = $this->slug . 'x';
        $dir = $this->extensionsDir . '/' . $slug;
        $evil = $this->instanceDir . '/evil';
        mkdir($dir, 0777, true);
        mkdir($evil, 0777, true);
        file_put_contents($evil . '/news.php', "<?php // not this package\n");
        $this->assertTrue(symlink($evil, $dir . '/templates'), 'the escape is a symlinked templates dir');

        file_put_contents($dir . '/extension.json', json_encode([
            'name' => 'Design Escape Probe',
            'slug' => $slug,
            'version' => '1.0.0',
            'gestalt_min_version' => '0.1.0',
            'templates' => 'templates',
        ]));
        file_put_contents(
            $this->extensionsDir . '/.settings.json',
            json_encode([$slug => ['activated' => true]], JSON_PRETTY_PRINT)
        );

        $default = '/some/site/templates/' . $this->tpl . '.php';
        $filtered = $this->manager()->filterEvent(HookNames::TEMPLATE_FILE, $default, ['name' => $this->tpl]);

        $this->assertSame($default, $filtered, 'the resolved directory never leaves the package, symlink or not');
    }

    public function testTheLookupRegistersOnceAcrossRepeatedDispatches(): void
    {
        $this->writeManifest();
        $this->writeActivated();
        $manager = $this->manager();

        $default = realpath($this->extensionsDir . '/' . $this->slug . '/templates/' . $this->tpl . '.php');
        $before = count($this->designListeners());

        $first = $manager->filterEvent(HookNames::TEMPLATE_FILE, null, ['name' => $this->tpl]);
        $second = $manager->filterEvent(HookNames::TEMPLATE_FILE, null, ['name' => $this->tpl]);

        // C34 load-once discipline applies to this listener too: every
        // dispatch resolves, but one package registers one lookup.
        $this->assertSame($default, $first);
        $this->assertSame($default, $second);
        $this->assertSame($before + 1, count($this->designListeners()), 'one listener per package, not per dispatch');
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function designListeners(): array
    {
        // Listeners registered by THIS probe are identifiable because the
        // scratch package path appears in their closure scope.
        $marker = $this->extensionsDir;
        return array_values(array_filter(
            Events::getListeners(HookNames::TEMPLATE_FILE),
            static function (array $listener) use ($marker): bool {
                return $listener['listener'] instanceof \Closure
                    && self::closureMentions($listener['listener'], $marker);
            }
        ));
    }

    private static function closureMentions(\Closure $closure, string $marker, int $depth = 0): bool
    {
        if ($depth > 2) {
            return false;
        }
        foreach ((new \ReflectionFunction($closure))->getStaticVariables() as $var) {
            if (is_string($var) && str_contains($var, $marker)) {
                return true;
            }
            if ($var instanceof \Closure && self::closureMentions($var, $marker, $depth + 1)) {
                return true;
            }
        }

        return false;
    }
}
