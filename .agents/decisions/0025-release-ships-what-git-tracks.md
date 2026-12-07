# 0025. A release ships what Git tracks — and an update never writes an installation's state

- **Date:** 2026-11-26
- **Status:** `accepted`
- **Context:** `bin/build-release.sh`, `core/update/updater.php` (`isUserOwnedFile()`), the new tests `tests/core/ReleaseArtifactTest.php`, `tests/core/update/UpdaterUserOwnedTest.php`; prior work: Decision [0021](0021-gate-coverage-is-one-tracked-config-list.md) (`runtime/` merged over `config.json`), Decision 0023 (the first public release) and Decision 0024 (`0.1.0` = the current tree) — the last two stay internal records, so they are named here rather than linked
- **Language:** normalized to English on 2026-12-07, when the development foundation of `.agents/` was opened up. Decision, wording and measurements unchanged; the German original is in the git history.

## Decision

**The question "which file belongs in the release" is not put to the filesystem, but to Git.** The build copies exclusively `git ls-files` — cut down to the release areas — and never whatever sits on the disk. The reverse case is the same rule: **an update never writes an installation's state**, and the list for that (`Updater::isUserOwnedFile()`) is the mirror of the first question.

Both are one mechanism each, not a list of individual cases.

## Context — what was measured

The first artifact built for `0.1.0` looked correct: right version, 816 KB, exit 0, SHA-256 logged. It contained the build host's gate password hash. Three defects, all from the same mechanism (`cp -a` over a hand-maintained include list), measured one after another:

1. **State travels into the public download.** `cp -a plugins` knows no `.gitignore`, and the list named `plugins`. Travelling along: `plugins/.settings.json` (`{"password":{"activated":true}}`) and `plugins/password/runtime/config.json` with the host's real `$argon2id$…` hash. Since `runtime/` merges **over** `config.json` (0021), every installation booted from this artifact starts with a live frontend gate on a hash its operator never set — an identical, publicly downloadable hash across all installations. The same applied to `core/cache/rate_limits/.cleanup`; among the release paths on this host sat **19** ignored files, under `content/` **90** more.
2. **Content missing.** `content/` was never in the list. A fresh installation got four **empty** directories, no start page, and answered `/` with **404** while `/panel/` gave **200**. My first verification passed on it — it checked directories, and empty directories are there.
3. **Components missing.** Even after the switch to Git, `site/components/` was missing from the area list: `component('head')` and `component('header')` returned nothing, every page came without `<!doctype>`, `<head>`, `<title>`, CSS and navigation (7 795 B → 4 131 B). 15 templates called components that were not in the package — exit 0, no log entry.

None of the three raised an error signal. Number one was caught by looking into the unpacked directory, numbers two and three by **booting the artifact** (`php -S router.php`), which belongs to the process since that round.

## Consequences

- **The build needs Git.** No Git, no release: "what belongs in it" is a guess without the index file, and guessing guessed wrong twice here.
- **The area list stays the release boundary** (no `tests/`, `.agents/`, `docs/`, `node_modules`), but it now decides only *which area*, never *which file*. New files in a release area are automatically included — forgetting a `content/` or `site/components/` of this kind is no longer possible without deleting the area itself.
- **Two lists, one word:** what does not belong in the release may also not be written by an update. `isUserOwnedFile()` now additionally covers `plugins/.settings.json`, `plugins/*/runtime/*`, `.cache/`, `.logs/`, `core/cache/` — otherwise an update from the artifact above would have replaced the gate credentials on every install, silently, with a valid manifest signature and a matching package hash.
- **`uploads/.htaccess` is the one exception** inside a protected tree: it prevents script execution in a web folder and is tracked release goods. A hardened version must be able to reach installations through an update — protecting user media does not mean protecting the file that prevents those media from becoming code.
- **The whole `content/` tree is protected, so new default content does not arrive by update.** Deliberate: no other rule can spare a customer's pages. The consequence is documented (`testNewDefaultContentDoesNotArriveByUpdate`), no retrofit.
- **The list of "what an update may overwrite" is public** (`public function isUserOwnedFile`), because it must be directly testable and the release build should correspond to it.
- **Verification is part of the process**, not the build output: unpack the artifact, boot it with `php -S router.php`, check `/` and `/panel/` (HTTP status **and** document structure). `ReleaseArtifactTest` builds the artifact on every suite run and checks in both directions — no host state, and exactly the tracked content; plus the component reference, because "a missing component renders nothing" leaves no error anywhere.

## Trade-off

Compared to the previous include list with `cp -a`, the danger moves: instead of "a release file is missing" (a broken installation at the customer's), the new failure is "a developer file is included" (ballast, in the extreme case a leak). That side is caught by the build's denylist and is visible because the build states the file count. The asymmetric justification is the measurement: one defect was a password hash in a public download, the other a page without a head — and neither raised a signal.

## Verification

- Mutation against all three built artifacts (`/tmp/release-artifact-mutation-probe.php`): **artifact A** (the build before any fix) fails at 6 points — runtime config, activation state, rate-limit state, a real argon2 hash, a secret field, `Content fehlt: 10 von 10`. **Artifact B** (after the plugin strip, i.e. my own intermediate state) still fails — rate-limit state and 10/10 content. **Artifact C** (the Git build) passes both invariants.
- Fresh installation from the final artifact: `/` **200**, `/about/` **200**, `/panel/` **200**, `/api/site.php` **401**, `/api/login.php` **405**, **0** PHP errors; the document contains `<!doctype>`/`<html>`/`<head>`/`<title>`/CSS/`<nav>`/`<footer>` (7 795 B) — previously 4 131 B without a head.
- `tests/core/ReleaseArtifactTest.php` **8 tests / 10 assertions**; `tests/core/update/UpdaterUserOwnedTest.php` **21 cases** (both directions: protected installation property **and** shippable release goods, so an over-generous shield does not pass green). Full suite **1497 tests / 3710 assertions / 1 pre-existing skip**, Jest **17 suites / 260 tests**, E2E **136 / 1 skip**.
