(function(){
  'use strict';
  const $=id=>document.getElementById(id),modal=$('modalInformeDotaciones');if(!modal)return;
  const year=$('anioInforme'),table=$('tablaInformeDotaciones'),pdf=$('btnGenerarInforme'),button=$('btnBuscarInforme');
  const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  let version=0,searchedYear=null;
  const boxes=()=>Array.from(table.querySelectorAll('.check-persona'));
  function counter(){const count=boxes().filter(el=>el.checked).length;$('contadorSeleccionados').textContent=count+' colaboradores seleccionados';pdf.disabled=!count||searchedYear!==year.value;}
  function reset(){version++;searchedYear=null;table.innerHTML='<tr><td colspan="5" class="estado-vacio-tabla">Selecciona el año y pulsa Buscar.</td></tr>';counter();}
  function close(){modal.classList.remove('active');document.body.style.overflow='';}
  $('btnInformeDotaciones').addEventListener('click',()=>{modal.classList.add('active');document.body.style.overflow='hidden';});
  $('cerrarModalInforme').addEventListener('click',close);$('cancelarInforme').addEventListener('click',close);modal.addEventListener('click',e=>{if(e.target===modal)close();});
  year.addEventListener('change',reset);
  $('btnSeleccionarTodos').addEventListener('click',()=>{boxes().forEach(el=>el.checked=true);counter();});
  $('btnLimpiarSeleccion').addEventListener('click',()=>{boxes().forEach(el=>el.checked=false);counter();});
  table.addEventListener('change',counter);
  button.addEventListener('click',async()=>{
    reset();const current=version,selected=year.value;
    if(!year.reportValidity())return;
    table.innerHTML='<tr><td colspan="5" class="estado-vacio-tabla">Buscando comprobantes firmados…</td></tr>';button.disabled=true;
    const body=new FormData();body.append('anio',selected);
    try{const response=await fetch('../Controller/BuscarReporteDotaciones.php',{method:'POST',body});const result=await response.json();if(current!==version)return;if(!response.ok||!result.success)throw Error(result.message||'No se pudieron consultar los comprobantes.');searchedYear=selected;
      table.innerHTML=result.data.map(p=>'<tr><td><input type="checkbox" class="check-persona" aria-label="Seleccionar '+esc(p.nombre)+'" value="'+esc(p.codigo)+'"></td><td>'+esc(p.codigo)+'</td><td>'+esc(p.nombre)+'</td><td>'+esc(p.centro_costos||'-')+'</td><td>'+p.total_registros+'</td></tr>').join('')||'<tr><td colspan="5" class="estado-vacio-tabla">No hay comprobantes individuales con entregas completas y firmadas para este año.</td></tr>';counter();
    }catch(error){if(current===version)table.innerHTML='<tr><td colspan="5" class="estado-vacio-tabla">'+esc(error.message)+'</td></tr>';}finally{button.disabled=false;}
  });
  pdf.addEventListener('click',()=>{
    const selected=boxes().filter(el=>el.checked).map(el=>el.value);if(!selected.length||searchedYear!==year.value)return;
    const form=document.createElement('form');form.method='POST';form.action='../Controller/GenerarReporteDotaciones.php';form.target='_blank';form.style.display='none';
    Object.entries({anio:searchedYear,codigos:JSON.stringify(selected)}).forEach(([name,value])=>{const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;form.appendChild(input);});document.body.appendChild(form);form.submit();form.remove();
  });
})();
