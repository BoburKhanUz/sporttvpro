FROM php:8.3-fpm

# System dependencies
RUN apt-get update && apt-get install -y \
    git curl zip unzip libpq-dev libonig-dev libxml2-dev \
    libzip-dev libjpeg-dev libpng-dev libfreetype6-dev \
    supervisor cron \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo pdo_pgsql pgsql mbstring xml zip gd opcache pcntl \
    && pecl install redis && docker-php-ext-enable redis \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# PHP va FPM config. /usr/local ichida turadi, chunki compose repozitoriyani
# /var/www/html ustiga bind mount qiladi. `php-fpm -t` — xato sozlama build'da
# yiqilsin, production'da emas.
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-sporttv.ini
COPY docker/php/fpm-pools.conf /usr/local/etc/php-fpm.d/zz-sporttv.conf
RUN php-fpm -t

WORKDIR /var/www/html

COPY backend/ .

RUN composer install --no-dev --optimize-autoloader --no-interaction \
    && php artisan config:cache \
    && php artisan route:cache \
    && php artisan view:cache \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 9000 9001

CMD ["php-fpm"]
