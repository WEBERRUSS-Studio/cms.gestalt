# Long Task: 10 — Cache-System

## Ziel

Cache-Klasse testen, Garbage-Collect, Cache-Tags für abhängige Caches,
Cache-Dir konsolidieren, Size-Limit.

## Ausgangslage

- **Feature-Doc:** `.agents/features/cache.md`
- **Key Files:** `core/cache/cache.php`, `.cache/`
- **Getestet:** Keine direkten Cache-Tests
- **Offen:** Cache-Tests, Garbage-Collect, Cache-Tags, Size-Limit

## Subtasks

- [ ] **1. Cache-Klasse Unit-Tests**
  - `get()` — Hit, Miss, Expired
  - `set()` — Atomic Write, TTL
  - `delete()` — Existiert / nicht existiert
  - `flush()` — Alle Dateien gelöscht
  - `getStats()` — Hits, Misses, Size

- [ ] **2. Garbage-Collect für Cache**
  - Alte Cache-Dateien regelmäßig bereinigen (per API oder Cron)
  - Config: `cache.gc_probability` (wie Session GC)

- [ ] **3. Cache-Tags implementieren**
  - Tags bei `set()` übergeben (`cache.set(key, value, ttl, ['entries', 'collection:news'])`)
  - `cache.flushTag('collection:news')` — invalidiert alle getaggten Caches
  - Tests: Tag-Invalidation, mehrfache Tags

- [ ] **4. Cache-Dir konsolidieren**
  - RateLimiter-Dateien nach `.cache/rate_limits/` verschieben
  - Keine Cache-Dateien mehr in `core/cache/`

- [ ] **5. Cache-Size-Limit**
  - Maximalgröße in MB konfigurierbar
  - Beim Flush: älteste Dateien zuerst löschen

## Definition of Done

- [ ] Alle 5 Subtasks erledigt
- [ ] Cache-Tests: 20+ Tests
- [ ] Cache-Tags: Invalidation via Tag funktioniert
- [ ] RateLimiter nutzt `.cache/rate_limits/`
- [ ] Feature-Doc `cache.md` aktualisiert
