#!/bin/sh
# Arranque del contenedor (Azure Container Apps).
#   ROL=web     portal ciudadano con Apache (varias instancias).
#   ROL=worker  una sola instancia: migraciones, cola de correos y tareas programadas.
set -e
cd /var/www/html

# La configuración llega por variables de entorno: se guarda en caché al arrancar.
php artisan config:cache
php artisan route:cache
php artisan view:cache

if [ "$ROL" = "worker" ]; then
    # El worker es una sola instancia: es el único que migra la base.
    php artisan migrate --force
    exec php artisan schedule:work
fi

exec apache2-foreground
