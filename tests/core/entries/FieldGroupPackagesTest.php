<?php

declare(strict_types=1);

namespace gestalt\tests\core\entries;

use gestalt\Blueprint;
use gestalt\FieldGroupRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Field groups from activated packages, plus the bundled example groups
 * (v1.3 TASK-05's open edges, measured 2026-12-11: the registry loaded
 * site/fields/*.yml only; the packages' half — the manifest `field_groups`
 * key — was unimplemented, and site/fields shipped only .gitkeep, so the
 * mechanism the row calls core had no user in the shipped product at all).
 *
 * The rules this file pins:
 *   - an ACTIVATED package's declared group registers at load();
 *   - a DEACTIVATED package registers nothing (deactivated means inert —
 *     AGENTS.md, the same rule hooks obey);
 *   - the project's own site/fields file WINS over a package's group of the
 *     same slug — a package may add, not hijack, project structure;
 *   - a manifest path escaping the package never opens a file (the validator
 *     gate is install-time; a hand-copied package bypasses it, so the loader
 *     re-gates);
 *   - the shipped product carries seo, author and social (AC 5.2) and a
 *     blueprint `extends: [seo]` expands against them.
 */
final class FieldGroupPackagesTest extends TestCase
{
    /** @var list<string> scratch dirs to clean */
    private array $scratch = [];

    protected function tearDown(): void
    {
        foreach ($this->scratch as $dir) {
            $this->rrmdir($dir);
        }
        $this->scratch = [];
    }

    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            is_dir("$dir/$entry") ? $this->rrmdir("$dir/$entry") : unlink("$dir/$entry");
        }
        rmdir($dir);
    }

    private function registry(string $fieldsDir, string $packagesDir): FieldGroupRegistry
    {
        $ref = new \ReflectionClass(FieldGroupRegistry::class);
        $registry = $ref->newInstanceWithoutConstructor();
        $ref->getProperty('groupsDir')->setValue($registry, $fieldsDir);
        $ref->getProperty('packagesDir')->setValue($registry, $packagesDir);
        $ref->getProperty('loaded')->setValue($registry, false);
        return $registry;
    }

    /**
     * @param array<string,bool> $activated slug => activated
     */
    private function makePackage(
        string $packagesDir,
        string $slug,
        array $groups,
        bool $activated
    ): void {
        mkdir("$packagesDir/$slug/field_groups", 0o777, true);
        foreach ($groups as $groupFile => $fieldsYaml) {
            file_put_contents("$packagesDir/$slug/field_groups/$groupFile", $fieldsYaml);
        }
        file_put_contents("$packagesDir/$slug/extension.json", json_encode([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'version' => '1.0.0',
            'field_groups' => $groups ? array_combine(
                array_map(fn (string $g): string => str_replace('.yml', '', $g), array_keys($groups)),
                array_map(fn (string $g): string => 'field_groups/' . $g, array_keys($groups))
            ) : (object) [],
        ]));

        $settings = [];
        if (is_file($packagesDir . '/.settings.json')) {
            $settings = json_decode((string) file_get_contents($packagesDir . '/.settings.json'), true) ?: [];
        }
        $settings[$slug] = ['activated' => $activated];
        file_put_contents($packagesDir . '/.settings.json', json_encode($settings));
    }

    public function testAnActivatedPackageRegistersItsDeclaredGroup(): void
    {
        $root = BASE_PATH . '/tests/tmp/fg-packages-' . uniqid();
        $this->scratch[] = $root;
        $fields = $root . '/fields';
        $packages = $root . '/extensions';
        mkdir($fields, 0o777, true);

        $this->makePackage($packages, 'seo-pack', ['seo.yml' => "fields:\n  seo_title:\n    type: text\n    label: SEO Title\n"], true);

        $registry = $this->registry($fields, $packages)->load();

        $this->assertTrue($registry->has('seo'), 'an activated package group must be registered');
        $this->assertSame('text', $registry->get('seo')['fields']['seo_title']['type']);
    }

    public function testADeactivatedPackageRegistersNothing(): void
    {
        $root = BASE_PATH . '/tests/tmp/fg-packages-' . uniqid();
        $this->scratch[] = $root;
        $fields = $root . '/fields';
        $packages = $root . '/extensions';
        mkdir($fields, 0o777, true);

        $this->makePackage($packages, 'seo-pack', ['seo.yml' => "fields:\n  seo_title:\n    type: text\n"], false);

        $registry = $this->registry($fields, $packages)->load();
        $this->assertFalse($registry->has('seo'), 'deactivated means inert — no groups either');
    }

    public function testADefaultActivatedTrustedPackageRegistersItsGroup(): void
    {
        // DES-06: activation is RESOLVED state everywhere. A shipped design
        // or field-pack with default_activated answers on a fresh install —
        // the registry's gate must follow the same rule the manager applies:
        // no settings entry, but trusted + default asked means active.
        $root = BASE_PATH . '/tests/tmp/fg-default-' . substr(uniqid(), -8);
        $this->scratch[] = $root;
        $fields = $root . '/fields';
        $packages = $root . '/extensions';
        mkdir($fields, 0o777, true);
        mkdir("$packages/seo-default/field_groups", 0o777, true);
        file_put_contents("$packages/seo-default/field_groups/seo.yml", "fields:\n  seo_title:\n    type: text\n    label: SEO Title\n");
        file_put_contents("$packages/seo-default/extension.json", json_encode([
            'name' => 'Seo Default',
            'slug' => 'seo-default',
            'version' => '1.0.0',
            'field_groups' => ['seo' => 'field_groups/seo.yml'],
            'default_activated' => true,
        ]));
        // No .settings.json — the fresh-install state.

        $property = new \ReflectionProperty(\gestalt\Application::class, 'config');
        $saved = (array) $property->getValue(app());
        $config = $saved;
        $config['extensions']['verified'] = ['seo-default'];
        $property->setValue(app(), $config);

        try {
            $registry = $this->registry($fields, $packages)->load();
            $this->assertTrue(
                $registry->has('seo'),
                'a trusted default-activated package registers its groups without any settings file'
            );

            // And without the trust list the same package is inert.
            $config['extensions']['verified'] = [];
            $property->setValue(app(), $config);
            $unguarded = $this->registry($fields, $packages)->load();
            $this->assertFalse($unguarded->has('seo'), 'an untrusted default self-activation registers nothing');
        } finally {
            $property->setValue(app(), $saved);
        }
    }

    public function testTheProjectFileWinsOverAPackageGroupOfTheSameSlug(): void
    {
        $root = BASE_PATH . '/tests/tmp/fg-packages-' . uniqid();
        $this->scratch[] = $root;
        $fields = $root . '/fields';
        $packages = $root . '/extensions';
        mkdir($fields, 0o777, true);
        file_put_contents($fields . '/seo.yml', "fields:\n  seo_title:\n    type: text\n    label: PROJECT\n");

        $this->makePackage($packages, 'seo-pack', ['seo.yml' => "fields:\n  seo_title:\n    type: text\n    label: PACKAGE\n"], true);

        $registry = $this->registry($fields, $packages)->load();
        $this->assertSame('PROJECT', $registry->get('seo')['fields']['seo_title']['label']);
    }

    public function testAManifestPathEscapingThePackageNeverOpensAFile(): void
    {
        $root = BASE_PATH . '/tests/tmp/fg-packages-' . uniqid();
        $this->scratch[] = $root;
        $fields = $root . '/fields';
        $packages = $root . '/extensions';
        mkdir($fields, 0o777, true);
        mkdir($packages, 0o777, true);
        // the escape target: a group file one level ABOVE the package
        mkdir($packages . '/innocent/field_groups', 0o777, true);
        file_put_contents($packages . '/outside.yml', "fields:\n  smuggled:\n    type: text\n");
        mkdir($packages . '/evil-pack', 0o777, true);
        file_put_contents($packages . '/evil-pack/extension.json', json_encode([
            'name' => 'Evil',
            'slug' => 'evil-pack',
            'version' => '1.0.0',
            'field_groups' => ['smuggle' => '../outside.yml'],
        ]));
        file_put_contents(
            $packages . '/.settings.json',
            json_encode(['evil-pack' => ['activated' => true]])
        );

        $registry = $this->registry($fields, $packages)->load();
        $this->assertFalse($registry->has('smuggle'), 'the loader re-gates what the install validator gates');
    }

    // ── The shipped product half: AC 5.2's example groups ──────────────

    public function testTheShippedProductCarriesTheThreeExampleGroups(): void
    {
        foreach (['seo', 'author', 'social'] as $slug) {
            $this->assertFileExists(BASE_PATH . '/site/fields/' . $slug . '.yml');
        }
    }

    public function testABlueprintExtendsTheBundledSeoGroup(): void
    {
        $registry = FieldGroupRegistry::instance();
        $registry->reset();
        $registry->load();

        $this->assertTrue($registry->has('seo'), 'the shipped site/fields/seo.yml must load into the registry');

        $bp = new Blueprint([
            'extends' => ['seo'],
            'fields' => ['body' => ['type' => 'markdown']],
        ]);
        $schema = $bp->formSchema();
        $this->assertArrayHasKey('seo_title', $schema);
        $this->assertArrayHasKey('seo_description', $schema);
        $this->assertArrayHasKey('seo_image', $schema);
        $this->assertArrayHasKey('body', $schema);

        // DES-17 (issue #542): the head reads the trio (head.php); the
        // shipped group carried a fourth field that feeds nothing — it
        // reddens here until removed. Engines ignore meta keywords, and
        // nothing in core, panel or the extension ever named the key.
        $this->assertArrayNotHasKey(
            'seo_keywords',
            $schema,
            'the bundled SEO group must not ship a field the head never reads'
        );

        $registry->reset();
    }
}
