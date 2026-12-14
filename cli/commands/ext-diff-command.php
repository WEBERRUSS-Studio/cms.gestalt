<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\ExtensionManager;
use ReflectionClass;

/**
 * ext:diff — compare the extension sets of two installations (STG-03).
 *
 * Promotion safety without a dashboard: point it at the staging tree and the
 * production tree before a forward sync and it answers slug, version and
 * activation drift between the two. Exit 0 = no drift, 1 = drift, 2 = a
 * directory is missing or the usage is short. `--json` is the agent shape:
 * stable keys, booleans as booleans, both sides' values side by side.
 *
 * The inventory is the same door ext:list reads — ExtensionManager::discover()
 * per directory — so the comparison sees exactly what each installation sees
 * (manifest, settings, the server-side allowlist), never a second opinion.
 */
class ExtDiffCommand extends Command
{
    public function getName(): string
    {
        return 'ext:diff';
    }

    public function getDescription(): string
    {
        return 'Compare two installations\' extension sets — slug, version, activation (exit 1 on drift)';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);

        $dirA = $positional[0] ?? null;
        $dirB = $positional[1] ?? null;
        if ($dirA === null || $dirB === null) {
            $console->error('usage: ext:diff <dir-a> <dir-b>');
            return 2;
        }
        foreach (['a' => $dirA, 'b' => $dirB] as $side => $dir) {
            if (!is_dir($dir)) {
                $console->error("extension directory not found: {$dir}");
                return 2;
            }
        }

        $a = $this->inventory($dirA);
        $b = $this->inventory($dirB);

        $onlyInA = array_values(array_diff(array_keys($a), array_keys($b)));
        $onlyInB = array_values(array_diff(array_keys($b), array_keys($a)));
        $changed = [];
        foreach (array_intersect(array_keys($a), array_keys($b)) as $slug) {
            $versionDrift = $a[$slug]['version'] !== $b[$slug]['version'];
            $activeDrift = $a[$slug]['activated'] !== $b[$slug]['activated'];
            if ($versionDrift || $activeDrift) {
                $changed[] = [
                    'slug' => $slug,
                    'version_a' => $a[$slug]['version'],
                    'version_b' => $b[$slug]['version'],
                    'activated_a' => $a[$slug]['activated'],
                    'activated_b' => $b[$slug]['activated'],
                ];
            }
        }

        $drift = $onlyInA !== [] || $onlyInB !== [] || $changed !== [];

        if (isset($flags['json'])) {
            $console->info((string) json_encode([
                'a' => $dirA,
                'b' => $dirB,
                'drift' => $drift,
                'only_in_a' => $onlyInA,
                'only_in_b' => $onlyInB,
                'changed' => $changed,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            return $drift ? 1 : 0;
        }

        if (!$drift) {
            $console->info('No drift: both installations carry the same extensions, versions and activation states.');
            return 0;
        }

        $console->info("Extension drift between {$dirA} and {$dirB}:");
        foreach ($onlyInA as $slug) {
            $console->info("  only in a: {$slug}");
        }
        foreach ($onlyInB as $slug) {
            $console->info("  only in b: {$slug}");
        }
        foreach ($changed as $row) {
            $slug = $row['slug'];
            if ($row['version_a'] !== $row['version_b']) {
                $console->info("  version:   {$slug} {$row['version_a']} -> {$row['version_b']}");
            }
            if ($row['activated_a'] !== $row['activated_b']) {
                $console->info(sprintf(
                    '  activated: %s %s -> %s',
                    $slug,
                    $row['activated_a'] ? 'active' : 'inactive',
                    $row['activated_b'] ? 'active' : 'inactive'
                ));
            }
        }
        return 1;
    }

    /**
     * The installation's own inventory: slug => version + activation, read
     * through the same discover() door ext:list reads. Each side gets its own
     * reflection-built manager (the ExtensionTrustTest pattern) so neither
     * tree's settings leak into the other.
     */
    private function inventory(string $dir): array
    {
        $reflection = new ReflectionClass(ExtensionManager::class);
        /** @var ExtensionManager $manager */
        $manager = $reflection->newInstanceWithoutConstructor();
        foreach ([
            'extensionsDir' => $dir,
            'settingsFile' => $dir . DIRECTORY_SEPARATOR . '.settings.json',
            'userStateFile' => $dir . DIRECTORY_SEPARATOR . '.data' . DIRECTORY_SEPARATOR . 'extension-user-state.json',
        ] as $property => $value) {
            $reflection->getProperty($property)->setValue($manager, $value);
        }

        $inventory = [];
        foreach ($manager->discover() as $slug => $extension) {
            $inventory[$slug] = [
                'version' => $extension->version(),
                'activated' => $extension->isActivated(),
            ];
        }
        return $inventory;
    }
}
