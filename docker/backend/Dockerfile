FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql gd exif zip \
    && a2enmod rewrite headers \
    && printf 'ServerName localhost\n' > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername \
    && rm -rf /var/lib/apt/lists/*

COPY docker/backend/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/backend/php-development.ini /usr/local/etc/php/conf.d/museum-development.ini
COPY docker/backend/diagnostic.php /var/www/html/docker-diagnostic.php
COPY docker/backend/entrypoint.sh /usr/local/bin/museum-entrypoint

RUN chmod +x /usr/local/bin/museum-entrypoint

WORKDIR /var/www/html/src

EXPOSE 80

ENTRYPOINT ["museum-entrypoint"]
CMD ["apache2-foreground"]
