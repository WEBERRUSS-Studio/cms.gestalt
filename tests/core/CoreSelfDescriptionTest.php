<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * QUALITY-11: the word "lean" applied to Core is a claim, and a claim is only
 * worth what a test holds. `project.md` called Core "lean" while `core/` was the
 * LARGEST layer in the tree — measured 2026-12-07 at 19 671 LOC in 60 files,
 * ahead of the content module, the API and the panel JS. Nothing in the suite
 * measured size, so the sentence could not be violated by any change: that is
 * the definition of a word, not a property.
 *
 * The maintainer's decision (2026-12-09, recorded as Decision 0042): **no size
 * budget** — Core's real property is decoupling, which `CoreBoundaryTest.php`
 * refuses at the token and string-literal level, plus the absence of domain
 * logic (PILLAR-04). `project.md` and `README.md` now say that, and this file
 * refuses any drift back, in both directions:
 *
 *  - the self-description must use the word the tests enforce and must name the
 *    test that enforces it, next to the sentence (the same no-drift shape as
 *    `FileCohesionRuleTest`, which reads its ceiling out of AGENTS.md, or
 *    `ScaleTripwireTest`, which reads the scale promise out of `project.md`);
 *  - a bare size claim about the core is refused in any word order ("lean core",
 *    "the core stays small") — size words survive only in their documented other
 *    sense, "purpose-built for lean projects" and "small to mid-sized", which is
 *    a promise about the CUSTOMER's site and is already pinned by
 *    `ScaleTripwireTest`;
 *  - and the rejected alternative stays rejected: no `core/` LOC baseline may be
 *    introduced without amending the decision. A budget at today's number would
 *    have ratified the status quo by accident — the row says so explicitly.
 */
final class CoreSelfDescriptionTest extends TestCase
{
    /** Words that describe size, and therefore may not carry the Core claim. */
    private const SIZE_WORDS = ['lean', 'lightweight', 'small', 'minimal', 'compact'];

    /**
     * The two size sentences that are NOT about Core and each carry their own
     * measured gate (`ScaleTripwireTest`): the customer's project size, not the
     * engine's. They are exempt from the refusal, and only while that gate exists.
     */
    private const PINNED_SIZE_PHRASES = ['/\bfor lean projects\b/i', '/\bsmall to mid-sized\b/i'];

    public function testTheCoreIsDescribedAsDecoupledNotAsSized(): void
    {
        foreach ($this->selfDescriptionDocs() as $doc) {
            $text = (string) file_get_contents($doc);
            $this->assertStringContainsString(
                'Decoupled core',
                $text,
                basename($doc) . ' must open the Core claim with the property the tests hold'
            );
        }
    }

    public function testTheClaimNamesTheTestThatEnforcesIt(): void
    {
        // A property with no named gate is a word again. The sentence and the
        // gate have to sit in the same document.
        $project = (string) file_get_contents($this->projectMd());

        $this->assertStringContainsString(
            'CoreBoundaryTest',
            $project,
            'project.md must name the test that refuses a core -> module reference'
        );
        $this->assertFileExists(
            dirname(__DIR__, 2) . '/tests/core/CoreBoundaryTest.php',
            'the named gate must exist for the sentence to mean anything'
        );
    }

    public function testNoBareSizeClaimSurvivesAboutTheCore(): void
    {
        foreach ($this->selfDescriptionDocs() as $doc) {
            $text = (string) file_get_contents($doc);

            foreach ($this->coreClaims($text) as $line) {
                // The size sentences that are about the customer's site, not the
                // engine, and are pinned by ScaleTripwireTest.
                $line = (string) preg_replace(self::PINNED_SIZE_PHRASES, '', $line);
                foreach (self::SIZE_WORDS as $word) {
                    $this->assertStringNotContainsString(
                        $word,
                        mb_strtolower($line),
                        basename($doc) . " describes the core by size (\"$word\") without a number and a gate: "
                            . trim($line)
                    );
                }
            }
        }
    }

    public function testTheOtherLeanSurvivesOnlyWithItsOwnGate(): void
    {
        // "Purpose-Built for Lean Projects" is about the customer's site, and it
        // is not a free claim either: ScaleTripwireTest pins the bounds. If that
        // test ever disappears, the sentence loses its support and this fails.
        $project = (string) file_get_contents($this->projectMd());
        $withLean = array_values(array_filter(
            $this->coreClaims($project),
            static fn (string $l): bool => str_contains(mb_strtolower($l), 'lean')
        ));

        if ($withLean === []) {
            $this->markTestSkipped('no "lean" sentence left in project.md — nothing to support');
        }
        $this->assertFileExists(
            dirname(__DIR__, 2) . '/tests/core/ScaleTripwireTest.php',
            'the "lean projects" promise is only meaningful while the scale tripwire pins it'
        );
        $this->assertStringContainsString(
            'small to mid-sized',
            $project,
            'the scale promise keeps its own measured wording'
        );
    }

    public function testNoCoreSizeBudgetWasQuietlyIntroduced(): void
    {
        // The decision was "decoupled, not sized". If a budget is ever added, it
        // arrives as a successor to Decision 0042 — and this test says so first.
        foreach (glob(dirname(__DIR__, 2) . '/tests/baselines/*core*') ?: [] as $file) {
            $this->fail(
                'a core size baseline exists (' . basename($file) . ') while the recorded choice is'
                . ' "decoupled, not sized" (Decision 0042) — amend the decision, then this test'
            );
        }

        $this->assertFileExists(
            dirname(__DIR__, 2) . '/.agents/decisions/0042-core-is-decoupled-not-sized.md',
            'the wording of the public self-description is a decision, not a taste'
        );
    }

    /**
     * Lines that talk about the core itself — the scope of the claim.
     *
     * @return list<string>
     */
    private function coreClaims(string $text): array
    {
        $lines = preg_split('/\R/', $text) ?: [];

        return array_values(array_filter(
            $lines,
            static fn (string $l): bool => (bool) preg_match('/\bcore\b/i', $l)
        ));
    }

    /**
     * @return list<string> the two documents that carry the public self-description
     */
    private function selfDescriptionDocs(): array
    {
        return [$this->projectMd(), dirname(__DIR__, 2) . '/README.md'];
    }

    private function projectMd(): string
    {
        return dirname(__DIR__, 2) . '/project.md';
    }
}
