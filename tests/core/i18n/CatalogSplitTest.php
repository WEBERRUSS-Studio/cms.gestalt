<?php

declare(strict_types=1);

namespace gestalt\tests\core\i18n;

use gestalt\Translator;
use PHPUnit\Framework\TestCase;

/**
 * Catalog-Split-Tests (E22).
 *
 * Die Uebersetzungs-Kataloge sind getrennt: panel/translations/{locale}.json
 * fuer das Admin-Panel, site/translations/{locale}.json fuer die Frontend-
 * Templates. Der Split ist nur so lange wahr, wie ihn jemand prueft - dieser
 * Test leitet die Nutzung aus dem Quellbaum ab und verlangt, dass jeder
 * referenzierte Schluessel in dem Katalog liegt, dessen Leser ihn holt.
 *
 * Er prueft drei Dinge, die einzeln leicht kaputtgehen:
 *   1. ein Panel-String, der in den Site-Katalog rutscht (Panel sieht ihn nicht),
 *   2. ein Site-String, der im Panel-Katalog landet (Seite sieht ihn nicht),
 *   3. ein Schluessel, der bei der Pflege ganz verloren geht.
 */
class CatalogSplitTest extends TestCase
{
    private const LOCALES = ['en', 'de'];

    /**
     * Schluessel, die bewusst in beiden Katalogen stehen. Duplikate sind hier
     * kein Drift, sondern der Preis dafuer, dass jeder Katalog in seinem Scope
     * eigenstaendig ist - aber sie muessen benannt sein, sonst entstehen sie
     * still durch Copy-Paste.
     */
    private const SHARED = [
        'username', 'password', 'nav-pages', 'nav-files', 'nav-trash', 'confirm-title',
        'page-title', 'locale-switcher', 'panel.dashboard', 'translations', 'client',
        'translated', 'loading', 'extension.activated', 'extension.deactivated', 'page.delete',
        'translation-missing',
    ];

    private static ?array $scanned = null;

    /**
     * Alle t()-Argumente im Quellbaum, nach Leser sortiert.
     *
     * Nur echte Aufrufe, nicht jede vorkommende Zeichenkette: 'password' steht
     * auch als type="password" in Panel-Markup, und ein Test, der daraus eine
     * Katalog-Forderung ableitet, meldet Fehler, die keine sind.
     *
     * @return array{panel: string[], other: string[]}
     */
    private static function scan(): array
    {
        if (self::$scanned !== null) {
            return self::$scanned;
        }

        $panel = [];
        $other = [];
        $root = BASE_PATH;

        $files = [];
        $walk = static function (string $dir) use (&$walk, &$files): void {
            if (!is_dir($dir)) {
                return;
            }
            foreach (scandir($dir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..' || in_array($entry, ['node_modules', 'vendor', '.git', 'runtime', '.agents'], true)) {
                    continue;
                }
                $path = $dir . '/' . $entry;
                if (is_dir($path)) {
                    $walk($path);
                } elseif (preg_match('/\.(php|js)$/', $entry)) {
                    $files[] = $path;
                }
            }
        };
        foreach (['panel', 'site', 'core', 'api', 'extensions'] as $sub) {
            $walk($root . '/' . $sub);
        }
        $files[] = $root . '/index.php';

        foreach ($files as $file) {
            $src = (string) file_get_contents($file);
            $keys = [];
            // PHP: t('key') / __('key') / Translator::translate('key')
            if (preg_match_all("/\b(?:t|__|translate)\s*\(\s*'([a-z0-9][a-z0-9._-]*)'/", $src, $m)) {
                $keys = array_merge($keys, $m[1]);
            }
            // JS: i18n.t("key") / t("key")
            if (preg_match_all('/\bt\s*\(\s*"([a-z0-9][a-z0-9._-]*)"/', $src, $m)) {
                $keys = array_merge($keys, $m[1]);
            }
            if (preg_match_all("/\bt\s*\(\s*'([a-z0-9][a-z0-9._-]*)'/", $src, $m)) {
                $keys = array_merge($keys, $m[1]);
            }
            // Markup attributes: data-i18n="key" and data-i18n-attr="attr:key".
            // E38 made these resolve after every render, so a key that exists only as
            // an attribute and not in the catalog no longer keeps its English fallback -
            // it renders the raw key in the DOM (measured: heading.trash_empty_desc).
            if (preg_match_all('/data-i18n(?:-attr)?="(?:[a-zA-Z-]+:)?([a-z0-9][a-z0-9._-]*)"/', $src, $m)) {
                $keys = array_merge($keys, $m[1]);
            }

            $rel = substr($file, strlen($root) + 1);
            $target = str_starts_with($rel, 'panel/') ? 'panel' : 'other';
            foreach ($keys as $k) {
                if ($target === 'panel') {
                    $panel[$k] = true;
                } else {
                    $other[$k] = true;
                }
            }
        }

        self::$scanned = [
            'panel' => array_keys($panel),
            'other' => array_keys($other),
        ];
        return self::$scanned;
    }

    /** @return array<string, string> */
    private static function catalog(string $dir, string $locale): array
    {
        $file = BASE_PATH . '/' . $dir . '/translations/' . $locale . '.json';
        if (!is_file($file)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($file), true);
        return is_array($decoded) ? $decoded : [];
    }

    public function testBothCatalogsExistAndParse(): void
    {
        foreach (self::LOCALES as $locale) {
            $this->assertNotEmpty(self::catalog('panel', $locale), "panel/translations/{$locale}.json fehlt oder ist leer");
            $this->assertNotEmpty(self::catalog('site', $locale), "site/translations/{$locale}.json fehlt oder ist leer");
        }
    }

    public function testEveryPanelReferenceResolvesInThePanelCatalog(): void
    {
        foreach (self::LOCALES as $locale) {
            $catalog = self::catalog('panel', $locale);
            $missing = array_values(array_diff(self::scan()['panel'], array_keys($catalog)));
            $this->assertSame(
                [],
                $missing,
                "Panel-Code fragt diese Schluessel ab, aber der Panel-Katalog ({$locale}) kennt sie nicht"
            );
        }
    }

    public function testEverySiteCoreApiReferenceResolvesInTheSiteCatalog(): void
    {
        foreach (self::LOCALES as $locale) {
            $catalog = self::catalog('site', $locale);
            $missing = array_values(array_diff(self::scan()['other'], array_keys($catalog)));
            $this->assertSame(
                [],
                $missing,
                "Site/Core/API-Code fragt diese Schluessel ab, aber der Site-Katalog ({$locale}) kennt sie nicht"
            );
        }
    }

    public function testEnAndDeCoverTheSameKeysInEachCatalog(): void
    {
        foreach (['panel', 'site'] as $dir) {
            $en = array_keys(self::catalog($dir, 'en'));
            $de = array_keys(self::catalog($dir, 'de'));
            $this->assertSame([], array_diff($en, $de), "{$dir}: de.json fehlen Schluessel aus en.json");
            $this->assertSame([], array_diff($de, $en), "{$dir}: de.json enthaelt Schluessel, die en.json nicht hat");
        }
    }

    public function testNoKeyIsLostByTheSplit(): void
    {
        // Jeder referenzierte Schluessel muss in mindestens einem Katalog stehen.
        $union = array_keys(array_merge(
            self::catalog('panel', 'en'),
            self::catalog('site', 'en')
        ));
        $referenced = array_unique(array_merge(self::scan()['panel'], self::scan()['other']));
        $missing = array_values(array_diff($referenced, $union));
        $this->assertSame([], $missing, 'diese referenzierten Schluessel existieren in keinem Katalog');
    }

    public function testDuplicationIsLimitedToTheNamedSharedKeys(): void
    {
        foreach (self::LOCALES as $locale) {
            $panel = array_keys(self::catalog('panel', $locale));
            $site = array_keys(self::catalog('site', $locale));
            $overlap = array_values(array_intersect($panel, $site));
            sort($overlap);
            $expected = self::SHARED;
            sort($expected);
            $this->assertSame($expected, $overlap, 'Schluessel stehen in beiden Katalogen, ohne benannt zu sein');
        }
    }

    /**
     * Ein Schluessel gilt als erreichbar, wenn er seinen Katalog-Wert liefert -
     * nicht, wenn translate() ihn unveraendert zurueckgibt. "nicht gefunden"
     * sieht aus wie der Schluessel selbst; das waere als Nachweis unbrauchbar.
     *
     * @return array{0: string, 1: string}
     */
    /**
     * Erster Schluessel aus $allowedKeys, dessen Wert sich vom Schluesselnamen
     * unterscheidet - nur der ist ein Nachweis.
     *
     * @param array<string, string> $catalog
     * @param string[]              $allowedKeys
     * @return array{0: string, 1: string}
     */
    private function probe(array $catalog, array $allowedKeys): array
    {
        foreach ($allowedKeys as $key) {
            $value = $catalog[$key] ?? null;
            if (!is_string($value) || $value === $key) {
                continue;
            }
            return [$key, $value];
        }
        $this->fail('kein probebarer Schluessel (Wert gleich Schluesselname) in diesem Katalog');
    }

    public function testScopeSelectsTheCatalogTheRequestReads(): void
    {
        $panelCatalog = self::catalog('panel', 'en');
        $siteCatalog = self::catalog('site', 'en');
        $panelOnly = array_values(array_diff(array_keys($panelCatalog), array_keys($siteCatalog)));
        $siteOnly = array_values(array_diff(array_keys($siteCatalog), array_keys($panelCatalog)));
        $this->assertNotEmpty($panelOnly);
        $this->assertNotEmpty($siteOnly);

        [$panelKey, $panelValue] = $this->probe($panelCatalog, $panelOnly);
        [$siteKey, $siteValue] = $this->probe($siteCatalog, $siteOnly);

        try {
            Translator::setScope(Translator::SCOPE_PANEL);
            Translator::load('en');
            $this->assertSame($panelValue, Translator::translate($panelKey), 'Panel-Schluessel war im Panel-Scope nicht erreichbar');
            $this->assertNotSame($siteValue, Translator::translate($siteKey), 'Site-Schluessel war im Panel-Scope erreichbar');

            Translator::setScope(Translator::SCOPE_SITE);
            Translator::load('en');
            $this->assertSame($siteValue, Translator::translate($siteKey), 'Site-Schluessel war im Site-Scope nicht erreichbar');
            $this->assertNotSame($panelValue, Translator::translate($panelKey), 'Panel-Schluessel war im Site-Scope erreichbar');
        } finally {
            // Zurueck auf den unspezifischen Default, damit andere Tests nicht
            // von der Scope-Umstellung dieses Tests abhaengen.
            Translator::setScope(Translator::SCOPE_BOTH);
            Translator::load('en');
        }
    }

    public function testPanelPayloadIsSmallerThanTheWholeCatalogPair(): void
    {
        $panel = count(self::catalog('panel', 'en'));
        $site = count(self::catalog('site', 'en'));
        $this->assertLessThan($panel + $site, $panel, 'der Panel-Katalog enthaelt weiterhin alles');
        $this->assertLessThan($panel + $site, $site, 'der Site-Katalog enthaelt weiterhin alles');
    }
}
