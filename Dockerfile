FROM php:8.4-apache-bookworm AS laravel
ENV PORT=10000
WORKDIR /var/www/html

# The PHP base image supplies PDO, mbstring, XML and OPcache.
RUN apt-get update \
    && apt-get install -y --no-install-recommends curl git libpq-dev libzip-dev unzip zip \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql pdo_pgsql zip \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers \
    && printf '%s\n' 'Listen 0.0.0.0:${PORT}' > /etc/apache2/ports.conf

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY . .

RUN mkdir -p bootstrap/cache public/uploads storage/app/private storage/app/public \
        storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader \
    && php artisan config:clear \
    && php artisan route:clear \
    && php artisan view:clear \
    && php artisan storage:link \
    && chown -R www-data:www-data storage bootstrap/cache public/uploads \
    && chmod -R ug+rwX storage bootstrap/cache public/uploads

FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --include=dev
COPY vite.config.js ./
COPY resources ./resources
COPY --from=laravel /var/www/html/vendor/laravel/framework/src/Illuminate/Pagination/resources/views/ ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views/
RUN npm run build

FROM laravel
COPY --from=assets /app/public/build ./public/build

RUN apache2ctl configtest \
    && php -r 'foreach (["PDO", "pdo_mysql", "pdo_pgsql", "zip", "mbstring", "xml", "Zend OPcache"] as $extension) { if (!extension_loaded($extension)) { fwrite(STDERR, "Missing PHP extension: $extension\n"); exit(1); } }' \
    && test -s public/build/manifest.json \
    && test -s public/manifest.webmanifest \
    && test -s public/service-worker.js \
    && test -s public/pwa/offline.html \
    && test -s public/pwa/icon-192.png \
    && test -s public/pwa/icon-512.png

EXPOSE 10000 8080
CMD ["apache2-foreground"]
