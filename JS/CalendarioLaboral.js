/* Calendario nacional colombiano. Lunes a sábado; sin domingos ni festivos.
 * Ley 51/1983; Ley 2578/2026 art. 6. Algoritmo gregoriano Meeus/Jones/Butcher.
 * Las fechas se calculan en UTC para evitar desplazamientos por huso horario.
 */
(function(root,factory){const api=factory();if(typeof module==='object'&&module.exports)module.exports=api;else root.CalendarioLaboral=api;})(typeof globalThis!=='undefined'?globalThis:this,function(){
  'use strict';const cache=new Map(),iso=d=>d.toISOString().slice(0,10);
  const shift=(date,days)=>{const result=new Date(date);result.setUTCDate(result.getUTCDate()+days);return result;};
  function holidays(year){
    if(cache.has(year))return [...cache.get(year)];
    const make=(month,day)=>new Date(Date.UTC(year,month-1,day));
    const monday=date=>shift(date,(8-(date.getUTCDay()||7))%7);
    const dates=[[1,1],[5,1],[7,20],[8,7],[12,8],[12,25]].map(([m,d])=>iso(make(m,d)));
    [[1,6],[3,19],[6,29],[8,15],[10,12],[11,1],[11,11]].forEach(([m,d])=>dates.push(iso(monday(make(m,d)))));
    const a=year%19,b=Math.floor(year/100),c=year%100,d=Math.floor(b/4),e=b%4,f=Math.floor((b+8)/25),g=Math.floor((b-f+1)/3);
    const h=(19*a+b-d-g+15)%30,i=Math.floor(c/4),k=c%4,l=(32+2*e+2*i-h-k)%7,n=Math.floor((a+11*h+22*l)/451);
    const month=Math.floor((h+l-7*n+114)/31),day=(h+l-7*n+114)%31+1,easter=make(month,day);
    [-3,-2,43,64,71].forEach(days=>dates.push(iso(shift(easter,days))));
    if(year>=2026)dates.push(iso(monday(make(7,9))));
    const result=[...new Set(dates)].sort();cache.set(year,result);return [...result];
  }
  function isBusinessDay(date){return date.getUTCDay()!==0&&!holidays(date.getUTCFullYear()).includes(iso(date));}
  function adjust(date,direction){if(![-1,1].includes(direction))throw Error('Dirección inválida.');let result=new Date(date);while(!isBusinessDay(result))result=shift(result,direction);return result;}
  return {holidays,isBusinessDay,adjust,shift,iso};
});
