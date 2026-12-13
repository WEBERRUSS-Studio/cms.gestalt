<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Changelog shape — release notes, not a technical dump.
 *
 * The rule lives in `.agents/rules/changelog.md`: one bullet per user-visible
 * change, at most 320 characters, four sections (Added / Changed / Fixed /
 * Security), `[Unreleased]` until the publish act, released sections immutable,
 * and a reference in every bullet — the changelog points at where the detail
 * lives (an ops row, a decision record, a PR), it does not carry the detail.
 * This gate pins that shape so the 254 KB wall of engineering narrative cannot
 * grow back between now and the 0.1.0 publish act.
 *
 * The assertions are scoped to the `[Unreleased]` section: released sections are
 * immutable by the rule, so a frozen note is never re-linted here. The reference
 * exemptions are founding descriptions — bullets that state what the product is
 * rather than what changed. Each is named with a reason and proven still-needed
 * by testEveryReferenceExceptionStillFires; the list only shrinks.
 */
final class ChangelogShapeTest extends TestCase
{
    /** The rule's ceiling, in characters, per bullet. */
    private const MAX_BULLET = 320;

    /**
     * A reference is any pointer to the bullet's permanent home. Broad on
     * purpose: the home may be an ops row (QUALITY-/ARCH-/OPR-/…), a decision
     * record (Decision NNNN), a PR or issue (#N), or a version campaign
     * (v1.3). All are legitimate anchors for "where the detail lives".
     */
    private const REFERENCE =
        '/(?:QUALITY|ARCH|OPR|UPDATE|FORMAT|PANELUI|GODFILE|MGD|EXIT|DEC|TASK|PILLAR|RELEASE)'
        . '-\d+'
        . '|Decisions? \d{4}'
        . '|#\d+'
        . '|v\d+\.\d+'
        . '|(?:audit|assessment) \d{4}-\d{2}-\d{2}/';

    /**
     * Founding descriptions: bullets that define the product rather than record
     * a change, so they carry no home pointer by design. Keyed by a unique
     * prefix of the bullet; the value is the reason. The list only shrinks —
     * testEveryReferenceExceptionStillFires refuses a stale entry.
     *
     * @var array<string, string>
     */
    private const REFERENCE_EXEMPT = [
        'Flat-file CMS with Markdown' => 'Founding description — states what the product is, not a change with a home record.',
        'Vanilla JS admin panel' => 'Founding description — states what the product is, not a change with a home record.',
        'Extension system with ZIP' => 'Founding description — states what the product is, not a change with a home record.',
        'Security layer: CSRF' => 'Founding description — states what the product is, not a change with a home record.',
    ];

    public function testTheFourSectionsExistUnderUnreleased(): void
    {
        $text = $this->changelog();
        foreach (['Added', 'Changed', 'Fixed', 'Security'] as $section) {
            $this->assertMatchesRegularExpression(
                '/^### ' . $section . '$/m',
                $text,
                "changelog.md must carry a '### {$section}' section (the rule's four)."
            );
        }
    }

    public function testTheCurrentVersionIsUnreleasedOrHasItsReleasedSection(): void
    {
        require_once dirname(__DIR__, 2) . '/core/version.php';
        $version = GESTALT_VERSION;
        $text = $this->changelog();

        $hasUnreleased = str_contains($text, '## [Unreleased]');
        $hasReleased = (bool) preg_match('/^## \[' . preg_quote($version, '/') . '\]/m', $text);

        $this->assertTrue(
            $hasUnreleased || $hasReleased,
            "changelog.md must carry '## [Unreleased]' while {$version} is unreleased, or its "
            . "released '## [{$version}]' section once the publish act renamed the heading."
        );
    }

    public function testEveryUnreleasedBulletIsAtMost320Characters(): void
    {
        $over = [];
        foreach ($this->unreleasedBullets() as $bullet) {
            if (mb_strlen($bullet['text']) > self::MAX_BULLET) {
                $over[] = sprintf(
                    'line %d (%d chars): %s…',
                    $bullet['line'],
                    mb_strlen($bullet['text']),
                    mb_substr($bullet['text'], 0, 60)
                );
            }
        }

        $this->assertSame(
            [],
            $over,
            'Every [Unreleased] bullet must be at most ' . self::MAX_BULLET
            . " characters — the changelog is release notes, not a technical dump. "
            . 'The detail lives in the ops row, the decision record or the PR; the bullet '
            . 'names the change and points there. Long bullets found:'
        );
    }

    public function testEveryUnreleasedBulletCarriesAReference(): void
    {
        $missing = [];
        foreach ($this->unreleasedBullets() as $bullet) {
            if (preg_match(self::REFERENCE, $bullet['text']) === 1 || $this->isExempt($bullet['text'])) {
                continue;
            }
            $missing[] = sprintf(
                'line %d: %s…',
                $bullet['line'],
                mb_substr($bullet['text'], 0, 70)
            );
        }

        $this->assertSame(
            [],
            $missing,
            'Every [Unreleased] bullet must carry a reference to its permanent home '
            . '(an ops row, a decision record, a PR/issue, or a version campaign) — '
            . 'the changelog points at where the detail lives. Bullets without one found:'
        );
    }

    public function testEveryReferenceExceptionStillFires(): void
    {
        $stale = [];
        $bullets = $this->unreleasedBullets();
        foreach (self::REFERENCE_EXEMPT as $prefix => $reason) {
            $stillNeeded = false;
            foreach ($bullets as $bullet) {
                if (str_starts_with($bullet['text'], $prefix)
                    && preg_match(self::REFERENCE, $bullet['text']) !== 1) {
                    $stillNeeded = true;
                    break;
                }
            }
            if (!$stillNeeded) {
                $stale[] = $prefix . '… (reason: ' . $reason . ')';
            }
        }

        $this->assertSame(
            [],
            $stale,
            'A reference exemption is honest only while the bullet it excuses is still '
            . 'present and still reference-free. A bullet that gained a reference makes the '
            . 'exemption a stale hole — remove it. Stale exemptions found:'
        );
    }

    // ── helpers ────────────────────────────────────────────────────────────

    private function changelog(): string
    {
        $text = file_get_contents(dirname(__DIR__, 2) . '/changelog.md');
        $this->assertIsString($text, 'changelog.md must be readable.');
        return $text;
    }

    /**
     * The bullet lines of the `[Unreleased]` section, each with its 1-based line
     * number. The section runs from its heading to the next `## ` heading (or the
     * end of the file); bullets are the `- ` lines inside it.
     *
     * @return list<array{line: int, text: string}>
     */
    private function unreleasedBullets(): array
    {
        $lines = explode("\n", $this->changelog());
        $inSection = false;
        $bullets = [];

        foreach ($lines as $i => $line) {
            if (preg_match('/^## /', $line) === 1) {
                $inSection = str_contains($line, '[Unreleased]');
                continue;
            }
            if ($inSection && str_starts_with($line, '- ')) {
                $bullets[] = ['line' => $i + 1, 'text' => substr($line, 2)];
            }
        }

        $this->assertNotEmpty($bullets, 'The [Unreleased] section must carry bullets.');
        return $bullets;
    }

    private function isExempt(string $text): bool
    {
        foreach (array_keys(self::REFERENCE_EXEMPT) as $prefix) {
            if (str_starts_with($text, $prefix)) {
                return true;
            }
        }
        return false;
    }
}
