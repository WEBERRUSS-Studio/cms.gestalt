# E37 — `locale.default_locale` is read, `locale.default` was written

**Date:** 2026-10-04 · **Task:** E37 (Track E, Panel/core) · **Role:** Backend Engineer (Core)
**Repo:** `cms.gestalt` (core-first) → forward-sync to `weberruss.studio/www/`
**Harness:** [`2026-10-04-e37-locale-config-key/measure-locale-config.php`](2026-10-04-e37-locale-config-key/measure-locale-config.php) — boots a checkout's core in a child process with its own `SITE_DIR` and prints what `config('locale.default_locale')` returns.

## The defect, measured

A config key that can be set without having any effect.

| config shape | `config('locale.default_locale')` before | after |
| --- | --- | --- |
| A — `locale.default_locale = 'de'` | `de` | `de` |
| B — `locale.default = 'de'` only | **`en`** — the config did nothing | **`de`** |
| C — both: canonical `en`, legacy `de` | `en` | `en` (canonical wins) |

Shape B is not hypothetical: it is what `site/config.example.php` ships, what
`tests/TestCase.php` and `tests/core/AuthTest.php` wrote, what `tests/e2e/lib/seed.php`
wrote — and what the live studio `site/config.php` contains (`'default' => 'en'`,
inherited from the example).

## Who reads and who writes (measured by grep over the repo)

| Side | Key | Where |
| --- | --- | --- |
| Readers | `locale.default_locale` | ~30 sites: `core/pages/page.php`, `core/entries/entry.php`, `core/entries/collection.php`, `core/content/content.php`, `core/pages/site.php`, `api/locales/translations.php`, `api/locales/ui.php`, `api/locales/diff.php`, `api/entries/update.php`, `api/entries/delete.php`, `api/entries/bulk-translate.php`, `api/pages/delete.php`, `api/pages/show.php` … |
| Writers | `locale.default_locale` | `api/locales/index.php` (add with `set_default`, `update-all` order, `set-default`) |
| Order rule | first entry of `locale.available_locales` | `api/locales/index.php` treats it as the default and keeps `default_locale` in sync; the panel shows the "Default" badge on the first entry |
| **Inert** | `locale.default` | `site/config.example.php`, `tests/TestCase.php`, `tests/core/AuthTest.php`, `tests/e2e/lib/seed.php` — written, never read |

So the two halves of the contract never met: the example and the fixtures wrote a key
nobody read, and the readers read a key the example never wrote.

## Decision

**`locale.default_locale` is canonical** — it is what the code reads and what the panel
writes, and `.agent/features/i18n-translation.md` already documents it
("Default: config('locale.default_locale')"). `locale.default` is accepted as a legacy
spelling, never preferred:

- `Application::normalizeLocaleConfig()` runs once at config load. If only the legacy key
  exists, it fills `default_locale`. If both exist, the canonical value stands. Nothing is
  removed from the loaded config, so a config file keeps its own content when the panel
  rewrites it.
- The writers are corrected to the canonical spelling: `site/config.example.php`,
  `tests/TestCase.php`, `tests/core/AuthTest.php`, `tests/e2e/lib/seed.php`.

Why not "read only the canonical key": a site built from the shipped example would keep an
inert `default` entry and keep running a default locale it believes it changed. Accepting
the legacy spelling makes existing configs behave the way their author wrote them, while the
documentation and the writers now say one thing.

## Tests

`tests/core/LocaleConfigKeyTest.php` — 9 tests, 21 assertions:

| Test | Asserts |
| --- | --- |
| `testLegacyKeyResolvesToTheCanonicalKey` | shape B resolves |
| `testCanonicalKeyWinsWhenBothSpellingsExist` | shape C, and the legacy entry is not deleted |
| `testCanonicalKeyIsLeftAlone` | no legacy key is invented |
| `testConfigWithoutALocaleBlockIsUntouched` | unrelated configs untouched |
| `testEmptyCanonicalValueIsReplacedByTheLegacyValue` | `default_locale => ''` does not shadow a real legacy value |
| `testNoReaderUsesTheLegacySpelling` | no `config('locale.default')` anywhere in `core/`, `api/`, `plugins/` |
| `testExampleConfigAndFixturesWriteTheCanonicalKey` | the four writers use `default_locale` and carry no inert `default` in the locale block |
| `testLocalesApiWritesTheCanonicalKey` | `api/locales/index.php` writes only the canonical key |
| `testConfigLoadNormalizesTheLegacyKeyEndToEnd` | **child process**: the constructor really applies it |

`tests/core/E2eSeedTest::testSeedWritesTheLocalesItWasGiven` was asserting
`$config['locale']['default']` — it was pinning the inert spelling. It now asserts
`default_locale` and that `default` is absent.

### Non-vacuity (`.local-evidence/e37-mutation.sh`)

| Mutation | Result |
| --- | --- |
| pre-fix `core/application.php` + `site/config.example.php` + `tests/e2e/lib/seed.php` from `main` | **5 errors + 2 failures**; `E2eSeedTest` 1 failure |
| normalization present but legacy wins over canonical | 2 failures |
| **normalization call removed from the constructor** | 1 failure — the end-to-end test |
| a reader switched back to `config('locale.default')` | 1 failure |
| restored | 9/9 OK, `E2eSeedTest` 5/5 OK |

The third mutation is the reason the end-to-end test exists: the first run of the suite was
green with the constructor call deleted — unit tests of a private method prove the method
works, not that anything calls it.

Suites: **1332 tests, 3217 assertions, 0 failures** (1 pre-existing skip).

## Documentation

`.agent/features/i18n-translation.md` § 3.1 "The default-locale config key (E37)" — names
the canonical key, lists the readers/writers, states the legacy acceptance rule, and carries
the measured before/after table.

## Not in scope

`E36` (the panel UI language does not follow `Api.setLocale`) is a separate defect on the
panel side: `setLocale` answers `{"success":true,"data":{"locale":"de"}}` while a reload
still renders `en`. This task fixes the config-key half; E36 must name who sets `locale` in
the `api/locales/translations.php` payload (user preference, session, or site config) and
bind the reload to it.
