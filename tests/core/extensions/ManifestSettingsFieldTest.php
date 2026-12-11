<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\ManifestValidator;
use PHPUnit\Framework\TestCase;

/**
 * The manifest `settings` key (v1.3 TASK-13).
 *
 * The generic settings subsystem existed orphaned: ExtensionManager could
 * store settings, an endpoint accepted them (unreachably — see
 * ExtensionSettingsEndpointTest), but a package had nowhere to DECLARE
 * what its settings are, so no form could ever be generated and no write
 * could ever be validated. The key mirrors `field_groups`: an object of
 * setting key => typed declaration. Types are the four the panel can
 * render without design work: text, textarea, number, boolean, select.
 * Module manifests stay without the key (the module's runtime config is
 * its own runtime/config.json, not a panel form).
 */
final class ManifestSettingsFieldTest extends TestCase
{
    private function base(array $extra = []): array
    {
        return array_merge([
            'name' => 'Settings Demo',
            'slug' => 'settings-demo',
            'version' => '1.0.0',
        ], $extra);
    }

    public function testAHonestSettingsBlockIsValid(): void
    {
        $result = ManifestValidator::validateExtensionManifest($this->base([
            'settings' => [
                'log_level' => [
                    'type' => 'select',
                    'label' => 'Log level',
                    'default' => 'debug',
                    'options' => ['debug' => 'Debug', 'info' => 'Info'],
                ],
                'keep_html' => ['type' => 'boolean', 'label' => 'Keep HTML'],
            ],
        ]));

        $this->assertTrue($result['valid'], 'errors: ' . implode(' | ', $result['errors']));
    }

    public function testTheKeyStaysOptional(): void
    {
        $result = ManifestValidator::validateExtensionManifest($this->base());
        $this->assertTrue($result['valid'], 'errors: ' . implode(' | ', $result['errors']));
    }

    public function testANonObjectValueIsRefused(): void
    {
        $result = ManifestValidator::validateExtensionManifest($this->base([
            'settings' => 'log_level',
        ]));
        $this->assertFalse($result['valid']);
    }

    public function testASettingKeyThatCannotBeNamedIsRefused(): void
    {
        foreach (['Log Level', 'logLevel', '', '9level'] as $bad) {
            $result = ManifestValidator::validateExtensionManifest($this->base([
                'settings' => [$bad => ['type' => 'text', 'label' => 'x']],
            ]));
            $this->assertFalse($result['valid'], 'key "' . $bad . '" must not reach a form or a save');
        }
    }

    public function testAnUndeclarableTypeIsRefused(): void
    {
        $result = ManifestValidator::validateExtensionManifest($this->base([
            'settings' => ['bg' => ['type' => 'color', 'label' => 'Color']],
        ]));
        $this->assertFalse($result['valid']);
    }

    public function testASelectWithoutOptionsIsRefused(): void
    {
        $result = ManifestValidator::validateExtensionManifest($this->base([
            'settings' => ['mode' => ['type' => 'select', 'label' => 'Mode']],
        ]));
        $this->assertFalse($result['valid']);
    }

    public function testADefaultThatContradictsItsTypeIsRefused(): void
    {
        $cases = [
            ['type' => 'number', 'default' => 'many'],
            ['type' => 'boolean', 'default' => 'maybe'],
            ['type' => 'select', 'default' => 'nope', 'options' => ['a' => 'A']],
        ];
        foreach ($cases as $declaration) {
            $result = ManifestValidator::validateExtensionManifest($this->base([
                'settings' => ['x' => $declaration + ['label' => 'x']],
            ]));
            $this->assertFalse($result['valid'], json_encode($declaration) . ' must not be declared');
        }
    }

    public function testTheModuleManifestRefusesTheKey(): void
    {
        $result = ManifestValidator::validateModuleManifest([
            'name' => 'Settings Module',
            'slug' => 'settings-module',
            'version' => '1.0.0',
            'settings' => ['x' => ['type' => 'text', 'label' => 'x']],
        ]);
        $this->assertFalse($result['valid'], 'a module declares its runtime in its own code, not in a panel form');
    }
}
