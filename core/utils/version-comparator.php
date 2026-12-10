<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Version Comparator
 *
 * Provides semantic version comparison and constraint resolution for extension
 * dependencies and CMS version requirements. Supports operators: >=, <=, >, <,
 * =, ^ (caret/compatible), ~ (tilde/patch), and compound constraints.
 *
 * Based on Composer's version constraint syntax.
 */
class VersionComparator
{
    /**
     * Regex for parsing a single version constraint (e.g., ">=1.2.3", "^2.0").
     */
    private const CONSTRAINT_PATTERN = '/^(>=|<=|>|<|=|\^|~)\s*(.+)$/';

    /**
     * Regex for parsing a plain version number (e.g., "1.2.3").
     */
    private const VERSION_PATTERN = '/^(\d+)\.(\d+)\.(\d+)/';

    /**
     * Check if a version satisfies a constraint.
     *
     * @param string $version The version to check (e.g., "1.2.3").
     * @param string $constraint The constraint to satisfy (e.g., ">=1.0.0", "^2.0").
     * @return bool True if the version satisfies the constraint.
     */
    public static function satisfies(string $version, string $constraint): bool
    {
        $constraint = trim($constraint);

        // Handle wildcard constraint (matches any version)
        if ($constraint === '*') {
            return true;
        }

        // Handle compound constraints (e.g., ">=1.0.0 <2.0.0" or ">=8.1,<8.5").
        // The split must always produce shorter strings: with a comma separator the
        // whitespace look-ahead split nothing, and handing the same string back to
        // this method recursed until the process died (measured 2026-11-26 with
        // ">=8.1.0,<8.5" — the shape minimum_requirements publishes).
        if (preg_match_all('/(>=|<=|>|<|=|\^|~)\s*\d/', $constraint) > 1) {
            $parts = preg_split('/[,\s]+(?=(?:>=|<=|>|<|=|\^|~)\s*\d)/', $constraint, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            if (count($parts) > 1) {
                foreach ($parts as $part) {
                    if (!self::satisfies($version, trim($part))) {
                        return false;
                    }
                }
                return true;
            }
        }

        // Parse operator and version (allow spaces around operator)
        if (preg_match(self::CONSTRAINT_PATTERN, $constraint, $matches)) {
            $operator = $matches[1];
            $constrainedVersion = trim($matches[2]);
        } else {
            // No operator — assume '='
            $operator = '=';
            $constrainedVersion = trim($constraint);
        }

        $versionParts = self::parseVersion($version);
        $constraintParts = self::parseVersion($constrainedVersion);

        if ($versionParts === null || $constraintParts === null) {
            return false;
        }

        return self::evaluateOperator($operator, $versionParts, $constraintParts);
    }

    /**
     * Check if a version is within a range.
     *
     * @param string $version The version to check.
     * @param string $minVersion The minimum version (inclusive).
     * @param string|null $maxVersion The maximum version (inclusive), or null for no upper bound.
     * @return bool True if the version is within the range.
     */
    public static function inRange(string $version, string $minVersion, ?string $maxVersion = null): bool
    {
        if (!self::satisfies($version, '>=' . $minVersion)) {
            return false;
        }

        if ($maxVersion !== null && !self::satisfies($version, '<=' . $maxVersion)) {
            return false;
        }

        return true;
    }

    /**
     * Compare two versions numerically.
     *
     * Returns -1 if $a < $b, 0 if equal, 1 if $a > $b.
     *
     * @param string $a First version.
     * @param string $b Second version.
     * @return int -1, 0, or 1.
     */
    public static function compare(string $a, string $b): int
    {
        $partsA = self::parseVersion($a);
        $partsB = self::parseVersion($b);

        if ($partsA === null && $partsB === null) {
            return 0;
        }

        if ($partsA === null) {
            return -1;
        }

        if ($partsB === null) {
            return 1;
        }

        for ($i = 0; $i < max(count($partsA), count($partsB)); $i++) {
            $valA = $partsA[$i] ?? 0;
            $valB = $partsB[$i] ?? 0;

            if ($valA < $valB) {
                return -1;
            }
            if ($valA > $valB) {
                return 1;
            }
        }

        return 0;
    }

    /**
     * Compare two versions with full SemVer 2.0 precedence (spec §11), which
     * compare() does not implement.
     *
     * compare() is numeric-only: it reads "1.3.0-beta.1" as "1.3.0", which is
     * acceptable for a plugin dependency constraint and wrong for an update
     * channel — there a pre-release has to sort below the version it precedes
     * and above the version it came from, or a beta installation can never be
     * promoted to the release it was testing.
     *
     * Build metadata is ignored for precedence, per the spec. A version this
     * parser cannot read sorts lowest, so it is never offered as an update.
     *
     * @return int -1 if $a < $b, 0 if they are equivalent, 1 if $a > $b
     */
    public static function compareSemVer(string $a, string $b): int
    {
        $partsA = self::parseSemVer($a);
        $partsB = self::parseSemVer($b);

        if ($partsA === null && $partsB === null) {
            return 0;
        }

        if ($partsA === null) {
            return -1;
        }

        if ($partsB === null) {
            return 1;
        }

        foreach (['major', 'minor', 'patch'] as $segment) {
            if ($partsA[$segment] !== $partsB[$segment]) {
                return $partsA[$segment] < $partsB[$segment] ? -1 : 1;
            }
        }

        return self::comparePrecedence($partsA['prerelease'], $partsB['prerelease']);
    }

    /**
     * Parse a version into numeric core segments and its pre-release string.
     *
     * @return array{major: int, minor: int, patch: int, prerelease: string}|null
     */
    private static function parseSemVer(string $version): ?array
    {
        $pattern = '/^v?(0|[1-9]\d*)(?:\.(0|[1-9]\d*))?(?:\.(0|[1-9]\d*))?'
            . '(?:-([0-9A-Za-z]+(?:\.[0-9A-Za-z]+)*))?(?:\+[0-9A-Za-z]+(?:\.[0-9A-Za-z]+)*)?$/';

        if (preg_match($pattern, trim($version), $m) !== 1) {
            return null;
        }

        return [
            'major' => (int) $m[1],
            'minor' => (int) ($m[2] ?? 0),
            'patch' => (int) ($m[3] ?? 0),
            'prerelease' => $m[4] ?? '',
        ];
    }

    /** A pre-release has lower precedence than the same version without one. */
    private static function comparePrecedence(string $preA, string $preB): int
    {
        if ($preA === '' && $preB === '') {
            return 0;
        }

        if ($preA === '') {
            return 1;
        }

        if ($preB === '') {
            return -1;
        }

        return self::comparePreRelease($preA, $preB);
    }

    /** Dot-separated pre-release identifiers, compared one by one. */
    private static function comparePreRelease(string $preA, string $preB): int
    {
        $identifiersA = explode('.', $preA);
        $identifiersB = explode('.', $preB);
        $shared = min(count($identifiersA), count($identifiersB));

        for ($i = 0; $i < $shared; $i++) {
            $comparison = self::compareIdentifier($identifiersA[$i], $identifiersB[$i]);

            if ($comparison !== 0) {
                return $comparison;
            }
        }

        // All shared identifiers are equal: the larger set has the higher rank.
        return $identifiersA === $identifiersB ? 0 : (count($identifiersA) <=> count($identifiersB));
    }

    /** Numeric identifiers rank below alphanumeric ones; each kind sorts internally. */
    private static function compareIdentifier(string $a, string $b): int
    {
        $numericA = ctype_digit($a);
        $numericB = ctype_digit($b);

        if ($numericA && $numericB) {
            return (int) $a <=> (int) $b;
        }

        if ($numericA !== $numericB) {
            return $numericA ? -1 : 1;
        }

        return strcmp($a, $b) <=> 0;
    }

    /**
     * Get the numeric version code for a version string.
     *
     * Format: MAJOR * 10000 + MINOR * 100 + PATCH
     *
     * @param string $version The version string (e.g., "1.2.3").
     * @return int Numeric version code.
     */
    public static function toCode(string $version): int
    {
        // explode always answers a non-empty list, so $parts[0] always exists
        // (the `?? 0` this used to carry was dead — ARCH-13 batch 3).
        $parts = array_map('intval', explode('.', trim($version)));
        return $parts[0] * 10000 + ($parts[1] ?? 0) * 100 + ($parts[2] ?? 0);
    }

    /**
     * Parse a version string into its numeric components.
     *
     * @param string $version The version string (e.g., "1.2.3").
     * @return array<int, int>|null Array of [major, minor, patch, ...] or null if invalid.
     */
    private static function parseVersion(string $version): ?array
    {
        $version = trim($version);

        if (!preg_match(self::VERSION_PATTERN, $version, $matches)) {
            return null;
        }

        return [
            (int) $matches[1],
            (int) $matches[2],
            (int) $matches[3],
        ];
    }

    /**
     * Evaluate a single operator against two version tuples.
     *
     * @param string $operator The comparison operator.
     * @param array<int, int> $versionA The first version parts.
     * @param array<int, int> $versionB The second version parts.
     * @return bool True if the comparison holds.
     */
    private static function evaluateOperator(string $operator, array $versionA, array $versionB): bool
    {
        $codeA = self::toCode(implode('.', $versionA));
        $codeB = self::toCode(implode('.', $versionB));

        switch ($operator) {
            case '>=':
                return $codeA >= $codeB;
            case '<=':
                return $codeA <= $codeB;
            case '>':
                return $codeA > $codeB;
            case '<':
                return $codeA < $codeB;
            case '=':
                return $codeA === $codeB;
            case '^':
                return self::evaluateCaret($versionA, $versionB);
            case '~':
                return self::evaluateTilde($versionA, $versionB);
            default:
                return false;
        }
    }

    /**
     * Evaluate caret (^) constraint (compatible with major version).
     *
     * ^1.2.3 => >=1.2.3 <2.0.0
     * ^0.2.3 => >=0.2.3 <0.3.0
     * ^0.0.3 => >=0.0.3 <0.0.4
     *
     * @param array<int, int> $versionA The installed version parts.
     * @param array<int, int> $versionB The constraint version parts.
     * @return bool True if the caret constraint is satisfied.
     */
    private static function evaluateCaret(array $versionA, array $versionB): bool
    {
        $major = $versionB[0] ?? 0;
        $minor = $versionB[1] ?? 0;

        // Must be >= constraint version
        if (self::toCode(implode('.', $versionA)) < self::toCode(implode('.', $versionB))) {
            return false;
        }

        // For 0.0.x, pin both minor and patch
        if ($major === 0 && $minor === 0) {
            return ($versionA[2] ?? 0) === ($versionB[2] ?? 0);
        }

        // For 0.x, pin minor as well
        if ($major === 0) {
            return ($versionA[1] ?? 0) === $minor;
        }

        // Must be same major version
        return ($versionA[0] ?? 0) === $major;
    }

    /**
     * Evaluate tilde (~) constraint (patch-level compatible).
     *
     * ~1.2.3 => >=1.2.3 <1.3.0
     *
     * @param array<int, int> $versionA The installed version parts.
     * @param array<int, int> $versionB The constraint version parts.
     * @return bool True if the tilde constraint is satisfied.
     */
    private static function evaluateTilde(array $versionA, array $versionB): bool
    {
        // Must be >= constraint version
        if (self::toCode(implode('.', $versionA)) < self::toCode(implode('.', $versionB))) {
            return false;
        }

        // Must be same major.minor
        return ($versionA[0] ?? 0) === ($versionB[0] ?? 0)
            && ($versionA[1] ?? 0) === ($versionB[1] ?? 0);
    }
}
