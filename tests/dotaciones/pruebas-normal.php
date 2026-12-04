<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/Controller/DotacionesPruebaRepository.php';
$repo=new DotacionesPruebaRepository(__DIR__.'/flujo-'.bin2hex(random_bytes(4)).'.sqlite');
$sig='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jL1sAAAAASUVORK5CYII=';
function article(string $id,string $size):array{return ['id'=>$id,'talla'=>$size,'genero'=>'M','cantidad'=>1,'prevista'=>1];}
function move(array $items,string $code='DEMO001',string $type='normal'):array{global $sig;return ['id'=>bin2hex(random_bytes(16)),'codigo'=>$code,'anio'=>2027,'periodo'=>1,'tipo'=>$type,'modalidad'=>$type==='normal'?'completo':'parcial','fecha'=>$type==='normal'?'2026-12-15':'2026-10-15','concepto'=>$type==='adelanto'?'Adelanto solicitado':'','observaciones'=>'','genero'=>'M','carnet'=>false,'firmaTrabajador'=>$sig,'firmaEncargado'=>$type==='normal'?$sig:null,'articulos'=>$items];}
function save(array $m):array{global $repo;return $repo->commit($m,$repo->state()['revision'],'Prueba');}
function reject(array $m,string $label):void{global $repo;$before=$repo->state();try{save($m);throw new RuntimeException('Se aceptó: '.$label);}catch(DomainException $e){if($before!==$repo->state())throw new RuntimeException('Se alteró el estado');echo "OK · $label\n";}}
$shirt=article('camisa','M');$pants=article('pantalon','32');$boots=article('botas','39');
reject(move([$shirt]),'Normal de una prenda bloqueada');
reject(move([$shirt,$pants]),'Normal de dos grupos bloqueada');
save(move([$shirt,$pants,$boots]));echo "OK · Normal de tres grupos guarda sin pedir concepto\n";
save(move([$shirt,$pants],'DEMO002','adelanto'));$before=$repo->state()['records']['DEMO002|2027|1'];
reject(move([$shirt,$boots],'DEMO002'),'No se puede repetir la camisa ya adelantada');
reject(move([article('camisa_polo','M'),$boots],'DEMO002'),'No se puede cambiar a otra opción del grupo reservado');
save(move([$boots],'DEMO002'));$after=$repo->state()['records']['DEMO002|2027|1'];
if(!PeriodoRules::completeCoverage($after)||count($after['movimientos'])!==2||PeriodoRules::totals($after)!==['camisa'=>1,'pantalon'=>1,'botas'=>1])throw new RuntimeException('Acumulado incorrecto');
if($before['movimientos'][0]!==$after['movimientos'][0])throw new RuntimeException('Firma o movimiento anterior alterado');
echo "OK · Adelanto de dos grupos y formal de una sola prenda completan el mismo principal sin duplicados ni alterar la firma inicial\n";
reject(move([$boots],'DEMO002'),'Segunda formal bloqueada');
save(move([$shirt],'DEMO003','adelanto'));
reject(move([$boots],'DEMO003'),'Con un grupo adelantado no basta entregar solo otro grupo');
save(move([$pants,$boots],'DEMO003'));echo "OK · Un grupo adelantado permite formal de los otros dos\n";
