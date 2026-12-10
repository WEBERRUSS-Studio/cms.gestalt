<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Guard for the class aliases created by api/bootstrap.php.
 *
 * The endpoints run in the global namespace and reach core classes without a
 * `use` statement (`Auth::`, `Locale::`, …) because api/bootstrap.php registers
 * aliases for them. That silently breaks as soon as a PHP extension already
 * owns the global name: ext-intl ships `Locale`, the alias is skipped, and the
 * call lands on the internal class.
 *
 * Invariant: if an alias name collides with an internal class, no endpoint may
 * rely on the alias for it — it has to import `gestalt\<Name>` explicitly.
 * This is exactly what the E2E suite (tests/e2e) hit on 2026-09-15 in
 * api/pages|collections|entries/index.php and api/locales/ui.php.
 *
 * ARCH-11 instalment 17 (2026-12-10) retired the live witness: `Locale` left
 * the alias seam — every endpoint already imported it or wrote the FQCN — so
 * the live seam may hold no colliding name today. The live guard stays, it
 * fires the moment one enters, and the fixture test proves the guard still
 * bites without a live witness — instalment 10's way, the proof outlives the
 * witness.
 */
final class ApiGlobalAliasTest extends TestCase
{
    /* Typed class constants need PHP 8.3; this project supports PHP 8.1+. */
    private const BOOTSTRAP = __DIR__ . '/../../api/bootstrap.php';
    private const API_DIR = __DIR__ . '/../../api';
    private const FIXTURE = __DIR__ . '/../tmp/api-global-alias-fixture';

    protected function tearDown(): void
    {
        // The scratch seam bootstrap of the fixture test (0014/0016 shape —
        // the scratch tree under tests/tmp is shared, leftovers mislead).
        $file = self::FIXTURE . '/bootstrap.php';
        if (is_file($file)) {
            unlink($file);
            @rmdir(self::FIXTURE);
        }
        parent::tearDown();
    }

    public function testAliasNamesCollidingWithInternalClassesAreNeverUsedUnqualified(): void
    {
        // The live guard: scan the live seam, refuse any endpoint that relies
        // on the alias of a colliding name. Since instalment 17 the live seam
        // may hold none — that is not vacuity hiding a broken guard, it is the
        // witness having left; the fixture test below pins that the mechanism
        // bites.
        $colliding = $this->collidingAliases();

        foreach ($this->endpointFiles() as $file) {
            $source = (string) file_get_contents($file);
            foreach ($colliding as $alias) {
                $this->assertQualifiedUsage($source, $alias, $file);
            }
        }
    }

    public function testTheCollisionGuardBitesOnACollidingFixtureName(): void
    {
        // `Locale` is the fixture because it is the real hazard: ext-intl owns
        // the global name — the 2026-09-15 E2E failure this file exists for —
        // and the live seam no longer supplies a witness for it. A scratch
        // seam naming Locale must produce the collision, and the guard's
        // three usage shapes must read as documented.
        $colliding = $this->collidingAliases($this->fixtureSeam(['Locale']));
        $this->assertSame(
            ['Locale'],
            $colliding,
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
     * A scratch bootstrap declaring exactly these seam names — the $path
     * seam instalment 10 put on CoreBoundaryTest::aliasSeam(), same shape.
     *
     * @param list<string> $names
     */
    private function fixtureSeam(array $names): string
    {
        @mkdir(self::FIXTURE, 0777, true);
        $quoted = implode("', '", $names);
        file_put_contents(
            self::FIXTURE . '/bootstrap.php',
            "<?php\n\$gestaltApiAliases = ['{$quoted}'];\n"
        );

        return self::FIXTURE . '/bootstrap.php';
    }

    /**
     * Alias names that already exist as an internal class before aliasing.
     *
     * @return list<string>
     */
    private function collidingAliases(?string $bootstrapPath = null): array
    {
        $source = (string) file_get_contents($bootstrapPath ?? self::BOOTSTRAP);
        $this->assertMatchesRegularExpression('/\$gestaltApiAliases = \[/', $source, 'Alias list not found in api/bootstrap.php.');

        preg_match('/\$gestaltApiAliases = \[(.*?)\];/s', $source, $block);
        preg_match_all("/'([A-Za-z_]+)'/", (string) ($block[1] ?? ''), $names);

        return array_values(array_filter(
            $names[1],
            static function (string $name): bool {
                if (!class_exists($name, false)) {
                    return false;
                }
                return (new ReflectionClass($name))->getExtension() !== null;
            }
        ));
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
        // api/entries/, where an endpoint can call a class the alias list does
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
                '%s: %d bare "%s::" calls without "use gestalt\\%s;". The bootstrap alias is not created when an extension already owns that global name.',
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
     * Every core class an endpoint calls without a namespace prefix has to be
     * resolvable at runtime: api/bootstrap.php registers an alias for it, or the
     * file imports gestalt\<Name> itself. A name that is neither is a
     * "Class not found" error as soon as that branch runs — /api/search.php died
     * on exactly this with QueryParser, and the panel only showed an empty search
     * dropdown, which is how the E2E suite caught it.
     */
    public function testUnqualifiedCoreClassCallsAreAliasedOrImported(): void
    {
        $aliases = $this->aliasNames();
        $coreClasses = $this->coreClassNames();
        $this->assertNotEmpty($coreClasses, 'No core classes discovered — this test proves nothing.');

        $checked = 0;
        foreach ($this->endpointFiles() as $file) {
            $source = (string) file_get_contents($file);
            $scan = $this->stripInertText($source);

            // Fully qualified calls resolve on their own and must not be read as
            // a bare one; removing them first keeps the pattern free of
            // backslash-heavy lookarounds.
            foreach ($coreClasses as $class) {
                $scan = str_replace('\\gestalt\\' . $class . '::', '', $scan);
            }

            preg_match_all('/([A-Z][A-Za-z0-9_]*)::/', $scan, $calls);
            if ($calls[1] === []) {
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

            foreach (array_unique($calls[1]) as $class) {
                if (!in_array($class, $coreClasses, true)) {
                    continue;
                }
                $checked++;
                $this->assertTrue(
                    in_array($class, $aliases, true) || in_array($class, $imported, true),
                    sprintf(
                        '%s calls %s:: but api/bootstrap.php registers no alias for it and the file has no "use gestalt\\%s;".',
                        substr((string) strrpos($file, '/api/'), 5),
                        $class,
                        $class
                    )
                );
            }
        }

        $this->assertGreaterThan(
            20,
            $checked,
            'Only ' . $checked . ' call sites were checked — the scan does not reach the endpoints.'
        );
    }

    /**
     * The names api/bootstrap.php turns into global aliases.
     *
     * @return list<string>
     */
    private function aliasNames(): array
    {
        $source = (string) file_get_contents(self::BOOTSTRAP);
        preg_match('/\$gestaltApiAliases = \[(.*?)\];/s', $source, $block);
        preg_match_all("/'([A-Za-z0-9_]+)'/", (string) ($block[1] ?? ''), $names);

        return $names[1];
    }

    /**
     * Classes declared in the root gestalt namespace — the ones the alias list
     * covers. Sub-namespaced classes (gestalt\utils\…) are always reached
     * through an import, so they are out of scope here.
     *
     * @return list<string>
     */
    private function coreClassNames(): array
    {
        $coreDir = dirname(self::API_DIR) . '/core';
        $classes = [];
        $walker = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($coreDir, \FilesystemIterator::SKIP_DOTS)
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
