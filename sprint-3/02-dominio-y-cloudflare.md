# Dominio propio y Cloudflare delante del portal

El portal ciudadano se publica en **https://www.registrocivildemo.live**. La dirección de Azure
(`portal-registro-civil.proudmoss-92f7d2a6.chilecentral.azurecontainerapps.io`) sigue funcionando, pero ya no es
la que se comparte con la ciudadanía.

## Arquitectura

```
Ciudadano ──HTTPS──▶ Cloudflare (DNS, certificado, HTTPS obligatorio)
                         │
                         ▼
                   Worker portal-registro-civil   (reescribe la dirección)
                         │ HTTPS
                         ▼
              Azure Container Apps: portal-registro-civil ──▶ MySQL + Blob (Azure)
```

| Pieza | Dónde | Costo |
|---|---|---|
| Dominio `registrocivildemo.live` | Name.com, gratis 1 año con el GitHub Student Developer Pack. Renovación automática **apagada**. Vence el 12/12/2027 | 0 USD |
| DNS y certificado del dominio | Cloudflare, plan Free. Nameservers `bob.ns.cloudflare.com` y `hera.ns.cloudflare.com` | 0 USD |
| Worker `portal-registro-civil` | Cloudflare Workers, plan Free (100 000 solicitudes al día) | 0 USD |

## Por qué un Worker y no el dominio directo en Azure

El entorno de Container Apps es de tipo **Express**, el más barato. Ese tipo **no admite dominios
personalizados**. Al intentarlo, Azure responde:

```
(ExpressCustomDomainsNotSupported) Custom Domains is not supported for container app
'portal-registro-civil' on express environments.
```

Cambiar a un entorno con perfiles de carga habría obligado a recrear el portal, el worker, sus secretos y la
red, con más costo. Lo resolvimos con un **Cloudflare Worker** ([`cloudflare/worker.js`](cloudflare/worker.js)) que:

1. Redirige el dominio sin `www` a `https://www.registrocivildemo.live` (301).
2. Reenvía cada solicitud a la dirección de Azure, con el mismo método, cabeceras, cuerpo y consulta. Por eso
   funcionan los formularios con CSRF, las cookies de sesión y el webhook de Mercado Pago.
3. Cambia en la respuesta la dirección de Azure por la del dominio: en la cabecera `Location` y en el HTML, CSS,
   JavaScript y JSON. Así el ciudadano nunca sale del dominio, aunque Laravel arme enlaces absolutos con el host
   que recibe.

Cloudflare tiene además activado **Always Use HTTPS** (todo `http://` pasa a `https://`) y el cifrado
**Full** entre Cloudflare y Azure.

## Variables que apuntan al dominio

| Dónde | Variable | Valor |
|---|---|---|
| Portal y worker en Azure | `APP_URL`, `PORTAL_URL_PUBLICA`, `MERCADOPAGO_PUBLIC_URL` | `https://www.registrocivildemo.live` |
| Panel (servidor municipal) | `PORTAL_URL_PUBLICA` | `https://www.registrocivildemo.live` |

Con eso, los enlaces de los correos, las URL de retorno de Mercado Pago y el webhook usan el dominio. Para
cambiarlas en Azure (en Cloud Shell, que ya tiene la sesión con MFA):

```bash
for app in portal-registro-civil worker-registro-civil; do
  az containerapp update -g rg-registro-civil -n "$app" --set-env-vars \
    APP_URL=https://www.registrocivildemo.live \
    PORTAL_URL_PUBLICA=https://www.registrocivildemo.live \
    MERCADOPAGO_PUBLIC_URL=https://www.registrocivildemo.live -o none
done
```

El despliegue continuo (`despliegue.yml`) solo cambia la imagen, así que estas variables se conservan.

## Cómo publicar un cambio del Worker

Cloudflare → **Compute → Workers & Pages** → `portal-registro-civil` → **Edit code** → pegar
`cloudflare/worker.js` → **Deploy**. En **Settings → Domains & Routes** están los dos dominios propios:
`www.registrocivildemo.live` y `registrocivildemo.live`.

## Comprobación (14/12/2026)

| Solicitud | Resultado |
|---|---|
| `http://registrocivildemo.live/tramite` | 301 → `https://registrocivildemo.live/tramite` → 301 → `https://www.registrocivildemo.live/tramite` |
| `https://www.registrocivildemo.live/` | 302 → `/tramite` |
| `https://www.registrocivildemo.live/tramite` | 200, sin ningún enlace a `azurecontainerapps.io` |
| `/css/portal.css`, `/img/logo.jpg`, `/up` | 200 |
| `/api/v1/salud` | 200, `base_datos: ok`, `almacenamiento: ok` |
| `POST /pagos/mercadopago/notificacion` sin firma | 401, igual que directo a Azure: el webhook llega a Laravel |

## Limitación conocida

Detrás del Worker, Laravel ve como cliente la IP de Cloudflare y no la del ciudadano. Los límites por IP (inicio de
sesión, búsquedas, códigos por correo) se cuentan entonces por nodo de Cloudflare y no por persona. Para el
volumen del portal no es un problema. Si hiciera falta, se resolvería con un entorno de Container Apps que admita
dominio propio (sin Worker) y la lista de IP de Cloudflare en `PROXIES_CONFIABLES`.
