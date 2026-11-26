# 0025. Ein Release enthält, was Git trackt — und ein Update schreibt niemals den Zustand einer Installation

- **Datum:** 2026-11-26
- **Status:** `accepted`
- **Kontext:** `bin/build-release.sh`, `core/update/updater.php` (`isUserOwnedFile()`), neue Tests `tests/core/ReleaseArtifactTest.php`, `tests/core/update/UpdaterUserOwnedTest.php`; Vorarbeit: Decision [0021](0021-gate-coverage-is-one-tracked-config-list.md) (`runtime/` merged über `config.json`), [0023](0023-first-public-release-is-0-1-0.md) (erstes öffentliches Release), [0024](0024-0-1-0-ships-the-current-tree.md) (`0.1.0` = aktueller Stand)

## Entscheidung

**Die Frage „welche Datei gehört ins Release" wird nicht dem Dateisystem gestellt, sondern Git.** Der Bau kopiert ausschließlich `git ls-files` — beschnitten auf die Release-Bereiche — und niemals, was auf der Platte liegt. Der umgekehrte Fall ist dieselbe Regel: **ein Update schreibt nie den Zustand einer Installation**, und die Liste dafür (`Updater::isUserOwnedFile()`) ist der Spiegel der ersten Frage.

Beides ist je ein Mechanismus, keine Liste von Einzelfällen.

## Kontext — was gemessen wurde

Das erste für `0.1.0` gebaute Artefakt sah korrekt aus: richtige Version, 816 KB, Exit 0, SHA-256 protokolliert. Es enthielt den Gate-Passwort-Hash des Build-Rechners. Drei Defekte, alle aus demselben Mechanismus (`cp -a` über einer von Hand gepflegten Include-Liste), nacheinander gemessen:

1. **Zustand wandert ins öffentliche Download.** `cp -a plugins` kennt keine `.gitignore`, und die Liste nannte `plugins`. Mitgereist: `plugins/.settings.json` (`{"password":{"activated":true}}`) und `plugins/password/runtime/config.json` mit dem echten `$argon2id$…`-Hash des Hosts. Da `runtime/` **über** `config.json` merged (0021), bootet jede Installation aus diesem Artefakt mit scharfem Frontend-Gate auf einem Hash, den ihr Betreiber nie gesetzt hat — ein in allen Installationen identischer, öffentlich herunterladbarer Hash. Dasselbe galt `core/cache/rate_limits/.cleanup`; unter den Release-Pfaden lagen auf diesem Host **19** ignorierte Dateien, unter `content/` **90** weitere.
2. **Inhalt fehlt.** `content/` stand nie in der Liste. Eine frische Installation bekam vier **leere** Verzeichnisse, keine Startseite, und antwortete auf `/` mit **404**, während `/panel/` **200** gab. Meine erste Verifikation bestand darauf — sie prüfte Verzeichnisse, und leere Verzeichnisse sind da.
3. **Komponenten fehlen.** Auch nach dem Umstieg auf Git fehlte `site/components/` in der Bereiche-Liste: `component('head')` und `component('header')` gaben nichts zurück, jede Seite kam ohne `<!doctype>`, `<head>`, `<title>`, CSS und Navigation (7 795 B → 4 131 B). 15 Templates riefen Komponenten auf, die nicht im Paket waren — Exit 0, kein Logeintrag.

Keiner der drei warf ein Fehlerzeichen. Aufgefallen ist Nr. 1 dem Blick in das ausgepackte Verzeichnis, Nr. 2 und 3 dem **Hochfahren des Artefakts** (`php -S router.php`), das seit dieser Runde dazugehört.

## Konsequenzen

- **Der Bau braucht Git.** Kein Git, kein Release: „was dazugehört" ist ohne die Index-Datei eine Raterei, und Raterei hat hier zweimal falsch geraten.
- **Die Bereiche-Liste bleibt die Release-Grenze** (kein `tests/`, `.agents/`, `docs/`, `node_modules`), aber sie entscheidet nur noch *welcher Bereich*, nie *welche Datei*. Neue Dateien in einem Release-Bereich sind automatisch dabei — ein `content/`- oder `site/components/`-Vergessen dieser Art ist damit nicht mehr möglich, ohne den Bereich selbst zu streichen.
- **Zwei Listen, ein Wort:** Was nicht ins Release gehört, darf auch ein Update nicht schreiben. `isUserOwnedFile()` deckt jetzt zusätzlich `plugins/.settings.json`, `plugins/*/runtime/*`, `.cache/`, `.logs/`, `core/cache/` ab — sonst hätte ein Update aus dem obigen Artefakt an jedem Bestand die Gate-Credentials ersetzt, lautlos, mit gültiger Manifest-Signatur und passendem Paket-Hash.
- **`uploads/.htaccess` ist die eine Ausnahme** innerhalb eines geschützten Baums: Sie verhindert Skriptausführung in einem Web-Ordner und ist getracktes Release-Gut. Eine gehärtete Fassung muss Installationen per Update erreichen können — Nutzermedien schützen heißt nicht, die Datei schützen, die verhindert, dass diese Medien zu Code werden.
- **Ganzer `content/`-Baum ist geschützt, also kommt neuer Default-Content nicht per Update.** Bewusst: kein other Rule kann die Seiten eines Kunden schonen. Folge ist dokumentiert (`testNewDefaultContentDoesNotArriveByUpdate`), kein Nachrüsten.
- **Die Liste „was ein Update überschreiben darf" ist öffentlich** (`public function isUserOwnedFile`), weil sie direkt testbar sein muss und der Release-Bau ihr entsprechen soll.
- **Verifikation ist Teil des Prozesses**, nicht die build-Ausgabe: Artefakt auspacken, mit `php -S router.php` hochfahren, `/` und `/panel/` prüfen (HTTP-Status **und** Dokumentstruktur). `ReleaseArtifactTest` baut das Artefakt bei jedem Suite-Lauf und prüft in beide Richtungen — kein Host-Zustand, und genau der getrackte Inhalt; plus die Komponentenreferenz, weil „eine fehlende Komponente rendert nichts" nirgends Fehler hinterlässt.

## Abwägung

Gegenüber der bisherigen Include-Liste mit `cp -a` verschiebt sich die Gefahr: statt „eine Release-Datei fehlt" (kaputierte Installation beim Kunden) ist der neue Fehler „eine Entwickler-Datei ist dabei" (Ballast, im Extremfall ein Leak). Diese Seite wird von der Denylist im Bau abgefangen und ist sichtbar, weil der Bau die Dateizahl nennt. Die asymmetrische Begründung ist die Messung: Der eine Defekt war ein Passwort-Hash in einem öffentlichen Download, der andere eine Seite ohne Kopfzeile — und keiner von beiden warf ein Zeichen.

## Verifikation

- Mutation gegen alle drei gebauten Artefakte (`/tmp/release-artifact-mutation-probe.php`): **Artefakt A** (Bau vor allen Fixes) fällt an 6 Stellen — Runtime-Config, Aktivierungszustand, Rate-Limit-Stand, echter argon2-Hash, Secret-Feld, `Content fehlt: 10 von 10`. **Artefakt B** (nach dem Plugin-Strip, also mein eigener Zwischenstand) fällt weiterhin — Rate-Limit-Stand und 10/10 Content. **Artefakt C** (Git-Bau) besteht beide Invarianten.
- Frische Installation aus dem finalen Artefakt: `/` **200**, `/about/` **200**, `/panel/` **200**, `/api/site.php` **401**, `/api/login.php` **405**, **0** PHP-Fehler; Dokument enthält `<!doctype>`/`<html>`/`<head>`/`<title>`/CSS/`<nav>`/`<footer>` (7 795 B) — vorher 4 131 B ohne Kopf.
- `tests/core/ReleaseArtifactTest.php` **8 Tests / 10 Assertions**; `tests/core/update/UpdaterUserOwnedTest.php` **21 Fälle** (beide Richtungen: geschützter Installationsegen **und** verschickbares Release-Gut, damit ein zu großzügiges Schutzschild nicht grün durchkommt). Volle Suite **1497 Tests / 3710 Assertions / 1 vorbestehender Skip**, Jest **17 Suiten / 260 Tests**, E2E **136 / 1 Skip**.
