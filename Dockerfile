# PHP runs Laravel and Livewire; this application serves local CSS without a JS build.
FROM php:8.3-cli-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
    git unzip libonig-dev libxml2-dev libzip-dev libsqlite3-dev \
    && docker-php-ext-install pdo_mysql pdo_sqlite mbstring bcmath pcntl dom xml xmlwriter zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
# A nonsecret default file also lets dotenv bootstrap cleanly in container tests.
# Compose's real environment variables take precedence over these example values.
RUN cp .env.example .env \
    && composer install --prefer-dist --no-interaction --optimize-autoloader \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

EXPOSE 8000
# Local development server only; see README for production hosting considerations.
CMD ["sh", "docker/start.sh"]
