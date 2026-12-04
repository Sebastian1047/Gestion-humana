const assert=require('node:assert/strict'),fs=require('fs');
const root=require('node:path').resolve(__dirname,'../..');const R=require(root+'/JS/DotacionesPeriodoRules.js');
const base={id:'unit-test-123456',codigo:'DEMO001',anio:2027,periodo:2,fecha:'2027-04-15',tipo:'adelanto',modalidad:'parcial',concepto:'Entrega',observaciones:'',genero:'M',carnet:false,firmaTrabajador:'data:image/png;base64,AAAA',firmaEncargado:null};
const item={id:'camisa',cantidad:1,prevista:1,talla:'M',genero:'M'};
assert(R.validate({},{...base,articulos:[item]}));
assert.throws(()=>R.validate({},{...base,articulos:[{...item,cantidad:2,prevista:2}]}),/una unidad/);
assert.throws(()=>R.validate({},{...base,articulos:[{...item,prevista:2}]}),/una unidad/);
const s=fs.readFileSync(root+'/JS/DotacionesPeriodos.js','utf8');assert(!/dpQty_|dpTotal_|Cantidad entregada ahora|Cantidad total prevista/.test(s));assert(s.includes('cantidad: 1'));
console.log('OK: cantidad unitaria en cliente; campos y referencias eliminados del formulario.');
