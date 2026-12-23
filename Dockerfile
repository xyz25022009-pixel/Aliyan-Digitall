FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends libsqlite3-dev libonig-dev \
    && docker-php-ext-install pdo_sqlite mbstring \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*
RUN { \
    echo 'file_uploads=On'; \
    echo 'upload_max_filesize=6M'; \
    echo 'post_max_size=40M'; \
    echo 'max_file_uploads=20'; \
    echo 'memory_limit=256M'; \
    echo 'expose_php=Off'; \
} > /usr/local/etc/php/conf.d/aliyan.ini
COPY . /var/www/html/
COPY start.sh /usr/local/bin/start-aliyan.sh
RUN chmod +x /usr/local/bin/start-aliyan.sh \
    && chown -R www-data:www-data /var/www/html
EXPOSE 80
ENTRYPOINT ["/usr/local/bin/start-aliyan.sh"]
