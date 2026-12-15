// Sprint 3 — carga sobre el portal ciudadano DESPLEGADO (k6)
//
// Uso:
//   k6 run -e BASE=https://www.registrocivildemo.live [-e IP=104.21.8.21] tests/carga/sprint3-portal-desplegado.js
//   k6 run -e BASE=https://portal-registro-civil.proudmoss-92f7d2a6.chilecentral.azurecontainerapps.io tests/carga/sprint3-portal-desplegado.js
//
// Solo lectura: recorre las páginas públicas que abre un ciudadano (inicio, seguimiento, estilos, logo y la
// sonda de salud). No busca actas ni crea solicitudes, para no tocar datos reales ni gastar los límites por IP.
// Con las dos direcciones se compara el costo de pasar por Cloudflare + Worker frente a ir directo a Azure.
import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE = __ENV.BASE || 'https://www.registrocivildemo.live';
const MAX = parseInt(__ENV.VUS || '50', 10);
// Optional: -e IP=104.21.8.21 pins the host to that address when the local DNS cache still holds an old one.
// The TLS certificate is still checked against the host name.
const HOST = BASE.replace(/^https?:\/\//, '').split('/')[0];

export const options = {
    hosts: __ENV.IP ? { [HOST]: __ENV.IP } : {},
    stages: [
        { duration: '30s', target: Math.round(MAX / 2) },
        { duration: '1m', target: Math.round(MAX / 2) },
        { duration: '30s', target: MAX },
        { duration: '1m', target: MAX },
        { duration: '15s', target: 0 },
    ],
    thresholds: {
        http_req_failed: ['rate<0.01'],
        'http_req_duration{pagina:tramite}': ['p(95)<1500'],
        'http_req_duration{pagina:seguimiento}': ['p(95)<1500'],
    },
    summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'max'],
};

const pedir = (ruta, pagina) => http.get(`${BASE}${ruta}`, { tags: { pagina } });

export default function () {
    const inicio = pedir('/tramite', 'tramite');
    check(inicio, {
        'inicio 200': (r) => r.status === 200,
        'sin enlaces a azure': (r) => !BASE.includes('registrocivildemo') || !r.body.includes('azurecontainerapps'),
    });
    pedir('/css/portal.css', 'estatico');
    pedir('/img/logo.jpg', 'estatico');
    sleep(1);
    check(pedir('/tramite/seguimiento', 'seguimiento'), { 'seguimiento 200': (r) => r.status === 200 });
    check(pedir('/up', 'salud'), { 'salud 200': (r) => r.status === 200 });
    sleep(2);
}
