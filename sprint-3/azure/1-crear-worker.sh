#!/bin/bash
# Paso 1 de 2 (Sprint 3, ADR-032): crea el entorno de Container Apps y el worker.
# Se ejecuta en Azure Cloud Shell (Bash):  bash 1-crear-worker.sh
# Se puede repetir sin problema: lo que ya existe no se vuelve a crear.
# La APP_KEY y la contraseña se piden por teclado (no se muestran ni quedan en el historial);
# la cadena de conexión del almacenamiento la obtiene el script directamente de Azure.
set -euo pipefail

GRUPO=rg-registro-civil
REGION=chilecentral
ENTORNO=cae-registro-civil
ALMACENAMIENTO=stregistrocivildq
IMAGEN=ghcr.io/deyviqc/registro-civil-portal:latest
DB_HOST=mysql-registro-civil-dq.mysql.database.azure.com
DB_USUARIO=rcadmin

# Lee un dato oculto y lo limpia: espacios, saltos de línea y las marcas que algunas
# terminales añaden al pegar (bracketed paste).
leer_secreto() {
  local valor
  read -rsp "$1: " valor; echo >&2
  valor="${valor//$'\e[200~'/}"; valor="${valor//$'\e[201~'/}"; valor="${valor//$'\r'/}"
  valor="${valor#"${valor%%[![:space:]]*}"}"; valor="${valor%"${valor##*[![:space:]]}"}"
  printf '%s' "$valor"
}

echo "Registrando los proveedores de Container Apps (la primera vez tarda 1-2 minutos)..."
az provider register -n Microsoft.App --wait
az provider register -n Microsoft.OperationalInsights --wait

if ! az provider show -n Microsoft.App --query "resourceTypes[?resourceType=='managedEnvironments'].locations[]" -o tsv \
    | tr -d ' ' | tr '[:upper:]' '[:lower:]' | grep -qx "$REGION"; then
  echo "Container Apps no está disponible en $REGION. Cambia REGION al inicio del script (p. ej. canadacentral)."
  exit 1
fi

APP_KEY=$(leer_secreto "APP_KEY (la misma del .env de la laptop, empieza con base64:)")
case "$APP_KEY" in base64:?*) ;; *) echo "La APP_KEY debe empezar con base64: — no se creó nada."; exit 1 ;; esac
echo "  APP_KEY recibida (${#APP_KEY} caracteres)."
DB_CLAVE=$(leer_secreto "Contraseña de MySQL")
[ -n "$DB_CLAVE" ] || { echo "La contraseña llegó vacía — no se creó nada."; exit 1; }
echo "  Contraseña recibida (${#DB_CLAVE} caracteres)."

AZ_CADENA=$(az storage account show-connection-string -g "$GRUPO" -n "$ALMACENAMIENTO" -o tsv)
echo "  Cadena de conexión de $ALMACENAMIENTO obtenida de Azure."

if az containerapp env show -g "$GRUPO" -n "$ENTORNO" -o none 2>/dev/null; then
  echo "El entorno $ENTORNO ya existe."
else
  echo "Creando el entorno $ENTORNO en $REGION (3-5 minutos)..."
  az containerapp env create -g "$GRUPO" -n "$ENTORNO" -l "$REGION" -o none
fi

echo "Creando worker-registro-civil..."
az containerapp create -g "$GRUPO" -n worker-registro-civil --environment "$ENTORNO" \
  --image "$IMAGEN" --cpu 0.25 --memory 0.5Gi --min-replicas 1 --max-replicas 1 \
  --secrets "app-key=$APP_KEY" "db-clave=$DB_CLAVE" "azure-cadena=$AZ_CADENA" \
  --env-vars ROL=worker APP_MODO=portal \
    APP_KEY=secretref:app-key \
    DB_CONNECTION=mysql DB_HOST="$DB_HOST" DB_PORT=3306 DB_DATABASE=registro_civil \
    DB_USERNAME="$DB_USUARIO" DB_PASSWORD=secretref:db-clave \
    MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt \
    SESSION_DRIVER=database CACHE_STORE=database QUEUE_CONNECTION=database \
    ARCHIVOS_COMPARTIDOS_DISCO=azure AZURE_STORAGE_CONTAINER=documentos \
    AZURE_STORAGE_CONNECTION_STRING=secretref:azure-cadena \
  -o none

echo
echo "Listo. En 1-2 minutos el worker crea las tablas. Para ver su registro:"
echo "  az containerapp logs show -g $GRUPO -n worker-registro-civil --tail 60"
