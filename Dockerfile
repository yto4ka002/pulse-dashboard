FROM php:8.4-cli-alpine

RUN apk add --no-cache unzip \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
 && docker-php-ext-install pcntl \
 && apk del .build-deps \
 && printf "variables_order=EGPCS\nrequest_order=GP\n" > /usr/local/etc/php/conf.d/99-laravel.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts \
 && composer check-platform-reqs --no-dev \
 && php -r 'new PDO("sqlite::memory:");' \
 && mkdir -p /var/lib/pulse storage/framework/cache/data storage/framework/sessions \
             storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data /var/lib/pulse storage bootstrap/cache

COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/pulse-start
RUN sed -i 's/\r$//' /usr/local/bin/pulse-start
USER www-data
ENV PHP_CLI_SERVER_WORKERS=4
EXPOSE 8000
ENTRYPOINT ["/usr/local/bin/pulse-start"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]
