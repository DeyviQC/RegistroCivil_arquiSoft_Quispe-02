# Cierre del Sprint 2 — estado de avance

| Dato | Valor |
|---|---|
| Curso | Laboratorio de Arquitectura de Software (IS488) — UNSCH |
| Estudiante | Quispe Chavez Deyvi Aderly |
| Docente | Lizbeth Jaico Quispe |
| Caso | Registro Civil de la Municipalidad Distrital de Andrés Avelino Cáceres Dorregaray |
| Cubre | Sprint 1 (análisis, arquitectura y diseño) y Sprint 2 (código, pruebas, calidad, caché y CI) |

> **Esto no es el informe final.** Es una foto del avance al terminar el Sprint 2. El informe final se
> escribe al concluir el proyecto, después del Sprint 3 (despliegue). Documentará el sistema completo:
> objetivo, alcance, arquitectura, implementación, pruebas, despliegue y conclusiones.

Este documento compara el avance con los 16 criterios de evaluación. Para cada uno dice qué se hizo hasta
ahora, dónde está la evidencia y qué falta. Lo marcado ⚠️ o ⏳ corresponde al Sprint 3.

## 1. Resumen

El sistema digitaliza el archivo de actas de nacimiento, matrimonio y defunción de la municipalidad, y permite
al ciudadano pedir una copia por internet. El ciudadano busca su acta sin costo, confirma su identidad y su
correo, paga (Mercado Pago en modo de pruebas) y sigue su solicitud. El personal revisa la solicitud, la
observa, la aprueba o la rechaza, firma el documento y lo entrega.

| Indicador | Valor |
|---|---|
| Arquitectura | Monolito modular por capas (MVC + servicios), Laravel 12, PHP 8.4, MySQL |
| Especificaciones SDD | 14 (SPEC-01 a SPEC-14), cada criterio de aceptación enlazado a su prueba |
| Pruebas automáticas | **195 PHPUnit** (18 unitarias y 177 de integración), **7 recorridos E2E** en el navegador y 18 peticiones de API con Newman |
| Cobertura de líneas | 84,15 % (mínimo exigido en el CI: 80 %) |
| Carga | k6 de 50 a 2 000 usuarios sobre 50 000 actas: la meta p95 ≤ 2 s se cumple **hasta 250 usuarios**; quiebre cerca de 500 |
| CI | GitHub Actions con 5 trabajos: PHPUnit en SQLite y en MySQL, caché en Redis, E2E, análisis estático y API |

## 2. Avance frente a los criterios de evaluación

Leyenda: ✅ cubierto hasta ahora · ⚠️ cubierto en parte · ⏳ pendiente (Sprint 3 o cierre del proyecto).

| N° | Criterio | Estado | Evidencia |
|---|---|---|---|
| 1 | Problema y requerimientos | ✅ | [Actores](../analisis-de-sistema/01-actores.md), [historias de usuario](../analisis-de-sistema/02-historias-del-usuario.md), [requisitos funcionales](../analisis-de-sistema/03-requisitos-funcionales.md), [restricciones](../analisis-de-sistema/05-restricciones.md) |
| 2 | Análisis y diseño | ✅ | [Atributos de calidad](../analisis-de-sistema/04-atributos-de-calidad.md), [drivers](../analisis-de-sistema/06-driver-arquitectonicos.md), [ADR](../analisis-de-sistema/07-decisiones-arquitectonicas.md), [escenarios](../analisis-de-sistema/08-escenarios-atributos-calidad.md), [diseño interno](../diseño-de-software/diseño-interno/) |
| 3 | Arquitectura de alto y bajo nivel | ✅ | Alto nivel: [estilo](../arquitectura/estilo-arquitectonico.md), [enfoque](../arquitectura/enfoque-arquitectonico.md), [componentes](../arquitectura/componentes-arquitectonicos.md), C4 niveles [1](../modelo-c4/Nivel1-DiagramadeContextodelSistema.md) y [2](../modelo-c4/Nivel2-DiagramadeContenedores.md). Bajo nivel: C4 niveles [3](../modelo-c4/Nivel3-Diagrama-de-Componentes.md) y [4](../modelo-c4/Nivel4-DiagramadeCodigo.md), [SOLID y patrones en el código](04-solid-y-patrones.md) |
| 4 | Desarrollo basado en especificaciones (SDD) | ✅ | [14 especificaciones](02-especificaciones/README.md) con criterios *Dado / Cuando / Entonces*, diseño técnico y tabla de verificación criterio → prueba |
| 5 | Pruebas unitarias y de integración | ✅ | Unitarias: [`codigo/tests/Unit`](../codigo/tests/Unit) (máquina de estados, huella del DNI, cruce de parentesco, validación de PDF, claves de caché). Integración: [`codigo/tests/Feature`](../codigo/tests/Feature). Estrategia y cobertura: [05-pruebas-cobertura-y-ci.md](05-pruebas-cobertura-y-ci.md) |
| 6 | Pruebas de punta a punta (E2E) | ✅ | [`codigo/tests/e2e`](../codigo/tests/e2e): Playwright con Chromium. Cubre el acceso y la búsqueda del personal, la búsqueda del ciudadano, y el ciclo observación → respuesta con dos sesiones. Detalle en la [sección 4](05-pruebas-cobertura-y-ci.md#4-pruebas-de-punta-a-punta-en-el-navegador-e2e) |
| 7 | Interfaz y experiencia de usuario | ✅ | Portal ciudadano en 4 pasos con asistente guiado, avisos claros («no se ha generado ningún cobro») y panel del personal con bandeja. Vistas en `codigo/resources/views`; los recorridos E2E las usan tal como las vería una persona |
| 8 | Escalabilidad del frontend y backend | ⚠️ | Backend que no guarda estado en el servidor web: las sesiones van a la base de datos y la caché pasa a Redis cambiando una variable, así que admite varias instancias. Medido con k6: [06-atributos-de-calidad.md](06-atributos-de-calidad.md). **Falta:** servir los archivos estáticos desde una CDN (criterio 10) y el escalado horizontal con balanceador para pasar de 250 usuarios |
| 9 | Escalabilidad de la base de datos | ⚠️ | Índices revisados con `EXPLAIN`, consultas corregidas para usar sus índices, caché de los resúmenes y de la búsqueda, y medición con 50 000 actas: [03-base-de-datos-y-cache.md](03-base-de-datos-y-cache.md). **Propuesta, no implementada:** réplica de lectura para la búsqueda y los reportes, y pool de conexiones (ver §4) |
| 10 | Dominio o subdominio, DNS y CDN | ⏳ | El sistema no está publicado en internet. Requiere una cuenta de Cloudflare y un dominio o subdominio a nombre del estudiante o de la municipalidad (ver §4) |
| 11 | Implementación de caché | ✅ | Patrón *cache-aside* en el panel, la bandeja y la búsqueda del archivo ([SPEC-14](02-especificaciones/SPEC-14-cache-de-busqueda.md)). En la búsqueda por «QUISPE» el tiempo baja de **323 ms a 12 ms**. La caché solo guarda ids y totales, nunca nombres ni DNI. Funciona igual en memoria con **Redis**, comprobado en el CI |
| 12 | CI/CD | ⚠️ | **CI ✅**: [`.github/workflows/ci.yml`](../.github/workflows/ci.yml) con 5 trabajos y artefactos (cobertura, Newman, Playwright). **CD ⏳**: el despliegue automático necesita un servidor y sus credenciales |
| 13 | Pruebas de carga con k6 | ✅ | [Scripts](../codigo/tests/carga), [resultados y gráficos](resultados/README.md), [evidencias](evidencias). La meta p95 ≤ 2 s se cumple con **250 usuarios**. A 2 000 usuarios la aplicación no se cae ni da errores, pero **no** cumple la meta de tiempo en un solo equipo |
| 14 | Código y base de datos en GitHub | ✅ | Código en [`codigo/`](../codigo). Base: [26 migraciones](../codigo/database/migrations), [`schema.sql`](base-de-datos/schema.sql) sin datos y [diagrama entidad-relación](base-de-datos/README.md) |
| 15 | Informe final | ⏳ | Se escribe al concluir el proyecto, después del Sprint 3. Documentará todo el sistema, no un sprint |
| 16 | Presentación y dominio del tema | ✅ | Presentación con guion por diapositiva: problema, arquitectura, demostración y resultados de cada escenario de calidad |

## 3. Decisiones de arquitectura que más pesaron

| Decisión | Por qué | Evidencia |
|---|---|---|
| Monolito modular por capas, no microservicios | Un equipo de una persona y una municipalidad pequeña: menos piezas que operar. Las capas permiten separar módulos más adelante | [estilo-arquitectonico.md](../arquitectura/estilo-arquitectonico.md) |
| Actas inmutables | Un acta archivada no se edita ni se borra. Solo la filiación tiene correcciones, con historial y versión | [SPEC-01](02-especificaciones/SPEC-01-registro-de-actas.md), [SPEC-03](02-especificaciones/SPEC-03-revision-de-filiacion.md) |
| Datos personales cifrados e índice ciego del DNI | Una copia robada de la base no expone el DNI ni el nombre de quien solicita | [SPEC-04](02-especificaciones/SPEC-04-solicitud-publica.md), prueba `IndiceCiegoDniTest` |
| Máquina de estados con bloqueo optimista | Dos personas no pueden decidir la misma solicitud a la vez: 50 decisiones simultáneas, 5 aplicadas y 45 rechazadas | [SPEC-07](02-especificaciones/SPEC-07-atencion-y-decision.md), EQ-06 |
| Pago idempotente | Un reintento o una notificación repetida nunca cobra dos veces | [SPEC-05](02-especificaciones/SPEC-05-pago-sandbox.md) |
| Caché que nunca guarda datos personales | La caché puede vivir en otro servidor (Redis) sin ampliar la superficie de datos sensibles | [SPEC-14](02-especificaciones/SPEC-14-cache-de-busqueda.md) |

## 4. Lo que falta y cómo se haría

| Pendiente | Por qué no está | Plan (Sprint 3) |
|---|---|---|
| Dominio, DNS y CDN (criterio 10) | Necesita cuentas externas a nombre de una persona o institución | Registrar un subdominio y ponerlo detrás de **Cloudflare** (plan gratuito): DNS, HTTPS, CDN para `/css`, `/js` e `/img`, y firewall con límite de peticiones |
| Despliegue continuo (criterio 12) | Necesita un servidor y sus credenciales | Un trabajo `deploy` en GitHub Actions que se ejecute solo si los demás pasan: copiar el código, `composer install --no-dev`, `php artisan migrate --force` y `php artisan optimize`, con las credenciales como *secrets* |
| Más de 250 usuarios con p95 ≤ 2 s (criterios 8 y 13) | Las mediciones se hicieron en un solo portátil, donde k6 y el servidor compiten por la CPU | Varias instancias de la aplicación detrás de un balanceador, con sesiones y caché en Redis (el código ya lo admite) y volver a medir con k6 desde otro equipo |
| Réplica de lectura y pool de conexiones (criterio 9) | Con 50 000 actas un solo MySQL alcanza; la búsqueda repetida ya sale de la caché | Configurar en Laravel una conexión de lectura (`read`) hacia una réplica para la búsqueda y los reportes, y ProxySQL como pool cuando haya varias instancias |
| Cola en un servicio externo | La cola de correos usa la base de datos y funciona en un solo servidor | Pasarla a Redis o a una cola gestionada (Amazon SQS o Cloudflare Queues), con su especificación SPEC-15 |
| Asistente de preguntas frecuentes con IA | No era parte del alcance del Sprint 2 | SPEC-16: respuestas guardadas en caché para no pagar dos veces la misma pregunta, *prompt caching* del texto fijo de requisitos, y nunca enviar DNI ni nombres al modelo |
| Firma Perú y pasarela de pago real | Necesitan convenios y cuentas de la municipalidad | El código ya tiene los adaptadores. Mercado Pago funciona en modo de pruebas |
| Tablas `solicitudes` y `solicitud_eventos` | Quedaron de un flujo anterior que ya no se usa | Eliminarlas con una migración |

## 5. Cómo verificar todo

Desde `codigo/`:

```powershell
php artisan test                         # 195 pruebas (unitarias e integración)
vendor\bin\phpstan analyse --memory-limit=1G
cd tests\e2e; npx playwright test        # 7 recorridos en el navegador (primera vez: npm install y npx playwright install chromium)
```

En GitHub: pestaña **Actions** → flujo **CI**. Cada ejecución deja como artefactos el reporte de cobertura, el de
Newman y el de Playwright.
