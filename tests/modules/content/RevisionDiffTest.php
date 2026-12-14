<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\RevisionDiff;
use gestalt\tests\TestCase;
use gestalt\utils\FieldVersion;

/**
 * EDT-06 — the revision field diff.
 *
 * The change oracle is Decision 0063's fingerprint: a field is changed
 * exactly when its fingerprint differs. The agreement pin below is the
 * acceptance's "the 0063 fingerprints and the diff never disagree" — the
 * diff's changed set is measured against the fingerprint map, not against a
 * second opinion.
 */
final class RevisionDiffTest extends TestCase
{
    public function testAFieldOnlyChangeShowsExactlyThatField(): void
    {
        $from = ['title' => 'Old', 'excerpt' => 'Same', 'content' => 'Body'];
        $to = ['title' => 'New', 'excerpt' => 'Same', 'content' => 'Body'];

        $diff = RevisionDiff::between($from, $to);

        $this->assertSame(['title'], array_keys($diff['fields']));
        $this->assertSame('changed', $diff['fields']['title']['status']);
    }

    public function testAddedAndRemovedFieldsAreNamed(): void
    {
        $from = ['title' => 'Old', 'tags' => ['a']];
        $to = ['title' => 'Old', 'excerpt' => 'New'];

        $diff = RevisionDiff::between($from, $to);

        $this->assertSame('removed', $diff['fields']['tags']['status']);
        $this->assertSame('added', $diff['fields']['excerpt']['status']);
    }

    public function testTheDiffAndThe0063FingerprintsNeverDisagree(): void
    {
        $from = ['title' => 'A', 'content' => 'x', 'image' => '/a.png', 'tags' => ['t']];
        $to = ['title' => 'B', 'content' => 'x', 'image' => '/b.png', 'status' => 'draft'];

        $diff = RevisionDiff::between($from, $to);

        $expected = [];
        foreach (array_unique(array_merge(array_keys($from), array_keys($to))) as $name) {
            $fromFp = array_key_exists($name, $from) ? FieldVersion::fingerprint($name, $from[$name]) : null;
            $toFp = array_key_exists($name, $to) ? FieldVersion::fingerprint($name, $to[$name]) : null;
            if ($fromFp !== $toFp) {
                $expected[] = $name;
            }
        }
        sort($expected, SORT_STRING);

        $this->assertSame($expected, array_keys($diff['fields']));
    }

    public function testTheLocaleVariantIsNamed(): void
    {
        $diff = RevisionDiff::between(['title' => 'A'], ['title' => 'B'], 'de');

        $this->assertSame('de', $diff['locale']);
    }

    public function testLongTextGetsALineDiffShortTextDoesNot(): void
    {
        $from = implode("\n", array_map(static fn($i): string => "line {$i}", range(1, 20)));
        $to = implode("\n", array_map(static fn($i): string => "line {$i}", range(1, 20)));
        $to = str_replace("line 10", "line ten", $to);

        $long = RevisionDiff::between(['content' => $from], ['content' => $to]);
        $lines = $long['fields']['content']['lines'];
        $this->assertContains(['op' => '-', 'text' => 'line 10'], $lines);
        $this->assertContains(['op' => '+', 'text' => 'line ten'], $lines);
        $this->assertContains(['op' => ' ', 'text' => 'line 1'], $lines);

        $short = RevisionDiff::between(['title' => 'A', 'content' => 'one'], ['title' => 'B', 'content' => 'two']);
        $this->assertArrayNotHasKey('lines', $short['fields']['title']);
        $this->assertArrayNotHasKey('lines', $short['fields']['content']);
    }

    public function testTheLineDiffIsBoundedOnBothEnds(): void
    {
        $from = implode("\n", array_map(static fn($i): string => "l{$i}", range(1, 400)));
        $to = implode("\n", array_map(static fn($i): string => "l{$i}", range(1, 400)));
        $to = str_replace("l200", "l200x", $to);

        $diff = RevisionDiff::between(['content' => $from], ['content' => $to]);
        $lines = $diff['fields']['content']['lines'];

        // The DP cap (300) plus the output cap (200) both bite: the answer is
        // capped and carries the truncation marker, never the whole blob.
        $this->assertLessThanOrEqual(201, count($lines));
        $this->assertSame(['op' => '…', 'text' => ''], end($lines));
    }
}
