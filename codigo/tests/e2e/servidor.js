// Serves the app for the browser tests: PHP's built-in server behind a small Node server.
// php -S handles one connection at a time (always on Windows) and stalls when a browser opens several at once.
// So Node serves the static files of public/ itself and hands PHP only the page requests, one at a time.
const fs = require('fs');
const http = require('http');
const path = require('path');
const { spawn } = require('child_process');
const { PHP, CODIGO, PUERTO, env } = require('./entorno');

const PUBLICO = path.join(CODIGO, 'public');
const INTERNO = PUERTO + 1;
const router = path.join(CODIGO, 'vendor', 'laravel', 'framework', 'src', 'Illuminate', 'Foundation', 'resources', 'server.php');
const TIPOS = {
  '.css': 'text/css', '.js': 'text/javascript', '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg',
  '.svg': 'image/svg+xml', '.ico': 'image/x-icon', '.woff': 'font/woff', '.woff2': 'font/woff2', '.txt': 'text/plain',
  '.map': 'application/json', '.webp': 'image/webp',
};

// Laravel's router script serves files from the current directory, hence cwd = public.
const php = spawn(PHP, ['-S', `127.0.0.1:${INTERNO}`, router], { cwd: PUBLICO, env, stdio: ['ignore', 'ignore', 'inherit'] });
php.on('exit', codigo => process.exit(codigo ?? 1));
['SIGINT', 'SIGTERM'].forEach(s => process.on(s, () => { php.kill(); process.exit(0); }));

const agente = new http.Agent({ keepAlive: false, maxSockets: 1 });

const estatico = ruta => {
  const archivo = path.normalize(path.join(PUBLICO, decodeURIComponent(ruta)));
  if (!archivo.startsWith(PUBLICO + path.sep) || !TIPOS[path.extname(archivo).toLowerCase()]) return null;
  return fs.existsSync(archivo) && fs.statSync(archivo).isFile() ? archivo : null;
};

http.createServer((pedido, respuesta) => {
  const archivo = pedido.method === 'GET' && estatico(pedido.url.split('?')[0]);
  if (archivo) {
    respuesta.writeHead(200, { 'content-type': TIPOS[path.extname(archivo).toLowerCase()], 'content-length': fs.statSync(archivo).size });
    return fs.createReadStream(archivo).pipe(respuesta);
  }
  const reenvio = http.request({
    host: '127.0.0.1', port: INTERNO, method: pedido.method, path: pedido.url, agent: agente,
    headers: { ...pedido.headers, connection: 'close' },
  }, r => { respuesta.writeHead(r.statusCode, r.headers); r.pipe(respuesta); });
  reenvio.on('error', () => { if (!respuesta.headersSent) respuesta.writeHead(502); respuesta.end(); });
  pedido.pipe(reenvio);
}).listen(PUERTO, '127.0.0.1');
