<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Entry;
use gestalt\tests\TestCase;

/**
 * A global class must be written `\DateTime`, not `DateTime` (review 2026-12-07).
 *
 * Every file under core/ and modules/ is in `namespace gestalt`, where an
 * unqualified class name resolves to `gestalt\Something`. PHP compiles
 * `catch (Throwable $e)` happily — it just refers to a class that does not
 * exist, so the catch NEVER matches and the exception walks past the handler
 * that was written to contain it. A return type of `string|DateTime` is the
 * mirror image: the function fatals with a TypeError the moment it returns the
 * object its own docblock promises.
 *
 * Two live instances, both pre-existing and both found while this change
 * tightened the provider contract — nothing in the repository could report
 * them because no static analyser is configured (composer.json: PHPUnit only;
 * CI runs php -l, PHPUnit, Jest, Playwright, which parse but do not resolve).
 * The pins below keep the fixed ones fixed and scan for the class of mistake.
 */
final class NamespaceRelativeGlobalTypeTest extends TestCase
{
    /**
     * The global classes this codebase catches or returns unqualified would be
     * a bug. A file that imports the name with `use X;` is correct and skipped.
     */
    private const GLOBALS = [
        'Throwable', 'Error', 'TypeError', 'ArgumentCountError', 'Exception',
        'RuntimeException', 'LogicException', 'InvalidArgumentException',
        'DomainException', 'UnexpectedValueException', 'JsonException',
        'ValueError', 'DateTime', 'DateTimeImmutable',
    ];

    public function testEntryDateWithoutFormatReturnsTheGlobalDateTime(): void
    {
        // Construction as tests/modules/content/EntryTest.php does it:
        // (directory, filename, ?Collection) — a dated filename so date()
        // reaches the branch its docblock promises.
        $dir = BASE_PATH . '/tests/tmp/zz-global-types-' . substr(md5(uniqid('', true)), 0, 8);
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/2024-06-15.probe.md', "---\ntitle: Probe\n---\nBody.\n");

        try {
            $entry = new Entry($dir, '2024-06-15.probe.md');
            $date = $entry->date();
        } finally {
            @unlink($dir . '/2024-06-15.probe.md');
            @rmdir($dir);
        }

        $this->assertInstanceOf(\DateTime::class, $date, 'date() without a format promises a DateTime — with a namespace-relative type it fataled instead');
    }

    public function testEntryDateReturnTypeNamestheGlobalDateTime(): void
    {
        $type = (new \ReflectionMethod(Entry::class, 'date'))->getReturnType();

        $this->assertInstanceOf(\ReflectionUnionType::class, $type);
        $names = array_map(static fn (\ReflectionType $t): string => (string) $t, $type->getTypes());
        $this->assertContains('DateTime', $names, 'the declared union must name \DateTime, not gestalt\DateTime: ' . implode('|', $names));
        $this->assertNotContains('gestalt\DateTime', $names);
    }

    public function testNoNamespacedFileCatchesAGlobalClassItDoesNotImport(): void
    {
        $offenders = [];

        foreach ($this->phpFiles() as $file) {
            $source = (string) file_get_contents($file);
            if (!preg_match('/^namespace\s+[a-z0-9_\\\\]+;/m', $source)) {
                continue;
            }

            foreach (self::GLOBALS as $global) {
                if (preg_match('/^use\s+\\\\?' . $global . '(?:\s|;)/m', $source)) {
                    continue; // imported: the unqualified name is correct here
                }
                if (preg_match('/catch\s*\(\s*' . $global . '\s+\$/', $source)) {
                    $offenders[] = basename($dir = dirname($file)) . '/' . basename($file)
                        . ' catch (' . $global . ' …) — resolves to ' . $this->namespaceOf($source) . '\\' . $global . ', so the catch never matches';
                }
            }
        }

        $this->assertSame([], $offenders, "unqualified global in a namespaced catch:\n" . implode("\n", $offenders));
    }

    private function namespaceOf(string $source): string
    {
        preg_match('/^namespace\s+([a-z0-9_\\\\]+);/m', $source, $m);

        return $m[1] ?? '<global>';
    }

    /** @return list<string> */
    private function phpFiles(): array
    {
        $files = [];
        foreach ([BASE_PATH . '/core', BASE_PATH . '/modules'] as $root) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }
        sort($files);

        return $files;
    }
}
