const fs = require('fs');
const base = require('@playwright/test');
const { DATOS, PUERTO } = require('../entorno');

/** Cases written by preparar.js: a findable act and a paid request with the citizen's signed link. */
const datos = () => JSON.parse(fs.readFileSync(DATOS, 'utf8'));

const test = base.test;

/** A second, independent browser session (another person). */
const nuevaSesion = async browser => (await browser.newContext({ baseURL: `http://127.0.0.1:${PUERTO}` })).newPage();

/**
 * Navigate and wait for the HTML, not for every image and script: the single-threaded PHP server on Windows
 * can leave a speculative browser connection open and delay the "load" event by many seconds.
 */
const abrir = (page, url) => page.goto(url, { waitUntil: 'domcontentloaded' });

const ingresar = async (page, usuario = 'asistente', clave = 'Asistente123!') => {
  await abrir(page, '/login');
  await page.getByLabel('Usuario').fill(usuario);
  await page.getByLabel('Contraseña', { exact: true }).fill(clave);
  await page.getByRole('button', { name: 'Iniciar sesión' }).click();
};

module.exports = { test, expect: base.expect, datos, abrir, ingresar, nuevaSesion };
