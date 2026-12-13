FROM php:8.4-cli-alpine

COPY --from=composer:latest /usr/bin/composer /usr/local/bin/composer
RUN apk add --no-cache bash icu-dev libpq-dev git unzip \
    && docker-php-ext-install intl pdo pdo_pgsql opcache

RUN { \
    echo 'opcache.enable=1'; \
    echo 'opcache.enable_cli=1'; \
    echo 'opcache.validate_timestamps=1'; \
    echo 'opcache.revalidate_freq=2'; \
    echo 'opcache.memory_consumption=128'; \
    echo 'opcache.interned_strings_buffer=16'; \
} > /usr/local/etc/php/conf.d/opcache-performance.ini

WORKDIR /app

EXPOSE 8080
ENV PHP_CLI_SERVER_WORKERS=4
CMD ["php", "-S", "0.0.0.0:8080", "-t", "public/"]
