FROM php:8.4-fpm-alpine

# Install system dependencies + dev headers needed by PHP extensions
RUN apk add --no-cache \
    bash \
    curl \
    curl-dev \
    freetype-dev \
    g++ \
    gcc \
    git \
    icu-dev \
    icu-libs \
    jpeg-dev \
    libpng-dev \
    libwebp-dev \
    libzip-dev \
    make \
    nodejs \
    npm \
    oniguruma-dev \
    unzip \
    zip

# Install PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
        bcmath \
        curl \
        exif \
        gd \
        intl \
        mbstring \
        pdo \
        pdo_mysql \
        pcntl \
        zip

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Set working dir and fix ownership upfront so all files land as www-data
WORKDIR /var/www/html

# Copy composer files and install dependencies
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist

# Copy application source
COPY . .

# Generate optimised autoloader + copy .env
RUN composer dump-autoload --optimize \
    && php -r "file_exists('.env') || copy('.env.example', '.env');"

# Install Node dependencies and build assets
RUN npm ci && npm run build

# Ensure storage and cache dirs are writable
RUN mkdir -p storage/logs storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache modules public/modules public/modules-lang database \
    && touch database/database.sqlite \
    && chmod -R 777 storage bootstrap/cache modules public/modules public/modules-lang database

EXPOSE 9000

CMD ["php-fpm"]
