const assert=require('node:assert/strict'),fs=require('fs'),vm=require('node:vm');
const p=require('node:path').resolve(__dirname,'../..'),R=require(p+'/JS/DotacionesPeriodoRules.js');
const a=(id,talla)=>({id,talla,genero:'M',cantidad:1,prevista:1}),shirt=a('camisa','M'),pants=a('pantalon','32'),boots=a('botas','39');
const m=articulos=>({id:'normal-client-123456',codigo:'DEMO001',anio:2027,periodo:1,tipo:'normal',modalidad:'completo',fecha:'2026-12-15',observaciones:'',genero:'M',carnet:false,firmaTrabajador:'data:image/png;base64,AAAA',firmaEncargado:'data:image/png;base64,AAAA',articulos});
assert.throws(()=>R.validate({},m([shirt])),/tres grupos/);assert.throws(()=>R.validate({},m([shirt,pants])),/tres grupos/);assert(R.validate({},m([shirt,pants,boots])));
const r={codigo:'DEMO001',anio:2027,periodo:1,plan:{camisa:{cantidad:1,talla:'M',genero:'M'},pantalon:{cantidad:1,talla:'32',genero:'M'}},movimientos:[{id:'old-advance-123456',tipo:'adelanto',modalidad:'parcial',fecha:'2026-10-15',articulos:[shirt,pants]}]};
assert(R.validate({'DEMO001|2027|1':r},m([boots])));assert.throws(()=>R.validate({'DEMO001|2027|1':r},m([shirt,boots])),/pendiente/);
const source=fs.readFileSync(p+'/JS/DotacionesPeriodos.js','utf8');const code=source.slice(source.indexOf('  function syncGroups()'),source.indexOf('  function initSignatures('));
const nodes={};for(const id of Object.keys(R.catalog)){nodes['check_'+id]={checked:false,closest:()=>({classList:{toggle(){}}})};for(const suffix of [id+'_talla','sexo_opuesto_'+id,'dpStatus_'+id])nodes[suffix]={};}
const c={R,ids:Object.keys(R.catalog),$:id=>nodes[id],record:()=>r};vm.createContext(c);vm.runInContext(code,c);c.syncGroups();
for(const [id,entry] of Object.entries(R.catalog))assert.equal(nodes['check_'+id].disabled,entry[1]!==3,id);
nodes.check_botas.checked=true;c.syncGroups();assert.equal(nodes.check_botas.disabled,false);assert.equal(nodes.check_zapatos.disabled,true);assert.equal(nodes.check_zapatos_seguridad.disabled,true);
const legacy={...r,plan:{camisa:r.plan.camisa},movimientos:[{...m([shirt])}]};assert.equal(R.state(legacy,'2026-12-15'),'Entrega anterior incompleta');
console.log('OK: cliente exige tres grupos acumulados; formulario bloquea los dos grupos adelantados y deja elegir solo calzado; historial incompleto anterior identificado.');
