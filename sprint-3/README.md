# Sprint 3 — Despliegue

| # | Documento | Qué contiene |
|:-:|---|---|
| 01 | [Despliegue en Azure](01-despliegue-en-azure.md) | Arquitectura híbrida (portal en la nube, panel en el servidor municipal), recursos de Azure, variables y despliegue automático |
| 02 | [Dominio y Cloudflare](02-dominio-y-cloudflare.md) | `www.registrocivildemo.live`, Cloudflare delante del portal y el Worker que lo conecta con Azure Express |
| — | [Evidencias](evidencias/README.md) | Carga con k6 sobre el portal desplegado: por el dominio y directo a Azure |

Portal ciudadano: **https://www.registrocivildemo.live**

Decisión de arquitectura: **ADR-032** en [`analisis-de-sistema/07-decisiones-arquitectonicas.md`](../analisis-de-sistema/07-decisiones-arquitectonicas.md).
