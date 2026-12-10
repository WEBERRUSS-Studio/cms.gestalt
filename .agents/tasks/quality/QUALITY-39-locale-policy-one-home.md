# QUALITY-39: The locale policy has one home, and the path that validates request locales never opens it

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-10 — PR #144, merge commit `9045666c`
> **Created:** 2026-12-10 | **Evidence base:** measured 2026-12-10 on `main` @ `13c16da0` —
> `Locale::init()` call sites (`index.php:119`, `Application::initI18n()`), `api/bootstrap.php`
> (imports `Locale`, calls `Locale::set()`, never initialises), `Locale::available()` answering
> `["en"]` against a configuration of `["en","de"]`, 15 hand-written membership tests over
> `api/**/*.php`, 251 hand-rolled status blocks in 62 of 81 endpoint files
> **Source:** the deferred item "domain policy out of `api/…`" from the architecture pass, taken
> as a measurement of the locale policy first — it is the one every endpoint repeats

## The defect, measured

`Locale` owns the policy: `Locale::available()` and `Locale::isAvailable()`. It is initialised in
exactly two places, both frontend — `index.php:119` and `Application::initI18n()`. The API bootstrap
imports the class and calls `Locale::set($locale)` (`api/collections/index.php:49`,
`api/entries/index.php:80`) but never initialises it, so on an API request `Locale::$config` is null
and the policy answers its own default:

```text
config('locale.available_locales')   → ["en","de"]     the site's configuration
Locale::available()                  → ["en"]          measured, uninitialised
Locale::isAvailable('de')            → false           measured, uninitialised
```

That is why the endpoints that validate a request locale hand-read the configuration — and they are
right, by accident. **The trap is the refactor that "uses the existing helper"**: it would answer 400
to every German request, and nothing in the suite would notice, because no test put the policy in the
state an API request starts in. This row is that refactor's warning label, written as a test.

## The duplication, measured — and the gate found four more than the reading did

Fifteen endpoints decided availability by hand, in three response spellings:

| spelling | files | example |
| --- | --- | --- |
| `JsonResponse::error(…)` | 1 | `api/entries/create.php:66` |
| `jsonApiError(…)` | 3 | `api/entries/update.php:58`, `api/entries/show.php:36`, `api/pages/delete.php:58` |
| hand-rolled `http_response_code(400); echo json_encode(…)` | 11 | `api/entries/index.php:45`, `api/pages/update.php:41`, `api/entries/translate.php:65` |

The first eleven came from reading; the gate found **four more** on its first run — three translate
endpoints validating a *target* locale (`api/entries/translate.php:64`, `api/pages/translate.php:53`,
`api/pages/bulk-translate.php:64`) and the translations matrix deciding whether a filename suffix is
a locale (`api/locales/translations.php:76`). A count taken by eye was wrong by a third; that is the
measurement this gate exists for.

Wider, measured in the same pass: **251 hand-rolled status blocks in 62 of 81 endpoint files**, against
9 files using `jsonApiError()` and 4 using `JsonResponse::error()`. Every one of the 45 blocks the
scan flagged as "no `exit` within 12 lines" was checked by hand and is benign — the last statement of
a `try`/`catch`/`else` at the end of its script (`api/collections/update.php:102`,
`api/extensions/activate.php:70`, `api/login.php:108`, `api/update/apply.php:77`). So this is an
inconsistency, not a live defect — and unifying it is a decision with a wave behind it, recorded
below rather than taken here.

## What this row changes

- **`Locale::available()` reads the configuration when the policy was never initialised**
  (`core/i18n/locale.php`). An *initialised but empty* config (`Locale::init([])`, reached from
  `api/locales/index.php:145`) still means "nothing configured" and answers the documented default —
  pinned, so the fallback cannot widen into "read the config whenever the list looks short".
- **Fifteen endpoints ask the policy** — `Locale::isAvailable($locale)` — each keeping its own
  response spelling, so no wire shape changes. `use gestalt\Locale;` added where the file lacked it:
  `ApiGlobalAliasTest` refuses a bare `Locale::` because the bootstrap alias is **not** created when
  an extension already owns that global name (`api/bootstrap.php:176` skips the alias if the name is
  taken), and PHPStan agrees — 11 `staticMethod.notFound` errors appeared until the imports were in.
- **`tests/core/i18n/LocalePolicySourceTest.php`** — the state an API request starts in, pinned:
  the policy answers the configuration without an init; an explicit init still wins; an empty init
  means nothing configured; and the policy's verdict equals the hand-written check's verdict for
  sixteen inputs (the endpoints tested **loosely**, the policy **strictly** — they can only diverge
  when a configured locale is a numeric string, and `LocaleConfig::LOCALE_CODE_PATTERN` is
  `/^[a-z]{2}(-[a-zA-Z]{2,4})?$/`, so none can be). Measured: 16 of 16 agree.
- **`tests/core/ApiLocalePolicyGateTest.php`** — two assertions: no membership test against the locale
  configuration in `api/` (zero allowed, each offender named with file and line), and the fifteen
  migrated endpoints still ask the policy (a floor: dropping below it means a check disappeared,
  which is either a good riddance — then lower the list in the same commit, with the reason — or a
  locale that is no longer validated).

## Proofs

- **Red first:** `Locale::isAvailable('de')` false on the API path — the test's message carries the
  measurement (`the policy answers ["en"] while the configuration says ["en","de"]`).
- **Four mutations, each red:** a hand-written membership check re-planted → the gate names
  `api/entries/index.php:44`; a migrated endpoint stopped asking → the gate names `api/pages/show.php`;
  the `Locale::available()` fix reverted → the source test red again; the equivalence test green
  throughout.
- **The gates caught this row's own mistake:** the migration as first written broke
  `ApiGlobalAliasTest` and PHPStan (11 errors) before the imports were added — recorded here because
  "the endpoints already have the alias" was an assumption, and the two gates are the reason it is
  now a measurement.
- **Ladder:** PHPUnit **2 250 / 6 929 / 11 skipped** (main: 2 244 / 6 865), PHPStan *No errors*,
  Jest **560**, Playwright **139 passed / 2 skipped** — fifteen endpoints changed, so the panel suite
  ran in full.

## What stays open, with its measurement

- **One response shape for 81 endpoints.** 62 files hand-roll `http_response_code(…); echo
  json_encode(…)` while two helpers exist (`jsonApiError()` in 9 files, `JsonResponse::error()` in 4)
  and declare `: never`. Unifying is a wire change (the helpers add `Content-Type: …; charset=utf-8`
  and the no-store headers, and encode with `JSON_UNESCAPED_UNICODE`), so it is a decision and a wave,
  not a refactor slipped into a policy row. This row deliberately kept every endpoint's spelling.
- **The host's `site/config.php` carries the legacy `locale.default` key** (untracked; the shipped
  `site/config.example.php` uses the canonical `locale.default_locale`). Measured, and fine:
  `Application::normalizeLocaleConfig()` (`core/application.php:68`) lifts the legacy spelling, and
  `tests/core/LocaleConfigKeyTest.php` pins the discipline. Recorded so the next reader does not
  re-derive it.
- **`Locale::default()` / `fallback()` have the same uninitialised shape** as `available()` did —
  measured: on the API path `default()` answers `'en'` regardless of the site's setting. Not changed
  here: no endpoint reads them on that path today, and the row's fix is pinned to the one method the
  endpoints need. If an endpoint ever asks the policy for the *default*, that is the moment to widen
  the same fallback — the source test is the place to pin it.

## Definition of Done

- [x] Red first: the policy's answer on the API path, measured, before the fix.
- [x] The policy home agrees with the configuration; an explicit init and an empty init keep their
      meaning, each pinned.
- [x] Fifteen endpoints ask the policy, none hand-tests availability, and the gate refuses a 16th.
- [x] Four mutations red; the equivalence of loose and strict measured over 16 inputs.
- [x] Ladder green, E2E in full (fifteen endpoints changed).
- [ ] The row flips in table **and** file in the follow-up docs pass (board convention).
