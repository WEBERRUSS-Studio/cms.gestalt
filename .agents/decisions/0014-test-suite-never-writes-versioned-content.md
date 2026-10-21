# 0014. Ein Testlauf schreibt nie in versionierten Content

**Datum:** 2026-10-03
**Status:** angenommen
**Aufgabe:** C5

## Befund (gemessen)

Ein einziger `php vendor/bin/phpunit`-Lauf hinterliess im Core-Content vier
Dateien: `content/revisions/news/new-slug/v00051.json`,
`content/revisions/news/blocked-target/v00051.json` und zwei
`content/revisions/e9-globals-*`-Verzeichnisse. Im Core versteckt sich das hinter
`.gitignore: /content/` — es war unsichtbar, nicht harmlos: der Demo-Content
wird von Laeufen geaendert, die niemand beabsichtigt. Im Snapshot
(`weberruss.studio/www/content/`) ist Content seit der Versionierungs-Aenderung
echter Repo-Inhalt: derselbe Lauf erzeugt einen Diff aus Dateien, die kein
Mensch je angelegt hat (dort gefunden: `v00015.json` derselben Fixture-Slugs).

## Entscheidung

1. **Content laeuft im Kratzbaum.** `tests/bootstrap.php` kopiert `content/` vor
   jedem Lauf nach `tests/tmp/content/` und definiert `CONTENT_DIR` darauf. Die
   abgeleiteten Verzeichnisse (`CONTENT_COLLECTIONS_DIR`, `CONTENT_TRASH_DIR`,
   `CONTENT_REVISIONS_DIR`) folgen automatisch, weil sie aus `CONTENT_DIR` gebaut
   werden. Der Kratzbaum wird beim Prozessende entfernt; `TESTS_KEEP_TMP=1` haelt
   ihn zur Ansicht. `/tests/tmp/` ist ignoriert.
2. **Content-Pfade gehen nur ueber die Konstanten.** Produktionscode darf keinen
   Pfad aus `BASE_PATH . '/content'` bauen. Ausnahmen sind benannt: die vier
   Entry-Points, die `CONTENT_DIR` *definieren*, und der Fallback-Zweig in
   `core/security/api-token-manager.php` (greift nur, wenn `CONTENT_DIR` undefiniert
   ist). Umgesetzt in `api/activity/index.php` (6 Stellen) und `api/trash/show.php`
   (1 Stelle) — diese Dateien umgingen die Konstanten und haetten den Kratzbaum
   still umgangen.
3. **Guard statt Doku.** `tests/core/ContentIsolationTest.php` (5 Tests): Konstante
   zeigt auf den Kratzbaum, abgeleitete Verzeichnisse liegen darin, ein **echter**
   Entry-Save mit Revision aendert den versionierten Baum nicht (Fingerprint aus
   Pfad + Groesse + mtime), kein Produktionsfile baut ausserhalb der erlaubten
   Dateien einen Content-Pfad, und `/tests/tmp/` ist ignoriert.

## Warum nicht einfacher

* **Backup/Restore des echten Content** (wie es der Guard fuer `site/config.php`
  tut) heilt das Ergebnis, nicht die Ursache: Tests waeren innerhalb eines Laufs
  durch zustaendige Vorlaeufer beeintraechtigt, und ein `SIGKILL` umgeht das
  Prozessende. Die Kopie isoliert *waehrend* des Laufs.
* **Nur die einzelnen Tests verpflichten** ("benutze TestEnvironment") war der
  alte Zustand und ist nachweislich fehlgeschlagen — die Revisionstests nutzten
  `CONTENT_COLLECTIONS_DIR` korrekt und schrieben trotzdem in den echten Baum.

## Nebenbefund, der dabei auftrat

Der Kratzbaum-Cleanup als `register_shutdown_function` wird von **geforkten
Kindern** geerbt (`CacheTest` forkt acht). Acht Geschwister, die denselben Baum
loeschen, rasen gegeneinander und ein `RecursiveDirectoryIterator`-Fehlschlag
wirkt als ungefaenger Fehler im Shutdown — das Kind endete mit 255. Der Cleanup
prueft deshalb die Besitzer-PID. Regel: **ein Shutdown-Handler im Bootstrap gehoert
dem Prozess, der ihn registriert hat.**
