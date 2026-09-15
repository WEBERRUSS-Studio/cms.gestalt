<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use ReflectionClass;
use PHPUnit\Framework\TestCase;

/**
 * Regressions-Schutz für die Klassen-Aliase aus api/bootstrap.php.
 *
 * Die Endpunkte laufen im Global-Namespace und greifen ohne `use`-Statement
 * auf `Auth::`, `Locale::` … zu, weil api/bootstrap.php Aliase anlegt. Legt
 * eine PHP-Extension bereits eine globale Klasse mit diesem Namen an
 * (ext-intl liefert `Locale`), wird der Alias übersprungen — und Aufrufe
 * landen auf der Internal-Klasse mit "Call to undefined method".
 *
 * Invariante: Kollidiert ein Alias-Name mit einer internen Klasse, darf ihn
 * kein Endpunkt per Alias benutzen; er muss `use gestalt\<Name>;` schreiben.
 * Genau dieser Fall hat die E2E-Suite 2026-09-15 auf dem Panels-Stack
 * umgehauen (api/pages|collections|entries/index.php, api/locales/ui.php).
 */
final class ApiGlobalAliasTest extends TestCase
{
    private const string BOOTSTRAP = __DIR__ . '/../../api/bootstrap.php';
    private const string API_DIR = __DIR__ . '/../../api';

    public function testAliasNamesCollidingWithInternalClassesAreNeverUsedUnqualified(): void
    {
        $colliding = $this->collidingAliases();
        $this->assertNotSame([], $colliding, 'Erwartet mindestens einen kollidierenden Alias (Locale via ext-intl) — sonst ist der Test wertlos.');

        foreach ($this->endpointFiles() as $file) {
            $source = (string) file_get_contents($file);
            foreach ($colliding as $alias) {
                $this->assertQualifiedUsage($source, $alias, $file);
            }
        }
    }

    /**
     * Alias-Namen, die schon vor der Alias-Erzeugung als interne Klasse existieren.
     *
     * @return list<string>
     */
    private function collidingAliases(): array
    {
        $source = (string) file_get_contents(self::BOOTSTRAP);
        $this->assertMatchesRegularExpression('/\$gestaltApiAliases = \[/', $source, 'Alias-Liste in api/bootstrap.php nicht gefunden.');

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
        foreach (glob(self::API_DIR . '/*/*.php') ?: [] as $subDir) {
            $files = array_merge($files, glob($subDir) ?: []);
        }
        return $files;
    }

    /**
     * Ein nackter `Locale::`-Aufruf ist nur erlaubt, wenn die Datei die
     * gestalt-Klasse explizit importiert. Vollständig qualifizierte Aufrufe
     * (\gestalt\Locale::) sind in Ordnung, \Locale:: (global) ist es nicht.
     */
    private function assertQualifiedUsage(string $source, string $alias, string $file): void
    {
        $bareCalls = substr_count(str_replace('\\gestalt\\' . $alias . '::', '', $source), $alias . '::');
        if ($bareCalls === 0) {
            return;
        }

        $hasImport = str_contains($source, "use gestalt\\{$alias};");
        $this->assertTrue(
            $hasImport,
            sprintf(
                '%s: %d nackte „%s::“-Aufrufe ohne „use gestalt\\%s;“. Der Bootstrap-Alias greift nicht, wenn die Extension den globalen Namen bereits belegt.',
                basename($file),
                $bareCalls,
                $alias,
                $alias
            )
        );
    }
}
