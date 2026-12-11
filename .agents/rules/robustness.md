# Robustness & efficiency

## Robustness

- **Iron Loop (runtime):** loud failures, never a silent half-write. **Every file writer is atomic** (temp file + rename, `FileUtil`) — an aborted write must not damage a content file. Atomic is **not** serialised: `flock()` on the `tempnam()` file that is about to be `rename()`d excludes nobody (no other process opens that path, and a rename is not blocked by a lock on the destination), and a lock around only the write leaves a read-modify-write open to a lost update. Any writer that reads a file, changes part of it and writes it back wraps the **whole** read-modify-write in the file's one named lock (`withContentWriteLock()` for content, `withSiteConfigLock()` for the site config); merging what this call changed onto the state on disk now is what makes two writers of different fields survivable (audit finding C55).
- **Error handling:** try/catch at API boundaries → a structured JSON error response; context in `.logs/YYYY-MM.log`. No uncaught exceptions towards the user.
- **An unreadable state file is an empty set, never a crash:** every JSON state/settings read checks `file_get_contents() === false`, logs it, and continues as if the file did not exist. `json_decode(false)` under `declare(strict_types=1)` is a fatal TypeError — one unreadable `extensions/.settings.json` killed every page and every endpoint (C39: the frontpage answered 200 with 1 265 B of PHP errors after an `mv` from `/tmp` re-labelled the file; pinned by `tests/core/extensions/ExtensionSettingsReadTest.php`).
- **Log before answering, in every branch:** a global handler logs message + file + line *before* it answers, whether or not headers were sent. A generic 500 that leaves no line in `.logs/` is a defect, not a clean error response — the caller is protected from the detail, but then nobody is (C41: one door stayed closed for eight commits because the log call sat in the `headers_sent()` else-branch; pinned by `tests/api/UncaughtThrowableLogsTest.php`).
- **Config kill switches** for every external/optional feature: `update.enabled`, `cache.enabled`.
- **Identity is not a path** (Decision 0055): a content item is (collection, slug, locale, `___id`); filename, directory and `mtime` are serialisation details of the file driver, and a future database driver attaches inside `modules/content` — never by widening Core. `tests/core/StorageBoundaryTest.php` freezes every measured path/listing site outside the module's own store classes: new sites fail, removed sites shrink the baseline in the same change. Whoever touches `Entry`/`Collection`/`Page`/`Search`/`Revision` pulls the touched file access into an internal file-store seam in the same PR (one seam, behaviour identical) — the seam is earned opportunistically, not built as a public store API on speculation.

## Efficiency

- **Cache:** runtime cache in `.cache/` (MD5-named files); flush via `POST /api/cache.php` (permission `cache.clear`). Cache invalidation belongs to the **write path**, not to the read path.
- **Lazy loading:** load entries/pages on request (see `tests/modules/content/EntryListLazyTest.php`).
- **Minimal allocation:** flat-file means disk IO is the bottleneck. Do not load whole collections for single lookups; keep the request path slim.
- Caching rules apply equally to panel and frontend — no double load of the same data in one request.

**Formerly:** `.pi/rules/20-robustness.md` + `.pi/rules/50-efficiency.md`
