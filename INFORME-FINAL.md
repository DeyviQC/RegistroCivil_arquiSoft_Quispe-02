# Informe final — Sistema de Registro Civil

| Dato | Valor |
|---|---|
| Curso | Laboratorio de Arquitectura de Software (IS488) — UNSCH |
| Estudiante | Quispe Chavez Deyvi Aderly |
| Docente | Lizbeth Jaico Quispe |
| Caso | Registro Civil de la Municipalidad Distrital de Andrés Avelino Cáceres Dorregaray (Ayacucho) |
| Portal ciudadano en producción | **https://www.registrocivildemo.live** |
| Repositorio | https://github.com/DeyviQC/RegistroCivil_arquiSoft_Quispe-02 |
| Fecha | 15 de diciembre de 2026 |

Este informe documenta el sistema completo: problema, requisitos, arquitectura, implementación, pruebas,
calidad, despliegue y conclusiones. La [sección 12](#12-evidencia-por-criterio-de-evaluación) relaciona cada
uno de los 16 criterios de evaluación con su evidencia en el repositorio.

---

## 1. Resumen

El sistema digitaliza el archivo de actas de nacimiento, matrimonio y defunción de la municipalidad y permite al
ciudadano pedir una copia por internet, sin crear una cuenta. El ciudadano:

1. busca su acta sin costo;
2. confirma su identidad y su correo con un código;
3. paga (Mercado Pago en modo de pruebas);
4. sigue su solicitud hasta recibir el documento firmado.

El personal revisa la solicitud, la observa, la aprueba o la rechaza, firma el documento y lo entrega.

| Indicador | Valor |
|---|---|
| Arquitectura | Monolito modular por capas (MVC + servicios), con despliegue híbrido: portal en la nube y panel en el servidor municipal |
| Tecnología | Laravel 12, PHP 8.4, MySQL 8.4, Docker, Azure Container Apps, Cloudflare |
| Especificaciones SDD | 14 (SPEC-01 a SPEC-14), cada criterio de aceptación enlazado a su prueba |
| Pruebas automáticas | **221 PHPUnit** (21 unitarias y 200 de integración, 1923 verificaciones), **7 recorridos E2E** con Playwright y **18 peticiones de API** con Newman |
| Cobertura de líneas | 84 % (el CI exige al menos 80 %) |
| Integración continua | GitHub Actions con 6 trabajos; despliegue continuo a Azure con OIDC |
| Carga (k6) | Sprint 2: meta p95 ≤ 2 s cumplida hasta **250 usuarios** sobre 50 000 actas. Sprint 3: **0 errores en 6485 solicitudes** con 50 usuarios sobre el portal publicado |
| Costo mensual del despliegue | ≈ 3–5 USD (crédito de Azure for Students); dominio, DNS y Worker a 0 USD |

---

## 2. Problema y objetivo

**Problema.** El archivo de actas de la municipalidad estaba en papel y en carpetas digitales sueltas. Para
obtener una copia, el ciudadano tenía que ir en persona, esperar a que el personal buscara el acta a mano y
volver otro día para recogerla. No había forma de saber en qué estado estaba un pedido. Tampoco quedaba registro
de quién consultó o modificó un acta.

**Objetivo.** Construir un sistema que:

- guarde el archivo de actas de forma ordenada, con búsqueda rápida y sin permitir que un acta archivada se altere;
- permita al ciudadano pedir y pagar su copia por internet y seguir su avance;
- dé al personal una bandeja de trabajo con reglas claras de revisión, firma y entrega;
- deje auditoría de cada operación y proteja los datos personales.

**Alcance.** Actas de nacimiento, matrimonio y defunción; filiación de nacimientos; trámite público de copias;
pagos de prueba; firma y entrega; usuarios, roles, auditoría, reportes, respaldos y API REST.

**Fuera del alcance.** La firma integrada con PeruFirma y la pasarela de pago real necesitan convenios y cuentas de
la municipalidad. El código ya tiene los adaptadores, y Mercado Pago funciona en modo de pruebas.

---

## 3. Requisitos

| Documento | Contenido |
|---|---|
| [Actores](analisis-de-sistema/01-actores.md) | Ciudadano, asistente y administrador; sistemas externos: correo, APIsPerú, Mercado Pago y PeruFirma |
| [Historias de usuario](analisis-de-sistema/02-historias-del-usuario.md) | Historias con criterios de aceptación |
| [Requisitos funcionales](analisis-de-sistema/03-requisitos-funcionales.md) | Requisitos agrupados por módulo |
| [Atributos de calidad](analisis-de-sistema/04-atributos-de-calidad.md) | Rendimiento, disponibilidad, escalabilidad, seguridad, integridad, trazabilidad, mantenibilidad y recuperabilidad |
| [Restricciones](analisis-de-sistema/05-restricciones.md) | Aplicación web con Laravel y MySQL, firma externa con PeruFirma, pagos solo en sandbox, conservación del acta original y límites de alcance (sin modificar registros oficiales ni procesos judiciales) |
| [Drivers arquitectónicos](analisis-de-sistema/06-driver-arquitectonicos.md) | Los requisitos que más condicionan la arquitectura |

---

## 4. Análisis y diseño

- **Escenarios de calidad** medibles, cada uno con estímulo, respuesta y meta:
  [08-escenarios-atributos-calidad.md](analisis-de-sistema/08-escenarios-atributos-calidad.md).
- **32 decisiones de arquitectura (ADR)**, cada una con el driver que la motiva y los archivos que la
  implementan: [07-decisiones-arquitectonicas.md](analisis-de-sistema/07-decisiones-arquitectonicas.md).
- **Diseño interno:** [módulos](diseño-de-software/diseño-interno/diseño-interno-de-modulos.md),
  [principios](diseño-de-software/diseño-interno/principios-de-diseño.md) y
  [patrones](diseño-de-software/diseño-interno/patrones-de-diseño.md).
- **Base de datos:** [diagrama entidad-relación y descripción](sprint-2/base-de-datos/README.md) y
  [`schema.sql`](sprint-2/base-de-datos/schema.sql).

Decisiones de diseño que más pesaron:

| Decisión | Por qué |
|---|---|
| Actas inmutables | Un acta archivada no se edita ni se borra. Solo la filiación admite correcciones, con historial y versión |
| Datos personales cifrados e índice ciego del DNI | Una copia robada de la base no expone el DNI ni el nombre de quien solicita |
| Máquina de estados con bloqueo optimista | Dos personas no pueden decidir la misma solicitud a la vez |
| Pago idempotente | Un reintento o una notificación repetida nunca cobra dos veces |
| Contrato `ContrastadorIdentidad` | El portal no depende de un proveedor concreto (ApisPeru, Decolecta): se cambia en una línea |
| Caché que nunca guarda datos personales | La caché puede vivir en otro servidor (Redis) sin ampliar la superficie de datos sensibles |

---

## 5. Arquitectura

### 5.1 Alto nivel

**Estilo:** monolito modular por capas (presentación, control, negocio, persistencia), con cinco módulos
funcionales. Un monolito es más simple de operar para una municipalidad pequeña y un solo desarrollador; las capas
y los módulos permiten separar piezas más adelante.
Ver [estilo](arquitectura/estilo-arquitectonico.md), [enfoque](arquitectura/enfoque-arquitectonico.md) y
[componentes](arquitectura/componentes-arquitectonicos.md).

| Módulo | Responsabilidad |
|---|---|
| 1. Archivo y Actas | Registro, búsqueda, PDF con hash SHA-256, incidencias |
| 2. Filiación y Parentesco | Datos de padres en nacimientos, cruce de parentesco, historial de revisiones |
| 3. Trámites Públicos y Pagos | Portal ciudadano, código por correo, contraste de identidad, Mercado Pago |
| 4. Firma y Entrega | Validación del PDF firmado, publicación y canales de entrega |
| 5. Seguridad y Auditoría (transversal) | Usuarios, roles, políticas de acceso, auditoría, reportes |

**Modelo C4:** [nivel 1, contexto](modelo-c4/Nivel1-DiagramadeContextodelSistema.md) y
[nivel 2, contenedores](modelo-c4/Nivel2-DiagramadeContenedores.md).

**Despliegue híbrido (ADR-032).** La misma aplicación corre en dos modos (`APP_MODO`):

```
 Ciudadano (internet)                                     Personal de Registro Civil
        │                                                 (red de la municipalidad)
        ▼                                                          │
 Cloudflare: DNS, HTTPS, Worker  (www.registrocivildemo.live)      ▼
        │                                                Servidor municipal (laptop)
        ▼                                                APP_MODO=completo
 Azure Container Apps ─ portal  (APP_MODO=portal, 0 a 5)  panel · firma · respaldo
 Azure Container Apps ─ worker  (cola, tareas)            Redis local (caché del panel)
        │                         │                                │
        ▼                         ▼                                ▼
 Azure Database for MySQL (TLS) ◄─────────────────────────────────┤
 Azure Blob Storage "documentos" ◄────────────────────────────────┘
```

El trámite público está en internet y escala solo. El archivo de actas, la firma y la administración nunca se
exponen: en la nube **no existen** `/login` ni el panel, y el despliegue lo comprueba en cada publicación.

### 5.2 Bajo nivel

- **Modelo C4:** [nivel 3, componentes](modelo-c4/Nivel3-Diagrama-de-Componentes.md) y
  [nivel 4, código](modelo-c4/Nivel4-DiagramadeCodigo.md).
- **SOLID y patrones en el código** (Service Layer, máquina de estados, Observer, Adapter, Chain of
  Responsibility, Command, bloqueo optimista, clave de idempotencia, índice ciego):
  [04-solid-y-patrones.md](sprint-2/04-solid-y-patrones.md).
- **API REST** versionada (`/api/v1`) con OpenAPI y Swagger: [01-api-rest.md](sprint-2/01-api-rest.md) y
  [`openapi.yaml`](codigo/docs/api/openapi.yaml).

---

## 6. Desarrollo basado en especificaciones (SDD)

Cada funcionalidad empezó por una especificación con criterios *Dado / Cuando / Entonces*, el diseño técnico y una
tabla de verificación criterio → prueba. Recién entonces se escribió el código, y la funcionalidad se dio por
terminada cuando todas sus pruebas pasaban.

[14 especificaciones](sprint-2/02-especificaciones/README.md): registro de actas, consulta del archivo, revisión
de filiación, solicitud pública, pago, seguimiento y subsanación, atención y decisión, firma y entrega, canales
de entrega, usuarios y auditoría, reportes, API REST, operación y respaldo, y caché de búsqueda.

---

## 7. Pruebas

| Tipo | Herramienta | Cantidad | Dónde |
|---|---|---|---|
| Unitarias | PHPUnit | 21 | [`codigo/tests/Unit`](codigo/tests/Unit): máquina de estados, índice ciego del DNI, cruce de parentesco, validación de PDF, claves de caché |
| Integración | PHPUnit (SQLite y MySQL) | 200 | [`codigo/tests/Feature`](codigo/tests/Feature): flujos HTTP completos, permisos, pagos, concurrencia, despliegue |
| Punta a punta (E2E) | Playwright + Chromium | 7 recorridos | [`codigo/tests/e2e`](codigo/tests/e2e): acceso y búsqueda del personal, búsqueda del ciudadano, ciclo observación → respuesta con dos sesiones |
| API | Postman + Newman | 18 peticiones, 38 verificaciones | [`codigo/tests/api`](codigo/tests/api) |
| Seguridad | Postman (matriz de autorización) + OWASP ZAP + `composer audit` | 42 casos | [AC04](codigo/docs/calidad/AC04-seguridad.md) |
| Carga | k6 | Ver sección 9 | [`codigo/tests/carga`](codigo/tests/carga) |
| Análisis estático | PHPStan (Larastan) nivel 5 | 0 errores | [AC07](codigo/docs/calidad/AC07-mantenibilidad.md) |

Estrategia y cobertura: [05-pruebas-cobertura-y-ci.md](sprint-2/05-pruebas-cobertura-y-ci.md). Plan y resultados
de los ocho atributos de calidad: [PLAN-PRUEBAS-CALIDAD.md](codigo/docs/calidad/PLAN-PRUEBAS-CALIDAD.md).

| Atributo | Meta | Resultado |
|---|---|---|
| AC01 Rendimiento | p95 < 1 s con 20 usuarios | Cumple |
| AC02 Disponibilidad | Ningún fallo externo aprueba, cobra ni entrega por error | Cumple: 17 de 17 fallos controlados |
| AC03 Escalabilidad | p95 ≤ 2× AC01 con 50 usuarios y 50 000 actas | Parcial en un solo equipo; capacidad de 250 usuarios en la carga progresiva |
| AC04 Seguridad | 100 % de accesos no autorizados rechazados; ZAP sin alertas altas | Cumple: 0 alertas altas confirmadas |
| AC05 Integridad | Con decisiones simultáneas solo una se aplica | Cumple: 50 decisiones simultáneas, 5 aplicadas y 45 rechazadas, 0 inesperadas |
| AC06 Trazabilidad | Cada operación deja responsable, acción y fecha | Cumple |
| AC07 Mantenibilidad | PHPStan sin errores; todas las pruebas pasan en el CI | Cumple |
| AC08 Recuperabilidad | Restauración < 30 min y hashes correctos | Cumple: restauración en 11 s con 50 000 actas |

---

## 8. Interfaz y experiencia de usuario

- **Portal ciudadano** en cuatro pasos visibles (buscar, verificar, pagar, recibir), sin crear cuenta: el acceso es
  con un código enviado al correo. Los mensajes dicen siempre qué pasó y qué sigue; por ejemplo, «no se ha
  generado ningún cobro» si algo falla antes del pago.
- **Seguimiento** del trámite con su estado y, si la solicitud fue observada, la opción de responder y subir el
  sustento.
- Identidad visual de la municipalidad (escudo como ícono de pestaña, foto de la plaza en la portada) y botón
  flotante de **WhatsApp** para orientación.
- **Panel del personal** con bandeja por estados, contadores, búsqueda del archivo y fichas de cada acta.
- Los recorridos E2E usan las mismas pantallas que una persona, así que un cambio que rompa la interfaz rompe el CI.

Detalle: [PORTAL-CIUDADANO.md](codigo/docs/PORTAL-CIUDADANO.md),
[PORTAL-CLIENTE-INTERFAZ.md](codigo/docs/PORTAL-CLIENTE-INTERFAZ.md) y
[SISTEMA-INTERFACES.md](codigo/docs/SISTEMA-INTERFACES.md).

---

## 9. Escalabilidad y rendimiento

### 9.1 Frontend y backend

- **Sin estado en el servidor web:** sesiones, caché, límites de intentos y bloqueos van en la base de datos
  compartida. Por eso el portal corre en **varias instancias** a la vez.
- **Autoescalado:** Azure Container Apps levanta de 0 a 5 instancias del portal según las solicitudes simultáneas
  (50 por instancia).
- **Trabajo pesado fuera del pedido web:** los correos salen por una **cola** en la base de datos que procesa el
  *worker* cada minuto, con 3 reintentos y limpieza de los fallidos.
- **Borde de red:** Cloudflare entrega el dominio y el certificado HTTPS y fuerza HTTPS en todas las peticiones.

### 9.2 Base de datos

- Índices revisados con `EXPLAIN` y consultas reescritas para usarlos. Algunas no escalaban porque envolvían
  columnas indexadas en funciones.
- Medición con **50 000 actas** sintéticas.
- MySQL gestionado en Azure (servidor flexible) con TLS obligatorio, compartido por la nube y el panel.
- Resúmenes y búsquedas repetidas servidos desde la caché (sección 10).

Detalle: [03-base-de-datos-y-cache.md](sprint-2/03-base-de-datos-y-cache.md) y
[AC03](codigo/docs/calidad/AC03-escalabilidad.md).

### 9.3 Pruebas de carga con k6

| Prueba | Dónde | Resultado |
|---|---|---|
| Carga progresiva de 50 a 2 000 usuarios, 50 000 actas (Sprint 2, un solo equipo) | [resultados y gráficos](sprint-2/resultados/README.md) | p95 ≤ 2 s **hasta 250 usuarios**; quiebre cerca de 500. A 2 000 usuarios no se cae ni da errores, pero no cumple la meta de tiempo |
| Concurrencia de decisiones (AC05) | [AC05](codigo/docs/calidad/AC05-integridad.md) | 50 decisiones simultáneas: 5 aplicadas, 45 rechazadas, 0 inesperadas |
| Portal publicado, 50 usuarios (Sprint 3) | [evidencias del Sprint 3](sprint-3/evidencias/README.md) | Por el dominio: **0 errores en 6485 solicitudes**, mediana 161 ms. El p95 de las páginas HTML fue de 1,9–2,0 s, por encima de la meta de 1,5 s, por el arranque en frío de las instancias nuevas |

---

## 10. Caché

Patrón **cache-aside** con invalidación en el punto de escritura (ADR-030; [SPEC-14](sprint-2/02-especificaciones/SPEC-14-cache-de-busqueda.md)).

- **Qué se guarda:** el panel principal, el resumen de la bandeja y la búsqueda del archivo. Solo ids y totales,
  nunca nombres ni DNI.
- **Cuándo se borra:** en los eventos del modelo `Acta` y en `TramitePublico::transicionar()`, después del
  *commit*. El tiempo de vida solo es una red de seguridad.
- **Dónde vive:**
  - *Nube:* caché en la base de datos, compartida por todas las instancias del portal y por el panel. Así, cuando
    el portal confirma un pago, el contador «Por atender» del panel se actualiza al instante.
  - *Panel:* **Redis 8.8** en el servidor municipal para lo que solo usa el personal (`CACHE_PANEL_STORE=redis`).
    Si Redis se cae, `CacheConsultas::nombreLocal()` cambia solo a caché en archivo y el panel sigue funcionando.
- **Efecto medido:** la búsqueda por «QUISPE» baja de 323 ms a 12 ms; el panel, de 16,8 ms a 0,2 ms; el resumen
  de la bandeja, de 94,5 ms a 0,1 ms, con 50 000 actas.
- **Pruebas:** `CacheConsultasTest` corre en el CI dos veces: con la caché normal y con `CACHE_STORE=redis`
  contra un Redis real.

---

## 11. Despliegue

### 11.1 Dominio, DNS y CDN

| Pieza | Detalle |
|---|---|
| Dominio | `registrocivildemo.live`, gratis por un año con el GitHub Student Developer Pack (Name.com), con renovación automática apagada |
| DNS | Cloudflare (plan Free), nameservers `bob.ns.cloudflare.com` y `hera.ns.cloudflare.com` |
| HTTPS | Certificado de Cloudflare, **Always Use HTTPS** activo y cifrado **Full** hasta Azure |
| Worker | `portal-registro-civil`: el entorno Express de Azure **no admite dominios propios**, así que el Worker reenvía el dominio al portal y cambia en las respuestas la dirección de Azure por la del dominio |
| Redirecciones | `registrocivildemo.live` → `https://www.registrocivildemo.live` (301); `http://` → `https://` |

Detalle, comprobaciones y limitaciones: [02-dominio-y-cloudflare.md](sprint-3/02-dominio-y-cloudflare.md).

### 11.2 Nube

Recursos, variables, costos y paso a paso: [01-despliegue-en-azure.md](sprint-3/01-despliegue-en-azure.md).

### 11.3 CI/CD

| Flujo | Qué hace |
|---|---|
| [`ci.yml`](.github/workflows/ci.yml) | En cada *push* y PR, 6 trabajos: PHPUnit en SQLite (con cobertura mínima del 80 %), PHPUnit en MySQL, caché con Redis, E2E con Playwright, análisis estático (PHPStan y `composer audit`) y API con Newman. Publica como artefactos los reportes de cobertura, Playwright y Newman |
| [`despliegue.yml`](.github/workflows/despliegue.yml) | Al llegar a `main` con el CI en verde: construye la imagen Docker, la publica en GitHub Container Registry, entra en Azure con **OIDC** (sin contraseñas guardadas), actualiza el portal y el *worker*, y comprueba que `/up` y `/tramite` responden y que `/login` da **404** en la nube |

---

## 12. Evidencia por criterio de evaluación

| N° | Criterio | Evidencia |
|---|---|---|
| 1 | Identificación del problema y requerimientos | [Sección 2](#2-problema-y-objetivo) y [sección 3](#3-requisitos): actores, historias de usuario, requisitos funcionales, atributos de calidad y restricciones |
| 2 | Análisis y diseño del sistema | [Sección 4](#4-análisis-y-diseño): escenarios de calidad, 32 ADR, diseño interno, modelo de datos |
| 3 | Arquitectura de bajo y alto nivel | [Sección 5](#5-arquitectura): estilo, módulos, C4 niveles 1 a 4, despliegue híbrido, SOLID y patrones, API REST |
| 4 | Desarrollo basado en SDD | [Sección 6](#6-desarrollo-basado-en-especificaciones-sdd): 14 especificaciones con criterios enlazados a pruebas |
| 5 | Pruebas unitarias e integración | [Sección 7](#7-pruebas): 221 pruebas PHPUnit (21 unitarias, 200 de integración), cobertura del 84 %, en SQLite y MySQL |
| 6 | Pruebas End to End | [Sección 7](#7-pruebas): 7 recorridos Playwright en el CI con reporte HTML |
| 7 | Interfaz y experiencia de usuario | [Sección 8](#8-interfaz-y-experiencia-de-usuario) y el portal en https://www.registrocivildemo.live |
| 8 | Escalabilidad del frontend y backend | [Sección 9.1](#91-frontend-y-backend): sin estado, autoescalado de 0 a 5 instancias, cola y *worker*, Cloudflare |
| 9 | Escalabilidad de base de datos | [Sección 9.2](#92-base-de-datos): índices con `EXPLAIN`, 50 000 actas, MySQL gestionado, caché |
| 10 | Dominio/subdominio, DNS y CDN | [Sección 11.1](#111-dominio-dns-y-cdn): `registrocivildemo.live` en Cloudflare con HTTPS y Worker |
| 11 | Implementación de caché | [Sección 10](#10-caché): cache-aside, caché compartida en la nube, Redis en el panel con respaldo a archivo |
| 12 | CI/CD | [Sección 11.3](#113-cicd): 6 trabajos de CI y despliegue continuo a Azure con OIDC |
| 13 | Pruebas de carga k6 | [Sección 9.3](#93-pruebas-de-carga-con-k6): carga progresiva hasta 2 000 usuarios, concurrencia y portal publicado |
| 14 | Código fuente y base de datos en GitHub | Código en [`codigo/`](codigo), 27 migraciones en [`codigo/database/migrations`](codigo/database/migrations), [`schema.sql`](sprint-2/base-de-datos/schema.sql) y diagrama entidad-relación |
| 15 | Informe final | Este documento |
| 16 | Presentación y dominio del tema | Presentación de la exposición y demostración en vivo del portal publicado y del panel |

---

## 13. Limitaciones y trabajo futuro

| Limitación | Efecto | Cómo se resolvería |
|---|---|---|
| Azure Express no admite dominio propio | Hace falta el Worker de Cloudflare, y Laravel ve la IP de Cloudflare en vez de la del ciudadano: los límites por IP se cuentan por nodo de Cloudflare | Pasar a un entorno de Container Apps con perfiles de carga, poner el dominio directo y la lista de IP de Cloudflare en `PROXIES_CONFIABLES` |
| Arranque en frío del portal (mínimo 0 instancias) | El p95 de las páginas HTML sube a ~2 s cuando la carga crece de golpe | Fijar 1 instancia mínima (más costo) y cachear en Cloudflare `/css`, `/js`, `/img` y `/vendor` |
| Panel con base remota | El panel municipal consulta MySQL en Chile (~120 ms por viaje) | Ya mitigado con conexión persistente, sesiones en archivo y caché local en Redis |
| PeruFirma integrada y pasarela real | Se firma con un PDF validado y se paga en modo de pruebas | Convenio y cuentas de la municipalidad; los adaptadores ya existen |
| Réplica de lectura | Con 50 000 actas un solo MySQL alcanza | Conexión de lectura (`read`) de Laravel hacia una réplica para búsqueda y reportes |
| Dominio por un año | Vence el 12/12/2027 | Renovarlo o usar un subdominio institucional de la municipalidad |

---

## 14. Conclusiones

1. Un **monolito modular por capas** fue suficiente para todo el alcance y más simple de operar que varios
   servicios. Lo que permitió escalar el portal no fue partir el código, sino **quitar el estado del servidor
   web**: sesiones, caché y bloqueos en la base compartida.
2. El **despliegue híbrido** separa lo que debe ser público de lo que no. El ciudadano tiene el portal 24/7 en la
   nube y el archivo de actas, la firma y la administración nunca quedan expuestos a internet.
3. Escribir primero la **especificación** y su tabla criterio → prueba hizo que cada funcionalidad tuviera una
   definición verificable de «terminado». Las 221 pruebas, los 7 recorridos E2E y el CI la mantienen.
4. Las mediciones mostraron límites reales y quedaron documentadas tal cual: 250 usuarios en un solo equipo y un
   p95 de ~2 s en el portal publicado por el arranque en frío. En los dos casos se conoce la causa y la solución.
5. Todo el despliegue cuesta **3–5 USD al mes**: Azure for Students, el dominio del Student Pack y Cloudflare
   gratis. Es viable para una municipalidad pequeña.

---

## 15. Cómo verificarlo

- **Portal:** https://www.registrocivildemo.live (salud: `/api/v1/salud`).
- **CI y despliegue:** pestaña **Actions** del repositorio, flujos **CI** y **Despliegue**.
- **Localmente**, desde `codigo/`:

```powershell
php artisan test                               # 221 pruebas
vendor\bin\phpstan analyse --memory-limit=1G   # análisis estático
cd tests\e2e; npx playwright test              # 7 recorridos E2E
k6 run -e BASE=https://www.registrocivildemo.live tests\carga\sprint3-portal-desplegado.js
```

Guía detallada para ejecutar y mostrar cada prueba:
[GUIA-EJECUCION.md](codigo/docs/calidad/GUIA-EJECUCION.md).
