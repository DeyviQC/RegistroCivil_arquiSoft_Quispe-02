# Evidencias del Sprint 3

## Carga con k6 sobre el portal desplegado (14/12/2026)

Script: [`codigo/tests/carga/sprint3-portal-desplegado.js`](../../codigo/tests/carga/sprint3-portal-desplegado.js).
Solo lectura: cada usuario virtual abre el inicio, los estilos, el logo, la página de seguimiento y la sonda de
salud, con pausas de 3 s. Rampa de 0 a 25 usuarios, 1 min estable, subida a 50 y 1 min estable (3 min 15 s).
Se ejecutó desde la laptop en Ayacucho contra las dos direcciones del mismo portal.

| Métrica | Por el dominio (Cloudflare + Worker) | Directo a Azure |
|---|---|---|
| Solicitudes | 6485 | 6590 |
| Fallidas | **0 (0.00 %)** | 2 (0.03 %) |
| Verificaciones correctas | **100 %** (5188/5188) | 99.96 % (5270/5272) |
| Mediana, todas las solicitudes | 161 ms | 124 ms |
| p95, todas las solicitudes | 1.76 s | 1.08 s |
| p95, página de inicio `/tramite` | 1.97 s | 1.86 s |
| p95, `/tramite/seguimiento` | 1.90 s | 1.83 s |
| Enlaces a `azurecontainerapps.io` en el HTML | 0 | — |

Salidas completas: [`k6-dominio.txt`](k6-dominio.txt) / [`k6-dominio.json`](k6-dominio.json) y
[`k6-azure-directo.txt`](k6-azure-directo.txt) / [`k6-azure-directo.json`](k6-azure-directo.json).

### Lectura

- **Disponibilidad:** con 50 usuarios simultáneos el portal respondió todo por el dominio, sin un solo error.
- **Costo de Cloudflare + Worker:** unos 40 ms más en la mediana. Cada solicitud da un salto extra
  (Cloudflare → Azure en Chile) y el Worker reescribe el HTML.
- **Umbral de 1.5 s en p95 para las páginas HTML: no se cumplió** en ninguna de las dos direcciones (1.8–2.0 s).
  La causa está en el origen, no en el dominio: el entorno Express de Container Apps escala las réplicas bajo
  demanda, y las primeras solicitudes de cada réplica nueva son lentas. Los recursos estáticos y la sonda de
  salud quedan muy por debajo, y por eso el p95 global es de 1.1–1.8 s. Para bajar ese p95 se puede fijar un
  mínimo de réplicas encendidas, a cambio de más costo, o cachear en Cloudflare los estáticos (`/css`, `/img`,
  `/js`, `/vendor`).
- En la primera ejecución contra el dominio, Windows aún tenía en caché la IP vieja (el CNAME a Azure de antes
  de Cloudflare) y k6 recibió el certificado de Azure. Se repitió fijando la IP de Cloudflare con `-e IP=…`; el
  certificado se valida igual contra el nombre del dominio.
