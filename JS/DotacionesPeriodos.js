document.addEventListener('DOMContentLoaded', async function () {
  'use strict';
  const $ = id => document.getElementById(id), R = window.DotacionesPeriodoRules;
  const form = $('form-dotacion'); if (!form || !R) return;
  const endpoint = '../Controller/DotacionesPeriodoController.php';
  const deliveryMonths = { 12: 'Diciembre', 4: 'Abril', 8: 'Agosto' };
  const ranges = { 1: 'Enero–Abril', 2: 'Mayo–Agosto', 3: 'Septiembre–Diciembre' };
  const ids = R.activeIds;
  let inductionDefaults = {}, preparedSizes = {}, currentSizes = {}, futureDirty = false;
  let records = {}, revision = 0, csrf = '', ready = false, period = null, action = null, employee = null;
  let sigWorker = null, sigManager = null, searchTimer = null, searchVersion = 0, busy = false;
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const coverageYear = p => +$('dpYear').value + (p === 1 ? 1 : 0);
  const record = () => employee && period ? records[R.key(employee.codigo, coverageYear(period), period)] : null;
  const context = type => ({ codigo: employee?.codigo || '', anio: coverageYear(period), periodo: period, tipo: type, fecha: $('fecha_entrega').value });
  const uuid = () => window.crypto?.randomUUID?.() || 'move-' + Date.now() + '-' + Math.random().toString(36).slice(2);
  const deliveryLabel = (year, p) => { const due = R.schedule(year, p); return deliveryMonths[due.month] + ' de ' + due.year; };

  function clearMessages() {
    ['mensaje-resultado', 'mensaje-guardar'].forEach(id => {
      const el = $(id); if (!el) return;
      el.textContent = ''; el.hidden = true; el.style.display = 'none';
    });
  }
  function message(text, error = false) {
    clearMessages();
    const el = error && !$('dpAction').hidden && $('mensaje-guardar') ? $('mensaje-guardar') : $('mensaje-resultado');
    el.textContent = text; el.className = 'dp-message' + (error ? ' error' : '');
    el.hidden = false; el.style.display = 'block';
    el.setAttribute('role', error ? 'alert' : 'status');
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
  async function request(actionName, extra = {}) {
    const response = await fetch(endpoint, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ action: actionName, revision, ...extra }) });
    const data = await response.json();
    if (!response.ok) {
      if (data.conflict) { ready = false; }
      throw Error(data.error || 'No fue posible registrar la operación.');
    }
    return data;
  }
  function accept(data) { if (data.induccion) inductionDefaults = data.induccion; if (data.preparadas) preparedSizes = data.preparadas; if (data.vigentes) currentSizes = data.vigentes; records = data.records; revision = data.revision; }
  function closeAction() {
    action = null; $('dpAction').hidden = true; closeFuture();
    sigWorker?.limpiar(); sigManager?.limpiar();
    $('dpReason').value = ''; $('observaciones').value = '';
  }
  function workerGender(p) {
    if (!p) return '';
    const normalize = value => {
      const gender = String(value ?? '').trim().toUpperCase();
      return ['M', 'MASCULINO'].includes(gender) ? 'M' : ['F', 'FEMENINO'].includes(gender) ? 'F' : '';
    };
    const movements = Object.values(records).filter(row => row.codigo === p.codigo)
      .flatMap(row => row.movimientos || []).filter(move => normalize(move.genero))
      .sort((a, b) => String(b.fecha || '').localeCompare(String(a.fecha || '')));
    return [p.genero, currentSizes[p.codigo]?.genero, movements[0]?.genero, inductionDefaults[p.codigo]?.genero]
      .map(normalize).find(Boolean) || '';
  }
  function fillWorker() {
    const p = employee;
    $('genero').value = workerGender(p);
    $('codigo').value = p?.codigo || '';
    $('nombre').value = p?.nombre || p?.nombre_empleado || '';
    $('cargo').value = p?.area || p?.nombre_centro_costo || p?.cargo || '';
    $('documento_trabajador').value = p?.docId ? [p.tipo_documento, p.docId].filter(Boolean).join(' ') : '';
    if (p) $('busqueda').value = $('nombre').value;
  }
  function selectedPrepared() { return employee && period ? preparedSizes[R.key(employee.codigo, coverageYear(period), period)] : null; }
  function table(r) {
    const given = R.totals(r), plan = r?.plan || {};
    const registeredGroups = new Set(Object.keys(plan).map(id => R.catalog[id][1]));
    const missingGroups = [[1, 'Camisas'], [2, 'Ropa inferior u overol'], [3, 'Calzado']].filter(([group]) => !registeredGroups.has(group)).map(([, label]) => label);
    if (!Object.keys(plan).length) return '<p>Sin prendas programadas. Las prendas disponibles se muestran al iniciar una acción.</p>';
    return '<div class="dp-table-wrap"><table class="dp-table"><thead><tr><th>Artículo reservado</th><th>Talla</th><th>Previstas</th><th>Recibidas</th><th>Pendientes</th></tr></thead><tbody>' + Object.keys(plan).map(id => '<tr><td>' + esc(R.catalog[id][0]) + '</td><td>' + esc(plan[id].talla) + '</td><td>' + plan[id].cantidad + '</td><td>' + (given[id] || 0) + '</td><td>' + (plan[id].cantidad - (given[id] || 0)) + '</td></tr>').join('') + '</tbody></table></div>' + (r?.movimientos.length && !R.completeCoverage(r) && missingGroups.length ? '<p><strong>Grupos aún sin registrar:</strong> ' + missingGroups.join(', ') + '. La entrega normal debe completar los tres grupos.</p>' : '');
  }
  function printUrl() {
    return 'ComprobanteAnual.php?' + new URLSearchParams({ codigo: employee.codigo, anio: +$('dpYear').value });
  }
  function syncCarnet() {
    const enabled = $('cambio_carnet_si').checked;
    $('carnet_detalle').hidden = !enabled;
    ['carnet_motivo_deterioro', 'carnet_motivo_perdida', 'carnet_observaciones'].forEach(id => { $(id).disabled = !enabled; });
    $('carnet_motivo_deterioro').required = enabled;
    $('carnet_motivo_perdida').required = enabled;
  }
  function resetCarnet() {
    $('cambio_carnet_si').checked = false; $('cambio_carnet_no').checked = true;
    $('carnet_motivo_deterioro').checked = false; $('carnet_motivo_perdida').checked = false;
    $('carnet_observaciones').value = ''; syncCarnet();
  }
  ['cambio_carnet_si', 'cambio_carnet_no'].forEach(id => $(id).addEventListener('change', syncCarnet));
  syncCarnet();
  function carnetHistory(m) {
    if (!m.carnet) return '<p><strong>Cambio de carnet:</strong> No</p>';
    const reason = m.carnetMotivo === 'perdida' ? 'Pérdida' : 'Deterioro';
    return '<p><strong>Cambio de carnet:</strong> Sí · <strong>Motivo:</strong> ' + reason + '</p>' +
      (m.carnetObservaciones ? '<p><strong>Observaciones del cambio de carnet:</strong> ' + esc(m.carnetObservaciones) + '</p>' : '');
  }
  function history(r) {
    if (!r?.movimientos.length) return '<p>Aún no hay movimientos en este periodo.</p>';
    return r.movimientos.map((m, i) => '<article class="dp-move"><strong>' + (i + 1) + '. ' + (m.tipo === 'normal' ? 'Entrega formal' : 'Adelanto ' + esc(m.modalidad)) + ' · ' + esc(m.fecha) + '</strong>' + (m.tipo === 'normal' && !R.completeCoverage({ ...r, movimientos: r.movimientos.slice(0, i + 1) }) ? '<p><strong>Entrega anterior incompleta. El movimiento y sus firmas se conservan sin cambios; requiere revisión.</strong></p>' : '') + (m.tipo === 'adelanto' && m.modalidad === 'completo' && !R.completeCoverage({ ...r, movimientos: r.movimientos.slice(0, i + 1) }) ? '<p><strong>Registro anterior sin cobertura completa de los tres grupos. Puedes completar lo faltante sin borrar este movimiento.</strong></p>' : '') + '<p>' + esc(m.concepto) + '</p><ul>' + m.articulos.map(a => '<li>' + esc(R.catalog[a.id][0]) + ' · Talla ' + esc(a.talla) + ' · ' + a.cantidad + ' unidad(es)</li>').join('') + '</ul>' + carnetHistory(m) + '<p>' + esc(m.observaciones) + '</p><details><summary>Ver firmas originales de este movimiento</summary><div class="dp-signatures"><figure><figcaption>Quien recibe</figcaption><img class="dp-signature" alt="Firma de quien recibe" src="' + esc(m.firmaTrabajador) + '"></figure>' + (m.firmaEncargado ? '<figure><figcaption>Encargado</figcaption><img class="dp-signature" alt="Firma del encargado" src="' + esc(m.firmaEncargado) + '"></figure>' : '') + '</div></details></article>').join('');
  }
  function render() {
    const valid = !!employee && Number.isInteger(+$('dpYear').value) && +$('dpYear').value >= 2020 && +$('dpYear').value <= 2099;
    $('dpPrintAnnual').hidden = !valid;
    if (valid) $('dpPrintAnnual').href = printUrl();
    $('dpCards').innerHTML = [2, 3, 1].map(p => {
      const r = valid ? records[R.key(employee.codigo, coverageYear(p), p)] : null;
      let status = 'Selecciona un colaborador'; try { if (valid) status = R.state(r, $('fecha_entrega').value); } catch (_) { status = 'Revisa la fecha'; }
      const scheduleText = valid ? deliveryLabel(coverageYear(p), p) : 'Selecciona un año y colaborador';
      return '<button type="button" class="dp-card" data-period="' + p + '" aria-pressed="' + (period === p) + '"' + (!valid || !ready ? ' disabled' : '') + '><strong>Entrega de ' + esc(scheduleText) + '</strong><p>Cubre ' + ranges[p] + ' de ' + esc(coverageYear(p)) + '</p><span class="dp-state ' + (R.closed(r) && R.completeCoverage(r) ? 'complete' : r ? 'partial' : '') + '">' + esc(status) + '</span></button>';
    }).join('');
    $('dpDetail').hidden = !valid || !period;
    if (valid && period) {
      const r = record();
      let state; try { state = R.state(r, $('fecha_entrega').value); } catch (_) { state = 'Fecha inválida'; }
      const actions = R.locked(r) ? '<p class="dp-message" role="status">' + esc(R.lockedMessage) + '</p>' : ['normal', 'adelanto'].filter(type=>type==='normal'||R.pendingGroups(r).length>1).map(type => {
        const reason = R.blocked(r, context(type));
        return '<div><button class="btn btn-accion" type="button" data-action="' + type + '"' + (reason || !ready ? ' disabled' : '') + '>' + (type === 'normal' ? 'Registrar entrega normal' : 'Registrar adelanto parcial') + '</button>' + (reason ? '<p>' + esc(reason) + '</p>' : '') + '</div>';
      }).join('');
      $('dpDetail').innerHTML = '<h3>Entrega de ' + esc(deliveryLabel(coverageYear(period), period)) + ' · ' + esc(state) + '</h3><p><strong>Cobertura:</strong> ' + ranges[period] + ' de ' + coverageYear(period) + '</p>' + table(r) + '<div class="dp-toolbar">' + actions + '</div><h4>Historial de esta entrega</h4>' + history(r);
    }
    const host = $(completedCurrent() ? 'dpClosedFuture' : 'dpFutureHome');
    if ($('dpFutureSection').parentElement !== host) host.appendChild($('dpFutureSection'));
    $('dpClosedFuture').hidden = !completedCurrent();
    updateFutureInfo();
  }

  // Se conserva el catálogo y los selectores de talla del formulario original.
  ids.forEach(id => {
    const block = $('check_' + id).closest('.prenda-bloque');
    const qty = document.createElement('div'); qty.className = 'dp-qty';
    qty.innerHTML = '<p class="dp-item-status" id="dpStatus_' + id + '"></p><p class="alm-ref" id="dpCode_' + id + '"></p>';
    block.appendChild(qty);
    $('check_' + id).addEventListener('change', syncGroups);
    $(id + '_talla').addEventListener('change', refreshWarehouseCodes);
    $('sexo_opuesto_' + id).addEventListener('change', refreshWarehouseCodes);
  });
  function refreshWarehouseCodes() {
    const A=window.AlmacenReferencias;if(!A)return;
    const plan=record()?.plan||{},gender=$('genero').value;
    ids.forEach(id=>{
      const p=plan[id], actualGender=p?.genero||($('sexo_opuesto_'+id).checked?{M:'F',F:'M'}[gender]:gender);
      A.paint($('dpCode_'+id),id,p?.talla||$(id+'_talla').value,actualGender);
    });
    [1,2,3].forEach(g=>{if($('dpNextCode'+g))A.paint($('dpNextCode'+g),$('dpNextItem'+g).value,$('dpNextSize'+g).value,$('dpNextGender'+g).value);});
  }
  function syncGroups() {
    const r = record(), plan = r?.plan || {}, given = R.totals(r), chosen = {};
    Object.keys(plan).forEach(id => { chosen[R.catalog[id][1]] = id; });
    ids.forEach(id => { if ($('check_' + id).checked) chosen[R.catalog[id][1]] ||= id; });
    ids.forEach(id => {
      const p = plan[id], chk = $('check_' + id), excluded = chosen[R.catalog[id][1]] && chosen[R.catalog[id][1]] !== id;
      const complete = p && (given[id] || 0) >= p.cantidad;
      chk.disabled = !!excluded || !!complete;
      if (chk.disabled) chk.checked = false;
      const active = chk.checked && !chk.disabled;
      $(id + '_talla').disabled = !active || !!p;
      $('sexo_opuesto_' + id).disabled = !active || !!p;
      chk.closest('.prenda-bloque').classList.toggle('activa', active);
      chk.closest('.prenda-bloque').classList.toggle('dp-reserved', !!excluded || !!complete);
      $('dpStatus_' + id).textContent = excluded ? 'No disponible: hay otra prenda elegida o reservada en este grupo.' : p ? 'Recibidas: ' + (given[id] || 0) + ' · Pendientes: ' + (p.cantidad - (given[id] || 0)) : 'Disponible · selección opcional';
    });
    refreshWarehouseCodes();
  }
  function initSignatures(type) {
    const init = who => initFirmaCanvas({ canvas: 'canvas_' + who, hidden: 'firma_' + who + '_data', wrap: 'wrap_' + who, btnLimpiar: 'limpiar_' + who, estado: 'estado_' + who, capturaEnSuelta: true, dpiAware: false, formato: 'image/png' });
    sigWorker ||= init('trabajador');
    sigManager ||= init('encargado');
    sigWorker?.limpiar(); sigManager?.limpiar();
  }
  function openAction(type) {
    if (!employee || !period || !ready) return;
    const block = R.blocked(record(), context(type));
    if (block) { message(block, true); return; }
    closeAction(); clearMessages(); action = type; $('dpAction').hidden = false;
    $('dpActionTitle').textContent = (type === 'normal' ? 'Entrega formal' : 'Adelanto parcial') + ' · ' + deliveryLabel(coverageYear(period), period);
    $('dpActionHelp').textContent = 'Cubre ' + ranges[period].toLowerCase() + ' de ' + coverageYear(period) + '. Entrega programada: ' + deliveryLabel(coverageYear(period), period) + '. La fecha del movimiento es la indicada en los datos del trabajador.';
    $('dpActionHelp').textContent += ' El periodo y el tipo de movimiento son los seleccionados. La fecha se guarda sin restricciones de calendario.';
    if (type === 'normal') $('dpActionHelp').textContent += ' Deben quedar cubiertos los tres grupos. Los grupos ya adelantados están bloqueados y solo se entregan los faltantes.';
    $('dpReasonLabel').hidden = type !== 'adelanto';
    $('dpReason').disabled = type !== 'adelanto';
    $('dpReason').required = type === 'adelanto';
    $('dpModeLabel').hidden = true; $('dpMode').value = 'parcial';
    $('dpMode').querySelector('option[value="completo"]')?.remove();
    $('canvas_encargado').closest('.firma-bloque').hidden = false;
    const r = record(), plan = r?.plan || {}, given = R.totals(r);
    if (!['M', 'F'].includes($('genero').value)) $('genero').value = workerGender(employee);
    const suggestions = R.suggestedItems(records, employee.codigo, $('fecha_entrega').value, r, inductionDefaults[employee.codigo], selectedPrepared(), currentSizes[employee.codigo]);
    if (Object.keys(suggestions).length) $('dpActionHelp').textContent += selectedPrepared() ? ' Se precargaron las tallas guardadas para esta entrega. Puedes ajustar las que aún no están reservadas.' : ' Prendas y tallas precargadas del historial o de la inducción vinculada; puedes ajustar las que aún no están reservadas.';
    ids.forEach(id => {
      const suggested = suggestions[id], displayed = suggested || plan[id];
      $('check_' + id).checked = !!suggested;
      $(id + '_talla').value = displayed?.talla || '';
      $('sexo_opuesto_' + id).checked = !!displayed && displayed.genero !== $('genero').value;
    });
    if (type === 'adelanto') $('dpActionHelp').textContent += ' Desmarca las prendas que no vas a entregar; debe quedar al menos un grupo pendiente.';
    syncGroups(); initSignatures(type); updateFutureInfo();
    $('btn-guardar').textContent = 'Guardar ' + (type === 'normal' ? 'entrega' : 'adelanto');
    $('dpAction').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  const futureGroups = [[1,'Prenda superior'],[2,'Prenda inferior u overol'],[3,'Calzado']];
  $('dpFutureItems').innerHTML = futureGroups.map(([g,label]) => '<div class="dp-next-item"><strong>' + label + '</strong><label>Prenda<select class="input" id="dpNextItem' + g + '"><option value="">Selecciona</option>' + ids.filter(id => R.catalog[id][1] === g).map(id => '<option value="' + id + '">' + esc(R.catalog[id][0]) + '</option>').join('') + '</select></label><label>Talla<select class="input" id="dpNextSize' + g + '"><option value="">Selecciona</option>' + R.sizeOptions(g).map(v => '<option value="' + v + '">' + v + '</option>').join('') + '</select></label><label>Tallaje<select class="input" id="dpNextGender' + g + '"><option value="">Selecciona</option><option value="M">Masculino</option><option value="F">Femenino</option></select></label><p class="alm-ref" id="dpNextCode' + g + '"></p></div>').join('');
  function futureTarget() { return R.nextPeriod(coverageYear(period),period); }
  function completedCurrent() { return !!employee && !!period && R.state(record()) === 'Completado'; }
  function latestCurrent() {
    if (!employee || !period) return false;
    const selected=R.schedule(coverageYear(period),period).date;
    return !Object.values(records).some(r=>r.codigo===employee.codigo && r.movimientos?.length && R.schedule(r.anio,r.periodo).date>selected);
  }
  function editingNext() { return !action && completedCurrent(); }
  function existingFutureProfile() {
    if (!employee || !period) return false;
    const target=futureTarget(), profile=preparedSizes[R.key(employee.codigo,target.anio,target.periodo)];
    try { if (!profile) return false; R.validateSizes(profile.prendas); return true; } catch (_) { return false; }
  }
  function hasNextSizes() {
    if (!employee || !period) return false;
    const target=futureTarget(), key=R.key(employee.codigo,target.anio,target.periodo), profile=preparedSizes[key], next=records[key];
    try {
      if(profile?.origen==='preparada') { R.validateSizes(profile.prendas); return true; }
      if(next?.movimientos.length) { R.validateSizes(Object.entries(next.plan).map(([id,p])=>({id,talla:p.talla,genero:p.genero}))); return true; }
    } catch (_) { return false; }
    return false;
  }
  function closeFuture() { $('dpFuturePanel').hidden = true; futureDirty = false; $('dpFutureMessage').hidden = true; }
  function updateFutureInfo() {
    $('dpFutureCard').hidden = action !== 'normal' || completedCurrent();
    $('dpFutureSection').hidden = action !== 'normal' && !editingNext();
    $('dpFutureButton').textContent = editingNext() ? 'Editar próxima entrega' : 'Registrar tallas para la próxima entrega';
    if (!employee || !period || !ready) { $('dpFutureButton').disabled = true; $('dpFutureSummary').textContent = ''; return; }
    try {
      const target = futureTarget(), key = R.key(employee.codigo,target.anio,target.periodo), profile = preparedSizes[key];
      const started = !!records[key]?.movimientos.length;
      $('dpFutureButton').disabled = (!!records[key] && R.closed(records[key])) || (editingNext() && !latestCurrent());
      $('dpFutureSummary').textContent = 'Próxima entrega: ' + deliveryLabel(target.anio,target.periodo) + '. ' + (hasNextSizes() ? 'Tallas registradas para los tres grupos.' : 'Obligatorio para la entrega normal: registra y guarda las tallas de los tres grupos antes de guardar.') + (started ? ' Las prendas ya reservadas se conservan.' : '');
      if(editingNext()) $('dpFutureSummary').textContent = 'Próxima entrega: ' + deliveryLabel(target.anio,target.periodo) + '. ' + (records[key] && R.closed(records[key]) ? 'Ya está cerrada; sus prendas y tallas no se pueden modificar.' : !existingFutureProfile() ? 'Este registro anterior no tenía tallas futuras. Se precargarán las tallas de la entrega completada para guardarlas por separado.' : 'Puedes editar las tallas futuras ya guardadas. La entrega completada y sus firmas se conservan.' + (started ? ' Las prendas ya entregadas siguen bloqueadas.' : ''));
      if(editingNext() && !latestCurrent()) $('dpFutureSummary').textContent='Solo puedes editar la próxima entrega desde la última entrega registrada de esta persona. Esta entrega anterior se conserva para consulta.';
    } catch (e) { $('dpFutureButton').disabled = true; $('dpFutureSummary').textContent = e.message; }
  }
  function openFuture() {
    if (editingNext() && !latestCurrent()) return;
    if (busy || (action !== 'normal' && !editingNext()) || !employee || !period || !ready) return;
    const target = futureTarget(), key = R.key(employee.codigo,target.anio,target.periodo);
    if (records[key] && R.closed(records[key])) return;
    const profile = preparedSizes[key], chosen = {};
    const add = a => { if (ids.includes(a.id)) chosen[R.catalog[a.id][1]] = a; };
    if (profile) profile.prendas.forEach(add);
    else {
      Object.values(R.suggestedItems(records,employee.codigo,$('fecha_entrega').value,null,inductionDefaults[employee.codigo],selectedPrepared(),currentSizes[employee.codigo])).forEach(add);
      Object.entries(record()?.plan || {}).forEach(([id,p]) => add({ id,talla:p.talla,genero:p.genero }));
      if (action) gather().articulos.forEach(add);
    }
    Object.entries(records[key]?.plan || {}).forEach(([id,p]) => add({id,talla:p.talla,genero:p.genero}));
    const reserved=new Set(Object.keys(records[key]?.plan || {}).map(id=>R.catalog[id][1]));
    futureGroups.forEach(([g]) => { const a = chosen[g]; $('dpNextItem' + g).value = a?.id || ''; $('dpNextSize' + g).value = a?.talla || ''; $('dpNextGender' + g).value = a?.genero || $('genero').value; ['dpNextItem','dpNextSize','dpNextGender'].forEach(prefix=>$(prefix+g).disabled=reserved.has(g)); });
    $('dpFutureTitle').textContent = (editingNext() ? 'Editar tallas guardadas para la entrega de ' : 'Tallas para la entrega de ') + deliveryLabel(target.anio,target.periodo);
    futureDirty = false; $('dpFutureMessage').hidden = true; $('dpFuturePanel').hidden = false;
    refreshWarehouseCodes();
    $('dpFuturePanel').scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
  $('dpFutureButton').addEventListener('click', openFuture);
  $('dpCancelFuture').addEventListener('click', closeFuture);
  $('dpFutureItems').addEventListener('change', () => { futureDirty = true; refreshWarehouseCodes(); });
  $('dpSaveFuture').addEventListener('click', async () => {
    if (editingNext() && !latestCurrent()) return;
    if (busy || (action !== 'normal' && !editingNext()) || !employee || !period || !ready) return;
    const button = $('dpSaveFuture');
    busy = true; button.disabled = true; $('btn-guardar').disabled = true;
    try {
      const prendas = R.validateSizes(futureGroups.map(([g]) => ({ id:$('dpNextItem' + g).value,talla:$('dpNextSize' + g).value,genero:$('dpNextGender' + g).value })));
      accept(await request('prepare_next', { codigo:employee.codigo,anio:coverageYear(period),periodo:period,prendas,editar:editingNext() }));
      futureDirty = false; updateFutureInfo();
      $('dpFutureMessage').textContent = 'Tallas guardadas para la próxima entrega. La entrega actual y sus firmas no cambiaron.';
      $('dpFutureMessage').className = 'dp-message'; $('dpFutureMessage').hidden = false;

    } catch (e) { $('dpFutureMessage').textContent = e.message; $('dpFutureMessage').className = 'dp-message error'; $('dpFutureMessage').hidden = false; }
    finally { busy = false; button.disabled = false; $('btn-guardar').disabled = false; }
  });
  function gather() {
    const gender = $('genero').value, r = record();
    return { ...context(action), id: uuid(), modalidad: action === 'normal' ? 'completo' : 'parcial',
      concepto: action === 'adelanto' ? $('dpReason').value.trim() : 'Entrega normal', observaciones: $('observaciones').value.trim(), genero: gender,
      carnet: $('cambio_carnet_si').checked,
      carnetMotivo: $('cambio_carnet_si').checked ? ($('carnet_motivo_deterioro').checked ? 'deterioro' : $('carnet_motivo_perdida').checked ? 'perdida' : '') : '',
      carnetObservaciones: $('cambio_carnet_si').checked ? $('carnet_observaciones').value.trim() : '',
      firmaTrabajador: sigWorker?.capturar() || null, firmaEncargado: sigManager?.capturar() || null,
      articulos: ids.filter(id => $('check_' + id).checked).map(id => ({ id, cantidad: 1, prevista: r?.plan[id]?.cantidad || 1, talla: $(id + '_talla').value,
        genero: r?.plan[id]?.genero || ($('sexo_opuesto_' + id).checked ? { M: 'F', F: 'M' }[gender] : gender) })) };
  }
  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (busy) return;
    if (!ready) { message('No hay una conexión activa con la base local. Actualiza la página antes de guardar.', true); return; }
    if (!action) { message('Selecciona el periodo y elige registrar una entrega o un adelanto.', true); return; }
    const button = $('btn-guardar'), originalText = button.textContent;
    clearMessages(); busy = true; button.disabled = true; button.textContent = 'Guardando…';
    button.setAttribute('aria-busy', 'true');
    try {
      const move = gather(), missing = [];
      if (action === 'normal' && futureDirty) missing.push('Guarda o cancela los cambios de tallas para la próxima entrega antes de guardar la entrega actual.');
      if (action === 'normal' && !hasNextSizes()) missing.push('Registra y guarda las tallas de los tres grupos para la próxima entrega usando el botón «Registrar tallas para la próxima entrega».');
      const dateError = R.blocked(record(), move);
      if (dateError) missing.push(dateError);
      if (move.tipo === 'adelanto' && !move.concepto) missing.push('Escribe el concepto o motivo del adelanto.');
      if (!['M', 'F'].includes(move.genero)) missing.push('Selecciona el género del trabajador.');
      if (!move.articulos.length) missing.push('Selecciona al menos una prenda.');
      move.articulos.forEach(a => { if (!a.talla) missing.push('Selecciona la talla de ' + R.catalog[a.id][0] + '.'); });
      if (!move.firmaTrabajador) missing.push('Registra la firma del trabajador / quien recibe.');
      if (!move.firmaEncargado) missing.push('Registra la firma del encargado.');
      if (missing.length) throw Error('No se guardó el registro. Revisa lo siguiente:\n• ' + missing.join('\n• '));
      R.validate(records, move);
      accept(await request('commit', { move })); closeAction(); resetCarnet(); render(); message(move.tipo === 'normal' ? 'Entrega guardada y cerrada con ambas firmas. Disponible solo para consulta e impresión.' : 'Adelanto guardado. La dotación y su historial quedaron actualizados.');
      if (move.tipo === 'normal') mostrarGuardadoExitoso();
    } catch (error) { message(error.message, true); }
    finally { busy = false; button.disabled = false; button.textContent = originalText; button.removeAttribute('aria-busy'); }
  });
  $('dpCards').addEventListener('click', e => { const b = e.target.closest('[data-period]'); if (!b || b.disabled) return; closeAction(); period = +b.dataset.period; render(); });
  $('dpDetail').addEventListener('click', e => { const b = e.target.closest('[data-action]'); if (b && !b.disabled) openAction(b.dataset.action); });
  $('dpCancelAction').addEventListener('click', closeAction);
  const initialDate = R.date($('fecha_entrega').value);
  $('dpYear').value = initialDate.year;
  $('fecha_entrega').value = $('fecha_entrega').value;
  $('dpYear').addEventListener('change', () => { closeAction(); period = null; render(); });
  $('fecha_entrega').addEventListener('change', () => { sigWorker?.limpiar(); sigManager?.limpiar(); render(); });
  $('genero').addEventListener('change', () => { if (action) syncGroups(); });

  // Buscador de lectura existente; limpiar la selección evita guardar con un código anterior.
  $('busqueda').addEventListener('input', () => {
    closeAction(); resetCarnet(); employee = null; period = null; $('codigo').value = ''; $('nombre').value = ''; $('cargo').value = ''; $('documento_trabajador').value = ''; render();
    const v = ++searchVersion, q = $('busqueda').value.trim(); clearTimeout(searchTimer);
    $('sugerencias').textContent = ''; if (q.length < 2) { $('sugerencias').style.display = 'none'; return; }
    searchTimer = setTimeout(async () => {
      try {
        const response = await fetch('../Controller/DotacionController.php?action=buscar_empleado&q=' + encodeURIComponent(q));
        const people = await response.json(); if (v !== searchVersion) return;
        $('sugerencias').textContent = '';
        if (!response.ok || !Array.isArray(people)) throw Error(people.error || 'No fue posible consultar los colaboradores.');
        people.filter(p => /^DEMO\d+$/.test(p.codigo)).forEach(p => {
          const b = document.createElement('button'); b.type = 'button'; b.className = 'sugerencia-item'; b.textContent = p.codigo + ' · ' + (p.nombre || p.nombre_empleado);
          b.addEventListener('click', () => { employee = p; fillWorker(); $('sugerencias').style.display = 'none'; period = null; render(); });
          $('sugerencias').appendChild(b);
        });
        if (!$('sugerencias').children.length) $('sugerencias').textContent = 'No se encontraron colaboradores.';
        $('sugerencias').style.display = 'block';
      } catch (error) { message(error.message, true); }
    }, 250);
  });
  $('ver-colaboradores').addEventListener('click', async () => {
    try {
      const response = await fetch('../Controller/DotacionController.php?action=buscar_empleado');
      const people = await response.json();
      if (!response.ok || !Array.isArray(people)) throw Error(people.error || 'No fue posible consultar los colaboradores.');
      $('sugerencias').textContent = '';
      people.forEach(p => {
        const b = document.createElement('button'); b.type = 'button'; b.className = 'sugerencia-item';
        b.style.cssText = 'display:block;width:100%;text-align:left';
        b.textContent = p.codigo + ' · ' + (p.nombre || p.nombre_empleado);
        b.addEventListener('click', () => {
          closeAction(); resetCarnet(); employee = p; period = null;
          fillWorker();
          $('sugerencias').style.display = 'none'; $('mensaje-resultado').style.display = 'none'; render();
        });
        $('sugerencias').appendChild(b);
      });
      $('sugerencias').style.display = 'block';
    } catch (error) {
      const hint = location.port === '8095' ? ' Abre http://127.0.0.1:8097/View/login.php, que tiene la base local habilitada.' : '';
      message(error.message + hint, true);
    }
  });
  document.addEventListener('click', e => { if (!$('sugerencias').contains(e.target) && e.target !== $('busqueda')) $('sugerencias').style.display = 'none'; });


  window.AlmacenReferencias?.load().then(refreshWarehouseCodes);
  render();
  try {
    const response = await fetch(endpoint, { credentials: 'same-origin' }); const data = await response.json();
    if (!response.ok) throw Error(data.error || 'No fue posible consultar los registros.');
    csrf = data.csrf; accept(data); ready = true;
    const query = new URLSearchParams(location.search), code = query.get('codigo');
    if (code) {
      const response = await fetch('../Controller/DotacionController.php?action=buscar_empleado&q=' + encodeURIComponent(code));
      const people = await response.json(); employee = Array.isArray(people) ? people.find(p => p.codigo === code) : null;
      if (employee) {
        fillWorker();
        const y = +query.get('anio'), p = +query.get('periodo');
        const deliveryYear = p === 1 ? y - 1 : y;
        if (Number.isInteger(deliveryYear) && deliveryYear >= 2020 && deliveryYear <= 2099) $('dpYear').value = deliveryYear;
        if ([1, 2, 3].includes(p)) period = p;
      }
    }
    render();
  } catch (error) { message(error.message, true); }
});
