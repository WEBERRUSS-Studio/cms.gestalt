<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - manifest validation, the extension-kind gate family
 *
 * GODFILE-10 split: validateExtensionManifest() plus the three gates only the
 * extension manifest answers — field_groups (v1.3 TASK-05), templates (v1.3
 * TASK-14) and settings (v1.3 TASK-13), the three additions the baseline's own
 * growth notes recorded. Reason: these change when an extension manifest key's
 * rules change; the dispatch, the shared base/hooks gates and the module/update
 * kinds do not.
 *
 * The trait is the seam that moves code with zero substitution: its self::
 * calls (validateBaseFields, validateHooksField, the length/pattern constants)
 * resolve against the composing ManifestValidator — the gates BOTH kinds
 * answer stay there, and the public surface never moves. Bodies verbatim.
 */
trait ManifestExtensionGates
{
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
        $errors = array_merge($errors, self::validateComponentsField($manifest));
        $errors = array_merge($errors, self::validateAssetsField($manifest));
        $errors = array_merge($errors, self::validateDefaultActivatedField($manifest));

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
     * A design extension is an extension that ships template overrides —
     * Decision 0031 knows two package kinds and a separate design layer
     * would have been a third installer, a third activation store, a third
     * truth (named "design extension" by Decision 0066, not "theme"). The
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
     * Validate the optional `components` field (DES-03).
     *
     * The component half of Decision 0067 R1: a design extension may declare
     * one package-relative directory whose `{name}.php` files join the
     * component resolution chain behind Renderer::findComponent — site
     * override first, active packages in activation order after it, nested
     * calls through the same seam. Same shape rule as templates: relative,
     * no traversal; containment is re-checked at every lookup.
     *
     * @param array<string, mixed> $manifest
     * @return array<int, string>
     */
    private static function validateComponentsField(array $manifest): array
    {
        if (!array_key_exists('components', $manifest)) {
            return [];
        }

        $value = $manifest['components'];
        if (!is_string($value) || trim($value) === '') {
            return ['Field "components" must be a non-empty package-relative directory path when present.'];
        }

        $trimmed = trim($value);
        if (strpos($trimmed, '..') !== false || $trimmed[0] === '/' || preg_match('#^[a-zA-Z0-9._/-]+$#', $trimmed) !== 1) {
            return ['Field "components" contains an invalid directory path: "' . $value . '". Must be a package-relative path without traversal.'];
        }

        return [];
    }


    /**
     * Validate the optional `assets` field (DES-03 companion, Decision 0067 R3).
     *
     * A list of package-relative directories whose files the static export
     * must carry: packages declare, the verifier collects — the freeze and
     * the verification read the SAME declaration list, no second list in
     * Core or the content module (R3's point). Same path gate as templates
     * and components; containment is re-derived at every collection.
     *
     * @param array<string, mixed> $manifest
     * @return array<int, string>
     */
    private static function validateAssetsField(array $manifest): array
    {
        if (!array_key_exists('assets', $manifest)) {
            return [];
        }

        $value = $manifest['assets'];
        if (!is_array($value) || array_keys($value) !== range(0, count($value) - 1)) {
            return ['Field "assets" must be a list of package-relative directory paths when present.'];
        }

        foreach ($value as $entry) {
            if (!is_string($entry) || trim($entry) === '') {
                return ['Field "assets" must be a list of non-empty package-relative directory paths.'];
            }

            $trimmed = trim($entry);
            if (strpos($trimmed, '..') !== false || $trimmed[0] === '/' || preg_match('#^[a-zA-Z0-9._/-]+$#', $trimmed) !== 1) {
                return ['Field "assets" contains an invalid directory path: "' . $entry . '". Must be a package-relative path without traversal.'];
            }
        }

        return [];
    }

    /**
     * Validate the optional `default_activated` field (DES-06 pilot).
     *
     * The shipped starter design must answer on a fresh install — an
     * installation whose pages say "No template found" is a broken product.
     * The manifest may therefore declare an activation DEFAULT; the default
     * only ever fires for packages on the operator's trust list
     * (extensions.verified, decision 0031 §2), so an installed package
     * cannot make itself live — the same reach-audit rule that keeps the
     * manifest away from `verified` itself (SEC-3, decision 0064).
     *
     * @param array<string, mixed> $manifest
     * @return array<int, string>
     */
    private static function validateDefaultActivatedField(array $manifest): array
    {
        if (!array_key_exists('default_activated', $manifest)) {
            return [];
        }

        if (!is_bool($manifest['default_activated'])) {
            return ['Field "default_activated" must be a boolean when present.'];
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

}
