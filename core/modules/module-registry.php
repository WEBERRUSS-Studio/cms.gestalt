<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - module registry
 *
 * Core's knowledge of the module SHAPE, never of a named module (decision 0031 §2):
 * a module is a directory under modules/ whose module.json validates against the
 * manifest schema. The directory is the identity - a manifest whose slug disagrees
 * with its directory is refused. A module's collections map names the collections
 * it provides and where they live, co-located inside the module directory
 * (decision 0031 §2, PILLAR-02); the first claim of a collection name wins.
 */
class ModuleRegistry
{
    /** @var array<string, array{manifest: array<string, mixed>, path: string}> */
    private array $modules = [];

    /** @var array<int, array{slug: string, errors: array<int, string>}> */
    private array $refused = [];

    /** @var array<string, string> collection name => absolute directory */
    private array $collections = [];

    private string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? BASE_PATH . '/modules';
        $this->discover();
    }

    public function directory(): string
    {
        return $this->directory;
    }

    /** @return array<string, array{manifest: array<string, mixed>, path: string}> */
    public function all(): array
    {
        return $this->modules;
    }

    /** @return array{manifest: array<string, mixed>, path: string}|null */
    public function get(string $slug): ?array
    {
        return $this->modules[$slug] ?? null;
    }

    /** @return array<int, array{slug: string, errors: array<int, string>}> */
    public function refused(): array
    {
        return $this->refused;
    }

    /** @return array<string, string> */
    public function collections(): array
    {
        return $this->collections;
    }

    /**
     * Scan the module directory. Discovery is by manifest: a directory without
     * module.json simply is not a module. Everything else that cannot load is
     * recorded in refused() - a refusal is never silent.
     */
    public function discover(): void
    {
        $this->modules = [];
        $this->refused = [];
        $this->collections = [];

        if (!is_dir($this->directory)) {
            return;
        }

        foreach (scandir($this->directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $this->directory . '/' . $entry;
            if (is_dir($path) && is_file($path . '/module.json')) {
                $this->tryModule($entry, $path);
            }
        }
    }

    /**
     * Validate one candidate, then accept it or record why it was refused.
     */
    private function tryModule(string $entry, string $path): void
    {
        $manifest = $this->readManifest($path . '/module.json');
        if ($manifest === null) {
            $this->refused[] = ['slug' => $entry, 'errors' => ['module.json is not readable or not valid JSON.']];
            return;
        }

        $result = ManifestValidator::validateModuleManifest($manifest);
        if (!$result['valid']) {
            $this->refused[] = ['slug' => $entry, 'errors' => $result['errors']];
            return;
        }

        if ($manifest['slug'] !== $entry) {
            $this->refused[] = ['slug' => $entry, 'errors' => ['Manifest slug "' . $manifest['slug'] . '" does not match the directory "' . $entry . '" - the directory is the identity.']];
            return;
        }

        foreach ($this->modules as $accepted) {
            if ($accepted['manifest']['name'] === $manifest['name']) {
                $this->refused[] = ['slug' => $entry, 'errors' => ['Name "' . $manifest['name'] . '" is already claimed - two modules cannot share a name.']];
                return;
            }
        }

        $this->modules[$entry] = ['manifest' => $manifest, 'path' => $path];
        $this->claimCollections($entry, $manifest, $path);
    }

    /**
     * The collections this module provides, resolved to absolute paths.
     *
     * @param array<string, mixed> $manifest
     */
    private function claimCollections(string $entry, array $manifest, string $path): void
    {
        foreach ($manifest['collections'] ?? [] as $name => $relative) {
            if (isset($this->collections[$name])) {
                $this->refused[] = ['slug' => $entry, 'errors' => ['Collection "' . $name . '" is already provided - the first module keeps it.']];
                continue;
            }
            $this->collections[$name] = $path . '/' . $relative;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readManifest(string $file): ?array
    {
        $raw = @file_get_contents($file);
        if ($raw === false) {
            return null;
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }
}
