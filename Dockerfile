FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql \
 && a2enmod headers \
 && sed -i 's#/var/www/html#/var/www/html/public#g' /etc/apache2/sites-available/000-default.conf
COPY . /var/www/html
RUN printf 'upload_max_filesize=12M\npost_max_size=14M\nexpose_php=Off\ndisplay_errors=Off\n' > /usr/local/etc/php/conf.d/mozchat.ini \
 && mkdir -p /var/www/html/storage/uploads /var/www/html/storage/logs && chown -R www-data:www-data /var/www/html/storage
