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

    /** @var array<string, string> class file basename (no extension) => owning module slug */
    private array $classes = [];

    /** @var ?ContentProvider cached provider (PILLAR-08) — resolved once per registry */
    private ?ContentProvider $contentProvider = null;

    private bool $contentProviderResolved = false;

    /** @var ?ModuleRegistry the shared registry for the request path (PILLAR-08) */
    private static ?ModuleRegistry $shared = null;

    private string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? BASE_PATH . '/modules';
        $this->discover();
    }

    /**
     * The shared registry for the request path (PILLAR-08 Groups B+C).
     *
     * The router and the renderer resolve the content provider through it —
     * one discovery pass per request, not one per call site. Tests build
     * their own registries against fixture directories; production code has
     * one module tree and one answer.
     */
    public static function instance(): ModuleRegistry
    {
        return self::$shared ??= new self();
    }

    /**
     * Replace the shared registry, or pass null to go back to lazy discovery.
     *
     * The seam tests need: a router or renderer test that wants "no content
     * provider" has to install a registry over an empty or fixture module tree
     * (tests/core/RouterWithoutContentProviderTest.php). Without a setter the
     * only way to get one was to build a registry locally, which the router
     * never reads — so the degradation path had no test at all, and the
     * review found the behavior by reading, not by running it.
     *
     * Production code does not call this: there is one module tree per request
     * and instance() is the only reader. Passing null is the reset that keeps
     * one test's registry from leaking into the next.
     */
    public static function setInstance(?ModuleRegistry $registry): void
    {
        self::$shared = $registry;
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
        $this->contentProvider = null;
        $this->contentProviderResolved = false;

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

        // The content-provider declaration names a class the module makes
        // about itself (PILLAR-08). The validator checked its shape; discovery
        // checks that the class exists — a declaration naming no class refuses
        // the module through the established channel (never silent).
        $declared = $manifest['content-provider'] ?? null;
        if (is_string($declared) && $declared !== '' && !class_exists($declared)) {
            $this->refused[] = ['slug' => $entry, 'errors' => ['Manifest content-provider "' . $declared . '" does not name an existing class.']];
            return;
        }

        // The site has ONE content provider: Core mechanics resolve a single
        // declaration, so a second claimant would not sit beside the first —
        // it would replace it for every content route (scandir order decides),
        // silently and with no way for the operator to see it. Same rule and
        // same channel as a colliding collection name (claimCollections): the
        // first claimant keeps it, the second is refused. Review 2026-12-07.
        if (is_string($declared) && $declared !== '') {
            foreach ($this->modules as $accepted) {
                $claimed = $accepted['manifest']['content-provider'] ?? null;
                if (is_string($claimed) && $claimed !== '') {
                    $this->refused[] = ['slug' => $entry, 'errors' => [
                        'Manifest content-provider "' . $declared . '" is already claimed by the module "' . $accepted['manifest']['slug'] . '" - the site has one content provider.',
                    ]];
                    return;
                }
            }
        }

        // A class name is claimed too, before the module is accepted. Module
        // classes are autoloaded by **file basename** across the whole `src/`
        // tree (`Autoloader::moduleClassMap`), so a duplicate basename is not
        // two classes sitting beside each other: directory order picks one and
        // the other is never reachable, with nothing said. Same channel and
        // same first-claimant rule as a colliding module name or collection.
        // Measured and recorded in the 2026-12-08 pillars review.
        $collision = $this->firstClassCollision($path);
        if ($collision !== null) {
            [$basename, $owner] = $collision;
            $this->refused[] = ['slug' => $entry, 'errors' => [
                'Class file "' . $basename . '.php" is already provided by the module "' . $owner
                . '" - module classes are autoloaded by file basename, so two modules cannot ship the same name.',
            ]];
            return;
        }

        $this->modules[$entry] = ['manifest' => $manifest, 'path' => $path];
        $this->claimClasses($entry, $path);
        $this->claimCollections($entry, $manifest, $path);
    }

    /**
     * The class file names this module would claim: every `.php` under
     * `<path>/src/`, recursive, keyed by basename — the same walk
     * `Autoloader::collectModuleSrc()` performs, so the claim is exactly what
     * would be reachable at load time and nothing else (a `.php` outside
     * `src/` is never autoloaded and therefore claims no class name).
     *
     * @return array<int, string>
     */
    private function classBasenames(string $path): array
    {
        $src = $path . '/src';
        if (!is_dir($src)) {
            return [];
        }

        $names = [];
        $pending = [$src];
        while ($pending !== []) {
            $dir = array_pop($pending);
            foreach (scandir($dir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $child = $dir . '/' . $entry;
                if (is_dir($child)) {
                    $pending[] = $child;
                } elseif (str_ends_with($entry, '.php')) {
                    $names[] = substr($entry, 0, -4);
                }
            }
        }

        return $names;
    }

    /**
     * @return ?array{0: string, 1: string} the colliding basename and its owner
     */
    private function firstClassCollision(string $path): ?array
    {
        foreach ($this->classBasenames($path) as $basename) {
            if (isset($this->classes[$basename])) {
                return [$basename, $this->classes[$basename]];
            }
        }

        return null;
    }

    private function claimClasses(string $entry, string $path): void
    {
        foreach ($this->classBasenames($path) as $basename) {
            $this->classes[$basename] ??= $entry;
        }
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
     * The content provider Core mechanics resolve through (PILLAR-08).
     *
     * The first accepted module whose manifest declares "content-provider"
     * wins — the same first-claim-wins rule collections use, and discovery
     * refuses a second claimant so "first" is never a scandir accident. Core
     * reads the declaration as data and never names the class (decision 0031 §2).
     * Resolution is cached per registry instance; a declaration that cannot
     * be instantiated or does not implement the contract is logged and
     * skipped — the request path degrades to null, it never fatals on a
     * broken module declaration.
     *
     * A module tree that declares NO provider is logged too: without one the
     * router answers every content route with nothing, and an operator with a
     * half-installed module would have no line to start from.
     */
    public function contentProvider(): ?ContentProvider
    {
        if ($this->contentProviderResolved) {
            return $this->contentProvider;
        }
        $this->contentProviderResolved = true;

        $declaredAnywhere = false;

        foreach ($this->modules as $slug => $module) {
            $declared = $module['manifest']['content-provider'] ?? null;
            if (!is_string($declared) || $declared === '') {
                continue;
            }
            $declaredAnywhere = true;

            $provider = $this->instantiateProvider($slug, $declared);
            if ($provider !== null) {
                $this->contentProvider = $provider;
                return $this->contentProvider;
            }
        }

        if (!$declaredAnywhere) {
            $this->logNoProvider();
        }

        return null;
    }

    /**
     * Build one module's declared provider, or null with the reason logged.
     *
     * Two distinct failures, both loud: the class cannot be constructed (it
     * needs constructor arguments the registry does not have, or it does not
     * exist at all), and it answers something other than the contract. Neither
     * may be silent — a broken declaration that is skipped without a line is
     * how a half-installed module ends up serving no content while looking
     * healthy in the module list.
     */
    private function instantiateProvider(string $slug, string $declared): ?ContentProvider
    {
        try {
            $provider = new $declared();
        } catch (\Throwable $e) {
            Log::error('Module content provider could not be instantiated', [
                'slug' => $slug,
                'class' => $declared,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        if ($provider instanceof ContentProvider) {
            return $provider;
        }

        Log::error('Module content provider does not implement the contract', [
            'slug' => $slug,
            'class' => $declared,
        ]);

        return null;
    }

    /**
     * One line per resolution for a module tree that declares no provider.
     *
     * Includes the empty module tree: "modules/ exists but holds nothing" is
     * the most common broken installation (an unzip that never finished, a
     * deploy that skipped the directory) and it must say so too — the router's
     * 503 is the same request either way.
     */
    private function logNoProvider(): void
    {
        Log::warning('No installed module declares a content provider', [
            'modules_dir' => $this->directory,
            'modules' => array_keys($this->modules),
            'hint' => 'Core mechanics resolve content through the manifest field "content-provider"; without it no content route can be served.',
        ]);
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
