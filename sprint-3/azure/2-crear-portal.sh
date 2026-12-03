#!/bin/bash
# Paso 2 de 2 (Sprint 3, ADR-032): crea el portal ciudadano, público y con autoescalado.
# Ejecutar cuando el worker ya creó las tablas:  bash 2-crear-portal.sh
set -euo pipefail

GRUPO=rg-registro-civil
ENTORNO=cae-registro-civil
IMAGEN=ghcr.io/deyviqc/registro-civil-portal:latest
DB_HOST=mysql-registro-civil-dq.mysql.database.azure.com
DB_USUARIO=rcadmin

read -rsp "APP_KEY (la misma del .env de la laptop): " APP_KEY; echo
read -rsp "Contraseña de MySQL: " DB_CLAVE; echo
read -rsp "Cadena de conexión del almacenamiento: " AZ_CADENA; echo

echo "Creando portal-registro-civil (0 a 5 instancias, 50 solicitudes simultáneas por instancia)..."
az containerapp create -g "$GRUPO" -n portal-registro-civil --environment "$ENTORNO" \
  --image "$IMAGEN" --cpu 0.25 --memory 0.5Gi \
  --ingress external --target-port 80 \
  --min-replicas 0 --max-replicas 5 \
  --scale-rule-name http-concurrencia --scale-rule-type http --scale-rule-http-concurrency 50 \
  --secrets app-key="$APP_KEY" db-clave="$DB_CLAVE" azure-cadena="$AZ_CADENA" \
  --env-vars ROL=web APP_MODO=portal PROXIES_CONFIABLES=REMOTE_ADDR \
    APP_KEY=secretref:app-key \
    DB_CONNECTION=mysql DB_HOST="$DB_HOST" DB_PORT=3306 DB_DATABASE=registro_civil \
    DB_USERNAME="$DB_USUARIO" DB_PASSWORD=secretref:db-clave \
    MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt \
    SESSION_DRIVER=database CACHE_STORE=database QUEUE_CONNECTION=database \
    SESSION_SECURE_COOKIE=true SESSION_ENCRYPT=true \
    ARCHIVOS_COMPARTIDOS_DISCO=azure AZURE_STORAGE_CONTAINER=documentos \
    AZURE_STORAGE_CONNECTION_STRING=secretref:azure-cadena \
  -o none

URL="https://$(az containerapp show -g "$GRUPO" -n portal-registro-civil --query properties.configuration.ingress.fqdn -o tsv)"

# La dirección pública se conoce al final: el portal la usa como APP_URL y el worker
# la necesita para los enlaces de los correos que envía.
az containerapp update -g "$GRUPO" -n portal-registro-civil --set-env-vars APP_URL="$URL" PORTAL_URL_PUBLICA="$URL" -o none
az containerapp update -g "$GRUPO" -n worker-registro-civil --set-env-vars APP_URL="$URL" PORTAL_URL_PUBLICA="$URL" -o none

echo
echo "Portal en línea: $URL/tramite"
echo "(La primera visita tarda unos segundos: con mínimo 0 el portal arranca al recibir tráfico.)"
