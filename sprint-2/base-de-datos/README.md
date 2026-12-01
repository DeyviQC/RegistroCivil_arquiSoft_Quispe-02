# Base de datos — esquema y diagrama entidad-relación

| Archivo | Qué es |
|---|---|
| [`schema.sql`](schema.sql) | Estructura completa de las 23 tablas (MySQL), **sin datos**. Se generó con `mysqldump --no-data` desde la base de desarrollo, con las 26 migraciones aplicadas |
| `codigo/database/migrations` | Fuente de verdad: 26 migraciones versionadas. En el día a día la base se crea con `php artisan migrate` |
| [`../03-base-de-datos-y-cache.md`](../03-base-de-datos-y-cache.md) | Análisis de consultas, índices y caché |

Cómo usar `schema.sql` sin Laravel (por ejemplo, para revisarlo en MySQL Workbench):

```powershell
mysql -u root -e "CREATE DATABASE registro_civil_revision CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root registro_civil_revision < schema.sql
```

> El esquema no contiene datos personales. Las actas reales, los PDF y el `.env` nunca se suben al repositorio.

## Diagrama entidad-relación

Solo se muestran las columnas que explican el modelo. El detalle completo está en `schema.sql`.
PK = clave primaria, FK = clave foránea, UK = clave única.

```mermaid
erDiagram
    users ||--o{ role_user : "tiene"
    roles ||--o{ role_user : "se asigna en"
    users ||--o{ actas : "registra"
    users ||--o{ auditoria : "genera"
    users ||--o{ tramite_eventos : "decide"
    users ||--o{ filiacion_historial : "corrige"
    users ||--o{ personal_access_tokens : "usa en la API"
    actas ||--o| acta_nacimientos : "detalle 1 a 1"
    actas ||--o| acta_matrimonios : "detalle 1 a 1"
    actas ||--o| acta_defunciones : "detalle 1 a 1"
    acta_nacimientos ||--o{ filiacion_historial : "historial"
    actas ||--o{ tramites_publicos : "se solicita en"
    tramites_publicos ||--o| pagos_tramite : "se paga con"
    tramites_publicos ||--o{ tramite_eventos : "historial de estados"

    users {
        bigint id PK
        varchar username UK
        varchar email UK
        varchar password "bcrypt"
        tinyint is_active
    }
    roles {
        bigint id PK
        varchar slug UK "administrador, asistente"
        varchar nombre
    }
    role_user {
        bigint id PK
        bigint user_id FK
        bigint role_id FK
    }
    actas {
        bigint id PK
        varchar numero_acta "UK con anio y tipo"
        smallint anio
        enum tipo "NACIMIENTO, MATRIMONIO, DEFUNCION"
        date fecha_acta
        varchar sobre "UK con tipo y correlativo"
        tinyint correlativo
        bigint orden_tipo "UK con tipo"
        char pdf_hash UK "SHA-256 del PDF"
        varchar pdf_ruta
        char firmado_sha256 "copia firmada"
        bigint usuario_id FK
        bigint firmado_por FK
    }
    acta_nacimientos {
        bigint id PK
        bigint acta_id FK
        varchar apellido_nombre
        varchar dni
        date fecha_nacimiento
        varchar madre_dni
        varchar padre_dni
        int filiacion_version
    }
    acta_matrimonios {
        bigint id PK
        bigint acta_id FK
        varchar apellido_nombre
        date fecha_matrimonio
    }
    acta_defunciones {
        bigint id PK
        bigint acta_id FK
        varchar apellido_nombre
        date fecha_defuncion
        varchar causa_defuncion
    }
    acta_secuencias {
        varchar tipo PK
        bigint ultimo "numeración con bloqueo de fila"
    }
    filiacion_historial {
        bigint id PK
        bigint acta_nacimiento_id FK
        bigint usuario_id FK
        json antes
        json despues
    }
    tramites_publicos {
        bigint id PK
        char codigo UK "UUID del enlace"
        bigint acta_id FK
        text datos "cifrado: DNI, nombre, relación"
        varchar email
        char dni_hash "HMAC del DNI, índice ciego"
        varchar estado "máquina de estados"
        int version "bloqueo optimista"
        timestamp email_verificado_at
    }
    pagos_tramite {
        bigint id PK
        bigint tramite_publico_id FK "UK: un pago por solicitud"
        char idempotencia UK
        varchar proveedor "MERCADOPAGO o YAPE"
        int importe_centimos
        varchar estado
        varchar mercadopago_pago_id UK
    }
    tramite_eventos {
        bigint id PK
        bigint tramite_publico_id FK
        bigint usuario_id FK "null si fue el ciudadano"
        varchar estado
        text mensaje
    }
    auditoria {
        bigint id PK
        bigint usuario_id FK
        varchar accion
        varchar modulo
        bigint registro_id
        varchar ip
    }
    personal_access_tokens {
        bigint id PK
        varchar tokenable_type
        bigint tokenable_id
        varchar token UK "hash SHA-256"
    }
```

## Tablas fuera del diagrama

| Tablas | Para qué |
|---|---|
| `sessions`, `jobs`, `job_batches`, `failed_jobs` | Infraestructura de Laravel: sesiones y cola de correos |
| `password_reset_tokens` | Recuperación de contraseña del administrador |
| `configuraciones` | Parámetros clave-valor. Ningún código los lee todavía (ver brechas en `05-pruebas-cobertura-y-ci.md`) |
| `solicitudes`, `solicitud_eventos` | Flujo anterior con cuenta de ciudadano. Ya no se usa: la ruta antigua redirige al seguimiento sin cuenta. Queda como hallazgo pendiente eliminarlas con una migración |
| `migrations` | Control de versiones del esquema |
