<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Manifest Validator
 *
 * Validates extension manifests (extension.json), module manifests (module.json)
 * and update manifest files against their schemas. One validator, two package
 * kinds (decision 0031 §4): the manifest file present decides the kind. Returns
 * structured validation results with clear error messages indicating which field
 * failed which rule.
 */
/**
 * Exception thrown when a manifest fails validation.
 */
class ManifestValidationException extends \Exception
{
}

class ManifestValidator
{
    /**
     * The two package kinds (decision 0031 §4): the manifest file present
     * decides which one a package is — extension.json installs into
     * extensions/, module.json into modules/.
     */
    public const KIND_EXTENSION = 'extension';
    public const KIND_MODULE = 'module';

    /**
     * Maximum length for the name field.
     */
    private const NAME_MAX_LENGTH = 50;

    /**
     * Maximum length for the slug field.
     */
    private const SLUG_MAX_LENGTH = 50;

    /**
     * Maximum length for the description field.
     */
    private const DESCRIPTION_MAX_LENGTH = 500;

    /**
     * Maximum length for the author field.
     */
    private const AUTHOR_MAX_LENGTH = 100;

    /**
     * Maximum length for the license field.
     */
    private const LICENSE_MAX_LENGTH = 50;

    /**
     * Regex pattern for valid kebab-case slugs.
     */
    private const SLUG_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/';

    /** A fully-qualified class name: segments of letters/digits/underscores, never a path. */
    private const FQCN_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/';

    /**
     * Regex pattern for valid SemVer (major.minor.patch).
     */
    private const SEMVER_PATTERN = '/^([0-9]+)\.([0-9]+)\.([0-9]+)(-[a-zA-Z0-9]+(\.[a-zA-Z0-9]+)*)?(\+[a-zA-Z0-9]+(\.[a-zA-Z0-9]+)*)?$/';

    /**
     * Regex pattern for valid HTTPS URLs.
     */
    private const URL_PATTERN = '/^https:\/\/[a-zA-Z0-9._~:+#@!$&\'()*-,;=%]+(?:\.[a-zA-Z0-9._~:+#@!$&\'()*-,;=%]*)*(?:\/[a-zA-Z0-9._~:\/+#@!$&\'()*-,;=%]*)?$/';

    /**
     * Regex pattern for safe file paths (no directory traversal).
     *
     * The delimiter is `#`, not `/`: the character class carries `/`, and an
     * unescaped delimiter inside a class terminates the pattern — the old
     * `/…/-]/` form warned "Unknown modifier" and answered false to every
     * input, refusing every third-party manifest that carried a main path
     * (ARCH-01 finding 4; ManifestValidatorMainPathTest pins the answer).
     * The old pattern also demanded a leading dot, which no honest main
     * path carries — the `+` below is the one-or-more the field needs.
     */
    private const FILE_PATH_PATTERN = '#^[a-zA-Z0-9_./-]+$#';

    /**
     * Regex pattern for a module-relative collection directory (PILLAR-02):
     * kebab-case segments, no leading slash, no traversal. The registry
     * resolves the path inside the module directory; the schema refuses the
     * shapes that could escape it.
     */
    private const MODULE_COLLECTION_DIR_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*(\/[a-z0-9]+(-[a-z0-9]+)*)*$/';

    /**
     * The manifest kind a filename names, or null when it names neither.
     */
    public static function kindFromManifestFilename(string $filename): ?string
    {
        $base = basename(trim($filename));

        if ($base === 'extension.json') {
            return self::KIND_EXTENSION;
        }
        if ($base === 'module.json') {
            return self::KIND_MODULE;
        }

        return null;
    }

    /**
     * Validate a package manifest of a known kind (decision 0031 §4): one
     * validator, two schemas, the kind decides which one runs.
     *
     * @param array<string, mixed> $manifest The parsed JSON data to validate.
     * @return array{valid: bool, errors: array<int, string>} Validation result.
     */
    public static function validateManifest(array $manifest, string $kind): array
    {
        if ($kind === self::KIND_EXTENSION) {
            return self::validateExtensionManifest($manifest);
        }
        if ($kind === self::KIND_MODULE) {
            return self::validateModuleManifest($manifest);
        }

        return [
            'valid' => false,
            'errors' => ['Unknown manifest kind "' . $kind . '" — expected "' . self::KIND_EXTENSION . '" or "' . self::KIND_MODULE . '" (the manifest file present decides: extension.json vs module.json).'],
        ];
    }

    /**
     * Validate a extension manifest (extension.json).
     *
     * The extension kind carries the IoC surface on top of the shared base
     * fields (decision 0031 §4): hook declarations, dependencies and gate
     * roles. A module manifest carrying these fields is refused by
     * validateModuleManifest().
     *
     * @param array<string, mixed> $manifest The parsed JSON data to validate.
     * @return array{valid: bool, errors: array<int, string>} Validation result.
     */
    public static function validateExtensionManifest(array $manifest): array
    {
        $errors = self::validateBaseFields($manifest);

        // --- main (optional, safe file path) ---
        if (isset($manifest['main'])) {
            if (!is_string($manifest['main'])) {
                $errors[] = 'Field "main" must be a string.';
            } elseif (trim($manifest['main']) !== '') {
                $mainPath = trim($manifest['main']);
                // Check for directory traversal attempts
                if (strpos($mainPath, '..') !== false) {
                    $errors[] = 'Field "main" must not contain directory traversal sequences ("..").';
                } elseif (!preg_match(self::FILE_PATH_PATTERN, $mainPath)) {
                    $errors[] = 'Field "main" contains invalid characters for a file path.';
                }
            }
        }

        // --- dependencies (optional, array of slug => constraint) ---
        if (isset($manifest['dependencies'])) {
            if (!is_array($manifest['dependencies'])) {
                $errors[] = 'Field "dependencies" must be an object with extension slugs as keys and version constraints as values.';
            } else {
                foreach ($manifest['dependencies'] as $depSlug => $constraint) {
                    if (!is_string($depSlug) || !self::isValidSlug($depSlug)) {
                        $errors[] = 'Field "dependencies" contains an invalid extension slug key: "' . $depSlug . '".';
                        continue;
                    }
                    if (!is_string($constraint) || trim($constraint) === '') {
                        $errors[] = 'Field "dependencies" has an empty or invalid constraint for slug "' . $depSlug . '".';
                        continue;
                    }
                    // Validate the constraint format (operator + version, or just version)
                    $trimmedConstraint = trim($constraint);
                    if ($trimmedConstraint !== '*' && !preg_match('/^(>=|<=|>|<|=|\^|~)?\s*\d+\.\d+(\.\d+)?/', $trimmedConstraint)) {
                        $errors[] = 'Field "dependencies" has an invalid version constraint for slug "' . $depSlug . '": "' . $constraint . '".';
                        continue;
                    }
                }
            }
        }

        // --- conflicts (optional, array of slug => constraint or '*') ---
        if (isset($manifest['conflicts'])) {
            if (!is_array($manifest['conflicts'])) {
                $errors[] = 'Field "conflicts" must be an object with extension slugs as keys and version constraints as values.';
            } else {
                foreach ($manifest['conflicts'] as $conflictSlug => $constraint) {
                    if (!is_string($conflictSlug) || !self::isValidSlug($conflictSlug)) {
                        $errors[] = 'Field "conflicts" contains an invalid extension slug key: "' . $conflictSlug . '".';
                        continue;
                    }
                    if (!is_string($constraint) || trim($constraint) === '') {
                        $errors[] = 'Field "conflicts" has an empty or invalid constraint for slug "' . $conflictSlug . '".';
                        continue;
                    }
                    // '*' is allowed to mean conflict with any version
                    $trimmedConstraint = trim($constraint);
                    if ($trimmedConstraint !== '*' && !preg_match('/^(>=|<=|>|<|=|\^|~)?\s*\d+\.\d+(\.\d+)?/', $trimmedConstraint)) {
                        $errors[] = 'Field "conflicts" has an invalid version constraint for slug "' . $conflictSlug . '": "' . $constraint . '".';
                        continue;
                    }
                }
            }
        }

        // --- multi_user (optional, boolean) ---
        if (isset($manifest['multi_user'])) {
            if (!is_bool($manifest['multi_user'])) {
                $errors[] = 'Field "multi_user" must be a boolean value.';
            }
        }

        // --- allowed_roles (optional, array of strings) ---
        if (isset($manifest['allowed_roles'])) {
            if (!is_array($manifest['allowed_roles'])) {
                $errors[] = 'Field "allowed_roles" must be an array of role name strings.';
            } elseif (count($manifest['allowed_roles']) > 0) {
                foreach ($manifest['allowed_roles'] as $role) {
                    if (!is_string($role) || trim($role) === '') {
                        $errors[] = 'Field "allowed_roles" contains an empty or invalid role name.';
                        continue;
                    }
                }
            }
        }

        $errors = array_merge($errors, self::validateHooksField($manifest));
        $errors = array_merge($errors, self::validateFieldGroupsField($manifest));
        $errors = array_merge($errors, self::validateSettingsField($manifest));
        $errors = array_merge($errors, self::validateTemplatesField($manifest));

        // --- lifecycle hook names (optional, non-empty strings) ---
        foreach (['activation_hook', 'deactivation_hook', 'uninstall_hook'] as $field) {
            if (array_key_exists($field, $manifest)) {
                $value = $manifest[$field];
                if (!is_string($value) || trim($value) === '') {
                    $errors[] = 'Field "' . $field . '" must be a non-empty string when present.';
                }
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
        ];
    }

    /**
     * "hooks" (optional, both manifest kinds since Decision 0037): an object
     * of event name => hook file. One implementation for both kinds (0031 § 4
     * — one validator, both manifest kinds): an event name must carry the
     * domain.action shape, a hook file must be a package-relative .php path
     * with no traversal. The declaring package's own names then count as
     * registered for the CoreBoundaryTest hook rule — the HookNames
     * constants stay the Core seam for events Core itself fires.
     *
     * @param array<string, mixed> $manifest The parsed JSON data to validate.
     * @return array<int, string> Validation errors.
     */
    private static function validateHooksField(array $manifest): array
    {
        if (!isset($manifest['hooks'])) {
            return [];
        }

        if (!is_array($manifest['hooks'])) {
            return ['Field "hooks" must be an object with event names as keys and file paths as values.'];
        }

        $errors = [];
        foreach ($manifest['hooks'] as $eventName => $hookFile) {
            // Validate event name format (domain.action pattern)
            if (!is_string($eventName) || trim($eventName) === '') {
                $errors[] = 'Field "hooks" contains an invalid event name: "' . $eventName . '".';
                continue;
            }

            // Event name must match domain.action pattern (e.g., entry.beforeSave)
            // Allow alphanumeric, hyphens, and dots (for nested events like blueprint.field-type.register)
            if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*\.[a-zA-Z0-9]+(-[a-zA-Z0-9]+)*(\.[a-zA-Z0-9]+(-[a-zA-Z0-9]+)*)*$/', trim($eventName))) {
                // Simpler check: must contain exactly one dot, no spaces, valid chars
                if (!preg_match('/^[a-z0-9.\-]+\.[a-zA-Z0-9.\-]+$/', trim($eventName))) {
                    $errors[] = 'Field "hooks" contains an invalid event name format: "' . $eventName . '". Expected format: domain.action (e.g., entry.beforeSave).';
                    continue;
                }
            }

            // Validate hook file path
            if (!is_string($hookFile) || trim($hookFile) === '') {
                $errors[] = 'Field "hooks" has an empty or invalid file path for event "' . $eventName . '".';
                continue;
            }

            $trimmedHookFile = trim($hookFile);

            // Check for directory traversal
            if (strpos($trimmedHookFile, '..') !== false) {
                $errors[] = 'Field "hooks" contains a path with directory traversal for event "' . $eventName . '": "' . $hookFile . '".';
                continue;
            }

            // Validate file path format
            if (!preg_match('/^[a-zA-Z0-9_.\/-]*\.php$/', $trimmedHookFile)) {
                $errors[] = 'Field "hooks" contains an invalid file path for event "' . $eventName . '": "' . $hookFile . '". Must end with .php.';
                continue;
            }
        }

        return $errors;
    }

    /**
     * Validate the optional `field_groups` field (v1.3 TASK-05).
     *
     * Object of group slug => package-relative YAML path. The slug is what a
     * blueprint names in `extends:`, so it carries the slug pattern; the
     * path gate mirrors hooks (no traversal, package-relative) with a
     * .yml/.yaml tail — the same file shape site/fields/ uses, one format
     * for groups wherever they come from.
     *
     * @param array<string, mixed> $manifest
     * @return array<int, string>
     */
    private static function validateFieldGroupsField(array $manifest): array
    {
        if (!isset($manifest['field_groups'])) {
            return [];
        }

        if (!is_array($manifest['field_groups'])) {
            return ['Field "field_groups" must be an object with group slug keys and .yml/.yaml file paths as values.'];
        }

        $errors = [];
        foreach ($manifest['field_groups'] as $groupSlug => $groupFile) {
            if (!is_string($groupSlug) || !self::isValidSlug($groupSlug)) {
                $errors[] = 'Field "field_groups" contains an invalid group slug: "' . $groupSlug . '".';
                continue;
            }

            if (!is_string($groupFile) || trim($groupFile) === '') {
                $errors[] = 'Field "field_groups" has an empty or invalid file path for group "' . $groupSlug . '".';
                continue;
            }

            $trimmed = trim($groupFile);
            if (strpos($trimmed, '..') !== false) {
                $errors[] = 'Field "field_groups" contains a path with directory traversal for group "' . $groupSlug . '": "' . $groupFile . '".';
                continue;
            }

            if (!preg_match('#^[a-zA-Z0-9_./-]+\.(yml|yaml)$#', $trimmed)) {
                $errors[] = 'Field "field_groups" contains an invalid file path for group "' . $groupSlug . '": "' . $groupFile . '". Must be a package-relative .yml/.yaml path.';
            }
        }

        return $errors;
    }

    /**
     * Validate the optional `templates` field (v1.3 TASK-14).
     *
     * A theme is an extension that ships template overrides — Decision 0031
     * knows two package kinds and the row's separate theme layer would have
     * been a third installer, a third activation store, a third truth. The
     * manifest names one package-relative directory; the override itself is
     * Core mechanics (HookNames::TEMPLATE_FILE at the Router door). The path
     * gate mirrors hooks: relative, no traversal. Containment is re-checked
     * at every lookup, because the validator gates install, not the render.
     *
     * @param array<string, mixed> $manifest
     * @return array<int, string>
     */
    private static function validateTemplatesField(array $manifest): array
    {
        if (!array_key_exists('templates', $manifest)) {
            return [];
        }

        $value = $manifest['templates'];
        if (!is_string($value) || trim($value) === '') {
            return ['Field "templates" must be a non-empty package-relative directory path when present.'];
        }

        $trimmed = trim($value);
        if (strpos($trimmed, '..') !== false || $trimmed[0] === '/' || preg_match('#^[a-zA-Z0-9._/-]+$#', $trimmed) !== 1) {
            return ['Field "templates" contains an invalid directory path: "' . $value . '". Must be a package-relative path without traversal.'];
        }

        return [];
    }

    /**
     * Validate the optional `settings` field (v1.3 TASK-13).
     *
     * Object of setting key => typed declaration. The types are the five the
     * panel can render without per-extension design work — text, textarea,
     * number, boolean, select — and the declaration is what makes the
     * generic save endpoint checkable: ExtensionSettingsValidator validates
     * every write against this schema, so declaring settings is declaring
     * the endpoint's contract. A default that contradicts its own type is
     * refused at install, where a form could otherwise render it forever.
     *
     * @param array<string, mixed> $manifest
     * @return array<int, string>
     */
    private static function validateSettingsField(array $manifest): array
    {
        if (!isset($manifest['settings'])) {
            return [];
        }

        if (!is_array($manifest['settings'])) {
            return ['Field "settings" must be an object of setting keys to typed declarations.'];
        }

        $errors = [];
        foreach ($manifest['settings'] as $key => $declaration) {
            if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]*$/', $key)) {
                $errors[] = 'Field "settings" contains an invalid setting key: "' . $key . '". Use snake_case.';
                continue;
            }

            if (!is_array($declaration)) {
                $errors[] = 'Field "settings" entry "' . $key . '" must be an object with a type.';
                continue;
            }

            $type = $declaration['type'] ?? '';
            if (!in_array($type, ['text', 'textarea', 'number', 'boolean', 'select'], true)) {
                $errors[] = 'Field "settings" entry "' . $key . '" has type "' . $type . '" — must be text, textarea, number, boolean or select.';
                continue;
            }

            if ($type === 'select' && (!isset($declaration['options']) || !is_array($declaration['options']) || $declaration['options'] === [])) {
                $errors[] = 'Field "settings" entry "' . $key . '" is a select but declares no options.';
            }

            if (array_key_exists('default', $declaration)) {
                $default = $declaration['default'];
                $ok = match ($type) {
                    'text', 'textarea' => is_string($default),
                    'number' => is_int($default) || is_float($default),
                    'boolean' => is_bool($default),
                    'select' => is_string($default)
                        && isset($declaration['options'])
                        && is_array($declaration['options'])
                        && array_key_exists($default, $declaration['options']),
                };
                if (!$ok) {
                    $errors[] = 'Field "settings" entry "' . $key . '" has a default that contradicts its type.';
                }
            }
        }

        return $errors;
    }

    /**
     * Validate a module manifest (module.json) — decision 0031 §4.
     *
     * A module is a domain, not an IoC package: it carries the shared base
     * fields, its collections, its provider — and, since Decision 0037, its
     * own `hooks` declarations (the same shape and strictness as the
     * extension key, one shared validator). The other extension-specific
     * fields stay refused, not ignored — and no module references another
     * module (decision 0031 §2), so "dependencies" has no meaning here either.
     *
     * @param array<string, mixed> $manifest The parsed JSON data to validate.
     * @return array{valid: bool, errors: array<int, string>} Validation result.
     */
    public static function validateModuleManifest(array $manifest): array
    {
        $errors = self::validateBaseFields($manifest);
        $errors = array_merge($errors, self::validateCollectionsField($manifest));
        $errors = array_merge($errors, self::validateContentProviderField($manifest));
        $errors = array_merge($errors, self::validateHooksField($manifest));

        // --- the IoC surface belongs to extension.json ---
        // "hooks" left this list with Decision 0037: declaring one's own
        // domain-event names is a module contribution, the loader machinery
        // (main/activation) is not. "field_groups" joins the list: reusable
        // field groups are a package add-on (v1.3 TASK-05); the content
        // domain declares its fields in its collections' blueprints.
        foreach (['main', 'dependencies', 'conflicts', 'multi_user', 'allowed_roles', 'activation_hook', 'deactivation_hook', 'uninstall_hook', 'field_groups', 'settings', 'templates'] as $field) {
            if (array_key_exists($field, $manifest)) {
                $errors[] = 'Field "' . $field . '" belongs to extension.json — module manifests do not carry it.';
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
        ];
    }

    /**
     * "content-provider" (optional, module manifests): a fully-qualified
     * class name — the module's implementation of gestalt\ContentProvider,
     * which ModuleRegistry resolves (PILLAR-08). Shape is checked here;
     * meaning (the class existing) at discovery: a declaration naming no
     * existing class refuses the module in tryModule().
     */
    private static function validateContentProviderField(array $manifest): array
    {
        if (!array_key_exists('content-provider', $manifest)) {
            return [];
        }

        $declared = $manifest['content-provider'];

        if (!is_string($declared) || trim($declared) === '') {
            return ['Field "content-provider" must be a non-empty fully-qualified class-name string.'];
        }

        if (!preg_match(self::FQCN_PATTERN, $declared)) {
            return [
                'Field "content-provider" must be a fully-qualified class name '
                . '(e.g. "gestalt\\ContentDomainProvider") — it is a class name, never a path.',
            ];
        }

        return [];
    }

    /**
     * The collections a module provides (PILLAR-02): a map of collection name
     * to a directory inside the module. Names are kebab-case; the directory is
     * module-relative — no traversal, no absolute path: a module's content
     * stays co-located inside the module directory (decision 0031 § 2).
     *
     * @param array<string, mixed> $manifest The parsed JSON data to validate.
     * @return array<int, string> Validation errors.
     */
    private static function validateCollectionsField(array $manifest): array
    {
        $errors = [];
        if (!array_key_exists('collections', $manifest)) {
            return $errors;
        }

        $collections = $manifest['collections'];
        if (!is_array($collections)) {
            return ['Field "collections" must be an object mapping collection names to module-relative directories.'];
        }

        foreach ($collections as $name => $directory) {
            if (!is_string($name) || !preg_match(self::SLUG_PATTERN, $name)) {
                $errors[] = 'Field "collections" contains an invalid collection name — names are kebab-case, e.g. "products".';
                continue;
            }
            if (!is_string($directory) || trim($directory) === '') {
                $errors[] = 'Field "collections" has an empty or invalid directory for collection "' . $name . '".';
                continue;
            }

            $trimmed = trim($directory);
            if (strpos($trimmed, '..') !== false) {
                $errors[] = 'Field "collections" contains a directory with directory traversal for collection "' . $name . '": "' . $directory . '".';
                continue;
            }
            if ($trimmed[0] === '/') {
                $errors[] = 'Field "collections" contains an absolute directory for collection "' . $name . '": "' . $directory . '" — module content lives inside the module directory.';
                continue;
            }
            if (!preg_match(self::MODULE_COLLECTION_DIR_PATTERN, $trimmed)) {
                $errors[] = 'Field "collections" contains an invalid directory for collection "' . $name . '": "' . $directory . '" — expected a module-relative kebab-case path, e.g. "content" or "content/team".';
            }
        }

        return $errors;
    }

    /**
     * The fields both manifest kinds share (decision 0031 §4): identity
     * (name, slug, version) and metadata (description, author, website,
     * license, minimum versions).
     *
     * @param array<string, mixed> $manifest The parsed JSON data to validate.
     * @return array<int, string> Validation errors.
     */
    private static function validateBaseFields(array $manifest): array
    {
        $errors = [];

        // --- name (required) ---
        if (!isset($manifest['name']) || !is_string($manifest['name']) || trim($manifest['name']) === '') {
            $errors[] = 'Field "name" is required and must be a non-empty string.';
        } else {
            $name = trim($manifest['name']);
            if (strlen($name) > self::NAME_MAX_LENGTH) {
                $errors[] = 'Field "name" must not exceed ' . self::NAME_MAX_LENGTH . ' characters (got ' . strlen($name) . ').';
            }
        }

        // --- slug (required, kebab-case) ---
        if (!isset($manifest['slug']) || !is_string($manifest['slug']) || trim($manifest['slug']) === '') {
            $errors[] = 'Field "slug" is required and must be a non-empty string.';
        } else {
            $slug = trim($manifest['slug']);
            if (strlen($slug) > self::SLUG_MAX_LENGTH) {
                $errors[] = 'Field "slug" must not exceed ' . self::SLUG_MAX_LENGTH . ' characters (got ' . strlen($slug) . ').';
            }
            if (!preg_match(self::SLUG_PATTERN, $slug)) {
                $errors[] = 'Field "slug" must be valid kebab-case (lowercase letters, numbers, and hyphens, e.g. "my-extension").';
            }
        }

        // --- version (required, SemVer) ---
        if (!isset($manifest['version']) || !is_string($manifest['version']) || trim($manifest['version']) === '') {
            $errors[] = 'Field "version" is required and must be a valid semantic version string.';
        } else {
            $version = trim($manifest['version']);
            if (!self::isValidSemVer($version)) {
                $errors[] = 'Field "version" must be a valid SemVer string (e.g. "1.0.0"), got "' . $version . '".';
            }
        }

        // --- description (optional, max length) ---
        if (isset($manifest['description'])) {
            if (!is_string($manifest['description'])) {
                $errors[] = 'Field "description" must be a string.';
            } elseif (strlen($manifest['description']) > self::DESCRIPTION_MAX_LENGTH) {
                $errors[] = 'Field "description" must not exceed ' . self::DESCRIPTION_MAX_LENGTH . ' characters (got ' . strlen($manifest['description']) . ').';
            }
        }

        // --- author (optional, max length) ---
        if (isset($manifest['author'])) {
            if (!is_string($manifest['author'])) {
                $errors[] = 'Field "author" must be a string.';
            } elseif (strlen($manifest['author']) > self::AUTHOR_MAX_LENGTH) {
                $errors[] = 'Field "author" must not exceed ' . self::AUTHOR_MAX_LENGTH . ' characters (got ' . strlen($manifest['author']) . ').';
            }
        }

        // --- website (optional, valid HTTPS URL) ---
        if (isset($manifest['website'])) {
            if (!is_string($manifest['website'])) {
                $errors[] = 'Field "website" must be a string.';
            } elseif (trim($manifest['website']) !== '' && !preg_match(self::URL_PATTERN, trim($manifest['website']))) {
                $errors[] = 'Field "website" must be a valid HTTPS URL, got "' . $manifest['website'] . '".';
            }
        }

        // --- gestalt_min_version (optional, SemVer) ---
        if (isset($manifest['gestalt_min_version'])) {
            if (!is_string($manifest['gestalt_min_version'])) {
                $errors[] = 'Field "gestalt_min_version" must be a string.';
            } elseif (!self::isValidSemVer(trim($manifest['gestalt_min_version']))) {
                $errors[] = 'Field "gestalt_min_version" must be a valid SemVer string, got "' . $manifest['gestalt_min_version'] . '".';
            }
        }

        // --- php_min_version (optional, SemVer) ---
        if (isset($manifest['php_min_version'])) {
            if (!is_string($manifest['php_min_version'])) {
                $errors[] = 'Field "php_min_version" must be a string.';
            } elseif (!self::isValidSemVer(trim($manifest['php_min_version']))) {
                $errors[] = 'Field "php_min_version" must be a valid SemVer string, got "' . $manifest['php_min_version'] . '".';
            }
        }

        // --- license (optional, max length) ---
        if (isset($manifest['license'])) {
            if (!is_string($manifest['license'])) {
                $errors[] = 'Field "license" must be a string.';
            } elseif (strlen($manifest['license']) > self::LICENSE_MAX_LENGTH) {
                $errors[] = 'Field "license" must not exceed ' . self::LICENSE_MAX_LENGTH . ' characters (got ' . strlen($manifest['license']) . ').';
            }
        }


        return $errors;
    }

    /**
     * Validate an update manifest (used by the updater before applying updates).
     *
     * @param array<string, mixed> $manifest The parsed JSON data to validate.
     * @param string|null $currentVersion Optional current version to compare against.
     * @return array{valid: bool, errors: array<int, string>} Validation result.
     */
    public static function validateUpdateManifest(array $manifest, ?string $currentVersion = null): array
    {
        $errors = [];

        // --- version (required, SemVer) ---
        if (!isset($manifest['version']) || !is_string($manifest['version']) || trim($manifest['version']) === '') {
            $errors[] = 'Field "version" is required and must be a valid semantic version string.';
        } else {
            $version = trim($manifest['version']);
            if (!self::isValidSemVer($version)) {
                $errors[] = 'Field "version" must be a valid SemVer string (e.g. "1.0.0"), got "' . $version . '".';
            } elseif ($currentVersion !== null) {
                $newCode = self::semverToCode($version);
                $currentCode = self::semverToCode($currentVersion);
                if ($newCode <= $currentCode) {
                    $errors[] = 'Field "version" (' . $version . ') must be higher than the current version (' . $currentVersion . ').';
                }
            }
        }

        // --- php_min_version (optional, SemVer) ---
        if (isset($manifest['php_min_version'])) {
            if (!is_string($manifest['php_min_version'])) {
                $errors[] = 'Field "php_min_version" must be a string.';
            } elseif (!self::isValidSemVer(trim($manifest['php_min_version']))) {
                $errors[] = 'Field "php_min_version" must be a valid SemVer string, got "' . $manifest['php_min_version'] . '".';
            }
        }

        // --- files (optional, array without empty entries) ---
        if (isset($manifest['files'])) {
            if (!is_array($manifest['files'])) {
                $errors[] = 'Field "files" must be an array.';
            } elseif (count($manifest['files']) === 0) {
                $errors[] = 'Field "files" must not be empty.';
            } else {
                foreach ($manifest['files'] as $index => $file) {
                    if (!is_string($file) || trim($file) === '') {
                        $errors[] = 'Field "files" contains an empty or invalid entry at index ' . $index . '.';
                        continue;
                    }
                }
            }
        }

        // --- sha256 (optional, 64 hex characters) ---
        if (isset($manifest['sha256'])) {
            if (!is_string($manifest['sha256'])) {
                $errors[] = 'Field "sha256" must be a string.';
            } elseif (strlen(trim($manifest['sha256'])) !== 64 || !preg_match('/^[0-9a-fA-F]+$/', trim($manifest['sha256']))) {
                $errors[] = 'Field "sha256" must be a valid 64-character hexadecimal string.';
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
        ];
    }

    /**
     * Check if a string is a valid semantic version.
     *
     * @param string $version The version string to validate.
     * @return bool True if the version is valid SemVer.
     */
    public static function isValidSemVer(string $version): bool
    {
        return (bool) preg_match(self::SEMVER_PATTERN, trim($version));
    }

    /**
     * Convert a SemVer string to a numeric code for comparison.
     * Format: MAJOR * 10000 + MINOR * 100 + PATCH.
     *
     * @param string $version The version string (e.g. "1.2.3").
     * @return int Numeric version code.
     */
    public static function semverToCode(string $version): int
    {
        $parts = array_map('intval', explode('.', trim($version)));
        return $parts[0] * 10000 + ($parts[1] ?? 0) * 100 + ($parts[2] ?? 0);
    }

    /**
     * Validate a slug string against kebab-case rules.
     *
     * @param string $slug The slug to validate.
     * @return bool True if the slug is valid kebab-case.
     */
    public static function isValidSlug(string $slug): bool
    {
        return (bool) preg_match(self::SLUG_PATTERN, trim($slug));
    }

    /**
     * Validate a file path for safety (no directory traversal).
     *
     * @param string $path The file path to validate.
     * @return bool True if the path is safe.
     */
    public static function isValidFilePath(string $path): bool
    {
        if (strpos($path, '..') !== false) {
            return false;
        }
        return (bool) preg_match(self::FILE_PATH_PATTERN, $path);
    }
}
