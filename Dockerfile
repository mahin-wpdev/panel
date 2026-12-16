FROM php:8.3-apache
EXPOSE 80
RUN apt-get update && apt-get install -y --no-install-recommends \
    libfreetype6-dev libjpeg62-turbo-dev libpng-dev libzip-dev \
    libcurl4-openssl-dev libicu-dev libxml2-dev libonig-dev zip unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd mysqli pdo_mysql zip curl mbstring bcmath intl xml \
    && rm -rf /var/lib/apt/lists/*
COPY system/uploads/notifications.default.json /usr/local/share/jm-panel/notifications.default.json
COPY . /var/www/html
COPY docker-entrypoint.sh /usr/local/bin/jm-panel-entrypoint
RUN chmod +x /usr/local/bin/jm-panel-entrypoint \
    && a2enmod rewrite headers \
    && chown -R www-data:www-data /var/www/html \
    && find /var/www/html -type d -exec chmod 755 {} \; \
    && find /var/www/html -type f -exec chmod 644 {} \;
WORKDIR /var/www/html
ENTRYPOINT ["/usr/local/bin/jm-panel-entrypoint"]
CMD ["apache2-foreground"]
