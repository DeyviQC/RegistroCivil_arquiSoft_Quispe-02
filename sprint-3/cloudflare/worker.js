// Cloudflare Worker: sirve el portal ciudadano con el dominio propio.
//
// Los entornos "Express" de Azure Container Apps no admiten dominios personalizados
// (error ExpressCustomDomainsNotSupported). Este Worker recibe las visitas en
// www.registrocivildemo.live, las reenvía a la URL de Azure y cambia en la respuesta
// la dirección de Azure por la del dominio, para que el ciudadano nunca salga de él.

const ORIGEN = 'portal-registro-civil.proudmoss-92f7d2a6.chilecentral.azurecontainerapps.io';
const DOMINIO = 'www.registrocivildemo.live';
const TIPOS_DE_TEXTO = /text\/html|text\/css|javascript|application\/json/;

export default {
  async fetch(request) {
    const url = new URL(request.url);

    // El dominio sin www va siempre a www.
    if (url.hostname !== DOMINIO) {
      url.hostname = DOMINIO;
      return Response.redirect(url.toString(), 301);
    }

    url.protocol = 'https:';
    url.hostname = ORIGEN;
    url.port = '';

    const cabeceras = new Headers(request.headers);
    cabeceras.set('X-Forwarded-Host', DOMINIO);

    const respuesta = await fetch(url.toString(), {
      method: request.method,
      headers: cabeceras,
      body: ['GET', 'HEAD'].includes(request.method) ? null : request.body,
      redirect: 'manual',
    });

    const nuevas = new Headers(respuesta.headers);
    const destino = nuevas.get('Location');
    if (destino) {
      nuevas.set('Location', destino.split(ORIGEN).join(DOMINIO));
    }

    const tipo = nuevas.get('Content-Type') || '';
    if (!TIPOS_DE_TEXTO.test(tipo) || request.method === 'HEAD') {
      return new Response(respuesta.body, { status: respuesta.status, headers: nuevas });
    }

    const texto = (await respuesta.text()).split(ORIGEN).join(DOMINIO);
    nuevas.delete('Content-Length');
    return new Response(texto, { status: respuesta.status, headers: nuevas });
  },
};
