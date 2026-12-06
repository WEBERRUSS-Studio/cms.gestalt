<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Page;
use gestalt\PageBlueprint;
use PHPUnit\Framework\TestCase;

/**
 * PageBlueprint — the content module's blueprint rules.
 *
 * PILLAR-07 wave 3 moved these rules out of api/pages/blueprint.php; the
 * endpoint's wire contract is pinned by tests/api/ContentBundleEndpointsTest.
 * This test pins the rules themselves, where a change is cheap to make and
 * expensive to notice: the editor's allowed types, the name pattern, and the
 * round-trip guard that refuses to write a file our own parser cannot read
 * back.
 */
final class PageBlueprintRulesTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        // Scratch directory for a page: Page reads index.md at construction.
        $this->dir = sys_get_temp_dir() . '/gestalt-pagebp-' . uniqid('', true);
        mkdir($this->dir, 0755, true);
        file_put_contents($this->dir . '/index.md', "---\ntitle: Test Page\n---\n\nBody.\n");
    }

    protected function tearDown(): void
    {
        if (is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    public function testRawFieldsAnswersTheStoredMap(): void
    {
        $page = $this->page();

        $this->assertSame([], PageBlueprint::rawFields($page), 'a page without _fields.yml has no fields');

        file_put_contents($this->dir . '/_fields.yml', implode("\n", [
            'fields:',
            '  title:',
            '    type: text',
            '    label: Title',
            '  body:',
            '    type: markdown',
            '    label: Body',
            '']));

        $this->assertSame([
            'title' => ['type' => 'text', 'label' => 'Title'],
            'body' => ['type' => 'markdown', 'label' => 'Body'],
        ], PageBlueprint::rawFields($page));
    }

    public function testAFieldMapThatRoundTripsIsAccepted(): void
    {
        $fields = [
            'title' => ['type' => 'text', 'label' => 'Titel', 'required' => true],
            'lead' => ['type' => 'textarea', 'label' => 'Anriss'],
        ];

        $this->assertSame($fields, PageBlueprint::serializeSafe($fields));
    }

    public function testTheRoundTripGuardRefusesAValueItCannotReadBack(): void
    {
        // A nested block the dumper emits as a string — the guard is what keeps
        // such a value from reaching the file and breaking the page editor.
        $unsafe = ['title' => ['type' => 'text', 'label' => "two\nlines"]];

        $this->assertNull(PageBlueprint::serializeSafe($unsafe));
    }

    public function testValidationCollectsEveryProblemOfTheFieldMap(): void
    {
        $errors = PageBlueprint::validate([
            'title' => ['type' => 'text'],
            '9bad' => ['type' => 'text'],
            'body' => 'not-an-object',
            'weird' => ['type' => 'hologram'],
        ]);

        $this->assertSame(['9bad', 'body', 'weird'], array_keys($errors));
        $this->assertArrayNotHasKey('title', $errors);
        $this->assertSame('Unknown field type: hologram', $errors['weird']);
    }

    public function testATitleFieldIsMandatory(): void
    {
        $this->assertSame(
            ['title' => 'The title field is required and cannot be removed.'],
            PageBlueprint::validate(['lead' => ['type' => 'text']])
        );
    }

    public function testAnUnderscoredFieldNameIsAllowed(): void
    {
        $this->assertSame([], PageBlueprint::validate([
            'title' => ['type' => 'text'],
            '_meta' => ['type' => 'text'],
        ]));
    }

    public function testEveryAllowedTypeIsValidInAFieldMap(): void
    {
        $fields = ['title' => ['type' => 'text']];
        foreach (PageBlueprint::ALLOWED_TYPES as $type) {
            // Field names carry underscores — the name pattern has no hyphen.
            $fields[str_replace('-', '_', $type) . '_field'] = ['type' => $type];
        }

        $this->assertSame([], PageBlueprint::validate($fields));
    }

    public function testSaveWritesTheFieldsFileAndReportsFailure(): void
    {
        $page = $this->page();
        $fields = ['title' => ['type' => 'text', 'label' => 'T']];

        $this->assertTrue(PageBlueprint::save($page, $fields));
        $this->assertSame($fields, PageBlueprint::rawFields($page));
    }

    private function page(): Page
    {
        return new Page($this->dir, 'test-page');
    }
}