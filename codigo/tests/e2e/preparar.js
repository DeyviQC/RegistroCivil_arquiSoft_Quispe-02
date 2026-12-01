// Global setup: rebuilds the isolated database with synthetic data and writes the cases the tests use.
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { PHP, CODIGO, CARPETA, env, DATOS } = require('./entorno');

const artisan = (...args) => execFileSync(PHP, ['artisan', ...args], { cwd: CODIGO, env, encoding: 'utf8' });

module.exports = async () => {
  // A cached configuration ignores the variables above and would point at the real database.
  if (fs.existsSync(path.join(CODIGO, 'bootstrap', 'cache', 'config.php'))) {
    throw new Error('La configuración está en caché: ejecute "php artisan optimize:clear" antes de las pruebas E2E.');
  }
  fs.mkdirSync(CARPETA, { recursive: true });
  fs.writeFileSync(env.DB_DATABASE, '');

  artisan('migrate', '--force');
  artisan('db:seed', '--force');
  artisan('pruebas:generar-datos', '--actas=300', '--tramites=21', `--exportar=${path.relative(CODIGO, path.join(CARPETA, 'carga.json'))}`);

  // A paid request waiting for the staff, and the signed link the citizen would receive by email.
  const salida = artisan('tinker', '--execute=' + [
    '$t = App\\Models\\TramitePublico::where("estado", "PENDIENTE")->orderBy("id")->firstOrFail();',
    'echo json_encode(["id" => $t->id, "enlace" => Illuminate\\Support\\Facades\\URL::temporarySignedRoute("portal.acceso", now()->addHour(), ["codigo" => $t->codigo], false)]);',
  ].join(' '));
  const tramite = JSON.parse(salida.trim().split('\n').pop());
  const carga = JSON.parse(fs.readFileSync(path.join(CARPETA, 'carga.json'), 'utf8'));
  fs.writeFileSync(DATOS, JSON.stringify({ tramite, busqueda: carga.busquedas[0] }, null, 2));
};
