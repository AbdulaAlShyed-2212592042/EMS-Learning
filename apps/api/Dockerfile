FROM php:8.3-cli-alpine

RUN apk add --no-cache postgresql-libs oniguruma freetype libjpeg-turbo libpng libzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS libxml2-dev oniguruma-dev postgresql-dev freetype-dev libjpeg-turbo-dev libpng-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install dom gd mbstring pdo_pgsql simplexml xml xmlwriter zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-progress --no-scripts

COPY . .

RUN mkdir -p storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --optimize --no-scripts \
    && php artisan package:discover --ansi

EXPOSE 8000
