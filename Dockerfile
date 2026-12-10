# --- Stufe 1: CSS mit Tailwind bauen ---------------------------------------
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

# Tailwind braucht alle Dateien, in denen Klassen vorkommen (siehe tailwind.config.js).
COPY tailwind.config.js ./
COPY assets/ assets/
COPY templates/ templates/
COPY src/ src/
COPY config/packages/app_links.yaml config/packages/app_links.yaml
RUN npm run build

# --- Stufe 2: Anwendung -----------------------------------------------------
FROM serversideup/php:8.4-fpm-apache

USER root

RUN install-php-extensions intl

COPY --chmod=755 docker/entrypoint.d/ /etc/entrypoint.d/

WORKDIR /var/www/html

COPY --chown=www-data:www-data . .
COPY --from=assets --chown=www-data:www-data /app/public/build/ public/build/

RUN composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev \
    && chown -R www-data:www-data /var/www/html


ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

USER www-data

EXPOSE 8080
