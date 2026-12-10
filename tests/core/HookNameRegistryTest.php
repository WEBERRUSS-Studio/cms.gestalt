<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\HookNames;
use gestalt\tests\TestCase;

/**
 * QUALITY-32 — HookNames is the hook registry, or it is nothing.
 *
 * `core/events/hook-names.php` exists to do one job, and says so in its own header:
 * "Central registry of event/hook names used throughout gestalt CMS. Using constants
 * prevents typos and enables IDE autocompletion." Measured on `main` @ `68f9bf3c` it did
 * not describe the vocabulary actually in use, in either direction:
 *
 *  - **21 hook names are fired or subscribed to as bare string literals and are declared
 *    nowhere.** Most of them come from the endpoints, i.e. they are the public extension
 *    surface: `entry.created` (`api/entries/create.php:256`), `page.updated`
 *    (`api/pages/update.php:188`), `auth.login` (`api/login.php:66`), `update.applied`
 *    (`core/update/update-applier.php:364`), `entry.revisionRestored`, `entry.duplicated`,
 *    `page.translation_deleted`, `extension.activated` …
 *  - **17 of the 32 declared names are never dispatched and never listened to** by any
 *    first-party file. `ENTRY_AFTER_SAVE` is the worst case: `HookNames::ENTRY_AFTER_SAVE`
 *    ('entry.afterSave') is never fired, while `entry.updated` — which is not in the
 *    registry at all — is what actually runs. An extension author who reads the registry and
 *    subscribes to the documented name gets a listener that never wakes up, with no error
 *    anywhere: `Events` does not complain about a name nobody dispatches.
 *
 * Neither vocabulary is documented: `grep -rl entry.afterSave docs/` is empty, and so is
 * `grep -rl entry.updated docs/`. The registry is the only catalogue, so it has to be the
 * complete one — which is what the two rules below enforce.
 *
 * Rule 1 — no hook call in first-party PHP names its event with a string literal. A hook
 * site either uses `HookNames::SOMETHING` or passes a variable (a dynamic name, which this
 * rule cannot judge and does not pretend to). The literal form is what makes the split
 * possible at all, so it is refused rather than counted: the baseline starts at the 26 names
 * measured on `main` and this row drives it to zero.
 *
 * Rule 2 — a declared name that nothing fires and nothing listens to is listed in
 * `tests/baselines/hook-names-unfired.txt` with a reason, and that list may only shrink:
 * firing the hook (the useful direction) or deleting the constant both delete a line, and a
 * new unfired name is refused. It is a ratchet, not a claim that the listed names are fine —
 * 17 aspirational contract points are exactly the kind of thing a registry accumulates and
 * nothing ever notices.
 *
 * The scan surface: `core/`, `modules/`, `extensions/`, `api/`, `site/` and the root PHP
 * entry points. Not `tests/` — a test naming a hook string in a fixture is a test, not a
 * contract; the shapes are pinned by the fixture test below instead.
 */
final class HookNameRegistryTest extends TestCase
{
    private const UNFIRED_BASELINE = 'tests/baselines/hook-names-unfired.txt';

    /** The Events API plus ExtensionManager's two forwarding methods. */
    private const METHODS = 'on|listen|before|after|filter|filterApply|filterChain|once|dispatch|dispatchEvent|filterEvent';

    /** @var array<string, list<string>> memo for the scan */
    private static array $scanMemo = [];

    public function testTheRegistryIsNotEmpty(): void
    {
        $this->assertNotEmpty(
            $this->declaredNames(),
            'HookNames declares nothing — the registry test would pass vacuously'
        );
    }

    public function testNoHookCallNamesItsEventWithAStringLiteral(): void
    {
        $literalSites = [];
        foreach ($this->scanCallSites() as $site) {
            if ($site['kind'] === 'literal') {
                $literalSites[] = $site['file'] . ':' . $site['line'] . "  '" . $site['value'] . "'";
            }
        }
        sort($literalSites);

        $this->assertSame(
            [],
            $literalSites,
            "a hook site that spells its name as a string literal can be misspelled without anything\n"
                . "noticing, and it hides from the registry — which is how 21 undeclared names ended up\n"
                . "fired from the endpoints. Use a HookNames::constant (or a variable, if the name is\n"
                . "genuinely dynamic):\n" . implode("\n", $literalSites)
        );
    }

    public function testEveryDeclaredNameIsFiredOrListedAsUnfired(): void
    {
        $declared = $this->declaredNames();
        $sites = $this->scanCallSites();
        $baseline = $this->unfiredBaseline();

        $fired = [];
        foreach ($sites as $site) {
            if ($site['kind'] === 'constant') {
                $fired[$site['value']] = true;
            } else {
                // a literal whose value matches a declared name still counts as usage —
                // rule 1 refuses the spelling, rule 2 must not double-report the name
                $name = array_search($site['value'], $declared, true);
                if (is_string($name)) {
                    $fired[$name] = true;
                }
            }
        }

        $unlisted = [];
        foreach ($declared as $constant => $value) {
            if (!isset($fired[$constant]) && !isset($baseline[$constant])) {
                $unlisted[] = $constant . ' = ' . $value . ' — nothing fires it and nothing listens to it;'
                    . ' fire it, delete it, or list it in ' . self::UNFIRED_BASELINE . ' with a reason';
            }
        }
        sort($unlisted);

        $this->assertSame([], $unlisted, "the registry advertises hooks that never run:\n" . implode("\n", $unlisted));

        $stale = [];
        foreach ($baseline as $constant => $reason) {
            if (!isset($declared[$constant])) {
                $stale[] = $constant . ' — not declared any more; delete its line in ' . self::UNFIRED_BASELINE;
            } elseif (isset($fired[$constant])) {
                $stale[] = $constant . ' — now fired; delete its line in ' . self::UNFIRED_BASELINE;
            } elseif ($reason === '') {
                $stale[] = $constant . ' — the baseline line carries no reason; a listing without a reason is not a decision';
            }
        }
        sort($stale);

        $this->assertSame([], $stale, "the unfired baseline only shrinks — it does not:\n" . implode("\n", $stale));
    }

    public function testTheScannerSeesEveryCallShapeTheCodeUses(): void
    {
        // Non-vacuity, measured against the shapes actually present in the tree:
        // static Events calls, the instance forwarding calls, a fully qualified
        // constant, a multi-line argument list, and a listener registration.
        $src = <<<'PHP'
            <?php
            Events::dispatch('entry.created', $data);
            Events::on('auth.login', static fn () => null);
            ExtensionManager::instance()->dispatchEvent(HookNames::FILE_AFTER_UPLOAD, [...]);
            ExtensionManager::instance()->filterEvent(
                \gestalt\HookNames::PAGE_HTML,
                $html
            );
            \gestalt\Events::filter(\gestalt\HookNames::CONTENT_MARKDOWN, $fn, 1);
            preg_match('/on/', $x);          // lookalike: not a hook call
            $listener->on($dynamic, $fn);    // dynamic name, no literal to judge
            PHP;

        $found = $this->scanSource($src, 'fixture.php');
        $kinds = array_map(
            static fn (array $s): string => $s['kind'] . ':' . $s['value'],
            $found
        );
        sort($kinds);

        $this->assertSame(
            [
                'constant:CONTENT_MARKDOWN',
                'constant:FILE_AFTER_UPLOAD',
                'constant:PAGE_HTML',
                'literal:auth.login',
                'literal:entry.created',
            ],
            $kinds,
            'the scanner must see both spellings and refuse to invent a hook site from a lookalike'
        );
    }

    public function testTheScannerReadsTheRealTreeNotEmpty(): void
    {
        // The scan surface is asserted, not assumed: if a root is mistyped the two
        // contract rules above would pass because nothing was scanned.
        $sites = $this->scanCallSites();
        $this->assertNotEmpty($sites, 'no hook call site found in first-party PHP — the scanner is blind');

        $files = array_unique(array_column($sites, 'file'));
        $roots = [];
        foreach ($files as $file) {
            $roots[preg_match('#^[a-z]+/#', $file) ? explode('/', $file)[0] : '(root)'] = true;
        }
        $this->assertArrayHasKey(
            'api',
            $roots,
            'the endpoints are where the undeclared names were fired — the scan must cover api/'
        );
    }

    /**
     * Constant name => hook string, as the registry declares it.
     *
     * @return array<string,string>
     */
    private function declaredNames(): array
    {
        $declared = (new \ReflectionClass(HookNames::class))->getConstants();
        ksort($declared);

        return $declared;
    }

    /**
     * @return array<string,string> constant name => recorded reason
     */
    private function unfiredBaseline(): array
    {
        $path = BASE_PATH . '/' . self::UNFIRED_BASELINE;
        if (!is_file($path)) {
            return [];
        }

        $entries = [];
        foreach (preg_split('/\R/', (string) file_get_contents($path)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (!preg_match('/^([A-Z0-9_]+)\s+(.+)$/', $line, $m)) {
                $this->fail('unparsable line in ' . self::UNFIRED_BASELINE . ': "' . $line . '" — expected "<CONSTANT> <reason>"');
            }
            $entries[$m[1]] = trim($m[2]);
        }

        return $entries;
    }

    /**
     * Every hook call site in first-party PHP.
     *
     * @return list<array{file:string,line:int,kind:string,value:string}>
     */
    private function scanCallSites(): array
    {
        if (self::$scanMemo !== []) {
            $memo = [];
            foreach (self::$scanMemo as $file => $sites) {
                foreach ($sites as $site) {
                    $memo[] = $site;
                }
            }

            return $memo;
        }

        $found = [];
        foreach ($this->firstPartyFiles() as $file) {
            $relative = ltrim(str_replace(BASE_PATH, '', $file), '/');
            $sites = $this->scanSource((string) file_get_contents($file), $relative);
            if ($sites !== []) {
                self::$scanMemo[$relative] = $sites;
            }
            foreach ($sites as $site) {
                $found[] = $site;
            }
        }

        return $found;
    }

    /**
     * @return list<array{file:string,line:int,kind:string,value:string}>
     */
    private function scanSource(string $src, string $label): array
    {
        $pattern = '/(?:\\\\?[A-Za-z_\\\\]*\\\\)?(Events|ExtensionManager)(?:::instance\(\))?\s*(?:::|->)\s*('
            . self::METHODS . ')\s*\(\s*(?:\'([^\']*)\'|\\\\?[A-Za-z_\\\\]*HookNames::([A-Z_]+))/';

        $sites = [];
        if (!preg_match_all($pattern, $src, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            return [];
        }
        foreach ($matches as $m) {
            $offset = $m[0][1];
            $line = 1 + substr_count(substr($src, 0, $offset), "\n");
            if (($m[3][1] ?? -1) !== -1 && $m[3][0] !== '') {
                $sites[] = ['file' => $label, 'line' => $line, 'kind' => 'literal', 'value' => $m[3][0]];
            } elseif (($m[4][1] ?? -1) !== -1) {
                $sites[] = ['file' => $label, 'line' => $line, 'kind' => 'constant', 'value' => $m[4][0]];
            }
        }

        return $sites;
    }

    /**
     * First-party PHP: the five roots plus the root-level entry points.
     *
     * @return list<string>
     */
    private function firstPartyFiles(): array
    {
        $files = [];
        foreach (['core', 'modules', 'extensions', 'api', 'site'] as $dir) {
            if (!is_dir(BASE_PATH . '/' . $dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(BASE_PATH . '/' . $dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }
        foreach (['index.php', 'router.php', 'router-entry.php', 'about.php', 'events.php', 'news.php', 'portfolio.php'] as $root) {
            if (is_file(BASE_PATH . '/' . $root)) {
                $files[] = BASE_PATH . '/' . $root;
            }
        }
        sort($files);

        return $files;
    }
}
