<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\Application;
use gestalt\ExtensionManager;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * DES-06 — the shipped starter design is a default-activated package.
 *
 * The pilot moves the product's presentation (templates, components, css)
 * out of `site/` into `extensions/default-design/`. R1's chain says the
 * design resolves at runtime, and R4 keeps activation as settings state —
 * but a fresh installation has no settings file, and an installation whose
 * pages answer "No template found" is a broken product. So the package
 * declares an activation DEFAULT (`"default_activated": true`), and the
 * default only fires for packages on the operator's trust list
 * (`extensions.verified`, decision 0031 §2): an installed package cannot
 * make itself live without the operator's act, the same rule that keeps
 * `verified` out of the manifest's reach (audit SEC-3, decision 0064's
 * operator-owned trust anchor). Explicit state always wins — deactivate
 * is final until activate.
 *
 * Fixture mechanics are ExtensionTrustTest's: isolated tree, config set and
 * restored through the Application seam.
 */
final class StarterDesignActivationTest extends TestCase
{
    private string $instanceDir = '';

    private string $extensionsDir = '';

    /** @var array<string, mixed>|null the app config as found, for restore */
    private ?array $savedConfig = null;

    protected function setUp(): void
    {
        $this->instanceDir = sys_get_temp_dir() . '/gestalt-des06-' . substr(uniqid(), -8);
        $this->extensionsDir = $this->instanceDir . '/extensions';
        mkdir($this->extensionsDir, 0777, true);

        $property = new ReflectionProperty(Application::class, 'config');
        $this->savedConfig = (array) $property->getValue(app());
    }

    protected function tearDown(): void
    {
        $property = new ReflectionProperty(Application::class, 'config');
        if ($this->savedConfig !== null) {
            $property->setValue(app(), $this->savedConfig);
        }

        exec('rm -rf ' . escapeshellarg($this->instanceDir));
    }

    /** @param array<string, mixed> $overrides */
    private function writePackage(string $slug, array $overrides = []): void
    {
        $dir = $this->extensionsDir . '/' . $slug;
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($dir . '/extension.json', (string) json_encode(array_merge([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'version' => '1.0.0',
            'description' => 'Fixture.',
            'author' => 'test',
            'license' => 'MIT',
            'gestalt_min_version' => '0.1.0',
        ], $overrides)));
    }

    /** @param list<string> $slugs */
    private function withVerified(array $slugs): void
    {
        $property = new ReflectionProperty(Application::class, 'config');
        $config = (array) $property->getValue(app());
        $config['extensions']['verified'] = $slugs;
        $property->setValue(app(), $config);
    }

    private function manager(): ExtensionManager
    {
        $reflection = new \ReflectionClass(ExtensionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();

        foreach ([
            'extensionsDir' => $this->extensionsDir,
            'settingsFile' => $this->extensionsDir . '/.settings.json',
            'userStateFile' => $this->instanceDir . '/.user-state.json',
        ] as $property => $value) {
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        return $manager;
    }

    // ── the default, gated by the trust list ───────────────────────────────

    public function testATrustedDefaultActivatedPackageIsLiveWithoutAnySettings(): void
    {
        $this->writePackage('starterdesign', ['default_activated' => true]);
        $this->withVerified(['starterdesign']);

        $extension = $this->manager()->discover()['starterdesign'] ?? null;

        $this->assertNotNull($extension);
        $this->assertTrue(
            $extension->isActivated(),
            'the shipped starter design answers on a fresh install — no settings file, no act'
        );
    }

    public function testTheActivationDefaultNeedsTheTrustList(): void
    {
        // An installed package cannot make itself live: the manifest may ask,
        // only the operator's config decides (SEC-3's shape, 0064's anchor).
        $this->writePackage('intruder', ['default_activated' => true]);
        $this->withVerified([]);

        $extension = $this->manager()->discover()['intruder'] ?? null;

        $this->assertNotNull($extension);
        $this->assertFalse($extension->isActivated(), 'an unverified package never self-activates');
    }

    public function testAnOrdinaryPackageStillShipsInactive(): void
    {
        // hello-world's rule stands: no default asked, no activation.
        $this->writePackage('plain');
        $this->withVerified(['plain']);

        $extension = $this->manager()->discover()['plain'] ?? null;

        $this->assertNotNull($extension);
        $this->assertFalse($extension->isActivated(), 'the ordinary extension rule is untouched');
    }

    public function testAnExplicitDeactivationBeatsTheDefault(): void
    {
        // R4: state lives in the settings store; deactivate is final.
        $this->writePackage('starterdesign', ['default_activated' => true]);
        $this->withVerified(['starterdesign']);
        file_put_contents(
            $this->extensionsDir . '/.settings.json',
            (string) json_encode(['starterdesign' => ['activated' => false]])
        );

        $extension = $this->manager()->discover()['starterdesign'] ?? null;

        $this->assertNotNull($extension);
        $this->assertFalse($extension->isActivated(), 'ext:deactivate sticks against the default');
    }

    public function testTheDefaultActivatedPackageIsWiredIntoTheTemplateFilter(): void
    {
        // DES-06's real discovery: activation state must be RESOLVED state
        // everywhere. The hook wiring gated on the raw settings file, so a
        // default-activated design was "activated" to the Router but never
        // heard by the template.file filter — pages answered 404. The
        // wiring must follow the Extension's resolved state, not the file.
        $dir = $this->extensionsDir . '/starterdesign';
        mkdir($dir . '/templates', 0777, true);
        file_put_contents($dir . '/templates/home.php', 'x');
        $this->writePackage('starterdesign', ['default_activated' => true, 'templates' => 'templates']);
        $this->withVerified(['starterdesign']);

        $filtered = $this->manager()->filterEvent(
            \gestalt\HookNames::TEMPLATE_FILE,
            null,
            ['name' => 'home']
        );

        $this->assertSame(
            realpath($dir . '/templates/home.php'),
            is_string($filtered) ? realpath($filtered) : $filtered,
            'the fresh-install design answers the template filter without any settings file'
        );
    }

    // ── the manifest gate ──────────────────────────────────────────────────

    public function testTheGateAcceptsABooleanActivationDefault(): void
    {
        $errors = \gestalt\ManifestValidator::validateExtensionManifest([
            'name' => 'P', 'slug' => 'p', 'version' => '1.0.0', 'default_activated' => true,
        ]);

        $this->assertTrue($errors['valid'], implode('; ', $errors['errors']));
    }

    public function testTheGateRefusesANonBooleanActivationDefault(): void
    {
        foreach (['yes', 1, [], 'true'] as $value) {
            $errors = \gestalt\ManifestValidator::validateExtensionManifest([
                'name' => 'P', 'slug' => 'p', 'version' => '1.0.0', 'default_activated' => $value,
            ]);
            $this->assertFalse($errors['valid'], 'the gate must refuse default_activated = ' . var_export($value, true));
        }
    }

    // ── the shipped pilot package (product tree) ───────────────────────────

    public function testTheShippedStarterDesignPackageCarriesThePilotTree(): void
    {
        $root = dirname(__DIR__, 3);
        $pkg = $root . '/extensions/default-design';

        $manifest = json_decode((string) file_get_contents($pkg . '/extension.json'), true);

        $this->assertSame('default-design', $manifest['slug']);
        $this->assertTrue($manifest['default_activated'], 'the starter design activates out of the box');
        $this->assertSame('templates', $manifest['templates']);
        $this->assertSame('components', $manifest['components']);
        $this->assertContains('css', $manifest['assets']);

        foreach (['templates/default.php', 'components/head.php', 'css/base.css'] as $file) {
            $this->assertFileExists($pkg . '/' . $file, 'the pilot moved ' . $file . ' into the package');
        }
    }

    public function testTheProductSiteCarriesOnlyOverrideResidue(): void
    {
        // D1 with the pilot done: site/templates and site/components exist as
        // the deliberate-override doors, and ship no PHP of their own.
        $root = dirname(__DIR__, 3);

        foreach (['site/templates', 'site/components'] as $dir) {
            $this->assertDirectoryExists($root . '/' . $dir, 'the override door exists');
            $php = glob($root . '/' . $dir . '/*.php') ?: [];
            $this->assertSame([], $php, $dir . ' must ship empty — the design is the package now: ' . implode(', ', $php));
        }
    }

    public function testTheExampleConfigNamesTheStarterDesignAsTrusted(): void
    {
        // The verified list is the tracked list naming the release's bundled
        // slugs — without this line the fresh-install default never fires.
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/site/config.example.php');

        $this->assertMatchesRegularExpression(
            "/'verified'\s*=>\s*\[[^\]]*'default-design'/",
            $source,
            'config.example.php must trust default-design (the activation default is gated by it)'
        );
    }
}
