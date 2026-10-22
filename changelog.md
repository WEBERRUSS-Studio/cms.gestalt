# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

### Security

- **The Apache configuration refuses PHP under `site/`** (`.htaccess`, `tests/core/HtaccessSyntaxTest.php`, found while closing weberruss.studio O23): the shipped Apache file protected the *name* `config.php` (FilesMatch) and the directories `content/`, `.cache/`, `.logs/`, `.backups/`, `.git/` — but the rest of `site/` (templates, components, the url helpers) was reachable and **executed**. Measured 2026-10-22 on the live Apache stack: `GET /site/templates/default.php` **200 259 B**, `GET /site/components/footer.php` **200 409 B**, and in the studio deployment `GET /site/templates/studio.php` **200 281 B** carrying a PHP fatal (`Undefined constant "BASE_PATH"`) that names the absolute path inside the container and the line — `/var/www/html/…/site/templates/studio.php:160`. The answer was not a status code, it was a map of the installation. `RewriteRule ^site/.*\.php$ - [F,L]` now forbids it (not routed to the front controller, which stays the single 404 mechanism in this file). Scoped to `.php` deliberately: the same directory holds the css/js/fonts the shipped frontpage loads by URL — measured after the rule, `site/js/nav.js` 200 2 946 B, `site/fonts/*.woff2` 200, `site/fields/.gitkeep` 200. A/B on the live Apache, same host, rule off (main checkout) against on (the branch checkout): `site/templates/default.php` 200 259 B → **403 239 B**, `site/components/footer.php` 200 409 B → **403 239 B**. The nginx reference already refused the *whole* directory (`location ^~ /site/ { deny all; return 404; }`), which is broader than the product needs and would 404 its own assets — the two files disagreed about the same directory in opposite directions, and `testSitePhpIsDeniedAndBothConfigsRefuseIt` now pins both halves: the Apache rule forbids (F) and stays scoped to `.php`, the nginx reference keeps refusing `/site/`. Core suite **1387 tests / 3398 assertions / 0 failures** (1 pre-existing skip) — +1 test / +8 assertions over the previous commit; `--filter HtaccessSyntaxTest` 14 → 15 tests.

### Changed

- **The project workflow is now a Skill** (`.agents/skills/gestalt-workflow/SKILL.md`, new): the five-phase sequence this repo already runs — discover → define → prepare → implement & verify → review/integrate/stop — is fixed as a Skill per decision 0011 §3 (a workflow driven more than twice becomes a Skill), so an LLM with no repo history can take a task from "which repo is this" to "PR open with its evidence" without being told the order. The Skill binds the phases to this repository's real addresses instead of restating them: the task board (`.agents/tasks/<version>/README.md`, reuse before creating), the record routing table (memory / notes / decisions / rules / skills / features / audits / `changelog.md`), the verification ladder with the commands that exist today (`php vendor/bin/phpunit`, `npx jest --ci`, `npx playwright test --config tests/e2e/playwright.config.js`, HTTP smoke + console-error check, the ≥ 97 pixel diff for design work), the CI gate by job name (`PHPUnit (PHP 8.2)`, `PHPUnit Coverage (PHP 8.2)`, `Jest (panel JS)` — `.gitea/workflows/ci.yml`), the test-isolation decisions for new tests (0014/0016/0017), and the rule that integration stops where the task's authorization stops. Registered in `AGENTS.md` § Workflow-Skills and referenced from `.agents/rules/agent-orchestration.md`; the three existing skills keep owning the *shape* of their work — this one owns the process around them. Docs/process only: no runtime path reads it, and the one guard that walks the tracked tree (`tests/core/RepoHygieneTest.php`) is unaffected by a new Markdown file. Core suite **1386 tests / 3390 assertions / 0 failures** (1 pre-existing skip), Jest **15 suites / 233 tests** — both unchanged from the commit before this file.

- **The agent workflow lives in one folder: `.agents/`** (decision 0018, supersedes 0005): `.agent/` is renamed to `.agents/` and merges into the folder the workflow skills already occupy, and `docs/audits/` (measured audit evidence, 38 files) moves to `.agents/audits/` next to the audits 0005 put there. `.agents/skills/` itself does not move — it is the Agent Skills specification path that Pi and other tools discover automatically, so skill loading keeps working unchanged. `AGENTS.md` and `SYSTEM.md` stay at the root: they are the entry points, and `AGENTS.md` is only found by convention there. Every `.agent/` path reference in the tracked tree is rewritten (78 files, historical records included); the two deliberate non-rewrites are the *subject* statements of records 0001/0005, which name the folder they actually renamed, and `weberruss.studio/www/.agent/memory/…` in 0017, which belongs to the site repository. No runtime code reads these paths — every hit in `core/`, `api/`, `panel/` and `tests/` is a docblock naming a decision or an audit; the one code touch is the directory skip list in `tests/core/i18n/CatalogSplitTest.php` (`.agent` → `.agents`), and `bin/build-release.sh` ships an explicit include list that never carried either folder. Core suite **1386 tests / 3390 assertions / 0 failures** (1 pre-existing skip) — same counts as before the move. Follow-up owned elsewhere: agent memories and editor configs *outside* this repository that hard-code the old `.agent/` path have to be corrected where they live.

### Changed (Panel)

- Block reorder actions now disable movement past the first/last block, and the floating type/actions controls have an 8px card inset with a 4px gap to avoid crowding the edge.
- The block type picker now traps keyboard focus, exposes dialog/close semantics to assistive technology, and returns focus to its opener when dismissed.

### Fixed

- **The CI image stopped shipping an EOL Node** (`ci/php-ci.Dockerfile`, C25): the image took Node from apt (`nodejs npm` on the PHP base image), which is **v20.19.2** — EOL since 2026-04, and not what anyone developing here runs (the dev host is **v22.22.3**). The consequence was a permanently red gate: the `Jest (panel JS)` job failed on every run since at least run 253 with two panel suites that *cannot even start* — `TypeError: Cannot read properties of undefined (reading '_version')` inside jsdom's `HTMLCollection-impl` via the window named-property path — while `npm test` was green on every dev machine. Measured with this repo's own `package-lock` (jsdom **26.1.0** identical in both): in the old image (Node v20.19.2) **2 suites fail, 209 tests pass**; in the rebuilt image (Node v22.23.3) **13 suites / 227 tests pass** — same checkout, same `node_modules` mounted read-only, only the image's Node differs. The Node major is now pinned by copying `/usr/local/bin/node` + `/usr/local/lib/node_modules` from `node:22-bookworm` (npm/npx by symlink, the workflow calls `npx jest --ci`), so the base image's apt channel cannot move it under us. Rebuild: `docker build -f ci/php-ci.Dockerfile -t gestalt/php-ci:8.2 .` — the runner refers to the tag by name, so the next job after a rebuild uses it with no runner config change.

- **The backup-script guard test was blind to the uid it runs under** (`tests/core/BackupScriptTest.php`, C24): the core CI job has been red on **every** run since at least run 253 (measured 2026-10-16 through the Gitea API: runs 253-262, `PHPUnit (PHP 8.2)` = failure and `Jest (panel JS)` = failure), and the failing line was `testAFailedRunNeverLeavesThePreviousOkStanding` — “Failed asserting that 0 is not identical to 0”. The test injects its failure with a **0500 target directory**, but the job container runs as **root**, and root writes through a mode bit. Measured in the CI image (`gestalt/php-ci:8.2`) with the test's own app fixture: uid 0 → `exit 0` and the status file left at `"status":"ok"` (the guard this test exists for is never reached); uid 1000 → `exit 1` with `cannot create backup target`. The fixture now makes the target a **regular file**: `mkdir -p <file>/daily` fails with ENOTDIR for every uid, and the script reaches the same guard. Verified in the CI shape — pre-fix code as root **1 failure**, fixed code as root **OK (1 test, 3 assertions)**, full suite as root **1386 tests / 0 failures** (8 skipped), full suite on the host (uid 1000) **1386 tests / 3390 assertions / 0 failures** (1 pre-existing skip). Ops note for anyone reproducing the CI shape locally: bind-mounting a worktree into a root-uid container leaves **root-owned** `tests/tmp/` and `.phpunit.result.cache` behind, and the next host run then reports ~81 permission errors — clean them from inside the container.

- **The upload endpoint rate limits before the work, not after it** (`api/files/upload.php`, `tests/api/UploadRateLimitOrderTest.php`, C22): `RateLimiter::attempt('file-upload', 20, 60)` was the **last** check in the file (line 144, measured 2026-10-16). A request that was going to be rejected by the limit had already been read by `finfo_file()` across the whole upload (`maxFileSize` defaults to 10 MB) and, for `.svg`, loaded into memory, DOM-parsed by `Sanitizer::sanitizeSvg()` and rewritten to the temp file. The limit protected the disk write, not the CPU — the half an attacker scales on. The block now sits directly after `Auth::requirePermission('file.create')` + `Csrf::require()` and before the `$_FILES` handling: still behind auth and CSRF, so an off-site request cannot empty a real editor's bucket, and what stops now is the processing (PHP has already accepted the bytes at SAPI level — that half belongs to `upload_max_filesize` and the server body limit, not to this file). A scan of every endpoint carrying a limit found one other file with work in front of it, `api/pages/blueprint.php:55` — that is the **GET** read path parsing a small `_fields.yml`, while its POST write path limits first, so it stays as it is. Three tests: the ordering pin (auth/CSRF before the limit, `finfo_open` / `sanitizeSvg` / `move_uploaded_file` behind it), the 429 branch survives the move, and a repo-wide tripwire over `api/**` that fails when any endpoint puts file work in front of its own limit (the C19 tripwire pattern). Mutation-verified: two of the three are red against the pre-fix file. Core suite **1386 tests / 3390 assertions / 0 failures** (1 pre-existing skip).

- **The backup pruner retains per type and never leaves a half-deleted backup behind** (`core/utils/backup-cleanup.php`, `tests/core/utils/BackupCleanupTest.php`, C21): the docblock promised `maxCount` "per type" while the code counted the **whole directory** — and in `api/plugins/delete.php` one directory holds one type per plugin, so a busy plugin's backup churn deleted another plugin's last restore point. The "always keep the newest" rule had the same shape: it kept exactly one backup **overall**, so an age sweep (`maxAgeDays`) could wipe a type entirely. Second defect, worse for a restore tool: `removeBackup()` deleted file by file and the caller recorded only `Failed to delete: <path>` — the partial husk stayed under the **original backup name**, reported as neither deleted nor kept, which is a tree that looks like a restore point and is not one. Now: retention is applied inside each type (the name before `_YYYY-MM-DD_HH-MM-SS`, which may itself contain underscores), the newest backup **of every type** is preserved, and a removal renames the directory to `{name}.removing-{unix}-{seq}` **before** its first byte is deleted — if the delete then fails, the remainder sits at the marker (not matched as a backup, named in `errors`, retried by the next run's sweep); if the rename fails, nothing was touched and the backup stays listed in `kept`. Five new tests (the class had **no test at all**), 12 assertions: per-type retention, newest-per-type survives an age sweep, a blocked delete leaves nothing under the backup name and keeps the undeletable part at the marker, a leftover marker is swept on the next run, names outside the backup format are untouched. Mutation-verified: against the pre-fix implementation four of the five are red. Core suite **1383 tests / 3377 assertions / 0 failures** (1 pre-existing skip).

- **The Apache configuration denies the repository directory** (`.htaccess`, `tests/core/HtaccessSyntaxTest.php`, C23): the shipped Apache file named `.cache`, `.logs`, `.backups` and `content/` as protected, but never `.git` — while the shipped nginx reference has denied **every** dot path since F1 (`location ~ /\. { deny all; }`). The two files disagreed about the one directory that holds the whole project. Measured 2026-10-16 on the live stack (found while closing weberruss.studio O16), with a guard installed in the docroot *above* this file: `GET /cms.gestalt/.git/refs/heads/main` answered **200 41 B** and `GET /cms.gestalt/.git/objects/pack/pack-1ceba15….pack` answered **200 75 719 101 B**, while checkouts **without** their own `.htaccess` answered 404 at the same depth. That is the mechanism worth knowing: a guard in a parent `.htaccess` is not final for a directory that carries its own rule set — the directory's own rules decide — so a protection the host has to write per checkout is not a protection. `RewriteRule ^\.git/ - [F,L]` forbids the request (it is not routed to the front controller: `testMissingMediaIsLeftToTheFrontController` keeps that the single 404 mechanism in this file). `testTheGitDirectoryIsDeniedAndBothConfigsAgreeOnIt` pins the rule and the nginx parity; mutation-verified — remove the rule, the test goes red. Core suite **1378 tests / 3365 assertions / 0 failures** (1 pre-existing skip).

- **The locale endpoint runs its config write under the site config lock** (`api/locales/index.php`, `tests/api/LocalesConfigLockTest.php`, C20): the C17 entry names it as a side finding — “same defect class, to be picked up as its own task” — this is that task. The endpoint read `site/config.php` at the top of the request, edited the locale block and wrote the whole document back through the bare global `atomicFilePutContents()`: a user created by `api/users/*.php` in the same window started from the same config and the locale write silently discarded it. The POST write path now runs the whole read-edit-write cycle inside `withSiteConfigLock()` (a failing handler returns false and the file stays untouched); GET stays lock-free. Side fix found on the way: an unknown action set `http_response_code(400)` and was then overwritten to 200 by the shared status line — the status now lives in the result. `LocalesConfigLockTest` (3 tests, 18 assertions) forks the real endpoint against a scratch config (Decision 0016): while the parent holds `<config>.lock` the write must not happen — it does on the pre-fix endpoint, mutation-verified; a GET must complete while the lock is held; an unlocked `add` writes valid config that keeps the rest of the document. Core suite **1378 tests / 3361 assertions / 0 failures** (1 pre-existing skip).

- **Temp file names stop being guessable** (`core/plugins/plugin-platform.php`, `core/plugins/plugin-manager.php`, `core/update/migrator.php`, `tests/core/TempFileHardeningTest.php`, `tests/core/update/MigratorTest.php`, C19): four sites built temp paths as `<target>.tmp.<uniqid()>` or `plugin-install-<uniqid()>` — `uniqid()` is time-based, so on a shared host a local user who knows the target path can pre-create the temp file or staging directory and redirect the atomic write (2026-10-16 audit). All four now use `tempnam()` in the target's own directory (rename stays on one filesystem, the name is random, creation is atomic): the platform ZIP download, the install staging directory (tempnam file unlinked, replaced by mkdir — which closes the pre-creation race), `saveSettings()` and the migrator status write. The audit also listed `plugins/live-presence` — that plugin does not exist in the core repo, nothing to fix there. `TempFileHardeningTest` (2 tests): a source tripwire over the three files (fails on any `uniqid()`-built path, requires `tempnam`) plus `saveSettings()` behaviour through the real private method (content correct, no leftovers); a migrator test pins that `record()` leaves no temp file in `content/`. The tripwire fails on the pre-fix sources, mutation-verified. Core suite **1375 tests / 3343 assertions / 0 failures** (1 pre-existing skip).

- **Rate limit files stop accumulating forever** (`core/security/ratelimiter.php`, `tests/core/RateLimiterTest.php`, C18): every distinct `rate:<action>:<IP>` left a JSON file in `core/cache/rate_limits/` and nothing ever removed it — `cleanup()` existed but had **no production caller** (2026-10-16 audit). `check()` now calls `maybeCleanup()`: a `.cleanup` marker file in the rate-limit directory is the clock, and a request sweeps only when the marker is older than 300 s, under `LOCK_NB` so concurrent processes do not sweep in parallel (per-request cost: one `fopen` + `flock` + `stat`). The sweep's cut-off is `Config::RATE_LIMIT_API_WINDOW` (900 s) — a file only holds entries inside the caller's window, so an mtime older than the largest window in use means fully expired. The obvious counter trigger does not work and was measured dead: PHP resets statics per request and production calls `check()` once per request, so `total_requests % 100` never reaches its threshold (one request, no sweep — the test asserting 100 sweeps only passed because a CLI process keeps statics alive). The audit's literal one-liner (unlink on empty write) is a dead branch too — `attempt()` always appends the current timestamp, so no production path ever wrote an empty list; it was dropped rather than widened behind a test seam. Two new tests in production shape (a single `check()` sweeps after the interval; a fresh marker must not sweep), the first red against the counter version. Core suite **1377 tests / 3358 assertions / 0 failures** (1 pre-existing skip).

- **The auth config writers close their read-modify-write under the site config lock** (`core/security/auth.php`, `tests/core/AuthConfigLockTest.php`, `tests/core/AuthTest.php`, C17): `Auth::migratePasswordToArgon2id()` and `Auth::changePassword()` read `site/config.php`, rewrote the `users` array and renamed it over the file — with nothing between read and write. The other config writers (user create/update, site settings) all hold `withSiteConfigLock()` around exactly this block, and these two did not: a concurrent `api/users/create.php` started from the same config and the later rename silently discarded the other's change (finding 6 of the 2026-10-16 audit). Both writers now run their read-modify-write inside `withSiteConfigLock()` and re-validate under the lock — the migration re-checks `needsRehash()` + `password_verify()` on the fresh config, `changePassword()` re-verifies the current password and answers "Current password is incorrect" without writing when a concurrent request already changed it (the house pattern of the `&$notFound` flag from `api/users/update.php`). Two latent bugs in the same functions surfaced through the new tests: (1) the migration mutated a **copy** — `$users = $config['users']` then `var_export($config)` — so it wrote the unmutated config back and returned `true` while the hash in the file never changed (the pre-existing unit test papered over this by updating the config manually instead of calling the method); (2) `Auth::needsRehash()` delegated to `password_needs_rehash()`, which reports true whenever **any** parameter differs — with configured parameters weaker than the stored ones (the test bootstrap's reduced `m=2048,t=1`) every login would have downgraded-rehashed, so the "does nothing for argon2id" test only passed thanks to bug (1). A hash whose parameters meet or exceed the configured ones now never triggers a rehash; weaker ones still upgrade on login. The private `Auth::atomicFilePutContents()` is gone — it became dead code once both writers use the shared lock helper (the global `atomicFilePutContents()` in `core/helpers.php` serves the other 15+ call sites). `AuthConfigLockTest` (2 tests, 14 assertions) proves it behaviourally: the parent process holds `flock` on the config lock, the real method runs in a child process — it must not finish while the lock is held (a settle window makes the check a statement about the lock, not about speed) and must finish and persist the new hash after release (argon2id in the file, `password_verify()` true). Two `AuthTest` additions pin the rehash semantics (stronger params → false, weaker → true). Core suite **1369 tests / 3331 assertions / 0 failures** (1 pre-existing skip), green twice in a row. Named side finding, out of scope: `api/locales/index.php` writes `site/config.php` through the bare global `atomicFilePutContents()` without the lock — same defect class, to be picked up as its own task.

- **Raw HTML in Markdown content is escaped before rendering** (`core/utils/str.php`, `tests/core/SanitizerTest.php`, C16): `Str::markdown()` emitted the base text of every line without HTML escaping — only code spans, link labels and image alts were protected, so content from the editor role (untrusted input surface) carrying `<script>alert(1)</script>` reached the front end as live markup (stored XSS; every front-end template renders content through this one function). Now `parseInlineMarkdown()` HTML-escapes the input line up front, so headings, list items, plain paragraphs and the inside of `**bold**` / `*italic*` can no longer produce tags; the code-span callback drops its second escape, and the link/image callbacks decode their captures before the scheme check and BASE_URL prefix and re-escape them for the attributes — URLs keep their single `&amp;` encoding (no double escaping). The `javascript:` / `data:text/html` scheme block is unchanged, now applied to the decoded URL. Six new regression tests in the SanitizerTest XSS section (script in a paragraph, `onerror` image in a heading, `onload` svg in a list item, plain `<`/`>`, HTML inside bold/italic, query-param link). Core suite **1363 tests / 3311 assertions / 0 failures** (1 pre-existing skip).

- **The settings toggle applied its 8 px gap twice** (`panel/css/admin.css`, E43): `.plugin-toggle` is the flex container that owns the spacing between its children and declares `gap: var(--space-8px)`, while `.plugin-settings-hint` — a child of that button — added `margin-left: var(--space-8px)`. Measured in the live panel and in the E18 harness at a 1440 viewport: the toggle measured **381.67 px** where the design draws the gap once (**367 px** at the board's own font binaries). The margin is gone; the container's gap is the single source. The residual that remains against the board is the named font-binary difference (the panel's Geist / Martian Mono woff2 measure wider than Penpot's hosted copies — name 129.67 px against 125 px), not a second gap. The same measurement closed the item E18 had recorded next to this one: the chevron box (16 x 16) sits **0 px** off the hint box centre (`inline-flex; align-items: center`), not 5.5 px below it. CSS-only change; core suite **1357 tests / 3299 assertions / 0 failures** (1 pre-existing skip), jest **12 suites / 218 tests**.

- **The cache store is namespaced by its content root, and a test run never shares the live cache** (`core/cache/cache.php`, `tests/bootstrap.php`, `tests/core/cache/CacheTest.php`, `tests/core/cache/CacheRootIsolationTest.php`, Decision 0017): cache keys name a collection and a file, never their directory — `entry:<collection>:<file>:<locale>`, `collection:entries:<name>:<locale>`, `page:content:<slug>` — so a fixture entry and a live entry of the same collection and file name minted the **same key**, and the suite shared the live `BASE_PATH/.cache`. Measured in `weberruss.studio`: after one full suite run the studio frontpage rendered cards without copy and without cover (`<img class="cover" src="uploads/studio/">` → two 403s) — **22 909 B / 5 empty cover names** against **27 599 B / 0** after a cache clear. The cache inventory after a suite run held entry lists whose `directory` was `…/tests/tmp/content/collections/{cases,news,thoughts}`, one list under a former deployment root (`/var/www/html/…`), and 15 entry files carrying the fixture's `mtime` (1791295328) instead of the live file's (1791290592). Third and fourth occurrence of a symptom the studio memory note (2026-09-22) had already recorded twice without the mechanism. Now: `CACHE_DIR` is the single address of the cache directory (the Decision 0014/0016 pattern), the bootstrap points it at `tests/tmp/.cache` and removes it with the run; file names derive from **root + key** (root identity = `realpath(CONTENT_DIR)`, fallback `BASE_PATH`) while the keys themselves stay unchanged, so every `forget()` call keeps working; tag indices carry the root as its own path segment and `removeKeyFromTags()` globs only this root's indices — found by the new test, the old `tags_*.json` glob let one root delete a key out of another root's index and unlink the emptied file, silently costing that root its tag invalidation. `CacheRootIsolationTest` (5 tests, 22 assertions) proves it behaviourally; five mutations each caught (entry name from key alone → 3 failures, no `CACHE_DIR` → 1, un-namespaced tag file → 1, shared tag glob → 1, root identity ignoring `CONTENT_DIR` → 1). Core suite **1357 tests / 3299 assertions / 0 failures** (1 pre-existing skip). Deploy consequence: existing cache files are orphaned by the new names — forward-sync, then flush the runtime cache once.

- **A test run never writes the site config that holds the real login credentials** (`core/security/auth.php`, `core/helpers.php`, `tests/bootstrap.php`, `tests/Support/SiteConfigFixture.php`, `tests/core/SiteConfigIsolationTest.php`, Decision 0016): `Auth` read the config at a path fixed to `core/security/` (six places), so testing `Auth` meant overwriting `site/config.php` and restoring it afterwards. Measured in `weberruss.studio`: an interrupted Auth run left that file as its fixture — **378 B**, one user `testuser`, only the `users` + `locale` keys (`site`, `upload`, `update`, `cache`, `revisions`, `trash` gone) — and the panel login answered `401 Invalid credentials` for an account that no longer existed; `19:50` and `20:25` in `www/.logs/2026-10.log` are the failed attempts of the owner. The restore machinery made it worse: the next run snapshotted the **fixture as its "original"** and wrote it back, destroying the last copy. Now the config has one address — `SITE_CONFIG_FILE`, defined at every entry point that defines `SITE_DIR`, resolved by `site_config_file()` and `Auth::configFile()` (28 call sites in `core/`, `api/`, `panel/`, `index.php`) — and the suite runs against a copy: `tests/bootstrap.php` copies `site/config.php` to `tests/tmp/site/config.php` per run, same shape as `CONTENT_DIR` (Decision 0014). Fixture-written configs carry the marker `gestalt test config`, and bootstrap **refuses to restore an artifact** — that cascade was the actual destroyer; the backup guard remains as last line and now reports `FEHLER` when a test needs it at all. `SiteConfigIsolationTest` (6 tests, 16 assertions) proves it behaviourally: a real `Auth::attempt()` + `Auth::changePassword()` leaves the real `site/config.php` fingerprint-identical (size + mtime + sha256), both resolvers name the scratch copy, no production file builds a config path by hand outside six named places, and the artifact case is played through in a child process. Core suite **1300 tests OK** (1 pre-existing skip), `site/config.php` fingerprint identical before and after (`1362 B`, `sha256 caab03e6…`).

- **The self-update guard sees the repository that tracks the installation** (`core/update/updater.php`, `tests/core/update/UpdaterGuardTest.php`, Decision 0015): the guard looked only at `BASE_PATH/.git`, so a project that ships the core as a committed subdirectory — weberruss.studio/www, where the repository is one level up — was not recognised as a git-based deploy. Measured: the same suite was green in the core (git checkout at the root) and red in the snapshot (2 failures, the guard answered "Self-update is disabled" where the test expected "git"). The test was not the bug: with `update.enabled = true` the self-updater would have overwritten files the repository owns, and in that snapshot those files are the frontend. `gitRootOf()` now walks up from the installation (max 4 hops), counts `.git` as directory **or file** (worktree "gitdir: …"), and the message names the owner: "… a git checkout (tracked by the repository at <path>) — update it with git pull …". The bound is deliberate: a repository beyond it does not decide the installation, a release installation with no repository around keeps the opt-in path. Tests 7 → 12 (20 assertions): repository on the root, one level above, worktree file, beyond the bound, none. Core suite 1233 tests OK (1 pre-existing skip).

### Added

- **The test suite never writes versioned content** (`tests/bootstrap.php`, `tests/core/ContentIsolationTest.php`, Decision 0014): a single `phpunit` run used to leave four files in `content/` — `content/revisions/news/new-slug/`, `content/revisions/news/blocked-target/` and two `content/revisions/e9-globals-*` directories. Here that hid behind the ignored `/content/`; in a project that versions its content (weberruss.studio/www/content) the same run produces a diff of files no user created. `CONTENT_DIR` now points at a fresh copy of `content/` under `tests/tmp/content/` (rebuilt per run, removed at exit, `TESTS_KEEP_TMP=1` keeps it, path git-ignored), and the derived directories follow because they are built from `CONTENT_DIR`. Production code may no longer build a content path from `BASE_PATH`: fixed in `api/activity/index.php` (6 places) and `api/trash/show.php` (1) — both silently bypassed the constant. `ContentIsolationTest` (5 tests) proves it behaviourally: a real entry save that records a revision must leave the versioned tree byte-identical (path + size + mtime fingerprint), plus the constant, the derived dirs, the tripwire over `api/`, `core/`, `panel/`, `site/` and the ignore rule. Measured: 1228 tests OK (1 skipped), `content/` fingerprint identical before and after the run, scratch tree gone at exit. Side finding while building it: a bootstrap shutdown handler is inherited by forked children (`CacheTest` forks eight) — eight siblings deleting the same tree raced into an uncaught iterator failure and exited a child with 255, so the cleanup checks the owning PID.

### Added

- **Translation catalogs are split by reader** (`panel/translations/{en,de}.json`, `site/translations/{en,de}.json`, `core/i18n/translator.php`, `tests/core/i18n/CatalogSplitTest.php`, Decision 0013): one catalog used to hold everything — measured **716 keys**, of which **444** were referenced from `panel/**` and **45** from `site/**`. Front-end templates looked their few words up in a table of admin labels, and `api/locales/ui.php` shipped the whole mixed catalog to the browser as the panel's UI payload. Now the panel reads `panel/translations/` (629 keys) and the site reads `site/translations/` (104 keys); the scope is declared at the entry point (`Translator::setScope()` in `panel/index.php` / `api/bootstrap.php` / `index.php`), default `both` so undeclared CLI and test code never reads an empty table. 17 keys are deliberately present in both catalogs and named in `CatalogSplitTest::SHARED` — an unnamed duplicate fails the test. `api/locales/diff.php` reports coverage over the catalog pair (`Translator::readLocaleCatalogs()`): a locale that covers only one half is not translated. The split is guarded, not documented: `CatalogSplitTest` (8 tests) derives usage from the source tree (real `t()`/`__()` arguments, not any string that happens to appear) and requires every panel reference in the panel catalog, every site/core/api reference in the site catalog, en/de parity per catalog, and no referenced key lost. Named side finding, not part of this change: **224 keys of the old catalog are asked for by no code any more** (`heading.all_pages`, `action.confirm`, `toast.file_uploaded`, `breadcrumb.plugins`, …) — kept (union still 716), removable as its own task.

### Changed

- **Every select in the panel carries one radius token** (`panel/css/admin.css`, `tests/panelSelectRadius.test.js`, E41): the request asked for "the select form with the border radius 10px (as a variable)". Measured before: no select carried 10px, and no 10px radius token existed — the select radius came from the **spacing** vocabulary. `.form-group` / `.editor-field` / `.form-field` select = `var(--space-8px)`, `.config-field` select and `.sort-select` = `var(--space-4px)`, `.pf-field select` = `var(--radius-md)`, and `.pb-field-row` / `.pb-add-row` select had **no radius rule at all** (UA default). Now `--radius-field: 10px` lives in the Radius Tokens block (between md 8 and lg 12, named for the control, not the number) and one shared block maps all nine select families onto it — the house pattern C1 uses for the select surface: same selector list, later in source order, so each entry outranks the component rule it re-maps. Inputs and textareas keep their own radius: the request names the select, and those groups also carry width/padding/border for the inputs, so `select` cannot simply be removed from them. Measured in the live panel (worktree, authenticated, 1440): `#field-template` (`.form-field select`) **8 px -> 10 px**, `#entry-sort-select` (`.sort-select`) **4 px -> 10 px**. `panelSelectRadius.test.js` (9 tests) proves the token, coverage of all nine families, the **effective** radius per family in cascade order, and that no input/textarea rule moved; three mutations each caught (drop a family from the shared block -> 3 failures, move the block before the component rules -> 5, token value 8px -> 2). Suites: core **1357 tests / 3299 assertions / 0 failures** (1 pre-existing skip), jest **13 suites / 227 tests**.

- **Panel selects share one mint surface** (`panel/css/admin.css`): every form `<select>` in the panel (`.form-group`, `.form-field`, `.editor-field`, `.config-field`, `.pf-field`, `.pb-field-row`, `.pb-add-row`, `.sort-select`) now takes its surface from the new `--color-select-bg` / `--color-select-text` tokens instead of the per-component `--color-bg` / `--color-white` — the studio mint `#c6ffd5` with dark ink, in **both** themes (a light accent keeps dark ink, the same rule the site applies to the capacity badge and the nav pill). One consolidated block instead of eight per-component backgrounds. Measured over the real `admin.css` in a harness (8 select contexts, light + dark): background `rgb(198,255,213)`, color `rgb(0,0,0)`, contrast **18.67:1**; `.block-inline-lang-select` stays transparent because its own class outranks the shared rule.

### Fixed

- **Dev router cannot serve AVIF** (`router.php`): `$staticExts` listed `webp` but not `avif`, so every `.avif` file — including the derivative ladder the image-variants plugin generates — was handed to `index.php` and answered 404 under `php -S`. Measured against the weberruss.studio snapshot: `site/assets/studio/studio-virtual-1440w.avif` (126 490 B on disk) → **404**, its `.webp` sibling → 200; with `avif` in the list all four AVIF test files return **200** with their exact byte counts and `/studio` still renders 200. Any host that runs this router silently loses AVIF for clients that prefer it. The list also carried `woff2` twice — the duplicate is gone.

- **Panel „Files“ view: images resolve proxy-proof** (`core/files/file-urls.php`, `api/files/index.php`, `api/files/upload.php`, `panel/js/app.js`): the files API emitted BASE_URL-prefixed upload URLs, which the browser doubled behind the production proxy (`https://weberruss.studio/weberruss.studio/www/uploads/…` → 401) — the Files grid, media picker and lightbox showed no images in production while dev (where BASE_URL equals the real URL path) looked fine. The API now returns portable root-absolute references (`/uploads/…`, symmetric with `portableUploadPaths()`) via the new `FileUrls::portable()`, and the panel routes display references through `window.BASE_URL` (derived proxy-proof from `location.pathname`, Decision 0005) at the grid, picker and lightbox; copy-URL and field insertion keep the portable reference. Covered by `FileUrlsTest` (3).

### Added

- **Panel hosts Martian Mono Regular (400)** (`panel/fonts/MartianMono-Regular-{latin,latin-ext}.woff2`, `panel/css/admin.css`): the panel declared only the **300** face while its own CSS and the inherited UA weight ask for **400** — measured on the live panel: 112 rendered elements compute `font-family: "Martian Mono"` at `font-weight: 400`, while `document.fonts` reported exactly one loaded face (`Martian Mono 300`). A 400 request against a 300-only family renders the Light file (or a synthesised bold), so every declared regular weight — including the SOT steps `font__button__base` / `font__button__xs` — was not visually true. The Regular pair uses the same Google Fonts subset split as the existing Light pair (identical `unicode-range` blocks; latin 10 352 B / latin-ext 7 536 B, distinct checksums). Residual, named: 500/600/700 requests still have no hosted face.

- **Panel „Files“ view: folders open, subfolders editable, touch-safe actions** (`panel/js/{router,app,api,store}.js`, `panel/css/admin.css`, `core/utils/path-validator.php`, `api/files/{delete,rename}.php`, `site/translations/{en,de}.json`): the Files view becomes a real two-level file manager instead of a root listing with dead affordances. **Folders open** — `router.navigate` carries `subdir` (`#/files?subdir=…`), the handler lists that folder, the breadcrumb leads back; the **Create New Folder** button was a dead button (action missing from `actionRegistry`) and now opens a confirm modal (name validation, i18n, toast). **Files inside folders were locked**: `delete.php`/`rename.php` accepted no `subdir` and `validateFilename` rejected `/` — new `PathValidator::safeSubdirPath()` (the base directory itself stays valid, traversal and `no/slash` rejected) plus `subdir` through both endpoints; covered by 5 new `PathValidatorTest` cases. **Touch/keyboard**: action buttons were `:hover`-only (invisible on touch, unreachable by keyboard) — the reveal contract is now `@media (hover: hover)` + `:hover`/`:focus-within`, always visible on `hover: none`; `@media (any-pointer: coarse)` grows action buttons to 32px and checkboxes to 24px (WCAG 2.2 target size, measured min target 24px at 390px, no horizontal overflow). **Role-honest**: the drop-zone only renders for roles with upload rights (`mitarbeiter` saw an affordance that could never work), and a window-level guard keeps a file dropped outside the zone from navigating away. **Filters compose**: Orphans ∧ Search (was: each overwrote the other), a „no results“ row when a filter matches nothing, and Select-All skips hidden rows (with a filter active it selected 3 of 9 visible rows, not all 9 — a bulk delete of what you never saw). **Usage index** is invalidated on upload/delete/rename (badge „orphan“ without reload, was session-cached and stale). **Folder cards share the file-card anatomy** (border/radius/badge measured equal), the heading counts files + folders, and the whole view is i18n-complete (18 new keys en/de; it was hardcoded English). Evidence: `docs/audits/2026-09-29-files-ux/` (before/after light/dark/mobile + `measurements-after.json`).

- **Penpot-MCP: stufenweise Abfrage als Kontextschutz** (`.agents/skills/penpot-to-gestalt/SKILL.md` § 0, `.agents/rules/agent-orchestration.md`): MCP-Daten werden schrittweise angefordert — erst Struktur (Seitenliste, dann Boards mit Name/id/`w`/`h`, dann direkte Kinder mit bbox/`visible`), erst zuletzt Blattwerte (Fills, Strokes, Shadows, Typografie) pro Form. Grund: ein Board-Baum-Dump in einem Aufruf sprengt den Kontext und verdrängt den Rest der Aufgabe; der Shape-Subtree wird über `map`/`filter` projiziert und in ~20er-Chargen gearbeitet, statt das Shape-Objekt zu serialisieren.

- **Agentic workflow layer: skill `gestalt-template`, `penpot-to-gestalt` iterated, spacing law** (`.agents/skills/gestalt-template/SKILL.md`, `.agents/skills/penpot-to-gestalt/SKILL.md`, `.agents/decisions/0012-spacing-ladder-variables-and-optical-corrections.md`, `.agents/rules/css.md`, `.agents/features/blueprints.md`, `AGENTS.md`, `.agents/audits/2026-10-01-skill-drift-penpot-to-gestalt.md`): template authoring gets its own workflow skill — page vs. collection vs. globals, blueprint sources and priority, the **field-type vocabulary verified against `FieldRegistry::DEFAULT_TYPES`**, the binding **link-field rule** (every visible link is a field, href-guarded, internal links as slugs), `component()` scope, `globals()`, i18n, URL policy per repo, and the plugin branch per Decision 0010. `penpot-to-gestalt` was audited against current core and corrected: dead `snippet()` / `site/snippets/` references (E19/E25 renamed them to `component()` / `site/components/`), the asset-URL rule split into core `url()`/`asset()` vs. site-snapshot `studio_url()`/`studio_asset()` (Decision 0005), `Str::markdown` limits completed (no blockquote, no tables, no nested lists; `content.markdown` hook named), panel-editability added to verification, and a **drift marker** (“Verifiziert gegen <sha>”) added to both skills. Decision 0012 makes the number law decidable: token → ladder (`4 · 6 · 8 · 12 · 16 · 20 · 24 · 32 …`) → named variable → literal with measurement comment, and **negative margins from the design are optical corrections, not distances** — implemented individually, patterns become variables, single cases may stay literal; deviations and corrections are listed in audits. `.agents/features/blueprints.md` corrected: it listed 12 field types the registry does not have and omitted 4 real ones. `AGENTS.md` now points at the skills (Decision 0011 requires AGENTS.md → rules → decisions → skill as the entry chain).

- **Panel „Plugins“ page iteration: scannable status, filter chips, alphabetical order** (`panel/js/app.js`, `panel/css/admin.css`, `site/translations/{en,de}.json`): the installed-plugins list becomes scannable before it is readable — active plugins wear a **status pill with a success dot** (inactive: muted pill, incompatible: warning pill), inactive cards recede typographically (`opacity: 0.55` on name/version — the strict B/W palette has no gray text tokens; same mechanism as `.preset-chip.is-dup`), and the destructive **delete drops out of the primary row** into an icon button (danger contour on hover, `aria-label`/`title`, confirm dialog unchanged). The header now carries the distribution — “Plugins (7) · 6 active · 1 inactive · CMS 1.2.0” — above **filter chips All/Active/Inactive with counts** that share the `.translation-filter-btn` formal language (one source of truth), plus a truthful empty-state note when a filter matches nothing. The list sorts alphabetically (`localeCompare`, base sensitivity) instead of install order, settings cards announce “Settings ⌄” instead of a bare chevron, descriptions are capped at a 720px reading measure (same as `.plugin-settings`), and the whole page is i18n-complete (22 new keys en/de; the page was hardcoded English). Two bugs fixed on the way: `.empty-state { display:flex }` overrode the `hidden` attribute (filter empty-state was always visible — same trap `.plugin-settings[hidden]` already documented), and the active filter chip was **white-on-white in dark mode** (`color: #fff` hardcoded while dark flips `--color-primary` to white — pre-existing on the translation matrix too, now tokenized via `var(--color-white)`). Evidence: `docs/audits/2026-09-29-plugins-ux/` (before/after light/dark/expanded/mobile + measurements).
- **Panel „Globals“ iteration: data cards, stacked sections, role-aware forms** (`panel/js/app.js`, `panel/css/admin.css`, `site/translations/{en,de}.json`): the globals area gets its own visual role instead of borrowed plugin cards — each globals collection renders as a full-width **data card** (header with name + `SINGLETON` badge, full-width toggle). The inline form **stacks its sections vertically at full width** (the old renderer leaked an unclosed `form-section` div, nesting every section inside the previous one's 2-column grid — a 720→355→173 px cascade); fields keep the 2-column grid (1 column ≤ 768 px), the **Save bar sits full-width under all sections** (top border), and the **parts overview is a clearly separated full-width section** below the cards. **Roles take on their part**: every authenticated role opens the page (`collection.view`), roles with `entry.edit` (admin/redakteur/autor) get the save flow, roles without it (mitarbeiter) get a **read-only form** — disabled controls, no Save button, an explanatory note — instead of a dead button that failed on click. New i18n key `globals.readonly` (en/de).

- **Panel „Globals“ area: own top-level section for global data + parts** (`panel/index.php`, `panel/js/app.js`, `panel/js/api.js`, `panel/css/admin.css`, `site/translations/{en,de}.json`): new nav entry **Globals** in the Content group (all authenticated roles) with route `#/globals`. The page renders one card per globals (singleton) collection with an **inline form** — field schema from `Blueprint::formSchema()`, 2-column `form-grid`, groups via the `section` field type, save through the existing entry API (singleton update + `cache()->flush()` since E9) — no jump into the collection editor anymore. Below it, a **read-only parts overview (admin-only)**: all `site/parts/*.php` files with the templates that include each one (usage scan over `site/templates/`), served by the E19 `api/parts/index.php` endpoint. The old **Globals tab in Site Settings is gone** (General/Languages/System remain); the "New entry" hint for globals collections now points to `#/globals` instead of Site Settings. i18n en/de complete.

- **Panel settings overhaul: expandable plugin cards, fragment-mode plugin panels, self-hosted Geist Medium** (`panel/js/app.js`, `panel/css/admin.css`, `panel/index.php`, `panel/fonts/Geist-Medium.woff2`, `api/plugins/index.php`, `plugins/hello-world/plugin.json`): the Plugins page renders plugin cards with expandable settings access; a plugin panel page (`plugins/<slug>/panel.php`) opens in the panel chrome in fragment mode (`?fragment=1`) instead of a full-document navigation — the CSP nonce is read via the script IDL property (Chrome hides the nonce content attribute after use, "nonce hiding"), the embed base is root-relative, and data-attribute escaping also covers single quotes. Inline cards (the Settings page) have no `settingsUrl` and are never replaced by a `fetch("undefined")`. The panel loads Geist Medium self-hosted for the large headings (`--font-heading`), the Settings page renders as cards, and the manifest `license` (optional, validator-checked) is surfaced by `api/plugins/index.php` next to the author in the card meta line, where author / license / CMS requirement now render independently — one missing piece no longer hides the others. The bundled hello-world manifest declares `license: MIT` as the reference. Back-synced from the weberruss.studio snapshot (commits 6207be9, 2f55b00, 52d742b), where the panel work had landed ahead of core main; this makes core the single source of truth for the panel again.

- **Design markers `@design` + penpot-sync config** (`style.css`, `panel/css/admin.css`, `penpot-sync.config.json`): every component, part and module mirrored in the Penpot file is now anchored by a `/* @design <syncId> [selector:…] */` comment above its CSS rule (35 markers across the frontend stylesheet and the admin panel), so design↔code pairing works on stable ids instead of guessed class names. `penpot-sync.config.json` declares the marker name, sync direction, token groups, the code include/token paths and the Penpot page map (`cmp.`/`part.` → `01 · Components`, `mod.panel`/`page.panel` → `03 · Admin Panel`). The pipeline's working area (`.penpot-sync/` — helper scripts, captured DOM/exports, `auth-state.json` carrying a session cookie) is git-ignored and stays out of the repository. Included: formatter line-wrapping in `panel/js/app.js` and three e2e specs.

- **Filter chaining for plugin filters** (`core/events/events.php`, `core/plugins/plugin-manager.php`): new `Events::filterChain()` runs every listener in priority order, each non-null return replacing the carried value. Plugin filters dispatched through `PluginManager::filterEvent()` now use it — with the previous first-non-null semantics, one plugin that always rewrites the page (e.g. an SEO head-injector) silently starved every later `page.html` listener (e.g. an asset injector); the same latent collision existed for `content.markdown`. `Events::filterApply()` keeps its documented first-non-null contract for the core's own fallback pattern; null still means "no change" in both. Covered by tests (3).

- **File usage & orphans** (`core/files/file-usage.php`, `api/files/usage.php`, `api/files/usage-index.php`, panel media library): every file now shows a usage badge — "N×" when pages/entries reference it, red "orphan" when nothing does — and an "Orphans only" filter marks the deletion candidates. The link button opens "Used by": which documents reference the file, with titles and direct links into the entry editor. The scanner (gestalt `FileUsage`) matches hash-unique basenames with filename-boundary anchors across all Markdown content (image fields, ![](), blocks JSON alike — gestalt `=== title` and YAML frontmatter both understood), excludes revision history and dotfiles; pure scan core covered by tests (8). API: `usage-index.php` (counts; `?orphans=1` for zero-usage list), `usage.php?file=` (detail), both file.view.
- **File lifecycle events + content/page filters for plugins** (`core/events/hook-names.php`, `core/plugins/plugin-manager.php`, `core/files/file.php`, `core/response.php`, `core/utils/str.php`, `api/files/*`): new hook names `FILE_BEFORE_DELETE`, `FILE_AFTER_RENAME`, `FILE_FOLDER_RENAMED`, `FILE_FOLDER_DELETED`, `CONTENT_MARKDOWN`, `PAGE_HTML`; manifest hooks dispatch lazily so plugins may subscribe to events the core only fires when a feature is used; `Str::markdown()` applies `CONTENT_MARKDOWN`, `Response::html()` applies `PAGE_HTML`.
- **Plugins can offer a settings page** (`api/plugins/index.php`): a plugin shipping `plugins/<slug>/panel.php` (a real file on disk — nginx constraint) is advertised via `panel_url` in the plugins API; the core stays generic and only links to the page.
- **Dark-mode fix for the picker search input** (`panel/css/admin.css`): `.field-type-search` (blueprint type picker and block picker) carried no background — a white box glaring out of every dark modal. Now `var(--color-bg)`/`var(--color-text)` with a muted placeholder.
- **Blueprint preset cards show what they bring** (`panel/js/app.js`, `panel/css/admin.css`): each preset card now lists its fields as chips (type icon + label); fields that already exist in the blueprint are struck through with a ✓ and the summary reads "N new · M already there" instead of a bare "N fields" — duplicates are visible before the click, not only in the confirm afterwards. The modal also gained Esc-close (shared listener) and click-outside dismissal, matching the other pickers.
- **Block editor polish after evaluation** (`panel/js/app.js`, `panel/css/admin.css`, `site/translations/*`): the Add-Block picker gains a filter input with autofocus (parity with the blueprint type picker; new keys `block.filter_placeholder`, `block.no_match` in en/de); the heading type icon was `heading-1` while the editor offers H2–H4 — now `heading-2`; the text-braille drag handle `⠿` became the lucide grip icon. Evaluation notes for later: entries with both a `blocks` field and a `content` markdown field render two competing bodies (news blueprint — content decision, not editor); the live preview pane exists only in the page editor, not entry editors.
- **Panel spacing is now a real distance system** (`panel/css/admin.css`, `panel/js/app.js`): the token ladder 4/8/12/16/20/24/32/40/48/64/96/128/160/192 px is fully defined in `:root` (64–192 were missing), `padding`/`margin`/`gap` declarations use tokens instead of raw pixels (38 raw declarations → 5: only 1px optical hairlines remain by design), off-ladder values snapped to the ladder (6px→8px ×17 including `var(--space-6px)` usages, 3px→4, 10px→12, 14px→16), inline `rem` spacing in JS templates (0.25–1.5rem) mapped to tokens, and a pre-existing reference to the **never-defined `--space-10px`** fixed. The `--space-6px` token is removed; `--space-2px` stays as the documented hairline exception.
- **Blueprint editor iteration** (`panel/js/app.js`, `panel/css/admin.css`): the Add Field picker is icon-led (16 near-synonym names scan worse than shapes), searchable with autofocus, says "no match" honestly instead of showing an empty grid, and closes on Esc (wired once, applies to every injected modal); field cards show the machine name under the label and a red marker on required fields, and labels wrap to two real lines — the old one-line ellipsis turned "Bild (Dateiname in site/assets/…)" into "Bild …". Responsive cascade verified live: 3/2/2/1 type columns at 1440/900/768/480, the picker capped at 92vw with its body scrolling at 65vh.

### Fixed

- **CI on PHP 8.2: two test files that could never run** (`tests/api/ApiGlobalAliasTest.php`, `tests/core/log/LogWriteTest.php`, `.gitea/workflows/ci.yml`, `.github/workflows/ci.yml`): every `phpunit` run on the self-hosted runner aborted before a single test executed — `An error occurred inside PHPUnit: syntax error, unexpected identifier "BOOTSTRAP"` — because the alias guard added in 3a6f86d used PHP 8.3 **typed class constants** while the job runs PHP 8.2 (and the supported floor is `php: >=8.1`). The constants keep their values, lose their type. Hiding behind that was a second breakage: `LogWriteTest` skips its chmod cases when running as root — which the CI job is — and its `tearDown()` then read the still-uninitialized typed `$tmp`, turning 3 skips into 3 errors; `$tmp` now starts as `''` and teardown cleans up only when it was actually created. Both sides verified in the CI image (`gestalt/php-ci:8.2`, 1143 tests): as root — exactly what the job does — and as an unprivileged user, where the three log guards really execute. To stop a newer-than-8.2 construct from resurfacing as an opaque suite-loader error, the `phpunit` job now runs a `php -l` pass over `api core panel site tests` before PHPUnit; the GitHub workflow already had that pass but scoped it to non-test paths, which is why nothing caught this, and it now covers the tests too.

- **hello-world demo: real lifecycle contract + a `log()` helper that exists** (`plugins/hello-world/{index.php,plugin.json}`, `core/{helpers.php,events/events.php}`, `README.md`, audit P3-1): the reference plugin registered its `page.rendered` listener in an anonymous closure that nothing could ever unregister — `deactivate()` said cleanup but did none. Worse, the global helper was unreachable: PHP ships a builtin `log(float)` math function, so `function_exists('log')` is always true, the helper never got defined, and any plugin following the demo's `log('info', …)` hit the math function with a TypeError. The helper is `logger()` now (README table corrected), `Events::removeListener()` became the public lifecycle counterpart to `on()`, the demo keeps its listener handles and detaches them on deactivate, and the manifest description finally matches what the code does. Tests: `HelloWorldLifecycleTest` (3), two `removeListener` scenarios in `EventsTest`.
- **Canonical minimum-CMS-version field: `gestalt_min_version`** (`core/plugins/plugin.php`, `plugins/hello-world/plugin.json`, audit P3-4): the runtime compat gate read `minimum_cms_version`, the install-time `ManifestValidator` validated `gestalt_min_version`, and manifests drifted — a plugin using the validator's spelling got a silently unenforced gate (fallback `1.0.0`). `Plugin::minimumCmsVersion()` now prefers the canonical `gestalt_min_version` and honours `minimum_cms_version` as a legacy alias (canonical wins when both are present); the default manifest template no longer injects a version key that would shadow that fallback. Tests: `PluginManifestVersionTest` (6, incl. the shipped hello-world manifest).
- **Plugins API: `panel_url` resolved `api/plugins/…` instead of the CMS root** (`api/plugins/index.php`): `dirname(__DIR__)` was off one level, so a plugin shipping `plugins/<slug>/panel.php` never got the Settings button its card advertises.
- **Blueprint editor: a missing collection no longer renders as a confident empty editor** (`panel/js/app.js`): `store.loadCollection()` reports failure by returning null (the error lives in the store), not by throwing — the route treated the null as success and showed "Fields (0)" for a collection the API had answered with 404. It now renders an honest error card with the store's message and a link back.
- **CSP `font-src` erlaubt jetzt `data:`-Fonts** (`core/security/headers.php`): Self-hostete Icon-Fonts werden als `data:application/font-woff` ausgeliefert (u. a. swiper-icons) — ohne `data:` blockierte die Richtlinie jedes Slider-Icon (weberruss.studio, 2026-09-20). `data:` trägt keine Exfiltrations-Origin; die Direktive bleibt für alles andere bei `'self'` + fonts.gstatic.com. `buildCspPolicy()` für Introspection/Tests public gemacht.
- **Neu:** `tests/core/security/CspPolicyTest.php` — 2 Tests: `data:` in `font-src`, `script-src` bleibt Nonce-only (kein Regressionsslot für `unsafe-inline`).


### Security

- **Plugin uploads are admin-only** (`api/plugins/upload.php`): the endpoint accepted any authenticated role — an author or editor could upload a ZIP containing PHP that the install pipeline turns into executable code on the server (plugin audit 2026-09-22, finding P1-2). It now requires `Auth::requirePermission('admin')`, matching every sibling endpoint under `api/plugins/`. A tripwire (`tests/api/PluginEndpointsAdminGateTest.php`) fails the suite if any plugin endpoint ever ships without the admin gate.

- **Penpot sync scratch can no longer enter the repository** (`tests/core/RepoHygieneTest.php`, decisions 0008/0009): the penpot-sync pipeline keeps its working area in `.penpot-sync/` — helper scripts, DOM/screen dumps and `auth-state.json`, a Playwright storageState carrying a live `PHPSESSID` taken from `.env`. That directory was committed on 2026-09-17 (68e2ba7) and reached `main` with the design-markers merge on 2026-09-21 (c89d48c), where the cookie stays readable from history although the tip tree was cleaned. The captured session was already invalid (the API answers 401 with the cookie, the panel renders the login form), so it was **revoked rather than rewritten** — rewriting `main` for a zero-value secret would break every clone and snapshot. Two guards fail the suite on a repeat: nothing under `.penpot-sync/` may be tracked (plus `.env`, `.git-credentials` and `auth-state.json` never by basename), and no credential *value* may appear anywhere in the tracked tree — session/CSRF hex, private-key blocks, URLs with an embedded password. Filename and cookie-name mentions in docs stay legal; both guards were proven by planting a fake leak and removing it.

- **Erzwungener Passwortwechsel jetzt server-seitig durchgesetzt** (`core/security/auth.php`, `api/bootstrap.php`, `panel/js/api.js`): Das Gate `window.cms_needs_password_change` war rein client-seitig — die API akzeptierte jede Mutation, solange ein erzwungener Passwortwechsel ausstand (Deep-Links, stale Tabs, direkte API-Calls umgingen es). Neu: Der API-Bootstrap beantwortet alle POST/PUT/PATCH/DELETE mit `403 { code: 'force_password_change' }`, solange `Auth::needsPasswordChange()` greift; Allowlist (basename-Match, kein Pfad-Fragment-Slip-through): `change-password.php`, `logout.php`, `csrf-token.php`; GET bleibt erreichbar (Panel-Render). Das Panel routet bei diesem Code auf `#/change-password`. Reiner Klassifizierer `Auth::blocksRequestForPendingPasswordChange()` ist direkt testbar.
- **Neu:** `tests/core/security/ForcePasswordChangeGateTest.php` — 15 Tests: Block-/Allow-Matrix über alle Verbs, Unkown-Path-Schutz (`change-password-evil.php` wird geblockt).


### Fixed

- **Logging darf niemals Requests brechen** (`core/log/log.php`, `api/bootstrap.php`): Eine nicht schreibbare `.logs` (DAC/SELinux-Guard auf gehärteten Hosts) löste in `file_put_contents()` eine PHP-Warning aus, die der API-Error-Handler pauschal in HTTP 500 `A server error occurred.` münzte — jedes loggende API-Endpunkt (inkl. Login) starb, das Panel blieb scheinbar ohne JS/CSS zurück (Incident 2026-09-20, weberruss.studio-Host). Fixes: `Log` write/Dir-Anlage mit `@`-Suppression + silentem Fallback (`$result === false` bleibt das Fehlersignal); Error-Handler-Stufenpolitik: nur `E_USER_ERROR`/`E_RECOVERABLE_ERROR` beantworten 500, `E_WARNING`/`E_NOTICE`/`E_DEPRECATED` werden geloggt und schlucken (`return true`).
- **Neu:** `tests/core/log/LogWriteTest.php` — 3 Tests: Happy Path, nicht anlegbares Log-Verzeichnis, read-only Log-Datei; jeweils: keine PHP-Fehler im Response-Pfad, kein Wurf.


### Added

#### Added (Plugin Trust)

- **`tests/core/plugins/PluginTrustTest.php`** — 7 Tests auf die Vertrauensgrenze: ein `plugin.json` mit `"verified": true` bleibt unverifiziert, mit dem Release ausgelieferte Plugins stehen auf der Allowlist, `getUnverified()` meldet nur die echten Kandidaten, `contentHash()` ist deterministisch und reagiert auf Inhalte, `hasContentDrifted()` meldet Drift nur gegen eine gespeicherte Baseline.

#### Added (Update Migrations)

- **`core/update/migrator.php` (`gestalt\Migrator`)** — Mechanismus für alles, was ein Dateaustausch nicht mitnehmen kann (Release-Readiness-Audit §3.2 UPD-1: „kein Migrations-Mechanismus — die eigentliche Update-Lücke"). Konvention `core/migrations/<from>_to_<to>-<slug>.php`, Datei gibt eine Closure, die den Basispfad bekommt; `Migrator::versionCode()` rechnet Versionstrings nach dem Schema von `GESTALT_VERSION_CODE`. Ausgeführt wird in `Updater::applyUpdate()` **nach** dem atomaren Swap: `run($fromCode, $toCode)`, wobei `$fromCode` vor dem Swap aus `GESTALT_VERSION` gegriffen wird (danach ist der alte Stand fort). Kettenschaltung über `from >= installiert && to <= ziel` — ein Überspringen von Versionen lässt jeden Zwischenschritt laufen, eine Fresh Install (`from == to`) läuft nichts. Angewandte Schritte landen atomar in `content/.migrations.json` (geschützt vor dem Swap, weil `content/` in `PROTECTED_PATTERNS`), laufen also nie ein zweites Mal; eine fehlerhafte Migration bricht die Kette, wird geloggt und *nicht* vermerkt. Regeln und Konvention: [`.agents/docs/migrations.md`](.agents/docs/migrations.md).
- **`core/migrations/10200_to_10201-harden-api-tokens.php`** — erste echte Migration: setzt `content/api_tokens.json` auf `0600`, falls eine Altinstallation oder eine weite Umask die Datei auf 0644 gelassen hat (No-op ohne Tokens, No-op bei richtigen Rechten). Dient als Vorlage für künftige Schritte.
- **`tests/core/update/MigratorTest.php`** — 15 Tests: Sortierung nach Zielversion, nicht-Muster werden ignoriert, Lücken-Kettung, Fresh Install, Idempotenz über zwei Läufe, Kettenabbruch ohne Vermerk des Fehlers, Statusfile-Format, `versionCode()` inkl. Müll-Eingaben, und die ausgelieferte Migration gegen eine temporäre Installation (Rechte gesetzt, zweiter Lauf unverändert).

#### Added (Licensing)

- **`LICENSE` file** — The repository ships the MIT license text (`Copyright (c) 2026 WEBERRUSS Studio`), which `composer.json` and `package.json` have declared all along without a corresponding file. `bin/build-release.sh` now copies `LICENSE` into the release stage, so every distributed ZIP carries the license terms; the README License section points at the file. `composer.json` gains the matching `authors` entry (WEBERRUSS Studio). Closes release-readiness blocker #3 (missing LICENSE).

#### Added (Testing & CI)

- **Jest in CI** ([`.gitea/workflows/ci.yml`](.gitea/workflows/ci.yml)) — a `jest` job runs `npm ci && npx jest --ci` on the existing `php` runner label (the CI image already ships Node.js for `actions/checkout`; registry.npmjs.org is reachable from the job networks, verified 2026-09-15, so no npm cache has to be baked into the image). The 110 panel-JS tests were runnable locally but not part of any gate — release-readiness blocker #6.
- **`tests/README.md` § „JavaScript tests (Jest)"** — how to run them, config and aliases, the CI job, and the coverage caveat (70 % threshold vs. 23.9 % measured baseline → CI runs without `--coverage`); [`jest.config.js`](jest.config.js) carries the same note at the threshold block.

#### Added (Docs)

- **ADR 0007 — Update-Manifest-Signatur ist Pflicht, Self-update ist opt-in** ([`.agents/decisions/0007-update-manifest-signing-required.md`](.agents/decisions/0007-update-manifest-signing-required.md)) — Schlüsselhierarchie, Ablageort des Secret Keys, Rotationsfolgen und die verworfenen Alternativen (unsigned erlauben, `enabled` an lassen, Host-Platzhalter). Die Checkliste in [`.agents/features/self-update.md`](.agents/features/self-update.md) ist damit abgearbeitet (offen: Migrations-Hooks, Erreichbarkeit `updates.gestalt.page`).

- **`.agents/decisions/`** — New directory for ADR-style design-decision records (decisions 0001–0005); conventions documented in its `README.md`.
- **Rules materialized in `.agents/rules/`** ([`.agents/rules/README.md`](.agents/rules/README.md)) — The previously referenced-but-never-materialized `.pi/rules/*` set (19 dangling references in AGENTS.md) is now a curated set of 15 real rule files (consolidated: naming+file-structure, robustness+efficiency, content+i18n; aligned with decisions 0004/0006; code-verified claims). AGENTS.md now points to the real files; evaluation and old→new mapping: `.agents/rules/README.md` (revision 2026-09-09).
- **Release-readiness audit for the public release** ([`.agents/audits/pending/release-readiness-audit-2026-09-09.md`](.agents/audits/pending/release-readiness-audit-2026-09-09.md)) — Critical review with role perspectives (security engineer, release manager, platform architect for updates/plugins, DevOps/SRE for maintenance effort, lead developer). Verdict: 🟡 nearly ready; 6 P0 blockers (admin password hashes in git history, update signature verification disabled + unreachable manifest host, missing LICENSE file, README drift, JS test suite not runnable/not in CI, self-attested plugin "verified" flag), plus P1/P2 lists including an operational maintenance estimate (~2–5 h/month without a public plugin marketplace and without unattended self-updates).

#### Added (Panel/API)

- **Delete a single translation** ([`panel/js/app.js`](panel/js/app.js), [`panel/js/components/entryEditor.js`](panel/js/components/entryEditor.js), [`core/entries/entry.php`](core/entries/entry.php), [`api/entries/delete.php`](api/entries/delete.php), [`api/pages/delete.php`](api/pages/delete.php), [`panel/js/api.js`](panel/js/api.js), [`panel/js/store.js`](panel/js/store.js)) — Entry and page editors show a "Delete translation" button when a non-default locale is active and its translation exists (requires `entry.delete`/`page.delete` permission). Deletes only the `{slug}.{locale}.md` / `index.{locale}.md` file after a confirm dialog, then switches back to the default locale. Because `Entry::delete()` intentionally removes ALL locale variants (and the regular delete also sends `_locale`), `api/entries/delete.php` gained an explicit `_translationOnly` flag that calls the new `Entry::deleteTranslationFile($locale)` instead; `api/pages/delete.php` gained an analogous locale-only branch. Both paths refuse the default locale, validate against `available_locales`, and dispatch `entry.translation_deleted` / `page.translation_deleted`. Verified end-to-end in the panel (create → delete round-trip for an entry and a page; base files untouched).

#### Added (Panel/API)

- **API tokens for stateless REST access** ([`core/security/api-token.php`](core/security/api-token.php), [`core/security/api-token-manager.php`](core/security/api-token-manager.php), [`core/security/auth.php`](core/security/auth.php), [`core/security/csrf.php`](core/security/csrf.php), [`api/tokens/`](api/tokens/), [`panel/js/app.js`](panel/js/app.js)) — Admins can create, rotate, and revoke API tokens from the panel (new `#/api-tokens` route, admin-only). Tokens authenticate REST requests via the `X-API-Token` request header (or `Authorization: Bearer <token>` where the server forwards the Authorization header to PHP — e.g. PHP-FPM; Apache mod_php strips it by default) as a **token-first** alternative to session auth (`Auth::check()`/`Auth::user()` resolve a valid token before falling back to the session), so CI/CD and headless tools need no browser session. Each token carries its own permission set (intersection with the target user's permissions; `*` = all), is optionally pinned to a user, and can expire. Plaintext tokens are shown exactly once; only an ARGON2ID hash is stored in `content/api_tokens.json` (atomic tmp+rename writes, `0600`). Token-authenticated requests are CSRF-exempt (stateless clients cannot store a CSRF token). Management endpoints (`api/tokens/{index,create,revoke,rotate}.php`) require `user.manage` and dispatch `token.created` / `token.rotated` / `token.revoked` events. Verified: 40 unit tests (model, manager, auth integration), 13-step live curl smoke test, and full panel UI round-trip (create → result modal → rotate → revoke → empty state).

#### Added (CI)

- **Gitea Actions CI pipeline** ([`.gitea/workflows/ci.yml`](.gitea/workflows/ci.yml)) — PHPUnit runs on every push to `main` and on pull requests. Jobs run on the self-hosted Gitea Actions runner `pi-cms-runner` (user-level runner for `daniel`, docker executor) via the custom label `php`, which is bound to the dedicated CI image `gestalt/php-ci:8.2`. The `actions/checkout` step is pinned by SHA.
- **CI Docker image** ([`ci/php-ci.Dockerfile`](ci/php-ci.Dockerfile)) — `php:8.2-cli` plus `zip` and `intl` extensions, `git`, and Composer, so the CI environment matches the production target (PHP 8.2) instead of whatever PHP the host happens to run. `vendor/` (including dev dependencies) is baked into the image at `/opt/cms-vendor` at build time, because the runner host's job containers (docker user-defined bridge networks) cannot complete TLS handshakes to `api.github.com` (where packagist dist archives are downloaded) — image builds run on the default bridge and can. The workflow copies the cache into place before a no-op `composer install`; **rebuild the image whenever `composer.lock` changes**.
- **Agent memory** ([`.agents/memory/gitea-actions-runner-setup.md`](.agents/memory/gitea-actions-runner-setup.md)) — Runner topology (scopes, labels, containers), SELinux/docker-socket requirements, `git.example.com` DNS workaround, and the GitHub-egress finding for future CI work.

#### Added (Testing)

- **`tests/core/update/UpdateTrustChainTest.php`** — sichert die Self-Update-Vertrauenskette als Regression: der ausgelieferte `CMS_UPDATE_PUBLIC_KEY` ist gesetzt und dekodiert auf 32 Bytes (ed25519), ein mit einem Fremd-Secret-Key signiertes Manifest fällt durch, ohne `update.enabled = true` bleibt die Installation unberührt, und unter `BASE_PATH` liegt keine `*.key` (Secret Keys gehören nicht ins Repo).

- **`tests/README.md`** — Testing documentation: running the suite, test conventions (PSR-4 under `tests/`, class/file naming, `TestCase`), flat-file isolation via `TestEnvironment` (per-test temp content dirs), session/config handling in tests, and the coverage command. Closes the last open item of TASK-01 (PHPUnit infrastructure, v1.2).
- **Coverage job in CI** ([`.gitea/workflows/ci.yml`](.gitea/workflows/ci.yml), [`.github/workflows/ci.yml`](.github/workflows/ci.yml)) — New `phpunit-coverage` job runs the suite with pcov (`php -d pcov.enabled=1`) and uploads a `phpunit-coverage` artifact (Clover XML + HTML) as `coverage/`. Coverage stays disabled in the regular test job, so the gate stays fast and driver-free. First measured baseline: **41.8 % line coverage** of `core/` (2492/5958 statements, 51 files) — the v1.2 target of 70 %+ remains open and is now measurable.

#### Added (E2E suite)

- **`tests/e2e/` — Playwright end-to-end suite for the admin panel** (11 spec files, 120 scenarios covering sign-in/sign-out and password change, dashboard, pages, collections and entries, files and trash, blueprints and collection wizard, site settings, users, API tokens, plugins, updates, global search, theme/locale/keyboard/a11y, a role matrix for all four roles and a security spec). New devDependency `@playwright/test`; justified against the vanilla-first rule because the panel's logic lives in the browser and jsdom cannot model the session cookie, the single-use CSRF token pool and the resulting fetch chain.
- **Isolated stack instead of the dev installation** — `tests/e2e/lib/instance.js` copies the repo to `$TMPDIR/cms-gestalt-e2e/instance`, writes its own `site/config.php` through `lib/seed.php` (known accounts per role, self-update and update checks off so the run stays offline) and serves it with `php -S`. The development installation and its content are never touched, because these tests create, rename and delete content. A probe file identifies the instance: a foreign server on the port fails the run instead of silently testing other content.
- **`tests/e2e/lib/server-router.php`** — Apache look-alike router for `php -S`. The project's own `router.php` delegates every path inside a folder that has an `index.php` to that `index.php`, which under the built-in server answers `api/<folder>/show.php` with the list endpoint; the suite would otherwise test a stack that does not exist in production.
- **Sessions, contracts and tools** — one API login per role stored as `storageState` (`lib/session.js`), CSRF-aware API helpers (`lib/api.js`, tokens are single use), panel interaction helpers (`lib/panel.js`), fixtures that fail a test on unexpected console errors and reset the login/API rate limits before each test (`fixtures.js`), plus maintenance tools: `tools/stack.js` (keep the stack for manual exploration), `tools/recon.js` + `tools/digest.php` (dump the interactive structure per route, which is where the selectors come from) and `tools/list-missing-imports.php`.
- **`.agents/notes/handoff-e2e-admin-panel-tests.md`** — state of work, endpoint contracts discovered, harness pitfalls and the nine open findings the suite produced.

### Changed

#### Changed (Plugins)

- **„verified" ist nicht mehr selbst attestierbar** ([`core/plugins/plugin-manager.php`](core/plugins/plugin-manager.php), [`core/plugins/plugin.php`](core/plugins/plugin.php)) — `Plugin::__construct()` übernimmt `verified` nicht mehr aus dem Manifest, `PluginManager::discover()` leitet es ausschließlich aus der serverseitigen Allowlist `plugins.verified` ab (Standard: die mit dem Release ausgelieferten Plugins). Ein deklariertes `"verified"` im `plugin.json` wird ignoriert und als `Log::info` vermerkt. Ein Plugin-Upload kann damit keinen Vertrauensstatus mehr erschleichen (Release-Readiness-Audit §1.4, SEC-3).
- **Drift-Erkennung für aktivierte Plugins** (ebenda) — bei der Aktivierung werden `content_hash` (SHA-256 über alle Dateien des Plugin-Verzeichnisses) und `content_fingerprint` (Anzahl + Größe + neueste mtime) in `plugins/.settings.json` abgelegt; `discover()` prüft erst den Fingerabdruck, rechnet den vollen Hash nur bei Abweichung und loggt dann `Log::warning('Plugin files changed since activation')` mit erwartetem/tatsächlichem Hash. Unbemerkte Änderungen an einem aktiven Plugin sind damit im Log sichtbar. Doku: [`.agents/docs/plugin-security.md`](.agents/docs/plugin-security.md).

#### Changed (Tooling)

- **`package.json` reduced to what exists** — `jest` is now a real devDependency (`^30.4.2`; before: absent, so the suite only ran through an npx cache), plus `private: true`. Removed generator leftovers that referenced files which do not exist: the webpack `build`/`start`/`watch` scripts (no `webpack.config.js`), `main: dist/bundled.js`, `publish`, `typings`, `homepage`, and the `install` lifecycle script (`npm install && npm audit fix --force` — a self-recursive install hook that also breaks `npm ci`). `npm test` runs Jest, `npm run test:php` runs PHPUnit.

#### Changed (Self-Update)

- **Signaturverifikation ist scharfgeschaltet** ([`core/version.php`](core/version.php)) — `CMS_UPDATE_PUBLIC_KEY` war `null`, damit war die vorhandene ed25519-Prüfung deaktiviert und Manifeste wurden unsigniert akzeptiert (Release-Readiness-Audit §1.3, Blocker #2). Ausgeliefert wird jetzt der öffentliche Schlüssel des am 2026-09-15 erzeugten Schlüsselpaars; der Secret Key liegt außerhalb von Repository und Webroot (`chmod 600`, `.gitignore` ergänzt `*.key`). Fehlende oder ungültige Signatur ⇒ Manifest wird verworfen, einen permissiven Fallback gibt es nicht mehr.
- **Self-update ist opt-in** ([`core/update/updater.php`](core/update/updater.php), [`site/config.example.php`](site/config.example.php)) — `update.enabled` ist standardmäßig `false`. Ein Update schreibt nur noch, wer es ausdrücklich einschaltet; die Update-*Prüfung* (`checkForUpdates`) und damit „Update verfügbar" im Panel bleiben unabhängig davon erhalten. Begründung und Schlüsselverwaltung: [ADR 0007](.agents/decisions/0007-update-manifest-signing-required.md).

#### Changed (Core)

- **Default admin credentials** (`site/config.php`) — Changed default admin username from `testuser` to `admin` with password `admin123` (argon2id-hashed). Added `password_changed_at` to prevent forced password change prompt on first login.
- **Agent files consolidated into `.agents/`** — Moved `.agent-memory/` → `.agents/memory/`, `LEAN-CTX.md` → `.agents/`, `docs/agent-knowledge.md` → `.agents/`, and one-off agent notes (evaluation, login-*, oracle-advice, phase3-plans, main-tasks) → `.agents/notes/`. `AGENTS.md` and `SYSTEM.md` remain at the repo root. Introduced ADR-style design-decision records in `.agents/decisions/` (decisions 0001–0005) and retired the `.agents/memory/MEMORY.md` index.
- **`agent/` renamed to `.agents/`, project knowledge folders consolidated** — `docs/`, `features/` and `tasks/` moved into `.agents/`; `.agents/docs/` now holds only CMS documentation (architecture, plugin-security, roadmap, troubleshooting), completed audits went to `.agents/audits/completed/`, plans to `.agents/plans/`, external CMS research to `.agents/research/` (decision 0005 supersedes 0001).
- **Feature-PR workflow** — AGENTS.md now mandates one feature branch per task (`feat/`, `fix/`, `refactor/`, `chore/`, `docs/`) merged into `main` via pull request; no direct commits to `main`. `main-development` is deprecated and no longer used (decision 0004 supersedes 0002).
- **Untracked `.pi-lens/` from git** — pi-lens runtime cache (already gitignored) removed from version control; files stay on disk.
- **No plugin marketplace** (decision 0006) — Product decision for maintenance reasons: cms.gestalt operates no plugin marketplace (neither public nor self-hosted). Supported installation paths: plugins shipped with the release and manual ZIP upload in the admin panel. The existing marketplace endpoints stay in the code but are not operated; follow-up: default `marketplace_enabled: false` + config-key convergence (audit PLG-2). Docs (README, AGENTS.md, feature docs, roadmap) updated accordingly.

#### Changed (Docs)

- **Product name unified to `cms.gestalt`** — All Markdown docs (AGENTS.md, README.md, SYSTEM.md, `.agents/docs/`, `.agents/audits/`, `.agents/research/`, `.agents/tasks/`, `.agents/features/`, `.agents/rules/`, `.agents/notes/`, `.agents/agent-knowledge.md`, `plans/`) now name the product **cms.gestalt** — including standalone "gestalt" used as the brand name — instead of "Gestalt CMS" / "CMS Gestalt" / "gestalt-CMS" / "gestalt" (240 occurrences across 55 files, incl. `content/` pages). URLs, e-mail addresses, code identifiers (namespace `gestalt\`, `GESTALT_VERSION`), file paths, directory names, CLI command names, the log prefix `[gestalt]`, and technical keys (e.g. `gestalt-theme`) are unchanged.

#### Changed (Panel)

- **Update-Ergebnis zeigt Migrations-Fehler** ([`panel/js/app.js`](panel/js/app.js)) — `applyUpdate()` wertet `data.migrations` aus: bei `success === false` eine Warnung statt des grünen Banners („Update applied, but a migration failed" + Name + Verweis auf `.logs/`), sonst ein Info-Banner mit den angewandten Schritten. Vorher stand nach jedem Apply „Update applied successfully", unabhängig davon, ob die Nacharbeit fehlgeschlagen war.
- **Translation UI fully internationalized** ([`panel/js/app.js`](panel/js/app.js), [`panel/js/components/entryEditor.js`](panel/js/components/entryEditor.js), [`site/translations/en.json`](site/translations/en.json), [`site/translations/de.json`](site/translations/de.json)) — Translation matrix (headers, cells, badges, tooltips), filter bar, locale tabs, editor status lines, split-view/copy-from-default buttons, empty states, toasts, and confirm dialogs now use `i18n.t()` keys (~38 new `translation.*`/`locale.*` keys in both languages) instead of hardcoded mixed German/English strings.
- **Translation filter bar shows live per-status counts** ([`panel/js/app.js`](panel/js/app.js)) — The All/Not translated/Outdated/Complete filter buttons display the number of matching items, and the result counter is localized.

### Removed

#### Removed (Core/API/Panel)

- **AI/automatic translation** (`core/translation/`, `api/entries/ai-translate.php`, `api/pages/ai-translate.php`) — Removed the DeepL/OpenAI-backed AI translation service and its "AI Translate" buttons in the entry/page editors. Product decision: translations must be entered manually by editors; no machine-translation shortcut is offered. Manual translation workflows (`translate.php`, `bulk-translate.php`, locale tabs, split view, copy-from-default) are unaffected.
- **`.agents/memory/MEMORY.md`** — Removed the central memory index (ADR decision 0003). Memory files themselves are unaffected.

### Fixed

#### Fixed (E2E findings in Panel/API)

- **Password expiry compared seconds against days** — `Auth::needsPasswordChange()` measured `time() - password_changed_at` against `PASSWORD_MAX_AGE`, which is defined in days (90). Every password counted as expired 90 **seconds** after it was set, so any login after that window was hard-redirected to `#/change-password` and no content screen was reachable. Guarded by a regression test covering the range between 90 seconds and 90 days.
- **`Locale` collided with ext-intl** — the class aliases of `api/bootstrap.php` are skipped when the global name already exists, and ext-intl ships `Locale`. `Locale::set()` then ran against the internal class: the pages, collections and entries list endpoints answered 500 and the panel rendered empty Pages/Collections lists. Those endpoints now import `gestalt\Locale` explicitly, like `index.php` and `panel/index.php` always did.
- **Endpoints calling methods that do not exist** — `Collection::title()` in `/api/blueprints/index.php` and `show.php` (the Blueprint module was 500 for every admin), `Entry::data()` in the collection search (null through `__call`, the `foreach` warning became a 500), `Entry::filePath()`/`Entry::update()` and `Auth::getCurrentUser()` in `/api/revisions/restore.php` (that endpoint answered 500 in every branch, and a restore reported success without ever writing), and `Page::get('title')` in `/api/locales/translations.php` (translation overview always showed empty titles).
- **`/api/search.php` could not find `QueryParser`** — the class is not in the alias list of `api/bootstrap.php`, so the endpoint died with “Class \"QueryParser\" not found” and the panel's global search never showed results. Now imported explicitly.
- **Plugin list was permanently empty** — the `/plugins` route read `body.plugins` while the API nests its payload under `data`, so the panel always showed “Plugins (0) · CMS version unknown” and activate/deactivate/uninstall were unreachable.
- **Locale switcher could not be opened** — `dropdown.classList.toggle("is-hidden", !isOpen)` re-hid the list on the first click, so the switcher never appeared. The toggle now follows the previous state.
- **PHP 8.5 deprecations turned into HTTP 500** — `curl_close()` (without effect since 8.0, deprecated since 8.5) in `core/update/updater.php` and `core/plugins/plugin-platform.php` was escalated by the API error handler, which broke login through the background update check. The no-op calls are gone; `plugin-platform.php` also called `Plugin::getSlug()`/`getVersion()`, which do not exist (`slug()`/`version()`).
- **Panel rendering: three `innerHTML` assignments replaced** by the project's own `safeRender()`/`safeText()` helpers (trash access-denied, trash load error, page-not-found), and several unused `catch (err)` parameters removed. The remaining occurrences are pre-existing and analysed in [`.agents/notes/e2e-innerhtml-followup.md`](.agents/notes/e2e-innerhtml-followup.md) — `safeRender()` strips `<form>`, so the editor views cannot be migrated mechanically.
- **Regression guards for this class of bug** — `tests/api/ApiGlobalAliasTest.php` (an alias name occupied by an internal class may never be used unqualified) and `tests/api/ApiEndpointContractTest.php` (instance and static calls in `api/*.php` must exist on their core class; comments ignored, `Entry`/`Page` excluded because `__call` is their documented field accessor).
- **Documentation language rule made visible** — `AGENTS.md` § Coding Conventions, `.agents/rules/php.md` and `.agents/rules/javascript.md` now state that code comments, Docblocks and developer documentation are English (binding from `SYSTEM.md` § Workflow, but invisible where agents actually read); recorded as a revision in [`.agents/rules/README.md`](.agents/rules/README.md). This session's new files were translated accordingly.

#### Fixed (E2E findings, second pass)

- **A created collection made the whole module unusable** ([`core/entries/collection.php`](core/entries/collection.php)) — `createDirectory()` wrote `entryTemplate:` without a value and the field schema as top-level `title: text` lines; the YAML reader collected the following lines into an **array** for `entryTemplate`, and `entryTemplate(): string` raised a TypeError in every caller — `Collection::all()` included, so the collections list, the dashboard and the activity feed all died. Unusable config values now fall back to the default, and the writer emits `blueprint: fields:` the reader understands. Regression tests: `tests/core/entries/CollectionTest.php`.
- **Accounts could never be deleted from the panel** ([`api/users/delete.php`](api/users/delete.php)) — `api.delete()` prefixes every field with `_` (as `entries/delete.php` documents), the endpoint only read `username`, so each delete answered “Username is required.” Both spellings are accepted now.
- **The global search was completely dead** ([`panel/js/api.js`](panel/js/api.js)) — `app.js` called `api.search()`, a method that never existed; the input handler's `catch` re-hid the dropdown, so a keystroke produced neither a request nor a console error. Added `search()` and let the catch log.
- **Search dropdown stayed hidden after one character** ([`panel/js/app.js`](panel/js/app.js)) — the short-query and Escape branches hid it with an inline `style.display`, while showing it only removed the `.is-hidden` class; the inline rule won for the rest of the session. All hide paths now use the class.
- **Only one modal could be closed** ([`panel/js/app.js`](panel/js/app.js)) — `closeModal()` removed `#create-page-modal` and nothing else, although twelve injected modals and their `data-action="closeModal"` buttons rely on it. Picking a field type in the blueprint editor therefore left the overlay on screen, blocking the editor. It now removes every injected overlay and leaves the two persistent dialogs of `index.php` alone.
- **Lists did not refresh after upload or delete** ([`panel/js/router.js`](panel/js/router.js)) — “refresh by navigating to the current route” was a silent no-op: an unchanged hash fires no `hashchange`, and `handleRoute()` skips the route it is already on. The Files view showed “Uploads (2)” next to a completed upload although the endpoint already listed the new file. `navigate()` now re-runs the handler through the new `refresh()`.
- **Saving a blueprint did nothing at all** ([`panel/js/app.js`](panel/js/app.js)) — `saveBlueprint()` declared `const fieldData` and reassigned it a few lines later, which threw “Assignment to constant variable” on every save.
- **Duplicating an entry reported success without writing a file** ([`core/entries/collection.php`](core/entries/collection.php)) — `Entry::save()` returns a validation **array** on failure, `Collection::create()` ignored it and returned the entry, so `api/entries/duplicate.php` answered “Entry duplicated” for an entry that does not exist (and its `if (!$newEntry)` permission hint could never fire). A failed save now raises with the field errors — which is what surfaced the next item.
- **The news blueprint rejected its own content** ([`content/collections/news/_config.yml`](content/collections/news/_config.yml)) — entries carry the categories `Technik`, `Gestaltung`, `Editorial`, `Release`, none of which were options, so editing or duplicating any of them failed validation. The used values are options now.
- **One incomplete revision file turned the dashboard into a 500** ([`api/activity/index.php`](api/activity/index.php)) — `"v{$data['version']} — {$data['entrySlug']}"` interpolated two unguarded keys while every neighbour used `??`, and `json_decode(file_get_contents())` raises a TypeError under `declare(strict_types=1)` when the file is gone. Both readers are hardened and a `test` in `tests/e2e/specs/10-dashboard.spec.js` plants such a file to prove the dashboard survives.
- **Site caches were invalidated under key names that never existed** ([`core/pages/site.php`](core/pages/site.php), [`core/events/bootstrap.php`](core/events/bootstrap.php)) — the children/pages caches are keyed per locale, so `cache()->forget('site:children')` missed all of them; they are tagged now and the `page.*` events go through `Site::clearCache()`.
- **Test guards for the above** — `tests/core/AtomicWriteTest.php` (an atomic replace behind an unchanged path must be readable immediately), the collection config tests, and eleven E2E scenarios in `tests/e2e/specs/`. The E2E harness also stopped tripping the instance's own limiter: polls run at a one-second interval and rate limits are cleared per navigation, so suite volume never becomes a finding (rate limiting itself is still asserted deliberately in `95-security.spec.js`).

#### Fixed (Blueprint editor destroyed a collection's schema on save)

- **`panel/js/api.js`, `panel/js/store.js`** — the blueprint editor posted the
  schema to `collections/update.php`, an endpoint that writes collection
  settings; `blueprints/update.php` (`api.updateBlueprint`) is the one that owns
  `_fields.yml`. The wrong twin `updateCollectionBlueprint()` is gone and the
  store calls the right method.
- **`api/collections/update.php`** — its hand-rolled YAML writer emitted each
  field's properties at four spaces but never the `field-name:` line, and
  turned option maps into lists. Saving a blueprint therefore collapsed the
  `team` collection from 11 fields to 3 and dropped every option label. The
  schema is now emitted by `YamlParser::dumpBlueprint()`, the same dumper the
  reader parses with.
- **`panel/js/app.js`** — `saveBlueprint()` guarded options with
  `field.options.length > 0`; for the `{value: label}` map that is `undefined`,
  so loaded select fields lost their options on every save. Both shapes (stored
  map and editor rows) are normalized now by `normalizeFieldOptions()`.
- **`tests/core/utils/YamlDumperTest.php`, `tests/store.test.js`,
  `tests/e2e/specs/50-structure.spec.js`** — the E2E scenario that had been
  `test.fixme` for this is a real assertion again and now demands the exact
  count (+1), the surviving field types, labels and option maps.

#### Fixed (E2E findings, third pass)

- **Saving a blueprint destroyed the collection's field schema** ([`panel/js/api.js`](panel/js/api.js), [`panel/js/store.js`](panel/js/store.js), [`api/collections/update.php`](api/collections/update.php), [`core/utils/yaml-parser.php`](core/utils/yaml-parser.php)) — the editor posted the schema through a duplicate client method to `collections/update.php`, an endpoint for collection *settings*, whose hand-rolled YAML writer emitted each field's properties without ever writing the `field-name:` line and turned option maps into lists: eleven fields collapsed to three on save. It now goes to `blueprints/update.php` and the schema is emitted by the new `YamlParser::dumpBlueprint()`, the same dumper the reader parses with.
- **Select options vanished from the blueprint preview and on save** ([`panel/js/app.js`](panel/js/app.js)) — the renderers assumed the editor's `{value, label}` rows while a stored blueprint keeps a `{value: label}` map, so previewing threw `(schema.options || []).map is not a function` and `saveBlueprint()`'s `field.options.length > 0` guard was `undefined` for a map, dropping every option. `fieldOptionRows()` / `normalizeFieldOptions()` accept both shapes now.
- **Deleting an entry was unrecoverable although the collection asked for trash** ([`core/entries/collection.php`](core/entries/collection.php), [`api/entries/delete.php`](api/entries/delete.php)) — `softDeletesEnabled()` was a stub returning `false` and `trashed()` an empty list, so `Entry::delete($soft)`'s working trash path was never reached while the panel offered Trash/Restore; `forceDelete()` returned `true` without deleting. All three read the blueprint and the trash now. Deleting also invalidates the per-locale entry caches, which no entry endpoint used to do.
- **Concurrent writes to `site/config.php` silently lost one change** ([`core/helpers.php`](core/helpers.php), `api/users/{create,update,delete}.php`, [`api/site.php`](api/site.php)) — each endpoint included the config, edited one user and wrote the whole document back; `atomicFilePutContents()` protects a single write, not the read-modify-write around it, so a created account could disappear while the endpoint reported success (reproduced with two processes). Those cycles now run under `withSiteConfigLock()`. `api/site.php` additionally echoed the pre-write config, which raised `Undefined array key "description"` — a successful save answered 500.
- **The marketplace answered with a fabricated catalogue** ([`core/plugins/plugin-platform.php`](core/plugins/plugin-platform.php), `api/plugins/marketplace*.php`, [`api/plugins/install.php`](api/plugins/install.php)) — with no URL configured, `search()` and `getPluginInfo()` returned `success: true` plus invented plugins, and the three endpoints defaulted `marketplace_enabled` to `true` while no config set it. Decision 0006 says no marketplace is operated: the demo catalogue is gone, the class refuses like `install()` already did, and the endpoints default to off (503).
- **`#/pages` showed an alert instead of the site's pages** ([`panel/js/app.js`](panel/js/app.js)) — every route in the registration block had a real handler registered earlier and was dead code, except this one, which had none; `store.loadPages()` had the data all along. The block's eleven duplicate registrations are removed and the route renders the list (title, template, locales, edit).
- **`QueryParser` and `Blueprint` were missing from the API alias list** ([`api/bootstrap.php`](api/bootstrap.php)) — `/api/search.php` already died on this once; the guard in `tests/api/ApiGlobalAliasTest.php` that should have caught the class scanned `api/*.php` only, because it globbed `api/*/*.php` and then called `glob()` on the resulting files. It now walks recursively and asserts every unqualified core-class call is aliased or imported (mutation-checked: removing both makes it fail naming the class).

#### Fixed (Core)

- **`Locale::stripFromUrl()` TypeError on protocol-relative paths** ([`core/i18n/locale.php`](core/i18n/locale.php)) — URLs with double slashes (e.g. `/cms.gestalt//index.php`) reach the router as `//index.php`; `parse_url()` returns no path component for such protocol-relative input, so `trim(null)` threw a TypeError and the frontend returned a 500. The raw value is now used as fallback. Covered by new `tests/core/i18n/LocaleTest.php`.
- **Double slashes in the request path broke routing (404)** ([`core/request.php`](core/request.php)) — nginx/FPM normalize `PHP_SELF` but leave `REQUEST_URI` verbatim, so a request to `/cms.gestalt//index.php` left the path as `//index.php` after base-path stripping, which no route matches. Consecutive slashes in the path are now collapsed before routing. Covered by `testRequestCollapsesDoubleSlashesInUri` in `tests/core/RequestTest.php`.
- **`Entry::get()` field-level i18n fallback** ([`core/entries/entry.php`](core/entries/entry.php)) — Collection entries now resolve missing/blank fields through the same fallback chain (current locale → default-locale file → default) that `Content`/`Page` already had, via new `defaultLocaleFilePath()`, `loadDefaultLocaleFields()`, and `extractFields()` helpers. Previously a blank field in a translation rendered empty on the frontend instead of falling back, unlike Pages. `Entry::toArray()['fields']` (admin edit form) and the blueprint completion calculation deliberately keep reading raw, non-fallback values so the editor still sees genuinely untranslated fields instead of a value silently borrowed from the default locale.
- **Non-current-locale completion percentage always 0%** ([`core/entries/entry.php`](core/entries/entry.php)) — The per-locale completion calculation in `Entry::toArray()` read translation files as YAML frontmatter (`---\n...\n---`) via an unqualified `YamlParser::parse()` call that resolved to the non-existent `gestalt\YamlParser` (the real class is `gestalt\utils\YamlParser`). Since entry files actually use the `=== field` format, the regex never matched, so this code path — and its latent fatal-error risk — never ran, and completion silently stayed at 0% for every non-active-locale translation. Now parsed with the same `extractFields()` helper used for loading; verified against `content/collections/events/2024-03-15.tech-meetup-berlin.de.md` (0% → 53%, matching the current-locale calculation).
- **Self-update guard missed git worktrees** ([`core/update/updater.php`](core/update/updater.php)) — `Updater::selfUpdateBlockedReason()` only checked `is_dir($basePath/.git)`; in a git worktree `.git` is a *file* (`gitdir: …`), so a worktree-based deployment would not be recognized as a git checkout and the self-updater could overwrite it. The guard now accepts both the directory (normal clone) and the file (worktree) form.

#### Fixed (Panel)

- **Duplicate `.translation-progress-bar`/`.translation-progress-fill` CSS** ([`panel/css/admin.css`](panel/css/admin.css)) — These were defined three times (two dead duplicates plus the "Enhanced Translation Progress" version with `level-danger`/`level-warning` modifiers that always won the cascade). Removed the two dead duplicates.
- **Translation-matrix "+" quick-create buttons wired to the wrong action** ([`panel/js/app.js`](panel/js/app.js)) — The per-row quick-create menu dispatched `quickAddLocale` (which adds a new *site language* in settings) instead of the computed-but-dead `createEntryTranslation`/`createPageTranslation` action. Buttons now dispatch the correct action with proper params, both actions are registered in the dispatch whitelist, and the existence check understands the new object format of `item.translations[code]` (previously only `=== true`).
- **`bulkCreateTranslations` never found the collection** ([`panel/js/app.js`](panel/js/app.js)) — The collection name was read from `window.location.pathname`, but panel routing is hash-based (`#/collections/news/translations`), so bulk create for entries always ran with `collectionName = null`. Now parsed from `window.location.hash`. Also replaced the native `confirm()` with the panel's `showConfirm()` dialog.

#### Fixed (CI)

- **Pinned `actions/checkout` to a real commit** ([`.gitea/workflows/ci.yml`](.gitea/workflows/ci.yml)) — the first pin referenced a SHA that does not exist in `actions/checkout`, so every job failed at Checkout. Now pinned to v4.2.2 (`11bd7190`), verified via `git rev-parse` against a fresh clone. The CI image also gains Node.js, required to execute JavaScript actions like `actions/checkout` (self-hosted job containers are not GitHub's pre-baked runner images).
- **Anchored `.gitignore` user-data patterns** — `content/` and `uploads/` now match only the repo-root directories. The bare patterns also matched `tests/core/content/` and `core/content/`, silently hiding new files from git: the i18n test suite `tests/core/content/ContentI18nTest.php` (11 tests) had never been committed because of this and is now tracked.

#### Changed (Testing & CI)

- **PHPUnit 10.5 or 11** ([`composer.json`](composer.json), [`composer.lock`](composer.lock)) — `"phpunit/phpunit": "^10.5 || ^11.0"` keeps the PHP 8.1 project floor installable (resolves 10.5) while PHP 8.2+ now resolves PHPUnit 11.x (locked: 11.5.56). A strict `^11.0` pin would have dropped PHP 8.1 support. Full suite green on 11.5.56 without test-code changes (1050 tests). The CI image `gestalt/php-ci:8.2` was rebuilt for the new lock (baked `vendor/`), including **pcov** (installed via `pecl`, disabled by default) in [`ci/php-ci.Dockerfile`](ci/php-ci.Dockerfile).
- **`phpunit.xml.dist` coverage scope** ([`phpunit.xml.dist`](phpunit.xml.dist)) — Schema updated to 11.5; added a `<source>` element defining the coverage scope (`core/`, excluding `core/plugins`, `helpers.php`, `autoloader.php`). Deliberately no `<coverage>` report block: PHPUnit 11 would enable coverage implicitly on every run and warn "No code coverage driver available" where no driver is installed. Reports are generated explicitly via CLI flags (see `tests/README.md`). `coverage/` is gitignored.

## [1.2.0] - 2026-09-07

### Added

#### Added (Core)

- **i18n field-level fallback chain** ([`core/content/content.php`](core/content/content.php)) — `Content::get()` now resolves field values through a fallback chain: current locale → default locale file → provided default. New `loadDefaultLocaleFields()` loads the default locale for transparent fallback.
- **Locale detection by source_id** ([`core/content/content.php`](core/content/content.php)) — `getAvailableLocales()` now performs a secondary scan for orphaned translations that reference this content via `source_id`, preventing lost translations after slug/filename changes.
- **i18n content hashing** ([`core/content/content.php`](core/content/content.php)) — New `generateI18nHashes()`, `getI18nHashes()`, and `setI18nHashes()` methods provide field-level content hashing for change tracking across translations.
- **Blueprint-driven weighted completion** ([`core/entries/blueprint.php`](core/entries/blueprint.php), [`core/entries/entry.php`](core/entries/entry.php)) — New `Blueprint::calculateCompletion()` evaluates content completeness using weighted fields (required=1.0, optional=0.5). Entry completion metrics now use this weighted percentage.
- **Delegated locale resolution** ([`core/pages/page.php`](core/pages/page.php)) — `Page::getAvailableLocales()` now delegates to `Content::getAvailableLocales()`, consolidating locale scanning logic and eliminating code duplication.

### Security

#### Fixed (Security)

- **Auth, CSRF, rate limiter, sanitizer hardening** — Multiple security improvements across core security modules including session handling, resource permissions, password policies, CSRF token rotation, and input sanitization.
- **Entry rename data-loss protection** ([`core/entries/entry.php`](core/entries/entry.php)) — `Entry::saveAs()` removed the old file *before* the save succeeded, so a failed write (e.g. disk full) lost the entry. The old file is now deleted only after the new file has been written successfully.
- **Rate-limit key bypass** ([`api/bootstrap.php`](api/bootstrap.php)) — The global API rate limit was keyed on the full request URI *including* the query string, so every `?q=…` variant received its own unlimited bucket, making the limit trivially bypassable. The query string is now stripped before keying (verified live: 105 requests with unique queries → 429 at the 100th).
- **Sanitizer DOM-fallback scheme bypass** ([`core/security/sanitizer.php`](core/security/sanitizer.php)) — The HTMLPurifier fallback now strips ASCII control characters and whitespace before the URL-scheme check, closing the `java\tscript:` control-character bypass (browsers ignore such characters in URL schemes).
- **Cache tag-index race** ([`core/cache/cache.php`](core/cache/cache.php)) — Tag indices are now read-modify-written under an exclusive file lock (`withTagLock`); concurrent writers can no longer drop tag entries (lost update), which previously left stale cache entries until TTL expiry.
- **Test suite no longer mutates `site/config.php`** ([`tests/core/AuthTest.php`](tests/core/AuthTest.php)) — Auth tests back up the real config in `setUp` and restore it in `tearDown`. Running the test suite can no longer leave test users or re-hashed passwords in the production config.

#### Fixed (API)

- **Resource-based permissions on API endpoints** ([`api/collections/*.php`](api/collections/*.php), [`api/entries/*.php`](api/entries/*.php)) — Added `Auth::requireResourcePermission()` checks to all collection and entry endpoints. Non-admin users can now only access configured resources.
- **Global API rate limiting** ([`api/bootstrap.php`](api/bootstrap.php)) — Added defense-in-depth rate limiting for all API endpoints via bootstrap, excluding login/logout.

### Fixed — Entry Creation API Error

#### Fixed (API)

- **Incorrect Blueprint method call** ([`api/entries/create.php`](api/entries/create.php)) — Called `$blueprint->getFields()` which does not exist on the `Blueprint` class. Changed to `$blueprint->fields()`. This caused entry creation to fail with a 500 error ("Call to undefined method gestalt\\Blueprint::getFields()").

### Fixed — Admin Panel Blank Screen

#### Fixed (Panel)

- **Literal `\n` causing syntax error** ([`panel/js/app.js`](panel/js/app.js)) — Line 1571 contained a literal backslash-n (`\n`) instead of a real newline in the `renderBlockEditForm()` function declaration. This caused a `SyntaxError` that prevented the entire app.js IIFE from executing, leaving both `#login-screen` and `#app` at `display: none` — resulting in a completely blank admin panel.

### Panel — Password Change & marked.js

#### Added (Panel)

- **Password change flow** ([`panel/js/app.js`](panel/js/app.js), [`panel/js/store.js`](panel/js/store.js), [`panel/js/api.js`](panel/js/api.js)) — Users can now change their password from the panel. Default-password users are forced to change on first login.

#### Changed (Panel)

- **Localize marked.js** ([`panel/index.php`](panel/index.php)) — Switched from CDN to local `marked.min.js` for offline support.

#### Added (i18n)

- **Password change and page descriptions** ([`site/translations/de.json`](site/translations/de.json), [`site/translations/en.json`](site/translations/en.json)) — Added translations for password change UI and page descriptions across all panel pages.

#### Added

- **Password change API endpoint** ([`api/users/change-password.php`](api/users/change-password.php)) — Backend endpoint for the panel password change flow.
- **Project roadmap** ([`.agents/docs/roadmap.md`](.agents/docs/roadmap.md)) — Added project roadmap documentation.
- **Local marked.js** ([`panel/js/marked.min.js`](panel/js/marked.min.js)) — Local copy of marked.js for offline markdown rendering support.

### Code Quality & Security Fixes

#### Fixed (Security)

- **auth_bypass.php DEBUG gate** ([`api/auth_bypass.php`](api/auth_bypass.php)) — Added hard `DEBUG` constant check. Endpoint now returns HTTP 403 when debug mode is disabled, preventing accidental exposure of unauthenticated admin access in production.

#### Fixed (Core)

- **Version constant mismatch** ([`core/version.php`](core/version.php)) — `GESTALT_VERSION` was `'0.0.2'` while `GESTALT_VERSION_CODE` was `10100` (1.1.0). Aligned to `'1.1.0'`.
- **Router property type hint** ([`core/router.php`](core/router.php)) — `protected request $request` used lowercase type hint. Fixed to `protected Request $request`.

#### Fixed (API)

- **error_log() → Log::error()** ([`api/locales/diff.php`](api/locales/diff.php), [`api/locales/ui.php`](api/locales/ui.php), [`api/plugins/delete.php`](api/plugins/delete.php)) — Replaced direct `error_log()` calls with `Log::error()` to comply with centralized logging rules. Error handlers in `api/bootstrap.php` kept as-is to avoid recursive logging.

#### Fixed (Panel)

- **Dead code cleanup** ([`panel/js/app.js`](panel/js/app.js)) — Removed 10+ unused variables (`translations`, `slug`, `blockPreview`, `placeholder`, `filename`, `entries`, `blueprint`, `typeInfo`, `fields`, `_loadingAbort`). Prefixed intentionally-unused parameters with `_`.

### Fixed — Entry Detail View Crash & Collection Data Loading

#### Fixed (Panel)

- **Entry detail view crash** ([`panel/js/app.js`](panel/js/app.js)) — `renderEntryForm()` was called without namespace prefix. It is exported via `window.TranslationUX`, not globally. Updated all 3 call sites to use `TranslationUX.renderEntryForm()`. Added missing `createEntryTranslationFromEditor()` global function stub with API integration.
- **Collection entries not loading** ([`panel/js/store.js`](panel/js/store.js)) — `loadCollection()` returned data from API but did not update the store's `entries` state. Fixed to persist `data.entries || []` into store, ensuring the collection table displays correct per-collection entries.
- **Duplicate bulk action handler** ([`panel/js/app.js`](panel/js/app.js)) — `updateBulkActionBar()` was defined twice (files vs entries). Merged into a single unified handler that manages both `.bulk-action-bar` and `.bulk-entry-actions` selectors correctly.
- **Invalid CSS selector crash** ([`panel/js/app.js`](panel/js/app.js)) — Removed invalid `document.querySelector("#/collections/")` in `bulkPublishEntries()`. Replaced with safe fallback logic using URL params and DOM dataset attributes.

#### Fixed (API)

- **Missing translation API client method** ([`panel/js/api.js`](panel/js/api.js)) — Added `createEntryTranslation()` to the API client to support creating entry translations from the editor UI.

### Blueprint-driven Page Sections

#### Added (Core)

- **YamlParser** ([`core/utils/yaml-parser.php`](core/utils/yaml-parser.php)) — Neue Utility-Klasse für rekursives YAML-Parsing mit statischen Methoden `parse()`, `parseBlock()` und `parseScalar()`. Geteilt zwischen Collection und Page, ersetzt die vorherige, duplizierte Parsing-Logik.
- **Page::blueprint()** ([`core/pages/page.php`](core/pages/page.php)) — Lädt Blueprint aus `_fields.yml` im Page-Verzeichnis und gibt ein `Blueprint`-Objekt zurück. Ermöglicht strukturierte Sektionen pro Seite, die über YAML definiert werden. Gibt leeres Blueprint zurück, wenn keine `_fields.yml` existiert.
- **Page::formSchema()** ([`core/pages/page.php`](core/pages/page.php)) — Liefert ein Formularschema für das Panel, basierend auf dem Page-Blueprint. Wird vom Panel verwendet, um Sektions-basierte Formulare zu rendern.
- **Blueprint FIELD_TYPES** ([`core/entries/blueprint.php`](core/entries/blueprint.php)) — `'section' => ['default' => null, 'input' => 'section']` als neuer Gruppierungs-Typ hinzugefügt. Ermöglicht das Gruppieren von Feldern in visuellen Sektionen im Panel.

#### Added (API)

- **api/pages/update.php** ([`api/pages/update.php`](api/pages/update.php)) — Blueprint-gesteuerte Feldsammlung mit Validierung und Sanitisierung via `Blueprint::validate()` und `Blueprint::sanitizeEntryData()`. Pages mit `_fields.yml` werden über das Blueprint validiert; Pages ohne Blueprint verwenden den bisherigen, generischen Flow. HTTP 400 bei Validierungsfehlern.

#### Added (Panel)

- **generateFieldsHtml()** ([`panel/js/app.js`](panel/js/app.js)) — Wiederverwendbare Funktion für Sektions-gruppierung von Formularfeldern. Wird sowohl vom Entry-Form als auch vom Page-Editor genutzt, um konsistente Rendering-Logik zu gewährleisten.
- **renderPageEditor()** ([`panel/js/app.js`](panel/js/app.js)) — Blueprint-Pfad für Pages mit `_fields.yml`: rendert strukturierte Formularfelder basierend auf dem Blueprint. Fallback zum Block-Editor für Pages ohne Blueprint.

#### Added (Tests)

- **YamlParserTest** ([`tests/core/utils/yaml-parser-test.php`](tests/core/utils/yaml-parser-test.php)) — 15 Test-Fälle für `YamlParser::parse()` mit leeren YAML, Key-Value-Paaren, verschachtelten Blöcken, Skalaren (Strings, Zahlen, Booleans, null) und Sonderzeichen.
- **PageBlueprintTest** ([`tests/core/pages/page-blueprint-test.php`](tests/core/pages/page-blueprint-test.php)) — 10 Test-Fälle für `Page::blueprint()` und `Page::formSchema()`, einschließlich Blueprint-Laden aus `_fields.yml`, leerem Blueprint bei fehlender Datei, Section-Feldtyp-Erkennung und FormSchema-Struktur.
- **BlueprintTest** ([`tests/core/entries/blueprint-test.php`](tests/core/entries/blueprint-test.php)) — 10 Test-Fälle für `Blueprint::validate()` (Return-Typ, Validierungsfehler) und `Blueprint::sanitizeEntryData()` (Tag-Stripping bei markdown-Feldern).
- **CollectionYamlParserTest** ([`tests/core/entries/collection-yaml-parser-test.php`](tests/core/entries/collection-yaml-parser-test.php)) — 10 Regressionstests für `Collection::parseYaml()`, die das identische Verhalten zum alten Code verifizieren (Delegation an YamlParser).

#### Changed (Core)

- **Collection::parseYaml()** ([`core/entries/collection.php`](core/entries/collection.php)) — Delegiert an `YamlParser::parse()` statt eigener Parsing-Logik. DRY-Refactoring, keine Verhaltensänderung. Methoden `parseYamlBlock()` und `parseScalar()` entfernt.
- **Page::parseYaml()** ([`core/pages/page.php`](core/pages/page.php)) — Delegiert an `YamlParser::parse()` statt eigener Parsing-Logik. DRY-Refactoring, keine Verhaltensänderung.

#### Changed (Content)

- **Homepage** ([`content/01.home/index.md`](content/01.home/index.md)) — Migriert von `$content`/`$blocks` auf blueprint-gesteuerte Felder. Definiert 6 Sektionen (Hero, Was, Für wen, Haltung, Funktionen, CTA) in [`_fields.yml`](content/01.home/_fields.yml).
- **Homepage Template** ([`site/templates/home.php`](site/templates/home.php)) — Sektion-basiertes Template mit bedingtem Rendering basierend auf blueprint-gesteuerten Feldern.

### Changed

#### Core

- **Page storage model** ([`core/pages/page.php`](core/pages/page.php)) — `cloneToLocale()` now writes per-locale files (`index.{locale}.md`) in the existing page directory instead of creating locale-suffixed directories (e.g., `01.about/index.en.md` instead of `01.about.en/index.md`). This aligns the Page model with the Entry model for consistent multilingual storage. `scanChildren()` now detects any `index*.md` content file via a new `hasContentFile()` helper, ensuring pages with only translated versions are still recognized during directory scanning.

### Added

#### Internationalization (i18n)

- **Backend UI translations bridge** — Complete system for delivering server-side translation files (`site/translations/{locale}.json`) to the browser SPA, eliminating hardcoded English strings in the panel.
- **UI Translations API endpoint** ([`api/locales/ui.php`](api/locales/ui.php)) — New GET `/api/locales/ui.php?locale=en` endpoint that delivers UI translations as JSON to the browser. Supports session-based locale detection and fallback chain (current locale → fallback → raw key).
- **Translation Diff API endpoint** ([`api/locales/diff.php`](api/locales/diff.php)) — New GET `/api/locales/diff.php?source=en&target=de` endpoint for comparing translation files between locales. Returns coverage statistics and lists of missing/extra keys per locale. Requires `site.settings` permission.
- **Client-side i18n class** ([`panel/js/i18n.js`](panel/js/i18n.js)) — New `I18n` class with `t(key, params)` function supporting fallback chain, placeholder interpolation (`:placeholder` syntax), and missing translation detection (console warnings + visual red outline marker via `.translation-missing` CSS class).
- **Translation-aware store** ([`panel/js/store.js`](panel/js/store.js)) — `setLocale()` is now async, loading translations and refreshing all data on language switch. Added `loadTranslations(locale)` and `refreshAllData()` methods. State now includes `uiTranslations` object.
- **API client translation methods** ([`panel/js/api.js`](panel/js/api.js)) — New `getUITranslations(locale)` and `getTranslationDiff(source, target)` methods for fetching translations and comparing locale coverage.
- **Translation Dashboard** (`#/translations` route in [`panel/js/app.js`](panel/js/app.js)) — New dashboard page showing translation coverage per locale with progress bars, key counts (total/translated/missing), and expandable lists of missing keys. Accessible via Site Settings → Translations. Requires `site.settings` permission.
- **Translation Dashboard CSS** ([`panel/css/admin.css`](panel/css/admin.css)) — Styles for `.translation-dashboard`, `.translation-stat-card`, `.progress-bar`, `.progress-fill`, `.missing-keys-details`, and related classes.
- **Missing translation visual marker** ([`panel/css/admin.css`](panel/css/admin.css)) — `.translation-missing` CSS class with red outline and tooltip, automatically applied to elements with untranslated `data-i18n` attributes.
- **Translation keys for dashboard UI** ([`site/translations/en.json`](site/translations/en.json), [`site/translations/de.json`](site/translations/de.json)) — New keys: `translation-dashboard-title`, `translation-coverage-title`, `total-keys`, `translated`, `missing-translations`, `locale-label`, `coverage-label`, `compare-locales`, `source-language`, `target-language`, `no-missing-keys`, `key-label`, `source-value-label`.

#### Marketplace Integration

- **Marketplace client class** ([`core/plugins/marketplace.php`](core/plugins/marketplace.php)) — New `Marketplace` class in the `gestalt\plugins` namespace for communicating with a central plugin repository. Provides four public methods:
  - `search(string $query, int $page, int $perPage): array` — Browse or search available plugins on the marketplace. Returns paginated results with plugin metadata (name, description, version, author, downloads).
  - `getPluginInfo(string $slug): array` — Fetch detailed information for a specific plugin, including local installation status (`installed`, `installed_version`, `needs_update`).
  - `install(string $slug, string $version): array` — Download and install a plugin from the marketplace. The process: fetches plugin info, validates download URL (HTTPS only, SSRF protection), downloads ZIP to temp location, verifies SHA-256 hash, extracts with path-traversal protection, validates manifest via `ManifestValidator`, moves files to `plugins/<slug>/`, and invalidates caches.
  - `checkForPluginUpdates(array $installedPlugins): array` — Check if installed plugins have updates available on the marketplace. Results are cached for 15 minutes to avoid repeated API calls.
- **Marketplace search endpoint** ([`api/plugins/marketplace.php`](api/plugins/marketplace.php)) — New GET `/api/plugins/marketplace?q=&page=1&per_page=20` endpoint for browsing/searching the plugin marketplace. Requires admin permission, rate-limited to 30 requests per 15 minutes. Returns paginated list of available plugins with metadata.
- **Marketplace plugin details endpoint** ([`api/plugins/marketplace-show.php`](api/plugins/marketplace-show.php)) — New GET `/api/plugins/marketplace-show?slug=plugin-slug` endpoint for viewing detailed information about a specific marketplace plugin, including local installation status and update availability. Requires admin permission, rate-limited to 30 requests per 15 minutes.
- **Marketplace install endpoint** ([`api/plugins/install.php`](api/plugins/install.php)) — New POST `/api/plugins/install` endpoint for installing plugins from the marketplace. Accepts JSON body `{"slug": "plugin-slug", "version": "latest"}`. Requires admin permission, CSRF validation, and rate-limited to 5 requests per 15 minutes. Returns HTTP 201 on success with installed plugin details.
- **Marketplace configuration options** ([`site/config.php`](site/config.php)) — New configuration settings:
  - `$config['marketplace_url'] = '';` — Base URL of the marketplace API (e.g., `'https://plugins.gestalt-cms.org/api'`). Empty by default, meaning no marketplace is configured.
  - `$config['marketplace_enabled'] = false;` — Enable or disable marketplace operations (default: disabled). Set to `true` and configure a valid URL to enable.

#### Security

- **SSRF protection for marketplace downloads** ([`core/plugins/marketplace.php`](core/plugins/marketplace.php)) — Download URLs from the marketplace are validated before fetching. Only HTTPS URLs are allowed; URLs resolving to private/internal IP ranges (10.x, 172.16-31.x, 192.168.x, 127.x, 169.254.x, localhost) are blocked using `isPrivateIp()` with both IPv4 and IPv6 support.
- **SHA-256 hash verification for marketplace plugins** ([`core/plugins/marketplace.php`](core/plugins/marketplace.php)) — Downloaded plugin ZIPs are verified against the SHA-256 hash provided in the marketplace manifest using constant-time `hash_equals()` comparison. Packages with mismatched hashes are rejected and deleted.
- **Path traversal protection for plugin extraction** ([`core/plugins/marketplace.php`](core/plugins/marketplace.php)) — Every entry in a downloaded ZIP is validated before extraction: `..` sequences, null bytes, absolute paths, and paths resolving outside the staging directory are all blocked. Extracted files are restricted to the `plugins/` directory only.
- **Download size limit for marketplace plugins** ([`core/plugins/marketplace.php`](core/plugins/marketplace.php)) — Plugin downloads are limited to 10 MB (`MAX_DOWNLOAD_SIZE`). Larger packages are rejected after download and deleted from the temp directory.

#### Core

- **Marketplace alias in API bootstrap** ([`api/bootstrap.php`](api/bootstrap.php)) — Added `Marketplace` class alias (from `gestalt\plugins\Marketplace`) to the API bootstrap so marketplace endpoints can reference the class without a namespace prefix, consistent with other API-available classes.

#### Core

- **Update notification system** ([`core/update/updater.php`](core/update/updater.php)) — New `checkForUpdatesCached(int $ttl)` method that checks for updates with a configurable, long-term cache TTL (default 6 hours). Uses a separate cache key (`update_notification_check`) to avoid polluting the short-lived manifest cache used by the update check endpoint. Returns a simplified response with `current_version`, `latest_version`, `update_available`, and `last_checked`.
- **Backup cleanup utility** ([`core/utils/backup-cleanup.php`](core/utils/backup-cleanup.php)) — New `BackupCleanup` class with `cleanupBackups(string $directory, int $maxCount, int $maxAgeDays)` static method. Automatically removes old backups based on configurable retention policies (maximum count and maximum age in days). Backups are sorted by modification time (oldest first), the newest backup is always preserved, and only directories matching the expected format (`{name}_{YYYY-MM-DD_HH-MM-SS}`) are considered for deletion.
- **Plugin dependency system** ([`core/plugins/plugin.php`](core/plugins/plugin.php)) — New `dependencies` and `conflicts` properties on the `Plugin` class, populated from `plugin.json`. Added `getDependencies(): array`, `getConflicts(): array`, `checkDependencies(array $activePlugins): array`, and `checkConflicts(array $activePlugins): array` methods. Dependencies and conflicts are included in `toArray()` for API responses. Version constraint checking supports operators: `>=`, `<=`, `>`, `<`, `=`, `^` (compatible, same major), `~` (patch-level compatible).
- **Plugin dependency validation on activation/deactivation** ([`core/plugins/plugin-manager.php`](core/plugins/plugin-manager.php)) — `activate()` now checks dependencies and conflicts before activating a plugin. Unmet dependencies or conflicts return an error with HTTP 422, including detailed messages listing the missing or conflicting plugins. `deactivate()` performs cascading deactivation: if other active plugins depend on the plugin being deactivated, they are automatically deactivated first with a log warning.
- **Manifest validation for dependencies and conflicts** ([`core/plugins/manifest-validator.php`](core/plugins/manifest-validator.php)) — `validatePluginManifest()` now validates the optional `dependencies` and `conflicts` fields in `plugin.json`. Both must be objects mapping valid kebab-case slugs to version constraint strings (or `'*'` for conflicts meaning any version). Invalid slug keys or malformed constraints produce clear validation errors.

#### API

- **Update status in info endpoint** ([`api/update/info.php`](api/update/info.php)) — The GET `/api/update/info` response now includes `update_available` (bool), `latest_version` (string|null), and `last_checked` (string|null) fields. Uses the new `checkForUpdatesCached()` method with the configured check interval from site config.
- **Update status in login response** ([`api/login.php`](api/login.php)) — The POST `/api/login` response now includes `update_available` (bool) and `latest_version` (string|null) fields after successful authentication. Uses cached update checks to avoid blocking the login flow. Update check failures are silently ignored.
- **Update status in site config endpoint** ([`api/site.php`](api/site.php)) — The GET `/api/site` response now includes `update_available` (bool) and `latest_version` (string|null) fields, allowing the panel to display update notifications on load.
- **Automatic backup cleanup after updates** ([`api/update/apply.php`](api/update/apply.php)) — After a successful CMS update, old backups in `.backups/updates/` are automatically cleaned up using the configured retention policy. Cleanup errors are logged and returned as warnings without blocking the update response.
- **Automatic backup cleanup after plugin deletion** ([`api/plugins/delete.php`](api/plugins/delete.php)) — After successfully deleting a plugin, old backups in `.backups/plugins/` are automatically cleaned up using the configured retention policy. Cleanup errors are silently logged.
- **Plugin activate endpoint returns HTTP 422 for dependency failures** ([`api/plugins/activate.php`](api/plugins/activate.php)) — When `activate()` fails due to unmet dependencies or conflicts, the endpoint now returns HTTP 422 (Unprocessable Entity) instead of HTTP 400, with detailed error arrays (`unmet_dependencies`, `conflicts`) in the response body.
- **Plugin show endpoint includes dependency status** ([`api/plugins/show.php`](api/plugins/show.php)) — The GET `/api/plugins/{slug}` response now includes `dependencies_met` (bool), `unmet_dependencies` (array of strings), and `conflicts_found` (array of strings) fields, calculated against currently active plugins.

#### Plugin Rating System

- **Plugin rating class** ([`core/plugins/rating.php`](core/plugins/rating.php)) — New `Rating` class in the `gestalt\plugins` namespace for managing local plugin ratings. Administrators can rate installed plugins with 1-5 stars and optionally add a text comment (up to 500 characters). Ratings are stored locally in `.data/plugin-ratings.json`. Provides four public methods:
  - `setRating(string $slug, int $rating, string $comment): bool` — Set or update a rating for a plugin. Validates rating range (1-5), truncates comments to 500 characters, uses atomic writes (temp file + rename).
  - `getRating(string $slug): ?array` — Get the rating data for a specific plugin. Returns `null` if no rating exists.
  - `removeRating(string $slug): bool` — Remove a rating for a plugin. Returns `false` if no rating existed.
  - `getAllRatings(): array` — Get all stored ratings as an associative array of slug => rating data.

- **Plugin rating API endpoint** ([`api/plugins/rating.php`](api/plugins/rating.php)) — New multi-method endpoint for managing plugin ratings:
  - GET `/api/plugins/rating?slug=plugin-slug` — Return the rating for a specific plugin (HTTP 404 if not rated).
  - POST `/api/plugins/rating` with `{"slug": "...", "rating": 4, "comment": "..."}` — Set or update a rating. Requires CSRF validation. Validates slug format and rating range (1-5).
  - DELETE `/api/plugins/rating?slug=plugin-slug` — Remove a rating. Requires CSRF validation.
  - Rate-limited to 20 requests per 15 minutes, requires admin permission.

- **User rating in plugin list endpoint** ([`api/plugins/index.php`](api/plugins/index.php)) — The GET `/api/plugins` response now includes `user_rating` for each plugin (rating, comment, updated_at or null), populated from the local ratings store.

- **User rating in plugin show endpoint** ([`api/plugins/show.php`](api/plugins/show.php)) — The GET `/api/plugins/{slug}` response now includes `user_rating` (object with rating, comment, updated_at or null) for the requested plugin.

#### Plugin A/B Testing (Per-User Activation)

- **Multi-user support in Plugin class** ([`core/plugins/plugin.php`](core/plugins/plugin.php)) — New `$multiUser` (bool) and `$allowedRoles` (array) properties populated from `plugin.json`. Added `isMultiUser(): bool` and `getAllowedRoles(): array` accessor methods. Both fields are included in `toArray()` for API responses (`multi_user`, `allowed_roles`).

- **Per-user activation state in PluginManager** ([`core/plugins/plugin-manager.php`](core/plugins/plugin-manager.php)) — New `$userStateFile` property pointing to `.data/plugin-user-state.json`. Added three public methods:
  - `isPluginActiveForUser(string $slug, ?int $userId): bool` — Check if a plugin is active for a specific user. Falls back to global activation state if the plugin doesn't support multi-user mode or no per-user config exists.
  - `setPluginUserState(string $slug, int $userId, bool $active): array` — Set the activation state for a plugin and a specific user. Returns an error if the plugin doesn't support multi-user mode.
  - `getPluginUserState(string $slug): ?array` — Get all per-user activation data for a plugin.

- **Per-user activation API endpoint** ([`api/plugins/user-state.php`](api/plugins/user-state.php)) — New multi-method endpoint for managing per-user plugin activation:
  - GET `/api/plugins/user-state?slug=plugin-slug&user_id=1` — Return the user state for a plugin, including `multi_user`, `allowed_roles`, `active_for_user`, and full `user_state` data.
  - POST `/api/plugins/user-state` with `{"slug": "...", "user_id": 1, "active": true}` — Set per-user activation state. Requires CSRF validation. Validates that the plugin supports multi-user mode.
  - Rate-limited to 20 requests per 15 minutes, requires admin permission.

- **Manifest validation for multi_user and allowed_roles** ([`core/plugins/manifest-validator.php`](core/plugins/manifest-validator.php)) — `validatePluginManifest()` now validates the optional `multi_user` field (must be boolean) and `allowed_roles` field (must be an array of non-empty strings). Invalid values produce clear validation errors.

#### Configuration

- **Update notification settings** ([`site/config.php`](site/config.php)) — New configuration options:
  - `$config['update_notifications'] = true;` — Enable or disable update notifications (default: enabled)
  - `$config['update_check_interval'] = 21600;` — Check interval in seconds (default: 6 hours)
- **Backup retention settings** ([`site/config.php`](site/config.php)) — New configuration options:
  - `$config['backup_retention']['max_count'] = 10;` — Maximum number of backups to retain per type (default: 10)
  - `$config['backup_retention']['max_age_days'] = 30;` — Maximum age in days before a backup is eligible for deletion (default: 30)

### Security

#### Added

- **Rate limiting for plugin API endpoints** ([`api/plugins/index.php`](api/plugins/index.php), [`api/plugins/show.php`](api/plugins/show.php), [`api/plugins/activate.php`](api/plugins/activate.php), [`api/plugins/deactivate.php`](api/plugins/deactivate.php), [`api/plugins/delete.php`](api/plugins/delete.php), [`api/plugins/settings.php`](api/plugins/settings.php)) — Added rate limiting to all plugin management endpoints using the existing `RateLimiter` class. GET endpoints allow 30 requests per 15 minutes, state-changing POST endpoints allow 10 requests per 15 minutes, and destructive delete operations are limited to 5 requests per 15 minutes. Returns HTTP 429 with a descriptive message when the limit is exceeded. Rate limit constants are defined at the top of each file for easy configuration.
- **Rate limiting for update API endpoints** ([`api/update/check.php`](api/update/check.php), [`api/update/download.php`](api/update/download.php), [`api/update/apply.php`](api/update/apply.php), [`api/update/rollback.php`](api/update/rollback.php)) — Added rate limiting to all CMS update endpoints. Update check allows 10 requests per 15 minutes, download allows 5 requests per 15 minutes, and critical operations (apply, rollback) are limited to 3 requests per 15 minutes. Returns HTTP 429 when the limit is exceeded.
- **Plugin manifest schema validation** ([`core/plugins/manifest-validator.php`](core/plugins/manifest-validator.php)) — New `ManifestValidator` class that validates plugin manifests (`plugin.json`) against a defined schema. Validates required fields (`name`, `slug`, `version`), field types, length constraints, kebab-case slug format, SemVer version strings, HTTPS URL validation for `website`, and file path safety (no directory traversal) for `main`. Also provides update manifest validation with version comparison and SHA-256 hash format verification. Includes `ManifestValidationException` for strict validation workflows.
- **Manifest validation integrated in plugin loading** ([`core/plugins/plugin.php`](core/plugins/plugin.php)) — `Plugin::fromDirectory()` now validates the manifest schema using `ManifestValidator::validatePluginManifest()` before creating a plugin instance. Invalid manifests return null and log a warning with detailed error messages. Added `validateManifestStrict()` static method for contexts requiring exception-based validation.
- **Update manifest validation before download** ([`core/update/updater.php`](core/update/updater.php)) — `downloadUpdate()` now validates the remote update manifest using `ManifestValidator::validateUpdateManifest()` before downloading any files. Validates version format (SemVer), ensures the new version is higher than the current version, and verifies SHA-256 hash format if present. Downloads are rejected with a clear error message if validation fails.

- **User-owned data protection in updater** ([`core/update/updater.php`](core/update/updater.php)) — Added `isUserOwnedFile()` method that prevents update packages from overwriting user content. Protected directories (`content/`, `uploads/`) and files (`site/config.php`, `.env`) are now skipped during extraction with a warning logged. This enforces the "Never ship or overwrite user data" rule from the content/core separation policy.
- **SHA-256 hash validation for update packages** ([`core/update/updater.php`](core/update/updater.php)) — Added `validateUpdatePackageHash()` method and integrated SHA-256 verification into `downloadUpdate()`. The remote manifest can now include a `sha256` field which is validated against the downloaded ZIP using constant-time `hash_equals()` comparison. Updates without a hash are allowed in permissive mode with a log warning.
- **CSRF protection for update download endpoint** ([`api/update/download.php`](api/update/download.php)) — Added `Csrf::require()` to the POST `/api/update/download` endpoint, bringing it in line with all other state-changing operations.
- **SSRF protection for update downloads** ([`core/update/updater.php`](core/update/updater.php)) — Added `validateDownloadUrl()` method that validates download URLs before fetching. Only HTTPS URLs are allowed; `file://`, `http://`, and URLs resolving to private/internal IP ranges (10.x, 172.16-31.x, 192.168.x, 127.x, 169.254.x, localhost) are blocked. The `isPrivateIp()` helper checks both IPv4 and IPv6 private ranges.
- **PHP version check before update** ([`core/update/updater.php`](core/update/updater.php)) — Added `checkPhpVersionCompatibility()` method that reads the `php_min_version` field from the remote manifest and compares it against the current PHP version using `version_compare()`. Updates are rejected with a clear error message if the server's PHP version is too low.

#### Changed

- **Information disclosure — removed absolute path from plugin API response** ([`core/plugins/plugin.php`](core/plugins/plugin.php)) — Removed `'path' => $this->path` from `Plugin::toArray()` to prevent leaking absolute filesystem paths in API responses. The internal `path()` method remains available for core use.
- **Atomic file writes in update extraction** ([`core/update/updater.php`](core/update/updater.php)) — Changed `applyUpdate()` to write extracted files to a temporary `.tmp.` file first, then atomically rename to the target path, preventing partial writes on crash.
- **Atomic update application with staging** ([`core/update/updater.php`](core/update/updater.php)) — Rewrote `applyUpdate()` to use a three-phase atomic process: (1) extract ZIP to a staging directory, (2) atomically swap staged files into place using `rename()`, (3) clean up or roll back on failure. This prevents partial updates and ensures the live filesystem is never in an inconsistent state during an update. Added `cleanupStaging()` helper for recursive staging directory removal.
- **Namespaced plugin hooks** ([`core/plugins/plugin.php`](core/plugins/plugin.php)) — Changed `activationHook()`, `deactivationHook()`, and `uninstallHook()` to return namespaced function names in the format `{slug}_{hook}` (e.g. `hello_world_activate`). This prevents collisions when multiple plugins define hooks with the same base name. Updated the hello-world example plugin ([`plugins/hello-world/index.php`](plugins/hello-world/index.php)) to use the new naming convention.
- **Atomic settings storage** ([`core/plugins/plugin-manager.php`](core/plugins/plugin-manager.php)) — Changed `saveSettings()` to write to a temporary file first, then atomically rename it to the target `.settings.json` path. This prevents corruption if the process crashes during the write operation.

#### Fixed

- **Plugin delete without backup** ([`api/plugins/delete.php`](api/plugins/delete.php)) — Added pre-deletion backup of the plugin directory to `.backups/plugins/{slug}_{timestamp}/` before destructive removal. The backup is created via `copyDirectory()` and the response message confirms backup creation. If backup fails, deletion continues but a warning is logged.
- **Cache key inconsistency between core and API** ([`api/update/check.php`](api/update/check.php)) — Removed the redundant `cache()->forget(Updater::class . '_manifest')` call from the update check endpoint. The Updater class uses `'update_manifest'` as its cache key, but the API was attempting to delete `Updater::class . '_manifest'`, which never matched. The `checkForUpdates()` method handles caching internally with proper TTL, so manual cache clearing was unnecessary.

### API

#### Added

- **Rollback endpoint** ([`api/update/rollback.php`](api/update/rollback.php)) — New POST endpoint to roll back to a previous version using the latest backup or a specific backup path. Supports CSRF validation, admin permission check, and path traversal protection for the `backup_path` parameter. If no `backup_path` is provided, uses the most recent backup automatically.

#### Fixed

#### Fixed

- **Entries show endpoint locale fallback** ([`api/entries/show.php`](api/entries/show.php)) — Added fallback to unfiltered entries when a locale-specific variant is not found. This fixes 404 errors for entry files without locale suffixes (e.g. `2024-02-15.interview-schriftgestaltung.md`) when requesting a specific locale. The endpoint now falls back to the base entry file if no locale-matched variant exists in `Collection::getEntries($locale)`.

### Panel

#### Fixed

- **Debug logs in locale switching** ([`panel/js/app.js`](panel/js/app.js)) — Removed all `[DEBUG switchEntryLocale]` console.log/console.warn/console.error statements from `switchEntryLocale()` function.
- **Collections locale switching** ([`api/collections/index.php`](api/collections/index.php), [`api/collections/show.php`](api/collections/show.php)) — Added `locale` parameter to collection API endpoints so the backend language switch works correctly in the panel. Entry counts and entry lists are now filtered by the selected locale, matching the behavior of the entries API (`api/entries/index.php`).
- **Panel API Client** ([`panel/js/api.js`](panel/js/api.js)) — `getCollections()` and `getCollection()` now accept and forward an optional `locale` parameter to the server.
- **Panel Store** ([`panel/js/store.js`](panel/js/store.js)) — `loadCollections()` and `loadCollection()` pass `currentLocale` from the store state to the API client, ensuring locale-aware data loads after a language switch.

### Documentation

#### Changed

- **Readme** ([`readme.md`](readme.md)) — Comprehensive correction to align documentation with the actual codebase: corrected filename casing to lowercase/kebab-case, removed `core/content/` subtree, updated collection config from JSON to YAML (`_config.yml`, `_fields.yml`), corrected blueprint field types (added `time`, `checkbox`, `tags`, `blocks`; removed `title`, `slug`, `toggle`), fixed cache directory from `core/cache/` to `/.cache/`, added `site/translations/de.json`, documented `JsonResponse` class, added missing API endpoints (`translate.php`, `locales/`), removed non-existent `folder-create.php`, corrected `formatDate()` signature with `$format` parameter, added missing helpers (`plugin_manager()`, `atomicFilePutContents()`), documented additional sanitizer methods, corrected autoloader description, removed non-existent `media/` directory from installation steps, corrected event listener list, and clarified `Validator` vs `Blueprint::validateEntryData()` separation

### Panel

#### Changed

- **Button hover lift effect** ([`panel/css/admin.css`](panel/css/admin.css)) — Changed `.btn` hover to use `translateY(-4px)` combined with `box-shadow` y-offset increased from `4px` to `8px`. Since `box-shadow` is relative to the element's position and both are transformed together, the shadow stays pixel-perfect at its original location while the button lifts 4px upward. The shadow also becomes fully opaque (`rgba(0,0,0,1)`) for a more prominent "lifted" feel.

### Update Functionality

#### Fixed

- **Response property mismatch in update check** ([`panel/js/app.js`](panel/js/app.js)) — Fixed `checkForUpdates()` to check `data.update_available` instead of `data.available` to match the API response structure from [`api/update/check.php`](api/update/check.php).
- **Request format mismatch for update endpoints** ([`panel/js/app.js`](panel/js/app.js)) — Updated `downloadUpdate()` and `applyUpdate()` to use `api.postJson()` instead of `api.post()` to send JSON requests, matching the backend expectation of reading from `php://input` in [`api/update/download.php`](api/update/download.php) and [`api/update/apply.php`](api/update/apply.php).
- **Backup directory security** ([`.htaccess`](.htaccess), [`.backups/.htaccess`](.backups/.htaccess)) — Added web access protection for the `.backups/` directory via `.htaccess` rules to prevent direct access to backup files.
- **Backup exclusion of backups directory** ([`core/update/updater.php`](core/update/updater.php)) — Updated `createBackup()` and `copyDirectory()` to exclude the `.backups/` directory from backups, preventing infinite recursion.
- **Path traversal validation in update extraction** ([`core/update/updater.php`](core/update/updater.php)) — Enhanced `applyUpdate()` with proper path validation using `realpath()` to ensure extracted files stay within the base directory, and added null byte protection.
- **Backup directory validation** ([`core/update/updater.php`](core/update/updater.php)) — Added validation to ensure `BASE_PATH` is a valid directory before attempting backup operations.
- **Table row hover feedback** ([`panel/css/admin.css`](panel/css/admin.css)) — Fixed `.page-table tr:hover` and `.entry-table tr:hover` to use the `--color-hover` design token with a smooth `transition` instead of the inert `--color-bg` (which matched the default background), making hover states visually distinguishable.

### Panel - New Entry Interface (Iteration 2)

#### Added

- **Client-side validation before form submission** ([`panel/js/app.js`](panel/js/app.js)) — Added `validateForm()` function that validates form fields based on the collection schema before API submission. Supports required field checks, email/URL format validation, number min/max constraints, and select/multiselect validation.
- **Field-level error display** ([`panel/js/app.js`](panel/js/app.js)) — Added `showFieldError()` and `clearFieldError()` functions to display and clear validation errors inline. Errors are linked to fields via `aria-describedby` and include `aria-invalid="true"` attributes for accessibility.
- **ARIA live region for toast notifications** ([`panel/js/app.js`](panel/js/app.js)) — Added global ARIA live region (`#toast-live-region`) that screen readers can announce when toast messages appear. Updated `showToast()` to update this region.
- **CSS styles for error states** ([`panel/css/admin.css`](panel/css/admin.css)) — Added styles for `.field-error-message` with icon, `.form-field.field-error` label color change, and error border styling on input fields. Uses `--color-danger` CSS variable for consistency.

#### Changed

- **Entry form generation** ([`panel/js/app.js`](panel/js/app.js)) — Updated `generateFieldHtml()` to include `aria-invalid="false"` attribute by default on all form fields for accessibility.
- **Save entry flow** ([`panel/js/app.js`](panel/js/app.js)) — Updated `saveEntry()` to run client-side validation before API submission. Validation errors are displayed inline and prevent form submission. Focus is moved to the first field with an error.

### Plugins

#### Fixed

- **Plugin property name mismatch** ([`core/plugins/plugin.php`](core/plugins/plugin.php)) — Fixed `toArray()` to return `'active'` key instead of `'activated'` to match frontend expectation in [`panel/js/app.js`](panel/js/app.js), fixing the issue where all plugins appeared as inactive in the UI.
- **Plugin slug extraction in API endpoints** ([`api/plugins/activate.php`](api/plugins/activate.php), [`api/plugins/deactivate.php`](api/plugins/deactivate.php)) — Fixed endpoints to extract plugin slug from POST body instead of URL path, matching the actual frontend implementation that sends slug as form data.
- **Plugin delete endpoint** ([`api/plugins/delete.php`](api/plugins/delete.php)) — Rewrote endpoint to accept POST requests (matching frontend) and added actual plugin file deletion with proper security validation (path traversal protection). Updated confirmation message in frontend to accurately reflect that files will be deleted.
- **Duplicate plugin slug detection** ([`core/plugins/plugin-manager.php`](core/plugins/plugin-manager.php)) — Added detection for duplicate plugin slugs during discovery to prevent conflicts when multiple plugin directories claim the same slug.

### Internationalization

#### Added

- **Locale utility class** ([`core/i18n/locale.php`](core/i18n/locale.php)) — New `gestalt\Locale` class with locale detection chain (URL path prefix → session → browser `Accept-Language` header → config default), configurable available/default/fallback locales, URL prefix stripping, and RTL detection. Initialized in [`index.php`](index.php) from `site.locale` config.
- **Translator class with JSON-based translations** ([`core/i18n/translator.php`](core/i18n/translator.php)) — New `gestalt\Translator` class that loads per-locale JSON files from `site/translations/{locale}.json`, with fallback chain (requested locale → fallback locale → raw key) and `:placeholder` interpolation support.
- **Global i18n helper functions** ([`core/helpers.php`](core/helpers.php)) — Added `__(string $key, array $params, ?string $locale): string` for translation lookup, `_e(string $key, array $params, ?string $locale): void` for echo, `_n(string $singular, string $plural, int $count, array $params): string` for singular/plural selection, and `formatDate(string $date, string $format): string` for locale-aware date formatting via `IntlDateFormatter` (with `strftime` fallback).
- **English translation file** ([`site/translations/en.json`](site/translations/en.json)) — Base translation file with all panel and template UI strings as lowercase-hyphenated keys, including navigation labels, buttons, error messages, entry-count plurals, and page-not-found strings.
- **Locale configuration** ([`site/config.php`](site/config.php)) — Added `locale` section with `default_locale`, `fallback_locale`, `available_locales` array, and `display_names` map. Retained existing `language` key for backward compatibility.
- **Locale detection in Router** ([`core/router.php`](core/router.php)) — Added locale detection and translation loading at the start of `Router::dispatch()`, with automatic URL locale prefix stripping before API/panel/frontend routing.
- **Dynamic `lang` attribute in panel** ([`panel/index.php`](panel/index.php)) — Changed `<html lang="en">` to `<html lang="<?= Locale::current() ?>">` so the panel language matches the detected locale.
- **Template locale context** ([`core/router.php`](core/router.php)) — Added `$locale` variable to all template rendering scopes (`renderCollection`, `renderEntry`, `renderPage`) so front-end templates can access the current locale.
- **`getStatusCode()` on Response** ([`core/response.php`](core/response.php)) — Added public method to retrieve the HTTP status code, used by fallback content logic in the router.
- **Autoloader support for `i18n` subdirectory** ([`core/autoloader.php`](core/autoloader.php)) — Added `'i18n'` to the `$coreSubdirs` list so `gestalt\Locale` and `gestalt\Translator` are discovered by the PSR-4-like fallback autoloader.
- **Fallback content support** ([`core/router.php`](core/router.php)) — When a page/entry is not found in the requested locale, the router retries with the fallback locale before returning 404.

#### Changed

- **Date formatting localized across templates** ([`site/templates/event.php`](site/templates/event.php), [`site/templates/events.php`](site/templates/events.php), [`site/templates/news-item.php`](site/templates/news-item.php), [`site/templates/news.php`](site/templates/news.php)) — Replaced `date('F j, Y')` with `formatDate()` for locale-aware month names and date formatting.
- **Hardcoded UI strings replaced with translation functions** ([`site/templates/home.php`](site/templates/home.php), [`site/templates/events.php`](site/templates/events.php), [`site/templates/news.php`](site/templates/news.php), [`site/templates/event.php`](site/templates/event.php), [`site/templates/news-item.php`](site/templates/news-item.php), [`site/snippets/header.php`](site/snippets/header.php), [`site/snippets/footer.php`](site/snippets/footer.php)) — All hardcoded English strings replaced with `__()`, `_e()`, or `_n()` calls referencing keys in the translation files. Pluralization now uses `_n()` instead of `count === 1` ternary.
- **Template `lang` attributes use dynamic locale** ([`site/templates/*.php`](site/templates/), [`site/snippets/*.php`](site/snippets/)) — All `<html lang="...">` attributes now use `$locale` (from rendering scope) with a fallback to `$site->option('site.language', 'en')`.
- **Improved slug transliteration** ([`core/utils/string.php`](core/utils/string.php)) — Extended `Str::slug()` with locale parameter and comprehensive character replacement map for non-Latin scripts when the `transliterator` extension is unavailable. Retains existing `Any-Latin; Latin-ASCII` transliterator path when available.
- **404 page uses translated strings** ([`core/router.php`](core/router.php)) — `renderNotFound()` now uses `__('page-title')`, `__('page-not-found')`, and `__('return-home')` with the current locale's `lang` attribute.
- **Locale-aware cache keys** ([`core/entries/entry.php`](core/entries/entry.php), [`core/entries/collection.php`](core/entries/collection.php), [`core/pages/site.php`](core/pages/site.php), [`core/router.php`](core/router.php)) — All cache keys already include the locale (`$locale` or `$GLOBALS['locale']`), preventing cross-locale cache collisions.

### Content/Core Separation

#### Added

- **Content subdirectory constants** ([`index.php`](index.php), [`api/bootstrap.php`](api/bootstrap.php)) — Added `CONTENT_COLLECTIONS_DIR`, `CONTENT_TRASH_DIR`, `CONTENT_REVISIONS_DIR`, `SITE_TEMPLATES_DIR`, and `SITE_SNIPPETS_DIR` constants to eliminate hardcoded path construction throughout core.
- **Blueprint-driven validation methods** ([`core/entries/blueprint.php`](core/entries/blueprint.php)) — Added type-specific validation rules for `date`, `image`, `markdown`, `slug`, and `title` field types, plus name-based validation for well-known fields (`title` max 255 chars, `slug` pattern `[a-z0-9-]+` max 200, `excerpt` max 500). Exposed via `validateEntryData()`.
- **Blueprint-driven sanitization methods** ([`core/entries/blueprint.php`](core/entries/blueprint.php)) — Added `sanitizeEntryData()` and `sanitizeField()` that apply type-appropriate sanitization (`Sanitizer::html()` for markdown/html, `filter_var(FILTER_SANITIZE_EMAIL)` for email, `filter_var(FILTER_SANITIZE_URL)` for url, slug normalization, generic string sanitization as fallback).
- **Configurable search fields** ([`core/entries/blueprint.php`](core/entries/blueprint.php), [`core/entries/search.php`](core/entries/search.php)) — Added `searchFields` blueprint property and `searchFields()` getter that defaults to all text-based field types. Updated `Search::calculateRelevance()` to check the entry's blueprint for configured search fields, falling back to title/excerpt/content for backward compatibility. Additional blueprint-defined fields contribute up to 10 relevance points.
- **Configurable homepage slug** ([`site/config.php`](site/config.php), [`core/pages/site.php`](core/pages/site.php)) — Added `'homepage' => 'home'` to site config. Updated `Site::home()` to read the slug from `app()->config('site.homepage', 'home')` instead of hardcoding `'home'`.

#### Changed

- **Hardcoded paths replaced in `core/entries/collection.php`** ([`core/entries/collection.php`](core/entries/collection.php)) — All `BASE_PATH . '/content/collections/...'` → `CONTENT_COLLECTIONS_DIR`, `BASE_PATH . '/content/trash/...'` → `CONTENT_TRASH_DIR`, `BASE_PATH . '/content/revisions/...'` → `CONTENT_REVISIONS_DIR`, `BASE_PATH . '/site/config.php'` → `SITE_DIR . '/config.php'`.
- **Hardcoded paths replaced in `core/entries/trashed-entry.php`** ([`core/entries/trashed-entry.php`](core/entries/trashed-entry.php)) — All `BASE_PATH . '/content/trash/...'` → `CONTENT_TRASH_DIR`, `BASE_PATH . '/content/collections/...'` → `CONTENT_COLLECTIONS_DIR`.
- **Hardcoded paths replaced in `core/entries/revision.php`** ([`core/entries/revision.php`](core/entries/revision.php)) — All `BASE_PATH . '/content/revisions/...'` → `CONTENT_REVISIONS_DIR`.
- **Hardcoded paths replaced in `core/router.php`** ([`core/router.php`](core/router.php)) — `BASE_PATH . '/content'` → `CONTENT_DIR`, all `BASE_PATH . '/site/templates/...'` → `SITE_TEMPLATES_DIR`.
- **Hardcoded paths replaced in `core/template/renderer.php`** ([`core/template/renderer.php`](core/template/renderer.php)) — `__DIR__ . '/../../site/templates'` → `defined('SITE_TEMPLATES_DIR') ? SITE_TEMPLATES_DIR : ...`, similarly for snippets.
- **Hardcoded path replaced in `core/files/file.php`** ([`core/files/file.php`](core/files/file.php)) — `__DIR__ . '/../../../media'` → `defined('MEDIA_DIR') ? MEDIA_DIR : ...`.
- **Hardcoded path replaced in `core/pages/page.php`** ([`core/pages/page.php`](core/pages/page.php)) — `BASE_PATH . '/content/revisions/pages/...'` → `CONTENT_REVISIONS_DIR . '/pages/...'`.
- **`Entry::validateFields()` delegates to Blueprint** ([`core/entries/entry.php`](core/entries/entry.php)) — Now calls `$this->collection->blueprint()->validateEntryData($data)` when a collection is available, falling back to the legacy hardcoded rules for standalone entries.
- **`Entry::sanitizeFields()` delegates to Blueprint** ([`core/entries/entry.php`](core/entries/entry.php)) — Now accepts an optional `$blueprint` parameter. Instance calls with a collection delegate to `$this->collection->blueprint()->sanitizeEntryData($data)`. Updated `Collection::create()` to pass the blueprint.
- **`Entry::save()` calls validation** ([`core/entries/entry.php`](core/entries/entry.php)) — Now validates data via `$this->validateFields($data)` before writing. Returns validation errors array if invalid (backward-compatible: previously returned `bool`, now can return `bool|array`).
- **`Entry::toArray()` exposes fields dynamically** ([`core/entries/entry.php`](core/entries/entry.php)) — Dynamically iterates blueprint fields for the `fields` key instead of hardcoding. Maintains backward compatibility with top-level `title`, `content`, `excerpt`, `date`, `status`, `image`, `tags` keys.
- **`Field::html()` checks type instead of name** ([`core/content/field.php`](core/content/field.php)) — Now uses `$this->type === 'markdown' || $this->type === 'content'` for markdown parsing instead of `$this->name === 'content'`. Falls back to name-based check for backward compatibility with untyped fields.
- **`Content::markdown()` accepts nullable field parameter** ([`core/content/content.php`](core/content/content.php)) — Now accepts `?string $field = null`, with `null` triggering `getDefaultMarkdownField()` (falls back to `'content'`).

### Core Principles

#### Changed

- **CMS constants renamed** ([`core/version.php`](core/version.php), [`core/helpers.php`](core/helpers.php), [`core/update/updater.php`](core/update/updater.php), [`core/plugins/plugin.php`](core/plugins/plugin.php), [`core/plugins/plugin-manager.php`](core/plugins/plugin-manager.php), [`api/plugins/index.php`](api/plugins/index.php)) — Renamed `CMS_VERSION` → `GESTALT_VERSION` and `CMS_VERSION_CODE` → `GESTALT_VERSION_CODE` throughout the codebase to align with the gestalt branding.
- **`.gitignore` updated** ([`.gitignore`](.gitignore)) — Added entries for user data (`content/`, `uploads/`), site configuration (`site/config.php`), environment overrides, logs, rate limit cache, OS files, and editor/IDE files to prevent accidental commits.
- **Test infrastructure added** ([`tests/bootstrap.php`](tests/bootstrap.php), [`tests/.gitkeep`](tests/.gitkeep), [`phpunit.xml.dist`](phpunit.xml.dist)) — Created `tests/` directory with PHPUnit bootstrap (autoloader + helpers) and configuration file for the gestalt test suite.
- **Changelog version consistency** ([`changelog.md`](changelog.md)) — Replaced dated `[Unreleased]` headers with proper versioned releases (`[1.1.0]`, `[1.0.0]`) per Keep a Changelog conventions, matching the `GESTALT_VERSION` constant.
- **Lowercase comment capitalization in API files** ([`api/*`](api/)) — Capitalized first word of all inline comments across API endpoint files (bootstrap, authentication, request method, CSRF token, and other procedural comments).
- **Error message capitalization in file API** ([`api/files/folder-rename.php`](api/files/folder-rename.php), [`api/files/folder-delete.php`](api/files/folder-delete.php), [`api/files/folders.php`](api/files/folders.php)) — Capitalized first letter of all error messages (method not allowed, folder path/name required, invalid path/name, access denied).

### UI/UX

#### Added

- **Dark mode support** ([`panel/css/admin.css`](panel/css/admin.css)) — Added `@media (prefers-color-scheme: dark)` block and `[data-theme="dark"]` selector with dark variants for all `--color-*` CSS custom properties (background, text, accent, borders, semantic colors, file-type colors, role badges). Ensures comfortable editing in low-light environments.
- **Auto-generate slug from title** ([`panel/js/app.js`](panel/js/app.js)) — Added `oninput` handler on the "Create New Page" title field that auto-populates the slug field (lowercased, hyphenated) if the slug is empty or still matches the previous auto-generated value. Allows manual override.
- **Unsaved changes warning** ([`panel/js/app.js`](panel/js/app.js)) — Added dirty-state tracking (`_isDirty`, `captureFormSnapshot()`, `checkDirty()`) and a `beforeunload` event handler that warns users when they navigate away with unsaved edits. Form state is captured on page load via `markClean()` after succesful save.
- **Cancel button on loading overlay** ([`panel/js/app.js`](panel/js/app.js), [`panel/css/admin.css`](panel/css/admin.css)) — Added optional cancel button to the loading overlay for long operations. Bypasses covering sidebar navigation to allow users to navigate away during long operations.

#### Changed

- **Breadcrumbs use `<a>` instead of `<span onclick>`** ([`panel/js/app.js`](panel/js/app.js)) — Replaced `<span>` elements with `onclick` handlers with proper `<a href="#">` elements in file browser breadcrumbs, making them keyboard accessible by default.
- **Native `confirm()` replaced with custom `showConfirm()`** ([`panel/js/app.js`](panel/js/app.js)) — Replaced 3 remaining native `confirm()` calls (blueprint preset loading, plugin deletion, update application) with the existing accessible `showConfirm()` dialog that provides focus restoration, ARIA support, and consistent UX.
- **Replaced `alert()` with `showToast()`** ([`panel/js/app.js`](panel/js/app.js)) — Replaced remaining `alert()` calls for error feedback (slug validation, page creation/deletion errors) with the accessible `showToast()` function.
- **Typography tokens differentiated** ([`panel/css/admin.css`](panel/css/admin.css)) — Changed `--font-size-xs` to `0.65rem`, `--font-size-sm` to `0.75rem`, `--font-size-base` to `0.875rem` to eliminate redundancy between `sm` and `base` tokens (previously both `0.875rem`). Added `--font-size-xl: 2rem` token.
- **Shadow tokens introduced** ([`panel/css/admin.css`](panel/css/admin.css)) — Added `--shadow-sm` and `--shadow-md` CSS custom properties, replacing all hardcoded `box-shadow: 4px 4px 0 0 #000` values across `.btn:hover`, `.file-item:hover`, `.collection-card:hover`, and `.stat-card-link:hover` selectors.
- **Icon button touch targets** ([`panel/js/app.js`](panel/js/app.js), [`panel/css/admin.css`](panel/css/admin.css)) — Added `.btn-icon-min` class with `min-width: 24px` / `min-height: 24px` to icon-only buttons (copy, rename, delete in file browser) to satisfy WCAG 2.2 Target Size minimum (24×24px).

### Accessibility

#### Added

- **Focus management on SPA route changes** ([`panel/index.php`](panel/index.php), [`panel/js/router.js`](panel/js/router.js)) — Added `tabindex="-1"` to the `#content-area` element. After each route handler completes, the router calls `contentArea.focus()` to move keyboard focus to the new content region. This ensures keyboard and screen-reader users maintain context after navigation.
- **`for` attributes on labels in dynamic forms** ([`panel/js/app.js`](panel/js/app.js)) — Added proper `for` attributes to `<label>` elements in site settings form, page editor form (slug, title, template fields), and collection wizard step 1 (name, title fields), matching corresponding `id` values on `<input>`/`<select>` elements.
- **`aria-describedby` on help text** ([`panel/js/app.js`](panel/js/app.js)) — Help/description text in `generateFieldHtml()` (blueprint form generation) now receives a unique `id` (`field-{name}-help`) and the corresponding input receives `aria-describedby="field-{name}-help"`. Applied to collection wizard help text as well.
- **`dir="ltr"` on site templates** ([`site/templates/*.php`](site/templates/)) — Added `dir="ltr"` attribute to the `<html>` tag in all 10 site templates (default, home, event, events, news-item, news, portfolio, product, team-member, team) for proper text direction declaration.
- **Dark mode for color contrast** ([`panel/css/admin.css`](panel/css/admin.css)) — Dark mode color tokens maintain WCAG AA contrast ratios (4.5:1+) against dark backgrounds. Semantic colors (success, error, warning) use brighter variants for adequate contrast in dark mode.

#### Changed

- **Hardcoded CSS values replaced with design tokens** ([`panel/css/admin.css`](panel/css/admin.css)) — `.sidebar-nav li a` color changed from `#333` to `var(--color-text-light)`, `.stat-value` font-size changed from `2rem` to `var(--font-size-xl)`. All hardcoded box-shadows replaced with `var(--shadow-md)`. Opacity values kept as-is since no opacity tokens exist in the design system.

### Changed

#### CSS ([`panel/css/admin.css`](panel/css/admin.css))

- Added `color-scheme: light dark` to `:root` so native form controls respect the active theme
- Added missing design tokens: `--color-text-muted`, `--color-text-secondary`, `--color-bg-secondary`, `--color-surface`, `--color-hover`, `--color-danger`, `--color-border-subtle`, `--color-overlay`, `--color-overlay-light`, `--color-focus-ring`
- Added radius tokens: `--radius-sm`, `--radius-md`, `--radius-lg`
- Added shadow tokens: `--shadow-popover`, `--shadow-lg`
- Added `:root[data-theme="light"]` block for explicit light mode override
- Added `:root[data-theme="dark"]` block for explicit dark mode override (was dead code)
- Fixed `--color-muted` dark mode value from `#777777` to `#999999` for WCAG AA compliance (3.5:1 → ~4.6:1)
- Replaced 16 hardcoded color and shadow values with CSS custom property references
- Added `#theme-toggle` button styles for the new theme toggle

#### HTML ([`panel/index.php`](panel/index.php))

- Added inline synchronous FOUC-prevention script in `<head>` that reads localStorage and sets `data-theme` before first paint
- Added theme toggle button (`#theme-toggle`) in sidebar footer
- Added `theme.js` to script loading order (after `icons.js`, before `app.js`)

#### JavaScript ([`panel/js/theme.js`](panel/js/theme.js))

- Created new `theme.js` controller with three-state model: auto / light / dark
- Auto state follows OS `prefers-color-scheme` media query (no attribute)
- Light/dark states set `data-theme="light"` / `data-theme="dark"` on `<html>`
- Cycles through states on click: auto → light → dark → auto
- Persists preference to localStorage (`gestalt-theme` key)
- Updates button icon (Lucide monitor/sun/moon) and aria-label dynamically
- Syncs state to store via `store.set('theme', value)`
- Graceful degradation when localStorage is unavailable

#### Store ([`panel/js/store.js`](panel/js/store.js))

- Added `theme: 'auto'` to initial state

### Efficiency/DRY

#### Added

- **Global exception handler** ([`api/bootstrap.php`](api/bootstrap.php)) — Added `set_exception_handler()` that catches all uncaught exceptions and returns a consistent JSON error response, eliminating the need for individual try-catch blocks in every API endpoint.
- **Shared utility methods** ([`core/utils/string.php`](core/utils/string.php), [`core/utils/file.php`](core/utils/file.php)) — Added `Str::formatFileSize()` and `FileUtil::recursiveCopy()` as shared, typed static utility methods extracted from duplicated inline implementations.
- **PHPDoc blocks** — Added missing `@param`, `@return`, `@throws` annotations to public methods in [`core/entries/entry.php`](core/entries/entry.php), [`core/files/file.php`](core/files/file.php), [`core/utils/string.php`](core/utils/string.php), [`core/utils/html.php`](core/utils/html.php), and [`core/helpers/json.php`](core/helpers/json.php).
- **FileUtil class alias** ([`api/bootstrap.php`](api/bootstrap.php)) — Added `FileUtil` to the global class alias list for API endpoint usage.

#### Changed

- **Removed copy-pasted try-catch blocks** ([`api/*`](api/)) — Replaced the identical 6-line try-catch error-response pattern in all 28 API endpoint files with plain code that relies on the global exception handler in [`api/bootstrap.php`](api/bootstrap.php). Endpoints now `exit` on error or let exceptions propagate to the handler.
- **Replaced manual 405 checks** ([`api/*`](api/)) — Replaced all duplicated 3-line method-not-allowed checks with `JsonResponse::methodNotAllowed()` calls across ~20 state-changing API endpoints.
- **`JsonResponse` helper adoption** ([`api/*`](api/)) — All API endpoint files now use `JsonResponse::methodNotAllowed()` instead of raw `http_response_code(405); echo json_encode(...)` patterns.
- **Mixed type hint** ([`core/helpers/json.php`](core/helpers/json.php)) — Added `mixed` type hint to `JsonResponse::send(mixed $data, int $status = 200)`.
- **Boolean method renaming** ([`core/request.php`](core/request.php), [`core/content/field.php`](core/content/field.php)) — Renamed `Request::ajax()` → `Request::isAjax()`, `Request::wantsJson()` → `Request::isWantsJson()`, `Field::present()` → `Field::isPresent()` per boolean naming convention.
- **Removed redundant `use` statements** ([`api/pages/create.php`](api/pages/create.php), [`api/pages/update.php`](api/pages/update.php), [`api/pages/delete.php`](api/pages/delete.php), [`api/pages/index.php`](api/pages/index.php), [`api/pages/show.php`](api/pages/show.php), [`api/plugins/index.php`](api/plugins/index.php)) — Removed `use gestalt\*` imports that are already covered by bootstrap class aliases.
- **Removed redundant `Request::create()` call** ([`api/files/upload.php`](api/files/upload.php)) — Removed the second `$request = Request::create()` call on line 107; the single call on line 19 is used throughout.
- **Removed inline formatFileSize()** ([`api/files/index.php`](api/files/index.php), [`api/files/upload.php`](api/files/upload.php)) — Replaced duplicated `formatFileSize()` function definitions with calls to `Str::formatFileSize()`.
- **Removed inline _recursiveCopy()** ([`api/collections/duplicate.php`](api/collections/duplicate.php)) — Replaced inline `_recursiveCopy()` function with `FileUtil::recursiveCopy()`, a properly typed static method without underscore prefix.

### Naming

- **File naming** — Renamed files to kebab-case per convention: [`core/plugins/plugin_manager.php`](core/plugins/plugin_manager.php) → [`core/plugins/plugin-manager.php`](core/plugins/plugin-manager.php), [`core/entries/searchresults.php`](core/entries/searchresults.php) → [`core/entries/search-results.php`](core/entries/search-results.php), [`core/entries/entrylist.php`](core/entries/entrylist.php) → [`core/entries/entry-list.php`](core/entries/entry-list.php), [`core/entries/trashedentry.php`](core/entries/trashedentry.php) → [`core/entries/trashed-entry.php`](core/entries/trashed-entry.php), [`core/utils/arr.php`](core/utils/arr.php) → [`core/utils/array.php`](core/utils/array.php), [`core/utils/str.php`](core/utils/str.php) → [`core/utils/string.php`](core/utils/string.php). Updated all `require`/`include` references throughout the codebase.
- **HTTP header casing** ([`api/*`](api/)) — Fixed all `header('content-Type: Application/json')` to `header('Content-Type: application/json')` across all API endpoint files and core files (52+ occurrences). Fixed `header('cache-control:')` to `header('Cache-Control:')` in [`api/files/thumbnail.php`](api/files/thumbnail.php).
- **Underscore-prefixed variables** — Renamed `$_scriptDir` → `$scriptDir`, `$_cfg` → `$cfg` in [`index.php`](index.php); `$_scriptDir` → `$scriptDir` in [`api/bootstrap.php`](api/bootstrap.php); `$_requestUri` → `$requestUri`, `$_webPath` → `$webPath` in [`panel/index.php`](panel/index.php).
- **Namespace added** ([`core/events/bootstrap.php`](core/events/bootstrap.php)) — Added `namespace gestalt;` declaration and capitalized PHPDoc description.
- **PHPDoc and type hints** — Fixed all lowercase class names in `@return` tags and type hints across core files to use canonical `StudlyCaps` (`plugin` → `Plugin`, `page` → `Page`, `entry` → `Entry`, `collection` → `Collection`, `revision` → `Revision`, `plugin_manager` → `PluginManager`, `searchresults` → `SearchResults`, `trashedentry` → `TrashedEntry`).
- **Boolean variable prefix** ([`api/login.php`](api/login.php)) — Renamed `$success` to `$isAuthenticated` per boolean naming convention.
- **Comment capitalization** — Capitalized 30+ inline comments across `api/` files and the `// load events bootstrap...` comment in [`index.php`](index.php).
- **PHPDoc description** ([`core/helpers.php`](core/helpers.php)) — Capitalized "global helper functions" description.

### Security

#### Added

- **CSRF validation on plugin endpoints** ([`api/plugins/activate.php`](api/plugins/activate.php), [`api/plugins/deactivate.php`](api/plugins/deactivate.php), [`api/plugins/delete.php`](api/plugins/delete.php), [`api/plugins/settings.php`](api/plugins/settings.php)) — Added `Csrf::require()` to all plugin state-changing operations (activate, deactivate, delete, settings) to prevent cross-site request forgery attacks.
- **CSRF validation on update endpoint** ([`api/update/apply.php`](api/update/apply.php)) — Added `Csrf::require()` to the update apply endpoint, closing a CSRF vector on the update process.
- **Security headers in API responses** ([`api/bootstrap.php`](api/bootstrap.php)) — Added `Headers::security()` to set Content-Security-Policy, HSTS, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, and Permissions-Policy on all API responses.
- **Secure session initialization** ([`api/bootstrap.php`](api/bootstrap.php), [`panel/index.php`](panel/index.php)) — Replaced manual `session_start()` with `Auth::startSession()` to enforce secure cookie parameters (SameSite, secure flag, httponly) on all session cookies.
- **Hardened `Sanitizer::string()` and `Sanitizer::html()`** ([`core/security/sanitizer.php`](core/security/sanitizer.php)) — Added `strip_tags()` to `Sanitizer::string()` and proper `filter_var(FILTER_VALIDATE_URL)` validation with whitespace normalization to `Sanitizer::html()` to prevent stored XSS vectors.
- **`ENT_HTML5` flag on output encoding** ([`panel/index.php`](panel/index.php)) — Added `ENT_HTML5` flag to all 8 `htmlspecialchars()` calls in the panel entry point for proper HTML5 entity encoding compliance.
- **Auth failure logging** ([`core/security/auth.php`](core/security/auth.php)) — Added `Log::warning()` calls on failed login attempts and wrong password submissions for security monitoring.
- **Debug mode disabled by default** ([`site/config.php`](site/config.php)) — Set `'debug' => false` in the committed configuration to prevent internal error details from being exposed in production API responses.

#### Fixed

- **CSRF used-token validation** ([`core/security/csrf.php`](core/security/csrf.php)) — Fixed `hash_equals()` return value being discarded in the used-token detection loop; consumed/rotated tokens are now properly rejected, restoring single-use token security guarantees.

### Robustness

- **Atomic writes** ([`core/helpers.php`](core/helpers.php)) — Added `atomicFilePutContents()` helper that writes to a temp file, uses `flock()`, and atomically renames to prevent partial writes
- **Atomic writes** ([`core/entries/entry.php`](core/entries/entry.php), [`core/content/content.php`](core/content/content.php), [`core/entries/revision.php`](core/entries/revision.php), [`core/entries/trashedentry.php`](core/entries/trashedentry.php), [`core/cache/cache.php`](core/cache/cache.php), [`core/entries/collection.php`](core/entries/collection.php), [`api/files/upload.php`](api/files/upload.php)) — Replaced all `file_put_contents()` calls with `atomicFilePutContents()` for crash-safe file writes
- **File locking** ([`core/entries/entry.php`](core/entries/entry.php), [`core/content/content.php`](core/content/content.php), [`core/entries/revision.php`](core/entries/revision.php), [`core/entries/trashedentry.php`](core/entries/trashedentry.php), [`core/entries/collection.php`](core/entries/collection.php)) — Added `flock(LOCK_EX)` to all content read/write operations for concurrent write safety
- **Revision retention** ([`site/config.php`](site/config.php), [`core/entries/revision.php`](core/entries/revision.php)) — Added configurable `revisions.maxVersions` (default 50) with `pruneOldRevisions()` to auto-delete oldest revisions when limit exceeded
- **Trash retention** ([`site/config.php`](site/config.php), [`core/entries/trashedentry.php`](core/entries/trashedentry.php)) — Added configurable `trash.retentionDays` (default 30) with `pruneExpiredTrash()` to auto-delete expired trashed entries
- **Rate limiting** ([`api/entries/create.php`](api/entries/create.php), [`api/entries/update.php`](api/entries/update.php), [`api/entries/delete.php`](api/entries/delete.php), [`api/pages/create.php`](api/pages/create.php), [`api/pages/update.php`](api/pages/update.php), [`api/pages/delete.php`](api/pages/delete.php), [`api/files/upload.php`](api/files/upload.php), [`api/trash/restore.php`](api/trash/restore.php), [`api/trash/delete.php`](api/trash/delete.php)) — Added `RateLimiter::attempt()` to all write-heavy API endpoints, returning HTTP 429 when exceeded
- **Unchecked file reads** ([`core/entries/collection.php`](core/entries/collection.php), [`core/pages/page.php`](core/pages/page.php), [`core/entries/trashedentry.php`](core/entries/trashedentry.php), [`core/entries/revision.php`](core/entries/revision.php), [`core/cache/cache.php`](core/cache/cache.php), [`core/entries/entry.php`](core/entries/entry.php)) — Added explicit `=== false` checks on `file_get_contents()` and `json_decode()` with `RuntimeException` on failure
- **Backup before destructive operations** ([`core/entries/entry.php`](core/entries/entry.php), [`core/pages/page.php`](core/pages/page.php), [`core/entries/collection.php`](core/entries/collection.php)) — Added revision recording before entry/page deletion and prior-state capture before page overwrite; collection config backed up before deletion
- **mkdir() return checks** ([`core/cache/cache.php`](core/cache/cache.php), [`core/entries/revision.php`](core/entries/revision.php), [`core/entries/trashedentry.php`](core/entries/trashedentry.php), [`core/entries/collection.php`](core/entries/collection.php), [`core/content/content.php`](core/content/content.php), [`api/pages/create.php`](api/pages/create.php), [`api/files/upload.php`](api/files/upload.php)) — All `mkdir()` calls now check return values and throw or return failure on error
- **Locale-aware cache keys** ([`core/pages/site.php`](core/pages/site.php), [`core/entries/entry.php`](core/entries/entry.php), [`core/entries/collection.php`](core/entries/collection.php), [`core/router.php`](core/router.php)) — Added locale suffix to all cache keys using `$GLOBALS['locale']` or config language
- **mtime-based cache validation** ([`core/entries/entry.php`](core/entries/entry.php)) — Added file modification time check in `Entry::load()` cache validation, matching existing pattern in `Page::loadContent()`
- **HTTP 201 on creation** ([`api/entries/create.php`](api/entries/create.php), [`api/pages/create.php`](api/pages/create.php), [`api/collections/create.php`](api/collections/create.php)) — Changed success responses from HTTP 200 to HTTP 201 for resource creation
- **File return value safety** ([`core/files/file.php`](core/files/file.php)) — Added `=== false` checks on `mime_content_type()`, `filesize()`, and `filemtime()` with `RuntimeException` on failure
- **Error message consistency** ([`api/pages/create.php`](api/pages/create.php), [`api/pages/update.php`](api/pages/update.php), [`api/pages/delete.php`](api/pages/delete.php), [`api/entries/create.php`](api/entries/create.php), [`api/files/index.php`](api/files/index.php), [`api/login.php`](api/login.php), [`api/cache.php`](api/cache.php), [`api/search.php`](api/search.php), [`api/collections/delete.php`](api/collections/delete.php), [`api/collections/update.php`](api/collections/update.php), [`api/entries/duplicate.php`](api/entries/duplicate.php)) — Capitalized first letter of all error messages to standardize across API endpoints
- **Trash metadata integrity** ([`core/entries/trashedentry.php`](core/entries/trashedentry.php)) — Added content file existence check in `getAllTrashed()` to skip orphaned metadata entries
- **Delete return propagation** ([`core/entries/trashedentry.php`](core/entries/trashedentry.php), [`core/pages/page.php`](core/pages/page.php), [`core/entries/collection.php`](core/entries/collection.php)) — `permanentlyDelete()`, `delete()`, and `rmdirRecursive()` now track and return actual success status instead of hardcoded `true`
- **Revision save check** ([`core/entries/entry.php`](core/entries/entry.php), [`core/entries/revision.php`](core/entries/revision.php)) — `save()` now checks the return value of `recordRevision()` and `saveToFile()`, throwing `RuntimeException` on failure
- **Atomic write in pages** ([`api/pages/create.php`](api/pages/create.php)) — Replaced `file_put_contents()` with `atomicFilePutContents()` for `_fields.yml` blueprint creation

### Fixed

- **Panel** (`panel/js/icons.js`) — fixed "TypeError: children.map is not a function" error when rendering icons on #/files and #/collections routes; added proper Array.isArray() guards to ensure children is always treated as an array before calling .map()

### Added — Translation UX Improvements

#### Added (Panel)

- **Split-view translation editor** (`panel/js/components/entryEditor.js`, `panel/css/admin.css`) — Toggle side-by-side source and translation view with the "Split" button. Layout uses CSS Grid with sticky source panel. Responsive: stacks vertically below 900px.
- **Outdated translation detection** (`panel/js/app.js`, `panel/js/components/entryEditor.js`) — Locale tabs and translation matrix now show four states: outdated (⚠), translated (●), in-progress (◐), and missing (—). Outdated status comes from `is_outdated` flag in the API response. Warning styles use amber/orange color variables.
- **Translation matrix filter bar** (`panel/js/app.js`, `panel/css/admin.css`) — Filter rows by status: all, untranslated, outdated, or complete. Active filter highlighted with color-coded button. Row count displayed in German ("Einträge" / "gefunden").
- **Color-coded coverage bars** (`panel/js/app.js`, `panel/css/admin.css`) — Coverage progress bars now use green (≥66%), amber (33–65%), and red (<33%) fill colors based on completion percentage.

#### Added (API)

- **AI translation service** (`api/entries/ai-translate.php`, `core/translation/TranslationProvider.php`, `core/translation/TranslationService.php`) — Backend service for AI-powered translation of entry fields. Configurable provider (DeepL, OpenAI) via `translation.provider` and `translation.api_key` in `site/config.php`.
- **DeepL translation provider** (`core/translation/providers/DeepLProvider.php`) — DeepL API integration for neural machine translation. Supports auto-detection and target locale specification.
- **OpenAI translation provider** (`core/translation/providers/OpenAIProvider.php`) — OpenAI API integration for translation via GPT models. Falls back to DeepL if no OpenAI key is configured.

### Fixed

#### Fixed (Core)

- **RateLimiter 429 response window** ([`core/security/ratelimiter.php`](core/security/ratelimiter.php)) — `handleExceeded()` now reports the correct time window for write endpoints (previously always the read window).

### Maintenance

- **Removed stale `core/security/auth.php.bak`** — outdated backup of the auth module that shipped inside `core/security/`.
- **PHP 8.5 test deprecations resolved** — removed no-op `ReflectionProperty::setAccessible()` calls (deprecated since PHP 8.5) from `RequestTest` and `EventsTest`. Test suite is now deprecation-free: 967 tests, 0 deprecations.
- **Regression tests** — new coverage for `saveAs` data-loss protection, concurrent cache tag integrity (multi-process fork race test), DOM-fallback scheme neutralization, and cache tag merge/dedup behavior.

## [1.1.0] - 2026-05-31

### Typography & Colors

- **Martian Mono font** — Integrated a monospace font throughout the admin panel and frontend, including CSP configuration for external font sources.
- **Semantic color tokens** — Replaced hardcoded hex colors across frontend and backend with semantic CSS variables for status, roles, file types, and alerts.
- **Sidebar white theme** — Inverted the admin sidebar from dark to light, switching to a white background with black text and a black border separator.

### Bug Fixes

- **Blank panel screen** — Fixed a syntax error in the Store class that prevented the entire admin (both app and login screens) from rendering.
- **404 page parse error** — Fixed a PHP parse error caused by conflicting quote styles in an inline CSS declaration.
- **Cache write warning cascading to 500** — Suppressed a PHP warning from the cache layer that was being escalated to a 500 JSON error by the custom error handler.
- **Admin panel layout broken** — Fixed circular CSS variable references that caused zero margins, padding, and font-sizes throughout the admin interface.

### Branding

- **Product rename** — Renamed the product from "CMS" to "gestalt" throughout all source files, comments, and documentation.

### File Management

- **Drag-and-drop upload** — Added a drop zone for multiple file uploads with visual drag feedback and per-file progress indicators.
- **Modal file picker** — Replaced navigation-based file browsing with a modal overlay that preserves editing context.
- **File rename** — Added inline rename with validation via a new API endpoint.
- **Bulk file operations** — Added checkbox selection with delete and copy URLs via a floating action bar.
- **Thumbnail generation** — Automatic image thumbnail creation via GD library, cached alongside originals and served through a dedicated endpoint.
- **Enhanced file browser** — Card-based grid with thumbnails, file type detection, real-time search, copy URL, and clickable image preview lightbox.

### Collection Management

- **Enhanced collection cards** — Cards now display entry counts, last modified dates, template names, and field count indicators.
- **Collection create wizard** — Multi-step modal for creating new collections with field configuration and review.
- **Collection duplication** — New API and UI for duplicating entire collections with recursive directory cloning.
- **Collection settings editor** — Modal for editing collection metadata including name, title, and templates.
- **Collection delete** — Delete button with confirmation dialog and toast feedback.

### Content Architecture

- **Blueprint schema system** — New structured field definitions (15 field types) with validation, dynamic form generation, and backend compatibility for legacy collections.
- **Visual blueprint editor** — SPA-based editor with drag-and-drop field reordering, categorized field type selector, configuration panel, form preview, and preset templates (Blog Post, Portfolio Item, Team Member, Product, Event).
- **Entry management** — Entry preview in frontend, table sort controls (by date, title, status, modified), and structure field editor for nested blocks.
- **Mobile responsive design** — Breakpoint-based layout adjustments including icon-only sidebar, card-layout tables, and touch-friendly targets.

### Infrastructure Fixes

- **Error feedback** — Store now returns actual error messages from API instead of null.
- **File write failure detection** — API endpoints now detect disk write failures and return proper 500 errors.
- **Session cookie path** — Fixed inconsistency for subdirectory deployments.
- **Data corruption** — Fixed premature HTML escaping that corrupted markdown file content.

## [1.0.0] - 2026-05-29

### Security Hardening

- **XSS prevention** — Blocked dangerous URL schemes in markdown parser; escaped user content in link/image output.
- **Insecure deserialization** — Replaced PHP serialization with JSON-based cache storage.
- **Variable injection** — Replaced unsafe `extract()` with explicit key validation in the template renderer.
- **Path traversal protection** — Added input validation for directory parameters and filenames across the files API.
- **YAML injection** — Added escaping to prevent arbitrary key injection in the collections API.
- **CSRF coverage** — Added validation to logout and all state-changing API endpoints.
- **Rate limiter** — Replaced non-functional in-memory implementation with file-based persistence using atomic writes.
- **Security headers** — Added Content-Security-Policy and HSTS; removed deprecated X-XSS-Protection.
- **Role-based access** — Added admin-only endpoint validation with HTTP 403 responses.
- **Session security** — Enforced idle timeout, absolute limit, SameSite cookies, and fixation prevention.
- **Login monitoring** — Failed login attempts logged for security monitoring.

### Architecture & API Improvements

- **Cache integrity** — Added mtime-based cache invalidation so cached data is invalidated when source files change.
- **Site reconstruction** — Fixed page hierarchy recovery from directory structure during cache restoration.
- **Deterministic output** — Added consistent field sorting before file writes.
- **Zero-value handling** — Fixed sanitizer to correctly preserve zero values.
- **Dynamic method safety** — Whitelisted log level parameters to prevent arbitrary method calls.
- **Error message exposure** — API endpoints now return generic messages to clients; full details logged server-side only when debugging is enabled.
- **Event dispatching** — All API endpoints now dispatch events for content operations and authentication.
- **Cache invalidation** — Added to all mutation endpoints for pages, entries, and collections.
- **International character support** — Alphanumeric sanitizer now uses Unicode-aware regex.
- **New utilities** — Cache singleton factory, rate limiter cleanup, site cache clearing.

### Initial Release

- **Content management** — Entry/collection system with file-based storage, CRUD API, pagination, filterable and sortable retrieval.
- **Caching & logging** — File-based cache with configurable TTL; logging with 5 severity levels and monthly rotation.
- **Event system** — Pub/sub dispatcher with priority-based listeners and history tracking.
- **Application container** — Central dependency container with environment detection and dot-notation configuration.
- **Security infrastructure** — Input sanitizer, rate limiter, security headers, CSRF protection, session timeout enforcement.
- **Frontend** — Collection and entry routing with example templates.
- **Design system** — Strict spacing scale and typography tokens for a unified aesthetic.
