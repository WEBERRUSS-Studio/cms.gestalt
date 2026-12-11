# cms.gestalt — measured performance

> **Recorded:** 2026-12-11, tree `9a436581`, Linux 7.3.7-300.fc45.x86_64 (x86_64),
> PHP 8.5.13 CLI, opcache enabled. Numbers are machine-dependent; the method and
> the tripwire bounds travel with them, the absolute values do not.

The project's voice says latency, not speed. This page puts numbers behind it —
one named command reproduces every number below, and the environment travels
with each.

## Reproduce

```bash
php bin/perf-report.php                  # full report (in-process + own server)
php bin/perf-report.php --base-url=URL   # HTTP section against a running server
php bin/perf-report.php --runs=7         # median of N (default 5)
php bin/perf-report.php --json           # machine-readable output
```

The command needs no server of its own: the HTTP section starts a `php -S`
instance on a free port, seeds the site config when the install has none (and
removes it again on exit), and cleans up. With `--base-url` it measures a
running server instead — typically the dev host's Apache — where the runtime
cache is not flushable from here, so the cold leg is reported as not measurable
rather than invented.

## Method

Two sections, one fixture:

- **Fixture.** N = 300 collection entries, 300 page directories, 240 revision
  files (30 entries × 8 revisions — some entries edited, most not). Generated at
  runtime into an isolated scratch tree (`tests/Support/ScaleFixture.php`), the
  same generation the scale tripwire uses — the published numbers and the
  enforced bounds are measured over the same shape, with the same calls.
- **In-process paths** — the tripwire's protocol verbatim: median of N runs per
  path; a cold path flushes the runtime cache inside every timed run; warm paths
  are warmed outside the timed region. Each path reports against the tripwire's
  own bound (`ScaleTripwireTest`): a published median over a bound is a finding,
  printed as such.
- **HTTP paths** — the anonymous front render (`/`, fresh install) and the panel
  document (`/panel/`), cold (cache flushed between runs) and warm, through a
  real HTTP server. The panel number is the server-side document; static assets
  are the web server's leg and are not measured here.

A non-2xx answer is a broken measurement, never a number: every timed request
asserts its status.

## Recorded run — 2026-12-11, median of 5

### In-process (N = 300)

| Path | Median (ms) | Tripwire bound | Headroom |
| --- | --- | --- | --- |
| Page-list scan (uncached) | 1.55 | 8 | 5.2× |
| Page-list (cached) | 1.47 | 2 | 1.4× |
| Page render (cached list) | 0.63 | 4 | 6.3× |
| Search (cold: scan + parse) | 105.86 | 400 | 3.8× |
| Search (warm: cached + score) | 7.56 | 35 | 4.6× |
| Entry list (cold) | 101.02 | 400 | 4.0× |
| Entry list (warm) | 4.55 | 25 | 5.5× |
| Revision history (30 × 8) | 2.48 | 15 | 6.1× |

### HTTP (php -S, loopback)

| Path | Cold (ms) | Warm (ms) |
| --- | --- | --- |
| Anonymous page render (`/`, fresh install) | 3.5 | 3.2 |
| Panel document (`/panel/`) | 3.3 (first load) | 1.2 |

### HTTP — second environment: the dev host's Apache

The same command against the dev host's Apache (`--base-url`, serving the main
checkout, real content tree, cache state server-managed — median of 5):

| Path | Cold (ms) | Warm (ms) |
| --- | --- | --- |
| Anonymous page render (`/`) | n/a (remote cache not flushable) | 5.2 |
| Panel document (`/panel/`) | 4.1 (first load) | 2.4 |

The two HTTP environments disagree — Apache serving a real content tree is
slower than loopback `php -S` on a fresh install — and that is the point of
naming the environment with every number: both travel, neither is quoted
without its server.

## What this is, and what it is not

- **The claim:** on this machine, at N = 300, an anonymous page render completes
  in single-digit milliseconds; the three O(n) paths (page list, search, entry
  list) stay in the low hundreds at worst, and the cache pays for itself on
  every path that has a cached leg.
- **The gate:** the tripwire bounds are the regression thresholds. CI re-checks
  them on every run (`tests/core/ScaleTripwireTest.php`); a failing bound is the
  trigger to reopen the database-hook promise, never a number to nudge. This
  page publishes the claim; CI enforces it.
- **Not a shootout:** there is no comparison against other systems, and none is
  implied. The numbers describe this system under this method.
- **Machine-dependent:** the absolute values above belong to the recorded
  environment. Re-run the command on your machine and quote your own numbers —
  with your environment attached, as this page does.