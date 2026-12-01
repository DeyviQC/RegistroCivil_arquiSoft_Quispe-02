# SPEC-14 — Caché de la búsqueda del archivo, lista para memoria (Redis)

| Campo | Valor |
|---|---|
| Historias | HU10 |
| Requisitos | RF13 |
| Decisiones | ADR del patrón cache-aside ([03-base-de-datos-y-cache.md](../03-base-de-datos-y-cache.md)) |
| Atributos | AC01 Rendimiento, AC03 Escalabilidad, AC04 Seguridad |
| Estado | ✅ Implementado y probado |

## Objetivo
La búsqueda de actas del personal (`/actas`) repite las mismas consultas muchas veces al día. Cada repetición
filtra con `LIKE` las tres tablas de detalle y cuenta el resultado. Esta especificación guarda ese trabajo en
caché **sin guardar datos personales**. El mismo código funciona con caché en archivos (un servidor) y
con caché **en memoria, Redis** (varios servidores).

## Criterios de aceptación

| ID | Dado | Cuando | Entonces |
|---|---|---|---|
| CA-14.1 | una búsqueda ya hecha | el personal la repite con los mismos filtros (aunque escriba espacios de más) | el sistema no vuelve a filtrar ni a contar en la base: solo lee por id las 15 actas de la página |
| CA-14.2 | una búsqueda guardada en caché | se revisa lo guardado | contiene solo los **ids** de las actas y el **total**; nunca nombres ni DNI |
| CA-14.3 | una búsqueda guardada en caché | se registra un acta nueva o se corrige un nombre | la siguiente búsqueda ya la muestra, sin esperar a que caduque |
| CA-14.4 | un cambio dentro de una transacción | la transacción se revierte | la caché no se renueva; si se confirma, se renueva después del commit |
| CA-14.5 | `CACHE_STORE=redis` | se ejecutan las pruebas de caché | pasan igual que con archivos (trabajo «Caché en memoria (Redis)» del CI) |

## Reglas de negocio
- En la caché solo se guardan **ids y totales**. Los datos de cada acta se leen siempre de la base, así que
  una corrección se ve al instante.
- Toda escritura en `actas`, `acta_nacimientos`, `acta_matrimonios` o `acta_defunciones` renueva **todas** las
  búsquedas guardadas, cambiando un número de versión. No hace falta saber qué búsquedas quedaron viejas.
- Las cargas masivas (`pruebas:generar-datos`) no disparan eventos de modelo: renuevan la versión a mano.
- La caducidad de 5 minutos es solo una red de seguridad.

## Diseño técnico
| Capa | Componentes |
|---|---|
| Negocio | `ActaService::buscar()`: normaliza los filtros, pide ids y total a la caché y luego carga las actas por id |
| Caché | `CacheConsultas::busquedaArchivo()`, `claveBusqueda()`, constante `ARCHIVO` (versión) y `olvidar()` con `DB::afterCommit` |
| Persistencia | Eventos `saved` y `deleted` de `Acta` y del rasgo `Concerns\RenuevaBusquedaArchivo` en los modelos de detalle |
| Configuración | `CACHE_STORE=file` en un solo servidor; `CACHE_STORE=redis` con varios (Sprint 3). Se usa la caché de Laravel, sin librerías extra |
| CI | Trabajo `cache-redis` en `.github/workflows/ci.yml`, con un servicio `redis:7` |

Clave de cada búsqueda: `consultas:archivo:{versión}:{sha1(filtros|página)}`.

## Tareas técnicas
- ✅ Separar la consulta (`consultaArchivo()`) de la paginación, con desempate por `id` para páginas estables.
- ✅ Guardar ids y total, y cargar las actas por clave primaria.
- ✅ Renovar la versión al escribir actas y sus detalles, y en las cargas masivas.
- ✅ Pruebas en `CacheConsultasTest` y trabajo de Redis en el CI.
- ✅ Protección en `tests/TestCase.php`: las pruebas se niegan a correr con la configuración en caché, para no
  reiniciar una base real.

## Verificación
| Criterio | Prueba |
|---|---|
| CA-14.1, CA-14.2 | `CacheConsultasTest::test_la_busqueda_del_archivo_se_sirve_de_cache_sin_guardar_datos_personales` |
| CA-14.3 | `CacheConsultasTest::test_un_acta_nueva_o_un_nombre_corregido_aparecen_en_la_busqueda_al_instante` |
| CA-14.4 | `CacheConsultasTest::test_la_busqueda_solo_se_renueva_cuando_el_cambio_se_confirma` |
| CA-14.5 | Trabajo `Caché en memoria (Redis)` de GitHub Actions |

## Medición
Base `registro_civil_carga` con **50 000 actas**, caché en archivos, mismo portátil del Sprint 2. Se tomó la
primera búsqueda (sin caché) y la mediana de 20 repeticiones (con caché):

| Búsqueda | Resultados | Sin caché | Con caché |
|---|---:|---:|---:|
| Por nombre «QUISPE» | 3 978 | 323 ms | **12 ms** (unas 26 veces menos) |
| Nacimientos de 1990 | 208 | 50 ms | **11 ms** |
| Sin filtros (primera página) | 50 000 | 33 ms | **13 ms** |

Con caché, el tiempo que queda es casi todo la lectura de las 15 actas de la página por su clave primaria.

## Fuera de alcance
La caché del portal ciudadano: sus búsquedas son por DNI y datos personales, y no se guardan en caché a propósito.
