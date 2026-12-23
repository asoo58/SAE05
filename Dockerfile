# ==============================================================================
# Stage 1 : Base PHP 8.4 + extensions communes (dev & prod)
# ==============================================================================
FROM php:8.4-cli-alpine AS base

RUN apk add --no-cache \
        bash \
        ca-certificates \
        icu-dev \
        libpq-dev \
        openssl \
        git \
        unzip \
    && docker-php-ext-install -j$(nproc) intl pdo pdo_pgsql opcache

WORKDIR /app

EXPOSE 8080

ENV PHP_CLI_SERVER_WORKERS=4

# ==============================================================================
# Stage 2 : Développement (fichiers sources locaux montés par volume)
# ==============================================================================
FROM base AS dev

# OPcache en mode CLI + realpath_cache pour accélérer php -S avec le volume monté
# (validate_timestamps=1 conserve la prise en compte des modifications en dev)
RUN { \
        echo "opcache.enable=1"; \
        echo "opcache.enable_cli=1"; \
        echo "opcache.memory_consumption=128"; \
        echo "opcache.interned_strings_buffer=16"; \
        echo "opcache.max_accelerated_files=20000"; \
        echo "opcache.validate_timestamps=1"; \
        echo "opcache.revalidate_freq=2"; \
        echo "realpath_cache_size=4096K"; \
        echo "realpath_cache_ttl=600"; \
    } > /usr/local/etc/php/conf.d/opcache-dev.ini

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/dev-entrypoint.sh /usr/local/bin/dev-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/dev-entrypoint.sh \
    && chmod +x /usr/local/bin/dev-entrypoint.sh

ENTRYPOINT ["/usr/local/bin/dev-entrypoint.sh"]
CMD ["php", "-S", "0.0.0.0:8080", "-t", "public/"]

# ==============================================================================
# Stage 3 : Production (image autonome publiée par CI/CD, sans build local)
# ==============================================================================
FROM base AS prod

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    COMPOSER_ALLOW_SUPERUSER=1 \
    PHP_CLI_SERVER_WORKERS=4

RUN { \
        echo "opcache.enable=1"; \
        echo "opcache.enable_cli=1"; \
        echo "opcache.memory_consumption=128"; \
        echo "opcache.interned_strings_buffer=16"; \
        echo "opcache.max_accelerated_files=20000"; \
        echo "opcache.validate_timestamps=0"; \
        echo "realpath_cache_size=4096K"; \
        echo "realpath_cache_ttl=600"; \
    } > /usr/local/etc/php/conf.d/opcache-prod.ini

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# 1. Installer les dépendances Composer sans dev (layer mis en cache)
COPY composer.json composer.lock symfony.lock ./
RUN composer install \
        --no-dev \
        --no-scripts \
        --no-interaction \
        --no-progress \
        --prefer-dist \
        --optimize-autoloader

# 2. Copier le code source applicatif (fichiers sensibles exclus via .dockerignore)
COPY . .

# 3. Fichier .env de repli (surchargé à l'exécution par env_file / environment)
RUN cp .env.example .env \
    && mkdir -p config/jwt var/cache var/log

# 4. Autoloader optimisé (classmap-authoritative), assets compilés et cache Symfony préchauffé en prod
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && php bin/console importmap:install --no-interaction \
    && php bin/console assets:install public --no-interaction \
    && php bin/console asset-map:compile --env=prod \
    && php bin/console cache:clear --env=prod --no-warmup \
    && php bin/console cache:warmup --env=prod \
    && rm -f /usr/local/bin/composer

CMD ["php", "-S", "0.0.0.0:8080", "-t", "public/"]
