<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\Extension;
use gestalt\ManifestValidator;
use PHPUnit\Framework\TestCase;

/**
 * `field_groups` — the manifest key v1.3 TASK-05 names and the tree lacked
 * (measured 2026-12-11: the validator's known keys carried no group
 * declaration, so a package shipping reusable field groups had nowhere
 * honest to declare them).
 *
 * The shape mirrors `hooks`: an object of group slug => package-relative
 * file path. The slug regex is the blueprint-facing one (`extends: [slug]`
 * resolves it), the path gate is the hooks gate with a .yml/.yaml tail.
 * The key stays OPTIONAL — a manifest without it validates exactly as
 * before.
 */
final class ManifestFieldGroupsTest extends TestCase
{
    private function base(array $extra = []): array
    {
        return array_merge([
            'name' => 'Group Package',
            'slug' => 'group-package',
            'version' => '1.0.0',
        ], $extra);
    }

    public function testAHonestFieldGroupsBlockIsValid(): void
    {
        $result = ManifestValidator::validateExtensionManifest($this->base([
            'field_groups' => [
                'seo' => 'field_groups/seo.yml',
                'author-card' => 'field_groups/author.yml',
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
            'field_groups' => 'seo.yml',
        ]));
        $this->assertFalse($result['valid']);
    }

    public function testASlugThatCannotBeNamedInExtendsIsRefused(): void
    {
        foreach (['SEO', 'seo fields', 'seo_fields', ''] as $bad) {
            $result = ManifestValidator::validateExtensionManifest($this->base([
                'field_groups' => [$bad => 'field_groups/seo.yml'],
            ]));
            $this->assertFalse($result['valid'], 'slug "' . $bad . '" must not reach a blueprint');
        }
    }

    public function testAPathOutsideThePackageIsRefused(): void
    {
        $result = ManifestValidator::validateExtensionManifest($this->base([
            'field_groups' => ['seo' => '../shared/seo.yml'],
        ]));
        $this->assertFalse($result['valid']);
        $this->assertNotEmpty(array_filter(
            $result['errors'],
            fn (string $e): bool => str_contains($e, 'traversal') || str_contains($e, '..')
        ));
    }

    public function testAGroupFileMustBeYaml(): void
    {
        $result = ManifestValidator::validateExtensionManifest($this->base([
            'field_groups' => ['seo' => 'field_groups/seo.php'],
        ]));
        $this->assertFalse($result['valid']);
    }
}
