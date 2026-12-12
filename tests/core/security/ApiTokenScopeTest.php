<?php

declare(strict_types=1);

namespace gestalt\tests\core\security;

use gestalt\ApiTokenScope;
use PHPUnit\Framework\TestCase;

/**
 * ApiTokenScope — the scope rules split out of ApiTokenManager (MCP-06).
 *
 * The rules moved because the file hit the ceiling, not because the
 * behaviour changed: the manager's create()/rotate() and the endpoint
 * refusals answer the same outcomes as before (the manager's own suite is
 * the behaviour net). This spec pins the moved unit directly — the name
 * pattern, the normalization, and the namespace's finite-expiry rule
 * (MCP-02, Decision 0056).
 */
final class ApiTokenScopeTest extends TestCase
{
    // ── normalize ──────────────────────────────────────────

    public function testNormalizeLowercasesDedupesAndKeepsOrder(): void
    {
        $this->assertSame(
            ['entry.view', 'page.view'],
            ApiTokenScope::normalize(['Entry.View', 'entry.view', 'PAGE.view'])
        );
    }

    public function testNormalizeDropsEmptyAndNonStringEntries(): void
    {
        $this->assertSame(
            ['page.view'],
            ApiTokenScope::normalize(['page.view', '', '  ', 42, null])
        );
    }

    public function testNormalizeRefusesANameOutsideThePattern(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Invalid permission name/');
        ApiTokenScope::normalize(['entry view']); // a space is not a name
    }

    public function testNormalizeRefusesAnEmptyResult(): void
    {
        // A token must grant at least something explicit (or '*').
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/At least one permission/');
        ApiTokenScope::normalize([]);
    }

    // ── the namespace expiry rule ──────────────────────────

    public function testTheMcpNamespaceRefusesAnIndefiniteToken(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/mcp\.draft\.write.*finite expiry/');
        ApiTokenScope::assertExpiryForRequiredNamespace(
            ['entry.view', 'mcp.draft.write'],
            0
        );
    }

    public function testTheMcpNamespaceAcceptsAFiniteToken(): void
    {
        ApiTokenScope::assertExpiryForRequiredNamespace(
            ['mcp.read', 'mcp.draft.write'],
            time() + 86400
        );
        $this->addToAssertionCount(1); // the refusal is the negative half
    }

    public function testAnOrdinaryScopeNeedsNoExpiry(): void
    {
        ApiTokenScope::assertExpiryForRequiredNamespace(
            ['entry.view', 'page.edit', '*'],
            0
        );
        $this->addToAssertionCount(1);
    }

    public function testANonStringEntryDoesNotBreakTheScan(): void
    {
        // A hand-edited store is not refused here (QUALITY-35's stance):
        // the scan skips what is not a name and answers on the rest.
        ApiTokenScope::assertExpiryForRequiredNamespace(
            ['mcp.read', 42, null, ['nested']],
            time() + 3600
        );
        $this->expectException(\InvalidArgumentException::class);
        ApiTokenScope::assertExpiryForRequiredNamespace(
            [42, null, 'mcp.read'],
            0
        );
    }
}
