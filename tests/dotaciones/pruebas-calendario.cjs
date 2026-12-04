const fs=require('fs'),assert=require('node:assert/strict');
const R=require(require('node:path').resolve(__dirname,'../../JS/DotacionesPeriodoRules.js'));
const cases=JSON.parse(fs.readFileSync(__dirname+'/casos-calendario.json','utf8'));
const items=[{id:'camisa',talla:'M',genero:'M',cantidad:1,prevista:1},{id:'pantalon',talla:'32',genero:'M',cantidad:1,prevista:1},{id:'botas',talla:'39',genero:'M',cantidad:1,prevista:1}];
for(const [anio,periodo,tipo,fecha,expected] of cases){
 const m={id:'calendar-check-123456',codigo:'DEMO001',anio,periodo,tipo,fecha,modalidad:'completo',concepto:tipo==='adelanto'?'Solicitud':'',observaciones:'',genero:'M',carnet:false,firmaTrabajador:'data:image/png;base64,AAAA',firmaEncargado:tipo==='normal'?'data:image/png;base64,AAAA':null,articulos:items};
 let accepted=true;try{R.validate({},m);}catch(e){accepted=false;}assert.equal(accepted,expected,JSON.stringify({anio,periodo,tipo,fecha}));
}
const r={codigo:'DEMO001',anio:2027,periodo:1,plan:{camisa:{cantidad:1,talla:'M',genero:'M'}},movimientos:[{tipo:'adelanto',modalidad:'parcial',articulos:[items[0]]}]};
assert.equal(R.state(r,'2026-11-30'),'Adelantado parcialmente');assert.equal(R.state(r,'2026-12-01'),'Pendiente de completar');
r.plan={camisa:{cantidad:1},pantalon:{cantidad:1},botas:{cantidad:1}};r.movimientos[0].modalidad='completo';r.movimientos[0].articulos=items;
assert.equal(R.state(r,'2026-11-30'),'Adelantado completamente');assert.equal(R.state(r,'2026-12-01'),'Completado');
assert.deepEqual(R.schedule(2027,1),{year:2026,month:12,date:'2026-12-01',advanceStart:'2026-09-01'});
console.log(cases.length+' casos de calendario JavaScript correctos; estados parciales/completos y cruce de año correctos.');

const old={...r,anio:2026,movimientos:[{tipo:'normal',fecha:'2026-04-01',articulos:items}]};assert.equal(R.state(old,'2026-04-01'),'Entrega fuera del mes programado');console.log('OK: registro anterior marcado fuera de fecha.');
