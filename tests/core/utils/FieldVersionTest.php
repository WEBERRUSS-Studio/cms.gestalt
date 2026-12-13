<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\utils\ContentReader;
use gestalt\utils\FieldVersion;
use PHPUnit\Framework\TestCase;

/**
 * Decision 0063 (QUALITY-55): the version token and the three-way per-field
 * merge rule the content wire doors enforce.
 *
 * The token is the write precondition for the panel and the API; a wrong
 * rule here is a wrong product decision at every door, so the matrix is
 * pinned at the unit level where it can be stated field by field. The
 * endpoint-level behaviour (400/409, wire shape) is `ContentVersionConflictTest`.
 *
 * Pinned rules:
 *
 *   - the claim is defined over the STORED map as ContentReader reads it:
 *     stable under key order, moved by any real value change;
 *   - a declared-but-absent field carries its absent fingerprint — read
 *     doors, write doors and the lock closure must compute over the SAME
 *     declared set (measured: an unshared declaration made every save of a
 *     declared-absent field a false conflict);
 *   - resolve(): carried-unchanged fields drop out and the disk value
 *     survives (C55 silent merge, made claim-aware); caller-changed fields
 *     write or conflict; the disk-already-holds-it direction is a no-op,
 *     never a conflict (convergent writes, endpoint-injected values);
 *   - parsePrecondition accepts both wire transports (FormData JSON strings
 *     and native JSON-body maps) and refuses every shape that is not a
 *     checkable claim.
 */
final class FieldVersionTest extends TestCase
{
    public function testTokenIsStableUnderKeyOrderAndMovedByAnyValueChange(): void
    {
        $a = FieldVersion::compute(['title' => 'T', 'body' => 'B'], ['title', 'body', 'excerpt']);
        $b = FieldVersion::compute(['body' => 'B', 'title' => 'T'], ['excerpt', 'body', 'title']);
        $this->assertSame($a['token'], $b['token'], 'name sorting makes key order invisible');

        $c = FieldVersion::compute(['title' => 'T2', 'body' => 'B'], ['title', 'body', 'excerpt']);
        $this->assertNotSame($a['token'], $c['token'], 'one real edit must move the token');
        $this->assertNotSame($a['fields']['title'], $c['fields']['title']);
        $this->assertSame($a['fields']['body'], $c['fields']['body'], 'other fields keep their fingerprints');
    }

    public function testFileReadRoundTripCannotMoveTheToken(): void
    {
        // The plan names trailing-newline and key-order variants as must-not
        // move the token: measured at the right level — two files differing
        // only in post-frontmatter whitespace and field order parse to the
        // same stored map, and the token is defined over that map.
        $one = ContentReader::read("---\ntitle: Home\nbody: Text\n---\n");
        $two = ContentReader::read("---\nbody: Text\ntitle: Home\n---\n\n");
        $declared = ['title', 'body'];
        $this->assertSame(
            FieldVersion::compute($one, $declared)['token'],
            FieldVersion::compute($two, $declared)['token']
        );
    }

    public function testDeclaredAbsentFieldCarriesItsAbsentFingerprintStably(): void
    {
        $v = FieldVersion::compute([], ['excerpt']);
        $w = FieldVersion::compute(['other' => 'x'], ['excerpt']);
        $this->assertNotEmpty($v['fields']['excerpt']);
        $this->assertSame($v['fields']['excerpt'], $w['fields']['excerpt'], 'absent is absent everywhere');

        $present = FieldVersion::compute(['excerpt' => ''], ['excerpt']);
        $this->assertNotSame(
            $v['fields']['excerpt'],
            $present['fields']['excerpt'],
            '"I loaded it empty" and "it was not there" are different claims'
        );
    }

    public function testResolveCarriedUnchangedFieldsDropAndDiskSurvives(): void
    {
        // The C55 case at full-form level: B moved `body` on disk; A's form
        // still shows the old body untouched and A saves `title`. No
        // conflict, A writes title only, B's body stays on disk.
        $claim = FieldVersion::compute(['title' => 'T0', 'body' => 'B0'], ['title', 'body'])['fields'];
        $disk = ['title' => 'T0', 'body' => 'B2'];

        $r = FieldVersion::resolve(['title' => 'T1', 'body' => 'B0'], $claim, $disk, ['title', 'body']);

        $this->assertSame([], $r['conflicting']);
        $this->assertSame(['title' => 'T1'], $r['changed'], 'untouched fields never enter the write');
    }

    public function testResolveSameFieldDivergenceIsTheConflict(): void
    {
        $claim = FieldVersion::compute(['title' => 'T0'], ['title'])['fields'];
        $disk = ['title' => 'T9']; // B changed title

        $r = FieldVersion::resolve(['title' => 'T1'], $claim, $disk, ['title']);

        $this->assertSame(['title'], $r['conflicting']);
        $this->assertSame([], $r['changed'], 'a conflicting call writes nothing');
    }

    public function testResolveConvergentWriteIsANoOpNotAConflict(): void
    {
        $claim = FieldVersion::compute(['title' => 'T0'], ['title'])['fields'];
        $disk = ['title' => 'T1']; // B wrote exactly what A also wrote

        $r = FieldVersion::resolve(['title' => 'T1'], $claim, $disk, ['title']);

        $this->assertSame([], $r['conflicting']);
        $this->assertSame([], $r['changed']);
    }

    public function testResolveFieldWithoutAClaimConflictsByConstruction(): void
    {
        $claim = FieldVersion::compute(['title' => 'T0'], ['title'])['fields'];

        $r = FieldVersion::resolve(['secret' => 'x'], $claim, ['title' => 'T0'], ['title']);

        $this->assertSame(['secret'], $r['conflicting'], 'an unchecked claim cannot pass');
    }

    public function testResolveAbsentPresentDirectionsAreTheSameRule(): void
    {
        // Field created since the load: claim says absent (declared), disk
        // says absent -> caller's first value writes. Then disk says present
        // (B filled it) -> divergence conflicts.
        $claim = FieldVersion::compute([], ['excerpt'])['fields'];

        $first = FieldVersion::resolve(['excerpt' => 'mine'], $claim, [], ['excerpt']);
        $this->assertSame([], $first['conflicting']);
        $this->assertSame(['excerpt' => 'mine'], $first['changed']);

        $second = FieldVersion::resolve(['excerpt' => 'mine'], $claim, ['excerpt' => 'theirs'], ['excerpt']);
        $this->assertSame(['excerpt'], $second['conflicting']);
    }

    public function testResolveUsesNonStringValuesDeterministically(): void
    {
        // structure fields arrive as arrays through JSON bodies; the
        // fingerprint must serialize, never cast to "Array".
        $claim = FieldVersion::compute(['blocks' => '[]'], ['blocks'])['fields'];
        $claim2 = FieldVersion::compute(['blocks' => [['id' => 'a']]], ['blocks'])['fields'];
        $this->assertNotSame($claim['blocks'], $claim2['blocks']);
        $this->assertSame(
            $claim2['blocks'],
            FieldVersion::compute(['blocks' => [['id' => 'a']]], ['blocks'])['fields']['blocks'],
            'the same array serializes to the same fingerprint'
        );
    }

    public function testParsePreconditionAcceptsBothTransports(): void
    {
        $v = FieldVersion::compute(['title' => 'T'], ['title']);

        $map = FieldVersion::parsePrecondition($v['token'], $v['fields']);
        $string = FieldVersion::parsePrecondition($v['token'], json_encode($v['fields']));

        $this->assertNotNull($map, 'native JSON-body map');
        $this->assertNotNull($string, 'FormData JSON string (api.js E32)');
        $this->assertSame($map, $string);
    }

    public function testParsePreconditionRefusesEveryShapeThatIsNotAClaim(): void
    {
        $v = FieldVersion::compute(['title' => 'T'], ['title']);

        $this->assertNull(FieldVersion::parsePrecondition(null, $v['fields']), 'missing token');
        $this->assertNull(FieldVersion::parsePrecondition('W/"weak-etag"', $v['fields']), 'the 0052 ETag is not a claim');
        $this->assertNull(FieldVersion::parsePrecondition(str_repeat('A', 64), $v['fields']), 'uppercase hex is not the token shape');
        $this->assertNull(FieldVersion::parsePrecondition($v['token'], []), 'a claim with no fingerprints is not a claim');
        $this->assertNull(FieldVersion::parsePrecondition($v['token'], '{}'), 'the same, as a string');
        $this->assertNull(FieldVersion::parsePrecondition($v['token'], ['title' => 'nope']), 'malformed fingerprint');
        $this->assertNull(FieldVersion::parsePrecondition($v['token'], 'not-json'), 'unparseable map');
    }
}
