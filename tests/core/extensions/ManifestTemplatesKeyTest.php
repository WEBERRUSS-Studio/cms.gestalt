<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\ManifestValidator;
use PHPUnit\Framework\TestCase;

/**
 * The `templates` manifest key (v1.3 TASK-14).
 *
 * A design extension is not a third package layer — Decision 0031 knows
 * two package kinds, and a design extension is an extension that ships
 * template overrides (Decision 0066: "design", not "theme"). The row's
 * sketch wanted a separate layer (core/themes/, THEMES_DIR, theme.json, a
 * ThemeManager); that would be a second installer, a second activation
 * store and a second truth. What ships instead: the extension manifest
 * declares a package-relative `templates` directory and Core overrides
 * through it (HookNames::TEMPLATE_FILE).
 *
 * Path gate mirrors `hooks`: package-relative, no traversal, no absolute
 * path — the containment re-check then happens at every lookup (the C23
 * lesson: write the rule once, measure it in every door).
 */
final class ManifestTemplatesKeyTest extends TestCase
{
    private function base(array $extra = []): array
    {
        return array_merge([
            'name' => 'Design Probe',
            'slug' => 'design-probe',
            'version' => '1.0.0',
        ], $extra);
    }

    public function testAHonestTemplatesKeyIsValid(): void
    {
        $result = ManifestValidator::validateExtensionManifest($this->base([
            'templates' => 'templates',
        ]));

        $this->assertTrue($result['valid'], 'errors: ' . implode(' | ', $result['errors']));
    }

    public function testTheKeyStaysOptional(): void
    {
        $result = ManifestValidator::validateExtensionManifest($this->base());
        $this->assertTrue($result['valid'], 'a manifest without templates validates exactly as before');
    }

    public function testATraversalValueIsRefused(): void
    {
        foreach (['../shared', '/etc', 'templates/../../site'] as $bad) {
            $result = ManifestValidator::validateExtensionManifest($this->base(['templates' => $bad]));
            $this->assertFalse($result['valid'], 'value "' . $bad . '" must not reach the resolver');
        }
    }

    public function testANonStringOrEmptyValueIsRefused(): void
    {
        foreach (['', ['templates'], 7] as $bad) {
            $result = ManifestValidator::validateExtensionManifest($this->base(['templates' => $bad]));
            $this->assertFalse($result['valid'], 'value of type ' . gettype($bad) . ' must be refused');
        }
    }

    public function testAModuleMayNotDeclareTemplates(): void
    {
        // The three pillars stay answerable: a module is a domain, an
        // extension is behaviour — overrides belong to the behaviour layer.
        $result = ManifestValidator::validateModuleManifest([
            'name' => 'Design Module',
            'slug' => 'design-module',
            'version' => '1.0.0',
            'content-provider' => 'gestalt\\ContentProvider',
            'templates' => 'templates',
        ]);

        $this->assertFalse($result['valid'], 'module manifests refuse templates like they refuse main and settings');
    }
}
