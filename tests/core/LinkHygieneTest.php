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

    /**
     * Reviewed citation exceptions: file => [ decision number => reason ].
     * The gate scans decision records too (QUALITY-91) — records are
     * immutable, so a citation a record cannot repair is named here instead.
     * Every entry is proven live by testEveryCitationExceptionStillFires —
     * the list only shrinks.
     *
     * @var array<string, array<string, string>>
     */
    private const CITATION_EXCEPTIONS = [
        '.agents/decisions/0041-published-mirror-is-never-attached.md' => [
            '0029' =>
                'immutable record: the citation sits in the record\'s own history prose and the '
                . 'linked record is a superseded slug (see EXCEPTIONS for the link shape) — named, '
                . 'not repaired',
        ],
        '.agents/decisions/0054-skill-ids-carry-the-product-name.md' => [
            '0028' =>
                'immutable record: the citation carries its own inline mitigation ("studio workshop '
                . 'record, not shipped here") — the reader is told the record is not here',
        ],
        '.agents/decisions/0069-password-rotation-kills-stale-credentials.md' => [
            '0016' =>
                'immutable record: the citation names the content-identity rule\'s record by number; '
                . 'the rule\'s substance is stated in the record itself — named, not repaired',
        ],
        '.agents/decisions/0079-design-skill-names-only-verified-sources-tool-detail-splits-per-tool.md' => [
            '0028' =>
                'immutable record: the record quotes the workshop record\'s own note ("record not '
                . 'shipped here") — the citation is the quote, mitigated inline',
        ],
        'changelog.md' => [
            '0027' =>
                'rides the 0.1.0 release notes: [Unreleased] is the file\'s only section and the '
                . 'release script reads it as the notes body — fix-or-accept is the release act\'s '
                . 'decision (recorded on the ops checklist 2026-12-16), not this gate\'s. The '
                . 'exception names this site; any other file, or any other number here, trips the gate.',
            '0028' => 'the same release-notes site as 0027 — one line, two numbers.',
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
     * `decisions/` path comments of the same shape, neither visible to the
     * link scan. The rule (recorded in this tree's own Decision 0079): a public
     * file cites a decision number only when this tree carries the record.
     * The fix is the form 0079 names: state the substance inline, no number.
     *
     * The gate's surface is the rule's whole surface (QUALITY-91, issue
     * #504): case-insensitive; the plural/list arm reads a decision word
     * followed by a number list ("Decisions 00NN/00NN", "Decisions 00NN and
     * 00NN") as citations of every number in the run;
     * the scan list carries every tracked text shape that can hold a
     * citation; and decision records are no longer exempt wholesale — their
     * numbered links are gated by the markdown scan, but their PROSE
     * citations are not links, and the exemption hid them (measured: four
     * record sites). Records are immutable, so what they cite is named in
     * CITATION_EXCEPTIONS with a reason — the list only shrinks, and
     * testEveryCitationExceptionStillFires keeps it honest.
     *
     * No bare-parenthesized arm is measured in: a bare "(00NN)" is
     * indistinguishable from a version, a count or a port, and a false
     * positive would fall on every such number. The two measured bare sites
     * (QUALITY-91's residual set) were swept by hand instead.
     */
    public function testEveryDecisionNumberCitationResolvesInThisTree(): void
    {
        $root = dirname(__DIR__, 2);
        $unresolved = [];
        foreach ($this->trackedTextFiles() as $file) {
            $text = (string) file_get_contents($root . '/' . $file);
            $unresolved = array_merge($unresolved, $this->unresolvedDecisionCitations($file, $text));
        }

        $this->assertSame(
            [],
            array_values(array_unique($unresolved)),
            'A tracked file cites a decision number this tree does not carry. State the substance '
            . 'inline without the number (the published rule for the public tree), or curate the '
            . 'record into .agents/decisions/. Records are immutable: name the site in '
            . 'CITATION_EXCEPTIONS with a reason.'
        );
    }

    /**
     * A citation exception is honest only while the site it excuses is still
     * there: the number still cited in the named file, and still not carried
     * by the tree. A curated record or a repaired citation makes the entry a
     * hole that stopped being reviewed — the same discipline as the link
     * exceptions above, and the list only shrinks.
     */
    public function testEveryCitationExceptionStillFires(): void
    {
        $root = dirname(__DIR__, 2);
        $stale = [];
        foreach (self::CITATION_EXCEPTIONS as $file => $numbers) {
            $full = $root . '/' . $file;
            $text = is_file($full) ? (string) file_get_contents($full) : '';
            $cited = $this->citedDecisionNumbers($text);
            foreach (array_keys($numbers) as $number) {
                $carried = glob($root . '/.agents/decisions/' . $number . '-*.md') !== [];
                if (!in_array($number, $cited, true) || $carried) {
                    $stale[] = "{$file} -> {$number}";
                }
            }
        }

        $this->assertSame(
            [],
            $stale,
            'Dead citation exceptions are holes that stopped being reviewed: the number no longer '
            . 'occurs as a citation in the named file, or the record is now carried — remove the entry.'
        );
    }

    public function testTrackedTextScanIncludesExtensionlessFilesAndItsOwnSource(): void
    {
        $files = $this->trackedTextFiles();

        $this->assertContains('.htaccess', $files);
        $this->assertContains('tests/core/LinkHygieneTest.php', $files);
    }

    public function testDecisionCitationScanReadsWrappedCommentForms(): void
    {
        $number = '00' . '00';
        $findings = $this->unresolvedDecisionCitations(
            'fixture.php',
            "/**\n * Decision\n * " . $number . " §2\n */"
        );

        $this->assertSame(['fixture.php cites ' . $number], $findings);
    }

    public function testPointerScanCoversExtensionlessFilesAndItsOwnSource(): void
    {
        $citation = '.' . 'agents/not-carried';

        $this->assertSame(
            ['.htaccess cites ' . $citation . ' (no such directory here)'],
            $this->unresolvedPointerCitations('.htaccess', $citation)
        );
        $this->assertSame(
            ['tests/core/LinkHygieneTest.php cites ' . $citation . ' (no such directory here)'],
            $this->unresolvedPointerCitations('tests/core/LinkHygieneTest.php', $citation)
        );
    }

    /** @var array<string, array<string, string>> reviewed pointer exceptions: file => {citation => reason} */
    private const POINTER_EXCEPTIONS = [
        'cli/commands/docs-command.php' => [
            '.agents/docs' => 'the site DISCUSSES the private-zone path as the docs command\'s '
                . 'default output shape — a mention of the subject, not an in-tree pointer',
        ],
        'tests/core/cli/DocsCommandTest.php' => [
            '.agents/docs' => 'the pin DISCUSSES the default output path the command names — '
                . 'a mention of the subject, not an in-tree pointer',
        ],
        'tests/core/LinkHygieneTest.php' => [
            '.agents/docs' => 'the gate\'s own exception table names the reviewed path; the '
                . 'liveness pin keeps this entry honest while the source itself is scanned',
        ],
    ];

    /**
     * QUALITY-98 (issue #562, campaign DOC-FS-4/ONB-FS-6): a backtick-shaped
     * `.agents/<dir>/…` citation in a tracked file is a pointer — and the
     * campaign measured the class re-growing after QUALITY-88's sweep missed
     * it (61 sites outside `.agents/` plus 42 inside the curated records, all
     * citing directories this tree does not carry). `.agents/README.md` rule 1
     * already forbids naming internal-only files as link targets; this is the
     * gate that keeps that rule true. A cited directory must exist at the
     * tree root, and a cited file name must resolve inside it. State the
     * substance in place instead ("the architecture assessment of 2026-12-05,
     * carried in the ops zone") — the pointer's payload survives, the dead
     * path does not.
     */
    public function testEveryAgentsPointerCitationResolvesInThisTree(): void
    {
        $root = dirname(__DIR__, 2);
        $unresolved = [];
        foreach ($this->trackedTextFiles() as $file) {
            $text = (string) file_get_contents($root . '/' . $file);
            $unresolved = array_merge($unresolved, $this->unresolvedPointerCitations($file, $text));
        }

        $this->assertSame(
            [],
            array_values(array_unique($unresolved)),
            'A tracked file points at a .agents/ path this tree does not carry. Paraphrase the '
            . 'substance where the pointer stands; name a reviewing exception in POINTER_EXCEPTIONS '
            . "only where the line DISCUSSES the path as its subject.\n"
            . implode("\n", array_values(array_unique($unresolved)))
        );
    }

    /**
     * Pointer exceptions live only while their site still discusses the path:
     * the exact citation must still occur in the named file, and the file must
     * still NOT resolve. A swept or carried site turns the exception into a
     * hole that stopped being reviewed — same discipline as the citation
     * exceptions, and the list only shrinks.
     */
    public function testEveryPointerExceptionStillFires(): void
    {
        $root = dirname(__DIR__, 2);
        $dir = 'agents';
        $stale = [];
        foreach (self::POINTER_EXCEPTIONS as $file => $citations) {
            $text = is_file($root . '/' . $file) ? (string) file_get_contents($root . '/' . $file) : '';
            foreach (array_keys($citations) as $citation) {
                $dirName = explode('/', trim($citation, '.'))[1] ?? '';
                $stillCited = str_contains($text, $citation);
                $resolves = $dirName !== '' && is_dir($root . '/.' . $dir . '/' . $dirName);
                if (!$stillCited || $resolves) {
                    $stale[] = "{$file} -> {$citation}";
                }
            }
        }

        $this->assertSame(
            [],
            $stale,
            "Dead pointer exceptions are holes that stopped being reviewed: the citation no longer "
            . "occurs in the named file, or the path now resolves — remove the entry."
        );
    }

    /** Split a citation match — a single number or a list run — into its numbers. */
    private function numbersIn(string $match): array
    {
        preg_match_all('/00\d{2}/', $match, $m);

        return $m[0];
    }

    /** @return list<string> */
    private function uniqueMatches(string $pattern, string $text): array
    {
        preg_match_all($pattern, $text, $m);

        return array_values(array_unique($m[1]));
    }

    /** @return list<string> citation match bodies, including every number in a list run */
    private function citationMatches(string $text): array
    {
        $words = 'Decision'; // split so this file's own source is not a citation
        $path = 'decisions';
        $citation = '/\b' . $words . 's?\b\s*((?:00\d{2})(?:\s*(?:,|\/|\band\b)\s*00\d{2})*)\b/i';
        $pointer = '#\.' . 'agents/' . $path . '/(00\d{2})#';
        $text = $this->normalizeCitationText($text);

        return array_merge($this->uniqueMatches($citation, $text), $this->uniqueMatches($pointer, $text));
    }

    /** Remove line-leading comment markers so a wrapped citation remains one citation. */
    private function normalizeCitationText(string $text): string
    {
        return (string) preg_replace('~^[ \t]*(?://|#|\*|\/\*+)[ \t]?~m', '', $text);
    }

    /** @return list<string> unresolved citation descriptions for one tracked file */
    private function unresolvedDecisionCitations(string $file, string $text): array
    {
        $root = dirname(__DIR__, 2);
        $unresolved = [];
        foreach ($this->citationMatches($text) as $match) {
            foreach ($this->numbersIn($match) as $number) {
                $glob = glob($root . '/.agents/decisions/' . $number . '-*.md');
                if (($glob === [] || $glob === false) && !isset(self::CITATION_EXCEPTIONS[$file][$number])) {
                    $unresolved[] = "{$file} cites {$number}";
                }
            }
        }

        return array_values(array_unique($unresolved));
    }

    /** @return list<string> decision numbers cited by one text body */
    private function citedDecisionNumbers(string $text): array
    {
        $numbers = [];
        foreach ($this->citationMatches($text) as $match) {
            $numbers = array_merge($numbers, $this->numbersIn($match));
        }

        return array_values(array_unique($numbers));
    }

    /** @return list<string> unresolved pointer descriptions for one tracked file */
    private function unresolvedPointerCitations(string $file, string $text): array
    {
        $root = dirname(__DIR__, 2);
        $dir = 'agents';
        $pattern = '#\.' . $dir . '/([a-z][a-z-]*)(?:/([\w.\-]+))?#';
        $unresolved = [];
        if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER) === false) {
            return [];
        }

        foreach ($matches as $set) {
            [$citation, $dirName] = [$set[0], $set[1]];
            $sub = $set[2] ?? '';
            if (isset(self::POINTER_EXCEPTIONS[$file][$citation])) {
                continue;
            }
            if (!is_dir($root . '/.' . $dir . '/' . $dirName)) {
                $unresolved[] = "{$file} cites {$citation} (no such directory here)";
                continue;
            }
            if ($sub === '') {
                continue;
            }
            if (preg_match('/^\d{4}$/', $sub) === 1) {
                $glob = glob($root . '/.' . $dir . '/' . $dirName . '/' . $sub . '-*.md');
                if ($glob === [] || $glob === false) {
                    $unresolved[] = "{$file} cites {$citation} (no such record here)";
                }
                continue;
            }
            if (!is_file($root . '/.' . $dir . '/' . $dirName . '/' . $sub)
                && !is_dir($root . '/.' . $dir . '/' . $dirName . '/' . $sub)) {
                $unresolved[] = "{$file} cites {$citation} (no such file here)";
            }
        }

        return array_values(array_unique($unresolved));
    }

    /**
     * Every tracked UTF-8 text file, including extensionless files and this gate's
     * own source. Binary and non-UTF-8 files are not prose carriers.
     *
     * @return list<string>
     */
    private function trackedTextFiles(): array
    {
        $root = dirname(__DIR__, 2);
        $listing = shell_exec('git -C ' . escapeshellarg($root) . ' ls-files -z 2>/dev/null');
        $paths = array_values(array_filter(explode("\0", (string) $listing), static fn (string $file): bool => $file !== ''));
        $out = [];
        foreach ($paths as $file) {
            $path = $root . '/' . $file;
            if (!is_file($path)) {
                continue;
            }
            $text = file_get_contents($path);
            if ($text === false || str_contains($text, "\0") || preg_match('//u', $text) !== 1) {
                continue;
            }
            $out[] = $file;
        }

        return $out;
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
