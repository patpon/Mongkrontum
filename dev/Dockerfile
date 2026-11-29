FROM php:8.2-apache

RUN docker-php-ext-install pdo_mysql \
 && a2enmod rewrite headers expires \
 && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
 && mkdir -p /var/mongkol_storage && chown www-data:www-data /var/mongkol_storage \
 && { echo 'date.timezone=Asia/Bangkok'; echo 'upload_max_filesize=12M'; echo 'post_max_size=14M'; } \
    > /usr/local/etc/php/conf.d/mongkol.ini
