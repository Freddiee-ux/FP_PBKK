FROM composer:2 AS composer

FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev unzip \
    && docker-php-ext-install -j "$(nproc)" intl mysqli \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite \
    && sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' 'ServerName localhost' 'SetEnvIf X-Forwarded-Proto "https" HTTPS=on' '<Directory /var/www/html/public>' '    AllowOverride All' '</Directory>' > /etc/apache2/conf-available/foodorder.conf \
    && a2enconf foodorder

WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN --mount=type=bind,from=composer,source=/usr/bin/composer,target=/usr/local/bin/composer \
    composer install --no-dev --no-interaction --prefer-dist --no-autoloader

COPY app/ app/
COPY public/ public/
COPY spark ./
RUN --mount=type=bind,from=composer,source=/usr/bin/composer,target=/usr/local/bin/composer \
    composer dump-autoload --no-dev --optimize \
    && mkdir -p writable/cache writable/debugbar writable/logs writable/session writable/uploads \
    && chown -R www-data:www-data writable
