# ci/ — the reproducible gate environment

Two files: `php-ci.Dockerfile` (the toolchain definition) and
`ensure-ci-image.sh` (the host-side repair that builds missing tags).

## Reproduce the image from the repository alone

One command, on any machine with Docker and a checkout of this repository:

```bash
ci/ensure-ci-image.sh          # builds the Dockerfile's default tag if missing
ci/ensure-ci-image.sh 8.4 8.3  # or the two tags the runner labels bind to
```

Equivalently, by hand:

```bash
docker build -f ci/php-ci.Dockerfile --build-arg PHP_VERSION=8.4 -t gestalt/php-ci:8.4 .
```

The build context is the repository root, because the Dockerfile copies
`composer.json`/`composer.lock` and `package.json`/`package-lock.json` and runs
the installs inside the image. Nothing else about the host enters the image:
no host paths, no baked credentials, no registry pull beyond the official
`php:*-cli` and `node:22-bookworm` bases. A clean machine with Docker and this
checkout reproduces the exact gate environment — that is the floor this file
pins (REL-05).

## What `ensure-ci-image.sh` adds beyond the Dockerfile

- **Tag inspection + idempotency** — a tag already in the local daemon is left
  alone; only missing tags build. That is the whole repair: the runner labels
  bind to `gestalt/php-ci:8.4` / `:8.3` by name, and a missing tag makes every
  job on the label die before the first workflow step (`pull access denied` —
  not a checkout failure, not a runner failure).
- **The default tag is read from the Dockerfile's `ARG PHP_VERSION`**, never
  hard-coded, so the script cannot drift from the toolchain definition.
- **Multi-tag loop + exit codes** — build every tag asked for; non-zero exit if
  any build fails, naming the affected label.

Host dependencies, named with their reason:

1. **Docker on `PATH`** — the only builder; the script exits 2 without it
   ("nothing to ensure on this host").
2. **The checkout itself** — the build context; the script exits 2 when the
   Dockerfile is not found relative to its own location.

Both are inherent to "build the image here", not host assumptions about this
particular machine.

## What the image bakes, and why

- `vendor/` (dev deps included) at `/opt/cms-vendor` — job containers that
  cannot reach the registry for packagist dist zips copy it into the workspace
  instead of installing; the image stays runnable offline.
- Playwright's Chromium at `/opt/ms-playwright` (revision from
  `package-lock.json`, never a version written into the Dockerfile) — a ~150 MB
  fetch does not belong on the job network.
- pcov, disabled by default (`conf.d` drop-in); the coverage job enables it per
  run with `php -d pcov.enabled=1`.
- Node 22 LTS copied from the official image — the base's apt Node 20 is EOL
  and two panel Jest suites cannot start on it (measured 2026-10-16).

## Rebuild triggers

`composer.lock` or `package-lock.json` changes → rebuild both tags. The GitHub
gate installs from the lock files and does not use the image; the image is the
reproducible toolchain definition and the self-hosted runners' environment.

`tests/core/EnsureCiImageTest.php` pins the script's behaviour with a stub
`docker` (missing tag → build; present → no build; failing build → non-zero
exit; default tag equals the Dockerfile's `ARG`). The operational history —
the host-local artifact fact, the failure shape, the runner-entrypoint and cron
backstop — lives in [`tests/README.md`](../tests/README.md).
