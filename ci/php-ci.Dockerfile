# CI image for gestalt — based on official PHP CLI, plus what the test suite needs.
# Build:  docker build -f ci/php-ci.Dockerfile -t gestalt/php-ci:8.2 ci/
# Used by the Gitea runner label:  php:docker://gestalt/php-ci:8.2
FROM php:8.2-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev libicu-dev git \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install zip intl

# Composer 2
RUN php -r "copy('https://getcomposer.org/installer', '/tmp/composer-setup.php');" \
    && php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer --quiet \
    && rm /tmp/composer-setup.php

# Composer needs to know the CI platform for the lock file check
ENV COMPOSER_ALLOW_SUPERUSER=1
