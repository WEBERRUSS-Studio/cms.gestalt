<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Blueprint;
use gestalt\FieldRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Tests for accept enforcement and the tel field type (task E29).
 *
 * Before E29 the accept attribute was decorative: makeFieldDefinition() dropped
 * any accept written in _fields.yml, formSchema() overwrote it with the
 * type-derived default, and validate() never looked at it. The panel wrote
 * accept="image/*" onto an input and nothing checked the saved value.
 */
class BlueprintAcceptTest extends TestCase
{
    /**
     * @return Blueprint
     */
    private function blueprintWith(array $fields): Blueprint
    {
        $bp = new Blueprint();
        $bp->parse(['fields' => $fields]);
        return $bp;
    }

    // ========================
    // accept survives the blueprint
    // ========================

    public function testDeclaredAcceptSurvivesFieldDefinition(): void
    {
        $bp = $this->blueprintWith([
            'hero' => ['type' => 'image', 'accept' => 'image/png'],
        ]);

        $fields = $bp->fields();
        $this->assertSame('image/png', $fields['hero']['accept']);
    }

    public function testDeclaredAcceptWinsOverTypeDefaultInFormSchema(): void
    {
        $bp = $this->blueprintWith([
            'hero'  => ['type' => 'image', 'accept' => 'image/png,image/webp'],
            'sheet' => ['type' => 'image'],
            'doc'   => ['type' => 'file', 'accept' => '.pdf,application/pdf'],
            'any'   => ['type' => 'file'],
        ]);

        $schema = $bp->formSchema();
        $this->assertSame('image/png,image/webp', $schema['hero']['accept']);
        // Without a declaration the type default still applies.
        $this->assertSame('image/*', $schema['sheet']['accept']);
        $this->assertSame('.pdf,application/pdf', $schema['doc']['accept']);
        $this->assertSame('*/*', $schema['any']['accept']);
    }

    // ========================
    // validate() honours accept
    // ========================

    public function testImageFieldAcceptsMatchingExtension(): void
    {
        $bp = $this->blueprintWith([
            'hero' => ['type' => 'image', 'accept' => 'image/*', 'label' => 'Hero'],
        ]);

        $result = $bp->validate(['hero' => 'uploads/studio/ryoku.png']);
        $this->assertTrue($result['valid'], 'a png must pass image/*');
    }

    public function testImageFieldRejectsNonImageWhenAcceptIsDeclared(): void
    {
        $bp = $this->blueprintWith([
            'hero' => ['type' => 'image', 'accept' => 'image/*', 'label' => 'Hero'],
        ]);

        $result = $bp->validate(['hero' => 'uploads/studio/notes.pdf']);
        $this->assertFalse($result['valid'], 'a pdf must not pass image/*');
        $this->assertNotEmpty($result['errors']);
    }

    /**
     * The shape is a valid image name, the accept is narrower: this is the case
     * the old code let through, because nothing compared against accept.
     */
    public function testAcceptMessageNamesTheAcceptedTypes(): void
    {
        $bp = $this->blueprintWith([
            'hero' => ['type' => 'image', 'accept' => 'image/png', 'label' => 'Hero'],
        ]);

        $result = $bp->validate(['hero' => 'uploads/studio/ryoku.webp']);
        $this->assertFalse($result['valid'], 'a webp must not pass image/png');
        $messages = array_values(array_filter($result['errors'], static fn ($e) => str_contains($e, 'accepted types')));
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Hero must match the accepted types: image/png.', $messages[0]);
    }

    public function testImageFieldHonoursConcreteSubtype(): void
    {
        $bp = $this->blueprintWith([
            'hero' => ['type' => 'image', 'accept' => 'image/png', 'label' => 'Hero'],
        ]);

        $this->assertTrue($bp->validate(['hero' => 'a.png'])['valid']);
        $this->assertTrue($bp->validate(['hero' => 'deep/path/b.webp'])['valid'] === false, 'webp is not png');
    }

    public function testAcceptSupportsExtensionRulesAndUnions(): void
    {
        $bp = $this->blueprintWith([
            'doc' => ['type' => 'file', 'accept' => '.pdf, .docx', 'label' => 'Document'],
        ]);

        $this->assertTrue($bp->validate(['doc' => 'uploads/a.pdf'])['valid']);
        $this->assertTrue($bp->validate(['doc' => 'uploads/a.docx'])['valid']);
        $this->assertFalse($bp->validate(['doc' => 'uploads/a.png'])['valid']);
    }

    public function testAcceptIsCheckedOnUrlsToo(): void
    {
        $bp = $this->blueprintWith([
            'hero' => ['type' => 'image', 'accept' => 'image/*', 'label' => 'Hero'],
        ]);

        $this->assertTrue($bp->validate(['hero' => 'https://cdn.example.org/media/ryoku.avif'])['valid']);
        $this->assertFalse($bp->validate(['hero' => 'https://cdn.example.org/media/ryoku.mp4'])['valid']);
    }

    public function testFileFieldWithoutAcceptStaysUnconstrained(): void
    {
        $bp = $this->blueprintWith([
            'doc' => ['type' => 'file', 'label' => 'Document'],
        ]);

        $this->assertTrue($bp->validate(['doc' => 'uploads/a.pdf'])['valid']);
        $this->assertTrue($bp->validate(['doc' => 'uploads/a.zip'])['valid']);
    }

    public function testEmptyValueIsAlwaysAccepted(): void
    {
        $bp = $this->blueprintWith([
            'hero' => ['type' => 'image', 'accept' => 'image/png', 'label' => 'Hero'],
        ]);

        $this->assertTrue($bp->validate(['hero' => ''])['valid'], 'an empty optional field must not fail accept');
    }

    // ========================
    // tel field type
    // ========================

    public function testTelTypeIsRegistered(): void
    {
        $registry = FieldRegistry::instance();
        $this->assertTrue($registry->has('tel'), 'tel must be a built-in field type');
        $this->assertSame('tel', $registry->get('tel')['input']);
    }

    public function testTelFieldReachesTheFormSchema(): void
    {
        $bp = $this->blueprintWith([
            'phone' => ['type' => 'tel', 'label' => 'Phone'],
        ]);

        $schema = $bp->formSchema();
        $this->assertSame('tel', $schema['phone']['type'], 'the input widget must be tel');
        $this->assertSame('tel', $schema['phone']['fieldType']);
    }

    public function testTelAcceptsCommonFormats(): void
    {
        $bp = $this->blueprintWith([
            'phone' => ['type' => 'tel', 'label' => 'Phone'],
        ]);

        foreach (['+49 69 348 742 50', '069/34874250', '(069) 348 742 50', '0049 69 34874250'] as $value) {
            $result = $bp->validate(['phone' => $value]);
            $this->assertTrue($result['valid'], 'must accept ' . $value);
        }
    }

    public function testTelRejectsNonPhoneContent(): void
    {
        $bp = $this->blueprintWith([
            'phone' => ['type' => 'tel', 'label' => 'Phone'],
        ]);

        foreach (['not a phone', '+49 (69) 348-742.50 x', '1234'] as $value) {
            $result = $bp->validate(['phone' => $value]);
            $this->assertFalse($result['valid'], 'must reject ' . $value);
        }
    }

    public function testTelEmptyIsAllowed(): void
    {
        $bp = $this->blueprintWith([
            'phone' => ['type' => 'tel', 'label' => 'Phone'],
        ]);

        $this->assertTrue($bp->validate(['phone' => ''])['valid']);
    }
}
