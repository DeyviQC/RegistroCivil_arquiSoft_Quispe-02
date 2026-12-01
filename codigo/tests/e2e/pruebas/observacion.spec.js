// E2E-03: the staff observes a request, the citizen answers from the emailed link and it returns to the inbox
// (HU07, SPEC-07 state machine), with two separate browser sessions.
const { test, expect, abrir, datos, ingresar, nuevaSesion } = require('./datos');

test('observación del personal y respuesta del ciudadano', async ({ page: personal, browser }) => {
  const { tramite } = datos();
  const motivo = 'Adjunte una copia legible de su DNI, por favor.';

  await ingresar(personal);
  await abrir(personal, `/atencion-ciudadana/${tramite.id}`);

  // Observing without a reason is blocked in the browser.
  await personal.locator('summary', { hasText: 'Observar o rechazar' }).click();
  await personal.getByRole('button', { name: 'Observar' }).click();
  await expect(personal.locator('#mensaje')).toHaveClass(/is-invalid/);

  await personal.locator('#mensaje').fill(motivo);
  await personal.getByRole('button', { name: 'Observar' }).click();
  await expect(personal.getByRole('button', { name: 'Observar' })).toHaveCount(0);

  const ciudadano = await nuevaSesion(browser);
  await abrir(ciudadano, tramite.enlace);
  await expect(ciudadano).toHaveURL(/\/tramite\/estado$/);
  await expect(ciudadano.locator('#responder-observacion blockquote')).toHaveText(motivo);

  await ciudadano.locator('#respuesta').fill('Adjunto mi DNI escaneado por ambas caras.');
  await ciudadano.getByRole('button', { name: 'Enviar respuesta' }).click();
  await expect(ciudadano.getByText('Enviamos tu respuesta.', { exact: false })).toBeVisible();
  await expect(ciudadano.locator('#responder-observacion')).toHaveCount(0);

  // Back in the staff inbox the request can be decided again.
  await personal.reload({ waitUntil: 'domcontentloaded' });
  await expect(personal.getByText('Pendiente de atención').first()).toBeVisible();
  await expect(personal.getByRole('button', { name: 'Aprobar solicitud' })).toBeVisible();
});

test('un enlace manipulado no da acceso a la solicitud', async ({ page }) => {
  const { tramite } = datos();
  await abrir(page, tramite.enlace.replace(/signature=[0-9a-f]+/, 'signature=' + '0'.repeat(64)));
  await expect(page).toHaveURL(/\/tramite\/seguimiento$/);
  await expect(page.getByText('El enlace venció o no es válido.', { exact: false })).toBeVisible();
});
