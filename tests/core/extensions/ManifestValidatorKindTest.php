<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use PHPUnit\Framework\Attributes\DataProvider;
use gestalt\ManifestValidator;
use PHPUnit\Framework\TestCase;

/**
 * The manifest kind (decision 0031 §4): one validator, two package kinds,
 * the manifest file present decides which schema runs. Mirror tests for
 * ManifestValidator's kind surface — kindFromManifestFilename(), the
 * validateManifest() dispatcher and validateModuleManifest().
 */
class ManifestValidatorKindTest extends TestCase
{
    // ========================
    // kindFromManifestFilename
    // ========================

    public function testKindFromManifestFilenameRecognizesExtensionJson(): void
    {
        $this->assertSame(
            ManifestValidator::KIND_EXTENSION,
            ManifestValidator::kindFromManifestFilename('extension.json')
        );
    }

    public function testKindFromManifestFilenameRecognizesModuleJson(): void
    {
        $this->assertSame(
            ManifestValidator::KIND_MODULE,
            ManifestValidator::kindFromManifestFilename('module.json')
        );
    }

    public function testKindFromManifestFilenameUsesTheBasename(): void
    {
        $this->assertSame(
            ManifestValidator::KIND_EXTENSION,
            ManifestValidator::kindFromManifestFilename('/some/staging/dir/extension.json')
        );
        $this->assertSame(
            ManifestValidator::KIND_MODULE,
            ManifestValidator::kindFromManifestFilename('vendor/package/module.json')
        );
    }

    public function testKindFromManifestFilenameTrimsWhitespace(): void
    {
        $this->assertSame(
            ManifestValidator::KIND_MODULE,
            ManifestValidator::kindFromManifestFilename("  module.json  ")
        );
    }

    #[DataProvider('nonManifestFilenames')]
    public function testKindFromManifestFilenameReturnsNullForOtherFiles(string $filename): void
    {
        $this->assertNull(ManifestValidator::kindFromManifestFilename($filename));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonManifestFilenames(): array
    {
        return [
            'empty' => [''],
            'backup-suffix' => ['extension.json.bak'],
            'wrong-extension' => ['module.txt'],
            'legacy-name' => ['plugins.json'],
            'case-differs' => ['extension.JSON'],
        ];
    }

    // ========================
    // validateManifest dispatcher
    // ========================

    public function testDispatcherRoutesTheExtensionKind(): void
    {
        $result = ManifestValidator::validateManifest(
            self::extensionManifest(),
            ManifestValidator::KIND_EXTENSION
        );
        $this->assertTrue($result['valid'], implode(', ', $result['errors']));
    }

    public function testDispatcherRoutesTheModuleKind(): void
    {
        $result = ManifestValidator::validateManifest(
            self::moduleManifest(),
            ManifestValidator::KIND_MODULE
        );
        $this->assertTrue($result['valid'], implode(', ', $result['errors']));
    }

    public function testFilenameKindFeedsTheDispatcher(): void
    {
        $extensionKind = ManifestValidator::kindFromManifestFilename('extension.json');
        $moduleKind = ManifestValidator::kindFromManifestFilename('module.json');

        $this->assertTrue(
            ManifestValidator::validateManifest(self::extensionManifest(), (string) $extensionKind)['valid']
        );
        $this->assertTrue(
            ManifestValidator::validateManifest(self::moduleManifest(), (string) $moduleKind)['valid']
        );
    }

    #[DataProvider('unknownKinds')]
    public function testDispatcherRefusesUnknownKind(string $kind): void
    {
        $result = ManifestValidator::validateManifest(self::moduleManifest(), $kind);

        $this->assertFalse($result['valid']);
        $this->assertNotEmpty($result['errors']);
        $this->assertStringContainsString('Unknown manifest kind', $result['errors'][0]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unknownKinds(): array
    {
        return [
            'legacy-plugin' => ['plugin'],
            'empty' => [''],
            'arbitrary' => ['theme'],
        ];
    }

    public function testExtensionManifestWithIocFieldsIsRefusedUnderModuleKind(): void
    {
        $result = ManifestValidator::validateManifest(
            self::extensionManifest(),
            ManifestValidator::KIND_MODULE
        );

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('extension.json', implode('|', $result['errors']));
    }

    // ========================
    // validateModuleManifest
    // ========================

    public function testModuleManifestRequiresOnlyTheSharedBaseFields(): void
    {
        $result = ManifestValidator::validateModuleManifest(self::moduleManifest());

        $this->assertTrue($result['valid'], implode(', ', $result['errors']));
    }

    public function testModuleManifestAcceptsAllOptionalBaseFields(): void
    {
        $manifest = self::moduleManifest() + [
            'description' => 'A test module.',
            'author' => 'WEBERRUSS Studio',
            'website' => 'https://example.com',
            'gestalt_min_version' => '0.1.0',
            'php_min_version' => '8.1.0',
            'license' => 'MIT',
        ];

        $result = ManifestValidator::validateModuleManifest($manifest);
        $this->assertTrue($result['valid'], implode(', ', $result['errors']));
    }

    #[DataProvider('requiredIdentityFields')]
    public function testModuleManifestRequiresEachIdentityField(string $field): void
    {
        $manifest = self::moduleManifest();
        unset($manifest[$field]);

        $result = ManifestValidator::validateModuleManifest($manifest);
        $this->assertFalse($result['valid'], 'Field "' . $field . '" is required in a module manifest');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function requiredIdentityFields(): array
    {
        return [
            'name' => ['name'],
            'slug' => ['slug'],
            'version' => ['version'],
        ];
    }

    public function testModuleManifestSlugMustBeKebabCase(): void
    {
        $manifest = self::moduleManifest();
        $manifest['slug'] = 'TestModule';

        $result = ManifestValidator::validateModuleManifest($manifest);
        $this->assertFalse($result['valid']);
    }

    public function testModuleManifestVersionMustBeSemVer(): void
    {
        $manifest = self::moduleManifest();
        $manifest['version'] = 'not-a-version';

        $result = ManifestValidator::validateModuleManifest($manifest);
        $this->assertFalse($result['valid']);
    }

    #[DataProvider('iocFields')]
    public function testModuleManifestRefusesEveryIocField(string $field, mixed $value): void
    {
        $manifest = self::moduleManifest();
        $manifest[$field] = $value;

        $result = ManifestValidator::validateModuleManifest($manifest);

        $this->assertFalse(
            $result['valid'],
            'Field "' . $field . '" belongs to extension.json and must be refused here'
        );
        $joined = implode('|', $result['errors']);
        $this->assertStringContainsString($field, $joined);
        $this->assertStringContainsString('extension.json', $joined);
    }

    // Decision 0037 / ARCH-07: hooks moved from "refused for modules" to
    // "shared field, same strictness both kinds".

    public function testModuleManifestCarriesItsOwnHooksSinceDecision0037(): void
    {
        $manifest = self::moduleManifest();
        $manifest['hooks'] = ['content.markdown' => 'hooks/markdown.php'];

        $result = ManifestValidator::validateModuleManifest($manifest);

        $this->assertTrue($result['valid'], implode('|', $result['errors']));
        $this->assertStringNotContainsString('extension.json', implode('|', $result['errors']));
    }

    public function testModuleHooksFieldKeepsTheExtensionStrictness(): void
    {
        $manifest = self::moduleManifest();
        $manifest['hooks'] = ['no-dot-name' => '../escape.php'];

        $result = ManifestValidator::validateModuleManifest($manifest);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('no-dot-name', implode('|', $result['errors']));
    }

    /**
     * The lifecycle-hook validation used to sit BELOW a `return` in
     * validateExtensionManifest — dead code since whoever inserted that
     * return, never executed, never noticed. Pinned now: an empty
     * activation_hook must be refused, in both directions of the mistake
     * (refused here; would pass with the dead block restored).
     */
    public function testExtensionLifecycleHookNamesAreActuallyValidated(): void
    {
        $manifest = self::extensionManifest();
        $manifest['activation_hook'] = '';

        $this->assertFalse(ManifestValidator::validateExtensionManifest($manifest)['valid']);
    }

    // ========================
    // The module-only fields (PILLAR-02: what a module actually needs)
    // ========================

    public function testModuleManifestAcceptsACollectionsMap(): void
    {
        $manifest = self::moduleManifest() + [
            'collections' => ['products' => 'content', 'team' => 'content/team'],
        ];

        $result = ManifestValidator::validateModuleManifest($manifest);
        $this->assertTrue($result['valid'], implode(', ', $result['errors']));
    }

    public function testModuleManifestAcceptsAnEmptyCollectionsMap(): void
    {
        $manifest = self::moduleManifest() + ['collections' => []];

        $result = ManifestValidator::validateModuleManifest($manifest);
        $this->assertTrue($result['valid'], implode(', ', $result['errors']));
    }

    public function testModuleManifestRefusesANonArrayCollectionsField(): void
    {
        $manifest = self::moduleManifest() + ['collections' => 'content'];

        $result = ManifestValidator::validateModuleManifest($manifest);
        $this->assertFalse($result['valid']);
    }

    public function testModuleManifestRefusesAnInvalidCollectionName(): void
    {
        $manifest = self::moduleManifest() + ['collections' => ['Products!' => 'content']];

        $result = ManifestValidator::validateModuleManifest($manifest);
        $this->assertFalse($result['valid']);
    }

    public function testModuleManifestRefusesACollectionPathWithTraversal(): void
    {
        $manifest = self::moduleManifest() + ['collections' => ['products' => '../outside']];

        $result = ManifestValidator::validateModuleManifest($manifest);
        $this->assertFalse($result['valid']);
    }

    public function testModuleManifestRefusesAnAbsoluteCollectionPath(): void
    {
        $manifest = self::moduleManifest() + ['collections' => ['products' => '/etc']];

        $result = ManifestValidator::validateModuleManifest($manifest);
        $this->assertFalse($result['valid']);
    }

    /**
     * Realistic values — the refusal is presence-based (array_key_exists),
     * but the fixture should not pass for the wrong reason.
     *
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function iocFields(): array
    {
        return [
            'main' => ['main', 'index.php'],
            'dependencies' => ['dependencies', ['other-extension' => '>=1.0.0']],
            'conflicts' => ['conflicts', '*'],
            'multi_user' => ['multi_user', true],
            'allowed_roles' => ['allowed_roles', ['admin']],
            // 'hooks' left this list with Decision 0037 (ARCH-07): a module's
            // own domain-event names are a contribution, not the IoC surface.
            // The new pair of tests below pins the new side; the loader fields
            // (activation/deactivation/main…) stay refused.
            'activation_hook' => ['activation_hook', 'hooks/activate.php'],
            'deactivation_hook' => ['deactivation_hook', 'hooks/deactivate.php'],
            'uninstall_hook' => ['uninstall_hook', 'hooks/uninstall.php'],
        ];
    }

    // ========================
    // The extension kind is unaffected
    // ========================

    public function testExtensionManifestStillCarriesTheIocSurface(): void
    {
        $result = ManifestValidator::validateExtensionManifest(self::extensionManifest());

        $this->assertTrue($result['valid'], implode(', ', $result['errors']));
    }

    public function testExtensionManifestStillSharesTheBaseFields(): void
    {
        $manifest = self::extensionManifest();
        unset($manifest['name']);

        $result = ManifestValidator::validateExtensionManifest($manifest);
        $this->assertFalse($result['valid']);
    }

    public function testUpdateManifestUsesSemVerPrecedenceForTheCurrentVersion(): void
    {
        $stablePromotion = ManifestValidator::validateUpdateManifest(
            ['version' => '1.0.0'],
            '1.0.0-beta.1'
        );
        $preReleaseDowngrade = ManifestValidator::validateUpdateManifest(
            ['version' => '1.0.0-beta.1'],
            '1.0.0'
        );

        $this->assertTrue($stablePromotion['valid'], implode('|', $stablePromotion['errors']));
        $this->assertFalse($preReleaseDowngrade['valid']);
    }

    // ========================
    // Fixtures
    // ========================

    /**
     * @return array<string, mixed>
     */
    private static function moduleManifest(): array
    {
        return [
            'name' => 'Test Module',
            'slug' => 'test-module',
            'version' => '1.0.0',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function extensionManifest(): array
    {
        return [
            'name' => 'Test Extension',
            'slug' => 'test-extension',
            'version' => '1.0.0',
            'hooks' => [
                'content.markdown' => 'hooks/markdown.php',
            ],
            'dependencies' => [
                'other-extension' => '>=1.0.0',
            ],
            'allowed_roles' => ['admin'],
        ];
    }
}
