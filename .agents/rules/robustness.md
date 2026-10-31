# Robustness & Efficiency

## Robustness

- **Iron Loop (Runtime):** laut fehlern, nie leise halbschreiben. **Alle Datei-Writer atomar** (Temp-File + Rename, `FileUtil`) — ein abgebrochener Write darf kein Content-File beschädigen.
- **Error Handling:** try/catch an API-Grenzen → strukturierte JSON-Fehlerantwort; Kontext in `.logs/YYYY-MM.log`. Keine ungefangenen Exceptions an den User.
- **An unreadable state file is an empty set, never a crash:** every JSON state/settings read checks `file_get_contents() === false`, logs it, and continues as if the file did not exist. `json_decode(false)` under `declare(strict_types=1)` is a fatal TypeError — one unreadable `plugins/.settings.json` killed every page and every endpoint (C39: frontpage answered 200 with 1 265 B of PHP errors after a `mv` from `/tmp` re-labelled the file; pinned by `tests/core/plugins/PluginSettingsReadTest.php`).
- **Log before answering, in every branch:** a global handler logs message + file + line *before* it answers, whether or not headers were sent. A generic 500 that leaves no line in `.logs/` is a defect, not a clean error response — the caller is protected from the detail, but then nobody is (C41: one door stayed closed for eight commits because the log call sat in the `headers_sent()` else-branch; pinned by `tests/api/UncaughtThrowableLogsTest.php`).
- **Config-Killswitches** für alle externen/wahlpflichtigen Features: `update.enabled`, `marketplace_enabled`, `cache.enabled`.

## Efficiency

- **Cache:** Runtime-Cache in `.cache/` (MD5-namige Dateien); Flush via `POST /api/cache.php` (Permission `cache.clear`). Cache-Invalidation gehört zum **Write-Path**, nicht zum Read-Path.
- **Lazy Loading:** Entries/Pages auf Anfrage laden (siehe `tests/core/entries/EntryListLazyTest.php`).
- **Minimale Allokation:** Flat-File = Disk-IO ist der Engpass. Keine kompletten Collections laden für Einzel-Lookups; Request-Path schlank halten.
- Caching-Regeln gelten für Panel und Frontend gleich — kein Doppel-Load derselben Daten im selben Request.

**Ehemals:** `.pi/rules/20-robustness.md` + `.pi/rules/50-efficiency.md`
