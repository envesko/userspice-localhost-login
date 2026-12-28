# From the plugin root, build both targets with no source in the build context.
# docker build --target php -t localhostlogin-tests:php - < .github/tests/browser.Dockerfile
# docker build --target browser -t localhostlogin-tests:browser - < .github/tests/browser.Dockerfile
# docker pull mysql:8.4
# python3 .github/tests/browser.py ../userspice.zip
# To check PHP 8.3, rebuild the php target with --build-arg PHP_VERSION=8.3.
ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-cli-bookworm AS php
RUN docker-php-ext-install mysqli pdo_mysql
USER 33:33

FROM node:22-bookworm-slim AS browser
WORKDIR /tests
RUN apt-get update \
    && apt-get install -y --no-install-recommends chromium-headless-shell fonts-liberation \
    && rm -rf /var/lib/apt/lists/* \
    && npm install --ignore-scripts --no-save --no-audit --no-fund playwright-core@1.64.1
ENV HOME=/tmp
USER 65534:65534
ENTRYPOINT ["node"]
