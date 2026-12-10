<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * QUALITY-33 — one HTML escaping sink, one flag set.
 *
 * `gestalt\Html::e()` exists precisely so that "how does a value become safe to
 * print" has one answer. Measured on `main` @ `68f9bf3c` it had no answer at all:
 * first-party PHP calls `htmlspecialchars()` about 195 times across `site/`,
 * `core/`, `panel/` and `extensions/` (`site/templates/landing.php` alone has 40),
 * `Html::e()` has exactly one caller in the tree (`e()` in `core/helpers.php:179`),
 * and the call sites use at least three flag dialects — 147 `ENT_QUOTES`,
 * 14 `ENT_QUOTES | ENT_HTML5, 'UTF-8'`, 5 `ENT_QUOTES | ENT_HTML5`, 2 with
 * `ENT_SUBSTITUTE`. The `password` extension carries a fourth spelling in its own
 * `$e` closures.
 *
 * The dialects are not cosmetic. Since PHP 8.1 the default flags are
 * `ENT_QUOTES | ENT_SUBSTITUTE` with charset `UTF-8`, so writing `ENT_QUOTES` by
 * hand is a **downgrade from the language default**: on malformed UTF-8
 * `htmlspecialchars()` returns an empty string, and the value disappears from the
 * page without an error, a log line or a failed test. Measured:
 *
 *     htmlspecialchars("\xC3")                  => "\u{FFFD}"   (PHP default)
 *     htmlspecialchars("\xC3", ENT_QUOTES)      => ""           (the house idiom)
 *
 * That is the failure mode this test refuses. The rules:
 *
 *  1. **One sink.** No first-party PHP file outside `core/utils/html.php` may call
 *     `htmlspecialchars()`; the sink itself contains exactly one such call, inside
 *     `Html::e()`. (Detected at token level, so a docblock mentioning the function —
 *     `core/security/sanitizer.php:20` does — is not a call.)
 *  2. **One dialect, and it is the language default with the single quotes escaped.**
 *     For every sample, `Html::e($s) === htmlspecialchars($s)` — a reader who knows
 *     PHP knows exactly what the sink does, and the difference between the sink and
 *     the raw default is nothing. This is what keeps malformed input being
 *     substituted rather than silently deleting the whole value.
 */
final class HtmlEscapingSinkTest extends TestCase
{
    private const SINK = 'core/utils/html.php';

    /** @var array<string, list<string>> memo: file => call sites */
    private static array $memo = [];

    public function testTheScanSurfaceIsNotEmpty(): void
    {
        // Non-vacuity for the file walker: rules 1 and 2 would pass on a blind scan.
        $files = $this->firstPartyFiles();
        $this->assertGreaterThan(150, count($files), 'the scan found almost no PHP files — the walker is broken');
        $roots = [];
        foreach ($files as $file) {
            $roots[explode('/', $file)[0]] = true;
        }
        foreach (['core', 'site', 'panel', 'extensions'] as $root) {
            $this->assertArrayHasKey($root, $roots, "the scan must cover {$root}/ — that is where the escaping happens");
        }
    }

    public function testNoFirstPartyFileOutsideTheSinkCallsHtmlspecialchars(): void
    {
        $sites = [];
        foreach ($this->rawCallSites() as $file => $lines) {
            if ($file === self::SINK) {
                continue;
            }
            foreach ($lines as $line) {
                $sites[] = $file . ':' . $line;
            }
        }
        sort($sites);

        $this->assertSame(
            [],
            $sites,
            "htmlspecialchars() outside the sink means the escaping policy is decided at the call site,\n"
            . "and the call sites disagree: three flag dialects measured on main, and every one of them\n"
            . "drops ENT_SUBSTITUTE, which is the flag that stops malformed input from deleting the\n"
            . "value. Print through Html::e() (or e(), the same sink):\n" . implode("\n", $sites)
        );
    }

    public function testTheSinkItselfHoldsExactlyOneCallAndItIsInsideE(): void
    {
        $tokens = $this->tokens(self::SINK);

        $calls = [];
        $declarationAt = null;
        $nextDeclarationAt = null;
        foreach ($tokens as $index => $token) {
            if (!is_array($token)) {
                continue;
            }
            if ($token[0] === T_STRING && strtolower($token[1]) === 'htmlspecialchars'
                && $this->isCall($tokens, $index)) {
                $calls[] = ['index' => $index, 'line' => $token[2]];
            }
            if ($token[0] === T_FUNCTION) {
                $name = $this->functionNameAfter($tokens, $index);
                if ($name === 'e' && $declarationAt === null) {
                    $declarationAt = $index;
                } elseif ($name !== 'e' && $declarationAt !== null && $nextDeclarationAt === null) {
                    $nextDeclarationAt = $index;
                }
            }
        }

        $this->assertCount(
            1,
            $calls,
            'the sink file must contain exactly one htmlspecialchars() call — every other escape in it '
            . 'goes through Html::e() like any other caller, otherwise the flag set is restated and drifts'
        );
        $this->assertNotNull($declarationAt, 'Html::e() not found — the sink has no sink');
        $inside = $calls[0]['index'] > $declarationAt
            && ($nextDeclarationAt === null || $calls[0]['index'] < $nextDeclarationAt);
        $this->assertTrue(
            $inside,
            'the one allowed call must sit inside Html::e() (found at line ' . $calls[0]['line'] . ')'
        );
    }

    public function testTheSinkIsTheLanguageDefaultWithQuotesEscaped(): void
    {
        // What the sink answers, and what a plain htmlspecialchars($s) would answer:
        // identical. That is the promise — the policy is the PHP default plus the
        // single quotes, nothing else, and nothing silently dropped.
        foreach ($this->samples() as $s) {
            $this->assertSame(
                htmlspecialchars($s),
                \gestalt\Html::e($s),
                'the sink differs from htmlspecialchars($s) for ' . json_encode($s)
                . ' — a dialect nobody can predict from reading the call site'
            );
        }
    }

    public function testMalformedInputIsSubstitutedNotDeleted(): void
    {
        // The measured defect: ENT_QUOTES without ENT_SUBSTITUTE answers "" for a
        // broken byte sequence, so a title or an alt text vanishes from the page with
        // no error anywhere. Substitution keeps the value and names the bad byte.
        $cases = ["\xC3", "caf\xC3", "a\xE2\x28\xA1b", "\xF0\x9F end"];
        foreach ($cases as $s) {
            $out = \gestalt\Html::e($s);
            $this->assertNotSame('', $out, 'the whole value was deleted for ' . json_encode($s));
            $this->assertStringContainsString("\u{FFFD}", $out, 'no replacement character for ' . json_encode($s));
        }
    }

    public function testTheGlobalBridgeIsTheSameSink(): void
    {
        // `e()` in core/helpers.php is the template-facing spelling. Two spellings are
        // fine; two policies are not.
        $this->assertTrue(function_exists('e'), 'the e() bridge is gone — templates name a function that does not exist');
        foreach ($this->samples() as $s) {
            $this->assertSame(\gestalt\Html::e($s), e($s), 'e() and Html::e() disagree for ' . json_encode($s));
        }
    }

    public function testTheScannerSeesACallAndIgnoresAComment(): void
    {
        // Non-vacuity for rule 1: the scanner must find a real call and must not be
        // fooled by the two shapes that appear in the tree — a docblock that names the
        // function (core/security/sanitizer.php:20) and a string containing it.
        $src = <<<'PHP'
            <?php
            declare(strict_types=1);
            /**
             * A docblock mentioning htmlspecialchars() is a document, not a call.
             */
            function fixtureEsc(string $v): string {
                return htmlspecialchars($v, ENT_QUOTES);
            }
            $note = 'htmlspecialchars($x) appears in a string too';
            PHP;

        $lines = $this->callLinesIn($src);
        $this->assertSame(
            [7],
            $lines,
            'the scanner must report exactly the one real call — the docblock mention (line 4) and the '
            . 'string mention (line 9) are both shapes that exist in the tree'
        );
    }

    /**
     * Sample set: the shapes escaping actually has to survive.
     *
     * @return list<string>
     */
    private function samples(): array
    {
        return [
            '', 'plain text', "a&b", '<script>alert(1)</script>',
            'quote"and\'single', 'Ünïcödé — † …', 'emoji 🚀', '&amp;', '&#x2f;',
            'euro €', '"><svg onload=1>', "\xC3", "caf\xC3", "a\xE2\x28\xA1b",
        ];
    }

    /**
     * Every first-party PHP file, as repo-root-relative paths.
     *
     * @return list<string>
     */
    private function firstPartyFiles(): array
    {
        $files = [];
        foreach (['core', 'modules', 'extensions', 'api', 'panel', 'site'] as $dir) {
            if (!is_dir(BASE_PATH . '/' . $dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(BASE_PATH . '/' . $dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = ltrim(str_replace(BASE_PATH, '', $file->getPathname()), '/');
                }
            }
        }
        foreach (['index.php', 'router.php', 'router-entry.php', 'about.php', 'events.php', 'news.php', 'portfolio.php'] as $root) {
            if (is_file(BASE_PATH . '/' . $root)) {
                $files[] = $root;
            }
        }
        sort($files);

        return $files;
    }

    /**
     * file => lines carrying a real htmlspecialchars() call.
     *
     * @return array<string, list<int>>
     */
    private function rawCallSites(): array
    {
        if (self::$memo !== []) {
            return self::$memo;
        }
        foreach ($this->firstPartyFiles() as $file) {
            $lines = $this->callLinesIn((string) file_get_contents(BASE_PATH . '/' . $file));
            if ($lines !== []) {
                self::$memo[$file] = $lines;
            }
        }

        return self::$memo;
    }

    /**
     * Line numbers of every real call in a source string — token level, so comments
     * and strings cannot produce a hit.
     *
     * @return list<int>
     */
    private function callLinesIn(string $src): array
    {
        $tokens = token_get_all($src);
        $lines = [];
        foreach ($tokens as $index => $token) {
            if (is_array($token) && $token[0] === T_STRING && strtolower($token[1]) === 'htmlspecialchars'
                && $this->isCall($tokens, $index)) {
                $lines[] = $token[2];
            }
        }

        return $lines;
    }

    /**
     * A T_STRING counts as a call only when the next meaningful token is "(" and it
     * is not a member access (`$obj->htmlspecialchars(...)` is someone else's method).
     *
     * @param list<array{int,string,int}|string> $tokens
     */
    private function isCall(array $tokens, int $index): bool
    {
        $previous = $this->meaningfulBefore($tokens, $index);
        if (is_array($previous) && in_array($previous[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
            return false;
        }

        $next = $this->meaningfulAfter($tokens, $index);

        return is_array($next) === false && $next === '(';
    }

    /** @param list<array{int,string,int}|string> $tokens @return array{int,string,int}|string|null */
    private function meaningfulBefore(array $tokens, int $index)
    {
        for ($i = $index - 1; $i >= 0; $i--) {
            if (is_array($tokens[$i]) && in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $tokens[$i];
        }

        return null;
    }

    /** @param list<array{int,string,int}|string> $tokens @return array{int,string,int}|string|null */
    private function meaningfulAfter(array $tokens, int $index)
    {
        for ($i = $index + 1, $n = count($tokens); $i < $n; $i++) {
            if (is_array($tokens[$i]) && in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $tokens[$i];
        }

        return null;
    }

    /** @param list<array{int,string,int}|string> $tokens */
    private function functionNameAfter(array $tokens, int $functionTokenIndex): ?string
    {
        for ($i = $functionTokenIndex + 1, $n = count($tokens); $i < $n; $i++) {
            if (is_array($tokens[$i]) && $tokens[$i][0] === T_STRING) {
                return $tokens[$i][1];
            }
        }

        return null;
    }

    /** @return list<array{int,string,int}|string> */
    private function tokens(string $relative): array
    {
        return token_get_all((string) file_get_contents(BASE_PATH . '/' . $relative));
    }
}
