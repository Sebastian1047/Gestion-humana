<?php
declare(strict_types=1);
require_once __DIR__.'/PeriodoRules.php';
final class AlmacenNecesidades {
    public static function build(array $people,array $state,array $induction,array $equivalences,int $year,int $month): array {
        $target=null;foreach(PeriodoRules::deliveryPeriods($year) as $p)if($p['mesEntrega']===$month)$target=$p;
        if(!$target)throw new DomainException('Selecciona abril, agosto o diciembre.');
        $detail=[];$warnings=[];$included=[];$seen=[];$groups=[1=>'Prenda superior',2=>'Prenda inferior u overol',3=>'Calzado'];
        foreach($people as $person){
            $code=$person['codigo'];if(isset($seen[$code]))continue;$seen[$code]=true;$name=$person['nombre_empleado']??$person['nombre']??$code;
            $key=$code.'|'.$target['anio'].'|'.$target['periodo'];$r=$state['records'][$key]??null;
            if($r && PeriodoRules::closed($r)){if(!PeriodoRules::completeCoverage($r))$warnings[]=['codigo'=>$code,'nombre'=>$name,'mensaje'=>'Entrega anterior cerrada e incompleta; requiere revisión.'];continue;}
            $chosen=[];$received=[];$given=$r?PeriodoRules::totals($r):[];
            foreach($state['vigentes'][$code]['prendas']??[] as $a)if(isset(PeriodoRules::CATALOG[$a['id']]))$received[PeriodoRules::CATALOG[$a['id']][1]]=true;
            foreach($induction[$code]['prendas']??[] as $a){$g=PeriodoRules::CATALOG[$a['id']][1]??null;if($g&&!isset($received[$g]))$chosen[$g]=$a+['origen'=>'Inducción vinculada'];}
            foreach($state['vigentes'][$code]['prendas']??[] as $a){$g=PeriodoRules::CATALOG[$a['id']][1]??null;if($g)$chosen[$g]=$a+['origen'=>'Últimas tallas registradas'];}
            foreach($state['preparadas'][$key]['prendas']??[] as $a){$g=PeriodoRules::CATALOG[$a['id']][1]??null;if($g)$chosen[$g]=$a+['origen'=>'Tallas de esta entrega'];}
            foreach($r['plan']??[] as $id=>$plan){$g=PeriodoRules::CATALOG[$id][1];$chosen[$g]=['id'=>$id,'talla'=>$plan['talla'],'genero'=>$plan['genero'],'origen'=>'Reserva del periodo'];if(($given[$id]??0)>=$plan['cantidad'])$chosen[$g]=null;}
            foreach($groups as $g=>$label){
                if(array_key_exists($g,$chosen)&&$chosen[$g]===null)continue;
                $a=$chosen[$g]??null;
                if(!$a||in_array($a['id'],['camisa_oxford','camisa_polo'],true)){$warnings[]=['codigo'=>$code,'nombre'=>$name,'mensaje'=>$label.': sin prendas y tallas vigentes del catálogo activo.'];continue;}
                $matches=[];$pending=[];foreach($equivalences as $eq){if($eq['prenda']===$a['id']&&$eq['talla']===$a['talla']&&($eq['genero']===''||$eq['genero']===$a['genero'])){if((int)$eq['validada']===1)$matches[]=$eq;else$pending[]=$eq['codigo_bodega'];}}
                $eq=count($matches)===1?$matches[0]:null;$status=$eq?'Lista para cruce':(count($matches)>1?'Referencia ambigua':($pending?'Equivalencia pendiente':'Sin código'));
                $detail[]=['codigo'=>$code,'nombre'=>$name,'area'=>$person['nombre_centro_costo']??$person['cargo']??'','prenda'=>$a['id'],'talla'=>$a['talla'],'genero'=>$a['genero'],'origen'=>$a['origen'],'cantidad'=>1,'codigo_bodega'=>$eq['codigo_bodega']??null,'descripcion'=>$eq['descripcion']??'','genero_referencia'=>$eq['genero']??$a['genero'],'estado'=>$status,'referencias_revision'=>array_merge(array_column($matches,'codigo_bodega'),$pending)];$included[$code]=true;
            }
        }
        $summary=[];foreach($detail as $row){$bucket=$row['codigo_bodega']!==null?'ref|'.strtoupper($row['codigo_bodega']):'pendiente|'.$row['prenda'].'|'.$row['talla'].'|'.$row['genero'];
            $summary[$bucket]??=['codigo_bodega'=>$row['codigo_bodega'],'descripcion'=>$row['descripcion'],'prenda'=>$row['prenda'],'talla'=>$row['talla'],'genero'=>$row['genero_referencia'],'necesaria'=>0,'estado'=>$row['estado'],'existencia'=>null,'faltante'=>null,'referencias_revision'=>$row['referencias_revision']];$summary[$bucket]['necesaria']++;
        }
        return ['anio'=>$year,'mes'=>$month,'cobertura'=>$target,'revision_dotaciones'=>$state['revision'],'personas'=>count($included),'unidades'=>count($detail),'resumen'=>array_values($summary),'detalle'=>$detail,'advertencias'=>$warnings,'codigos_verificados'=>array_map(fn($r)=>strtoupper($r['codigo_bodega']),array_values(array_filter($equivalences,fn($r)=>(int)$r['validada']===1)))];
    }
    public static function compare(array $needs,array $inventory,string $date): array {
        PeriodoRules::date($date);$needs['fecha_inventario']=$date;$needs['incidencias_inventario']=$inventory['incidencias'];$matched=[];
        foreach($inventory['codigos'] as $key=>$entry)if(!in_array($key,$needs['codigos_verificados'],true))$needs['incidencias_inventario'][]='Código '.$entry['codigo'].' sin equivalencia verificada en el catálogo.';
        foreach($needs['resumen'] as &$row){
            if($row['codigo_bodega']===null)continue;$key=strtoupper($row['codigo_bodega']);$entry=$inventory['codigos'][$key]??null;$matched[$key]=true;
            if(!$entry){$row['estado']='Sin coincidencia';continue;}
            if($entry['error']!==null){$row['estado']=$entry['error'];continue;}
            $row['existencia']=$entry['cantidad'];$row['faltante']=max(0,$row['necesaria']-$entry['cantidad']);$row['estado']='Calculado';
        }unset($row);
        $needs['referencias_sin_necesidad']=array_values(array_filter($inventory['codigos'],fn($r)=>!isset($matched[strtoupper($r['codigo'])])));
        $needs['pendientes_revision']=count(array_filter($needs['resumen'],fn($r)=>$r['faltante']===null));
        return $needs;
    }
}
