<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Blueprint;
use PHPUnit\Framework\TestCase;

/**
 * Characterization of the blueprint seams the GODFILE-04 split moves
 * (the net first): the parse side (normalization + the re-parse
 * preservation the by-ref seam must keep), the formSchema side (the
 * format output), and the per-field accessor reads. Every assertion is
 * measured from the behaviour as it stands — green before AND after the
 * move; the public surface never re-points.
 */
class BlueprintSplitSeamsTest extends TestCase
{
    private function blueprint(): Blueprint
    {
        return new Blueprint([
            'searchFields' => ['title', 'body'],
            'cloneExcludes' => ['internal'],
            'fields' => [
                'title' => ['type' => 'text', 'required' => true],
                'body' => ['type' => 'markdown'],
                'status' => [
                    'type' => 'select',
                    'options' => ['draft', 'published'],
                    'if' => ['and' => ['editor === true']],
                ],
                'hero' => ['type' => 'image'],
                'legacy' => ['type' => 'text', 'hidden' => true],
                'meta' => ['type' => 'text', 'readonly' => true, 'width' => '50%'],
            ],
        ]);
    }

    public function testParseNormalizesDefinitionsAndCarriesTheSideConfig(): void
    {
        $bp = $this->blueprint();

        $this->assertSame(['title', 'body', 'status', 'hero', 'legacy', 'meta'], $bp->fieldNames());
        $this->assertSame('text', $bp->fieldType('title'));
        $this->assertTrue($bp->isRequired('title'));
        $this->assertSame(['title', 'body'], $bp->searchFields());
        $this->assertSame(['internal'], $bp->cloneExcludes());
        // The condition is normalized at parse time (v1.3 TASK-06).
        $this->assertNotNull($bp->fieldCondition('status'));
    }

    public function testReParsePreservesTheSideConfigAndAccumulatesConditions(): void
    {
        $bp = $this->blueprint();

        // A re-parse with a config carrying none of the side keys keeps
        // what the first parse held — the preservation the seam must not
        // change — and conditions accumulate (parse never reset them).
        $bp->parse(['fields' => ['extra' => ['type' => 'text', 'if' => ['and' => ['x >= 1']]]]]);

        $this->assertSame(['title', 'body'], $bp->searchFields());
        $this->assertSame(['internal'], $bp->cloneExcludes());
        $this->assertContains('extra', $bp->fieldNames());
        $this->assertNotNull($bp->fieldCondition('status'));
        $this->assertNotNull($bp->fieldCondition('extra'));
    }

    public function testFormSchemaShapesTheFormatOutput(): void
    {
        $schema = $this->blueprint()->formSchema();

        // Hidden fields never reach the form.
        $this->assertArrayNotHasKey('legacy', $schema);

        // The select's options format to value/label pairs, string keys
        // humanized; the condition rides along as 'if'.
        $this->assertSame(
            [
                ['value' => 'draft', 'label' => 'Draft'],
                ['value' => 'published', 'label' => 'Published'],
            ],
            $schema['status']['options'],
        );
        $this->assertArrayHasKey('if', $schema['status']);

        // Type-specific properties: the image's declared-default accept,
        // the markdown editor flag.
        $this->assertSame('image/*', $schema['hero']['accept']);
        $this->assertSame('markdown', $schema['body']['editor']);

        // Readonly + width carry through.
        $this->assertTrue($schema['meta']['readonly']);
        $this->assertSame('50%', $schema['meta']['width']);
    }

    public function testStructureSubFieldsReachTheSchemaAsAList(): void
    {
        $bp = new Blueprint([
            'fields' => [
                'footer' => [
                    'type' => 'structure',
                    'fields' => [
                        'link' => ['type' => 'text', 'label' => 'Link'],
                        'visible' => 'checkbox',
                    ],
                ],
            ],
        ]);

        $fields = $bp->formSchema()['footer']['fields'];

        // The panel iterates with forEach — a list, every entry named.
        $this->assertArrayHasKey(0, $fields);
        $this->assertSame('link', $fields[0]['name']);
        $this->assertSame('Link', $fields[0]['label']);
        // The `sub: type` shorthand normalizes through the same maker.
        $this->assertSame('checkbox', $fields[1]['type']);
    }

    public function testAccessorsReadEveryFieldProperty(): void
    {
        $bp = $this->blueprint();

        $this->assertSame('Body', $bp->fieldLabel('body'));
        // Unknown field: the type falls back to text, the label humanizes.
        $this->assertSame('text', $bp->fieldType('nope'));
        $this->assertSame('My custom field', $bp->fieldLabel('my_custom_field'));
        $this->assertFalse($bp->isRequired('nope'));

        // The fallback opt-out (v1.3 TASK-10): true unless declared false.
        $this->assertTrue($bp->fieldFallback('title'));
        $this->assertTrue($bp->fieldFallback('nope'));

        $this->assertSame([], $bp->options('nope'));
        $this->assertSame('', $bp->helpText('title'));
        $this->assertSame('', $bp->placeholder('title'));
        $this->assertTrue($bp->isHidden('legacy'));
        $this->assertFalse($bp->isHidden('title'));
        $this->assertTrue($bp->isReadonly('meta'));
        $this->assertSame('100%', $bp->width('title'));
        $this->assertSame('50%', $bp->width('meta'));
        // Unknown field: the accessor's own default, not the maker's.
        $this->assertSame('100%', $bp->width('nope'));
    }

    public function testFallbackFalseIsHonouredPerField(): void
    {
        $bp = new Blueprint([
            'fields' => [
                'lead' => ['type' => 'text', 'fallback' => false],
            ],
        ]);

        $this->assertFalse($bp->fieldFallback('lead'));
    }
}
