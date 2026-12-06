<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\ManifestValidator;
use gestalt\tests\TestCase;

/**
 * PILLAR-08 Groups B+C — the "content-provider" manifest field.
 *
 * Discovery validates the SHAPE (a fully-qualified class-name string), the
 * same way the "collections" field is validated: shape at discovery, meaning
 * at resolution (see ContentProviderContractTest). The field is optional — a
 * module that serves no content simply does not carry it.
 */
final class ManifestValidatorModuleProviderTest extends TestCase
{
    /** @return array<string, mixed> */
    private function base(): array
    {
        $base = json_decode(
            (string) file_get_contents(BASE_PATH . '/modules/content/module.json'),
            true
        );
        $this->assertIsArray($base, 'the shipped module.json is the valid base fixture');
        // The shipped module will carry the field after this wave; the
        // without-the-key case must stay testable.
        unset($base['content-provider']);
        return $base;
    }

    public function testFieldIsOptional(): void
    {
        $result = ManifestValidator::validateModuleManifest($this->base());

        $this->assertTrue($result['valid'], 'a module without content-provider is valid: ' . implode('; ', $result['errors']));
    }

    public function testFullyQualifiedClassNameIsAccepted(): void
    {
        $manifest = $this->base();
        $manifest['content-provider'] = 'gestalt\\ContentDomainProvider';

        $result = ManifestValidator::validateModuleManifest($manifest);

        $this->assertTrue($result['valid'], implode('; ', $result['errors']));
    }

    public function testNonStringIsRefused(): void
    {
        $manifest = $this->base();
        $manifest['content-provider'] = 42;

        $result = ManifestValidator::validateModuleManifest($manifest);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('content-provider', implode('; ', $result['errors']));
    }

    public function testEmptyStringIsRefused(): void
    {
        $manifest = $this->base();
        $manifest['content-provider'] = '   ';

        $result = ManifestValidator::validateModuleManifest($manifest);

        $this->assertFalse($result['valid']);
    }

    public function testTraversalInADeclarationIsRefused(): void
    {
        $manifest = $this->base();
        $manifest['content-provider'] = 'gestalt\\..\\..\\etc';

        $result = ManifestValidator::validateModuleManifest($manifest);

        $this->assertFalse($result['valid'], 'a declaration is a class name, never a path');
    }
}