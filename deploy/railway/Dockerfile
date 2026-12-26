# StudyConnect on Railway: ONE web service (+ Railway's MySQL).
#
# FrankenPHP = PHP 8.3 + the Caddy web server + a built-in Mercure hub, so this single container
# replaces the local nginx, php and mercure containers:
#   /api/*                → Symfony (public/index.php)
#   /.well-known/mercure  → Mercure hub (real-time chat and notifications)
#   everything else       → the React app built by Vite
# Build context = repository root (see railway.json).

# ---------- 1) React app ----------
FROM node:20-alpine AS front
WORKDIR /front
COPY frontend/package*.json ./
RUN npm ci
COPY frontend/ ./
ENV VITE_API_URL=/api
RUN npm run build

# ---------- 2) Symfony + FrankenPHP ----------
FROM dunglas/frankenphp:1-php8.3 AS app

RUN install-php-extensions pdo_mysql intl zip opcache gd
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
ENV APP_ENV=prod \
    APP_DEBUG=0 \
    # Railway's edge proxy sits in front of the container (HTTPS → HTTP): trust its X-Forwarded-* headers.
    TRUSTED_PROXIES=REMOTE_ADDR \
    # Persistent volume (mount it at /data in Railway): photos, shared files, JWT keys, Mercure database.
    DATA_DIR=/data

COPY backend/composer.json backend/composer.lock backend/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY backend/ ./
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && mkdir -p var storage

# The React build goes next to Symfony's index.php (React has index.html, Symfony index.php: no clash).
COPY --from=front /front/dist/ /app/public/

COPY deploy/railway/Caddyfile /etc/caddy/Caddyfile
COPY deploy/railway/php.ini $PHP_INI_DIR/conf.d/zz-studyconnect.ini
COPY deploy/railway/entrypoint.sh /usr/local/bin/studyconnect-entrypoint
RUN chmod +x /usr/local/bin/studyconnect-entrypoint

ENTRYPOINT ["studyconnect-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
