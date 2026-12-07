/* Reglas del simulador. El controlador PHP vuelve a comprobar cada operación. */
(function (root, factory) {
  const api = factory();
  if (typeof module === 'object' && module.exports) module.exports = api;
  else root.DotacionesPeriodoRules = api;
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
  'use strict';
  const catalog = {
    camisa: ['Camibuso', 1], camisa_oxford: ['Camisa Oxford', 1], camisa_polo: ['Camisa Polo', 1],
    pantalon: ['Pantalón', 2], sudadera: ['Sudadera', 2], jean: ['Jean', 2], overol: ['Overol', 2],
    zapatos_seguridad: ['Zapatos de seguridad', 3], zapatos: ['Zapatos', 3], botas: ['Botas', 3]
  };
  const retired = ['camisa_oxford', 'camisa_polo'];
  const activeIds = Object.keys(catalog).filter(id => !retired.includes(id));
  const key = (code, year, period) => `${code}|${year}|${period}`;
  function date(value) {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
    if (!m) throw Error('Indica una fecha válida.');
    const y = +m[1], month = +m[2], day = +m[3], d = new Date(Date.UTC(y, month - 1, day));
    if (y < 2019 || y > 2100 || d.getUTCFullYear() !== y || d.getUTCMonth() + 1 !== month || d.getUTCDate() !== day) throw Error('Fecha inválida (2019–2100).');
    return { year: y, month, period: Math.ceil(month / 4) };
  }
  function totals(r) {
    const result = {};
    (r?.movimientos || []).forEach(m => m.articulos.forEach(a => { result[a.id] = (result[a.id] || 0) + a.cantidad; }));
    return result;
  }
  function completeCoverage(r) {
    const plan = r?.plan || {}, given = totals(r), groups = new Set();
    for (const id of Object.keys(plan)) {
      groups.add(catalog[id][1]);
      if ((given[id] || 0) !== plan[id].cantidad) return false;
    }
    return groups.size === 3;
  }
  const lockedMessage = 'Entrega cerrada con las firmas del trabajador y del encargado. Solo permite consulta e impresión; sus datos y firmas no se pueden modificar.';
  const signed = m => typeof m?.firmaTrabajador === 'string' && !!m.firmaTrabajador.trim() && typeof m?.firmaEncargado === 'string' && !!m.firmaEncargado.trim();
  const locked = r => (r?.movimientos || []).some(m => signed(m) && (m.tipo === 'normal' || completeCoverage(r)));
  const closed = r => locked(r) || (r?.movimientos || []).some(m => m.tipo === 'normal' || (m.modalidad === 'completo' && completeCoverage(r)));
  function schedule(year, period) {
    if (!Number.isInteger(year) || year < 2020 || year > 2100 || ![1, 2, 3].includes(period)) throw Error('Año o periodo de cobertura inválido.');
    const deliveryYear = period === 1 ? year - 1 : year, month = { 1: 12, 2: 4, 3: 8 }[period];
    const scheduled = new Date(Date.UTC(deliveryYear, month - 1, month === 12 ? 20 : 30));
    return { year: deliveryYear, month, date: scheduled.toISOString().slice(0, 10) };
  }
  function deliveryPeriods(year) {
    if (!Number.isInteger(year) || year < 2020 || year > 2099) throw Error('Año de entrega inválido (2020–2099).');
    return [{ anio: year, periodo: 2, mesEntrega: 4 }, { anio: year, periodo: 3, mesEntrega: 8 }, { anio: year + 1, periodo: 1, mesEntrega: 12 }];
  }
  function state(r, now) {
    if (!r?.movimientos.length) return 'Pendiente';
    if (closed(r) && completeCoverage(r)) return 'Completado';
    return 'Adelantado parcialmente';
  }
  function pendingGroups(r) {
    const given=totals(r), covered=new Set();
    Object.entries(r?.plan || {}).forEach(([id,p])=>{if((given[id]||0)>=p.cantidad)covered.add(catalog[id][1]);});
    return [1,2,3].filter(g=>!covered.has(g));
  }
  function blocked(r, input) {
    try {
      date(input.fecha);
      if (locked(r)) return lockedMessage;
      if ((r?.movimientos || []).some(m => m.tipo === 'normal') && !completeCoverage(r)) return 'Existe una entrega normal anterior incompleta. Requiere revisión; no se puede crear una segunda entrega normal ni repetir las prendas recibidas.';
      if (closed(r)) return 'Periodo completado. No admite otra entrega ni adelanto.';
      if (input.tipo === 'adelanto' && pendingGroups(r).length <= 1) return 'Solo falta un grupo. Registra una entrega normal para completarlo.';
      if ((r?.movimientos || []).some(m => m.tipo === 'normal' && input.tipo === 'normal')) return 'Ya existe una entrega normal.';
      return '';
    } catch (e) { return e.message; }
  }
  // Preferencias de recepción: solo prendas recibidas, nunca planes ni firmas.
  function lastReceived(records, code, asOf) {
    date(asOf);
    const moves = [];
    Object.values(records).filter(r => r.codigo === code).forEach(r => {
      (r.movimientos || []).forEach((m, index) => {
        if (m.fecha <= asOf) moves.push({ move: m, scheduled: schedule(r.anio, r.periodo).date, index });
      });
    });
    moves.sort((a, b) => a.move.fecha.localeCompare(b.move.fecha) || a.scheduled.localeCompare(b.scheduled) || a.index - b.index);
    const groups = {};
    moves.forEach(({ move }) => (move.articulos || []).forEach(a => {
      if (!catalog[a.id] || !(a.cantidad > 0)) return;
      // Una opción retirada más reciente invalida la sugerencia antigua de su grupo.
      groups[catalog[a.id][1]] = activeIds.includes(a.id)
        ? { id: a.id, talla: a.talla, genero: a.genero, fecha: move.fecha } : null;
    }));
    return Object.fromEntries(Object.values(groups).filter(Boolean).map(a => [a.id, a]));
  }
  function suggestedItems(records, code, asOf, current, induction = null, prepared = null, registered = null) {
    const previous = registered ? Object.fromEntries((registered.prendas || []).filter(a => activeIds.includes(a.id)).map(a => [a.id, { ...a }])) : lastReceived(records, code, asOf);
    // Las tallas vinculadas son preferencias de la persona, no movimientos fechados.
    if (induction) {
      const receivedGroups = new Set();
      Object.values(records).filter(r => r.codigo === code).forEach(r => (r.movimientos || []).forEach(m => m.articulos.forEach(a => { if (catalog[a.id] && a.cantidad > 0) receivedGroups.add(catalog[a.id][1]); })));
      (induction.prendas || []).forEach(a => { if (activeIds.includes(a.id) && !receivedGroups.has(catalog[a.id][1])) previous[a.id] = { ...a }; });
    }
    (prepared?.prendas || []).forEach(a => {
      if (!activeIds.includes(a.id)) return;
      const group = catalog[a.id][1];
      Object.keys(previous).forEach(id => { if (catalog[id][1] === group) delete previous[id]; });
      previous[a.id] = { ...a };
    });
    const plan = current?.plan || {}, given = totals(current), reserved = new Set(Object.keys(plan).map(id => catalog[id][1]));
    const result = {};
    Object.values(previous).forEach(a => { if (!reserved.has(catalog[a.id][1])) result[a.id] = { ...a }; });
    activeIds.forEach(id => {
      if (plan[id] && (given[id] || 0) < plan[id].cantidad) result[id] = { id, talla: plan[id].talla, genero: plan[id].genero };
    });
    return result;
  }
  function nextPeriod(year, period) {
    schedule(year, period);
    const next = { anio: period === 3 ? year + 1 : year, periodo: period === 3 ? 1 : period + 1 };
    schedule(next.anio, next.periodo);
    return next;
  }
  function sizeOptions(group) {
    return group === 1 ? ['XS','S','M','L','XL','XXL','XXXL'] : Array.from({ length: group === 2 ? 22 : 12 }, (_, i) => String(group === 2 ? 4 + i * 2 : 34 + i));
  }
  function validateSizes(items) {
    if (!Array.isArray(items) || items.length !== 3) throw Error('Selecciona una prenda con talla por cada uno de los tres grupos.');
    const groups = new Set();
    const clean = items.map(a => {
      if (!activeIds.includes(a.id)) throw Error('Prenda no disponible para la próxima entrega.');
      const group = catalog[a.id][1];
      if (groups.has(group) || !sizeOptions(group).includes(a.talla) || !['M','F'].includes(a.genero)) throw Error('Revisa la prenda, la talla y el tallaje de cada grupo.');
      groups.add(group); return { id: a.id, talla: a.talla, genero: a.genero };
    });
    return clean.sort((a,b) => catalog[a.id][1] - catalog[b.id][1]);
  }
  function validate(records, move) {
    const r = records[key(move.codigo, move.anio, move.periodo)];
    if (!/^DEMO\d+$/.test(move.codigo) || !Number.isInteger(move.anio) || move.anio < 2020 || move.anio > 2100 || ![1, 2, 3].includes(move.periodo)) throw Error('Selecciona colaborador, año y periodo válidos.');
    if (!['normal', 'adelanto'].includes(move.tipo) || !['parcial', 'completo'].includes(move.modalidad)) throw Error('Acción inválida.');
    if (move.tipo === 'adelanto' && move.modalidad !== 'parcial') throw Error('Solo se permiten adelantos parciales. Para completar los tres grupos registra una entrega normal.');
    const reason = blocked(r, move); if (reason) throw Error(reason);
    if ((r?.movimientos || []).some(m => m.id === move.id)) throw Error('El movimiento ya fue registrado.');
    const conceptText = String(move.concepto ?? '');
    if ((move.tipo === 'adelanto' && !conceptText.trim()) || conceptText.length > 1000 || move.observaciones.length > 2000) throw Error('Indica el motivo del adelanto y revisa la longitud de las observaciones.');
    if (!['M', 'F'].includes(move.genero) || typeof move.carnet !== 'boolean') throw Error('Selecciona género y cambio de carnet.');
    const cardReason = move.carnetMotivo ?? '', cardNotes = move.carnetObservaciones ?? '';
    if (typeof cardReason !== 'string' || typeof cardNotes !== 'string') throw Error('El motivo y las observaciones del carnet deben ser texto.');
    if (Array.from(cardNotes.trim()).length > 500) throw Error('Las observaciones del cambio de carnet admiten hasta 500 caracteres.');
    if (move.carnet && !['deterioro', 'perdida'].includes(cardReason)) throw Error('Selecciona un único motivo del cambio de carnet: Deterioro o Pérdida.');
    if (!move.carnet && (cardReason !== '' || cardNotes.trim() !== '')) throw Error('No se puede guardar motivo u observaciones de carnet si no hay cambio.');
    if (!Array.isArray(move.articulos) || !move.articulos.length || move.articulos.length > 10) throw Error('Selecciona al menos una prenda.');
    const plan = structuredClone(r?.plan || {}), given = totals(r), groups = {}, seen = new Set();
    Object.keys(plan).forEach(id => { groups[catalog[id][1]] = id; });
    move.articulos.forEach(a => {
      if (retired.includes(a.id)) throw Error('Camisa Oxford y Camisa Polo no están disponibles para nuevas entregas.');
      if (!catalog[a.id] || seen.has(a.id)) throw Error('Prenda inexistente o repetida.');
      seen.add(a.id);
      const group = catalog[a.id][1];
      if (groups[group] && groups[group] !== a.id) throw Error('Solo se admite una opción por grupo; también se conservan las elecciones adelantadas.');
      groups[group] = a.id;
      if (a.cantidad !== 1 || a.prevista !== (plan[a.id]?.cantidad || 1)) throw Error('Solo se permite una unidad por prenda y trabajador.');
      const sizes = group === 1 ? ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL'] : Array.from({ length: group === 2 ? 22 : 12 }, (_, i) => String(group === 2 ? 4 + i * 2 : 34 + i));
      if (!sizes.includes(a.talla) || !['M', 'F'].includes(a.genero)) throw Error('Indica talla y género válidos del catálogo para cada prenda.');
      const old = plan[a.id];
      if (old && (old.cantidad !== a.prevista || old.talla !== a.talla || old.genero !== a.genero)) throw Error('No se puede cambiar la prenda, talla, género o cantidad prevista reservados.');
      given[a.id] = (given[a.id] || 0) + a.cantidad;
      if (given[a.id] > a.prevista) throw Error('Cantidad superior al saldo pendiente.');
      plan[a.id] = { cantidad: a.prevista, talla: a.talla, genero: a.genero };
    });
    if ((move.tipo === 'normal' || move.modalidad === 'completo') && Object.keys(groups).length !== 3) throw Error(move.tipo === 'normal' ? 'La entrega normal debe completar los tres grupos: camisas, ropa inferior u overol y calzado. Las prendas ya adelantadas se cuentan y no se entregan otra vez.' : 'Para un adelanto completo debes cubrir los tres grupos: camisas, ropa inferior u overol y calzado. Si falta un grupo, registra un adelanto parcial.');
    if (move.tipo === 'normal' || move.modalidad === 'completo') {
      Object.keys(plan).forEach(id => { if ((given[id] || 0) !== plan[id].cantidad) throw Error('La entrega formal o adelanto completo debe cubrir todas las cantidades previstas.'); });
    }
    if (move.tipo === 'adelanto' && move.modalidad === 'parcial' && Object.keys(groups).length === 3 && Object.keys(plan).every(id => given[id] === plan[id].cantidad)) throw Error('La entrega completa los tres grupos. Regístrala como entrega normal.');
    const signature = s => /^data:image\/(png|jpeg);base64,[A-Za-z0-9+/=]+$/.test(s || '') && s.length <= 400000;
    if (!signature(move.firmaTrabajador)) throw Error('Falta la firma de quien recibe.');
    if (!signature(move.firmaEncargado)) throw Error('Falta la firma del encargado.');
    return true;
  }
  return { catalog, activeIds, nextPeriod, sizeOptions, validateSizes, lastReceived, suggestedItems, key, date, schedule, deliveryPeriods, totals, completeCoverage, signed, locked, lockedMessage, closed, state, blocked, validate, pendingGroups };
});
