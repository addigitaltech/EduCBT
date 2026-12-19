# syntax=docker/dockerfile:1
#
# EduCBT central platform - STAGING image for Render.
# Builds the Laravel skeleton exactly as scripts/bootstrap.sh does, builds the assets,
# and runs the app on Apache. The school profile is not meant to run on Render.

############################
# Stage 1: build
############################
FROM php:8.3-cli-bookworm AS build

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip rsync ca-certificates libicu-dev libpq-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install -j"$(nproc)" intl bcmath gd pdo_pgsql pdo_mysql zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_MEMORY_LIMIT=-1
WORKDIR /app
COPY . .

# Skeleton + dependencies + production assets (no tests here; CI runs them).
RUN bash scripts/bootstrap.sh --ci --no-tests \
    && composer install --no-dev --optimize-autoloader --no-interaction \
    && rm -rf node_modules .env database/database.sqlite public/storage tests

############################
# Stage 2: run
############################
FROM php:8.3-apache-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
        util-linux libicu-dev libpq-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install -j"$(nproc)" intl bcmath gd pdo_pgsql pdo_mysql zip opcache \
    && a2enmod rewrite headers

COPY docker/apache-laravel.conf /etc/apache2/conf-available/laravel.conf
RUN a2enconf laravel \
    && sed -ri -e 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf

COPY --from=build --chown=www-data:www-data /app /var/www/html
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh \
    && mkdir -p /var/www/html/storage/logs /var/www/html/storage/framework/{cache,sessions,views} /var/www/html/bootstrap/cache \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

WORKDIR /var/www/html
# Render sets PORT (default 10000); the entrypoint points Apache at it.
EXPOSE 10000
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
