# CI image for gestalt — based on official PHP CLI, plus what the test suite needs.
#
# Build (context = repo root, so composer.json/lock are available):
#   docker build -f ci/php-ci.Dockerfile --build-arg PHP_VERSION=8.4 -t gestalt/php-ci:8.4 .
#   docker build -f ci/php-ci.Dockerfile --build-arg PHP_VERSION=8.3 -t gestalt/php-ci:8.3 .
#
# Consumer history: the archived forge's runners pulled these tags through
# their labels — ci-php (8.4) for the ordinary PHP checks, ci-php-site (8.3)
# for production parity with the live site, which ran PHP 8.3.33 (nginx
# `x-powered-by`, measured 2026-10-03; the rule below about testing an
# environment nobody uses applies to a live deployment too). The GitHub gate
# installs from the lock files, so the image is no longer a gate leg; it stays
# as the reproducible toolchain definition — 8.4 for the current baseline,
# 8.3 for the production-parity record — and ci/ensure-ci-image.sh plus
# EnsureCiImageTest keep it buildable and drift-free.
# One Dockerfile per PHP line on purpose: a second file would be a second
# definition of the same toolchain, which is how the EOL-Node gate (see below)
# stayed red-for-the-wrong-reason in one copy while the other was fixed.
#
# vendor/ is BAKED INTO THE IMAGE at /opt/cms-vendor — the shape the forge's
# runners needed: their job containers could not complete TLS handshakes to
# api.github.com (where packagist dist zips live) while the default bridge
# used during image builds can, and their workflow copied /opt/cms-vendor into
# the workspace instead of installing. GitHub-hosted runners install from the
# lock files; the bake keeps the image runnable offline.
# Rebuild this image when composer.lock changes.
# Node 22 LTS, copied from the official image rather than taken from apt.
# The base image's apt nodejs is v20.19.2: EOL since 2026-04, and not what the
# developers run (the dev host runs v22.22.3). Measured 2026-10-16 with this
# repo's own package-lock (jsdom 26.1.0, identical in both): the panel Jest
# suites pass on v22 and two of them cannot even start on v20
# (TypeError in jsdom's HTMLCollection-impl via the window named-property path)
# — that is why the CI `Jest (panel JS)` job was red on every run since at
# least run 253 while `npm test` was green on every dev machine. A gate that
# tests an environment nobody uses reports the environment, not the code.
# `npm`/`npx` come along via symlinks (the workflow calls `npx jest --ci`).
# Global scope: an ARG used by a FROM must precede the first FROM.
ARG PHP_VERSION=8.4
FROM node:22-bookworm AS node22

FROM php:${PHP_VERSION}-cli

COPY --from=node22 /usr/local/bin/node /usr/local/bin/node
COPY --from=node22 /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -sf /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -sf /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# pcov ships via pecl (not in docker-php-ext-install's catalog) and stays
# disabled by default (conf.d drop-in) — the coverage job enables it per run
# with `php -d pcov.enabled=1` (see .github/workflows/ci.yml).
RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev libicu-dev git \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install zip intl \
    && pecl install pcov \
    && docker-php-ext-enable pcov \
    && printf 'pcov.enabled=0\n' > "$PHP_INI_DIR/conf.d/99-pcov-disabled.ini"

# Composer 2
RUN php -r "copy('https://getcomposer.org/installer', '/tmp/composer-setup.php');" \
    && php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer --quiet \
    && rm /tmp/composer-setup.php

# Composer needs to know the CI platform for the lock file check
ENV COMPOSER_ALLOW_SUPERUSER=1

# Bake vendor/ (dev deps included — PHPUnit) at /opt/cms-vendor
COPY composer.json composer.lock /opt/cms-ci/
RUN cd /opt/cms-ci \
    && composer install --no-interaction --prefer-dist --no-progress \
    && mv vendor /opt/cms-vendor \
    && cd / && rm -rf /opt/cms-ci

# Playwright's Chromium and its system libraries, BAKED at /opt/ms-playwright
# (QUALITY-22). The E2E job used to fetch them on every run — ~150 MB from
# cdn.playwright.dev plus an apt transaction — and that fetch is where jobs died:
# measured 2026-12-08 (run 5290, jobs 25194/25198), two 30 s timeouts on
# chrome-linux64.zip and one on ffmpeg-linux.zip, the job ending before a browser
# existed. Same reasoning as /opt/cms-vendor above: a large third-party fetch does
# not belong on the job network, so it is paid once at build time.
#
# The browser revision comes from package-lock.json (npm ci here, then
# `playwright install`), NOT from a version written into this file: the baked
# browser is always the one the job's own `npm ci` expects, so a Playwright bump
# cannot silently mismatch it. When a bump lands before an image rebuild, the
# workflow's presence check falls back to downloading and says so loudly — that
# run pays, and names the reason.
#
# Rebuild when the lock changes:
#   docker build -f ci/php-ci.Dockerfile --build-arg PHP_VERSION=8.4 -t gestalt/php-ci:8.4 .
COPY package.json package-lock.json /opt/cms-pw/
ENV PLAYWRIGHT_BROWSERS_PATH=/opt/ms-playwright
RUN apt-get update \
    && cd /opt/cms-pw \
    && npm ci --no-audit --no-fund \
    && npx playwright install --with-deps chromium \
    && cd / \
    && rm -rf /opt/cms-pw \
    && rm -rf /var/lib/apt/lists/* /root/.npm
