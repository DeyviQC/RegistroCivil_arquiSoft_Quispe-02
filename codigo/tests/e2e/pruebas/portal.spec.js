// E2E-02: a citizen locates an act in the public portal before paying (HU01, SPEC-02).
const { test, expect, abrir, datos } = require('./datos');

const buscar = async (page, { tipo, titular, fecha }) => {
  await abrir(page, '/tramite');
  // The radio is drawn as a card: the person clicks the card (its label).
  await page.locator('label.portal-type', { has: page.locator(`input[value="${tipo}"]`) }).click();
  await page.locator('#titular').fill(titular);
  await page.locator('#fecha').fill(fecha);
  await page.locator('#terminos').check();
  await page.locator('#terminos').evaluate(e => e.form.requestSubmit());
};

test('con los datos exactos del acta el ciudadano pasa a registrar sus datos', async ({ page }) => {
  await buscar(page, datos().busqueda);
  await expect(page).toHaveURL(/\/tramite\/datos$/);
  // The form is a wizard: it opens on the act that was found and asks who the act is for.
  await expect(page.getByRole('heading', { name: 'Tu acta seleccionada' })).toBeVisible();
  await expect(page.getByRole('heading', { name: '¿Para quién es el acta?' })).toBeVisible();
  await expect(page.locator('input[name="dni"]')).toHaveCount(1);
});

test('si no hay una coincidencia única no se cobra nada', async ({ page }) => {
  await buscar(page, { tipo: 'NACIMIENTO', titular: 'PERSONA INEXISTENTE DE PRUEBA', fecha: '1901-01-01' });
  await expect(page).toHaveURL(/\/tramite\/?$/);
  await expect(page.getByText('No se ha generado ningún cobro.', { exact: false })).toBeVisible();
});
