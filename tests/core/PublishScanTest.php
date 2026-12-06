<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Guards what the published history is allowed to contain, and that the rules
 * which remove values actually fire.
 *
 * `bin/publish-github.sh` reads `bin/publish-scan.txt` and feeds it to
 * `git filter-repo --replace-text --replace-message`, so one malformed line is
 * either a leak that reaches GitHub or a build that silently rewrites nothing.
 * The shell reader is thin and untyped; this test is the typed contract over the
 * same file, measured against the history it has to clean (2026-12-03: twelve
 * `Co-Authored-By: … <noreply@anthropic.com>` trailers, four model spellings, sit
 * in the published history today).
 *
 * Patterns are checked as PHP PCRE here and applied as Python regex by
 * filter-repo. Both use the same syntax for everything this file contains, and
 * the test enforces the one character that would differ in the delimiter: no
 * pattern may carry a `~`.
 */
class PublishScanTest extends TestCase
{
    /** One merge message as Gitea writes it, plus the AI trailer under test. */
    private const MERGE_MESSAGE =
        "Merge pull request 'Docs/update project md' (#11) from docs/update-project-md into main\n"
        . "\n"
        . "Reviewed-on: http://git.example.com/WEBERRUSS-Studio/cms.gestalt/pulls/11\n"
        . "Co-Authored-By: Claude Fable 5 <noreply@anthropic.com>\n";

    private const PLAIN_MESSAGE =
        "fix(c10): abgeleitete Medien durften nicht immutable sein\n\n"
        . "The deploy step marked derived media immutable; a rebuild then failed.\n"
        . "Co-authoring notes stay in the task record.\n";

    /** @return array{0: list<array{kind: string, a: string, b: string}>, 1: list<string>} */
    private static function parseScanFile(): array
    {
        $path = dirname(__DIR__, 2) . '/bin/publish-scan.txt';

        // bin/ is named in no scope of bin/publish-paths.txt, so a published
        // checkout has no copy of this file. Asserting its existence would make
        // the public CI red for a reason that has nothing to do with the rules;
        // the sibling PublishPathsTest skips for exactly this reason.
        if (!is_file($path)) {
            self::markTestSkipped('bin/publish-scan.txt is missing — the content boundary is undefined');
        }

        $rules = [];
        foreach (explode("\n", (string) file_get_contents($path)) as $number => $line) {
            if (trim($line) === '' || ltrim($line)[0] === '#') {
                continue;
            }
            $fields = explode("\t", $line);
            if (count($fields) < 2 || count($fields) > 3) {
                self::fail(sprintf(
                    'bin/publish-scan.txt line %d must be "<kind>TAB<old>TAB<new>" or '
                    . '"<kind>TAB<value>", got %d columns: %s',
                    $number + 1,
                    count($fields),
                    $line
                ));
            }
            $rules[] = ['kind' => $fields[0], 'a' => $fields[1], 'b' => $fields[2] ?? ''];
        }

        return [$rules, array_map(
            static fn (array $r): string => $r['kind'],
            $rules
        )];
    }

    /**
     * PCRE for a list pattern, or a test failure naming an unusable pattern.
     * filter-repo's `regex:` prefix marks a pattern column as a pattern rather
     * than a literal; it is syntax of the list file, not part of the pattern, so
     * it is stripped here exactly as filter-repo strips it.
     */
    private static function pcre(string $pattern): string
    {
        $pattern = str_starts_with($pattern, 'regex:')
            ? substr($pattern, strlen('regex:'))
            : $pattern;

        if (str_contains($pattern, '~')) {
            self::fail(sprintf('bin/publish-scan.txt pattern "%s" carries "~" — it cannot be delimited here', $pattern));
        }

        $error = '';
        set_error_handler(static function (int $no, string $msg) use (&$error): bool {
            $error = $msg;
            return true;
        });
        $compiled = @preg_match('~' . $pattern . '~', '');
        restore_error_handler();

        self::assertNotFalse(
            $compiled,
            sprintf('bin/publish-scan.txt carries an uncompilable pattern "%s": %s', $pattern, $error)
        );

        return '~' . $pattern . '~';
    }

    /**
     * A `replace` rule needs both columns, unless it names "-" as the new value:
     * that is the deletion marker, and it is what removes a whole trailer line.
     * An empty third column stays no rule at all — that is how the template's
     * commented-out example survives its first run.
     */
    public function testEveryReplaceRuleEitherReplacesOrDeletes(): void
    {
        [$rules] = self::parseScanFile();

        foreach ($rules as $rule) {
            if ($rule['kind'] !== 'replace') {
                continue;
            }
            self::assertNotSame('', $rule['a'], 'a replace rule needs a value to search for');
            self::assertNotSame(
                '',
                $rule['b'],
                sprintf(
                    'replace rule for "%s" names no replacement — write "-" to delete the match',
                    $rule['a']
                )
            );
        }
    }

    /** Every deny pattern compiles; a broken one would gate nothing at all. */
    public function testEveryDenyPatternCompiles(): void
    {
        [$rules] = self::parseScanFile();

        foreach ($rules as $rule) {
            if ($rule['kind'] !== 'deny') {
                continue;
            }
            self::assertNotSame('', $rule['a'], 'a deny rule needs a pattern');
            self::pcre($rule['a']);
        }
    }

    /**
     * An `allow` line is an exception to a deny pattern. One that matches nothing
     * is noise, and noise in that section is how a real exception gets widened.
     */
    public function testEveryAllowLineIsAnExceptionToADenyPattern(): void
    {
        [$rules] = self::parseScanFile();
        $denied = array_values(array_map(
            static fn (array $r): string => self::pcre($r['a']),
            array_filter($rules, static fn (array $r): bool => $r['kind'] === 'deny')
        ));
        self::assertNotEmpty($denied, 'the content list carries no deny pattern to be an exception to');

        foreach ($rules as $rule) {
            if ($rule['kind'] !== 'allow') {
                continue;
            }
            $matched = array_filter($denied, static fn (string $p): bool => (bool) preg_match($p, $rule['a']));
            self::assertNotEmpty(
                $matched,
                sprintf('allow line "%s" matches no deny pattern — it is not an exception, it is noise', $rule['a'])
            );
        }
    }

    /**
     * The measured gap this file had to close: AI co-author trailers travel into
     * the public history. A rule must exist, and it must remove the trailer
     * line — not merely rename it.
     */
    public function testTheCoAuthorTrailerIsRemovedFromAMergeMessage(): void
    {
        [$rules] = self::parseScanFile();
        $deletions = array_values(array_filter(
            $rules,
            static fn (array $r): bool => $r['kind'] === 'replace' && $r['b'] === '-'
        ));
        self::assertNotEmpty($deletions, 'the content list carries no deletion rule');

        $removed = false;
        foreach ($deletions as $rule) {
            $pattern = self::pcre($rule['a']);
            if (!preg_match($pattern, self::MERGE_MESSAGE)) {
                continue;
            }
            $clean = (string) preg_replace($pattern, '', self::MERGE_MESSAGE);
            self::assertSame(
                "Merge pull request 'Docs/update project md' (#11) from docs/update-project-md into main\n"
                . "\n"
                . "Reviewed-on: http://git.example.com/WEBERRUSS-Studio/cms.gestalt/pulls/11\n",
                $clean,
                sprintf('the rule for "%s" must remove the trailer line and its newline, leaving the rest byte-identical', $rule['a'])
            );
            $removed = true;
            break;
        }
        self::assertTrue($removed, 'no deletion rule matches an AI co-author trailer');
    }

    /**
     * A credential embedded in a URL is its own shape, and the host rule does not
     * cover it. Measured 2026-12-06: six historical paths carried a clone URL of
     * the form `<host>:3022/…`; the `LAN-HOST → LAN-HOST` rule
     * neutralised the address, and the credential rode along into the published
     * branch's README history. The sample below is that line with a credential
     * that is not one — assembled from two literals on purpose: RepoHygieneTest
     * refuses a tracked URL carrying `user:password@`, and a fixture whose whole
     * job is to police credentials is exactly where that rule fires. The string
     * the rule is applied to is the measured shape; the source never spells it out.
     */
    private const URL_CREDENTIAL_LINE =
        "- **Remote**: `origin` → `http://dev:" . 'fixture-not-a-secret@example.invalid:3022/studio/gestalt.git`' . "\n";

    /** Ordinary URLs that carry no credential — the deny must not reach these. */
    private const PLAIN_URL_LINES =
        "- **Remote**: `origin` → `https://example.invalid/studio/gestalt.git`\n"
        . "- **Clone**: `git clone git@example.invalid:studio/gestalt.git`\n"
        . "- **Panel**: `http://example.invalid:8080/panel/`\n";

    /**
     * The credential segment leaves, the URL keeps its shape: what is left must
     * still be a cloneable-looking address, not a mangled sentence.
     */
    public function testTheUrlCredentialRuleStripsTheCredentialAndKeepsTheUrl(): void
    {
        [$rules] = self::parseScanFile();

        $stripped = false;
        foreach (self::deletionRules($rules) as $rule) {
            $pattern = self::pcre($rule['a']);
            if (!preg_match($pattern, self::URL_CREDENTIAL_LINE)) {
                continue;
            }
            self::assertSame(
                "- **Remote**: `origin` → `http://example.invalid:3022/studio/gestalt.git`\n",
                (string) preg_replace($pattern, '', self::URL_CREDENTIAL_LINE),
                sprintf('the rule for "%s" must remove the credential segment and nothing else', $rule['a'])
            );
            $stripped = true;
            break;
        }

        self::assertTrue(
            $stripped,
            'no deletion rule strips a credential embedded in a URL — the published history would carry it'
        );
    }

    /**
     * The replacement is narrow (the measured account); the deny is the class. A
     * credential under any other user must stop the publish rather than be eaten
     * silently — and ordinary URLs must keep passing.
     */
    public function testTheUrlCredentialDenyCatchesTheClassAndSparesPlainUrls(): void
    {
        [$rules] = self::parseScanFile();

        $caught = null;
        foreach ($rules as $rule) {
            if ($rule['kind'] !== 'deny') {
                continue;
            }
            $pattern = self::pcre($rule['a']);
            if (preg_match($pattern, self::URL_CREDENTIAL_LINE)) {
                $caught = ['pattern' => $rule['a'], 'pcre' => $pattern];
                break;
            }
        }

        self::assertNotNull($caught, 'no deny pattern catches a URL-embedded credential');
        self::assertSame(
            0,
            preg_match($caught['pcre'], self::PLAIN_URL_LINES),
            sprintf('the deny pattern "%s" reaches beyond a credential into ordinary URLs', $caught['pattern'])
        );
    }

    /** @param list<array{kind: string, a: string, b: string}> $rules */
    private static function deletionRules(array $rules): array
    {
        return array_values(array_filter(
            $rules,
            static fn (array $r): bool => $r['kind'] === 'replace' && $r['b'] === '-'
        ));
    }

    /**
     * The same rules must not touch ordinary history: the merge subject, the
     * Gitea trailer and a prose line that merely says "co-authoring" all stay.
     */
    public function testTheDeletionRulesLeaveOrdinaryMessagesAlone(): void
    {
        [$rules] = self::parseScanFile();
        $deletions = array_values(array_filter(
            $rules,
            static fn (array $r): bool => $r['kind'] === 'replace' && $r['b'] === '-'
        ));

        foreach ($deletions as $rule) {
            $pattern = self::pcre($rule['a']);
            self::assertSame(
                self::PLAIN_MESSAGE,
                (string) preg_replace($pattern, '', self::PLAIN_MESSAGE),
                sprintf('the rule for "%s" reaches beyond the co-author trailer', $rule['a'])
            );
            self::assertStringContainsString(
                'Reviewed-on:',
                (string) preg_replace($pattern, '', self::MERGE_MESSAGE),
                sprintf('the rule for "%s" must not reach the forge trailer', $rule['a'])
            );
        }
    }
}
