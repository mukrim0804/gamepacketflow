# syntax=docker/dockerfile:1

# ==============================================================================
# Stage 1: Production PHP dependencies (Composer 2)
# ==============================================================================
FROM composer:2 AS composer_deps

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts

# ==============================================================================
# Stage 2: Strict TypeScript typecheck & Vite production bundle (Node 22)
# ==============================================================================
FROM node:22-alpine AS frontend_build

WORKDIR /app

COPY package.json package-lock.json tsconfig.json vite.config.js ./
RUN npm ci

COPY resources ./resources
COPY public ./public

RUN npm run typecheck && npm run build

# ==============================================================================
# Stage 3: Non-root PHP 8.3-FPM runtime (UID 1000)
# ==============================================================================
FROM php:8.3-fpm-alpine AS app

RUN apk add --no-cache \
        libpq \
        icu-libs \
        oniguruma \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        postgresql-dev \
        icu-dev \
        oniguruma-dev \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql \
        pdo_pgsql \
        mbstring \
        bcmath \
        opcache \
        intl \
    && apk del .build-deps \
    && rm -rf /tmp/pear /var/cache/apk/*

# Remove root-only pool directives so php-fpm runs cleanly as UID 1000
RUN sed -i '/^user = /d; /^group = /d' /usr/local/etc/php-fpm.d/www.conf

COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/99-opcache.ini
COPY docker/php/zz-nonroot.conf /usr/local/etc/php-fpm.d/zz-nonroot.conf

RUN addgroup -g 1000 -S appgroup \
    && adduser -u 1000 -S appuser -G appgroup

WORKDIR /var/www/html

COPY --chown=1000:1000 . .
COPY --from=composer_deps --chown=1000:1000 /app/vendor ./vendor
COPY --from=frontend_build --chown=1000:1000 /app/public/build ./public/build
COPY docker/entrypoint.sh /usr/local/bin/packetflow-entrypoint.sh

RUN sed -i 's/\r$//' /usr/local/bin/packetflow-entrypoint.sh \
    && chmod +x /usr/local/bin/packetflow-entrypoint.sh \
    && mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R 1000:1000 storage bootstrap/cache \
    && su -s /bin/sh appuser -c "php artisan package:discover --ansi" \
    && su -s /bin/sh appuser -c "php-fpm -t"

USER appuser

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/packetflow-entrypoint.sh"]
CMD ["php-fpm", "-F"]

# ==============================================================================
# Stage 4: Nginx static & FastCGI reverse proxy
# ==============================================================================
FROM nginx:1.27-alpine AS web

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/html/public
COPY --from=frontend_build /app/public/build /var/www/html/public/build
