# Imagen para ejecutar Escudo Digital con Apache y PHP 8.3 (entorno local o contenedor en la nube)
FROM php:8.3-apache

RUN docker-php-ext-install mysqli \
    && a2enmod headers rewrite \
    && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

COPY public/ /var/www/html/
RUN chown -R www-data:www-data /var/www/html

EXPOSE 80
