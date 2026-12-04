/* Consulta de códigos existentes en Equivalencias de almacén. No modifica
   el catálogo ni convierte una referencia pendiente en un código verificado. */
(function(){
  'use strict';
  let rows=null, failed=false, loading=null;
  function load(){
    if(loading)return loading;
    loading=fetch('../Controller/EquivalenciasController.php',{credentials:'same-origin',cache:'no-store'})
      .then(async response=>{const data=await response.json();if(!response.ok||!Array.isArray(data.filas))throw Error('Catálogo no disponible');rows=data.filas.filter(r=>Number(r.activa)===1);})
      .catch(()=>{failed=true;rows=[];});
    return loading;
  }
  function describe(id,size,gender){
    if(!id||!size)return {text:'Código de almacén: selecciona prenda y talla.',kind:''};
    if(rows===null)return {text:'Código de almacén: consultando...',kind:''};
    if(failed)return {text:'Código de almacén: no se pudo consultar el catálogo.',kind:'pending'};
    if(!['M','F'].includes(gender))return {text:'Código de almacén: selecciona el tallaje.',kind:''};
    const matches=rows.filter(r=>r.prenda===id&&String(r.talla)===String(size)&&(!r.genero||r.genero===gender));
    const verified=matches.filter(r=>Number(r.validada)===1);
    if(verified.length===1)return {text:'Código de almacén: '+verified[0].codigo_bodega,kind:'verified',title:verified[0].descripcion};
    if(matches.length===1)return {text:'Código de almacén: '+matches[0].codigo_bodega+' · Pendiente de revisión',kind:'pending',title:matches[0].descripcion};
    if(matches.length>1)return {text:'Referencias de almacén: '+matches.map(r=>r.codigo_bodega).join(' / ')+' · Revisar equivalencia',kind:'pending',title:matches.map(r=>r.codigo_bodega+': '+r.descripcion).join('\n')};
    if(['zapatos','zapatos_seguridad'].includes(id)){
      const alternatives=rows.filter(r=>['calzado','tenis'].includes(r.prenda)&&String(r.talla)===String(size));
      if(alternatives.length)return {text:'Sin equivalencia confirmada. Revisar Calzado/Tenis: '+alternatives.map(r=>r.codigo_bodega).join(' / '),kind:'pending',title:alternatives.map(r=>r.codigo_bodega+': '+r.descripcion).join('\n')};
    }
    return {text:'Código de almacén: sin referencia para esta talla y tallaje.',kind:'pending'};
  }
  function paint(node,id,size,gender){if(!node)return;const r=describe(id,size,gender);node.textContent=r.text;node.className='alm-ref '+r.kind;node.title=r.title||'';}
  window.AlmacenReferencias={load,describe,paint};
})();
