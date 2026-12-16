<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - extension manifest accessors
 *
 * GODFILE-08 split: the named cut — the manifest-key accessors. The baseline's
 * own growth notes recorded the pattern twice: v1.3 TASK-05 added fieldGroups()
 * (+10 lines) and v1.3 TASK-13 added settings() (+10) to the ENTITY. This trait
 * is the named home: the next manifest key lands here, not in the entity file.
 * Reason: these change when a manifest key's reading rules change; the
 * extension's identity and lifecycle do not.
 *
 * The trait is the seam that moves instance-state code with ZERO substitution:
 * every accessor reads $this->manifest (or $this->path, for templatesDir's
 * containment re-derivation); the instance surface stays identical —
 * GODFILE-04 BlueprintAccessors precedent. Bodies verbatim; hookPrefix travels
 * as trait-private with the hook names it derives.
 */
trait ExtensionManifestAccessors
{
    public function adminMenu(): array
    {
        return $this->manifest['admin_menu'] ?? [];
    }

    /**
     * Get the extension capabilities.
     *
     * @return array<int, string>
     */
    public function capabilities(): array
    {
        return $this->manifest['capabilities'] ?? ['admin'];
    }

    /**
     * Get the activation hook function name.
     *
     * Returns a namespaced hook name to prevent collisions between extensions.
     * Format: {slug}_{hook} (e.g. "hello_world_activate").
     */
    public function activationHook(): string
    {
        $hook = $this->manifest['activation_hook'] ?? 'activate';
        return $this->hookPrefix() . '_' . $hook;
    }

    /**
     * Get the deactivation hook function name.
     *
     * Returns a namespaced hook name to prevent collisions between extensions.
     * Format: {slug}_{hook} (e.g. "hello_world_deactivate").
     */
    public function deactivationHook(): string
    {
        $hook = $this->manifest['deactivation_hook'] ?? 'deactivate';
        return $this->hookPrefix() . '_' . $hook;
    }

    /**
     * Get the uninstall hook function name.
     *
     * Returns a namespaced hook name to prevent collisions between extensions.
     * Format: {slug}_{hook} (e.g. "hello_world_uninstall").
     */
    public function uninstallHook(): string
    {
        $hook = $this->manifest['uninstall_hook'] ?? 'uninstall';
        return $this->hookPrefix() . '_' . $hook;
    }

    /**
     * Hook-function prefix: the slug with dashes turned into underscores.
     *
     * PHP function names cannot contain dashes, and kebab-case is the slug
     * convention — a dashed slug such as hello-world namespaces its
     * lifecycle hooks as hello_world_*. Deriving the name from the raw slug
     * produced an invalid identifier, function_exists() answered false, and
     * every dashed-slug extension's lifecycle hook was silently skipped.
     */
    private function hookPrefix(): string
    {
        return str_replace('-', '_', $this->slug);
    }

    /**
     * Get the hooks defined in the manifest.
     *
     * @return array<string, string> Associative array of event => hook file path.
     */
    public function hooks(): array
    {
        return $this->manifest['hooks'] ?? [];
    }

    /**
     * Absolute path of the template-override directory this package declares
     * (v1.3 TASK-14), or '' when it declares none or the directory is absent.
     *
     * The manifest value is install-validated (ManifestValidator), but the
     * lookup re-derives containment from the package path on every request —
     * a hand-edited manifest cannot point the resolver outside the package.
     */
    /**
     * Absolute path of the component-override directory this package declares
     * (DES-03, Decision 0067 R1), or '' when it declares none or the directory
     * is absent. Same containment rule as templatesDir(): the manifest value
     * is install-validated, but every lookup re-derives containment from the
     * package path — a hand-edited manifest cannot point the chain outside
     * the package.
     */
    public function componentsDir(): string
    {
        return $this->declaredPackageDir('components');
    }

    public function templatesDir(): string
    {
        return $this->declaredPackageDir('templates');
    }

    /**
     * The design asset roots this package declares (DES-05, Decision 0067
     * R3), INSTALL-relative: `extensions/<slug>/<root>`. The slug namespaces
     * the path, so two packages declaring the same relative root never
     * collide — that is the export mapping sentence. A declared root that
     * does not exist on disk, or whose realpath leaves the package, is inert
     * — the same containment rule as templatesDir().
     *
     * @return list<string>
     */
    /**
    * the design-extension definition as one call (named by DES-06's ext:list
     * category): a design extension declares a `templates` directory or
     * listens on `template.file`. The directory half re-derives containment
     * (templatesDir's rule) — a manifest that names an absent directory
     * does not design anything.
     */
    public function isDesignExtension(): bool
    {
        return $this->templatesDir() !== ''
            || array_key_exists('template.file', $this->hooks());
    }

    public function assetRoots(): array
    {
        return array_map(
            fn (string $entry): string => 'extensions/' . $this->slug() . '/' . $entry,
            $this->assetRootEntries()
        );
    }

    /**
     * The same declaration, PACKAGE-relative — what the static export joins
     * onto the manager's tree to find the bytes (the install-relative name
     * says where they land in the freeze).
     *
     * @return list<string>
     */
    public function assetRootEntries(): array
    {
        $declared = $this->manifest['assets'] ?? [];
        if (!is_array($declared)) {
            return [];
        }

        $roots = [];
        foreach ($declared as $entry) {
            if (!is_string($entry) || trim($entry) === '') {
                continue;
            }

            $candidate = $this->path . DIRECTORY_SEPARATOR . trim($entry);
            $real = realpath($candidate);
            $pkg = realpath($this->path);
            if ($real === false || $pkg === false || !PathValidator::isInsideRoot($real, $pkg) || !is_dir($real)) {
                continue; // inert: absent or escaping — the templatesDir rule
            }

            $roots[] = trim($entry, '/');
        }

        return $roots;
    }

    private function declaredPackageDir(string $key): string
    {
        $declared = $this->manifest[$key] ?? '';
        if (!is_string($declared) || trim($declared) === '') {
            return '';
        }

        $candidate = $this->path . DIRECTORY_SEPARATOR . trim($declared);
        $real = realpath($candidate);
        $root = realpath($this->path);
        if ($real === false || $root === false || !PathValidator::isInsideRoot($real, $root) || !is_dir($real)) {
            return '';
        }

        return $real;
    }

    /**
     * Get the field groups declared in the manifest (v1.3 TASK-05).
     *
     * @return array<string, string> Associative array of group slug => package-relative .yml path.
     */
    public function fieldGroups(): array
    {
        return $this->manifest['field_groups'] ?? [];
    }

    /**
     * Get the settings declared in the manifest (v1.3 TASK-13).
     *
     * @return array<string, array<string, mixed>> Setting key => typed declaration.
     */
    public function settings(): array
    {
        return $this->manifest['settings'] ?? [];
    }
}
