# Operator Runbook

This runbook is how a person — you — runs, updates, backs up, and hands over a
cms.gestalt installation. It is written for an operator with shell access and
no insider knowledge: every command below exists in the shipped source, and
the product is designed so the operator role is transferable. Taking the role
over needs no one's permission, and leaving it is a mechanism, not a
negotiation.

For the architecture behind these surfaces — the pillars, the content provider
contract, the managed-mode gates — read the [Developer Guide](developer-guide.md).
This runbook is the procedural layer; the guide is the explanatory one.

## Prerequisites

- **Shell access** to the host, as a user who can read and write the
  installation directory.
- **PHP 8.3 or newer** — the floor; CI holds 8.3 and 8.4. Check with `php -v`.
- **The `zip` extension** for the signed-channel update path — `update:apply`
  unpacks the release package with it; the git-deploy path does not need it.
  `doctor` reports its absence (a NOTE, or a WARN when `update.enabled` is on).
- **The shipped server configs.** The webserver denies `.backups/`, `site/`
  and the other state directories at the server level; those deny rules are
  part of what `doctor` checks.
- **Writable directories.** `content/`, `uploads/`, `site/`, `.backups/`,
  `.cache/` and `.logs/` must be writable by the PHP user — `doctor` reports
  each one by name, and the two whose loss is quiet (`site/`, `.logs/`) name
  the consequence: settings and the managed flag stop writing, the product log
  falls back to `error_log`. **The curl extension** is checked too: without it
  the webhooks dispatcher fatals on the first dispatch (an inactive webhooks
  extension downgrades that to a warning).
- **The CLI.** Every command below runs as `php cli/gestalt <command>` from
  the installation root.

## Check health before you act

```
php cli/gestalt doctor                   # PHP floor, extensions, writable dirs, site config, deny rules
php cli/gestalt doctor --expect-managed  # the same, failing loudly if managed mode is off when you expect it on
php cli/gestalt doctor --json            # the same checks, one parseable document — the health door for cron
php cli/gestalt managed:status           # on/off, the flag path, an effect summary
php cli/gestalt managed:status --json    # the same shape, for automation
```

`doctor` is the preflight: it names what is wrong before you act on it.
`--expect-managed` is for the operator who expects the mode on and wants a
loud, named failure when it is not — the expectation is yours, not a marker
the install keeps. `--json` is the health story for monitoring: cron runs it,
the verdict is `ok`, the named lines ride along (the posture decided in OPR-07:
no separate unauthenticated `/health` endpoint — a new public door would need
its own review, and doctor already answers every question it would ask).

## Proxy posture (rate-limit buckets)

If PHP sits behind a reverse proxy you operate — a TLS-terminating hop, a
container network hop — the client address every rate limiter uses comes from
`X-Forwarded-For`, believed only from peers listed in `site/config.php`:

```php
'security' => [
    'trusted_proxies' => ['<the address or CIDR your proxy speaks from>'],
],
```

- **Empty (the default):** the header is never believed. Behind a proxy that
  means every visitor shares ONE login bucket — the first five failed attempts
  anywhere lock the panel login out for everyone. `php cli/gestalt doctor`
  warns (it does not fail) when the list is empty, because behind a direct
  Apache an empty list is exactly right.
- **Set correctly:** each client address gets its own bucket; doctor answers
  silently.
- **Too wide (a public network):** any client can send the header and pick its
  own bucket — attribution becomes spoofable. Only addresses you operate
  belong here; the chain is read right to left, skipping the declared hops.

The consequence in both directions is measured: per-address buckets behind a
declared proxy, and the shared-bucket lockout with the list empty
(`tests/core/cli/DoctorCommandTest.php`, `tests/core/ClientIpTest.php`).

## Managed mode

Managed mode is the installation-level promise: **the panel cannot change the
installation's structure.** The switch is a file — `site/managed.php` — whose
existence is the mode. Only the CLI writes it; the panel has no write path to
it, and the site config never carries the flag: one door, one flag. See
[Decision 0060](../.agents/decisions/0060-managed-mode-is-installation-level-the-operator-is-a-channel.md).

```
php cli/gestalt managed:on      # write the flag (atomic temp + rename)
php cli/gestalt managed:off     # remove the flag
php cli/gestalt managed:status  # on/off, flag path, effect summary
```

### The honest promise — and its non-promise

Managed mode is an **accident guard, not a sandbox.** An operator with
filesystem access can change anything: that access is full authority by
definition, and the mode does not pretend otherwise. What it guards against is
the panel door — every admin session, including `admin` — from changing
structure by accident or by habit. **The admin role is not a boundary in
managed mode.** (Decision 0060.)

## The lifecycle

Structural acts, from the terminal. The panel refuses them on a managed
install (Decision 0060), so these are the operator's door:

```
php cli/gestalt blueprint:show --collection=NAME      # the stored fields, as a bare map (--page=SLUG too)
php cli/gestalt blueprint:validate --file=JSON --collection=NAME   # the panel's rules + orphan report — no write
php cli/gestalt blueprint:set --file=JSON --collection=NAME [--dry-run]
php cli/gestalt collection:config --collection=NAME   # show / write _config.yml (--file=<json> / --set=<json>) [--dry-run]
php cli/gestalt collection:delete --name=NAME         # archives to .backups/ first [--yes]
php cli/gestalt make:collection --name=NAME [--title=] [--fields=]
php cli/gestalt make:entry COLLECTION --title=...
```

`blueprint:validate` and `blueprint:set` carry the panel's own rules — the CLI
is never the weakest write path. Both need a scope — exactly one of `--page=SLUG`
or `--collection=NAME`. One file shape to know: `blueprint:show` prints the bare
fields map, while the file `validate` and `set` read must carry that map under a
top-level `fields` object. `blueprint:set` writes a backup to
`.backups/blueprints/` before the write and logs the act; `--dry-run` plans
without writing. `collection:delete` asks for the name to be retyped unless
`--yes`, so a pipe gets a refusal that points at the flag, never a hang.

Extensions are managed from the same terminal door (Decision
[0059](../.agents/decisions/0059-extensions-are-managed-from-the-terminal.md)):

```
php cli/gestalt ext:list             # installed extensions (--json for the agent shape)
php cli/gestalt ext:diff DIR-A DIR-B # compare two installations' extensions (exit 1 on drift)
php cli/gestalt ext:install ZIP|DIR  # install from a ZIP or an in-place directory
php cli/gestalt ext:activate SLUG    # activate
php cli/gestalt ext:deactivate SLUG  # deactivate
php cli/gestalt ext:remove SLUG      # remove
```

## Generated deployment artifact

From a clean source checkout, build the ZIP and the generated installation tree
from the same validated stage:

```
bash bin/build-release.sh --deployment-dir
```

The ZIP is written to `dist/`; the complete installation payload is written to
`dist/public/`. `dist/` is gitignored build output: do not edit or commit it.
`--deployment-dir` without a value uses `dist/public/`; an explicit `DIR` can
still be supplied. Without the option, `bash bin/build-release.sh [output-dir]`
still produces only the ZIP. The deployment directory must be a descendant of
`dist/`; an existing generated tree is replaced only after the new tree has been
staged.

For a **new installation**, extract `dist/public/` into the intended webroot and
configure the shipped Apache or nginx rules. For an **existing installation**,
never extract the whole artifact over it or use an unrestricted `rsync --delete`.
Deploy only approved release/code paths and preserve `content/`, `uploads/`,
site configuration, managed/trust flags, extension runtime state, tokens,
caches, logs, and backups. A ZIP upload alone is not an existing-installation
update mechanism.

Back up first, verify on staging, and run the frontend/panel/API smoke checks
plus `bin/check-public-paths.sh` on a real Apache or nginx server. Keep the
previous artifact for rollback; rollback restores code without deleting live
content. Site-specific overlays and intentional content migrations are separate
operations.

## Update

Managed mode gates the mutating update endpoints: the panel's update door
returns 403 on a managed install, by design. You update through one of two
paths, and **neither reopens the panel.** For `0.1.0` the day-one path is
**git-deploy** (below): the signed channel debuts with its trust anchor, its
first signed artifact and its operator drill (Decision
[0072](../.agents/decisions/0072-the-010-update-story-git-deploy-primary-channel-promised.md)).

**The signed channel** — for a non-git install with a reachable, trusted
release channel:

```
php cli/gestalt update:status         # version, update switch, blocked reason, backups
php cli/gestalt update:check          # is a newer version reachable?
php cli/gestalt update:apply VERSION  # backup → swap → run core migrations
php cli/gestalt update:rollback       # restore the latest backup
```

Two switches are yours. `update.enabled` (in `site/config.php`) is the
self-update switch — `update:apply` refuses while it is off, and says so. A
**git checkout blocks self-update**: on a git install `update:apply` reports
the checkout and points at git (below). The signed channel's trust anchor is
the union you own — the code pin plus `site/update-trust.php` (Decision
[0064](../.agents/decisions/0064-update-trust-anchor-is-operator-owned.md)):

```
php cli/gestalt update-trust:list                    # the operator anchor's contents
php cli/gestalt update-trust:add KEY_ID BASE64-PUB   # pin an additional key (validated, backed up, logged)
php cli/gestalt update-trust:remove KEY_ID           # retire an operator-pinned key
```

The CLI is the only writer of the anchor file; the panel has no path to it.
Adding a key whose id the code also pins with different material is refused —
a collision fails closed, it never silently overrides the official pin.

**Key custody and loss.** The release signing key pair is generated with
`bin/generate-update-keys.php`; its secret half lives ONLY as a CI secret of
the product repository and as one offline copy (password manager plus a
second medium) — never in the repository, the webroot or an artifact. The
public half is pinned in `core/version.php` (`CMS_UPDATE_TRUSTED_KEYS`) and
optionally added per installation with `update-trust:add`. **If the secret is
lost, no release signed with it can ever be verified again** — existing
installations keep running, but the channel dies with that key id and every
installation must pin a new key (a fresh pair, a new `ws-YYYY-NN` id) before
the next release is published. Rotation honours the overlap rule: pin the
incoming key **before** a release signed with it arrives; retire the outgoing
one only after the overlap closes. An installation cannot learn a new key
from the very host it verifies against.

**The git-deploy path** — the vendor-free fallback; no platform, no studio
key, no signed channel:

```
php cli/gestalt backup /path/to/backup-target  # back up first — the mode flag and trust file ride along
git pull                                       # your git remote; the public repo is the vendor-free source
php cli/gestalt migrate:run                    # the migration door: converges content/.migrations.json to the pulled tree
# 4. restart the PHP process pool (an FPM reload or a service restart — your service manager)
# 5. flush discovery after the file swap and migration, before smoke
php cli/gestalt clear:cache
# 6. smoke: the site renders, the panel loads, update:status reports the new version and no pending migrations
```

**Migrations are the load-bearing detail.** A core migration is a file in
`core/migrations/`; the applier runs every pending migration in the version
gap after the swap, and the git path runs the same `Migrator` through
`migrate:run` after the pull. The git door converges the
record to the tree: every migration whose target sits at-or-below the
installed version and which the record never ran, oldest first — idempotence
is the convention that makes re-runs safe, and a failed migration stays
unrecorded so the retry is honest. `update:status` names the pending ids
before the act; `doctor` fails an install whose record lags its tree. The
debt is visible, never silent.

**The restart is the deploy's opcode half.** `git pull`
swaps PHP files; whether the *running* code changes depends on the opcode
cache. With `opcache.validate_timestamps=0` — a common production hardening
— the old opcode is served until the pool restarts, and the deploy is
invisible: the operator believes it landed while the old version runs. The
restart step above is the discipline that closes the window under any
posture. `doctor` names the posture it can measure (the CLI's ini — the
web SAPI's may differ): a WARN when revalidation is off or opcache is
disabled, never a FAIL — the setting is a choice, and the gate's job is
visibility. No web door clears the opcode cache: an unauthenticated reset is
a cache-storm door, and a CLI reset would clear a cache the serving pool
does not share.

**Reversing a git-deploy** — the way back is written, not improvised
(UPDATE-04). The previous tree is one commit away; the legs, in order. Do not reset unless the
checkout is clean and the fresh archive verification succeeds:

```
git status --short    # must be empty — commit or stash local changes first
php cli/gestalt backup /path/to/pre-reversal-backup
php cli/gestalt restore --archive=/path/to/pre-reversal-backup/daily/gestalt-YYYY-MM-DD.tar.gz  # verify only
git log --oneline -5        # or git reflog — name the pre-pull commit
git reset --hard <pre-pull-commit>
# restart the PHP process pool — the reversal is a file swap like the deploy:
# with validate_timestamps=0 the old code stays served until the pool turns
php cli/gestalt clear:cache # flush discovery after the reversed file swap
php cli/gestalt update:status   # smoke reversed: the OLD version, no pending migrations
```

The content half is a named fork, not a silent default: `git reset` moves
code only — `content/.migrations.json` and whatever a migration in the
window changed in content stay forward; the record speaks forward only and
no door lowers it. A window that carried no content mutation needs nothing
further (the extra record entries are inert against the older tree). A
window that migrated content, the fork is the operator's: restore the
pre-reversal backup's content half, or accept the forward-migrated state on the
older code — never a silent default. The smoke line re-walks as it opened:
site renders, panel loads, `doctor` green, `update:status` names the old
version.

## Backup and restore

`php cli/gestalt backup <target-dir>` runs `bin/backup.sh`: it tars
`content/`, `uploads/`, `site/config.php` and the live state that version
control deliberately does not carry — **including the managed-mode flag
(`site/managed.php`) and the operator trust file (`site/update-trust.php`)**.
A backup that dropped the flag would restore a managed install **unmanaged**,
which is why the flag rides along (Decision 0064).

```
php cli/gestalt backup /path/to/backup-target                                   # create an archive (daily/weekly rotation)
php cli/gestalt restore --archive=/path/to/backup-target/daily/gestalt-YYYY-MM-DD.tar.gz   # verify only
php cli/gestalt restore --archive=/path/to/backup-target/daily/gestalt-YYYY-MM-DD.tar.gz --yes [--into=DIR]  # extract
```

`restore` verifies the archive by default and extracts only with `--yes`. The
archive lives under the target's rotation directory — `daily/` (or `weekly/`) —
that is where `backup` just wrote it. `--into=DIR` extracts into a directory
that **already exists**: create the scratch target first.
**Test your restore.** A backup you have never restored is a hope, not a plan.

### The `.backups/` directory

Every `blueprint:set`, `collection:config` write and `collection:delete`
leaves its previous file under `.backups/`. Nothing prunes it automatically.
The directory is denied at the web level, so pruning is safe —
`bin/backup.sh`'s rotation covers the archive target, not this directory.
Prune by cron or by hand when it grows: list the candidates, review them, then
remove what you confirm.

```
find .backups -type f -mtime +30     # candidates older than 30 days — review, then remove
```

## Scheduled publishing (the cron leg)

An entry with `status: scheduled` and a `publish_at` datetime publishes
itself — but only when cron runs it. Nothing in the CMS keeps a clock;
if this line never runs, scheduled entries simply stay scheduled (Decision 0075).

```
# publish scheduled entries whose publish_at has passed (every 15 minutes):
*/15 * * * * cd /var/www/gestalt && php cli/gestalt publish:scheduled
```

The flip rides the normal save path — one revision, cache invalidation,
the `entry.updated` hook (so webhooks hear it), and one log line per entry.
The wall time is stored as written; `site.timezone` in the site config pins
the timezone "passed" is decided in, otherwise the PHP default stands. Use an
ISO datetime such as `YYYY-MM-DDTHH:MM`. An empty value leaves the entry
waiting; an unparseable publish_at value cannot fire. The cron command logs
the unreadable value, and `php cli/gestalt doctor` fails the scheduled leg
with the entry name and raw value instead of leaving it green silently.

```
php cli/gestalt publish:scheduled --dry-run   # name what WOULD publish, write nothing
```

The leg watches itself (OPR-08):

- **Exit codes are worth trusting.** `0` is green (nothing due, or every due
  entry fired), `1` is partial (some published, some failed, or unparseable
  scheduled dates), `2` means every due entry failed — dead, not flaky. A
  malformed `publish_at` is named and never counted as an empty/undated value.
  Cron monitoring that reads exit codes sees the truth.
- **A heartbeat records every non-dry run:** `.logs/publish-scheduled-status.json`
  (the backup status file's neighbour and pattern) — last run, due/fired/failed/
  undated/malformed counts and a non-green status when malformed values remain.
  It is written even when the run failed: the record of the act, not of its success.
- **`doctor` knows the leg.** Any entry still `scheduled` more than one hour
  past its `publish_at` reddens the preflight, naming the entries and reading
  the heartbeat: never-written says the cron line has never run, stale says
  it stopped. Stored values are quoted with control characters escaped so one
  entry cannot forge another console line; the stored value is not rewritten.
  Tune the hour only as a decision.
- **One leg at a time:** the run holds an exclusive lock on the heartbeat
  file; an overlapping cron reports the no-op and leaves green.

## Logs and health

Two channels, and after this row they agree on where to look:

| Channel | Writes | What lands there |
| --- | --- | --- |
| **Product log** `.logs/YYYY-MM.log` | `gestalt\Log` and the fatal-path companions | Ordinary app logs per `log.level`; plus — ALWAYS, whatever the level says — the alarm companions: uncaught throwables, PHP warnings, event-listener failures, the rate-limit alarm (Decision 0068's signal), handled throwables, fatals |
| **Server error log** (whatever `error_log()` reaches: Apache's error log, PHP's `error_log` ini) | PHP itself and the same companions' raw copies | The same lines, unbounded and unformatted — the raw copy |

The decision (OPR-07): a 500 used to leave the product's own log directory
holding nothing — the operator grepped the wrong file. Fatal paths now write
BOTH: the product log's alarm channel (bounded — truncated at 400 chars, no
context, no bodies) and the server log's raw copy. `log.level` in
`site/config.php` is a knob for ordinary calls only; it never silences an
alarm.

Retention: doctor names the oldest monthly log and its age (WARN past 30
days — the house refuses silent growth; removal stays a review act):

```
find .logs -name '*.log' -mtime +30     # candidates older than 30 days — review, then remove
```

Volume is a separate WARN arm: when the total size of the monthly `.log`
files exceeds `doctor.log_warn_mb` (default **100 MiB**), `php cli/gestalt
doctor` names the total and the largest file with its size. This is an ops
warning, not a failed deployment; review the files and remove them as above.
The threshold is configured in MiB in the [`doctor` example](../site/config.example.php).

The MCP audit file (`content/mcp_audit.jsonl`, when the MCP extension is
active) carries its own retention door: the configured posture
(`audit_retention_days` / `audit_retention_max` in
`extensions/mcp/config.json`, machine-local override in
`extensions/mcp/runtime/config.json`) applied by
`php cli/gestalt mcp:audit-prune` — an explicit operator act that filters
the otherwise append-only file. The activity feed is derived (revisions,
trash, page times) and has no retention door of its own. The full
boundary — what the product does, what the operator owes — is written in
[data-protection.md](data-protection.md).

Health for monitoring: `php cli/gestalt doctor --json` — one parseable
document (`ok` + the named checks), including the age of the backup's last
report (`.logs/backup-status.json`). No separate `/health` endpoint exists by
decision: a new unauthenticated public door would need its own review, and
doctor answers every question it would ask.

## Recovery

- **Operator unreachable, structure frozen:** that is the mode working. The
  one action is `managed:off` from the CLI.
- **CLI unreachable:** the flag is a file — `site/managed.php`. Removing it
  turns the mode off; the panel and API return to their unmanaged gates on the
  next request, because the flag is read per request and never cached.
- **A structure act was refused:** the 403 names managed mode. The refused act
  spends no user's rate-limit bucket — the gate sits before it.

## Exit

Leaving is a mechanism. The export commands pack the installation so it can be
carried elsewhere or frozen for the public:

```
php cli/gestalt export:manifest --out=DIR                             # the exit manifest of the live installation
php cli/gestalt export:source [--out=FILE.zip] [--max-mb=N]           # the source master bundle
php cli/gestalt export:static --out=DIR [--profile=public] [--force]  # the public static freeze
php cli/gestalt export:verify --dir=DIR [--live]                      # prove an export matches its manifest
```

The source bundle **excludes** the managed-mode flag on purpose: the exited
install belongs to whoever takes it. Backup includes the flag; the bundle
excludes it — both by decision.

## Handover checklist

Taking the role over — from a previous operator, between operators, or to a
customer-side operator. Work top to bottom; each line is a state to confirm,
not a value to copy. Placeholders in this runbook are never your real
hostnames, paths, or secrets.

- [ ] **Server and shell access** confirmed for the new operator, on the host
      that runs the installation.
- [ ] **Secrets rotated.** The new operator's access does not inherit the
      previous one's: change every admin password (panel **Users**, or
      `cli/gestalt create:admin`), revoke and reissue API tokens, and review
      webhook secrets. The product is flat-file — there is no `.env` and no
      database to rotate; the secret material lives in the site
      configuration and the token store.
- [ ] **`site/config.php` and admin users reviewed.** Confirm the config is
      the install's own, not a development leftover. List the admin users;
      remove anyone who should not hold the role, and create the new
      operator's account with `create:admin` (it takes `--user=`, `--password=`
      and `--role=admin`).
- [ ] **A backup exists and restores.** `php cli/gestalt backup <target>`,
      then `restore --archive=…` (verify) and, on a scratch target if you can,
      `--yes` (extract). The archive carries the mode flag and the trust file.
- [ ] **The update path is known and trusted.** If the install is a git
      checkout, the git-deploy path above is the route. If it uses the signed
      channel, confirm `update.enabled` and that the trust anchor
      (`site/update-trust.php`, Decision 0064) is the new operator's to own.
- [ ] **Extension states reviewed.** `php cli/gestalt ext:list` — confirm every
      installed extension is accounted for and wanted.
- [ ] **Data-protection posture reviewed.** The product names its surface —
      one shared session cookie, the derived activity feed, the MCP audit
      file and its retention act (`mcp:audit-prune`); the legal layer is
      the operator's. The boundary is written in
      [data-protection.md](data-protection.md) — confirm the notices and
      the privacy statement the law that reaches this install requires.
- [ ] **Domains and TLS reviewed.** Confirm the installation's domain(s) and
      their certificates are the new operator's to manage; renew or reissue as
      needed.
- [ ] **The `managed:off` decision made.** Does the new operator want managed
      mode on (the panel frozen from structure) or off? `managed:on` /
      `managed:off` — the choice is theirs, and it is reversible.
- [ ] **Health is green.** `php cli/gestalt doctor` — and
      `doctor --expect-managed` if the mode is expected on — reports clean.
- [ ] **Optional: an exit bundle as a sanity snapshot.**
      `php cli/gestalt export:source` — a snapshot that proves the install can
      be carried out, taken before the handover completes.

When every line is confirmed, the role has changed hands. Nothing above needed
a previous operator's permission, and nothing in it is a lock: the new operator
can take the installation further, or walk away from it, on their own terms.
