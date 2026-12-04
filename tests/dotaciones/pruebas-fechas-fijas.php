<?php
declare(strict_types=1);
$root=dirname(__DIR__, 2);
require_once $root.'/Controller/DotacionesPruebaRepository.php';
require_once $root.'/Controller/ComprobanteAnualData.php';
$path=__DIR__.'/formal-'.bin2hex(random_bytes(4)).'.sqlite';$repo=new DotacionesPruebaRepository($path);
$normalSig=file_exists(__DIR__.'/../anio-entrega/firma-prueba.txt')?file_get_contents(__DIR__.'/../anio-entrega/firma-prueba.txt'):'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jL1sAAAAASUVORK5CYII=';
$advanceSig='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jL1sAAAAASUVORK5CYII=';
$items=[['id'=>'camisa','talla'=>'M','genero'=>'M','cantidad'=>1,'prevista'=>1],['id'=>'pantalon','talla'=>'32','genero'=>'M','cantidad'=>1,'prevista'=>1],['id'=>'botas','talla'=>'39','genero'=>'M','cantidad'=>1,'prevista'=>1]];
function saveReportMove(int $year,int $period,string $date,array $articles,string $type='normal',string $mode='completo',string $code='DEMO001'):array{global $repo,$normalSig,$advanceSig;$m=['id'=>bin2hex(random_bytes(16)),'codigo'=>$code,'anio'=>$year,'periodo'=>$period,'fecha'=>$date,'tipo'=>$type,'modalidad'=>$mode,'concepto'=>$type==='adelanto'?'Motivo conservado en historial':'','observaciones'=>$type==='adelanto'?'Observación de recepción previa':'Observación de entrega formal','genero'=>'M','carnet'=>$type==='adelanto','firmaTrabajador'=>$type==='adelanto'?$advanceSig:$normalSig,'firmaEncargado'=>$type==='normal'?$normalSig:null,'articulos'=>$articles];$repo->commit($m,$repo->state()['revision'],'Prueba');return $m;}
saveReportMove(2027,2,'2027-04-15',$items);
$advance=saveReportMove(2027,3,'2027-05-15',[$items[0],$items[1]],'adelanto','parcial');
$formal=saveReportMove(2027,3,'2027-08-20',[$items[2]]);
saveReportMove(2028,1,'2027-10-10',[$items[0]],'adelanto','parcial');
saveReportMove(2028,1,'2027-12-18',[$items[1],$items[2]]);
saveReportMove(2027,2,'2027-02-15',$items,'adelanto','completo','DEMO002');

saveReportMove(2026,2,'2026-04-12',$items,'normal','completo','DEMO003');
$before=$repo->state();$periods=$repo->annual('DEMO001',2027);$entries=ComprobanteAnualData::formalEntries($periods,2027);
if(array_column($entries,'fechaImpresion')!==['30/04/2027','30/08/2027','20/12/2027'])throw new RuntimeException('Fechas fijas incorrectas');
if(array_column(array_column($entries,'formal'),'fecha')!==['2027-04-15','2027-08-20','2027-12-18'])throw new RuntimeException('Se alteraron fechas reales');
if(count($entries[1]['articulos'])!==3)throw new RuntimeException('No consolidó el adelanto');
$bad=$periods[0];$bad['registro']['plan']=['camisa'=>$bad['registro']['plan']['camisa']];$bad['registro']['movimientos'][0]['articulos']=[$items[0]];
if(ComprobanteAnualData::formalEntries([$bad],2027)!==[])throw new RuntimeException('Se imprimió una dotación incompleta');
$wrong=$periods[0];$wrong['registro']['movimientos'][0]['fecha']='2027-05-15';if(ComprobanteAnualData::formalEntries([$wrong],2027)!==[])throw new RuntimeException('Se legitimó una fecha fuera del calendario');
$unsigned=$periods[0];$unsigned['registro']['movimientos'][0]['firmaEncargado']=null;if(ComprobanteAnualData::formalEntries([$unsigned],2027)!==[])throw new RuntimeException('Se imprimió sin firmas completas');
if(ComprobanteAnualData::formalEntries($repo->annual('DEMO002',2027),2027)!==[])throw new RuntimeException('Se imprimió un adelanto sin formal');
$year2026=ComprobanteAnualData::formalEntries($repo->annual('DEMO003',2026),2026);if(count($year2026)!==1||$year2026[0]['fechaImpresion']!=='30/04/2026')throw new RuntimeException('Año incorrecto');
$onlyAugust=ComprobanteAnualData::formalEntries([$periods[1]],2027);if($onlyAugust[0]['fechaImpresion']!=='30/08/2027')throw new RuntimeException('Se usó el orden de impresión en vez del mes');
$person=$repo->employees('DEMO001')[0];$deliveryYear=2027;ob_start();require $root.'/Templates/comprobante_anual_template.php';$html=ob_get_clean();
foreach(['30/04/2027','30/08/2027','20/12/2027']as$date)if(!str_contains($html,'Fecha de entrega: '.$date))throw new RuntimeException('No se imprimió '.$date);
foreach(['2027-04-15','2027-08-20','2027-12-18']as$date)if(str_contains($html,'Fecha de entrega: '.$date))throw new RuntimeException('Se imprimió una fecha no estandarizada');
if(substr_count($html,'data-movement=')!==3||substr_count($html,'<img src="'.$normalSig.'"')!==6)throw new RuntimeException('No conserva las tres entregas y sus firmas');
if($repo->state()!==$before)throw new RuntimeException('Cambió la base de datos');
file_put_contents(__DIR__.'/base-prueba.txt',$path);file_put_contents(__DIR__.'/fechas-fijas.html',$html);
echo "OK: PDF usa 30/04/2027, 30/08/2027 y 20/12/2027 para los tres cierres completos.\n";
echo "OK: entrega incompleta, fuera de calendario, sin firmas o sin formal no genera una fecha fija.\n";
echo "OK: prendas adelantadas consolidadas; año y mes correctos aunque se imprima una sola entrega.\n";
echo "OK: fechas reales, firmas e historial de la base permanecen idénticos.\n";
