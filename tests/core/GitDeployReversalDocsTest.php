<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\tests\TestCase;

/**
 * UPDATE-04 — the git-deploy channel has a written way back (issue #559).
 *
 * OPS-FS-2 (2026-12-16 full-sweep campaign): both written git-deploy
 * sequences (operator runbook, developer guide) ended at smoke; the only
 * documented rollback was the signed channel's update:rollback. The
 * reversal existed in the mechanism but nowhere in the docs. The posture
 * decision (recorded at the issue): the reversal arm rides BOTH docs —
 * the reset pair, the pool restart repeated (a reversal is a file swap
 * like the deploy — without the restart leg it is as invisible as the
 * deploy was), the content half named (git reset moves code only;
 * content/.migrations.json and migrated content stay forward — the
 * operator's fork, never silently resolved), and the smoke leg re-walked.
 *
 * The pin reads the docs as shipped: it locates the reversal block by its
 * named heading in each git-deploy section and pins the four legs inside
 * it. Red first on main: grep measured — neither doc contains
 * 'git reset --hard' at all.
 */
final class GitDeployReversalDocsTest extends TestCase
{
    /**
     * @return array<string, array{path: string, heading: string}>
     */
    private static function docs(): array
    {
        return [
            'runbook' => [
                'path' => BASE_PATH . '/docs/operator-runbook.md',
                'heading' => '**Reversing a git-deploy**',
            ],
            'guide' => [
                'path' => BASE_PATH . '/docs/developer-guide.md',
                'heading' => '**Reversing the git-deploy**',
            ],
        ];
    }

    public function testEachGitDeployDocCarriesTheReversalBlock(): void
    {
        foreach (self::docs() as $name => $doc) {
            $text = (string) file_get_contents($doc['path']);
            $at = strpos($text, $doc['heading']);
            $this->assertNotFalse(
                $at,
                "{$name}: the git-deploy section names its reversal block — shipped, neither doc carries a git-deploy reversal at all"
            );
        }
    }

    public function testTheReversalBlockCarriesAllFourLegs(): void
    {
        foreach (self::docs() as $name => $doc) {
            $text = (string) file_get_contents($doc['path']);
            $start = (int) strpos($text, $doc['heading']);
            // The block runs to the next blank-line-separated bold paragraph
            // or the next heading — the named arm, not the whole file.
            $tail = substr($text, $start + mb_strlen($doc['heading']));
            $block = self::blockEnd($tail);

            // 1. the reset pair naming the pre-pull SHA,
            $this->assertStringContainsString('git reset --hard', $block, "{$name}: the reversal names the reset");
            $this->assertStringContainsString('reflog', $block, "{$name}: the reflog form is offered");

            // 2. the opcode half repeated for the reversal,
            $this->assertStringContainsString('restart', strtolower($block), "{$name}: the pool restart rides the reversal");

            // 3. the content half named (the record speaks only forward),
            $this->assertStringContainsString('content/.migrations.json', $block, "{$name}: the content fork is named");

            // 4. the smoke leg re-walked, naming the old version.
            $this->assertStringContainsString('update:status', $block, "{$name}: the verification leg re-walks the smoke line");
        }
    }

    /**
     * The named block ends at the next markdown heading or the next
     * line-opening bold lead-in — fence-bounded: lines inside ``` fences
     * (a runbook fence carries '# command' comments) never end a block.
     */
    private static function blockEnd(string $tail): string
    {
        $lines = explode("\n", $tail);
        $inFence = false;
        $kept = [];
        foreach ($lines as $line) {
            if (str_starts_with($line, '```')) {
                $inFence = !$inFence;
                $kept[] = $line;
                continue;
            }
            if (!$inFence && (preg_match('/^#{1,4} [A-Za-z]/', $line) || preg_match('/^\*\*[A-Z][^*]*\*\*/', $line))) {
                break;
            }
            $kept[] = $line;
        }
        return implode("\n", $kept);
    }
}
