// E2E-01: the staff signs in and finds an act in the archive (HU10, SPEC-14).
const { test, expect, abrir, datos, ingresar } = require('./datos');

test('una contraseña incorrecta no deja entrar y no revela qué dato falló', async ({ page }) => {
  await ingresar(page, 'asistente', 'otra-clave');
  await expect(page).toHaveURL(/\/login$/);
  await expect(page.getByText('Las credenciales ingresadas no son válidas.')).toBeVisible();
});

test('el asistente ingresa y encuentra un acta por apellidos', async ({ page }) => {
  const { busqueda } = datos();
  const apellidos = busqueda.titular.split(',')[0];
  await ingresar(page);
  await expect(page).not.toHaveURL(/\/login$/);

  await abrir(page, '/actas');
  await page.locator('#buscar-nombre').fill(apellidos);
  await page.locator('#buscar-nombre').press('Enter');
  await expect(page).toHaveURL(/nombre=/);
  await expect(page.getByText(busqueda.numero).first()).toBeVisible();

  // The same search again is served from the cache and shows the same act.
  await page.reload({ waitUntil: 'domcontentloaded' });
  await expect(page.getByText(busqueda.numero).first()).toBeVisible();
});

test('sin sesión, el archivo de actas no es accesible', async ({ page }) => {
  await abrir(page, '/actas');
  await expect(page).toHaveURL(/\/login$/);
});
