# ARCH-02: Core stops scanning the content directory

> **Priority:** 🟠 P1 | **Status:** 🔴 Open
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` @ `d17aaa00`
> **Source:** `.agents/notes/architecture-iteration-plan.md` § 4, Iteration 1; Decision 0031 § 2
> **Related:** [PILLAR-08](../pillars/PILLAR-08-wiring-decoupling.md) (the contract this extends)

The boundary test is green and the allow-list is empty, but Core still knows the **shape of
the content store** in one place: `core/router.php` builds the page list itself. Measured:

- `core/router.php:218` — `$contentCacheKey = 'content_directories';`
- `core/router.php:225` — `foreach (scandir($contentDir) …)` over `CONTENT_DIR`, building the
  page directory list and caching it for an hour.

`CoreBoundaryTest`'s own comment names this as a known finding and deliberately keeps it out of
`PACKAGE_CACHE_KEY_ROOTS` so a half-move cannot pass. That was the right call at the time; the
finding is now the largest remaining piece of domain knowledge in Core.

## Subtasks

- [ ] 1. Move the directory listing behind the provider contract: a method that answers the
      page directories for the current request (or the `ProviderPage` list the router needs),
      implemented in `modules/content`.
- [ ] 2. Move the cache key with it. The module writes and forgets the key; Core must not name
      it (the rule `CoreBoundaryTest::PACKAGE_CACHE_KEY_ROOTS` already encodes, once the key is
      added to the list).
- [ ] 3. Keep the public behaviour identical: same page order, same home-page rule, same
      1-hour cache semantics unless a test proves the difference is intended.
- [ ] 4. Add the key root to `PACKAGE_CACHE_KEY_ROOTS` (and to the non-vacuity expectation) so
      Core naming it again fails a test.

## Definition of Done

- [ ] `core/router.php` contains no `CONTENT_DIR` scan and no `content_directories` literal.
- [ ] `CoreBoundaryTest` fails if either returns — proven red-first.
- [ ] No URL changes; E2E suite unmodified and green.
- [ ] `core/` line count drops by the moved code (record the number; no arbitrary target).

## Notes

- A registry with **no** content provider must still degrade in a defined way
  (`RouterWithoutContentProviderTest` already pins the seam). The moved listing must keep that
  test meaningful.
- This is not a re-litigation of Decision 0031. It is the last mile of § 2.
