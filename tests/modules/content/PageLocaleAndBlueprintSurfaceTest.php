<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Page;
use gestalt\PageBlueprint;
use PHPUnit\Framework\TestCase;

/**
 * The Page members that absorb the api/pages/ calls (ARCH-11
 * instalment 24) — the locale reload (withLocale) and the three
 * blueprint members as instance calls. Pinned before the endpoints
 * rewire; Page then leaves the alias seam, the last endpoint call
 * shapes it carried gone (the blueprint statics and the reload
 * constructors had no other user — measured first).
 *
 * The reload shape is the one show.php and update.php built inline:
 * same directory, same slug, same parent, new locale — a new
 * instance, the original untouched.
 */
class PageLocaleAndBlueprintSurfaceTest extends TestCase
{
    private ?string $tempBase = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempBase = sys_get_temp_dir() . '/gestalt-page-surface-test-' . uniqid();
        mkdir($this->tempBase . '/00.parent', 0777, true);
        mkdir($this->tempBase . '/01.probe', 0777, true);
        file_put_contents($this->tempBase . '/01.probe/index.md', "---\ntitle: Probe\n---\n\nBody.\n");
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempBase);
        parent::tearDown();
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir), ['.', '..']) as $entry) {
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }

    private function page(): Page
    {
        $parent = new Page($this->tempBase . '/00.parent', 'parent');
        return new Page($this->tempBase . '/01.probe', 'probe', $parent);
    }

    public function testWithLocaleCarriesIdentityAndSwitchesLocale(): void
    {
        $page = $this->page();
        $german = $page->withLocale('de');

        $this->assertSame($page->directory(), $german->directory());
        $this->assertSame('probe', $german->slug());
        $this->assertSame('de', $german->locale());
        $this->assertSame('parent', $german->parent()->slug());
        // A reload is a new instance — the original keeps its locale.
        $this->assertNotSame('de', $page->locale());
    }

    public function testAllowedBlueprintTypesAnswersThePageBlueprintSet(): void
    {
        $this->assertSame(PageBlueprint::ALLOWED_TYPES, $this->page()->allowedBlueprintTypes());
    }

    public function testValidateBlueprintFieldsFlagsTheMissingTitleOnTheInstance(): void
    {
        $errors = $this->page()->validateBlueprintFields(['subtitle' => ['type' => 'text']]);
        $this->assertSame(['title'], array_keys($errors));
        $this->assertSame([], $this->page()->validateBlueprintFields(['title' => ['type' => 'text']]));
    }

    public function testSerializeSafeBlueprintFieldsRoundTripsAndGuards(): void
    {
        $good = ['title' => ['type' => 'text', 'required' => true]];
        $this->assertSame($good, $this->page()->serializeSafeBlueprintFields($good));

        // The round-trip guard, measured shape: a default carrying a
        // newline does not survive dump → parse and answers null.
        $unsafe = ['title' => ['type' => 'text'], 'body' => ['type' => 'textarea', 'default' => "line1\nline2"]];
        $this->assertNull($this->page()->serializeSafeBlueprintFields($unsafe));
    }
}
