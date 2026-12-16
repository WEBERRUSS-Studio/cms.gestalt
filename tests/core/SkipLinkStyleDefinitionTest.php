<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * QUALITY-104 (issue #534) — one .skip-to-content definition.
 *
 * The audit measured the duplicate (OUT-FS-12): essay-misc.css defined
 * the rule twice; the second definition won every shared property,
 * leaving the first near-dead except its font-size. The decided merge
 * freezes what the cascade already decided: the later block's superset
 * plus the first block's one survivor (font-size) — visually neutral by
 * construction. This pin holds the merge result: one definition, the
 * decided set, the print reference intact.
 */
final class SkipLinkStyleDefinitionTest extends TestCase
{
    public function testTheSkipLinkStyleIsDefinedOnce(): void
    {
        $source = (string) file_get_contents(
            dirname(__DIR__, 2) . '/extensions/default-design/css/essay-misc.css'
        );
        $this->assertSame(
            1,
            substr_count($source, '.skip-to-content {'),
            'essay-misc.css defines .skip-to-content exactly once — the row\'s '
            . 'acceptance: the near-dead first definition merges into the '
            . 'cascade-decided set instead of staying a trap for the next edit '
            . '(QUALITY-104).'
        );
    }

    public function testTheShippedDefinitionCarriesTheDecidedMergedSet(): void
    {
        $source = (string) file_get_contents(
            dirname(__DIR__, 2) . '/extensions/default-design/css/essay-misc.css'
        );

        $this->assertSame(
            1,
            preg_match('/\.skip-to-content \{([^}]*)\}/', $source, $base),
            'exactly one base definition to extract'
        );
        $this->assertSame(
            1,
            preg_match('/\.skip-to-content:focus \{([^}]*)\}/', $source, $focus),
            'exactly one focus definition to extract'
        );

        $baseRule = $base[1];
        $focusRule = $focus[1];

        // The later block's decided superset — what the cascade already
        // chose on every shared property.
        foreach ([
            'z-index: 9999',
            'padding: var(--space-12px) var(--space-24px)',
            'color: #fff',
            'font-weight: 500',
            'transition: top 0.2s ease',
        ] as $property) {
            $this->assertStringContainsString($property, $baseRule);
        }
        // …plus the first block's one survivor, font-size.
        $this->assertStringContainsString('font-size: var(--font-size-sm)', $baseRule);
        // The shared properties both blocks agreed on stay.
        foreach ([
            'position: absolute',
            'top: -100%',
            'left: var(--space-16px)',
            'background: var(--color-primary)',
            'text-decoration: none',
            'border-radius: var(--radius-default)',
        ] as $property) {
            $this->assertStringContainsString($property, $baseRule);
        }
        // The near-dead half's losers are gone — the trap is closed.
        foreach ([
            'z-index: 100',
            'padding: var(--space-8px) var(--space-16px)',
            'color: var(--color-bg)',
            'transition: top 0.15s',
        ] as $property) {
            $this->assertStringNotContainsString($property, $baseRule);
        }

        // The focus rule: the later block's (top 16px + the outline). The
        // outline token is recorded as an observation on the ops row —
        // undefined in the token layer today; the row ships what shipped.
        $this->assertStringContainsString('top: var(--space-16px)', $focusRule);
        $this->assertStringContainsString(
            'outline: 2px solid var(--color-primary-foreground)',
            $focusRule
        );
        $this->assertStringContainsString('outline-offset: 2px', $focusRule);
        $this->assertStringNotContainsString('top: var(--space-8px)', $focusRule);
    }

    public function testThePrintReferenceStaysIntact(): void
    {
        // The class is hidden on print (print-essay.css references it); the
        // dedup must not strand the print sheet.
        $print = (string) file_get_contents(
            dirname(__DIR__, 2) . '/extensions/default-design/css/print-essay.css'
        );
        $this->assertStringContainsString('.skip-to-content', $print);
    }
}