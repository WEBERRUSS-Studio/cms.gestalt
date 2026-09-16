<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Vertrag zwischen api/-Endpunkten und den Core-Klassen.
 *
 * Die Endpunkte laufen im Global-Namespace, haben keine Typisierung und
 * kennen die Core-Klassen nur über die Aliase aus api/bootstrap.php. Ein
 * falscher Methodenname ist dort kein Streik beim Schreiben, sondern ein
 * HTTP 500 im Panel. Die E2E-Suite (tests/e2e) hat 2026-09-15 vier solcher
 * Stellen erwischt:
 *   Collection::title()   → /api/blueprints/* lieferte 500
 *   Auth::getCurrentUser()→ /api/revisions/restore.php lieferte 500
 *   Entry::data()         → Sammlungssuche mit Suchbegriff: 500 (Warnung im foreach)
 *   Entry::update()       → Revision-Restore meldete Erfolg, schrieb aber nie
 *
 * Geprüft werden Klassen OHNE __call(): bei Entry/Page ist ein unbekannter
 * Methodenname laut Doku ein Feldzugriff ($page->title() → content->get()),
 * eine Prüfung dort wäre eine Fehlpositiv-Schleuder. Die Entry/Page-Fälle
 * stehen als Szenarien in der E2E-Suite.
 */
final class ApiEndpointContractTest extends TestCase
{
    /** Klassen, deren unbekannte Methode ein harter Fatal ist (kein __call). */
    private const STRICT_CLASSES = [
        '$collection' => \gestalt\Collection::class,
        '$bp' => \gestalt\Blueprint::class,
    ];

    public function testInstanceCallsOnStrictClassesExist(): void
    {
        $problems = [];

        foreach ($this->endpointFiles() as $file) {
            $lines = explode("\n", (string) file_get_contents($file));
            foreach ($lines as $index => $line) {
                $code = $this->codeOnly($line);
                if ($code === '') {
                    continue;
                }
                foreach (self::STRICT_CLASSES as $variable => $class) {
                    $problems = array_merge(
                        $problems,
                        $this->missingMethods($code, $variable, $class, $index + 1, $file)
                    );
                }
            }
        }

        $this->assertSame([], $problems, implode("\n  ", $problems));
    }

    /**
     * Statische Aufrufe der gealiaseten Core-Klassen: `Auth::x()` muss x() haben.
     */
    public function testStaticCallsOnAliasedCoreClassesExist(): void
    {
        $problems = [];
        $aliases = $this->bootstrapAliases();

        foreach ($this->endpointFiles() as $file) {
            $lines = explode("\n", (string) file_get_contents($file));
            foreach ($lines as $index => $line) {
                $code = $this->codeOnly($line);
                if ($code === '') {
                    continue;
                }
                foreach ($aliases as $alias) {
                    $problems = array_merge($problems, $this->missingStaticCalls($code, $alias, $index + 1, $file));
                }
            }
        }

        $this->assertSame([], $problems, implode("\n  ", $problems));
    }

    /**
     * @return list<string>
     */
    private function missingMethods(string $line, string $variable, string $class, int $number, string $file): array
    {
        $pattern = '/' . preg_quote($variable, '/') . '\s*->\s*([a-zA-Z_]\w*)\s*\(/';
        if (!preg_match_all($pattern, $line, $hits)) {
            return [];
        }

        return $this->reportUnknown($hits[1], $class, $number, $file, $class . '::$' . $variable);
    }

    /**
     * @return list<string>
     */
    private function missingStaticCalls(string $line, string $alias, int $number, string $file): array
    {
        $class = 'gestalt\\' . $alias;
        if (!class_exists($class)) {
            return [];
        }

        $pattern = '/(?<![\w\\\\])' . preg_quote($alias, '/') . '::([a-zA-Z_]\w*)\s*\(/';
        if (!preg_match_all($pattern, $line, $hits)) {
            return [];
        }

        return $this->reportUnknown($hits[1], $class, $number, $file, $alias . '::');
    }

    /**
     * @param list<string> $methods
     * @return list<string>
     */
    private function reportUnknown(array $methods, string $class, int $number, string $file, string $label): array
    {
        $problems = [];
        foreach (array_unique($methods) as $method) {
            if (!method_exists($class, $method)) {
                $problems[] = sprintf('%s:%d — %s%s() existiert nicht', $this->relative($file), $number, $label, $method);
            }
        }
        return $problems;
    }

    /**
     * Alias-Namen aus api/bootstrap.php (dort gepflegt, hier nicht dupliziert).
     *
     * @return list<string>
     */
    private function bootstrapAliases(): array
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/api/bootstrap.php');
        preg_match('/\$gestaltApiAliases = \[(.*?)\];/s', $source, $block);
        preg_match_all("/'([A-Za-z_]+)'/", (string) ($block[1] ?? ''), $names);
        return $names[1];
    }

    /**
     * Nur Code, keine Kommentare — die Endpunkte erklären in ihren Kommentaren
     * selbst, welche Methode gefehlt hat, und der Scanner würde sich erwischen.
     */
    private function codeOnly(string $line): string
    {
        $trimmed = ltrim($line);
        if ($trimmed === '' || preg_match('~^(//|#|\*|/\*)~', $trimmed) === 1) {
            return '';
        }

        // Zeilenende-Kommentar entfernen, aber nicht »http://« in einem String.
        $position = strpos($line, '//');
        if ($position !== false && substr_count($line, '"', 0, $position) % 2 === 0
            && substr_count($line, "'", 0, $position) % 2 === 0) {
            $line = substr($line, 0, $position);
        }
        return rtrim($line);
    }

    private function relative(string $file): string
    {
        return str_replace(dirname(__DIR__, 2) . '/', '', $file);
    }

    /**
     * @return list<string>
     */
    private function endpointFiles(): array
    {
        $root = dirname(__DIR__, 2);
        $files = array_merge(glob($root . '/api/*.php') ?: [], glob($root . '/api/*/*.php') ?: []);
        return array_values(array_filter($files, static fn ($file): bool => is_file($file) && basename($file) !== 'bootstrap.php'));
    }
}
