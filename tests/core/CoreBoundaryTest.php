<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The three-layer boundary of decision 0031 § 2/§ 7 as a test, not a rule —
 * PILLAR-05.
 *
 * Why this file exists: `.agents/rules/core-separation.md` says the Core must
 * not know a layer package by name. Rule files are advisory — read by an agent
 * that happens to read them — and every violation since has been found by a
 * human or an audit, never by CI (the board row's own words). `ExtensionBoundaryTest`
 * already guards the string level for extensions (slug literals, `{slug}_*`
 * function namespaces); this test generalises it to all three layers at the
 * TOKEN level, which is the level a rename or a move cannot sneak past:
 *
 *   1. Core references no class defined under `modules/` or `extensions/`
 *      (decision 0031 § 2: Core knows the shape, never a package by name).
 *      Scanned with `token_get_all()`, resolving `use` aliases, the current
 *      namespace and qualified names — a string scan would miss exactly the
 *      alias pattern `api/bootstrap.php` uses and produce false confidence.
 *   2. Core names no layer package by PATH (`modules/<slug>/…`,
 *      `extensions/<slug>/…` in a string literal), and names no layer class by
 *      its fully-qualified name as a string (`class_exists()`-style references
 *      the token scan cannot resolve).
 *   3. No module references another module.
 *   4. An extension reaches into no module's internals (decision 0031 § 2).
 *   5. Hook discipline: every hook string used in `modules/`/`extensions/`
 *      resolves to a `HookNames` constant value or is registered by the
 *      extension that defines it (its manifest `hooks` key). An unregistered
 *      hook string is how an extension becomes an invisible coupling — measured
 *      2026-12-05: `hello-world` listened for `page.rendered`, a string no
 *      dispatch point ever carried (fixed in this branch, its 1.2.0).
 *   6. An extension defines no domain: no blueprint (`_config.yml`), no
 *      content tree, no `module.json` (decision 0031 § 2: the manifest present
 *      decides the layer, § 4: the runtime refuses the swap).
 *   7. `api/` reaches no package-owned class outside the recorded alias seam
 *      (ARCH-09, decision 0038): the seam is `tests/baselines/api-alias-seam.txt`
 *      — the 46 names `api/bootstrap.php` re-aliases into the global namespace —
 *      parsed from the code, pinned by `ApiAliasSeamTest`, and may only shrink.
 *
 * The allow-list with an expiry (`KNOWN_VIOLATIONS`): the current tree is
 * measured clean for rules 1–4 and 6 at the token level (2026-12-05, this
 * commit). PILLAR-04 moves the content domain out of Core — every Core file
 * that keeps referencing a moved class then lands here as an entry naming the
 * task that removes it. The list must SHRINK: a new violation fails the
 * `outside` test, and a fixed one that nobody removed from the list fails the
 * `stale` test, so "temporarily" cannot become permanent. Both directions are
 * proven with synthetic data (`testTheAllowListDiffBitesInBothDirections`)
 * because an empty allow-list proves nothing on its own.
 *
 * Rules WITHOUT assertions, with the reason (board DoD):
 *   - "New features are built only by adding files under `modules/` or
 *     `extensions/`" (§ 7) — a process rule about where a change is authored;
 *     no artifact in the tree distinguishes it from a core change.
 *   - "A core change requires an explicit core PR" (§ 7) — enforced by review
 *     and branch protection, invisible to a test run.
 *   - Bare-word slug strings in Core (e.g. `'content'` as a field type) are
 *     NOT rule 2's target: a common word is not a package name, and flagging
 *     it would bury the real signal. Path-prefixed strings and class
 *     references are the precise signal; `ExtensionBoundaryTest` covers bare
 *     extension slugs at the string level with its measured exception.
 *
 * Scanner limits, named so they are decisions and not surprises:
 *   - dynamic class names (`new $cls`, `class_exists($var)`) and hook strings
 *     in interpolated/heredoc text are not token-visible;
 *   - a hook string carried in a data structure other than an `Events::` call
 *     argument (`hello-world` 1.1.0 kept a copy in `$listeners[]`) is only
 *     seen where it is registered;
 *   - group `use` statements (`use a\{B, C};`) do not occur in this tree
 *     (measured 2026-12-05) and are not parsed.
 */
final class CoreBoundaryTest extends TestCase
{
    /**
     * Known violations, each naming the task that removes it. Measured
     * non-empty at PILLAR-04 slice 1 (2026-12-06): the content bundle moved to
     * `modules/content/`, and the eight Core wiring references below kept
     * naming moved classes — wiring references are what this list is for
     * during the move (.agents/notes/pillar-04-core-classification.md: they
     * "shrink as the bundle move names them in the allow-list"). The list must
     * SHRINK: a fixed violation that stays listed fails the stale test.
     *
     * Re-pointed 2026-12-06: the decoupling is its own board row, PILLAR-08 —
     * every entry carried `removedBy: PILLAR-08`, and the row file is what
     * testAllowListEntriesNameTheirRemovingTask's expiry glob resolved
     * (.agents/tasks/pillars/PILLAR-08-wiring-decoupling.md).
     *
     * Emptied 2026-12-06 by PILLAR-08: Group A removed the dead events
     * wiring (PR #50), Group B the four router references and Group C the
     * three renderer references — the content-provider contract resolved
     * through ModuleRegistry (owner decision 2026-12-06). The empty list is
     * a measured state, not an abandoned one: the mechanism stays proven by
     * testTheAllowListDiffBitesInBothDirections (synthetic data), which is
     * exactly why an empty list here is safe.
     *
     * Shape: '<violation key>' => ['removedBy' => '<board row id>', 'why' => string].
     * A violation key is exactly what the rule tests print (e.g.
     * 'core/x.php -> gestalt\Y (module:content)'), stable across line shifts —
     * file and referenced name, never a line number.
     *
     * @var array<string, array{removedBy: string, why: string}>
     */
    /**
     * Debt the rules currently tolerate, each key a collector string verbatim.
     * The diff test refuses new violations AND stale entries, so this list is
     * a ratchet, not a parking lot.
     *
     * The seven below are rule 7 (ARCH-09, decision 0038): direct `api/`
     * references to package classes measured the day the gate went up. None
     * can move through the alias seam — these classes were never aliased —
     * so each disappears when the endpoint next touches the class through a
     * provider surface. Removing an endpoint's `use` line clears the entry
     * automatically; nobody has to remember the list.
     */
    private const KNOWN_VIOLATIONS = [
        'api/activity/index.php -> gestalt\ActivityFeed (module:content) outside the alias seam' => ['removedBy' => 'ARCH-11', 'why' => 'direct import measured when rule 7 went up (ARCH-09); PILLAR-07 wave 3 delegation class, never aliased — remove when the endpoint is next touched'],
        'api/blueprints/update.php -> gestalt\BlueprintFields (module:content) outside the alias seam' => ['removedBy' => 'ARCH-11', 'why' => 'direct import measured when rule 7 went up (ARCH-09); PILLAR-07 wave 3 delegation class, never aliased — remove when the endpoint is next touched'],
        'api/collections/update.php -> gestalt\CollectionConfig (module:content) outside the alias seam' => ['removedBy' => 'ARCH-11', 'why' => 'direct import measured when rule 7 went up (ARCH-09); PILLAR-07 wave 3 delegation class, never aliased — remove when the endpoint is next touched'],
        'api/components/index.php -> gestalt\ComponentList (module:content) outside the alias seam' => ['removedBy' => 'ARCH-11', 'why' => 'direct import measured when rule 7 went up (ARCH-09); PILLAR-07 wave 3 delegation class, never aliased — remove when the endpoint is next touched'],
        'api/entries/index.php -> gestalt\QueryParser (module:content) outside the alias seam' => ['removedBy' => 'ARCH-11', 'why' => 'direct import measured when rule 7 went up (ARCH-09); collection query parsing used straight from the endpoint — remove when the endpoint is next touched'],
        'api/pages/blueprint.php -> gestalt\PageBlueprint (module:content) outside the alias seam' => ['removedBy' => 'ARCH-11', 'why' => 'direct import measured when rule 7 went up (ARCH-09); PILLAR-07 wave 3 delegation class, never aliased — remove when the endpoint is next touched'],
        'api/search.php -> gestalt\QueryParser (module:content) outside the alias seam' => ['removedBy' => 'ARCH-11', 'why' => 'direct import measured when rule 7 went up (ARCH-09); collection query parsing used straight from the endpoint — remove when the endpoint is next touched'],
    ];

    /** `Events::` methods whose first argument is an event/hook name. */
    private const HOOK_CARRYING_METHODS = [
        'on', 'listen', 'before', 'after', 'filter', 'dispatch',
        'filterApply', 'filterChain', 'once', 'removeListener', 'getListeners',
    ];

    // ==================================================================
    // Infrastructure: tracked files, class index, token walking
    // ==================================================================

    private static function repoRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * Tracked PHP files under a root prefix, exactly as CI sees them.
     *
     * @return list<string> repo-relative paths
     */
    private static function trackedPhp(string $prefix): array
    {
        $out = [];
        $exit = 0;
        exec(
            'git -C ' . escapeshellarg(self::repoRoot()) . ' ls-files -- '
                . escapeshellarg($prefix . '*') . ' 2>/dev/null',
            $out,
            $exit
        );
        if ($exit !== 0) {
            self::fail('git cannot list tracked PHP files under ' . $prefix);
        }

        return array_values(array_filter(
            array_map('trim', $out),
            static fn (string $p): bool => str_ends_with($p, '.php')
        ));
    }

    /**
     * The layer packages that exist right now — discovered, so a new package
     * is covered the day it lands with no test edit.
     *
     * @return array{modules: list<string>, extensions: list<string>}
     */
    private static function layerSlugs(): array
    {
        $root = self::repoRoot();

        return [
            'modules' => array_values(array_filter(
                array_map('basename', glob($root . '/modules/*', GLOB_ONLYDIR) ?: []),
                static fn (string $s): bool => is_file($root . '/modules/' . $s . '/module.json')
            )),
            'extensions' => array_values(array_filter(
                array_map('basename', glob($root . '/extensions/*', GLOB_ONLYDIR) ?: []),
                static fn (string $s): bool => is_file($root . '/extensions/' . $s . '/extension.json')
            )),
        ];
    }

    /**
     * Every class-like name declared under `modules/` or `extensions/`, mapped
     * to its layer — the target set of rules 1, 3, 4.
     *
     * @return array<string, array{file: string, layer: string, slug: string}> FQCN => identity
     */
    private static function layerClassIndex(): array
    {
        static $index = null;
        if ($index !== null) {
            return $index;
        }

        $index = [];
        foreach (['modules' => 'module', 'extensions' => 'extension'] as $dir => $layer) {
            foreach (self::trackedPhp($dir . '/') as $path) {
                $slug = explode('/', $path)[1] ?? '';
                foreach (self::declaredNames(self::tokenizeFile($path)) as $fqcn) {
                    $index[$fqcn] = ['file' => $path, 'layer' => $layer, 'slug' => $slug];
                }
            }
        }

        return $index;
    }

    /**
     * Tokens of a file with comments stripped — a name inside a comment is a
     * document, not a reference (the `hello-world` mention in
     * `core/extensions/extension.php` is a docblock example).
     *
     * @return list<array{int|null, string}>
     */
    private static function tokenizeFile(string $path): array
    {
        return self::tokenize((string) file_get_contents(self::repoRoot() . '/' . $path));
    }

    /** @return list<array{int|null, string}> */
    private static function tokenize(string $source): array
    {
        $out = [];
        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $out[] = [$token[0], $token[1]];

                continue;
            }
            $out[] = [null, $token];
        }

        return $out;
    }

    /**
     * Namespace and top-level `use` map of a token stream.
     *
     * The brace-depth guard matters: `use TraitName;` inside a class body is
     * a trait use, not an import, and mapping it would invent aliases.
     *
     * @param list<array{int|null, string}> $tokens
     * @return array{ns: string, uses: array<string, string>}
     */
    private static function fileContext(array $tokens): array
    {
        $ns = '';
        $uses = [];
        $depth = 0;
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            [, $text] = $tokens[$i];

            // Single-character tokens carry [null, char] — compare the text.
            if ($text === '{') {
                $depth++;

                continue;
            }
            if ($text === '}') {
                $depth--;

                continue;
            }

            [$id] = $tokens[$i];

            if ($id === T_NAMESPACE) {
                $ns = self::readName($tokens, $i + 1);

                continue;
            }

            if ($id === T_USE && $depth === 0) {
                // `use function …` / `use const …` import names too; the map
                // only resolves against the class index, so folding them in
                // cannot invent a class reference.
                $j = $i + 1;
                if (in_array($tokens[$j][0] ?? null, [T_FUNCTION, T_CONST], true)) {
                    $j++;
                }
                $target = self::readName($tokens, $j);
                if ($target !== '') {
                    $alias = self::readAlias($tokens, $j);
                    $uses[$alias ?? self::lastSegment($target)] = $target;
                }
                // Skip to the end of the statement so a trait `use` inside a
                // class body is never read as an import.
                for (; $i < $count; $i++) {
                    if (($tokens[$i][1] ?? '') === ';') {
                        break;
                    }
                }
            }
        }

        return ['ns' => $ns, 'uses' => $uses];
    }

    /** Reads a (possibly qualified) name starting at $i, skipping whitespace. */
    private static function readName(array $tokens, int $i): string
    {
        $name = '';
        $count = count($tokens);
        for (; $i < $count; $i++) {
            [$id, $text] = $tokens[$i];
            if ($id === T_WHITESPACE) {
                continue;
            }
            if (in_array($id, [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING], true)) {
                $name .= ltrim($text, '\\');

                continue;
            }
            if ($id === T_NS_SEPARATOR) {
                $name .= '\\';

                continue;
            }
            break;
        }

        return $name;
    }

    /** Reads the `as $alias` of a use statement, if any. */
    private static function readAlias(array $tokens, int $from): ?string
    {
        $count = count($tokens);
        for ($i = $from; $i < $count; $i++) {
            [$id, $text] = $tokens[$i];
            // ';' is a single-character token: [null, ';'] — compare the text.
            if ($text === ';' || $id === '{') {
                return null;
            }
            if ($id === T_AS) {
                return self::readName($tokens, $i + 1);
            }
        }

        return null;
    }

    private static function lastSegment(string $name): string
    {
        $pos = strrpos($name, '\\');

        return $pos === false ? $name : substr($name, $pos + 1);
    }

    /**
     * Every class-like name a token stream DECLARES (the index's target set).
     *
     * `Foo::class` tokenizes as T_STRING + T_DOUBLE_COLON + T_CLASS — the
     * double-colon guard is what keeps a class reference from reading as a
     * declaration. Anonymous classes carry no name token and are skipped.
     *
     * @param list<array{int|null, string}> $tokens
     * @return list<string> FQCNs
     */
    private static function declaredNames(array $tokens): array
    {
        $ctx = self::fileContext($tokens);
        $decls = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            [$id, $text] = $tokens[$i];
            if (!in_array($id, [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true)) {
                continue;
            }
            if (($tokens[$i - 1][0] ?? null) === T_DOUBLE_COLON) {
                continue; // `Foo::class`
            }
            $j = $i + 1;
            while (($tokens[$j][0] ?? null) === T_WHITESPACE) {
                $j++;
            }
            if (($tokens[$j][0] ?? null) !== T_STRING) {
                continue; // anonymous class: no name token follows
            }
            $short = $tokens[$j][1];
            $decls[] = $ctx['ns'] === '' ? $short : $ctx['ns'] . '\\' . $short;
        }

        return $decls;
    }

    /**
     * Candidate FQCNs a token stream REFERENCES, resolved through the file's
     * use map and namespace — the alias pattern included. Resolution is
     * deliberately a superset: callers filter candidates against the class
     * index, so an unresolvable name never becomes a violation.
     *
     * @param list<array{int|null, string}> $tokens
     * @return list<string>
     */
    private static function referencedNames(array $tokens): array
    {
        $ctx = self::fileContext($tokens);
        $refs = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            [$id, $text] = $tokens[$i];

            if ($id === T_NAME_FULLY_QUALIFIED) {
                $refs[] = ltrim($text, '\\');

                continue;
            }

            if ($id !== T_NAME_QUALIFIED && $id !== T_STRING) {
                continue;
            }

            $first = explode('\\', $text)[0];
            if (isset($ctx['uses'][$first])) {
                // Alias hit: the first segment is replaced by its target, the
                // rest of the qualified name carried along.
                $refs[] = $ctx['uses'][$first] . substr($text, strlen($first));
            }

            if ($ctx['ns'] !== '') {
                $refs[] = $ctx['ns'] . '\\' . $text;
            }
            $refs[] = $text;
        }

        return array_values(array_unique($refs));
    }

    /**
     * String literals of a token stream, quote-stripped.
     *
     * @param list<array{int|null, string}> $tokens
     * @return list<string>
     */
    private static function stringLiterals(array $tokens): array
    {
        $out = [];
        foreach ($tokens as [$id, $text]) {
            if ($id === T_CONSTANT_ENCAPSED_STRING) {
                $out[] = trim($text, "'\"");
            }
        }

        return $out;
    }

    // ==================================================================
    // Per-rule collectors — one key format everywhere, so the allow-list
    // and the rule tests read the same strings
    // ==================================================================

    /**
     * Rule 1: Core (and the front controller, its other consumer) references
     * a class defined under `modules/` or `extensions/`.
     *
     * @return list<string>
     */
    private static function collectCoreLayerClassReferences(): array
    {
        $index = self::layerClassIndex();
        $violations = [];

        foreach (self::coreFiles() as $path) {
            foreach (self::referencedNames(self::tokenizeFile($path)) as $fqcn) {
                if (isset($index[$fqcn])) {
                    $violations[] = sprintf(
                        '%s -> %s (%s:%s)',
                        $path,
                        $fqcn,
                        $index[$fqcn]['layer'],
                        $index[$fqcn]['slug']
                    );
                }
            }
        }

        return $violations;
    }

    /**
     * Rule 2a: Core names a layer class in a string literal (the `class_exists()`
     * shape the token resolution cannot see).
     *
     * @return list<string>
     */
    private static function collectCoreLayerClassStrings(): array
    {
        $index = self::layerClassIndex();
        $violations = [];

        foreach (self::coreFiles() as $path) {
            foreach (self::stringLiterals(self::tokenizeFile($path)) as $literal) {
                if (isset($index[ltrim($literal, '\\')])) {
                    $violations[] = sprintf(
                        '%s -> "%s" (%s:%s)',
                        $path,
                        $literal,
                        $index[ltrim($literal, '\\')]['layer'],
                        $index[ltrim($literal, '\\')]['slug']
                    );
                }
            }
        }

        return $violations;
    }

    /**
     * Rule 2b: Core names a layer package by path in a string literal. A bare
     * `modules/` or `extensions/` directory reference is the runtime's shape
     * knowledge and stays legal; a path naming a concrete package is not.
     *
     * @return list<string>
     */
    private static function collectCorePackagePaths(): array
    {
        $slugs = self::layerSlugs();
        $violations = [];

        foreach (self::coreFiles() as $path) {
            foreach (self::stringLiterals(self::tokenizeFile($path)) as $literal) {
                foreach ($slugs as $dir => $packageSlugs) {
                    foreach ($packageSlugs as $slug) {
                        if (preg_match('#^' . $dir . '/' . preg_quote($slug, '#') . '/#', $literal) === 1) {
                            $violations[] = sprintf('%s -> "%s"', $path, $literal);
                        }
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * Rule 3: a module references another module's classes.
     *
     * @return list<string>
     */
    private static function collectModuleToModule(): array
    {
        $index = self::layerClassIndex();
        $violations = [];

        foreach (self::layerSlugs()['modules'] as $module) {
            foreach (self::trackedPhp('modules/' . $module . '/') as $path) {
                foreach (self::referencedNames(self::tokenizeFile($path)) as $fqcn) {
                    if (($index[$fqcn]['layer'] ?? '') === 'module' && $index[$fqcn]['slug'] !== $module) {
                        $violations[] = sprintf('%s (%s) -> %s (%s)', $path, $module, $fqcn, $index[$fqcn]['slug']);
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * Rule 4: an extension reaches into a module's classes.
     *
     * @return list<string>
     */
    private static function collectExtensionToModule(): array
    {
        $index = self::layerClassIndex();
        $violations = [];

        foreach (self::layerSlugs()['extensions'] as $extension) {
            foreach (self::trackedPhp('extensions/' . $extension . '/') as $path) {
                foreach (self::referencedNames(self::tokenizeFile($path)) as $fqcn) {
                    if (($index[$fqcn]['layer'] ?? '') === 'module') {
                        $violations[] = sprintf('%s (%s) -> %s (%s)', $path, $extension, $fqcn, $index[$fqcn]['slug']);
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * Rule 6: a domain artefact under the wrong layer.
     *
     * @return list<string>
     */
    private static function collectDomainArtifacts(): array
    {
        $violations = [];

        foreach (self::trackedPhp('extensions/') as $path) {
            if (basename($path) === '_config.yml' || preg_match('#^extensions/[^/]+/content/#', $path) === 1) {
                $violations[] = $path . ' (domain artefact under extensions/)';
            }
            if (basename($path) === 'module.json') {
                $violations[] = $path . ' (kind mismatch: module manifest under extensions/)';
            }
        }
        foreach (self::trackedPhp('modules/') as $path) {
            if (basename($path) === 'extension.json') {
                $violations[] = $path . ' (kind mismatch: extension manifest under modules/)';
            }
        }

        return $violations;
    }

    /**
     * Rule 5 detail: every hook string used in `modules/`/`extensions/` must
     * resolve to a `HookNames` constant value or be registered by the
     * extension that defines it (manifest `hooks` key).
     *
     * Detection is call-argument based (`Events::` methods that carry an event
     * name) so permission strings like `Auth::requirePermission('file.edit')`
     * — same dotted shape, different job — stay out of the verdict.
     *
     * @return list<string>
     */
    private static function hookViolations(): array
    {
        $known = array_values(\gestalt\HookNames::all());
        $violations = [];
        $slugs = self::layerSlugs();

        foreach (['modules', 'extensions'] as $dir) {
            foreach ($slugs[$dir] as $slug) {
                // Decision 0037: BOTH layers contribute names through their
                // manifest `hooks` key — same key, same validator, same rule.
                $registered = self::manifestHookNames($dir, $slug);

                foreach (self::trackedPhp($dir . '/' . $slug . '/') as $path) {
                    foreach (self::hookStringsIn(self::tokenizeFile($path)) as $hook) {
                        if (!in_array($hook, $known, true) && !in_array($hook, $registered, true)) {
                            $violations[] = sprintf(
                                '%s (%s) -> hook "%s" unregistered',
                                $path,
                                $slug,
                                $hook
                            );
                        }
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * Rule 7: the alias seam (ARCH-09, decision 0038) — the class names
     * `api/bootstrap.php` re-aliases into the global namespace so the ~81
     * endpoints keep working without `use` statements. Parsed from the actual
     * code, not from a comment: the `$gestaltApiAliases` array AND every
     * literal `class_alias('gestalt\X', …)` call (`Config` is aliased outside
     * the array, at bootstrap:198 — a reader that only took the array would
     * silently drop it).
     *
     * @return list<string> Sorted short names.
     */
    /**
     * ARCH-11: the files under `api/` that actually mention a seam name.
     *
     * A name no endpoint mentions is a `class_alias()` call every request pays
     * for, a baseline line nobody can retire, and the reason the debt looked
     * stable: "46 names" mixed the ones endpoints call with the ones nothing
     * calls. So the seam may not only shrink — it may not keep dead weight
     * either.
     *
     * The scan is textual on purpose (a name mentioned only in a comment counts
     * as used): the mistake it can make is keeping an alias one change too
     * long, never deleting one that is live.
     *
     * @return list<string> absolute paths of the mentioning files, with
     *         `bootstrap.php` excluded — the seam's own declaration is not a
     *         use of the seam
     */
    public static function seamNameUses(string $name, ?string $root = null): array
    {
        $root ??= self::repoRoot() . '/api';

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!str_ends_with($file->getFilename(), '.php') || $file->getFilename() === 'bootstrap.php') {
                continue;
            }
            $src = (string) file_get_contents($file->getPathname());
            if (preg_match('/\b' . preg_quote($name, '/') . '\b/', $src)) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    public static function aliasSeam(): array
    {
        $src = (string) file_get_contents(self::repoRoot() . '/api/bootstrap.php');
        $names = [];

        if (preg_match('/\$gestaltApiAliases\s*=\s*\[(.*?)\];/s', $src, $m)) {
            preg_match_all("/'([A-Za-z_][A-Za-z0-9_]*)'/", $m[1], $quoted);
            foreach ($quoted[1] as $name) {
                $names[$name] = true;
            }
        }
        if (preg_match_all('/class_alias\(\s*\'gestalt\\\\([A-Za-z0-9_]+)\'/', $src, $literal)) {
            foreach ($literal[1] as $name) {
                $names[$name] = true;
            }
        }

        $out = array_keys($names);
        sort($out);

        return $out;
    }

    /**
     * Rule 7: a file under `api/` may reference a class owned by a package
     * (`modules/`, `extensions/`) only through the recorded alias seam —
     * otherwise the transport layer gains an unmeasured direct dependency on
     * a domain's internals, invisible to every other rule because
     * `coreFiles()` scans `core/` and `index.php` only.
     *
     * @return list<string>
     */
    private static function collectApiPackageClassReferences(): array
    {
        $index = self::layerClassIndex();
        $seam = self::aliasSeam();
        $violations = [];

        foreach (self::trackedPhp('api/') as $path) {
            foreach (self::referencedNames(self::tokenizeFile($path)) as $fqcn) {
                if (!isset($index[$fqcn]) || in_array(self::lastSegment($fqcn), $seam, true)) {
                    continue;
                }
                $violations[] = sprintf(
                    '%s -> %s (%s:%s) outside the alias seam',
                    $path,
                    $fqcn,
                    $index[$fqcn]['layer'],
                    $index[$fqcn]['slug']
                );
            }
        }

        return $violations;
    }

    /**
     * Rule 7 on one directory on disk (the seam for fixture tests — same
     * pattern as moduleHookViolationsIn): a scratch `api/` tree is scanned
     * without shipping a probe file into the tracked endpoint surface. The
     * `$seam` argument exists for the non-vacuity measurement — narrowing it
     * must turn an accepted reference into a violation, which proves the
     * allowance comes from the baseline and not from a blanket pass.
     *
     * @param list<string>|null $seam
     * @return list<string>
     */
    public static function apiPackageClassViolationsIn(string $dir, ?array $seam = null): array
    {
        $seam ??= self::aliasSeam();
        $index = self::layerClassIndex();

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (str_ends_with($file->getFilename(), '.php')) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        $violations = [];
        foreach ($files as $path) {
            // tokenize() directly — tokenizeFile() resolves repo-root-relative
            // paths, and these are absolute scratch paths.
            foreach (self::referencedNames(self::tokenize((string) file_get_contents($path))) as $fqcn) {
                if (!isset($index[$fqcn]) || in_array(self::lastSegment($fqcn), $seam, true)) {
                    continue;
                }
                $violations[] = sprintf(
                    '%s -> %s (%s:%s) outside the alias seam',
                    $path,
                    $fqcn,
                    $index[$fqcn]['layer'],
                    $index[$fqcn]['slug']
                );
            }
        }

        return $violations;
    }

    /**
     * Every boundary violation in the tracked tree — the set the allow-list is
     * diffed against. Sorted and deduplicated for stable output.
     *
     * @return list<string>
     */
    private static function measureViolations(): array
    {
        $all = array_merge(
            self::collectCoreLayerClassReferences(),
            self::collectCoreLayerClassStrings(),
            self::collectCorePackagePaths(),
            self::collectApiPackageClassReferences(),
            self::collectModuleToModule(),
            self::collectExtensionToModule(),
            self::hookViolations(),
            self::collectDomainArtifacts()
        );

        sort($all);

        return array_values(array_unique($all));
    }

    /**
     * Core and the front controller: the files rule 1/2 scans. `index.php` is
     * included because the layer's runtime loads extensions through it without
     * core naming them (the password gate answers 401 from there).
     *
     * @return list<string>
     */
    private static function coreFiles(): array
    {
        $files = self::trackedPhp('core/');
        $files[] = 'index.php';

        return $files;
    }

    /**
     * Hook names an extension registers through its manifest (`hooks` key:
     * event => hook file).
     *
     * @return list<string>
     */
    private static function manifestHookNames(string $dir, string $slug): array
    {
        return self::manifestHookNamesAt(
            self::repoRoot() . '/' . $dir . '/' . $slug
                . '/' . ($dir === 'extensions' ? 'extension.json' : 'module.json')
        );
    }

    /**
     * Rule 5 applied to one module directory on disk (Decision 0037 seam for
     * tests): every hook string fired under `$dir` must resolve to a Core
     * `HookNames` value or to a name declared in that directory's own
     * `module.json`. This is the file-system variant of the tracked scan
     * above — it lets a scratch fixture prove the rule without shipping a
     * fake module into the tracked `modules/`, which production discovery
     * would load.
     *
     * @return list<string>
     */
    public static function moduleHookViolationsIn(string $dir): array
    {
        $known = array_values(\gestalt\HookNames::all());
        $registered = self::manifestHookNamesAt(rtrim($dir, '/') . '/module.json');

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (str_ends_with($file->getFilename(), '.php')) {
                $files[] = $file->getPathname();
            }
        }

        $violations = [];
        foreach ($files as $path) {
            // tokenize() directly — tokenizeFile() resolves repo-root-relative
            // paths, and these are absolute scratch paths.
            foreach (self::hookStringsIn(self::tokenize((string) file_get_contents($path))) as $hook) {
                if (!in_array($hook, $known, true) && !in_array($hook, $registered, true)) {
                    $violations[] = sprintf('%s -> hook "%s" unregistered', $path, $hook);
                }
            }
        }

        return $violations;
    }

    /**
     * Declared hook names from one manifest path (both kinds read the same key).
     *
     * @return list<string>
     */
    private static function manifestHookNamesAt(string $manifestPath): array
    {
        if (!is_file($manifestPath)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($manifestPath), true);
        if (!is_array($decoded) || !isset($decoded['hooks']) || !is_array($decoded['hooks'])) {
            return [];
        }

        // The NAMES are the keys (validator: "event names as keys and file
        // paths as values"). The previous array_values() returned the hook
        // FILES — declared event names could never resolve, latent only
        // because no package in the tree fired a name it had declared.
        $names = [];
        foreach ($decoded['hooks'] as $event => $file) {
            if (is_string($event) && $event !== '' && is_string($file) && $file !== '') {
                $names[] = $event;
            }
        }

        return $names;
    }

    /**
     * Hook strings carried as the first argument of an `Events::` call.
     *
     * @param list<array{int|null, string}> $tokens
     * @return list<string>
     */
    private static function hookStringsIn(array $tokens): array
    {
        $hooks = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            [$id, $text] = $tokens[$i];

            $isEvents = ($id === T_STRING && $text === 'Events')
                || (($id === T_NAME_QUALIFIED || $id === T_NAME_FULLY_QUALIFIED)
                    && self::lastSegment(ltrim($text, '\\')) === 'Events');
            if (!$isEvents) {
                continue;
            }
            if (($tokens[$i + 1][0] ?? null) !== T_DOUBLE_COLON
                || !in_array($tokens[$i + 2][1] ?? '', self::HOOK_CARRYING_METHODS, true)) {
                continue;
            }
            $hook = self::firstStringArgument($tokens, $i + 3);
            if ($hook !== null) {
                $hooks[] = $hook;
            }
        }

        return $hooks;
    }

    /** Reads the first string literal before the closing of the call opened at $open. */
    private static function firstStringArgument(array $tokens, int $open): ?string
    {
        if (($tokens[$open][1] ?? '') !== '(') {
            return null; // the '(' after the method name — always a char token
        }
        $depth = 0;
        $count = count($tokens);
        for ($i = $open; $i < $count; $i++) {
            [$id, $text] = $tokens[$i];
            // Braces, parens and commas are single-character tokens: [null, char].
            if ($text === '(') {
                $depth++;

                continue;
            }
            if ($text === ')') {
                $depth--;
                if ($depth === 0) {
                    return null;
                }

                continue;
            }
            if ($text === ',' && $depth === 1) {
                return null;
            }
            if ($id === T_CONSTANT_ENCAPSED_STRING && $depth === 1) {
                return trim($text, "'\"");
            }
        }

        return null;
    }

    /**
     * Cache-key roots that a package owns — the namespace its own storage
     * lives under. Written by the package, forgotten by the package.
     *
     * PILLAR-08 group A removed Core's CALLS into the content domain
     * (Site::clearCache()), but a call is not the whole leak: core/events/
     * bootstrap.php kept `cache()->forget('page:content:' . …)`, which names
     * the module's key format from Core while its own comment claimed the
     * listeners "log only". That is how a removed dependency comes back: the
     * class name is gone, the storage layout stays.
     *
     * Deliberately NOT in this list: Core's own keys (Cache::instance()
     * names). 'content_directories' WAS the separate, known finding — the
     * page-directory scan lived in Core (core/router.php) and the rule was
     * kept off it so a half-move could not pass; ARCH-02 made the move, so
     * the key joined the list and Core naming it again fails here.
     */
    private const PACKAGE_CACHE_KEY_ROOTS = [
        'page:content:',
        'site:children',
        'collection:entries:',
        'content_directories',
    ];

    /**
     * Rule 2c: Core names a package's cache key in a string literal.
     *
     * @return list<string>
     */
    private static function collectCorePackageCacheKeys(): array
    {
        $violations = [];

        foreach (self::coreFiles() as $path) {
            foreach (self::stringLiterals(self::tokenizeFile($path)) as $literal) {
                foreach (self::PACKAGE_CACHE_KEY_ROOTS as $root) {
                    if (str_starts_with((string) $literal, $root)) {
                        $violations[] = sprintf('%s -> "%s" (cache key owned by a package)', $path, $literal);
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * Vacuity guard for rule 2c: the roots must really be used outside Core,
     * otherwise the rule forbids nothing and always passes.
     *
     * @return list<string>
     */
    private static function collectPackageCacheKeyUsers(): array
    {
        $users = [];
        foreach (['modules/', 'api/'] as $scope) {
            foreach (self::trackedPhp($scope) as $path) {
                foreach (self::stringLiterals(self::tokenizeFile($path)) as $literal) {
                    foreach (self::PACKAGE_CACHE_KEY_ROOTS as $root) {
                        if (str_starts_with((string) $literal, $root)) {
                            $users[] = $path;
                            continue 2;
                        }
                    }
                }
            }
        }

        return array_values(array_unique($users));
    }

    // ==================================================================
    // Allow-list diff — the expiry mechanism
    // ==================================================================

    /**
     * The allow-list diff, extracted so it can be unit-proven with synthetic
     * data: the real list is measured empty, and an empty list must not be the
     * only exercise of the machinery.
     *
     * @param list<string> $measured
     * @param array<string, mixed> $allowed
     * @return array{unknown: list<string>, stale: list<string>}
     */
    private static function diffViolations(array $measured, array $allowed): array
    {
        $unknown = array_values(array_filter(
            $measured,
            static fn (string $v): bool => !isset($allowed[$v])
        ));
        $stale = array_values(array_filter(
            array_keys($allowed),
            static fn (string $v): bool => !in_array($v, $measured, true)
        ));
        sort($unknown);
        sort($stale);

        return ['unknown' => $unknown, 'stale' => $stale];
    }

    // ==================================================================
    // Tests — the boundary rules
    // ==================================================================

    public function testTheLayerClassIndexSeesTheShippedLayerClasses(): void
    {
        // The scanner proves nothing if its target set is empty by accident:
        // the shipped password extension declares PasswordGate\Gate
        // (extensions/password/lib/gate.php). An empty index would make rules
        // 1/3/4 vacuous, so the test says so instead of passing silently.
        $index = self::layerClassIndex();

        $this->assertArrayHasKey(
            'PasswordGate\\Gate',
            $index,
            'the layer class index holds no PasswordGate\\Gate — the shipped password extension declares'
                . ' it; a broken index would make rules 1/3/4 pass vacuously'
        );
    }

    public function testCoreReferencesNoLayerClass(): void
    {
        $this->assertSame(
            self::filterAllowList(self::collectCoreLayerClassReferences()),
            [],
            "core names a layer package by class (decision 0031 § 2: Core knows the shape, never a name).\n"
                . 'New violations must be removed, or added to KNOWN_VIOLATIONS naming the task that fixes them.'
        );
    }

    public function testCoreNamesNoLayerClassOrPackagePathAsString(): void
    {
        $this->assertSame(
            self::filterAllowList(array_merge(
                self::collectCoreLayerClassStrings(),
                self::collectCorePackagePaths()
            )),
            [],
            "core names a layer package in a string literal — as a class name (the class_exists() shape the\n"
                . 'token resolution cannot see) or as a path. A bare "modules/" or "extensions/" directory\n'
                . "reference is the runtime's shape knowledge and stays legal."
        );
    }

    public function testCoreNamesNoPackageCacheKey(): void
    {
        $this->assertNotEmpty(
            self::collectPackageCacheKeyUsers(),
            'the package cache-key roots below are used by nobody outside core — the rule would pass vacuously:\n'
                . implode(', ', self::PACKAGE_CACHE_KEY_ROOTS)
        );

        $this->assertSame(
            self::filterAllowList(self::collectCorePackageCacheKeys()),
            [],
            "core names a package's cache key (decision 0031 § 2: Core knows the shape, never the name —\n"
                . "and a key format is a name). Whoever writes a key is the one who may forget it.\n"
                . 'New violations must be removed, or added to KNOWN_VIOLATIONS naming the task that fixes them.'
        );
    }

    public function testNoModuleReferencesAnotherModule(): void
    {
        $this->assertSame(
            self::filterAllowList(self::collectModuleToModule()),
            [],
            'a module references another module (decision 0031 § 2). Cross-domain reuse goes through Core'
                . " mechanisms or hooks, never through the other module's classes."
        );
    }

    public function testExtensionReachesNoModuleInternals(): void
    {
        $this->assertSame(
            self::filterAllowList(self::collectExtensionToModule()),
            [],
            'an extension reaches into a module (decision 0031 § 2). An extension subscribes through hooks'
                . ' only; the public model classes a hook hands it are the designed surface.'
        );
    }

    public function testExtensionsDefineNoDomain(): void
    {
        $this->assertSame(
            self::filterAllowList(self::collectDomainArtifacts()),
            [],
            'an extension defines a domain (decision 0031 § 2: no data model, no blueprints, no content'
                . ' structures) or swaps kinds (§ 4: the manifest present decides the layer).'
        );
    }

    public function testHookStringsResolve(): void
    {
        $this->assertSame(
            self::filterAllowList(self::hookViolations()),
            [],
            "an unregistered hook string is how an extension becomes an invisible coupling. Every hook\n"
                . 'string in modules//extensions/ must be a HookNames constant value or be registered in'
                . " the defining extension's manifest hooks key."
        );
    }

    public function testApiReachesNoPackageClassOutsideTheAliasSeam(): void
    {
        $this->assertNotEmpty(
            self::aliasSeam(),
            "no aliases parsed from api/bootstrap.php — rule 7 would pass vacuously.\n"
                . 'The seam reader and the bootstrap alias shape move together.'
        );

        $this->assertSame(
            self::filterAllowList(self::collectApiPackageClassReferences()),
            [],
            "api/ names a package-owned class outside the recorded alias seam (ARCH-09, decision 0038).\n"
                . "The seam is tests/baselines/api-alias-seam.txt and may only shrink; a direct reference\n"
                . 'that is genuinely transient goes to KNOWN_VIOLATIONS naming the task that removes it.'
        );
    }

    // ==================================================================
    // Tests — the allow-list machinery
    // ==================================================================

    public function testEveryViolationIsEitherKnownOrNew(): void
    {
        $diff = self::diffViolations(self::measureViolations(), self::KNOWN_VIOLATIONS);

        $this->assertSame(
            [],
            $diff['unknown'],
            "boundary violations outside KNOWN_VIOLATIONS — remove them, or add an entry naming the task\n"
                . 'that will:\n  ' . implode("\n  ", $diff['unknown'])
        );
    }

    public function testTheAllowListCarriesNoFixedViolation(): void
    {
        $diff = self::diffViolations(self::measureViolations(), self::KNOWN_VIOLATIONS);

        $this->assertSame(
            [],
            $diff['stale'],
            "KNOWN_VIOLATIONS entries that no longer match a measured violation — the fix landed,\n"
                . 'remove the entries (an expired entry is how "temporarily" becomes permanent):\n  '
                . implode("\n  ", $diff['stale'])
        );
    }

    public function testAllowListEntriesNameTheirRemovingTask(): void
    {
        // An empty list is a valid state (measured 2026-12-05) — assert the
        // shape once so the test is never assertion-less.
        $this->assertIsArray(self::KNOWN_VIOLATIONS);

        foreach (self::KNOWN_VIOLATIONS as $key => $entry) {
            $this->assertArrayHasKey('removedBy', $entry, "KNOWN_VIOLATIONS['{$key}'] must name the removing task");
            $this->assertArrayHasKey('why', $entry, "KNOWN_VIOLATIONS['{$key}'] must say why the violation exists");
            $this->assertNotSame('', $entry['why'], "KNOWN_VIOLATIONS['{$key}'] carries an empty reason");

            $taskFiles = glob(self::repoRoot() . '/.agents/tasks/*/' . $entry['removedBy'] . '*.md') ?: [];
            $this->assertNotSame(
                [],
                $taskFiles,
                "KNOWN_VIOLATIONS['{$key}'] names removing task '{$entry['removedBy']}', but no board row\n"
                    . '.agents/tasks/*/' . $entry['removedBy'] . "*.md exists — the expiry is a fiction"
            );
        }
    }

    /**
     * The expiry mechanism, proven with synthetic data — the real list is
     * measured empty, and an empty list exercises neither direction.
     */
    public function testTheAllowListDiffBitesInBothDirections(): void
    {
        $allowed = ['core/a.php -> X (module:b)' => ['removedBy' => 'PILLAR-04', 'why' => 'synthetic']];

        // A new violation fails…
        $diff = self::diffViolations(['core/a.php -> X (module:b)', 'core/c.php -> Y (module:d)'], $allowed);
        $this->assertSame(['core/c.php -> Y (module:d)'], $diff['unknown']);

        // …a listed violation that still measures passes…
        $diff = self::diffViolations(['core/a.php -> X (module:b)'], $allowed);
        $this->assertSame([], $diff['unknown']);
        $this->assertSame([], $diff['stale']);

        // …and a fixed one fails until it is removed from the list.
        $diff = self::diffViolations([], $allowed);
        $this->assertSame(['core/a.php -> X (module:b)'], $diff['stale']);
    }

    // ==================================================================
    // Tests — the scanner itself (false confidence is the failure mode)
    // ==================================================================

    /**
     * The board's reason for token_get_all(): "string scanning alone would
     * miss the alias pattern in api/bootstrap.php and produce false
     * confidence." Proven here against the real layer index, so a broken
     * resolver fails the test instead of quietly passing everything.
     */
    public function testTheScannerResolvesAliasesQualifiedNamesAndIgnoresComments(): void
    {
        $index = self::layerClassIndex();
        $this->assertArrayHasKey(
            'PasswordGate\\Gate',
            $index,
            'the scanner fixtures resolve against the real index; it lost PasswordGate\\Gate'
        );

        // The alias pattern: use statement + bare name, the shape
        // api/bootstrap.php uses for every core class.
        $aliasSource = <<<'PHP'
<?php
namespace gestalt;
use PasswordGate\Gate;
final class Probe
{
    public function run(): void
    {
        Gate::log('info', 'x');
    }
}
PHP;
        $this->assertContains(
            'PasswordGate\\Gate',
            self::referencedNames(self::tokenize($aliasSource)),
            'the scanner missed the use-alias reference — rules 1/3/4 would pass on false confidence'
        );

        // Fully-qualified, imported-alias and same-namespace shapes.
        $fqSource = <<<'PHP'
<?php
namespace PasswordGate;
use gestalt\Events;
Events::dispatch('x');
$g = \PasswordGate\Gate::class;
$local = Gate::class;
PHP;
        $refs = self::referencedNames(self::tokenize($fqSource));
        $this->assertContains('PasswordGate\\Gate', $refs, 'the scanner missed the FQ reference and the same-namespace bare name');
        $this->assertContains('gestalt\\Events', $refs, 'the scanner missed the imported Events alias');

        // A name in a comment is a document, not a reference.
        $commentSource = "<?php\n// PasswordGate\\Gate::enforce()\n/* PasswordGate\\Gate */\n";
        $this->assertNotContains(
            'PasswordGate\\Gate',
            self::referencedNames(self::tokenize($commentSource)),
            'the scanner reads comments — a docblock example would fail the boundary'
        );

        // `Foo::class` is a reference, never a declaration.
        $classSource = "<?php\nnamespace PasswordGate;\n\$x = Gate::class;\n";
        $this->assertNotContains(
            'PasswordGate\\Gate',
            self::declaredNames(self::tokenize($classSource)),
            'Foo::class read as a class declaration would invent index entries'
        );
    }

    /**
     * Hook detection: the `Events::` call shapes are seen, permission strings
     * with the same dotted shape are not.
     */
    public function testTheHookScannerSeesEventsCallsAndNotPermissions(): void
    {
        $source = <<<'PHP'
<?php
Events::on('page.rendered', $cb);
\gestalt\Events::filter(HookNames::PAGE_HTML, $cb);
Auth::requirePermission('file.edit');
Events::dispatch(
    'entry.created',
    $data
);
PHP;
        $this->assertSame(['page.rendered', 'entry.created'], self::hookStringsIn(self::tokenize($source)));
    }

    // ==================================================================
    // Helpers
    // ==================================================================

    /**
     * The violations a test asserts on, minus the allow-listed ones — one
     * place, so every rule test reads the list the same way.
     *
     * @param list<string> $violations
     * @return list<string>
     */
    private static function filterAllowList(array $violations): array
    {
        return array_values(array_filter(
            $violations,
            static fn (string $v): bool => !isset(self::KNOWN_VIOLATIONS[$v])
        ));
    }
}