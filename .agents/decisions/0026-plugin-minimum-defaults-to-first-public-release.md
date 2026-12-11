# 0026. Ein Plugin ohne deklariertes Versionsminimum meint das erste öffentliche Release

- **Datum:** 2026-11-26
- **Status:** `accepted`
- **Kontext:** `core/plugins/plugin.php` (`minimumCmsVersion()`, `isCompatible()`), `core/plugins/manifest-validator.php`, `tests/bootstrap.php`, `tests/core/plugins/{PluginManifestVersionTest,PluginHookLoadOnceTest,PluginHookUnregisterTest,PluginLifecycleHookTest}.php`; vorausgehend: Decision [0023](0023-first-public-release-is-0-1-0.md) (`0.1.0` ist das erste öffentliche Release)

## Entscheidung

1. **Das Standard-Minimum für ein Manifest ohne `gestalt_min_version` ist `0.1.0`** — die Version des ersten öffentlichen Releases. Ein optionales Feld darf keine Installation ausschließen.
2. **Die Testsuite läuft mit definierter `GESTALT_VERSION`** (`tests/bootstrap.php` lädt `core/version.php`). Das Kompatibilitäts-Gate gilt damit in jedem Test, genau wie in Produktion.

## Kontext — was gemessen wurde

Aufgedeckt hat das ein Nebeneffekt eines neuen Release-Artefakt-Tests. `Plugin::isCompatible()` lautet:

```php
if (defined('GESTALT_VERSION')) { … VersionComparator::satisfies($cmsVersion, '>=' . $minVersion); }
return true;                      // fehlt die Konstante: durchgewinkt
```

In Produktion ist der Branch tot — `index.php:122` und `api/bootstrap.php:100` laden `core/version.php` auf jedem Request. In der Suite war er **der** Normalfall: Die Konstante fehlte, also lief das Gate in keinem Test — außer in dem einen, der sie selbst nachlud. Damit entschied die **Reihenfolge**, ob ein Fixture aktivierbar war: `tests/core/ReleaseArtifactTest.php` wird vor `tests/core/plugins/` besucht (`R` < `p`), lud die Konstante — und 7 Plugin-Tests fielen rot mit `Plugin is not compatible with this CMS version. Requires 1.0.0.`, ohne dass ihre Klasse etwas getan hätte. Ohne meinen Test liefen sie, weil nie jemand die Konstante definierte.

Darunter lag der eigentliche Produktfehler: `minimumCmsVersion()` defaultet auf `?? '1.0.0'`, während `ManifestValidator:138` das Feld als **optional** führt („`gestalt_min_version` (optional, SemVer)") — der Docblock in `plugin.php` behauptete dagegen, der Validator *erzwing*e es. Nach dem Reset auf die 0.x-Linie (0023) bedeutet `1.0.0` als Boden: **jedes Plugin, das das optionale Feld weglässt, lässt sich nicht aktivieren** (`satisfies('0.1.0', '>= 1.0.0')` ist `false`). Sichtbar wurden die drei Fixtures, die `1.0.0`/`1.2.0` hartgesetzt hatten — eines davon über den Legacy-Alias `minimum_cms_version`, den ein grep auf `gestalt_min_version` nicht findet.

## Konsequenzen

- **Ein Plugin ohne deklariertes Minimum aktiviert auf jedem `0.x` und später.** Praktisch dasselbe wie „kein Gate", aber ohne Verzweigung, ohne Typwechsel an `minimumCmsVersion(): string`, und der Boden ist eine echte Version statt einer Sonderform.
- **Der Widerspruch zwischen Validator und Docblock ist aufgelöst** — der Docblock sagt jetzt, was der Validator tut: Format prüfen, wenn das Feld da ist; das Feld selbst ist optional.
- **Die Suite kann sich nicht mehr hinter dem Fallback verstecken.** `tests/bootstrap.php` lädt `core/version.php`; Fixture-Minima müssen zur Core-Linie passen, sonst fallen sie — deterministisch, nicht folgenabhängig. Die zwei `gestalt_min_version`-Fixtures und ein `minimum_cms_version`-Fixture wurden auf `0.1.0` gezogen (bewusst Alias gelassen, damit der Legacy-Pfad mitläuft); das `99.0.0`-Fixture bleibt, weil es die Ablehnung prüft. `testIsCompatibleUsesTheCanonicalField` lädt die Konstante nicht mehr selbst.
- **Der `return true`-Fallback bleibt** (Bewusst nicht auf fail-closed gestellt, Option lag vor): Ein kaputtes `core/version.php` würde dann alle Plugins aussperren, statt „nur" die Versionsanzeige zu verlieren. In Produktion ist der Branch ohnehin unerreichbar.
- **Ein künftiges Fixtures mit `1.x`-Minimum fällt rot**, nicht mal — das ist der Zweck von 2.

## Abwägung

Alternative „kein Minimum bei fehlendem Feld" ist semantisch die ehrlichste Lesart von *optional*, kostet aber eine zusätzliche Verzweigung in `isCompatible()` und einen Sonderfall im Rückgabewert — auf der `0.x`-Linie praktisch deckungsgleich mit `0.1.0`. Drittens „`1.0.0` bleibt, Feld wird Pflicht" hätte den Validator zur Pflichtprüfung gezwungen und jedes bestehende Drittanbieter-Plugin bei einem Update auf 0.1.0 deaktiviert — mit einer Meldung („Requires 1.0.0"), die für einen 0.x-Core irreführend ist.

## Verifikation

Volle Suite **1497 Tests / 3710 Assertions / 1 vorbestehender Skip** (vor der Änderung mit definiertem `GESTALT_VERSION`: **3–7 rote Plugin-Tests**, alle mit `Requires 1.0.0`); Jest **17 Suiten / 260 Tests**; E2E **136 bestanden / 1 Skip**; `php -l` sauber auf allen geänderten Dateien. Nachgewiesen ist damit auch die Umkehrung: mit scharfem Gate fallen die veralteten Minima, nach der Korrektur sind sie grün.
