# Symfony 7.4 requires PHP >= 8.2
# Two targets:
#   prod (default, used by docker-compose "php")  → no dev packages, optimized, cache prebuilt
#   test (used by docker-compose "php-test")      → dev packages (PHPUnit), runs the test suite

# ---------- base: PHP + extensions + Composer ----------
FROM php:8.3-fpm AS base

# PHP extensions: MySQL driver (pdo_mysql) plus common Symfony needs.
# install-php-extensions also installs the system libraries each extension needs.
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql intl zip opcache gd

# Uploads: profile photos (5 MB) and shared resources (10 MB) — the app enforces the real limits.
RUN printf "upload_max_filesize=11M\npost_max_size=12M\ndefault_socket_timeout=15\n" > /usr/local/etc/php/conf.d/uploads.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# ---------- test: with dev dependencies, runs PHPUnit ----------
FROM base AS test
ENV APP_ENV=test
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY . .
RUN composer dump-autoload --optimize && mkdir -p var public/uploads/photos storage/ressources
CMD ["php", "bin/phpunit"]

# ---------- prod (default, last stage) ----------
FROM base AS prod

# Install dependencies first so this layer is cached when only app code changes.
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

# Copy the application code, then build an optimized autoloader.
COPY . .
# Build the prod cache now, owned by www-data (the php-fpm user), so the app never has to
# create it at runtime with the wrong owner.
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && mkdir -p var public/uploads/photos storage/ressources \
    && APP_ENV=prod APP_DEBUG=0 php bin/console cache:warmup \
    && chown -R www-data:www-data var config/jwt public/uploads storage

# php-fpm listens on port 9000; nginx forwards /api requests to php:9000.
EXPOSE 9000
CMD ["php-fpm"]
