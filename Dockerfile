FROM node:22-bookworm-slim AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY . .
RUN npm run build

FROM php:8.5-cli-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libzip-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libicu-dev \
        libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql mbstring zip bcmath intl gd \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY . .
COPY --from=assets /app/public/build /opt/public-build

RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache \
    && composer install --no-interaction --prefer-dist --ignore-platform-req=ext-http \
    && cp -a vendor /opt/vendor

COPY <<'EOF' /usr/local/bin/entrypoint.sh
#!/bin/sh
set -e

if [ ! -f vendor/autoload.php ]; then
  cp -a /opt/vendor/. vendor/
fi

if [ ! -f public/build/manifest.json ]; then
  mkdir -p public/build
  cp -a /opt/public-build/. public/build/
fi

i=0
until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: "3306"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); } catch (Throwable $e) { exit(1); }'; do
  i=$((i + 1))
  if [ "$i" -gt 30 ]; then
    echo "MySQL is not ready" >&2
    exit 1
  fi
  sleep 2
done

php artisan storage:link || true
php artisan migrate --force
exec php artisan serve --host=0.0.0.0 --port=8000
EOF

RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 8000

ENTRYPOINT ["entrypoint.sh"]
