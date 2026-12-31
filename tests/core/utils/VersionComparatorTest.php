<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\VersionComparator;
use PHPUnit\Framework\TestCase;

/**
 * VersionComparator-Tests.
 *
 * Testet semver-Konstraint-Auflösung für Extension-Abhängigkeiten und CMS-Version.
 */
class VersionComparatorTest extends TestCase
{
    // ========================
    // Basic Operators
    // ========================

    public function testEqualsExactMatch(): void
    {
        $this->assertTrue(VersionComparator::satisfies('1.2.3', '=1.2.3'));
        $this->assertTrue(VersionComparator::satisfies('1.2.3', '1.2.3'));
        $this->assertFalse(VersionComparator::satisfies('1.2.4', '=1.2.3'));
    }

    public function testGreaterThanOrEqual(): void
    {
        $this->assertTrue(VersionComparator::satisfies('1.2.3', '>=1.2.3'));
        $this->assertTrue(VersionComparator::satisfies('2.0.0', '>=1.2.3'));
        $this->assertFalse(VersionComparator::satisfies('1.2.2', '>=1.2.3'));
    }

    public function testLessThanOrEqual(): void
    {
        $this->assertTrue(VersionComparator::satisfies('1.2.3', '<=1.2.3'));
        $this->assertTrue(VersionComparator::satisfies('1.0.0', '<=1.2.3'));
        $this->assertFalse(VersionComparator::satisfies('1.2.4', '<=1.2.3'));
    }

    public function testGreaterThan(): void
    {
        $this->assertTrue(VersionComparator::satisfies('1.2.4', '>1.2.3'));
        $this->assertFalse(VersionComparator::satisfies('1.2.3', '>1.2.3'));
        $this->assertFalse(VersionComparator::satisfies('1.2.2', '>1.2.3'));
    }

    public function testLessThan(): void
    {
        $this->assertTrue(VersionComparator::satisfies('1.2.2', '<1.2.3'));
        $this->assertFalse(VersionComparator::satisfies('1.2.3', '<1.2.3'));
        $this->assertFalse(VersionComparator::satisfies('1.2.4', '<1.2.3'));
    }

    // ========================
    // Caret (^) Constraint
    // ========================

    public function testCaretMajorVersion(): void
    {
        // ^1.2.3 => >=1.2.3 <2.0.0
        $this->assertTrue(VersionComparator::satisfies('1.2.3', '^1.2.3'));
        $this->assertTrue(VersionComparator::satisfies('1.3.0', '^1.2.3'));
        $this->assertTrue(VersionComparator::satisfies('1.9.9', '^1.2.3'));
        $this->assertFalse(VersionComparator::satisfies('2.0.0', '^1.2.3'));
        $this->assertFalse(VersionComparator::satisfies('1.2.2', '^1.2.3'));
    }

    public function testCaretZeroMajor(): void
    {
        // ^0.2.3 => >=0.2.3 <0.3.0 (pins minor for 0.x)
        $this->assertTrue(VersionComparator::satisfies('0.2.3', '^0.2.3'));
        $this->assertTrue(VersionComparator::satisfies('0.2.9', '^0.2.3'));
        $this->assertFalse(VersionComparator::satisfies('0.3.0', '^0.2.3'));
        $this->assertFalse(VersionComparator::satisfies('0.2.2', '^0.2.3'));
    }

    public function testCaretZeroZeroMajor(): void
    {
        // ^0.0.3 => >=0.0.3 <0.0.4 (pins patch for 0.0.x)
        $this->assertTrue(VersionComparator::satisfies('0.0.3', '^0.0.3'));
        $this->assertFalse(VersionComparator::satisfies('0.0.4', '^0.0.3'));
    }

    // ========================
    // Tilde (~) Constraint
    // ========================

    public function testTildePatchLevel(): void
    {
        // ~1.2.3 => >=1.2.3 <1.3.0
        $this->assertTrue(VersionComparator::satisfies('1.2.3', '~1.2.3'));
        $this->assertTrue(VersionComparator::satisfies('1.2.9', '~1.2.3'));
        $this->assertFalse(VersionComparator::satisfies('1.3.0', '~1.2.3'));
        $this->assertFalse(VersionComparator::satisfies('1.2.2', '~1.2.3'));
    }

    public function testTildeMajorOnly(): void
    {
        // ~1.2.5 => >=1.2.5 <1.3.0
        $this->assertTrue(VersionComparator::satisfies('1.2.5', '~1.2.5'));
        $this->assertTrue(VersionComparator::satisfies('1.2.9', '~1.2.5'));
        $this->assertFalse(VersionComparator::satisfies('1.3.0', '~1.2.5'));
    }

    // ========================
    // Compound Constraints
    // ========================

    public function testCompoundConstraint(): void
    {
        // >=1.0.0 <2.0.0
        $this->assertTrue(VersionComparator::satisfies('1.5.0', '>=1.0.0 <2.0.0'));
        $this->assertTrue(VersionComparator::satisfies('1.0.0', '>=1.0.0 <2.0.0'));
        $this->assertFalse(VersionComparator::satisfies('0.9.9', '>=1.0.0 <2.0.0'));
        $this->assertFalse(VersionComparator::satisfies('2.0.0', '>=1.0.0 <2.0.0'));
    }

    public function testCompoundConstraintThreeParts(): void
    {
        // >=1.2.0 <2.0.0
        $this->assertTrue(VersionComparator::satisfies('1.5.0', '>=1.2.0 <2.0.0'));
        $this->assertFalse(VersionComparator::satisfies('1.1.9', '>=1.2.0 <2.0.0'));
    }

    public function testCommaSeparatedCompoundConstraint(): void
    {
        // The shape a signed release metadata writes in minimum_requirements. The
        // whitespace-only split never split this string, so the compound branch
        // handed the same string back to itself and recursed until the process
        // died — a fatal, not a false (found 2026-11-26 by the update channel).
        $this->assertTrue(VersionComparator::satisfies('8.2.0', '>=8.1.0,<8.5.0'));
        $this->assertFalse(VersionComparator::satisfies('8.5.0', '>=8.1.0,<8.5.0'));
        $this->assertFalse(VersionComparator::satisfies('8.0.9', '>=8.1.0,<8.5.0'));
        $this->assertTrue(VersionComparator::satisfies('1.5.0', '>=1.2.0, <2.0.0'));
    }

    // ========================
    // Range Check
    // ========================

    public function testInRangeWithBounds(): void
    {
        $this->assertTrue(VersionComparator::inRange('1.5.0', '1.0.0', '2.0.0'));
        $this->assertTrue(VersionComparator::inRange('1.0.0', '1.0.0', '2.0.0'));
        $this->assertTrue(VersionComparator::inRange('2.0.0', '1.0.0', '2.0.0'));
        $this->assertFalse(VersionComparator::inRange('0.9.9', '1.0.0', '2.0.0'));
        $this->assertFalse(VersionComparator::inRange('2.0.1', '1.0.0', '2.0.0'));
    }

    public function testInRangeWithoutUpperBound(): void
    {
        $this->assertTrue(VersionComparator::inRange('1.5.0', '1.0.0', null));
        $this->assertTrue(VersionComparator::inRange('99.0.0', '1.0.0', null));
        $this->assertFalse(VersionComparator::inRange('0.9.9', '1.0.0', null));
    }

    // ========================
    // Version Comparison
    // ========================

    public function testCompareEqual(): void
    {
        $this->assertSame(0, VersionComparator::compare('1.2.3', '1.2.3'));
    }

    public function testCompareLessThan(): void
    {
        $this->assertSame(-1, VersionComparator::compare('1.2.2', '1.2.3'));
        $this->assertSame(-1, VersionComparator::compare('1.1.0', '1.2.0'));
        $this->assertSame(-1, VersionComparator::compare('0.9.9', '1.0.0'));
    }

    public function testCompareGreaterThan(): void
    {
        $this->assertSame(1, VersionComparator::compare('1.2.4', '1.2.3'));
        $this->assertSame(1, VersionComparator::compare('2.0.0', '1.9.9'));
    }

    // ========================
    // Version Code
    // ========================

    public function testToCode(): void
    {
        $this->assertSame(10203, VersionComparator::toCode('1.2.3'));
        $this->assertSame(20000, VersionComparator::toCode('2.0.0'));
        $this->assertSame(0, VersionComparator::toCode('0.0.0'));
    }

    // ========================
    // Edge Cases
    // ========================

    public function testInvalidVersion(): void
    {
        $this->assertFalse(VersionComparator::satisfies('invalid', '>=1.0.0'));
        $this->assertFalse(VersionComparator::satisfies('1.0.0', 'invalid'));
    }

    public function testWhitespaceHandling(): void
    {
        $this->assertTrue(VersionComparator::satisfies('1.2.3', ' >= 1.2.3 '));
        $this->assertTrue(VersionComparator::satisfies('1.2.3', '  ^1.2.3  '));
    }

    public function testWildcardConstraint(): void
    {
        // '*' means any version (used in conflicts)
        $this->assertTrue(VersionComparator::satisfies('1.0.0', '*'));
        $this->assertTrue(VersionComparator::satisfies('99.99.99', '*'));
    }
}
