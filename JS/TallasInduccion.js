document.addEventListener('DOMContentLoaded',async()=>{
  'use strict';
  const $=id=>document.getElementById(id),R=window.DotacionesPeriodoRules;
  let rows=[],csrf='',editing=null,busy=false;
  const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const names={pendiente:'Pendiente de vinculación',vinculado:'Vinculado',no_vinculado:'No se vinculó'};
  const groups=[[1,'Prenda superior'],[2,'Prenda inferior u overol'],[3,'Calzado']];
  const sizes=g=>g===1?['XS','S','M','L','XL','XXL','XXXL']:Array.from({length:g===2?22:12},(_,i)=>String(g===2?4+i*2:34+i));
  $('prendas').innerHTML=groups.map(([g,label])=>'<div class="talla-card"><label>'+label+'<select id="prenda'+g+'" required><option value="">Selecciona</option>'+R.activeIds.filter(id=>R.catalog[id][1]===g).map(id=>'<option value="'+id+'">'+R.catalog[id][0]+'</option>').join('')+'</select></label><label>Talla<select id="talla'+g+'" required><option value="">Selecciona</option>'+sizes(g).map(s=>'<option>'+s+'</option>').join('')+'</select></label><label class="opuesto"><input type="checkbox" id="opuesto'+g+'">Sexo opuesto</label><p class="alm-ref" id="indCode'+g+'"></p></div>').join('');
  function refreshCodes(){const A=window.AlmacenReferencias;if(!A)return;const gender=$('genero').value;groups.forEach(([g])=>A.paint($('indCode'+g),$('prenda'+g).value,$('talla'+g).value,$('opuesto'+g).checked?{M:'F',F:'M'}[gender]:gender));}
  $('induccionForm').addEventListener('change',refreshCodes);
  function message(text,error=false){$('mensaje').textContent=text;$('mensaje').className=error?'error':'';$('mensaje').focus();}
  async function request(action,data={}){
    const url='../Controller/InduccionController.php';
    const response=await fetch(url,action?{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({action,...data})}:{credentials:'same-origin'});
    let result;try{result=await response.json();}catch(_){throw Error('La aplicación no devolvió una respuesta válida. Verifica que esté iniciada con la base local.');}
    if(!response.ok)throw Error(result.error||'No fue posible completar la operación.');
    rows=result.rows;csrf=result.csrf;render();return result;
  }
  async function run(fn){if(busy)return;busy=true;document.querySelectorAll('button').forEach(b=>b.disabled=true);try{await fn();}catch(e){message(e.message,true);}finally{busy=false;document.querySelectorAll('button').forEach(b=>b.disabled=false);}}
  function reset(){editing=null;$('induccionForm').reset();$('tipo').disabled=false;$('documento').readOnly=false;$('formTitle').textContent='Nuevo registro';const now=new Date();$('fecha').value=[now.getFullYear(),String(now.getMonth()+1).padStart(2,'0'),String(now.getDate()).padStart(2,'0')].join('-');refreshCodes();}
  function render(){
    const state=$('estado').value,q=$('filtro').value.toLocaleLowerCase();
    const shown=rows.filter(r=>(!state||r.estado===state)&&[r.documento,r.nombre,r.codigo].join(' ').toLocaleLowerCase().includes(q));
    $('resumen').textContent=shown.length+' registro(s)';
    const tableRows=shown.map(r=>{
      let note='';
      if(r.estado==='pendiente'){
        if(r.coincidencias===0)note='<p>No aparece todavía un colaborador con este documento.</p>';
        else if(r.coincidencias>1)note='<p>Hay varios colaboradores con este documento. Requiere revisión; no se vinculará automáticamente.</p>';
        else if(r.candidato){const p=r.candidato;note='<p>Coincidencia: '+esc(p.codigo)+' · '+esc(p.nombre)+'</p>'+(p.confirmable?'<p>La fuente no informa tipo de documento. Verifique que corresponde a '+esc(r.tipo)+' antes de vincular.</p><button type="button" class="btn" data-link="'+r.id+'">Verifiqué el documento: vincular</button>':'<p>Tipo informado: '+esc(p.tipo)+'. '+(p.tipo===r.tipo?'Pulse «Buscar colaboradores registrados» para vincular.':'El tipo no coincide. Revise los datos antes de continuar.')+'</p>');}
      }
      const garments=groups.map(([group])=>{
        const a=r.prendas.find(a=>R.catalog[a.id]?.[1]===group);
        return '<td>'+(a?'<strong>'+esc(R.catalog[a.id]?.[0]||a.id)+'</strong><br>Talla: '+esc(a.talla)+'<br><span class="muted">Tallaje '+(a.genero==='F'?'femenino':'masculino')+'</span>':'—')+'</td>';
      }).join('');
      const actions=(r.estado!=='no_vinculado'?'<button class="btn" type="button" data-edit="'+esc(r.id)+'">Editar tallas</button>':'')+(r.estado==='pendiente'?'<button class="btn" type="button" data-dismiss="'+esc(r.id)+'">No se vinculó</button>':'');
      return '<tr><th scope="row">'+esc(r.nombre)+'</th><td>'+esc(r.tipo)+'<br>'+esc(r.documento)+'</td><td class="induccion-nowrap">'+esc(r.fecha)+'</td><td>'+(r.genero==='F'?'Femenino':'Masculino')+'</td>'+garments+'<td><span class="induccion-estado '+esc(r.estado)+'">'+esc(names[r.estado])+'</span></td><td>'+esc(r.codigo||'—')+'</td><td>'+esc(r.creado_por)+'</td><td class="induccion-acciones">'+actions+(note?'<details><summary>Vinculación</summary>'+note+'</details>':'')+(!actions&&!note?'—':'')+'</td></tr>';
    }).join('');
    $('lista').innerHTML='<div class="induccion-table-wrap" role="region" aria-label="Tabla de personas registradas en inducción" tabindex="0"><table class="induccion-table"><caption>Personas registradas en inducción</caption><thead><tr>'+['Nombre completo','Documento','Fecha de inducción','Género','Prenda superior','Prenda inferior / overol','Calzado','Estado','Código','Registró','Acciones'].map(label=>'<th scope="col">'+label+'</th>').join('')+'</tr></thead><tbody>'+(tableRows||'<tr><td colspan="11" class="induccion-vacio">No hay registros para este filtro.</td></tr>')+'</tbody></table></div>';

  }
  $('induccionForm').addEventListener('submit',e=>{e.preventDefault();run(async()=>{
    const genero=$('genero').value;
    const data={id:editing?.id||0,revision:editing?.revision||0,tipo:$('tipo').value,documento:$('documento').value,nombre:$('nombre').value,fecha:$('fecha').value,genero,prendas:groups.map(([g])=>({id:$('prenda'+g).value,talla:$('talla'+g).value,genero:$('opuesto'+g).checked?{M:'F',F:'M'}[genero]:genero}))};
    const result=await request('save',data);reset();message(result.message);
  });});
  $('lista').addEventListener('click',e=>{
    const b=e.target.closest('button');if(!b||busy)return;
    const id=+(b.dataset.edit||b.dataset.link||b.dataset.dismiss),r=rows.find(r=>+r.id===id);if(!r)return;
    if(b.dataset.edit){editing=r;$('formTitle').textContent='Editar registro de '+r.nombre;for(const key of ['tipo','documento','nombre','fecha','genero'])$(key).value=r[key];$('tipo').disabled=r.estado==='vinculado';$('documento').readOnly=r.estado==='vinculado';for(const[g]of groups){const a=r.prendas.find(a=>R.catalog[a.id]?.[1]===g);$('prenda'+g).value=a?.id||'';$('talla'+g).value=a?.talla||'';$('opuesto'+g).checked=!!a&&a.genero!==r.genero;}refreshCodes();$('induccionForm').scrollIntoView({behavior:'smooth'});return;}
    if(b.dataset.link&&!confirm('¿Verificó que '+r.tipo+' '+r.documento+' corresponde al colaborador '+r.candidato.codigo+' ('+r.candidato.nombre+')?'))return;
    if(b.dataset.dismiss&&!confirm('¿Marcar como no vinculado? El registro se conservará.'))return;
    run(async()=>{const result=await request(b.dataset.link?'link':'dismiss',{id:r.id,revision:r.revision,confirmar_tipo:true});reset();message(result.message);});
  });
  $('buscar').addEventListener('click',()=>run(async()=>{const result=await request('reconcile');reset();message(result.message);}));
  $('actualizar').addEventListener('click',()=>run(async()=>{await request();reset();message('Lista actualizada.');}));
  $('cancelar').addEventListener('click',reset);$('estado').addEventListener('change',render);$('filtro').addEventListener('input',render);
  window.AlmacenReferencias?.load().then(refreshCodes);
  reset();await run(()=>request());
});
