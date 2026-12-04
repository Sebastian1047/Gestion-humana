<?php
declare(strict_types=1);
$root=dirname(__DIR__, 2);
require_once $root.'/Controller/DotacionesPruebaRepository.php';
$dbPath=__DIR__.'/anual-'.bin2hex(random_bytes(4)).'.sqlite';
$repo=new DotacionesPruebaRepository($dbPath);
$sig='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jL1sAAAAASUVORK5CYII=';
$items=[['id'=>'camisa','talla'=>'M','genero'=>'M','cantidad'=>1,'prevista'=>1],['id'=>'pantalon','talla'=>'32','genero'=>'M','cantidad'=>1,'prevista'=>1],['id'=>'botas','talla'=>'39','genero'=>'M','cantidad'=>1,'prevista'=>1]];
function saveMove(int $year,int $period,string $date,?array $selected=null,string $type='normal'):array{global $repo,$sig,$items;$m=['id'=>bin2hex(random_bytes(16)),'codigo'=>'DEMO001','anio'=>$year,'periodo'=>$period,'tipo'=>$type,'modalidad'=>$type==='normal'?'completo':'parcial','fecha'=>$date,'concepto'=>$type==='normal'?'':'Adelanto solicitado','observaciones'=>'Registro de prueba','genero'=>'M','carnet'=>false,'firmaTrabajador'=>$sig,'firmaEncargado'=>$type==='normal'?$sig:null,'articulos'=>$selected??$items];return $repo->commit($m,$repo->state()['revision'],'Prueba');}
saveMove(2027,1,'2026-12-15');
saveMove(2027,2,'2027-04-15');
saveMove(2027,3,'2027-08-15');
saveMove(2028,1,'2027-10-15',[$items[0]],'adelanto');
saveMove(2028,1,'2027-12-15',[$items[1],$items[2]]);
saveMove(2028,2,'2028-04-15');
$periods=$repo->annual('DEMO001',2027);
if(array_column($periods,'mesEntrega')!==[4,8,12]||array_column($periods,'anio')!==[2027,2027,2028]||array_column($periods,'periodo')!==[2,3,1])throw new RuntimeException('Agrupación anual incorrecta');
if(count($periods)!==3||count($periods[2]['registro']['movimientos'])!==2)throw new RuntimeException('Historial anual incorrecto');
echo "OK: año 2027 incluye abril/agosto de 2027 y diciembre de 2027 con cobertura enero–abril de 2028.\n";
$person=$repo->employees('DEMO001')[0];$deliveryYear=2027;
ob_start();require $root.'/Templates/comprobante_anual_template.php';$html=ob_get_clean();
if(substr_count($html,'data-delivery-month=')!==3||substr_count($html,'data-movement=')!==4)throw new RuntimeException('Número de entregas o movimientos incorrecto');
foreach(['Entrega de Abril de 2027','Entrega de Agosto de 2027','Entrega de Diciembre de 2027','Enero–abril de 2028','2027-10-15','2027-12-15','CONSTANCIA DE RECIBO Y COMPROMISO','Fecha de ingreso:']as$text)if(!str_contains($html,$text))throw new RuntimeException('Falta '.$text);
if(str_contains($html,'2026-12-15')||str_contains($html,'2028-04-15'))throw new RuntimeException('Incluye movimientos de otro año');
if(substr_count($html,'<img src="'.$sig.'"')!==7)throw new RuntimeException('Se perdieron o duplicaron firmas');
file_put_contents(__DIR__.'/comprobante-anual-prueba.html',$html);file_put_contents(__DIR__.'/base-prueba.txt',$dbPath);
echo "OK: comprobante de tres entregas, cuatro movimientos y siete firmas originales; no incluye diciembre de 2026 ni abril de 2028.\n";
echo "OK: datos conservados en las mismas claves de cobertura, sin reasignaciones.\n";
