<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Guard for the global-namespace shape of the endpoints.
 *
 * The endpoints run in the global namespace. Until 2026-12-11 they reached
 * gestalt classes bare (`Auth::`, `Locale::`, …) because api/bootstrap.php
 * re-aliased them — the alias seam of Decision 0038. ARCH-11 emptied the seam
 * name by name and Decision 0047 retired the mechanism with its last name:
 * since then, every gestalt class an endpoint touches is bound by an in-file
 * `use gestalt\<Name>;` or written as the FQCN. A bare name is no longer a
 * style slip — it is a runtime break, and this file pins both of its shapes:
 *
 *  - a name a PHP extension already owns (ext-intl ships `Locale`) silently
 *    binds to the WRONG class — the E2E suite hit exactly this on 2026-09-15
 *    in api/pages|collections|entries/index.php and api/locales/ui.php;
 *  - any other bare name is a "Class not found" fatal the moment the branch
 *    runs — /api/search.php died on this with QueryParser, and the panel only
 *    showed an empty search dropdown.
 *
 * The analyser is the same net statically (ARCH-12 put `api/` in the analysed
 * paths; with no alias to register, PHPStan reads exactly the file's imports),
 * and StaticAnalysisGateTest keeps the run green. What lives here is the
 * runtime-side witness: PHPStan proves names, this file proves the names PHP
 * resolves without asking anyone — the collision half is the part the type
 * system cannot see, because `\Locale` exists and merely means the wrong class.
 */
final class ApiGlobalAliasTest extends TestCase
{
    private const API_DIR = __DIR__ . '/../../api';

    public function testCollidingNamesAreNeverUsedUnqualifiedInEndpoints(): void
    {
        // The live guard: a gestalt class whose bare global name is already
        // owned by a loaded PHP extension must never be called bare by an
        // endpoint — the call would land on the internal class. No live
        // endpoint relies on this today (every use carries its import), so the
        // scan is green by binding, not by absence of endpoints using it; the
        // test below pins that the guard still bites.
        $colliding = $this->collidingGestaltNames();

        $scanned = 0;
        foreach ($this->endpointFiles() as $file) {
            $scanned++;
            $source = (string) file_get_contents($file);
            foreach ($colliding as $alias) {
                $this->assertQualifiedUsage($source, $alias, $file);
            }
        }

        $this->assertGreaterThan(
            40,
            $scanned,
            'Only ' . $scanned . ' endpoint files were scanned — the guard does not reach the endpoints.'
        );
    }

    public function testTheCollisionGuardKnowsExtIntlLocaleAndBitesOnAllThreeShapes(): void
    {
        // `Locale` is the witness because it is the real hazard: ext-intl owns
        // the global name — the 2026-09-15 E2E failure this file exists for.
        // The seam left without taking it out of the guard: the collision does
        // not care where the name is declared, only that `Locale` bare means
        // the wrong class.
        $this->assertContains(
            'Locale',
            $this->collidingGestaltNames(),
            'ext-intl must own the global Locale on the test host — without that this guard has no witness anywhere'
        );

        $this->assertTrue(
            $this->bareUseWithoutImport("<?php\nLocale::isAvailable('en');\n", 'Locale'),
            'a bare Locale:: call without the gestalt import is exactly the collision — it must be flagged'
        );
        $this->assertFalse(
            $this->bareUseWithoutImport("<?php\nuse gestalt\\Locale;\nLocale::isAvailable('en');\n", 'Locale'),
            'the import binds the bare call to the gestalt class — the guard must accept it'
        );
        $this->assertFalse(
            $this->bareUseWithoutImport("<?php\n\\gestalt\\Locale::init([]);\n", 'Locale'),
            'the fully qualified call never touches the global name — the guard must accept it'
        );
    }

    /**
     * Every root-namespace gestalt class an endpoint mentions bare — core or
     * package-owned — has to be bound in that file by `use gestalt\<Name>;`
     * or written as the FQCN. The alias seam used to resolve these at runtime
     * (and PHPStan could not see it); the seam is gone, so an unbound name is
     * the fatal the seam used to prevent. /api/search.php died on exactly
     * this shape with QueryParser before the seam existed — the panel only
     * showed an empty search dropdown, which is how the E2E suite caught it.
     */
    public function testUnqualifiedClassCallsAreImportedOrFullyQualified(): void
    {
        $classes = $this->gestaltClassNames();
        $this->assertNotEmpty($classes, 'No gestalt classes discovered — this test proves nothing.');

        $checked = 0;
        foreach ($this->endpointFiles() as $file) {
            $source = (string) file_get_contents($file);
            $scan = $this->stripInertText($source);

            // Fully qualified uses resolve on their own and must not be read
            // as a bare one; removing them first keeps the patterns free of
            // backslash-heavy lookarounds. Dropping the whole `gestalt\Name`
            // span, not just `gestalt\Name::`, also hides the FQCN `new` form.
            foreach ($classes as $class) {
                $scan = str_replace('\\gestalt\\' . $class, '', $scan);
            }

            preg_match_all('/([A-Z][A-Za-z0-9_]*)::/', $scan, $statics);
            preg_match_all('/\bnew\s+([A-Z][A-Za-z0-9_]*)\s*\(/', $scan, $constructs);
            $used = array_unique(array_merge($statics[1], $constructs[1]));
            if ($used === []) {
                continue;
            }

            preg_match_all('/^use\s+gestalt\\\\([A-Za-z0-9_\\\\]+);/m', $source, $imports);
            $imported = array_map(
                static function (string $path): string {
                    $parts = explode('\\', $path);

                    return end($parts);
                },
                $imports[1]
            );

            foreach ($used as $class) {
                if (!in_array($class, $classes, true)) {
                    continue;
                }
                $checked++;
                $this->assertTrue(
                    in_array($class, $imported, true),
                    sprintf(
                        '%s mentions %s but the file has no "use gestalt\\%s;" — the alias seam is gone '
                            . '(Decision 0047), so this is a runtime "Class not found" waiting for the branch.',
                        substr($file, (int) strrpos($file, '/api/') + 5),
                        $class,
                        $class
                    )
                );
            }
        }

        $this->assertGreaterThan(
            40,
            $checked,
            'Only ' . $checked . ' call sites were checked — the scan does not reach the endpoints.'
        );
    }

    /**
     * @return list<string>
     */
    private function endpointFiles(): array
    {
        $files = glob(self::API_DIR . '/*.php') ?: [];

        // The previous version globbed api/*/*.php and then called glob() on the
        // files it received, which yields false — so the guard walked one
        // directory level only and never looked inside api/pages/ or
        // api/entries/, where an endpoint can call a class the alias list did
        // not register.
        $walker = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::API_DIR, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($walker as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return array_values(array_unique($files));
    }

    /**
     * A bare `Locale::` call is only allowed when the file imports the gestalt
     * class; fully qualified calls (\gestalt\Locale::) are fine as well.
     */
    private function assertQualifiedUsage(string $source, string $alias, string $file): void
    {
        if (!$this->bareUseWithoutImport($source, $alias)) {
            return;
        }
        $bareCalls = substr_count(str_replace('\\gestalt\\' . $alias . '::', '', $source), $alias . '::');
        $this->fail(
            sprintf(
                '%s: %d bare "%s::" calls without "use gestalt\\%s;". The global name is owned by a loaded extension — the call would land on the wrong class.',
                basename($file),
                $bareCalls,
                $alias,
                $alias
            )
        );
    }

    /**
     * The collision shape: a bare `Name::` use the file does not bind to the
     * gestalt class by import. The FQCN form (\gestalt\Name::) resolves on its
     * own and is not counted as bare.
     */
    private function bareUseWithoutImport(string $source, string $alias): bool
    {
        $bareCalls = substr_count(str_replace('\\gestalt\\' . $alias . '::', '', $source), $alias . '::');
        if ($bareCalls === 0) {
            return false;
        }

        return !str_contains($source, "use gestalt\\{$alias};");
    }

    /**
     * gestalt class names whose bare global form is already owned by a loaded
     * internal class — read off the declared names, not off a bootstrap list
     * that no longer exists.
     *
     * @return list<string>
     */
    private function collidingGestaltNames(): array
    {
        return array_values(array_filter(
            $this->gestaltClassNames(),
            static function (string $name): bool {
                if (!class_exists($name, false)) {
                    return false;
                }

                return (new ReflectionClass($name))->getExtension() !== null;
            }
        ));
    }

    /**
     * Classes declared in the root gestalt namespace — core, modules and
     * extensions. Sub-namespaced classes (gestalt\utils\…) are always reached
     * through an import, so they are out of scope here.
     *
     * @return list<string>
     */
    private function gestaltClassNames(): array
    {
        $root = dirname(self::API_DIR);
        $classes = [];
        foreach (['core', 'modules', 'extensions'] as $dir) {
            $walker = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($walker as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $source = (string) file_get_contents($file->getPathname());
                if (!preg_match('/^namespace\s+gestalt\s*;/m', $source)) {
                    continue;
                }
                if (preg_match_all('/^(?:final |abstract )?class\s+([A-Z][A-Za-z0-9_]*)/m', $source, $found)) {
                    $classes = array_merge($classes, $found[1]);
                }
            }
        }
        sort($classes);

        return array_values(array_unique($classes));
    }

    /**
     * Line comments, block comments and interpolated "#{$…}" spans cannot be
     * executed. api/pages/blueprint.php carries the phrase
     * "not Blueprint::export()" in a comment, so without this the guard would
     * flag prose. String literals are deliberately NOT stripped: an apostrophe
     * anywhere in a file would pair with the next one and swallow the code in
     * between, and error text such as 'Blueprint validation failed.' contains no
     * "::" to match anyway.
     */
    private function stripInertText(string $source): string
    {
        $stripped = (string) preg_replace('#/\*.*?\*/#s', '', $source);
        // Deliberately not "#…#" as delimiter: the pattern matches a leading "#",
        // PHP reads that as the closing delimiter ("Unknown modifier ')'"),
        // preg_replace() returns null and every file comes back empty.
        $stripped = (string) preg_replace('/^[ \t]*(\/\/|#).*$/m', '', $stripped);

        return (string) preg_replace('/#\{[^}]*\}/', '', $stripped);
    }
}
