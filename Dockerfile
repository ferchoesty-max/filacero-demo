FROM php:8.5-cli-alpine

RUN apk add --no-cache postgresql-dev libzip-dev unzip git icu-dev \
    && docker-php-ext-install pdo_pgsql pgsql intl zip \
    && rm -rf /var/cache/apk/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN printf "expose_php = Off\n" > /usr/local/etc/php/conf.d/security.ini

WORKDIR /app
RUN addgroup -S app && adduser -S -G app app

COPY --chown=app:app . /app

USER app
EXPOSE 8080
CMD ["sh", "-c", "php scripts/migrate.php && php scripts/seed.php && php -S 0.0.0.0:${PORT:-8080} -t public"]
