document.addEventListener('DOMContentLoaded',()=>{
  'use strict';
  const $=id=>document.getElementById(id),endpoint='../Controller/TallasExistenciasController.php';
  const names={camisa:'Camibuso',pantalon:'Pantalón',sudadera:'Sudadera',jean:'Jean',overol:'Overol',zapatos_seguridad:'Zapatos de seguridad',zapatos:'Zapatos',botas:'Botas'};
  const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  let busy=false;
  const selection=()=>({anio:$('almYear').value,mes:document.querySelector('input[name="almMonth"]:checked').value});
  function message(text,error=false){$('almMessage').textContent=text;$('almMessage').className='alm-message'+(error?' error':'');$('almMessage').hidden=false;}
  async function json(url,options){const response=await fetch(url,options);const result=await response.json();if(!response.ok)throw Error(result.error||'No se pudo completar la consulta.');return result;}
  function lock(value){busy=value;['almConsultar','almCompare','almYear','almNeedsFile','almFile','almDate','almSheet'].forEach(id=>$(id).disabled=value);document.querySelectorAll('input[name="almMonth"]').forEach(el=>el.disabled=value);}
  function render(data){
    $('almSummary').textContent=data.personas+' personas · '+data.unidades+' prendas · '+({4:'Abril',8:'Agosto',12:'Diciembre'}[data.mes])+' de '+data.anio+(data.fecha_inventario?' · Inventario al '+data.fecha_inventario:'');
    $('almRows').innerHTML=data.resumen.map(r=>'<tr class="'+(r.faltante===null?'pending':'ok')+'"><td>'+esc(r.codigo_bodega||'Por revisar')+(r.referencias_revision?.length?'<small>Referencias: '+esc(r.referencias_revision.join(', '))+'</small>':'')+'</td><td>'+esc(names[r.prenda]||r.prenda)+'</td><td>'+esc(r.talla)+'</td><td>'+esc(r.genero||'Ambos')+'</td><td>'+r.necesaria+'</td><td>'+esc(r.existencia??'Pendiente')+'</td><td>'+esc(r.faltante??'Pendiente')+'</td><td>'+esc(r.estado)+'</td></tr>').join('')||'<tr><td colspan="8">No hay prendas para esta entrega.</td></tr>';
    $('almDetail').innerHTML='<table class="alm-table"><thead><tr><th>Código</th><th>Persona</th><th>Prenda</th><th>Talla / tallaje</th><th>Origen</th></tr></thead><tbody>'+data.detalle.map(r=>'<tr><td>'+esc(r.codigo)+'</td><td>'+esc(r.nombre)+'</td><td>'+esc(names[r.prenda]||r.prenda)+'</td><td>'+esc(r.talla+' / '+r.genero)+'</td><td>'+esc(r.origen)+'</td></tr>').join('')+'</tbody></table>';
    const warnings=data.advertencias.map(r=>r.codigo+' · '+r.nombre+': '+r.mensaje).concat(data.incidencias_inventario||[]);
    if(data.referencias_sin_necesidad?.length)warnings.push('Referencias del inventario sin necesidad en esta entrega: '+data.referencias_sin_necesidad.map(r=>r.codigo).join(', ')+'.');
    $('almReview').innerHTML=warnings.length?'<details open><summary>Datos por revisar ('+warnings.length+')</summary><ul>'+warnings.map(t=>'<li>'+esc(t)+'</li>').join('')+'</ul></details>':'';
    $('almExcel').href=endpoint+'?'+new URLSearchParams({action:'excel',token:data.token});
    $('almPdf').href=endpoint+'?'+new URLSearchParams({action:'pdf',token:data.token});
    $('almResult').hidden=false;
  }
  function reset(){ $('almResult').hidden=true;$('almMessage').hidden=true;$('almNeedsFile').value=''; }
  $('almYear').addEventListener('change',reset);
  document.querySelectorAll('input[name="almMonth"]').forEach(el=>el.addEventListener('change',reset));
  $('almNeedsForm').addEventListener('submit',async e=>{
    e.preventDefault();if(busy)return;lock(true);
    try{
      const data=await json(endpoint+'?'+new URLSearchParams({action:'necesidades',...selection()}));
      const response=await fetch(endpoint+'?'+new URLSearchParams({action:'excel',anio:data.anio,mes:data.mes,revision_dotaciones:data.revision_dotaciones,revision_equivalencias:data.revision_equivalencias}));
      if(!response.ok){const error=await response.json();throw Error(error.error||'No se pudo descargar el Excel.');}
      const url=URL.createObjectURL(await response.blob()),a=document.createElement('a');a.href=url;a.download='TallasPedidas_'+data.anio+'_'+({4:'Abril',8:'Agosto',12:'Diciembre'}[data.mes])+'.xlsx';document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),30000);
      message('Excel generado para '+({4:'Abril',8:'Agosto',12:'Diciembre'}[data.mes])+' de '+data.anio+'. '+data.personas+' personas y '+data.unidades+' prendas. Súbelo junto al archivo de existencias en el Paso 2.');
    }catch(error){message(error.message,true);}finally{lock(false);}
  });
  $('almInventoryForm').addEventListener('submit',async e=>{
    e.preventDefault();if(busy)return;
    if(!$('almNeedsForm').reportValidity())return;
    const tallas=$('almNeedsFile').files[0],inventory=$('almFile').files[0];if(!tallas||!inventory){message('Selecciona los dos archivos Excel.',true);return;}
    const selected=selection(),body=new FormData();body.append('archivo_tallas',tallas);body.append('archivo_existencias',inventory);body.append('fecha_inventario',$('almDate').value);body.append('hoja_inventario',$('almSheet').value);
    lock(true);$('almResult').hidden=true;
    try{const current=await json(endpoint+'?'+new URLSearchParams({action:'necesidades',...selected}));Object.entries({...selected,revision_dotaciones:current.revision_dotaciones,revision_equivalencias:current.revision_equivalencias}).forEach(([k,v])=>body.append(k,v));const result=await json(endpoint+'?action=comparar',{method:'POST',headers:{'X-CSRF-Token':current.csrf},body});render(result);message('Cruce terminado. Referencias pendientes de revisión: '+result.pendientes_revision+'.');}
    catch(error){message(error.message,true);}finally{lock(false);}
  });
});
