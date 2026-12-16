<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Link hygiene — every relative markdown link in a tracked file must resolve.
 *
 * The public tree is the whole product, so a link that points at a file that is
 * not here is a dead end for the reader. The risk concentrates in the documents
 * that used to point at the working records (task boards, plans) that are no
 * longer part of this tree; this gate keeps those documents honest. A new dead
 * link fails the scan — the way through is to fix the link, or to name file +
 * target in EXCEPTIONS with a reason.
 *
 * Code is not prose: fenced code blocks and inline code spans are stripped
 * before the scan, so a link shape written inside an example is not a link.
 *
 * The exceptions are decision records. A record is never edited in place, so a
 * stale bare-slug link inside an accepted record is named here instead of
 * repaired — the gate can exist without rewriting history the rules forbid.
 */
final class LinkHygieneTest extends TestCase
{
    /**
     * Reviewed exceptions: file => [ link target => reason ]. Every entry is
     * proven live by testEveryExceptionStillFires — the list only shrinks.
     *
     * @var array<string, array<string, string>>
     */
    private const EXCEPTIONS = [
        '.agents/decisions/0033-purge-credential-history.md' => [
            '0029-public-source-history-is-a-filtered-branch.md' =>
                'immutable record: never edited in place, so the stale bare-slug link stays and is named here',
        ],
        '.agents/decisions/0034-sanitising-policy-is-single-and-dependency-free.md' => [
            '0029-public-source-history-is-a-filtered-branch.md' =>
                'immutable record: never edited in place, so the stale bare-slug link stays and is named here',
        ],
        '.agents/decisions/0039-privilege-is-stated-and-tested-not-a-manifest-marker.md' => [
            '0010-behavior-is-delivered-through-hooks.md' =>
                'immutable record: the link uses a superseded slug (the file is 0010-plugins-template-code-free.md) and is never edited in place',
        ],
        '.agents/decisions/0041-published-mirror-is-never-attached.md' => [
            '0029-public-source-history-is-a-filtered-branch.md' =>
                'immutable record: never edited in place, so the stale bare-slug link stays and is named here',
            '0025-a-release-contains-what-git-tracks.md' =>
                'immutable record: the link uses a superseded slug (the file is 0025-release-ships-what-git-tracks.md) and is never edited in place',
        ],
    ];

    public function testEveryRelativeMarkdownLinkResolvesInTheTree(): void
    {
        $dead = [];

        foreach ($this->trackedMarkdownFiles() as $file) {
            foreach ($this->relativeLinkTargets($file) as $target) {
                if ($this->isResolved($file, $target) || $this->isExceptioned($file, $target)) {
                    continue;
                }
                $dead[] = "{$file} -> {$target}";
            }
        }

        $this->assertSame(
            [],
            $dead,
            'A relative markdown link that does not resolve in the tree is a dead end for the reader: '
            . 'fix the link, or name file + target in EXCEPTIONS with a reason (the list only shrinks).'
        );
    }

    public function testEveryExceptionStillFires(): void
    {
        $stale = [];

        foreach (self::EXCEPTIONS as $file => $targets) {
            $live = $this->relativeLinkTargets($file);
            foreach (array_keys($targets) as $target) {
                // An exception is honest only while the link it excuses is still
                // present and still unresolved; a repaired link or a deleted file
                // makes the entry a hole that stopped being reviewed.
                $stillThere = in_array($target, $live, true) && !$this->isResolved($file, $target);
                if (!$stillThere) {
                    $stale[] = "{$file} -> {$target}";
                }
            }
        }

        $this->assertSame(
            [],
            $stale,
            'Dead exceptions are holes that stopped being reviewed: the link no longer occurs in the '
            . 'named file, or it now resolves — remove the entry.'
        );
    }

    /**
     * The docs index names records in code spans (the authority table's
     * `SYSTEM.md` row, QUALITY-77: the file is not in the public tree — the
     * curated public subset kept a pointer to private prose). Markdown links
     * are already gated above; this is the same gate for the OTHER way prose
     * names a path: an inline code span that reads as an in-tree path must
     * resolve. Command spans (spaces) and bare identifiers (no slash, no
     * extension) are not paths and stay out.
     */
    public function testEveryPathNamedInTheDocsIndexResolves(): void
    {
        $dead = [];

        foreach ($this->namedCodePaths('docs/README.md') as $target) {
            if ($this->resolvesFromDocsOrRoot($target) || isset(self::PATH_EXCEPTIONS[$target])) {
                continue;
            }
            $dead[] = $target;
        }

        $this->assertSame(
            [],
            $dead,
            'docs/README.md names a path that is not in the public tree — the reader follows the '
            . 'index into a dead end. Name the public record that carries the substance, or list '
            . 'the path in PATH_EXCEPTIONS with a reason.'
        );
    }

    /**
     * Decision citations carry substance, and only substance the reader can
     * reach. QUALITY-88 (issue #488): the public tree grew 117 citations of
     * decision records it does not carry — bare "Decision 00NN" prose and
     * `.agents/decisions/00NN` path comments, neither visible to the link
     * scan. The rule (recorded in this tree's own Decision 0079): a public
     * file cites a decision number only when this tree carries the record.
     * The fix is the form 0079 names: state the substance inline, no number.
     * Decision records themselves are exempt — they are curated here and
     * their numbered links are already gated by the markdown scan.
     * Measured false-positive cost after the sweep: zero; no exception list.
     */
    public function testEveryDecisionNumberCitationResolvesInThisTree(): void
    {
        $root = dirname(__DIR__, 2);
        $words = 'Decision';        // split so this file's own source is not a citation
        $path = 'decisions';
        $citation = '/\b' . $words . '\s+(00\d{2})\b/';
        $pointer = '#\.' . 'agents/' . $path . '/(00\d{2})#';

        $unresolved = [];
        foreach ($this->trackedTextFiles() as $file) {
            if (str_starts_with($file, '.agents/' . $path . '/')) {
                continue;
            }
            $text = (string) file_get_contents($root . '/' . $file);
            foreach (array_merge($this->uniqueMatches($citation, $text), $this->uniqueMatches($pointer, $text)) as $number) {
                $glob = glob($root . '/.agents/' . $path . '/' . $number . '-*.md');
                if ($glob === [] || $glob === false) {
                    $unresolved[] = "{$file} cites {$number}";
                }
            }
        }

        $this->assertSame(
            [],
            $unresolved,
            'A tracked file cites a decision number this tree does not carry. State the substance '
            . 'inline without the number (the published rule for the public tree), or curate the '
            . 'record into .agents/' . $path . '/.'
        );
    }

    /** @return list<string> */
    private function uniqueMatches(string $pattern, string $text): array
    {
        preg_match_all($pattern, $text, $m);

        return array_values(array_unique($m[1]));
    }

    /**
     * Tracked text files (the shapes that carry prose and comments).
     *
     * @return list<string>
     */
    private function trackedTextFiles(): array
    {
        $root = dirname(__DIR__, 2);
        $out = [];
        exec('git -C ' . escapeshellarg($root)
            . " ls-files -- '*.md' '*.php' '*.sh' '*.js' '*.txt' '*.html' '*.json' 2>/dev/null", $out);

        return array_values(array_filter(array_map('trim', $out), static function (string $f) use ($root): bool {
            return $f !== '' && is_file($root . '/' . $f);
        }));
    }

    /** @var array<string, string> reviewed path exceptions: path => reason */
    private const PATH_EXCEPTIONS = [];

    /**
     * Path-shaped inline code spans of one markdown file, code fences stripped:
     * a token with a slash or a known file extension, no spaces, no scheme.
     *
     * @return list<string>
     */
    private function namedCodePaths(string $file): array
    {
        $text = $this->stripFences((string) file_get_contents(dirname(__DIR__, 2) . '/' . $file));
        preg_match_all('/`([^`\n]+)`/', $text, $m);

        $paths = [];
        foreach ($m[1] as $token) {
            $token = trim($token);
            if (!preg_match('#^\.?[\w.\-]+([\w.\-/]*/[\w.\-]+)*$#', $token)) {
                continue; // spaces, colons (commands), identifiers
            }
            $looksLikePath = str_contains($token, '/')
                || preg_match('/\.(md|php|json|ya?ml|js|css|txt|zip|sh)$/i', $token) === 1;
            if ($looksLikePath) {
                $paths[] = $token;
            }
        }

        return array_values(array_unique($paths));
    }

    /** Relative to docs/ (the index's own directory) or to the repository root. */
    private function resolvesFromDocsOrRoot(string $target): bool
    {
        $root = dirname(__DIR__, 2);

        return file_exists($root . '/docs/' . $target) || is_dir($root . '/docs/' . $target)
            || file_exists($root . '/' . $target) || is_dir($root . '/' . $target);
    }

    /** @return string[] repo-root-relative paths of the tracked markdown files that exist on disk */
    private function trackedMarkdownFiles(): array
    {
        $root = dirname(__DIR__, 2);
        $out = [];
        exec('git -C ' . escapeshellarg($root) . " ls-files '*.md' 2>/dev/null", $out);

        return array_values(array_filter(array_map('trim', $out), static function (string $f) use ($root): bool {
            return $f !== '' && is_file($root . '/' . $f);
        }));
    }

    /**
     * The relative, in-tree link targets of one file: code blocks and code spans
     * stripped, external / anchor / protocol-relative targets dropped, query and
     * fragment trimmed off.
     *
     * @return string[]
     */
    private function relativeLinkTargets(string $file): array
    {
        $text = $this->stripCode((string) file_get_contents(dirname(__DIR__, 2) . '/' . $file));

        preg_match_all('/!?\[[^\]]*\]\(([^)]+)\)/', $text, $m);
        $targets = [];
        foreach ($m[1] as $raw) {
            $t = trim($raw, " <>");
            if ($t === '' || $this->isExternal($t) || str_starts_with($t, '#')) {
                continue;
            }
            $t = (string) preg_replace('/[?#].*$/', '', $t);
            if ($t !== '') {
                $targets[] = $t;
            }
        }

        return $targets;
    }

    private function stripCode(string $text): string
    {
        return (string) preg_replace('/`[^`]+`/', '', $this->stripFences($text));
    }

    /** Drop fenced blocks only — inline code spans survive (they are what
     *  the docs index uses to NAME a path; QUALITY-77). */
    private function stripFences(string $text): string
    {
        $out = [];
        $inFence = false;
        foreach (explode("\n", $text) as $line) {
            if (preg_match('/^(```|~~~)/', $line) === 1) {
                $inFence = !$inFence;
                continue;
            }
            if (!$inFence) {
                $out[] = $line;
            }
        }

        return implode("\n", $out);
    }

    private function isExternal(string $target): bool
    {
        return preg_match('#^[a-z][a-z0-9+.-]*:#i', $target) === 1 || str_starts_with($target, '//');
    }

    private function isResolved(string $file, string $target): bool
    {
        $root = dirname(__DIR__, 2);
        $dir = dirname($file);
        $path = $dir === '.' ? $target : $dir . '/' . $target;

        return file_exists($root . '/' . $path) || is_dir($root . '/' . $path);
    }

    private function isExceptioned(string $file, string $target): bool
    {
        return isset(self::EXCEPTIONS[$file][$target]);
    }
}
