# CI image for gestalt — based on official PHP CLI, plus what the test suite needs.
#
# Build (context = repo root, so composer.json/lock are available):
#   docker build -f ci/php-ci.Dockerfile -t gestalt/php-ci:8.2 .
#
# Used by the Gitea runner label:  php:docker://gestalt/php-ci:8.2
#
# vendor/ is BAKED INTO THE IMAGE at /opt/cms-vendor on purpose:
#  - this host's job containers (docker user-defined bridges) cannot complete
#    TLS handshakes to api.github.com (where packagist dist zips live), while
#    the default bridge (used during image builds) can;
#  - act mounts the repo as a docker VOLUME at /workspace/daniel/cms.gestalt,
#    so a pre-existing vendor dir there would be shadowed — the workflow
#    copies /opt/cms-vendor into place instead (see .gitea/workflows/ci.yml).
# Rebuild this image when composer.lock changes.
FROM php:8.2-cli

# nodejs: required to run JavaScript actions (e.g. actions/checkout)
# pcov ships via pecl (not in docker-php-ext-install's catalog) and stays
# disabled by default (conf.d drop-in) — the coverage job enables it per run
# with `php -d pcov.enabled=1` (see .gitea/workflows/ci.yml).
RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev libicu-dev git nodejs npm \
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
