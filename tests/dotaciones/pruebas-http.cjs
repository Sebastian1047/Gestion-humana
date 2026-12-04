const assert = require('node:assert/strict');
const fs = require('node:fs');
const base = process.argv[2] || 'http://127.0.0.1:8099';
let cookie = '';
async function request(url, options = {}) {
  const r = await fetch(base + url, { redirect: 'manual', ...options, headers: { Cookie: cookie, ...options.headers } });
  if (r.headers.get('set-cookie')) cookie = r.headers.get('set-cookie').split(';')[0];
  const text = await r.text(); let data; try { data = JSON.parse(text); } catch (_) { data = text; }
  return { status: r.status, data };
}
const login = () => request('/Controller/logincontroller.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'username=DEMO&password=DEMO' });
const results = [];
function ok(s) { results.push(s); console.log('OK · ' + s); }
(async () => {
  assert.equal((await request('/Controller/DotacionesPeriodoController.php')).status, 401); ok('Acceso autenticado');
  await login();
  const before = (await request('/Controller/DotacionesPeriodoController.php')).data;
  assert(before.csrf && before.records); ok('Consulta de la base mediante API');
  // Este script requiere base separada sin principales: no borra registros existentes.
  assert.equal(Object.keys(before.records).length, 0, 'Usa un servidor de verificación con GH_DOTACIONES_TEST_DB apuntando a una base vacía.');
  const sign = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jL1sAAAAASUVORK5CYII=';
  const m = { id: 'http-check-' + Date.now(), codigo: 'DEMO002', anio: 2027, periodo: 1, tipo: 'normal', modalidad: 'completo', fecha: '2027-04-15', concepto: 'Entrega de verificación aislada', observaciones: '', genero: 'M', carnet: false, firmaTrabajador: sign, firmaEncargado: sign, articulos: [{ id: 'camisa', cantidad: 1, prevista: 1, talla: 'M', genero: 'M' }] };
  let saved = await request('/Controller/DotacionesPeriodoController.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': before.csrf }, body: JSON.stringify({ action: 'commit', revision: before.revision, move: m }) });
  assert.equal(saved.status, 200, JSON.stringify(saved.data)); ok('Guardado permanente desde el formulario/API');
  cookie = ''; await login();
  const fresh = (await request('/Controller/DotacionesPeriodoController.php')).data;
  assert.equal(fresh.records['DEMO002|2027|1'].movimientos[0].id, m.id); ok('Otra sesión independiente ve el registro sin localStorage');
  const duplicate = await request('/Controller/DotacionesPeriodoController.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': fresh.csrf }, body: JSON.stringify({ action: 'commit', revision: fresh.revision, move: { ...m, id: m.id + '-duplicate' } }) });
  assert.equal(duplicate.status, 422); ok('Servidor bloquea entrega duplicada desde otra sesión');
  const history = await request('/Controller/DotacionController.php?action=listar_por_persona&codigo=DEMO002');
  assert.equal(history.data.filter(r => r.es_periodo).length, 1); ok('Registro disponible en el listado normal');
  const print = await request('/View/ComprobantePeriodo.php?' + new URLSearchParams({ codigo: m.codigo, anio: m.anio, periodo: m.periodo, movimiento: m.id }));
  assert.equal(print.status, 200); assert(print.data.includes(sign)); assert(print.data.includes(m.fecha)); assert(print.data.includes('CONSTANCIA DE RECIBO')); ok('Comprobante recupera fecha, firmas y legal desde la base');
  const page = await request('/View/NuevaDotacion.php');
  assert.equal(page.status, 200); for (const removed of ['dpDate', 'dpCopies', 'dpSteps', 'Banco de pruebas:', 'Fecha simulada']) assert(!page.data.includes(removed), removed);
  assert(page.data.includes('cambio_carnet_deterioro')); ok('Pantalla sin banco, copias ni fecha simulada adicional');
  assert.equal((await request('/Controller/DotacionesSandboxController.php')).status, 410); ok('Banco anterior retirado');
  assert.equal((await request('/GestorDocumentosJN_DATOS_PRUEBA/gestion_humana.sqlite')).status, 404); ok('Archivo de base fuera del acceso web');
  fs.writeFileSync(__dirname + '/resultados-http.json', JSON.stringify({ total: results.length, comprobaciones: results }, null, 2));
  console.log(results.length + ' comprobaciones HTTP correctas.');
})().catch(e => { console.error(e); process.exitCode = 1; });
