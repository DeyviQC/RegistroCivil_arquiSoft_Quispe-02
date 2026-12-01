// Isolated environment for the browser tests: its own SQLite file, array cache, file sessions, mail to the log.
// Process variables win over codigo/.env (Dotenv is immutable), so the developer's database is never touched.
const fs = require('fs');
const path = require('path');

const CODIGO = path.resolve(__dirname, '..', '..');
const CARPETA = path.join(CODIGO, 'storage', 'app', 'e2e');
const PUERTO = Number(process.env.E2E_PUERTO || 8020);
// php.exe itself: Node cannot start the .bat shim that Laravel Herd puts on the PATH.
const HERD = path.join(process.env.USERPROFILE || '', '.config', 'herd', 'bin', 'php84', 'php.exe');
const PHP = process.env.PHP_BIN || (process.platform === 'win32' && fs.existsSync(HERD) ? HERD : 'php');

const env = {
  ...process.env,
  APP_ENV: 'local',
  APP_DEBUG: 'false',
  APP_URL: `http://127.0.0.1:${PUERTO}`,
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: path.join(CARPETA, 'prueba-e2e.sqlite') /* "prueba": pruebas:generar-datos only accepts test databases */,
  CACHE_STORE: 'array',
  SESSION_DRIVER: 'file',
  QUEUE_CONNECTION: 'sync',
  MAIL_MAILER: 'log',
  APISPERU_TOKEN: '',
};
// Several PHP workers on Linux/macOS (CI). Windows does not support them and serves one request at a time.
if (process.platform !== 'win32') env.PHP_CLI_SERVER_WORKERS = '4';

module.exports = { PHP, CODIGO, CARPETA, PUERTO, env, DATOS: path.join(CARPETA, 'datos.json') };
