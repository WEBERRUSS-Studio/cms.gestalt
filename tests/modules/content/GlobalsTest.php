<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use PHPUnit\Framework\TestCase;

/**
 * Globals-Tests (E9).
 *
 * Testet den Blueprint-Typ "globals": type()/isGlobals(), den idempotenten
 * Singleton (ensureSingleton()) und den Template-Helper globals() mit
 * Default-Absicherung.
 */
class GlobalsTest extends TestCase
{
    private string $name;
    private string $dir;

    protected function setUp(): void
    {
        require_once BASE_PATH . '/core/template/renderer.php';
        $this->name = 'e9-globals-' . substr(md5(uniqid('', true)), 0, 8);
        $this->dir = CONTENT_COLLECTIONS_DIR . '/' . $this->name;
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0777, true);
        }
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->dir);
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir), ['.', '..']) as $file) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }

    private function writeConfig(string $extra = ''): void
    {
        // Block-style field definitions: the core YamlParser does not support
        // flow mappings ({type: text}) — they are kept as raw strings and the
        // field definition is silently lost.
        $yaml = "name: {$this->name}\ntype: globals\nblueprint:\n  fields:\n    footer_note:\n      type: text\n";
        if ($extra !== '') {
            $yaml .= $extra;
        }
        file_put_contents($this->dir . '/_config.yml', $yaml);
    }

    // ── type() / isGlobals() ──────────────────────────────────

    public function testTypeDefaultsToCollection(): void
    {
        $c = Collection::fromConfig('news', []);
        $this->assertSame('collection', $c->type());
        $this->assertFalse($c->isGlobals());
    }

    public function testTypeGlobalsFromConfig(): void
    {
        $c = Collection::fromConfig('contact', ['type' => 'globals']);
        $this->assertSame('globals', $c->type());
        $this->assertTrue($c->isGlobals());
    }

    public function testUnknownTypeFallsBackToCollection(): void
    {
        $c = Collection::fromConfig('x', ['type' => 'weird']);
        $this->assertSame('collection', $c->type());
        $this->assertFalse($c->isGlobals());
    }

    // ── ensureSingleton() ─────────────────────────────────────

    public function testEnsureSingletonCreatesIdempotently(): void
    {
        $this->writeConfig();
        $c = Collection::findByName($this->name);
        $this->assertNotNull($c);
        $this->assertTrue($c->isGlobals());

        $e1 = $c->ensureSingleton();
        $this->assertFileExists($this->dir . '/globals.md');

        // Idempotent: second call returns the same entry, no second file.
        $e2 = $c->ensureSingleton();
        $this->assertSame($e1->getFilePath(), $e2->getFilePath());
        $this->assertCount(1, $c->entries());
    }

    public function testEnsureSingletonRejectsNormalCollection(): void
    {
        file_put_contents($this->dir . '/_config.yml', "name: {$this->name}\n");
        $c = Collection::findByName($this->name);
        $this->assertNotNull($c);
        $this->expectException(\LogicException::class);
        $c->ensureSingleton();
    }

    public function testEnsureSingletonWithRequiredFields(): void
    {
        // A globals collection whose blueprint declares required fields must
        // still create its singleton as an empty draft shell — the first open
        // of the panel form fills the fields in, and Entry::save enforces them
        // on save. (Before: required validation at creation made the singleton
        // impossible to create, breaking the globals page for required fields.)
        $yaml = "name: {$this->name}\ntype: globals\nblueprint:\n  fields:\n    phone:\n      type: text\n      required: true\n    email:\n      type: email\n      required: true\n";
        file_put_contents($this->dir . '/_config.yml', $yaml);
        $c = Collection::findByName($this->name);
        $this->assertNotNull($c);
        $this->assertTrue($c->isGlobals());

        $e = $c->ensureSingleton();
        $this->assertFileExists($this->dir . '/globals.md');
        $this->assertSame($this->name, $e->get('title'));

        // Saving an incomplete entry (required fields missing) is still rejected.
        $result = $e->save(['phone' => '123']);
        $this->assertIsArray($result);
        $this->assertFalse($result['valid']);

        // Saving a complete entry passes validation.
        $result = $e->save(['phone' => '123', 'email' => 'a@b.c']);
        $this->assertTrue($result);
    }

    // ── globals() helper ──────────────────────────────────────

    public function testGlobalsReturnsFieldWithDefault(): void
    {
        $this->writeConfig();
        // No singleton yet -> helper creates it and returns the default.
        $this->assertSame('default-note', \gestalt\globals($this->name, 'footer_note', 'default-note'));
        $this->assertFileExists($this->dir . '/globals.md');

        // Set a value, then read it back.
        $c = Collection::findByName($this->name);
        $c->ensureSingleton()->save(['footer_note' => 'hello footer']);
        $this->assertSame('hello footer', \gestalt\globals($this->name, 'footer_note', 'default-note'));
    }

    public function testGlobalsMissingCollectionReturnsDefault(): void
    {
        $this->assertSame('dflt', \gestalt\globals('no-such-globals-' . uniqid(), 'x', 'dflt'));
    }

    public function testGlobalsNonGlobalsCollectionReturnsDefault(): void
    {
        // "news" is a normal collection (not globals) -> globals() yields the default.
        $this->assertSame('dflt', \gestalt\globals('news', 'title', 'dflt'));
    }
}
