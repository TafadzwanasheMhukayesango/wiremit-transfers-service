# ---------------------------------------------------------------------
# 1. Install PHP packages with the official Composer image.
#    Only composer.json and composer.lock are copied first, so Docker can
#    reuse this step (cache) when only our code changes.
# ---------------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
# The Composer image has no PostgreSQL driver, but the final image does.
RUN composer install --no-dev --no-interaction --no-progress --ignore-platform-req=ext-pdo_pgsql

# Same packages plus PHPUnit, for the test image only.
FROM vendor AS vendor-dev
RUN composer install --no-interaction --no-progress --ignore-platform-req=ext-pdo_pgsql

# ---------------------------------------------------------------------
# 2. Base: PHP 8.3 with Apache and the PostgreSQL driver
# ---------------------------------------------------------------------
FROM php:8.3-apache AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

# Serve public/ and send every request to index.php (see docker/apache.conf).
# Also stop Apache and PHP from advertising their versions to attackers.
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
RUN a2enmod rewrite \
    && sed -i 's/^ServerTokens .*/ServerTokens Prod/; s/^ServerSignature .*/ServerSignature Off/' \
        /etc/apache2/conf-available/security.conf \
    && echo 'expose_php = Off' > /usr/local/etc/php/conf.d/hide-version.ini

WORKDIR /var/www/html

# ---------------------------------------------------------------------
# 3. Test image: the app plus PHPUnit. Used by: docker compose run --rm tests
# ---------------------------------------------------------------------
FROM base AS test
COPY --from=vendor-dev /app/vendor ./vendor
COPY . .
CMD ["vendor/bin/phpunit", "--testdox"]

# ---------------------------------------------------------------------
# 4. Final image (the default): only what is needed to run the API
# ---------------------------------------------------------------------
FROM base AS app
COPY --from=vendor /app/vendor ./vendor
COPY src ./src
COPY public ./public
