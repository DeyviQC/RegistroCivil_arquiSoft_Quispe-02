#!/bin/bash
# Paso 2 de 2 (Sprint 3, ADR-032): crea el portal ciudadano, público y con autoescalado.
# Ejecutar cuando el worker ya creó las tablas:  bash 2-crear-portal.sh
# La cadena de conexión del almacenamiento la obtiene el script directamente de Azure.
set -euo pipefail

GRUPO=rg-registro-civil
ENTORNO=cae-registro-civil
IMAGEN=ghcr.io/deyviqc/registro-civil-portal:latest
DB_HOST=mysql-registro-civil-dq.mysql.database.azure.com
ALMACENAMIENTO=stregistrocivildq
DB_USUARIO=rcadmin

leer_secreto() {
  local valor
  read -rsp "$1: " valor; echo >&2
  valor="${valor//$'\e[200~'/}"; valor="${valor//$'\e[201~'/}"; valor="${valor//$'\r'/}"
  valor="${valor#"${valor%%[![:space:]]*}"}"; valor="${valor%"${valor##*[![:space:]]}"}"
  printf '%s' "$valor"
}

APP_KEY=$(leer_secreto "APP_KEY (la misma del .env de la laptop)")
case "$APP_KEY" in base64:?*) ;; *) echo "La APP_KEY debe empezar con base64: — no se creó nada."; exit 1 ;; esac
DB_CLAVE=$(leer_secreto "Contraseña de MySQL")
[ -n "$DB_CLAVE" ] || { echo "La contraseña llegó vacía — no se creó nada."; exit 1; }
AZ_CADENA=$(az storage account show-connection-string -g "$GRUPO" -n "$ALMACENAMIENTO" -o tsv)

echo "Creando portal-registro-civil (0 a 5 instancias, 50 solicitudes simultáneas por instancia)..."
az containerapp create -g "$GRUPO" -n portal-registro-civil --environment "$ENTORNO" \
  --image "$IMAGEN" --cpu 0.25 --memory 0.5Gi \
  --ingress external --target-port 80 \
  --min-replicas 0 --max-replicas 5 \
  --scale-rule-name http-concurrencia --scale-rule-type http --scale-rule-http-concurrency 50 \
  --secrets "app-key=$APP_KEY" "db-clave=$DB_CLAVE" "azure-cadena=$AZ_CADENA" \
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
