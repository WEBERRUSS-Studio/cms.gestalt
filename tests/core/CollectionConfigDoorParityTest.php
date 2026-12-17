<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\CollectionConfig;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-100 (issue #566, campaign ARCH-FS-2): the capped-string trio of a
 * collection-config write must be ONE rule, not a copy.
 *
 * The CLI carried the endpoint's rules as a comment ("the CLI shares them so
 * it is never the weakest write path") while the code restated them — a cap
 * changed at one door then silently weakens the other. The rule now lives on
 * the module surface that already owns merge() and save():
 * CollectionConfig::sanitizeStrings(). These pins hold the two halves:
 * the shared rule's behavior, and the wiring — both doors call the shared
 * call, and neither carries a second capping site. Restating the rule at a
 * door reddens this test even when it passes every door test of its own.
 */
final class CollectionConfigDoorParityTest extends TestCase
{
    public function testTheSharedRuleCapsStripsAndKeepsPresence(): void
    {
        $long = str_repeat('x', 400);
        $out = CollectionConfig::sanitizeStrings([
            'name' => "  <script>alert(1)</script>Gestern  ",
            'template' => $long,
            'entryTemplate' => $long,
            'softDeletes' => true,
            'fields' => ['title'],
        ]);

        $this->assertSame(
            'alert(1)Gestern',
            $out['name'],
            'trim and tag-strip ride the shared rule (strip_tags drops the tags, keeps their text)'
        );
        $this->assertSame(255, mb_strlen($out['template']), 'the cap is the endpoint\'s 255');
        $this->assertSame(255, mb_strlen($out['entryTemplate']));
        $this->assertTrue($out['softDeletes'], 'non-string keys pass through untouched');
        $this->assertSame(['title'], $out['fields']);

        // Presence semantics: the trio is sanitized only when the door sends it;
        // a door that omits name does not invent one.
        $partial = CollectionConfig::sanitizeStrings(['template' => 'a.twig']);
        $this->assertSame(['template' => 'a.twig'], $partial);
    }

    public function testBothDoorsCallTheSharedRule(): void
    {
        foreach (
            [
                'api/collections/update.php' => 'the web door',
                'cli/commands/collection-config-command.php' => 'the terminal door',
            ] as $file => $label
        ) {
            $src = (string) file_get_contents(dirname(__DIR__, 2) . '/' . $file);
            $this->assertStringContainsString(
                'CollectionConfig::sanitizeStrings(',
                $src,
                "{$label} must route the capped trio through the shared rule"
            );
            $restated = preg_match_all('/Sanitizer::string\(.*,\s*255\s*\)/', $src);
            $this->assertSame(
                0,
                $restated,
                "{$label} restates a 255 cap at the door — the copy class this row retired"
            );
        }
    }
}
