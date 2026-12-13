FROM php:8.2-apache

# Install system dependencies, poppler-utils for PDF parsing, and PDO MySQL extension
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    poppler-utils \
    default-mysql-client \
    && docker-php-ext-install pdo pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

# Enable Apache mod_rewrite and point DocumentRoot to /var/www/html/public
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN a2enmod rewrite \
    && sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Install Composer from official image
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy application metadata and source code (secrets in .env are excluded via .dockerignore)
COPY composer.json ./
COPY src/ ./src/
COPY public/ ./public/

# Install production autoloader
RUN composer install --no-dev --optimize-autoloader --no-interaction

EXPOSE 80
