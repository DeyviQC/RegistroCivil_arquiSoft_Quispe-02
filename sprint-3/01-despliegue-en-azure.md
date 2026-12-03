# Despliegue en Azure: portal en la nube y panel en el servidor municipal

Decisión: **ADR-032** ([`analisis-de-sistema/07-decisiones-arquitectonicas.md`](../analisis-de-sistema/07-decisiones-arquitectonicas.md)).

## Arquitectura

```
 Ciudadano (internet)                                    Personal de Registro Civil
        │                                                (red de la municipalidad)
        ▼                                                          │
 Cloudflare (DNS · CDN · WAF)  ← cuando haya dominio               ▼
        │                                               Servidor municipal (laptop)
        ▼                                               APP_MODO=completo
 Azure Container Apps ─ portal  (APP_MODO=portal)        panel · firma · respaldo
   1 a 5 instancias según la carga                                 │
 Azure Container Apps ─ worker  (cola de correos, tareas)          │
        │                         │                                │
        ▼                         ▼                                ▼
 Azure Database for MySQL (TLS) ◄──────────────────────────────────┤
 Azure Blob Storage "documentos" ◄─────────────────────────────────┘
   (solo sustentos del ciudadano y documentos firmados publicados)
```

| Pieza | Dónde | Qué hace |
|---|---|---|
| Portal ciudadano | Azure Container Apps (`APP_MODO=portal`) | Solo las rutas públicas: `/tramite`, pagos, `/api/v1/salud`, disponibilidad y Swagger. **No existen** `/login` ni el panel. |
| Worker | Azure Container Apps (`ROL=worker`, 1 instancia) | Migraciones, cola de correos y tareas programadas. |
| Base de datos | Azure Database for MySQL – servidor flexible | La comparten la nube y el servidor municipal, con TLS obligatorio. |
| Archivos compartidos | Azure Blob Storage (contenedor privado) | Sustentos que sube el ciudadano y documentos firmados que el personal publica. |
| Panel, firma y respaldo | Servidor de la municipalidad (laptop) | Todo lo del personal; nunca se expone a internet. |
| Imagen Docker | GitHub Container Registry | La construye y publica el flujo [`despliegue.yml`](../.github/workflows/despliegue.yml). |

Sesiones, caché, límites de intentos y bloqueos van en la base (`SESSION_DRIVER=database`, `CACHE_STORE=database`),
así todas las instancias comparten el mismo estado.

## 1. Recursos en Azure (portal.azure.com)

La suscripción de estudiante solo permite algunas regiones: están en **Directiva → Tareas → «Allowed resource
deployment regions» → Parámetros**. Se eligió **Chile Central**, la permitida más cercana a Perú, y **todo va en
ella** (la base recibe muchas consultas del panel del servidor municipal: la cercanía reduce la latencia).

1. **Grupo de recursos:** `rg-registro-civil` (su región solo guarda metadatos).
2. **Presupuesto:** Suscripciones → Azure for Students → Administración de costos → Presupuestos →
   `limite-mensual`, 20 USD al mes, alertas de costo real al 50 % y al 90 %.
3. **Azure Database for MySQL – servidor flexible** (Creación avanzada):
   - `mysql-registro-civil-dq`, Chile Central, MySQL 8.4, carga **Desarrollo/pruebas**;
   - **Configurar servidor:** Flexible (Burstable) **Standard_B1ms**, **20 GiB**, IOPS **aprovisionadas (360)**,
     crecimiento automático **desactivado**, alta disponibilidad **deshabilitada**, copias 7 días sin redundancia
     geográfica. Así entra en la oferta gratuita («Liberar hasta 750 horas» y «hasta 32 GB»); lo que trae por
     defecto (D2ds/D4ads con alta disponibilidad) cuesta más de 300 USD al mes;
   - usuario administrador y contraseña **elegidos y guardados por ti**;
   - Redes: acceso público, marca «Permitir acceso público desde cualquier servicio de Azure» y «Agregar la
     dirección IP del cliente actual» (la laptop);
   - cuando termine: **Bases de datos → Agregar → `registro_civil`**.
4. **Cuenta de almacenamiento:** `stregistrocivildq`, Chile Central, Estándar, LRS, nivel Frecuente; en Seguridad,
   acceso anónimo **desactivado**, acceso con clave activado y TLS 1.2. Dentro: **Contenedores → `documentos`**
   con acceso **privado**. En «Claves de acceso» copia la **cadena de conexión** (es un secreto).

## 2. La imagen del portal

Al fusionar la rama en `main` (y pasar el CI), el flujo **Despliegue** publica
`ghcr.io/deyviqc/registro-civil-portal:latest`. La primera vez:
GitHub → tu perfil → **Packages → registro-civil-portal → Package settings → Change visibility → Public**
(no contiene secretos: toda la configuración llega por variables de entorno).

## 3. Container Apps

**Forma rápida (usada):** en **Cloud Shell** (Bash) del portal de Azure, sube y ejecuta
[`azure/1-crear-worker.sh`](azure/1-crear-worker.sh) y, cuando el worker haya creado las tablas,
[`azure/2-crear-portal.sh`](azure/2-crear-portal.sh). Piden por teclado la `APP_KEY` y la contraseña de MySQL,
obtienen solos la cadena de conexión y lo guardan todo como **secretos** de Container Apps (no queda en el historial).
Se pueden repetir: lo que ya existe no se vuelve a crear.

Lo mismo a mano, desde el portal: busca «Container Apps» → **Crear**:

**Portal**
- Nombre `portal-registro-civil`; entorno nuevo `cae-registro-civil` (plan de consumo).
- Región **Chile Central** (si Container Apps no está disponible ahí, la permitida más cercana).
- Contenedor: imagen `ghcr.io/deyviqc/registro-civil-portal:latest`, **0,25 vCPU / 0,5 GiB**.
- Ingreso: **habilitado, tráfico desde cualquier lugar, puerto 80**.
- Escalado: **mínimo 0, máximo 5**, regla HTTP de **50 solicitudes simultáneas**. Con mínimo 0 el portal «duerme»
  sin visitas y casi no cuesta (el primer visitante espera unos segundos); antes de una exposición o de k6 se sube
  el mínimo a 1.
- Variables (en «Secretos» las marcadas 🔒):

| Variable | Valor |
|---|---|
| `APP_KEY` 🔒 | **La misma** que la de la laptop (los datos del trámite van cifrados con ella) |
| `APP_URL` | La dirección que Azure te dé (`https://portal-registro-civil.<...>.azurecontainerapps.io`) |
| `APP_MODO` | `portal` |
| `PROXIES_CONFIABLES` | `REMOTE_ADDR` |
| `DB_CONNECTION` | `mysql` (sin ella Laravel usaría SQLite) |
| `DB_HOST` | `mysql-registro-civil-<...>.mysql.database.azure.com` |
| `DB_DATABASE` / `DB_USERNAME` | `registro_civil` / tu usuario |
| `DB_PASSWORD` 🔒 | tu contraseña |
| `MYSQL_ATTR_SSL_CA` | `/etc/ssl/certs/ca-certificates.crt` |
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | `database` |
| `SESSION_SECURE_COOKIE` / `SESSION_ENCRYPT` | `true` |
| `ARCHIVOS_COMPARTIDOS_DISCO` | `azure` |
| `AZURE_STORAGE_CONNECTION_STRING` 🔒 | la cadena de conexión |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` 🔒, `MAIL_FROM_ADDRESS` | SMTP de Brevo (`smtp-relay.brevo.com`, 587) |
| `MERCADOPAGO_*`, `APISPERU_TOKEN` 🔒 | los mismos del sandbox |

**Worker:** otra Container App, `worker-registro-civil`, en el mismo entorno, misma imagen y variables, más
`ROL=worker`; **sin ingreso**, **0,25 vCPU / 0,5 GiB**, escalado **mínimo 1 y máximo 1**.
Al arrancar ejecuta las migraciones, por eso créalo **antes** de abrir el portal.

## 4. El servidor municipal (laptop)

En el `.env` de la laptop:

```
APP_MODO=completo
DB_HOST=mysql-registro-civil-<...>.mysql.database.azure.com
DB_DATABASE=registro_civil
DB_USERNAME=<tu usuario>
DB_PASSWORD=<tu contraseña>
MYSQL_ATTR_SSL_CA=C:\Users\<usuario>\.config\herd\config\php\cacert.pem
SESSION_DRIVER=database
CACHE_STORE=database
ARCHIVOS_COMPARTIDOS_DISCO=azure
AZURE_STORAGE_CONNECTION_STRING=<la cadena de conexión>
PORTAL_URL_PUBLICA=<APP_URL del portal>
```

Luego: `php artisan optimize:clear`, `php artisan migrate` (si el worker aún no migró) y, una sola vez,
`php artisan archivos:sincronizar` para subir a Blob los documentos publicados antes del despliegue.

> **Avast:** si la laptop no puede conectar con Blob (error de certificado), Avast está inspeccionando HTTPS.
> Añade una excepción para `*.blob.core.windows.net` o agrega la raíz de Avast al `cacert.pem` de Herd.

## 5. Despliegue automático (GitHub Actions)

En el repositorio → **Settings → Secrets and variables → Actions**:

GitHub entra en Azure con **OIDC** (credencial federada): no se guarda ninguna contraseña en GitHub,
el acceso dura minutos y solo lo obtiene el entorno `produccion` de este repositorio. Se crea una vez
desde la laptop o Cloud Shell:

```bash
APP=$(az ad app create --display-name github-registro-civil-cd --query appId -o tsv)
SP=$(az ad sp create --id "$APP" --query id -o tsv)
az ad app federated-credential create --id "$APP" --parameters '{"name":"github-produccion-ids",
  "issuer":"https://token.actions.githubusercontent.com",
  "subject":"repo:DeyviQC@137563674/RegistroCivil_arquiSoft_Quispe-02@1400907783:environment:produccion",
  "audiences":["api://AzureADTokenExchange"]}'
az role assignment create --assignee-object-id "$SP" --assignee-principal-type ServicePrincipal \
  --role Contributor --scope /subscriptions/<id>/resourceGroups/rg-registro-civil
```

> **Formato del subject:** GitHub firma el token con los ID inmutables del dueño y del repositorio
> (`DeyviQC@137563674/…@1400907783`). Con el formato antiguo, sin ID, Azure responde `AADSTS700213:
> No matching federated identity record`. El subject exacto aparece en ese mismo mensaje de error.

- **Secretos:** `AZURE_CLIENT_ID` (el `appId`), `AZURE_TENANT_ID` y `AZURE_SUBSCRIPTION_ID`
  (`az account show`). No son contraseñas, pero se guardan como secretos para no publicarlos.
- **Variables:** `AZURE_DESPLIEGUE=si`, `AZURE_GRUPO=rg-registro-civil`, `AZURE_APP_PORTAL=portal-registro-civil`,
  `AZURE_APP_WORKER=worker-registro-civil`, `PORTAL_URL=<APP_URL del portal>`.

Desde entonces, cada cambio que llega a `main` y pasa el CI se publica solo, y el flujo comprueba que
`/up` y `/tramite` responden y que `/login` devuelve **404** en la nube.

## Costo estimado

| Recurso | Aproximado al mes |
|---|---|
| Container Apps: portal 0,25 vCPU, de 0 a 5 instancias | 0–2 USD |
| Container Apps: worker 0,25 vCPU, 1 instancia | ≈ 3 USD |
| MySQL B1ms, 20 GiB, 360 IOPS | 0 (oferta gratuita: 750 h y 32 GB al mes durante 12 meses) |
| Blob Storage LRS | < 0,10 USD |
| **Total** | **≈ 3–5 USD**: el crédito de 100 USD de Azure for Students dura todo su año de vigencia |

## Evidencia en el código

`config/app.php` (`modo`), `routes/web.php`, `routes/api.php`, `routes/console.php`, `bootstrap/app.php`,
`config/filesystems.php`, `app/Services/ArchivosCompartidos.php`, `app/Support/UrlPortal.php`,
`app/Console/Commands/SincronizarArchivosCompartidos.php`, `Dockerfile`, `docker/`,
`database/migrations/2026_12_03_000001_create_cache_table.php` y `tests/Feature/DespliegueTest.php`.
