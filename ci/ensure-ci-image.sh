#!/usr/bin/env bash
#
# ci/ensure-ci-image.sh — rebuild the CI image when it is missing on this host.
#
# Why this exists. `gestalt/php-ci:<tag>` is a HOST-LOCAL artifact: it is built
# from ci/php-ci.Dockerfile on the CI host and never pushed to a registry
# (measured 2026-12-04: Docker Hub answers `object not found` for that
# repository). The runner labels bind to it by name —
#   ci-php:docker://gestalt/php-ci:8.4
#   ci-php-site:docker://gestalt/php-ci:8.3
# so when the image is absent, act_runner reports `Image exists? false`, tries to
# pull it, and every job on that label dies before the first workflow step runs:
#
#   Error response from daemon: pull access denied for gestalt/php-ci,
#   repository does not exist or may require 'docker login'
#
# That failure looks like a runner or checkout problem and is neither. This
# script is the repair: inspect each tag, build the missing ones.
#
# Usage:
#   ci/ensure-ci-image.sh            # the tag ci/php-ci.Dockerfile defaults to
#   ci/ensure-ci-image.sh 8.4 8.3    # an explicit list (the labels' tags)
#
# The runner's entrypoint can call this before starting act_runner so a restart
# self-heals; a cron entry is the backstop for a host that is never restarted.
#
# The build context is the repository root, because ci/php-ci.Dockerfile copies
# composer.json/composer.lock and runs `composer install` inside the image.
# Tests: tests/core/EnsureCiImageTest.php (stub docker, no daemon needed).

set -euo pipefail

repo_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$repo_root"

dockerfile="ci/php-ci.Dockerfile"
image_repo="gestalt/php-ci"

if [ ! -f "$dockerfile" ]; then
    echo "ensure-ci-image: $dockerfile not found (run from a checkout, cwd=$repo_root)" >&2
    exit 2
fi

if ! command -v docker >/dev/null 2>&1; then
    echo "ensure-ci-image: docker not on PATH — nothing to ensure on this host" >&2
    exit 2
fi

# The Dockerfile is the single definition of the toolchain (ARG PHP_VERSION), so
# the default tag is read from it rather than hard-coded here. A script that
# carries its own "8.4" would keep building the old tag after the baseline moves.
default_tag="$(sed -n 's/^ARG PHP_VERSION=\([0-9.][0-9.]*\).*/\1/p' "$dockerfile" | head -n 1)"
if [ -z "$default_tag" ]; then
    echo "ensure-ci-image: no 'ARG PHP_VERSION=' default in $dockerfile" >&2
    exit 2
fi

if [ "$#" -gt 0 ]; then
    tags=("$@")
else
    tags=("$default_tag")
fi

status=0
for tag in "${tags[@]}"; do
    ref="$image_repo:$tag"
    if docker image inspect "$ref" >/dev/null 2>&1; then
        echo "ensure-ci-image: $ref present — nothing to do"
        continue
    fi
    echo "ensure-ci-image: $ref missing — building from $dockerfile (PHP_VERSION=$tag)"
    if docker build -f "$dockerfile" --build-arg PHP_VERSION="$tag" -t "$ref" .; then
        echo "ensure-ci-image: $ref built"
    else
        echo "ensure-ci-image: build of $ref FAILED" >&2
        status=1
    fi
done

if [ "$status" -ne 0 ]; then
    echo "ensure-ci-image: at least one image could not be built — CI on the affected label will stay red" >&2
fi
exit "$status"
