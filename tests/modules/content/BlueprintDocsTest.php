<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\BlueprintDocs;
use gestalt\Collection;
use PHPUnit\Framework\TestCase;

/**
 * v1.3 TASK-15 — blueprint documentation generated from the shipped
 * read-side, not from a second blueprint model.
 *
 * The row's sketch described a BlueprintDocGenerator with its own field
 * array shapes (`['name' => ..., 'type' => ...]`) — a second representation
 * of the blueprint is exactly how docs go stale (the pattern v1.2 TASK-05
 * documented). What ships instead: the generator rides the Blueprint
 * accessors the panel and the entry forms already use (fieldType,
 * isRequired, defaultValue, options, fallback, condition), so the markdown
 * cannot drift from the live definition.
 *
 * Placement follows the same lesson as the CLI row: the generator reads the
 * content domain, so it lives in the content module — Core may not name a
 * module class (CoreBoundaryTest), and `core/` was the sketch's placement.
 *
 * The sketch's date stamp is decided against: a timestamped header makes
 * every regeneration a diff and makes byte-pin tests impossible; the header
 * names the command that produces the file instead.
 */
final class BlueprintDocsTest extends TestCase
{
    private string $slug = '';

    protected function setUp(): void
    {
        // The scratch content tree of the suite (tests/bootstrap.php) is the
        // write target — same isolation make:collection uses.
        $this->slug = 'docs-' . substr(md5(uniqid('', true)), 0, 6);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg(CONTENT_COLLECTIONS_DIR . '/' . $this->slug));
    }

    private function documentedCollection(): Collection
    {
        $collection = new Collection($this->slug);
        $collection->setConfig([
            'name' => 'Docs Probe',
            'template' => $this->slug,
            'entryTemplate' => $this->slug . '.php',
            'softDeletes' => true,
            'revisions' => true,
        ]);
        $this->assertTrue($collection->createDirectory());
        $this->assertTrue($collection->saveBlueprint(['fields' => [
            'title' => ['type' => 'text', 'label' => 'Title', 'required' => true],
            'status' => [
                'type' => 'select',
                'label' => 'Status',
                'default' => 'published',
                'options' => ['published' => 'Published', 'draft' => 'Draft'],
            ],
            'notes' => [
                'type' => 'textarea',
                'label' => 'Notes',
                'help' => 'Internal only',
                'fallback' => false,
            ],
            'badge' => [
                'type' => 'text',
                'label' => 'Badge',
                'if' => ['and' => ['status === "published"']],
            ],
        ]]));

        // Reload through the shipped read path — the blueprint lives in the
        // fields file, and the docs generator must read what the product
        // reads, not an in-memory config the write happened to leave behind.
        $reloaded = Collection::findByName($this->slug);
        $this->assertNotNull($reloaded);

        return $reloaded;
    }

    public function testTheMarkdownCarriesTheBlueprintThroughTheLiveAccessors(): void
    {
        $markdown = BlueprintDocs::render([$this->documentedCollection()]);

        $this->assertStringContainsString('## Docs Probe', $markdown);
        $this->assertStringContainsString('| `title` | text | Title |', $markdown);
        $this->assertStringContainsString('| Required |', $markdown);
        // Options, default, help, the no-fallback flag and the condition
        // all come from the Blueprint accessors — the row's whole point is
        // that the docs show what the entry form enforces. The Options
        // cell carries the storable values, not their display labels.
        $this->assertStringContainsString('published, draft', $markdown);
        $this->assertStringContainsString('Internal only', $markdown);
        $this->assertStringContainsString('status === "published"', $markdown);
    }

    public function testTheOutputIsDeterministic(): void
    {
        $collection = $this->documentedCollection();

        $this->assertSame(BlueprintDocs::render([$collection]), BlueprintDocs::render([$collection]));
        $this->assertStringNotContainsString(date('H:i'), BlueprintDocs::render([$collection]));
    }

    public function testACollectionWithoutAFieldsFileShowsTheShippedDefaults(): void
    {
        // The live contract, documented rather than waved: a collection with
        // no fields file renders the default blueprint the product itself
        // uses (Blueprint::fromSimpleFields), because the docs show what the
        // entry form enforces — and the form enforces the defaults too.
        $collection = new Collection($this->slug . '-bare');
        $collection->setConfig(['name' => 'Bare Probe', 'template' => $this->slug]);
        $collection->createDirectory();

        $markdown = BlueprintDocs::render([Collection::findByName($this->slug . '-bare')]);

        $this->assertStringContainsString('## Bare Probe', $markdown);
        $this->assertStringContainsString('| `title` |', $markdown);
        $this->assertStringContainsString('| `content` |', $markdown);
        exec('rm -rf ' . escapeshellarg(CONTENT_COLLECTIONS_DIR . '/' . $this->slug . '-bare'));
    }

    public function testAnExplicitlyEmptyBlueprintSaysNoFields(): void
    {
        $collection = new Collection($this->slug . '-none');
        $collection->setConfig(['name' => 'None Probe', 'template' => $this->slug, 'fields' => []]);
        $collection->createDirectory();

        $markdown = BlueprintDocs::render([Collection::findByName($this->slug . '-none')]);

        $this->assertStringContainsString('No fields defined', $markdown);
        exec('rm -rf ' . escapeshellarg(CONTENT_COLLECTIONS_DIR . '/' . $this->slug . '-none'));
    }

    public function testATableCellCannotBreakTheTable(): void
    {
        // The label is editor content: a pipe would silently re-shape the
        // markdown table for everyone reading it.
        $collection = new Collection($this->slug . '-pipe');
        $collection->setConfig(['name' => 'Pipe Probe', 'template' => $this->slug]);
        $collection->createDirectory();
        $collection->saveBlueprint(['fields' => [
            'weird' => ['type' => 'text', 'label' => 'A | B'],
        ]]);

        $markdown = BlueprintDocs::render([Collection::findByName($this->slug . '-pipe')]);
        $matches = array_values(preg_grep('/`weird`/', explode("\n", $markdown)) ?: []);
        $this->assertNotEmpty($matches, 'the field row must be present');
        // The unescaped pipe would become a fourth column; the escaped form
        // is the one markdown readers see as the label.
        $this->assertStringContainsString('A \| B', $matches[0]);

        exec('rm -rf ' . escapeshellarg(CONTENT_COLLECTIONS_DIR . '/' . $this->slug . '-pipe'));
    }
}
