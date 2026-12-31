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

## Recorded run — 2026-12-14 (QUALITY-68: the tripwire bounds re-derived)

Two environments, one day: the dev host (this checkout, tree `11388df5`,
PHP 8.5.13 CLI, median of 5) and the enforcing machine — the GitHub-hosted CI
runner — sampled with five separate CI runs of the same command
(`bin/perf-report.php --json`, one run per push to the sampling branch). The
bounds in `ScaleTripwireTest` are derived from the runner column: each is
the two-significant-figure value at or above **the greater of 2.5× the median
of the runner runs, or the median plus a 2.0 ms absolute noise floor**. The
first re-derivation used 2× the median; post-merge runs (issue #380's CI)
reddened bounds on a slow runner — search-warm to 16.4 ms (~2.2× healthy),
then page-render to 1.24 ms on a rerun. The fastest path is the noisiest (a
shared runner's fixed scheduling noise dominates at 0.48 ms, invisible at
160 ms), so no single factor covers every path: the 2.5× factor carries the
slower paths, the 2.0 ms floor carries page-render (its bound is 0.48 + 2.0 =
2.5). Regression sensitivity is what the rule leaves (>2.5× slower paths, >5×
the fastest) — the scale this tripwire was built for. The rule travels in the
test's header.

Enforcement is the uninstrumented PHPUnit job only: the whole tripwire file
skips under coverage instrumentation, because PCOV per-call overhead is
measurement noise in both directions — it collapsed the cached/uncached ratio
(1.9× vs 3.3×) and inflated search-warm to 24.7 ms against the 19 ms bound
(PR #386's Coverage job). A bound that reddens under instrumentation gates
nothing.

### In-process (N = 300) — dev host vs CI runner

| Path | Dev host median (ms) | Runner median of 5 (ms) | Runner max (ms) | Tripwire bound |
| --- | --- | --- | --- | --- |
| Page-list scan (uncached) | 1.43 | 1.63 | 3.21 | 4.1 (Q68 3.5) |
| Page-list (cached) | 1.09 | 1.45 | 1.82 | 3.7 (Q68 3.0) |
| Page render (cached list) | 0.45 | 0.48 | 0.77 | 2.5 (Q68 1.0) |
| Search (cold: scan + parse) | 87.0 | 160.7 | 184.2 | 410 (Q68 330) |
| Search (warm: cached + score) | 7.97 | 7.51 | 10.7 | 19 (Q68 16) |
| Entry list (cold) | 84.5 | 159.0 | 189.3 | 400 (Q68 320) |
| Entry list (warm) | 6.27 | 5.70 | 7.95 | 15 (Q68 12) |
| Revision history (30 × 8) | 2.55 | 2.49 | 3.47 | 6.3 (Q68 5.0) |

### HTTP (php -S, loopback) — dev host, same day

| Path | Cold (ms) | Warm (ms) |
| --- | --- | --- |
| Anonymous page render (`/`, fresh install) | 4.0 | 3.4 |
| Panel document (`/panel/`) | 3.5 (first load) | 1.5 |

Notes the tables carry. The runner is slower on the cold paths (its filesystem
and the fixture generation). And the noise floor is real and path-dependent:
post-merge runs (issue #380's CI) reddened search-warm at 16.4 ms (~2.2× the
healthy 7.51 ms) and, on a rerun, page-render at 1.24 ms — the fastest path is
the noisiest, because a shared runner's fixed scheduling noise is proportionally
dominant at 0.48 ms. That is why the rule pairs a 2.5× factor (slower paths)
with a 2.0 ms absolute floor (page-render's bound is set by the floor). A
planted 3× regression on the entry-list-warm path reddens its bound locally
(measured, then reverted); every observed runner sample, the slow ones
included, stays under every bound.

The two HTTP environments disagree — Apache serving a real content tree is
slower than loopback `php -S` on a fresh install — and that is the point of
naming the environment with every number: both travel, neither is quoted
without its server.

## Second bound — N = 3 000 (QUALITY-74, 2026-12-15)

The first bound stops at N = 300 — the top of the old provisional assumption.
Assessment N9 found a silent cliff between it and a real large site: the
collection list cache stores each collection as one JSON blob, and the store
refuses values over 1 MB with a plain `return false` the caller ignored —
measured at N = 3 000 with the old full-fields blob format the blob was
**1 150 681 bytes: refused**, the cache quietly stopped existing, and every
request re-parsed every file, with no signal anywhere. The refusal is now loud
(one bounded alarm line per key per minute, the 0068 posture) and the blob
carries only what the reconstruction reads (directory + filename — the fields
it re-parses from disk anyway): the same fixture's blob is now
**470 002 bytes** — stored, cache alive.

Method: the same harness as every number here —
`php bin/perf-report.php --json --entries=3000 --runs=5` (ScaleFixture at
N = 3 000 entries and pages, the 10% revision edit pattern). Dev host, PHP
8.5.13 CLI, opcache enabled, median of 5, 2026-12-15:

| Path | N = 300 (CI median, 2026-12-14) | N = 3 000 (dev median) |
| --- | --- | --- |
| Page-list scan, uncached | 1.63 ms | 6.0 ms |
| Page-list, cached | 1.45 ms | 5.8 ms |
| Page render, cached | 0.48 ms | 0.9 ms |
| Search, cold | 160.7 ms | 370.2 ms |
| Search, warm | 7.51 ms | 67.4 ms |
| Entry list, cold | 159.0 ms | 347.1 ms |
| Entry list, warm | 5.70 ms | 51.1 ms |

The growth is linear-to-sublinear per entry — the cold paths land well under
10× the N = 300 dev numbers (the file cache keeps repeat parses cheap), the
warm paths grow right with N. Nothing needed fixing at N = 3 000 beyond the
cache cliff above; the extrapolation of the row (“~10×”) was the assumption,
these are the measurements.

Enforced, cheap-only, in `ScaleTripwireTest` (the file skips under coverage
instrumentation like the first bound): the blob fits the 1 MB store at
N = 3 000, the warm read is really warm, entry-list-warm ≤ 160 ms and
search-warm ≤ 300 ms (the house rule — 2.5× the median plus the 2.0 ms noise
floor — from this dev host's medians; re-derive from the enforcing runner on
the first CI samples, as QUALITY-68 did for the first bound). The cold legs
cost seconds at this N and stay measured-not-asserted; a failing warm bound
means the list cache stopped working at scale — the database-hook promise
(Decision 0055) is then due, and this section is the record.

## Stylesheet selection — measured bytes (DES-10, 2026-12-15)

The default design's head links thirteen package stylesheets (the partition
order is the pinned cascade contract, `SiteHeadStylesheetOrderTest`). DES-10
edits **which** load, never their order: the landing-only trio (measured:
their classes appear in no template but `landing.php`) loads only for the
landing page class, and `print-essay.css` — a print stylesheet — rides
`media="print"` instead of being parsed for screen.

Reproduce the byte counts with the tree's own file sizes:

```bash
cd extensions/default-design/css
wc -c *.css                                        # 86 876 — the full cascade
wc -c base.css components.css collections.css content-blocks.css chrome.css \
      responsive-a.css responsive-b.css entry-detail.css essay-misc.css
                                                    # 53 202 — the shared nine
```

Measured on this tree (raw bytes, unminified):

| Page class | Before (13 sheets) | After | Screen-parsed after |
| --- | --- | --- | --- |
| Entry / list pages (news-item, event, default, news, events, …) | 86 876 | 61 624 downloaded (10 sheets) | **53 202** — −33 674 (−38.8 %) |
| Landing | 86 876 | 86 876 (13 sheets — it owns the trio) | **78 454** — print-essay off the screen parse |

The landing-only trio weighs 25 252 bytes (landing.css 6 014,
landing-sot-a.css 12 477, landing-sot-b.css 6 761); print-essay.css weighs
8 422. On the most-read page classes the screen no longer parses 33 674 bytes
it never painted — the skip-link fix (the `main-content` target on every
template that renders the header) rides the same row.

## Recorded run — 2026-12-15 (QUALITY-76: the page cache posture)

The 2026-12-15 posture flip took the anonymous page answer from uncachable to
cacheable, and the measurement names what the flip bought — and what it cost.

**Method.** Two scratch installs of the same content tree, one `php -S`
instance each (loopback, `router.php`, opcache off the CLI), median of 15 per
leg: the **before** tree at `a77a062a` (the posture before the seam) and the
**after** tree at the row's head. The anonymous homepage (15 729 B rendered),
the panel document, and the revalidation leg (`If-None-Match` with the
answer's own ETag) measured with `curl -w time_starttransfer` /
`size_download`.

### Headers — the posture, measured

| Leg | Before (`a77a062a`) | After (the row) |
| --- | --- | --- |
| Anonymous page CSP | `script-src 'self' 'nonce-…'` | `script-src 'self'` — no nonce source |
| Anonymous page Cache-Control | `no-store, no-cache, must-revalidate` | `public, s-maxage=60, max-age=0, must-revalidate` |
| Session-layer headers on the page | `Expires: 1981` + `Pragma: no-cache` (the `nocache` limiter) | none — the entry mutes the limiter; the router owns the story |
| Validator | none | `ETag: w/"…"` — content identity (locale + content-file validators + template stat) |
| Panel | nonce CSP + `no-store` | **unchanged** (measured: nonce CSP, `no-store`, `Pragma` all still ride) |

The session layer is part of the honest story: the default `nocache` limiter
emits `Expires`/`Pragma` on every request, and `Pragma: no-cache` alone is the
HTTP/1.0 door that makes a cacheable answer uncachable. The frontend entry now
mutes the limiter (`session_cache_limiter('')`); session data, the shared
cookie and the panel's CSRF flow are untouched.

### Timings — median of 15, loopback

| Leg | TTFB (ms) | Body |
| --- | --- | --- |
| Before — anonymous page 200 | 3.61 | 15 729 B |
| After — anonymous page 200 (validator computed) | 3.84 | 15 729 B |
| After — anonymous page 304 (revalidation) | 3.44 | **0 B** |

**What the flip bought.** The transfer story is the byte story: a revalidating
client moves 0 B instead of 15 729 B, and the render itself is skipped. The
shared-cache leg — `s-maxage=60` served by a front cache with zero PHP
involvement — is the row's intended big win, and it is **not measurable in
this environment** (no intermediate cache on the loopback); the number travels
as a configured posture, not a measurement.

**What it cost.** The 200 leg computes the validator before rendering:
+0.23 ms median (~6 % on a 3.8 ms answer) — bounded by hashing small content
files and one template stat. The 304 leg's TTFB sits within the 200 leg's
noise because the request bootstrap (session, locale, extension discovery)
dominates a loopback answer; the saving there is the skipped render and the
zero body, not the wall clock.

**The self-healing leg, measured separately:** a stale `If-None-Match` answers
200 with the fresh body (pinned by `RouterPageCacheTest`), and a content edit
moves the validator — staleness never survives a revalidation.

## Correction — 2026-12-31 (nonce-bearing frontend answers)

The 2026-12-15 posture assumed that the shipped frontend templates carried no
inline scripts. Activated site templates and extensions can ship them; a
nonce-free `script-src 'self'` then blocks their configuration and leaves
controls inert.

The frontend entry uses the app posture: a fresh per-request nonce and
`no-store`. The router grants `PAGE_CACHE_CONTROL` and an ETag only when
`Headers::hasNonce()` is false. The cacheable/304 measurements above remain
the record of the explicit inline-free mode, not a promise for nonce-bearing
pages.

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