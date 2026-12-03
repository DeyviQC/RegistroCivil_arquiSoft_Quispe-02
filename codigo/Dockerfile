# Imagen del portal ciudadano para Azure Container Apps (Sprint 3, ADR-032).
# La misma imagen sirve para el portal (ROL=web) y para el worker de tareas (ROL=worker).
# La configuración llega por variables de entorno; no se copia ningún .env.

FROM composer:2 AS dependencias
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev

FROM php:8.4-apache

# Extensiones: MySQL, PDF (gd), hojas de cálculo (zip), idioma (intl) y OPcache.
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql gd zip intl bcmath opcache \
    && a2enmod rewrite headers \
    && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf /etc/apache2/apache2.conf \
    && printf 'ServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-enabled/seguridad.conf \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-registro-civil.ini"
COPY docker/iniciar.sh /usr/local/bin/iniciar
WORKDIR /var/www/html
COPY --from=dependencias --chown=www-data:www-data /app /var/www/html
RUN chmod +x /usr/local/bin/iniciar \
    && mkdir -p storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

ENV APP_ENV=production APP_DEBUG=false APP_MODO=portal LOG_CHANNEL=stderr ROL=web
EXPOSE 80
CMD ["iniciar"]
