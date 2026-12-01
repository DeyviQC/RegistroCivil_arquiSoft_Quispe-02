// @ts-check
const { defineConfig, devices } = require('@playwright/test');
const { PUERTO } = require('./entorno');

module.exports = defineConfig({
  testDir: './pruebas',
  globalSetup: require.resolve('./preparar.js'),
  fullyParallel: false,
  workers: 1,
  retries: process.env.CI ? 1 : 0,
  timeout: 60_000,
  expect: { timeout: 15_000 },
  reporter: [['list'], ['html', { outputFolder: 'reporte', open: 'never' }]],
  outputDir: 'resultados',
  use: {
    baseURL: `http://127.0.0.1:${PUERTO}`,
    locale: 'es-PE',
    navigationTimeout: 30_000,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    video: 'retain-on-failure',
  },
  projects: [{
    name: 'chromium',
    use: {
      ...devices['Desktop Chrome'],
      // The tests never leave the machine: every host except the app fails to resolve, so fonts, CDNs and
      // payment scripts are not requested and a slow network cannot make the tests fail.
      launchOptions: { args: ['--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1'] },
    },
  }],
  webServer: {
    // Not artisan serve: it reloads .env in the child and would drop the isolated database (see servidor.js).
    command: 'node servidor.js',
    cwd: __dirname,
    // A static file: the server starts before preparar.js builds the database, so /api/v1/salud would still fail.
    url: `http://127.0.0.1:${PUERTO}/robots.txt`,
    reuseExistingServer: false,
    timeout: 60_000,
  },
});
