# Pruebas automatizadas, cobertura e integración continua — Sprint 2

| Dato | Valor |
|---|---|
| Herramienta de pruebas | **PHPUnit 11.5** (el equivalente de Jest en PHP/Laravel; la guía de laboratorio usa Jest porque su proyecto es Node.js) |
| Pruebas | **195 pruebas, 1 806 verificaciones, 0 fallos**: 18 unitarias (`codigo/tests/Unit`) y 177 funcionales (`codigo/tests/Feature`) |
| Cobertura de líneas | **84,15 %** (2 113 de 2 511 líneas de `codigo/app`) · mínimo exigido en CI: **80 %** |
| Pruebas en el navegador (E2E) | **7 recorridos con Playwright** en Chromium: personal, portal ciudadano y observación → respuesta (`codigo/tests/e2e`) |
| Pruebas de la API | Colección Postman de 18 peticiones y 38 verificaciones, ejecutada con Newman |
| Análisis estático | PHPStan/Larastan nivel 5, sin errores |
| CI | GitHub Actions, `.github/workflows/ci.yml` en la raíz del repositorio |
| Detalle por archivo | [evidencias/cobertura-por-archivo.md](evidencias/cobertura-por-archivo.md) |

## 1. Estrategia de pruebas

| Nivel | Qué verifica | Herramienta | Dónde |
|---|---|---|---|
| Funcionales (*feature*) | Cada criterio de aceptación de las especificaciones SDD, de la petición HTTP a la base de datos | PHPUnit + `RefreshDatabase` | `codigo/tests/Feature/*Test.php` |
| Unitarias | Una regla o clase aislada, sin HTTP ni base de datos: máquina de estados de la solicitud, huella ciega del DNI, cruce de parentesco, validación de PDF, claves de la caché | PHPUnit (suite `Unit`) | `codigo/tests/Unit/*Test.php` (18 pruebas, menos de 2 s) |
| De contrato | Que `docs/api/openapi.yaml` y las rutas reales coincidan | PHPUnit + `symfony/yaml` | `ContratoOpenApiTest` |
| De punta a punta en el navegador (E2E) | Lo que hace una persona en las pantallas reales: iniciar sesión, buscar, observar una solicitud y responderla desde el enlace del correo | Playwright + Chromium | `codigo/tests/e2e/pruebas/*.spec.js` · §4 |
| De API de punta a punta | El sistema levantado responde como dice el contrato | Postman / Newman | `codigo/tests/api/registro-civil-api.postman_collection.json` |
| Análisis estático | Tipos, firmas y llamadas inexistentes | PHPStan nivel 5 | `codigo/phpstan.neon` |
| Atributos de calidad | Rendimiento, escalabilidad, concurrencia | k6 | `codigo/tests/carga` · [06-atributos-de-calidad.md](06-atributos-de-calidad.md) |

Reglas que siguen todas las pruebas:
- Cada prueba parte de una base vacía (SQLite en memoria) y crea solo sus datos.
- Los servicios externos nunca se llaman de verdad: `Http::preventStrayRequests()` hace fallar la prueba si
  algo intenta salir a Internet, y APIsPerú, Mercado Pago y Yape se simulan con `Http::fake()`.
- Correo, colas y archivos se reemplazan por dobles (`Mail::fake()`, `Storage::fake()`).
- Los nombres de las pruebas describen el comportamiento esperado en español, por ejemplo
  `test_una_decision_con_version_desactualizada_se_rechaza_sin_cambiar_nada`. Las tablas de verificación de
  las especificaciones (`02-especificaciones/`) enlazan cada criterio con su prueba.

## 2. Cobertura

### 2.1 Resultado por capa

| Capa | Cobertura | Lectura |
|---|---|---|
| Middleware | 98,0 % | Toda la seguridad transversal (roles, acceso del portal, JSON, cabeceras, límites) está probada |
| Form Requests | 96,9 % | Las reglas de validación de entrada |
| Controladores | 90,9 % | Los flujos web y de la API |
| Modelos | 87,6 % | Incluye la máquina de estados `transicionar()` |
| Servicios | 86,7 % | Reglas de negocio e integraciones |
| Policies | 85,7 % | Autorización por rol |
| Recursos de la API | 78,9 % | El 21 % restante es el `ActaResource` antiguo, que no usa nadie (ver §2.3) |
| Providers | 57,4 % | El transporte SMTP con TLS solo se activa con un archivo de certificados |
| Comandos de consola | 44,1 % | `pruebas:generar-datos` es una herramienta de carga y el volcado con `mysqldump` necesita MySQL |
| Notificaciones | 0 % | Las pruebas de recuperación de clave simulan el envío (`Notification::fake()`) |

### 2.2 Brechas corregidas en esta fase
El reporte mostró que `FirmaDocumentoService`, el código que decide si un PDF firmado es íntegro, tenía
**20,8 %**. El caso positivo siempre se simulaba con un *mock*, así que nunca se había comprobado que una
firma real se aceptara. Se agregó `CoberturaCriticaTest`:

| Prueba | Qué demuestra |
|---|---|
| `test_una_firma_cms_valida_se_verifica_y_queda_pendiente_de_revision_humana` | Firma un documento de verdad (CMS separado sobre el `/ByteRange`, con un certificado de prueba generado en el momento) y el servicio la acepta, extrae el firmante y la huella SHA-256, y **no** marca confianza automática |
| `test_un_byte_cambiado_despues_de_firmar_invalida_la_firma` | Un solo byte modificado después de firmar hace fallar la verificación |
| `test_una_firma_de_otro_contenido_no_se_acepta` | Una firma válida, pero de otro contenido, se rechaza |
| `test_el_adaptador_dni_distingue_coincidencia_nombre_y_verificador` | APIsPerú: coincidencia con tildes y otro orden, nombre distinto, dígito verificador distinto y DNI ajeno |
| `test_sin_token_configurado_no_se_consulta_al_proveedor` | Sin credenciales no sale ninguna petición |
| `test_un_usuario_desactivado_con_sesion_abierta_es_expulsado` | Desactivar a alguien lo saca aunque ya tuviera la sesión abierta |

Resultado: `FirmaDocumentoService` pasó de 20,8 % a 64,6 % (lo restante es `preparar()`, que ejecuta Python
para estampar el sello), el middleware de usuario activo pasó al 100 % y el total, de 82,99 % a 84,15 %.

### 2.3 Brechas conocidas y aceptadas

| Archivo | Cobertura | Motivo | Acción |
|---|---|---|---|
| `Console/Commands/GenerarDatosPrueba.php` | 0 % | Herramienta para preparar las pruebas de carga; se ejecuta en el job `api` del CI | Ninguna |
| `Console/Commands/RecuperarCopiasFirmadas.php` | 0 % | Comando de mantenimiento manual | Prueba propia en un sprint futuro |
| `Http/Resources/ActaResource.php` (sin `V1`) | 0 % | **Código muerto**: ninguna clase lo usa desde que existe `V1\ActaResource` | Eliminarlo |
| `Models/Configuracion.php` | 0 % | **Código muerto**: la tabla existe, pero ningún código lee parámetros de ella | Eliminarlo o usarlo |
| `Services/PdfStorageService.php` | 56,3 % | Las ramas sin cubrir son errores del disco (permisos, disco lleno) | Pruebas con un disco simulado que falle |
| `Console/Commands/CrearRespaldo.php` | 64,1 % | El volcado real con `mysqldump` requiere MySQL; la copia incremental sí está probada | Probarlo en el job de MySQL |

**Por qué el mínimo es 80 % y no 100 %:** el umbral evita que la cobertura retroceda sin que nadie lo note.
Perseguir el 100 % llevaría a escribir pruebas para herramientas internas y ramas de error del sistema
operativo, que aportan poco frente a su costo. La cobertura actual deja 4 puntos de margen.

## 3. Integración continua

El flujo de trabajo estaba en `codigo/.github/workflows/tests.yml`. GitHub solo ejecuta los que están en la
**raíz** del repositorio, así que se movió a `.github/workflows/ci.yml`, con `working-directory: codigo` en
todos los pasos.

```mermaid
flowchart LR
    P[push a main<br/>o pull request] --> J1 & J2 & J3 & J4 & J5
    subgraph J1[pruebas]
      A1[PHPUnit en SQLite<br/>+ cobertura con pcov] --> A2{"≥ 80 %?"}
      A2 -->|sí| A3[artefacto: cobertura]
      B1[PHPUnit en MySQL 8.4]
    end
    subgraph J4[cache-redis]
      R1[servicio Redis 7] --> R2[CacheConsultasTest<br/>con CACHE_STORE=redis]
    end
    subgraph J5[e2e]
      E1[base SQLite aislada<br/>+ datos sintéticos] --> E2[Playwright: 7 recorridos<br/>en Chromium] --> E3[artefacto: e2e-playwright]
    end
    subgraph J2[calidad]
      C1[PHPStan nivel 5] --> C2[composer audit]
    end
    subgraph J3[api]
      D1[migrar + datos sintéticos] --> D2[levantar el sistema] --> D3[Newman: 18 peticiones] --> D4[artefacto: api-newman]
    end
```

| Job | Qué hace | Falla si… |
|---|---|---|
| `pruebas` (SQLite) | Ejecuta las 195 pruebas (unitarias y funcionales) con cobertura y publica el reporte HTML y Clover como artefacto `cobertura` | Falla una prueba o la cobertura de líneas baja del 80 % (`tests/cobertura-minima.php`) |
| `pruebas` (MySQL) | Las mismas pruebas sobre MySQL 8.4, el motor real | Falla una prueba (bloqueos, tipos de fecha o restricciones distintas a SQLite) |
| `cache-redis` | Levanta un servicio Redis 7 y ejecuta las pruebas de caché con `CACHE_STORE=redis` (SPEC-14) | La caché se comporta distinto en memoria que en archivos |
| `e2e` | Crea una base SQLite aparte con datos sintéticos, levanta el sistema y recorre las pantallas en Chromium con Playwright | Falla un recorrido; el reporte HTML, el video y la traza del fallo quedan como artefacto `e2e-playwright` |
| `calidad` | PHPStan nivel 5 y `composer audit` | Aparece un error de tipos o una librería con una vulnerabilidad conocida |
| `api` | Crea una base nueva con 300 actas y 21 solicitudes sintéticas, levanta el sistema y ejecuta la colección Postman con Newman | Falla alguna de las 38 verificaciones; el reporte HTML queda como artefacto `api-newman` |

Los jobs corren en paralelo. Las dependencias de Composer se guardan en caché según `composer.lock`, y
`concurrency` cancela una ejecución anterior de la misma rama si llega un *push* nuevo.

> **Estado:** el flujo se validó localmente paso por paso: suite con cobertura, umbral, `composer audit` y
> la colección Newman sobre una base SQLite recién creada (38/38). En GitHub correrá con el primer *push*
> al repositorio del curso.

## 4. Pruebas de punta a punta en el navegador (E2E)

Las pruebas funcionales de PHPUnit envían peticiones HTTP, pero no abren un navegador: no ejecutan el JavaScript
de las pantallas ni comprueban que los botones y formularios sirvan. Las pruebas E2E usan **Playwright** con
**Chromium** y hacen lo mismo que haría una persona.

| ID | Recorrido | Qué demuestra | Historia / especificación |
|---|---|---|---|
| E2E-01 | Contraseña incorrecta | No deja entrar y muestra un mensaje que no dice qué dato falló | HU de acceso del personal |
| E2E-01 | El asistente inicia sesión y busca un acta por apellidos; luego recarga la página | La búsqueda funciona en la pantalla y la repetición (servida por la caché) muestra la misma acta | HU10 · SPEC-14 |
| E2E-01 | Abrir `/actas` sin sesión | Redirige al inicio de sesión | Seguridad (AC04) |
| E2E-02 | El ciudadano busca su acta con los datos exactos | Pasa al formulario de solicitud con el acta encontrada | HU01 · SPEC-02 |
| E2E-02 | El ciudadano busca un acta que no existe | Ve el aviso de que **no se generó ningún cobro** | HU01 · SPEC-02 |
| E2E-03 | El personal observa una solicitud; el ciudadano abre el enlace del correo en **otra sesión**, ve el motivo y responde | La observación sin motivo se bloquea en el navegador; la respuesta devuelve la solicitud a la bandeja (`OBSERVADA → PENDIENTE`) | HU07 · SPEC-07 |
| E2E-03 | Abrir el enlace con la firma alterada | No da acceso a la solicitud | SPEC-04 |

Cómo está armado (`codigo/tests/e2e`):
- `preparar.js` crea una base **SQLite propia** (`storage/app/e2e/prueba-e2e.sqlite`), la migra, carga 300 actas y
  21 solicitudes sintéticas, y genera el enlace firmado que el ciudadano recibiría por correo. **Nunca toca la base
  del `.env`**: las variables del proceso tienen prioridad, y se niega a correr si la configuración está en caché.
- `servidor.js` levanta el sistema con el servidor de PHP. Un pequeño servidor de Node sirve los archivos
  estáticos y pasa a PHP solo las páginas, una a la vez. En Windows, el servidor de PHP se trababa unos 10 s
  cuando el navegador pedía muchos archivos a la vez.
- Chromium no resuelve ningún dominio externo (fuentes, CDN, pasarela de pago): las pruebas no salen de la máquina.
- Si un recorrido falla, quedan la captura, el video y la traza paso a paso (`npx playwright show-trace`).

Resultado local: **7 de 7 recorridos aprobados en unos 18 s**, repetido dos veces seguidas sin fallos.

## 5. Cómo ejecutarlo y mostrarlo

Desde la carpeta `codigo`:

```powershell
# Suite completa (alrededor de 1 minuto)
php artisan test

# Solo las pruebas unitarias (menos de 2 s)
php artisan test --testsuite=Unit

# Una sola área, por ejemplo la verificación de firmas
php artisan test --filter=CoberturaCriticaTest

# Cobertura con reporte HTML (usa el Xdebug de Laravel Herd, sin modificar php.ini) y lo abre en el navegador
powershell -ExecutionPolicy Bypass -File tests\cobertura.ps1 -Abrir

# Análisis estático
vendor\bin\phpstan analyse --memory-limit=1G

# Pruebas E2E en el navegador (la primera vez: npm install y npx playwright install chromium)
cd tests\e2e
npx playwright test            # agregar --headed para ver el navegador
npx playwright show-report reporte
```

En GitHub, después del *push*: pestaña **Actions** → flujo **CI** → la ejecución más reciente. Abajo, en
**Artifacts**, se descargan `cobertura` (abrir `html/index.html`), `api-newman` (reporte de Postman) y `e2e-playwright`
(abrir `reporte/index.html`).
