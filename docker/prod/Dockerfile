# syntax=docker/dockerfile:1
# Production image for Cactus Shop (Laravel + Filament) on FrankenPHP.
# Multi-arch base images: builds on linux/amd64 and linux/arm64 (Oracle Ampere A1).
FROM dunglas/frankenphp:1-php8.5-bookworm

RUN install-php-extensions pdo_mysql redis intl zip gd bcmath pcntl opcache exif \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# Thai fonts for the listing image cards (app/Marketing/ListingImage.php)
RUN apt-get update && apt-get install -y --no-install-recommends fonts-thai-tlwg \
 && rm -rf /var/lib/apt/lists/*

COPY docker/prod/php.ini "$PHP_INI_DIR/conf.d/zz-cactus.ini"
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV APP_ENV=production \
    APP_DEBUG=false \
    SERVER_NAME=":80" \
    COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /app

# Dependencies first (better layer cache)
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY . .
RUN mkdir -p storefront-dist storage/app/public storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && composer dump-autoload --optimize --classmap-authoritative --no-dev \
 && php artisan package:discover --ansi \
 && php artisan filament:assets \
 && php artisan storage:link \
 && rm -f /usr/bin/composer

COPY docker/prod/entrypoint.sh /usr/local/bin/cactus-entrypoint
RUN chmod +x /usr/local/bin/cactus-entrypoint \
 && setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp \
 && chown -R www-data:www-data /app/storage /app/bootstrap/cache /app/storefront-dist /data/caddy /config/caddy

USER www-data

ENTRYPOINT ["cactus-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
