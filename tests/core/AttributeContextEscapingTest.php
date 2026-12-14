<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * An attribute is a place where a value becomes markup, so it gets the sink too.
 *
 * Decision 0045 (QUALITY-33) gave HTML escaping one sink — `gestalt\Html::e()`, spelled
 * `e()` in templates — and one dialect: PHP's own default written out. That row measured
 * 213 `htmlspecialchars()` calls in 28 files and five dialects, and it converted the calls
 * that existed. What it could not see is output that is **never** escaped: a template that
 * echoes a value straight into `attr="<?= … ?>"` has no call to convert, so a call-site scan
 * reports clean while the attribute is open.
 *
 * Measured 2026-12-10 over every PHP file under `site/` — 101 echoes inside quoted
 * attributes:
 *
 *     28  escaped (e( / Html::e()
 *     23  developer literals: url('/'), url('panel/'), Locale::urlFor('/about')
 *      9  content-derived — 8 of them `url($x->get('image'))` in an <img src>, where the
 *          field's value **is** the attribute; the ninth (`product.php [class]`) only
 *          *decides* between two constant class names, so the rule below does not count it
 *     41  everything else: __('…') UI strings, locale codes, `$collection->url()`,
 *          site-config text, class modifiers
 *
 * The eight `src="<?= url($entry->get('image')) ?>"` sites are the finding: `url()` is
 * `BASE_URL . '/' . ltrim($path, '/')` (core/helpers.php:47) — it encodes nothing — and the
 * argument is a **content field**, so a quote in an editor-entered image path closes the
 * attribute and everything after it is markup. AGENTS.md's first rule is "never trust
 * input"; this row closes the eight measured sites and refuses a ninth.
 *
 * The rule is two-shaped, because the two classes of site are not the same question:
 *
 *  1. **A content-derived value in an attribute goes through the sink. Always.** No
 *     baseline, no allow-list: `url(…->get(…))` / `…->field(…)` inside a quoted attribute
 *     must be `e(url(…))`. Red first: eight failures on the shipped tree.
 *  2. **Everything else that is not escaped and not a literal is recorded, and the record
 *     only shrinks** — `tests/baselines/attribute-context-echoes.txt`. A new site fails
 *     naming the line to add; a recorded site that is gone, or that has come to the sink,
 *     fails as stale. That is the ratchet shape every other debt list here uses
 *     (`file-length.txt`, `js-code-length.txt`, `phpstan-baseline.neon`), and the reason
 *     for the baseline rather than a blanket rule: `__('pagination-older')` and `$locale`
 *     are not the same question as an editor's image path, and a gate that cannot tell them
 *     apart gets turned off.
 *
 * The scan reads attributes as written (`attr="…"` or `attr='…'`, value on one line —
 * measured: no attribute value in `site/` spans a line, so a per-line scan loses nothing)
 * and classifies each `<?= … ?>` inside it. It is a scanner, not a parser, and its blind
 * spots are measured, not assumed:
 *
 *  - an echo whose *variable* was escaped somewhere else (`$fieldsJson = escapeHtml(…)`
 *    in the panel; `$description`, `$pageTitle` in head.php) looks unescaped here — those
 *    are recorded in the baseline with their reason rather than guessed at;
 *  - an echo the scan cannot attach to an attribute **name** is invisible. Measured by
 *    planting one badly: an insertion inside an existing attribute value produced
 *    `src="<?= e(…) ?> data-avatar="<?= url(…) ?>""`, the scanner read `src` as ending at
 *    the next quote and never saw the second echo, and the suite stayed green. A
 *    well-formed planting (`… ?>" data-avatar="<?= url($member->get('avatar')) ?>">`) is
 *    caught, naming `team.php [data-avatar]` — that is the mutation the test carries.
 *    Malformed markup is the browser's problem, but a gate that cannot see it must say so.
 */
final class AttributeContextEscapingTest extends TestCase
{
    private const BASELINE = BASE_PATH . '/tests/baselines/attribute-context-echoes.txt';

    /**
     * Every `<?= … ?>` inside a quoted attribute of every template, snippet and component.
     *
     * @return list<array{file: string, attr: string, body: string}>
     */
    private function echoes(): array
    {
        $found = [];
        // DES-06: presentation moved — the scan follows the files. site/ is
        // the override door, and every package's templates/ and components/
        // directories are presentation surfaces of the same question.
        $roots = [BASE_PATH . '/site'];
        foreach (glob(BASE_PATH . '/extensions/*/{templates,components}', GLOB_BRACE) ?: [] as $dir) {
            $roots[] = $dir;
        }
        $files = [];
        foreach ($roots as $root) {
            $nodes = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($nodes as $node) {
                if ($node->isFile() && $node->getExtension() === 'php') {
                    $files[] = $node->getPathname();
                }
            }
        }
        $files = array_values(array_unique($files));

        foreach ($files as $file) {
            $relative = substr($file, strlen(BASE_PATH) + 1);
            foreach (explode("\n", (string) file_get_contents($file)) as $line) {
                if (!preg_match_all('/([a-zA-Z-]+)\s*=\s*("|\')(.*?)\2/', $line, $attrs, PREG_SET_ORDER)) {
                    continue;
                }
                foreach ($attrs as $attr) {
                    if (!str_contains($attr[3], '<?=')) {
                        continue;
                    }
                    if (preg_match_all('/<\?=\s*(.*?)\s*\?>/', $attr[3], $echoes, PREG_SET_ORDER)) {
                        foreach ($echoes as $echo) {
                            $found[] = ['file' => $relative, 'attr' => $attr[1], 'body' => $echo[1]];
                        }
                    }
                }
            }
        }

        return $found;
    }

    private function isEscaped(string $body): bool
    {
        return preg_match('/^(Html::)?e\s*\(/', $body) === 1;
    }

    /** A value the developer wrote here: `url('/panel/')`, `Locale::urlFor('/about')`, `'…'`. */
    private function isLiteral(string $body): bool
    {
        // Strip the wrappers, then require the remainder to be one quoted string and
        // nothing else — a concatenation (`url('/' . $altLocale . $relativePath)`) is
        // NOT a literal, however it starts, and that is the whole point of the check.
        $inner = preg_replace('/^url\(\s*/', '', $body);
        $inner = preg_replace('/^(?:gestalt\\\\)?Locale::urlFor\(\s*/', '', (string) $inner);

        return preg_match("/^['\"][^'\"]*['\"]\)*$/", (string) $inner) === 1;
    }

    /**
     * A value that came from content and is **emitted**: an entry/item field written
     * straight into the attribute. A getter that only *decides* is not one —
     * `<?= $entry->get('inStock') === 'true' ? 'a' : 'b' ?>` emits a constant string,
     * measured on the shipped tree (product.php [class]) — so a getter followed by a
     * comparison or a ternary's `?` is removed before the check.
     */
    private function isContentDerived(string $body): bool
    {
        $deciding = preg_replace(
            '/->(?:get|field)\s*\([^()]*\)\s*(?:===|!==|==|!=|>=|<=|>|<|\?)\s*/',
            '',
            $body
        );

        return preg_match('/->(?:get|field)\s*\(/', (string) $deciding) === 1;
    }

    public function testAContentDerivedValueInAnAttributeGoesThroughTheSink(): void
    {
        $open = [];
        foreach ($this->echoes() as $echo) {
            if ($this->isEscaped($echo['body']) || !$this->isContentDerived($echo['body'])) {
                continue;
            }
            $open[] = sprintf(
                '%s [%s] <?= %s ?>',
                $echo['file'],
                $echo['attr'],
                $echo['body']
            );
        }

        $this->assertSame(
            [],
            $open,
            "a content field inside a quoted attribute reaches the page unescaped — url() encodes\n"
                . "nothing (core/helpers.php:47) and a quote in an editor-entered value closes the\n"
                . "attribute. Wrap it in the sink: <?= e(url(…)) ?> (Decision 0045).\n"
                . implode("\n", $open)
        );
    }

    public function testEveryOtherUnescapedEchoIsRecordedAndTheRecordOnlyShrinks(): void
    {
        $unrecorded = [];
        $seen = [];
        foreach ($this->echoes() as $echo) {
            if ($this->isEscaped($echo['body']) || $this->isLiteral($echo['body']) || $this->isContentDerived($echo['body'])) {
                continue;
            }
            $key = sprintf('%s [%s] %s', $echo['file'], $echo['attr'], $echo['body']);
            $seen[$key] = ($seen[$key] ?? 0) + 1;
        }

        $listed = $this->baseline();
        foreach ($seen as $key => $count) {
            if (($listed[$key] ?? 0) !== $count) {
                $unrecorded[] = sprintf(
                    '%s — measured %d×, recorded %d×',
                    $key,
                    $count,
                    $listed[$key] ?? 0
                );
            }
        }
        foreach ($listed as $key => $count) {
            if (!isset($seen[$key])) {
                $unrecorded[] = sprintf('%s — recorded, no longer measured: delete the line', $key);
            }
        }

        $this->assertSame(
            [],
            $unrecorded,
            "tests/baselines/attribute-context-echoes.txt is a debt list: it may only shrink. A new\n"
                . "unescaped echo in an attribute is either wrapped in the sink or recorded with the\n"
                . "reason it is acceptable; a recorded one that is gone or escaped is deleted in the\n"
                . "same commit.\n"
                . implode("\n", $unrecorded)
        );
    }

    public function testTheBaselineIsNotEmptyAndEveryLineIsWellFormed(): void
    {
        $this->assertFileExists(self::BASELINE, 'the attribute-context debt list must exist');
        $lines = array_values(array_filter(
            array_map('trim', explode("\n", (string) file_get_contents(self::BASELINE))),
            static fn (string $line): bool => $line !== '' && !str_starts_with($line, '#')
        ));
        $this->assertNotSame([], $lines, 'an empty baseline passes vacuously — the tree has 41 such sites');

        $malformed = array_values(array_filter(
            $lines,
            static fn (string $line): bool => preg_match('/^.+ \[[a-zA-Z-]+\] .+$/', $line) !== 1
        ));
        $this->assertSame(
            [],
            $malformed,
            "a baseline line is `path [attr] <?= body ?>` — the shape the test compares.\n"
                . implode("\n", $malformed)
        );
    }

    /**
     * @return array<string, int> recorded key => times recorded
     */
    private function baseline(): array
    {
        $counts = [];
        foreach (explode("\n", (string) file_get_contents(self::BASELINE)) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $counts[$line] = ($counts[$line] ?? 0) + 1;
        }

        return $counts;
    }
}
